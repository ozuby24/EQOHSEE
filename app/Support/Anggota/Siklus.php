<?php

namespace App\Support\Anggota;

use App\Models\Anggota\{Langganan, LanggananModul, Paket, Riwayat, Tambahan};
use App\Models\Company;
use App\Models\Pembelian\Pesanan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Siklus hidup langganan (FSD §6): aktivasi saat tagihan lunas, dan
 * peralihan harian aktif → tenggang → terbatas → berhenti.
 *
 *   uji_coba ──lunas──▶ aktif ──berakhir tanpa bayar──▶ tenggang (7 hari)
 *       │                 ▲                                  │
 *       └─lewat─▶ berhenti │◀──────────lunas─────────────────┤
 *                 ▲        │                                 ▼
 *                 └────────┴──── 30 hari ───────────── terbatas (hanya baca)
 *
 * `berhenti` = kembali Bronze. Data workspace TIDAK dihapus.
 */
final class Siklus
{
    /**
     * Aktifkan isi tagihan membership yang baru lunas. Dipanggil HANYA
     * dari Pembelian::tandaiLunas — sesudah admin memverifikasi bukti
     * atau webhook gateway yang tanda tangan & nominalnya sah.
     *
     * Idempoten per tagihan: tagihan yang sudah pernah mengaktifkan
     * (riwayat dengan pesanan_id-nya) tidak mengaktifkan dua kali.
     */
    public static function aktifkan(Pesanan $p, ?User $oleh = null): ?Langganan
    {
        if (! $p->tagihanLangganan() || ! $p->company_id) return null;

        return DB::transaction(function () use ($p, $oleh) {
            if (Riwayat::query()->where('pesanan_id', $p->id)->exists()) {
                return $p->langganan ?? Langganan::hidupUntuk($p->company_id);
            }

            $rencana = (array) ($p->rencana ?? []);
            $sumber = $oleh ? 'admin' : 'webhook';
            $l = $p->langganan_id ? Langganan::query()->lockForUpdate()->find($p->langganan_id) : null;

            $hasil = match ($p->jenis_tagihan) {
                Pesanan::LANGGANAN_BARU => self::langgananBaru($p, $rencana, $oleh, $sumber),
                Pesanan::PERPANJANGAN   => $l ? self::perpanjang($l, $p, $rencana, $sumber, $oleh) : null,
                Pesanan::UPGRADE        => $l ? self::upgrade($l, $p, $rencana, $sumber, $oleh) : null,
                Pesanan::TAMBAHAN       => $l ? self::tambahan($l, $p, $rencana, $sumber, $oleh) : null,
                default => null,
            };

            Hak::lupakan();

            /* Paket yang baru aktif dapat memuat modul audit: pemiliknya langsung
               dapat mengisi audit, tanpa menunggu admin (Update 31). */
            if ($hasil?->company) PeranWorkspace::selaraskan($hasil->company);

            return $hasil;
        });
    }

