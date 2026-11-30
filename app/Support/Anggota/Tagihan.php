<?php

namespace App\Support\Anggota;

use App\Models\Anggota\{Langganan, Paket};
use App\Models\Company;
use App\Models\Pembelian\{Item, Pesanan, Produk};
use App\Models\User;
use App\Support\NomorRegister;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Tagihan membership — tetap `beli_pesanan` + `beli_item` (FSD §1.1:
 * satu-satunya jalur uang). Harga SELALU dari beli_produk yang diterbitkan
 * `anggota:paket`, disalin ke baris tagihan; tidak pernah dari layar.
 *
 * Yang akan diaktifkan saat lunas ditulis di kolom `rencana` tagihannya,
 * sehingga aktivasi (Siklus::aktifkan) tidak membaca pilihan dari mana
 * pun selain tagihan yang memang sudah dibayar.
 */
final class Tagihan
{
    /** Bulan per siklus — dan kelipatan harga add-on per siklus (tahunan = bayar 10 bulan). */
    public const BULAN = ['bulanan' => 1, 'tahunan' => 12];
    public const KALI_TAMBAHAN = ['bulanan' => 1, 'tahunan' => 10];

    public static function produkPaket(string $kode, string $siklus): ?Produk
    {
        return Produk::query()->aktif()
            ->where('jenis', Produk::PAKET_ANGGOTA)
            ->where('paket_kode', strtoupper($kode))
            ->where('siklus', $siklus)
            ->first();
    }

    public static function produkTambahan(string $kode): ?Produk
    {
        return Produk::query()->aktif()
            ->where('jenis', Produk::TAMBAHAN)
            ->where('kode_tambahan', $kode)
            ->first();
    }

    /**
     * Langganan baru (dari Bronze atau uji coba).
     *
     * @param  list<string>  $modul     kunci audit.* pilihan (maks. kuota paket)
     * @param  list<string>  $tambahan  kode PAKET_SAFETY / PAKET_ESG
     */
    public static function langgananBaru(Company $c, User $u, Paket $paket, string $siklus, array $modul = [], array $tambahan = [], ?\App\Models\Anggota\Kupon $kupon = null): Pesanan
    {
        $produk = self::produkPaket($paket->kode, $siklus)
            ?? throw new RuntimeException("Paket {$paket->kode} {$siklus} belum diterbitkan — jalankan php artisan anggota:paket.");

        $baris = [[
            'produk_id' => $produk->id, 'nama' => $produk->nama, 'harga' => (int) $produk->harga,
            'masa_bulan' => self::BULAN[$siklus], 'jumlah' => 1,
        ]];

        $tambahanSah = [];
        foreach (array_unique($tambahan) as $kode) {
            if (! in_array($paket->kode, Katalog::BOLEH_TAMBAHAN_PAKET, true)) break;
            if (! in_array($kode, ['PAKET_SAFETY', 'PAKET_ESG'], true)) continue;
            $p = self::produkTambahan($kode);
            if (! $p) continue;

            $baris[] = [
                'produk_id' => $p->id, 'nama' => $p->nama.($siklus === 'tahunan' ? ' (tahunan)' : ''),
                'harga' => (int) $p->harga * self::KALI_TAMBAHAN[$siklus],
                'masa_bulan' => self::BULAN[$siklus], 'jumlah' => 1,
            ];
            $tambahanSah[] = $kode;
        }

        return self::terbitkan($c, $u, Pesanan::LANGGANAN_BARU, $baris, [
            'paket' => $paket->kode, 'siklus' => $siklus,
            'modul' => array_values(array_unique($modul)), 'tambahan' => $tambahanSah,
        ], Langganan::hidupUntuk($c->id), kupon: $kupon);
    }