    private static function langgananBaru(Pesanan $p, array $r, ?User $oleh, string $sumber): ?Langganan
    {
        $paket = Paket::kode((string) ($r['paket'] ?? ''));
        if (! $paket) return null;

        $siklus = in_array($r['siklus'] ?? '', ['bulanan', 'tahunan'], true) ? $r['siklus'] : 'bulanan';

        /* Langganan hidup yang ada (uji coba, terbatas, dsb.) diubah di
           tempat, bukan ditumpuk: satu langganan hidup per workspace. */
        $l = Langganan::query()->lockForUpdate()
            ->where('company_id', $p->company_id)->whereIn('status', Langganan::HIDUP)
            ->latest('id')->first();
        $lama = $l?->paket_id;

        /* Paket & siklus yang sama sudah aktif (mis. dua tagihan terbayar):
           periode baru menyambung, bukan menimpa hari yang sudah dibayar. */
        $mulai = ($l && $l->status === Langganan::AKTIF && $l->paket_id === $paket->id
            && $l->siklus === $siklus && $l->berakhir->isFuture()) ? $l->berakhir->copy() : today();
        $berakhir = $mulai->copy()->addMonthsNoOverflow(Tagihan::BULAN[$siklus]);

        $l ??= new Langganan(['company_id' => $p->company_id, 'dibuat_oleh' => $p->user_id]);
        $l->fill([
            'paket_id' => $paket->id, 'siklus' => $siklus, 'status' => Langganan::AKTIF,
            'mulai' => $mulai, 'berakhir' => $berakhir,
            'tenggang_sampai' => null, 'terbatas_sampai' => null,
            'perpanjang_otomatis' => true,
            'paket_berikutnya_id' => null, 'siklus_berikutnya' => null,
            'pesanan_terakhir_id' => $p->id,
        ])->save();

        // Modul audit pilihan: tepat sebanyak kuota paket, dari rencana tagihan.
        self::aturModulPilihan($l, $paket, (array) ($r['modul'] ?? []));

        foreach ((array) ($r['tambahan'] ?? []) as $kode) {
            self::pasangTambahan($l, (string) $kode, $p);
        }

        $p->forceFill(['langganan_id' => $l->id])->save();

        Riwayat::catat($l, 'beli', [
            'user_id' => $p->user_id, 'paket_lama_id' => $lama, 'paket_baru_id' => $paket->id,
            'pesanan_id' => $p->id, 'oleh' => $sumber,
            'data' => ['siklus' => $siklus, 'total' => $p->total, 'oleh_id' => $oleh?->id],
        ]);

        return $l;
    }

    private static function perpanjang(Langganan $l, Pesanan $p, array $r, string $sumber, ?User $oleh): Langganan
    {
        $paketBaru = Paket::kode((string) ($r['paket'] ?? '')) ?? $l->paket;
        $siklus = in_array($r['siklus'] ?? '', ['bulanan', 'tahunan'], true) ? $r['siklus'] : $l->siklus;
        $bulan = Tagihan::BULAN[$siklus] ?? 1;

        /* Masih aktif/tenggang: periode baru menyambung dari tanggal
           berakhir lama (tidak ada hari yang hilang atau terbayar dua
           kali). Terbatas/berhenti: mulai hari bayar. */
        $mulai = in_array($l->status, [Langganan::AKTIF, Langganan::TENGGANG], true)
            ? $l->berakhir->copy() : today();
        $lama = $l->paket_id;

        $l->fill([
            'paket_id' => $paketBaru->id, 'siklus' => $siklus, 'status' => Langganan::AKTIF,
            'mulai' => $mulai, 'berakhir' => $mulai->copy()->addMonthsNoOverflow($bulan),
            'tenggang_sampai' => null, 'terbatas_sampai' => null,
            'paket_berikutnya_id' => null, 'siklus_berikutnya' => null,
            'pesanan_terakhir_id' => $p->id,
        ])->save();

        if ($lama !== $paketBaru->id) {
            self::aturModulPilihan($l, $paketBaru, self::modulPilihan($l));

            // Paket tarif tetap yang tidak ikut ditagih (turun ke Silver) berakhir.
            $ikut = (array) ($r['tambahan_ikut'] ?? []);
            $l->tambahan()->whereNull('berakhir')->get()
                ->reject(fn ($t) => in_array($t->kode, $ikut, true))
                ->each(fn ($t) => $t->update(['berakhir' => $mulai->copy()->subDay()]));
        }

        Riwayat::catat($l, $lama !== $paketBaru->id ? 'downgrade' : 'perpanjang', [
            'user_id' => $p->user_id, 'paket_lama_id' => $lama, 'paket_baru_id' => $paketBaru->id,
            'pesanan_id' => $p->id, 'oleh' => $sumber,
            'data' => ['berakhir' => $l->berakhir->toDateString(), 'oleh_id' => $oleh?->id],
        ]);

        return $l;
    }

    private static function upgrade(Langganan $l, Pesanan $p, array $r, string $sumber, ?User $oleh): Langganan
    {
        $baru = Paket::kode((string) ($r['paket'] ?? ''));
        if (! $baru) return $l;

        $siklus = in_array($r['siklus'] ?? '', ['bulanan', 'tahunan'], true) ? $r['siklus'] : $l->siklus;
        $lama = $l->paket_id;
        $ubah = ['paket_id' => $baru->id, 'status' => Langganan::AKTIF,
            'tenggang_sampai' => null, 'terbatas_sampai' => null, 'pesanan_terakhir_id' => $p->id];

        // Ke tahunan: periode baru 12 bulan mulai hari lunas (sisa lama sudah dikreditkan).
        if ($siklus !== $l->siklus) {
            $ubah += ['siklus' => $siklus, 'mulai' => today(),
                'berakhir' => today()->addMonthsNoOverflow(Tagihan::BULAN[$siklus] ?? 12)];
        }

        $l->fill($ubah)->save();
        self::aturModulPilihan($l, $baru, self::modulPilihan($l));

        Riwayat::catat($l, 'upgrade', [
            'user_id' => $p->user_id, 'paket_lama_id' => $lama, 'paket_baru_id' => $baru->id,
            'pesanan_id' => $p->id, 'oleh' => $sumber,
            'data' => ['siklus' => $siklus, 'total' => $p->total, 'oleh_id' => $oleh?->id],
        ]);

        return $l;
    }

    private static function tambahan(Langganan $l, Pesanan $p, array $r, string $sumber, ?User $oleh): Langganan
    {
        foreach ((array) ($r['tambahan'] ?? []) as $kode) {
            self::pasangTambahan($l, (string) $kode, $p);
        }

        Riwayat::catat($l, 'tambahan', [
            'user_id' => $p->user_id, 'pesanan_id' => $p->id, 'oleh' => $sumber,
            'data' => ['tambahan' => array_values((array) ($r['tambahan'] ?? [])), 'oleh_id' => $oleh?->id],
        ]);

        return $l;
    }

    /** Tambahan berlaku selama langganannya (berakhir null = ikut periode, diperpanjang bersamanya). */
    private static function pasangTambahan(Langganan $l, string $kode, Pesanan $p): void
    {
        if (! isset(Katalog::PAKET_TAMBAHAN[$kode]) && ! isset(Katalog::TAMBAHAN_LAIN[$kode])) return;

        $ada = $l->tambahan()->where('kode', $kode)
            ->where(fn ($q) => $q->whereNull('berakhir')->orWhere('berakhir', '>=', today()))->exists();
        if ($ada) return;

        $def = Katalog::PAKET_TAMBAHAN[$kode] ?? Katalog::TAMBAHAN_LAIN[$kode];
        $item = $p->items()->get()->first(fn ($i) => Tagihan::produkTambahan($kode)?->id === $i->produk_id);

        Tambahan::create([
            'langganan_id' => $l->id, 'kode' => $kode, 'jumlah' => 1,
            'harga_satuan' => (int) $def['harga'], 'minimum' => $def['minimum'] ?? null,
            'mulai' => today(), 'berakhir' => null, 'item_id' => $item?->id,
        ]);
    }

    /** @return list<string> */
    public static function modulPilihan(Langganan $l): array
    {
        return $l->modul()->where('sumber', 'pilihan')
            ->where(fn ($q) => $q->whereNull('berakhir')->orWhere('berakhir', '>=', today()))
            ->orderBy('id')->pluck('modul')->all();
    }