    /**
     * Tagihan perpanjangan periode berikutnya. Idempoten: tagihan yang
     * sama untuk periode yang sama tidak terbit dua kali (anggota:siklus
     * boleh dijalankan berulang).
     */
    public static function perpanjangan(Langganan $l): ?Pesanan
    {
        if ($l->siklus === 'kontrak') return null;

        $mulai = $l->berakhir->copy();
        $ada = Pesanan::query()
            ->where('langganan_id', $l->id)
            ->where('jenis_tagihan', Pesanan::PERPANJANGAN)
            ->whereDate('periode_mulai', $mulai)
            ->whereNotIn('status', [Pesanan::BATAL, Pesanan::KEDALUWARSA])
            ->first();
        if ($ada) return $ada;

        /* Downgrade/ubah siklus yang dijadwalkan berlaku pada periode
           berikutnya: tagihan perpanjangannya sudah memakai paket baru,
           dan Siklus::aktifkan menerapkannya saat lunas. */
        $paket = $l->paket_berikutnya_id ? (Paket::find($l->paket_berikutnya_id) ?? $l->paket) : $l->paket;
        $siklus = $l->siklus_berikutnya ?: $l->siklus;

        $produk = self::produkPaket($paket->kode, $siklus);
        if (! $produk) return null;

        $terkunci = $paket->id === $l->paket_id && $siklus === $l->siklus
            && $l->harga_terkunci && $l->harga_terkunci_sampai?->gte($mulai);
        $harga = $terkunci ? (int) $l->harga_terkunci : (int) $produk->harga;

        $baris = [[
            'produk_id' => $produk->id, 'nama' => $produk->nama.' — perpanjangan', 'harga' => $harga,
            'masa_bulan' => self::BULAN[$siklus] ?? 1, 'jumlah' => 1,
        ]];

        $tambahanIkut = [];
        foreach ($l->tambahan()->get() as $t) {
            if (! $t->berlaku()) continue;
            // Paket tarif tetap hanya untuk Gold/Diamond — ikut gugur saat turun ke Silver.
            if (isset(Katalog::PAKET_TAMBAHAN[$t->kode]) && ! in_array($paket->kode, Katalog::BOLEH_TAMBAHAN_PAKET, true)) continue;
            $p = self::produkTambahan($t->kode);
            $baris[] = [
                'produk_id' => $p?->id, 'nama' => ($p?->nama ?? $t->kode).' — perpanjangan',
                'harga' => (int) ($p?->harga ?? $t->harga_satuan) * (self::KALI_TAMBAHAN[$siklus] ?? 1),
                'masa_bulan' => self::BULAN[$siklus] ?? 1, 'jumlah' => max(1, $t->jumlah),
            ];
            $tambahanIkut[] = $t->kode;
        }

        $akhir = $mulai->copy()->addMonthsNoOverflow(self::BULAN[$siklus] ?? 1);
        $kedaluwarsa = $l->berakhir->copy()->addDays((int) config('anggota.tenggang_hari', 7)
            + (int) config('anggota.terbatas_hari', 30))->endOfDay();

        return self::terbitkan($l->company, $l->company?->pemilik, Pesanan::PERPANJANGAN, $baris,
            ['paket' => $paket->kode, 'siklus' => $siklus, 'tambahan_ikut' => $tambahanIkut],
            $l, $mulai, $akhir, $kedaluwarsa);
    }

    /** Upgrade paket (dan/atau ke tahunan) di tengah periode — prorata. */
    public static function upgrade(Langganan $l, User $u, Paket $baru, string $siklus, ?\App\Models\Anggota\Kupon $kupon = null): Pesanan
    {
        $produkBaru = self::produkPaket($baru->kode, $siklus)
            ?? throw new RuntimeException("Paket {$baru->kode} {$siklus} belum diterbitkan.");
        $produkLama = self::produkPaket($l->paket->kode, $l->siklus);
        $hargaLama = $l->status === Langganan::UJI_COBA ? 0 : (int) ($l->harga_terkunci ?? $produkLama?->harga ?? 0);

        $hari = Prorata::hari($l->mulai, $l->berakhir);

        if ($siklus !== $l->siklus) {
            // Ke tahunan: periode baru penuh; sisa periode lama dikreditkan.
            $kredit = Prorata::kredit($hargaLama, $hari['sisa'], $hari['total']);
            $jumlah = max(0, (int) $produkBaru->harga - $kredit);
            $nama = "{$produkBaru->nama} (kredit sisa periode Rp ".number_format($kredit, 0, ',', '.').')';
        } else {
            $jumlah = Prorata::tagihan($hargaLama, (int) $produkBaru->harga, $hari['sisa'], $hari['total']);
            $nama = "Upgrade {$l->paket->kode} → {$baru->kode} (sisa {$hari['sisa']} dari {$hari['total']} hari)";
        }

        return self::terbitkan($l->company, $u, Pesanan::UPGRADE, [[
            'produk_id' => $produkBaru->id, 'nama' => $nama, 'harga' => $jumlah,
            'masa_bulan' => self::BULAN[$siklus], 'jumlah' => 1,
        ]], ['paket' => $baru->kode, 'siklus' => $siklus, 'dari' => $l->paket->kode, 'siklus_lama' => $l->siklus], $l, kupon: $kupon);
    }