    /**
     * Tetapkan modul audit pilihan sesuai kuota paket. Kuota 6 (Diamond)
     * atau -1 tidak memerlukan pilihan — semua modul sudah '1' di matriks.
     * Kelebihan dipotong; kekurangan diisi SMKP lalu urutan katalog.
     *
     * @param  list<string>  $diminta
     */
    public static function aturModulPilihan(Langganan $l, Paket $paket, array $diminta): void
    {
        $kuota = (int) (Katalog::paket()[$paket->kode]['fitur']['kuota.modul_audit'] ?? 0);
        $semua = array_keys(Katalog::AUDIT);
        $sekarang = self::modulPilihan($l);

        if ($kuota < 0 || $kuota >= count($semua) || $kuota === 0) {
            // Tidak ada pilihan yang bermakna — tutup yang lama.
            $l->modul()->where('sumber', 'pilihan')->whereNull('berakhir')->update(['berakhir' => today()->subDay()]);

            return;
        }

        $pilih = array_values(array_unique(array_filter($diminta, fn ($m) => in_array($m, $semua, true))));
        foreach (array_merge($sekarang, $semua) as $m) {
            if (count($pilih) >= $kuota) break;
            if (! in_array($m, $pilih, true)) $pilih[] = $m;
        }
        $pilih = array_slice($pilih, 0, $kuota);

        foreach ($sekarang as $m) {
            if (! in_array($m, $pilih, true)) {
                $l->modul()->where('sumber', 'pilihan')->where('modul', $m)->whereNull('berakhir')
                    ->update(['berakhir' => today()->subDay()]);
            }
        }

        foreach ($pilih as $m) {
            if (in_array($m, $sekarang, true)) continue;
            LanggananModul::create([
                'langganan_id' => $l->id, 'modul' => $m, 'sumber' => 'pilihan', 'mulai' => today(),
                'berakhir' => null, 'dikunci_sampai' => today()->addDays((int) config('anggota.kunci_modul_hari', 30)),
            ]);
        }
    }

    /**
     * Ganti satu modul audit pilihan (pemilik, dari /langganan). Ditolak
     * selama modul lama masih terkunci (kunci_modul_hari sejak dipilih).
     */
    public static function gantiModul(Langganan $l, string $dari, string $ke, User $oleh): ?string
    {
        if (! isset(Katalog::AUDIT[$ke])) return 'Modul tujuan tidak dikenal.';

        $baris = $l->modul()->where('sumber', 'pilihan')->where('modul', $dari)->whereNull('berakhir')->first();
        if (! $baris) return 'Modul asal bukan modul pilihan langganan ini.';
        if (in_array($ke, self::modulPilihan($l), true)) return 'Modul tujuan sudah termasuk.';
        if ($baris->dikunci_sampai && $baris->dikunci_sampai->isFuture()) {
            return 'Modul ini baru dapat diganti mulai '.$baris->dikunci_sampai->translatedFormat('j F Y').'.';
        }

        DB::transaction(function () use ($l, $baris, $dari, $ke, $oleh) {
            $baris->update(['berakhir' => today()->subDay()]);
            LanggananModul::create([
                'langganan_id' => $l->id, 'modul' => $ke, 'sumber' => 'pilihan', 'mulai' => today(),
                'dikunci_sampai' => today()->addDays((int) config('anggota.kunci_modul_hari', 30)),
            ]);
            Riwayat::catat($l, 'modul', ['user_id' => $oleh->id, 'oleh' => 'user',
                'data' => ['dari' => $dari, 'ke' => $ke]]);
        });
        Hak::lupakan();

        return null;
    }

    /**
     * Peralihan harian (`anggota:siklus`, 00:10). Aman dijalankan
     * berulang dan menyusul hari yang terlewat: setiap langkah membaca
     * keadaan, bukan tanggal persis.
     *
     * @return array<string,int> jumlah per langkah
     */
    public static function jalankan(?Carbon $hari = null): array
    {
        $hari = ($hari ?? today())->copy()->startOfDay();
        $n = ['tagihan' => 0, 'tenggang' => 0, 'terbatas' => 0, 'berhenti' => 0, 'uji_coba_habis' => 0];

        // 1. Tagihan perpanjangan H-14 (atau sejak itu bila penjadwal terlewat).
        $batas = $hari->copy()->addDays((int) config('anggota.tagih_sebelum_hari', 14));
        Langganan::query()->with(['paket', 'company'])
            ->where('status', Langganan::AKTIF)->where('perpanjang_otomatis', true)
            ->where('siklus', '!=', 'kontrak')
            ->whereDate('berakhir', '<=', $batas)->whereDate('berakhir', '>=', $hari)
            ->eachById(function (Langganan $l) use (&$n) {
                $ada = Pesanan::query()->where('langganan_id', $l->id)->where('jenis_tagihan', Pesanan::PERPANJANGAN)
                    ->whereDate('periode_mulai', $l->berakhir)->exists();
                if ($ada) return;
                if ($p = Tagihan::perpanjangan($l)) {
                    $n['tagihan']++;
                    Surel::kabari(Surel::TAGIHAN, $l, $p);
                }
            });

        // 2. Aktif yang lewat berakhir → tenggang.
        Langganan::query()->where('status', Langganan::AKTIF)->whereDate('berakhir', '<', $hari)
            ->eachById(function (Langganan $l) use (&$n) {
                $l->update(['status' => Langganan::TENGGANG,
                    'tenggang_sampai' => $l->berakhir->copy()->addDays((int) config('anggota.tenggang_hari', 7))]);
                Riwayat::catat($l, 'tenggang', ['data' => ['sampai' => $l->tenggang_sampai->toDateString()]]);
                Surel::kabari(Surel::TENGGANG, $l, null, $l->tenggang_sampai->toDateString());
                $n['tenggang']++;
            });

        // 3. Tenggang yang habis → terbatas (hanya baca + ekspor).
        Langganan::query()->where('status', Langganan::TENGGANG)->whereDate('tenggang_sampai', '<', $hari)
            ->eachById(function (Langganan $l) use (&$n) {
                $l->update(['status' => Langganan::TERBATAS,
                    'terbatas_sampai' => $l->tenggang_sampai->copy()->addDays((int) config('anggota.terbatas_hari', 30))]);
                Riwayat::catat($l, 'terbatas', ['data' => ['sampai' => $l->terbatas_sampai->toDateString()]]);
                Surel::kabari(Surel::TERBATAS, $l, null, $l->terbatas_sampai->toDateString());
                $n['terbatas']++;
            });

        // 4. Terbatas yang habis → berhenti (kembali Bronze).
        Langganan::query()->where('status', Langganan::TERBATAS)->whereDate('terbatas_sampai', '<', $hari)
            ->eachById(function (Langganan $l) use (&$n) {
                self::hentikan($l, 'terbatas_habis');
                $n['berhenti']++;
            });

        // 5. Uji coba yang lewat tanpa bayar → berhenti.
        Langganan::query()->where('status', Langganan::UJI_COBA)->whereDate('berakhir', '<', $hari)
            ->eachById(function (Langganan $l) use (&$n) {
                self::hentikan($l, 'uji_coba_habis');
                $n['uji_coba_habis']++;
            });

        /* 6. Pengingat (Update 30): uji coba H-3; perpanjangan H-7 dan H-1.
              Kunci surel memuat tanggal berakhir, jadi periode berikutnya
              mendapat pengingatnya sendiri, dan periode yang sama tidak
              pernah diingatkan dua kali. */
        Langganan::query()->with(['paket', 'company.pemilik'])->where('status', Langganan::UJI_COBA)
            ->whereDate('berakhir', '>=', $hari)->whereDate('berakhir', '<=', $hari->copy()->addDays(3))
            ->eachById(fn (Langganan $l) => Surel::kabari(Surel::UJI_COBA_H3, $l, null, $l->berakhir->toDateString()));

        Langganan::query()->with(['paket', 'company.pemilik'])->where('status', Langganan::AKTIF)
            ->where('siklus', '!=', 'kontrak')
            ->whereDate('berakhir', '>=', $hari)->whereDate('berakhir', '<=', $hari->copy()->addDays(7))
            ->eachById(function (Langganan $l) use ($hari) {
                $besok = $l->berakhir->lte($hari->copy()->addDay());
                Surel::kabari($besok ? Surel::PENGINGAT_H1 : Surel::PENGINGAT_H7, $l, null, $l->berakhir->toDateString());
            });

        // 7. Peran pemilik workspace mengikuti modul audit paketnya (Update 31).
        $n['peran'] = PeranWorkspace::selaraskanSemua();

        // 8. Surel yang kemarin gagal terkirim (server surel sedang turun).
        $n['surel_ulang'] = Surel::ulangi();

        Hak::lupakan();

        return $n;
    }