    /** Paket tarif tetap di tengah periode — prorata sampai akhir periode berjalan. */
    public static function tambahan(Langganan $l, User $u, string $kode): Pesanan
    {
        $p = self::produkTambahan($kode) ?? throw new RuntimeException("Tambahan {$kode} belum diterbitkan.");
        $penuh = (int) $p->harga * (self::KALI_TAMBAHAN[$l->siklus] ?? 1);
        $hari = Prorata::hari($l->mulai, $l->berakhir);
        $jumlah = (int) ceil($penuh * $hari['sisa'] / max(1, $hari['total']));

        return self::terbitkan($l->company, $u, Pesanan::TAMBAHAN, [[
            'produk_id' => $p->id, 'nama' => "{$p->nama} (sisa {$hari['sisa']} hari periode ini)",
            'harga' => $jumlah, 'masa_bulan' => 1, 'jumlah' => 1,
        ]], ['tambahan' => [$kode]], $l);
    }

    /** @param list<array{produk_id:?int, nama:string, harga:int, masa_bulan?:int, jumlah?:int}> $baris */
    private static function terbitkan(Company $c, ?User $u, string $jenis, array $baris, array $rencana,
        ?Langganan $l = null, $mulai = null, $akhir = null, $kedaluwarsa = null, ?\App\Models\Anggota\Kupon $kupon = null): Pesanan
    {
        if ($kupon) $rencana['kupon'] = $kupon->kode;

        return DB::transaction(function () use ($c, $u, $jenis, $baris, $rencana, $l, $mulai, $akhir, $kedaluwarsa, $kupon) {
            /* Satu tagihan pembelian/upgrade terbuka per workspace: yang
               lama dibatalkan supaya dua tagihan untuk niat yang sama
               tidak terbayar dua kali. Perpanjangan dijaga idempotennya
               sendiri (per periode). */
            if (in_array($jenis, [Pesanan::LANGGANAN_BARU, Pesanan::UPGRADE], true)) {
                Pesanan::query()->where('company_id', $c->id)
                    ->whereIn('jenis_tagihan', [Pesanan::LANGGANAN_BARU, Pesanan::UPGRADE])
                    ->where('status', Pesanan::MENUNGGU_BAYAR)
                    ->eachById(fn (Pesanan $lama) => $lama->forceFill(['status' => Pesanan::BATAL])->save());
            }

            $p = new Pesanan([
                'company_id'         => $c->id,
                'pembeli_nama'       => $u?->name ?? $c->name,
                'pembeli_perusahaan' => $c->name,
                'pembeli_email'      => $u?->email,
                'dibuat_oleh'        => $u?->id,
            ]);
            $p->forceFill([
                'status'           => Pesanan::MENUNGGU_BAYAR,
                'jenis_tagihan'    => $jenis,
                'langganan_id'     => $l?->id,
                'periode_mulai'    => $mulai,
                'periode_akhir'    => $akhir,
                'rencana'          => $rencana,
                'user_id'          => $u?->id,
                'gerbang'          => config('anggota.gerbang', 'manual'),
                'kedaluwarsa_pada' => $kedaluwarsa ?? now()->addHours(max(1, (int) config('pembelian.kedaluwarsa_jam', 48))),
            ])->save();

            NomorRegister::terbitkan($p, 'no_pesanan', fn ($x) => NomorRegister::berawalan('INV', $x->id));

            foreach ($baris as $b) {
                $jumlah = max(1, (int) ($b['jumlah'] ?? 1));
                Item::create([
                    'pesanan_id' => $p->id,
                    'produk_id'  => $b['produk_id'],
                    'nama'       => $b['nama'],
                    'harga'      => (int) $b['harga'],
                    'masa_bulan' => (int) ($b['masa_bulan'] ?? 1),
                    'jumlah'     => $jumlah,
                    'subtotal'   => (int) $b['harga'] * $jumlah,
                ]);
            }

            /* Kupon (Update 30): potongan dari subtotal sebelum PPN, dicatat
               bersama tagihannya dalam transaksi yang sama — kuota kupon dan
               tagihannya tidak pernah berselisih. */
            if ($kupon) {
                $potongan = $kupon->potongan((int) $p->items()->sum('subtotal'));
                $p->forceFill(['diskon' => $potongan])->save();
                DB::table('anggota_kupon_pakai')->insert([
                    'kupon_id' => $kupon->id, 'company_id' => $c->id, 'pesanan_id' => $p->id,
                    'potongan' => $potongan, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $p->hitungUlang();

            return $p->refresh();
        });
    }
}