    public static function hentikan(Langganan $l, string $alasan, ?User $oleh = null): void
    {
        $l->update(['status' => Langganan::BERHENTI]);
        Riwayat::catat($l, 'berhenti', ['user_id' => $oleh?->id, 'oleh' => $oleh ? 'admin' : 'sistem',
            'data' => ['alasan' => $alasan]]);

        /* Uji coba yang habis tanpa pembayaran: penawaran lanjut personal
           terbit lebih dulu, supaya surelnya ikut memuat kodenya (Update 33). */
        if ($alasan === 'uji_coba_habis') Konversi::tawarkanLanjut($l);

        Surel::kabari($alasan === 'uji_coba_habis' ? Surel::UJI_COBA_HABIS : Surel::BERHENTI, $l, null, today()->toDateString());

        // Tagihan perpanjangan yang masih terbuka tidak lagi bermakna.
        Pesanan::query()->where('langganan_id', $l->id)
            ->where('jenis_tagihan', Pesanan::PERPANJANGAN)
            ->where('status', Pesanan::MENUNGGU_BAYAR)
            ->eachById(fn (Pesanan $p) => $p->forceFill(['status' => Pesanan::BATAL])->save());

        Hak::lupakan();
    }

    /**
     * Berikan paket secara manual (admin platform): pelanggan kontrak
     * VVIP, pelanggan lama yang pindah ke Cloud, atau kompensasi.
     * Tanpa tagihan; dicatat di riwayat sebagai ubah_admin.
     */
    public static function berikan(Company $c, Paket $paket, string $siklus, Carbon $berakhir, ?User $oleh, string $alasan): Langganan
    {
        return DB::transaction(function () use ($c, $paket, $siklus, $berakhir, $oleh, $alasan) {
            $l = Langganan::query()->lockForUpdate()->where('company_id', $c->id)
                ->whereIn('status', Langganan::HIDUP)->latest('id')->first();
            $lama = $l?->paket_id;

            $l ??= new Langganan(['company_id' => $c->id, 'dibuat_oleh' => $oleh?->id]);
            $l->fill([
                'paket_id' => $paket->id, 'siklus' => $siklus, 'status' => Langganan::AKTIF,
                'mulai' => $l->exists ? $l->mulai : today(), 'berakhir' => $berakhir,
                'tenggang_sampai' => null, 'terbatas_sampai' => null,
                // Kontrak tidak diperpanjang otomatis lewat tagihan bulanan.
                'perpanjang_otomatis' => $siklus !== 'kontrak',
            ])->save();

            self::aturModulPilihan($l, $paket, self::modulPilihan($l));

            Riwayat::catat($l, 'ubah_admin', ['user_id' => $oleh?->id, 'oleh' => 'admin',
                'paket_lama_id' => $lama, 'paket_baru_id' => $paket->id,
                'data' => ['siklus' => $siklus, 'berakhir' => $berakhir->toDateString(), 'alasan' => $alasan]]);

            Hak::lupakan();
            if ($l->company) PeranWorkspace::selaraskan($l->company);

            return $l;
        });
    }
}
