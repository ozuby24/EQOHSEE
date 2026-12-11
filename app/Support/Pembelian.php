<?php

namespace App\Support;

use App\Models\Pembelian\{Item, Lisensi, Penawaran, Pesanan, Produk};
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Aturan pembelian: menyusun tagihan, dan menerbitkan lisensinya.
 *
 * ── HARGA DIAMBIL DARI BASIS DATA, TITIK ──
 *
 * `buat()` hanya menerima daftar ID produk dan jumlahnya. Harga tidak
 * pernah ikut dikirim dari layar, dan bahkan tidak dibaca dari
 * permintaan sama sekali. Sekali harga boleh datang dari klien, memesan
 * sepuluh aplikasi seharga nol rupiah cukup dengan menyunting satu
 * medan tersembunyi — dan tagihannya akan terlihat wajar sepenuhnya di
 * layar admin, sebab angka nol itu memang yang tersimpan.
 *
 * ── LISENSI TERBIT SEKALI, DAN HANYA SESUDAH LUNAS ──
 *
 * `terbitkanLisensi()` melewati produk yang lisensinya sudah ada pada
 * pesanan itu. Tanpa itu, menekan tombol verifikasi dua kali — atau
 * menyegarkan halaman sesudahnya — menerbitkan dua lisensi untuk satu
 * pembayaran, dan yang kedua tidak dapat dibedakan dari yang sah.
 */
final class Pembelian
{
    /** @return array<string, list<Produk>> katalog per jenis */
    public static function katalog(): array
    {
        return Produk::aktif()
            ->whereNotIn('jenis', [Produk::PAKET_ANGGOTA, Produk::TAMBAHAN])
            ->orderBy('urutan')->orderBy('nama')->get()
            ->groupBy('jenis')->map->values()->all();
    }

    /**
     * Susun tagihan dari daftar produk.
     *
     * @param  array<int,int>  $jumlahPerProduk  id produk => banyaknya
     * @param  array<int,array{cpu?:int,ram?:int}>  $spesifikasi  id produk => spesifikasi
     *         server yang dipilih; hanya berlaku bagi butir yang dapat diatur
     * @param  array<string,mixed>  $penyesuaian  diskon_jenis, diskon_bp, diskon_nominal,
     *         diskon_label, ppn_bp. HANYA dari alat admin: tagihan publik tidak pernah
     *         meneruskannya, jadi pembeli tidak dapat memberi diskon pada dirinya sendiri.
     */
    public static function buat(array $pembeli, array $jumlahPerProduk, ?User $oleh = null, array $spesifikasi = [], array $penyesuaian = []): Pesanan
    {
        $pesanan = new Pesanan($pembeli);
        $pesanan->dibuat_oleh = $oleh?->getKey();
        $pesanan->forceFill(array_intersect_key($penyesuaian, array_flip([
            'diskon_jenis', 'diskon_bp', 'diskon_nominal', 'diskon_label', 'ppn_bp',
        ])));
        $pesanan->save();

        /* Nomor terbit SESUDAH tersimpan supaya idnya sudah ada.
           Nomor yang dibentuk sebelum penyimpanan harus menebak id
           berikutnya, dan tebakan itu meleset begitu dua orang memesan
           pada detik yang sama. */
        NomorRegister::terbitkan($pesanan, 'no_pesanan',
            fn ($p) => NomorRegister::berawalan('INV', $p->id));

        foreach ($jumlahPerProduk as $produkId => $jumlah) {
            $jumlah = max(1, (int) $jumlah);
            $produk = Produk::aktif()->find($produkId);

            /* Produk yang tidak aktif atau tidak ada DILEWATI diam-diam,
               bukan membatalkan seluruh pesanan. Katalog dapat berubah
               di antara saat halaman dibuka dan saat tombolnya ditekan,
               dan menggugurkan seluruh pesanan karena satu butir yang
               baru saja dinonaktifkan menghukum pembeli atas keputusan
               penjualnya. */
            if (! $produk) continue;

            /* Pemeliharaan tidak pernah diterima dari layar: banyaknya
               kelipatan dihitung di bawah dari modul pesanan ini sendiri.
               Diterima dari layar, satu angka yang disunting cukup untuk
               memelihara tiga puluh modul seharga satu kelipatan. */
            if ($produk->jenis === Produk::PEMELIHARAAN) continue;

            /* Paket membership Cloud dan tambahannya hanya ditagih lewat
               Anggota\Tagihan — yang menulis rencana aktivasinya. Masuk
               lewat sini, ia terbayar tanpa langganan yang menyala. */
            if (in_array($produk->jenis, [Produk::PAKET_ANGGOTA, Produk::TAMBAHAN], true)) continue;

            /* Spesifikasi hanya bermakna bagi server yang dapat diatur.
               Untuk butir lain diabaikan, bukan ditolak — sama seperti
               produk yang tidak aktif di atas. */
            $atur = $produk->dapatDiatur();
            $cpu  = $atur ? (int) ($spesifikasi[$produkId]['cpu'] ?? Produk::CPU_DASAR) : null;
            $ram  = $atur ? (int) ($spesifikasi[$produkId]['ram'] ?? Produk::RAM_DASAR) : null;

            Item::create([
                'pesanan_id' => $pesanan->id,
                'produk_id'  => $produk->id,
                'nama'       => $atur ? $produk->namaDenganSpesifikasi($cpu, $ram) : $produk->nama,

                /* Harga SATU butir sesuai spesifikasinya, sehingga
                   harga × banyaknya tetap sama dengan subtotalnya pada
                   setiap tagihan yang dicetak. */
                'harga'      => $atur ? $produk->hargaSatuan($cpu, $ram) : $produk->harga,
                'harga_cpu'  => $atur ? $produk->harga_cpu : null,
                'harga_ram'  => $atur ? $produk->harga_ram : null,
                'cpu'        => $cpu,
                'ram'        => $ram,

                /* Ikut disalin, seperti harganya. Tanpa angka ini,
                   subtotal yang tersimpan tidak dapat lagi diterangkan
                   dari data mana pun yang masih ada begitu harga
                   tambahannya diubah — dan tagihan yang totalnya tidak
                   dapat diterangkan adalah tagihan yang tidak dapat
                   dipertanggungjawabkan kepada pembelinya. */
                'harga_tambahan' => $produk->harga_tambahan,

                'masa_bulan' => $produk->masa_bulan,
                'jumlah'     => $jumlah,

                /* Dihitung Produk::subtotal, bukan dikalikan di sini.
                   Perkalian yang ditulis ulang di tempat kedua akan
                   melewatkan harga bertingkatnya, dan tagihannya tetap
                   terlihat wajar — hanya angkanya yang salah. */
                'subtotal'   => $atur ? $produk->subtotal($jumlah, $cpu, $ram) : $produk->subtotal($jumlah),
            ]);
        }

        self::tambahPemeliharaan($pesanan);

        $pesanan->hitungUlang();

        return $pesanan->refresh();
    }

    /**
     * Terbitkan tagihan dari sebuah surat penawaran, apa adanya.
     *
     * ── DISALIN, BUKAN DIHITUNG ULANG ──
     *
     * Baris surat (nama, harga satuan, spesifikasi, jumlah, subtotal) disalin
     * ke baris tagihan, termasuk harga yang ditimpa penjual dan baris
     * ketikan sendiri. Dihitung ulang dari daftar harga hari ini, tagihannya
     * bisa lebih mahal atau lebih murah dari yang disetujui calon pembeli.
     * Diskon dan PPN ikut sebagai masukan yang sama, lewat rumus yang sama
     * (PenawaranHarga::angka), dan total tagihan diperiksa SAMA dengan total
     * surat sebelum disimpan: selisih satu rupiah menggagalkan penerbitan,
     * bukan lolos diam-diam.
     *
     * ── SATU SURAT, SATU TAGIHAN HIDUP ──
     *
     * Surat yang sudah punya tagihan yang belum dibatalkan atau kedaluwarsa
     * tidak ditagih lagi; kalau tidak, satu klik ganda menagih pembeli dua kali.
     * Surat yang ditagih dianggap disetujui, sehingga yang berstatus terkirim
     * ikut ditandai disetujui dalam transaksi yang sama.
     *
     * @throws ValidationException bila surat belum dapat ditagih
     */
    public static function dariPenawaran(Penawaran $surat, ?User $oleh = null, ?int $companyId = null): Pesanan
    {
        return DB::transaction(function () use ($surat, $oleh, $companyId) {
            /* Dikunci dan dibaca ulang: status dan tagihan yang dilihat layar
               boleh sudah berubah saat tombolnya ditekan. */
            $p = Penawaran::query()->whereKey($surat->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($p->status, [Penawaran::TERKIRIM, Penawaran::DISETUJUI], true)) {
                throw ValidationException::withMessages(['penawaran' => 'Hanya surat yang sudah dikirim atau disetujui yang dapat ditagih. '
                    .'Surat '.strtolower(Penawaran::LABEL[$p->status] ?? $p->status).' belum final.']);
            }

            if ($p->keadaan() === Penawaran::KEDALUWARSA) {
                throw ValidationException::withMessages(['penawaran' => 'Masa berlaku surat ini sudah lewat, harganya tidak dijamin lagi. '
                    .'Tarik ke draf lalu perpanjang tanggalnya, atau gandakan.']);
            }

            if ($ada = $p->tagihanAktif()) {
                throw ValidationException::withMessages(['penawaran' => 'Surat ini sudah ditagih sebagai '
                    .($ada->no_pesanan ?? '#'.$ada->id).'. Batalkan tagihan itu dulu bila perlu menerbitkan yang baru.']);
            }

            $pesanan = new Pesanan([
                'company_id'         => $companyId,
                'pembeli_nama'       => $p->penerima_nama,
                'pembeli_perusahaan' => $p->perusahaan,
                'pembeli_email'      => $p->email,
                'pembeli_telepon'    => $p->telepon,
                'catatan'            => 'Berdasarkan surat penawaran '.$p->nomor.'.',
            ]);
            $pesanan->dibuat_oleh = $oleh?->getKey();
            $pesanan->forceFill([
                'penawaran_id'   => $p->id,
                'diskon_jenis'   => $p->diskon_jenis,
                'diskon_bp'      => (int) $p->diskon_bp,
                'diskon_nominal' => (int) $p->diskon_nominal,
                'diskon_label'   => $p->diskon_label,
                'ppn_bp'         => (int) $p->ppn_bp,
            ])->save();

            NomorRegister::terbitkan($pesanan, 'no_pesanan',
                fn ($x) => NomorRegister::berawalan('INV', $x->id));

            /* Unik per (pesanan, produk): baris kedua untuk produk yang sama
               tetap masuk sebagai baris biasa tanpa produk, dan lisensinya
               memang terbit sekali per produk. */
            $dipakai = [];

            foreach ($p->items as $i) {
                $produkId = $i->produk_id !== null && ! in_array($i->produk_id, $dipakai, true) ? $i->produk_id : null;
                if ($produkId !== null) $dipakai[] = $produkId;

                Item::create([
                    'pesanan_id' => $pesanan->id, 'produk_id' => $produkId,
                    'nama' => $i->nama, 'harga' => $i->harga, 'harga_tambahan' => $i->harga_tambahan,
                    'cpu' => $i->cpu, 'ram' => $i->ram, 'masa_bulan' => $i->masa_bulan,
                    'jumlah' => $i->jumlah, 'subtotal' => $i->subtotal,
                ]);
            }

            $pesanan->hitungUlang();

            if ((int) $pesanan->total !== (int) $p->total) {
                throw ValidationException::withMessages(['penawaran' => 'Total tagihan ('.$pesanan->total
                    .') berbeda dari total surat ('.$p->total.'). Penerbitan dibatalkan; hubungi pengembang.']);
            }

            /* Dibaca ulang dulu: status bawaan basis data (draf) belum ada di model. */
            self::kirim($pesanan->refresh());

            /* Tenggat bayar mengikuti surat: "berlaku sampai" di surat
               penawaran adalah tanggal bayar yang dijanjikan ke pembeli,
               bukan 48 jam sejak tagihan dibuat. */
            if ($p->berlaku_sampai) {
                $pesanan->forceFill(['kedaluwarsa_pada' => $p->berlaku_sampai->copy()->endOfDay()])->save();
            }

            if ($p->status === Penawaran::TERKIRIM) $p->tandai(Penawaran::DISETUJUI);

            return $pesanan->refresh();
        });
    }

    /** Banyaknya modul dalam paket menyeluruh — daftar yang sama dengan yang dipajang etalase. */
    public static function modulPaket(): int
    {
        return count(Modules::perKunciMenu());
    }

    /**
     * Banyaknya modul yang dipelihara untuk sebuah pesanan.
     *
     * Paket menyeluruh membawa seluruh modulnya, per website. Aplikasi
     * satuan satu modul per butir — KECUALI bila paketnya ikut dipesan:
     * aplikasi itu sudah tercakup, dan menghitungnya lagi berarti
     * menagih pemeliharaan modul yang sama dua kali.
     */
    public static function modulPesanan(Pesanan $pesanan): int
    {
        $item = $pesanan->items()->with('produk')->get();

        $website = (int) $item->filter(fn (Item $i) => $i->produk?->jenis === Produk::WEBSITE)->sum('jumlah');
        if ($website > 0) return $website * self::modulPaket();

        return (int) $item->filter(fn (Item $i) => $i->produk?->jenis === Produk::APLIKASI)->sum('jumlah');
    }

    /**
     * Pemeliharaan tahun pertama, ditambahkan sendiri oleh peladen.
     *
     * Keputusan pemiliknya: Rp 2.000.000 untuk setiap kelipatan tiga modul
     * per tahun, di luar server. Ditambahkan di sini, bukan dipilih
     * pembeli, karena ia bagian dari harga modul yang dibeli — sama
     * seperti etalase yang menampilkannya sebagai baris tetap.
     */
    private static function tambahPemeliharaan(Pesanan $pesanan): void
    {
        $pelihara = Produk::aktif()->where('jenis', Produk::PEMELIHARAAN)->orderBy('urutan')->first();
        if (! $pelihara) return;

        $modul = self::modulPesanan($pesanan);
        $blok  = $pelihara->blokPemeliharaan($modul);
        if ($blok < 1) return;

        Item::create([
            'pesanan_id'     => $pesanan->id,
            'produk_id'      => $pelihara->id,
            'nama'           => $pelihara->nama.' — '.$modul.' modul',
            'harga'          => $pelihara->harga,
            'harga_tambahan' => null,
            'masa_bulan'     => $pelihara->masa_bulan,
            'jumlah'         => $blok,
            'subtotal'       => $pelihara->subtotal($blok),
        ]);
    }

    /**
     * Arus kas: yang sudah masuk, yang masih ditunggu, dan bulan ini.
     *
     * ── DIHITUNG DARI SELURUH TAGIHAN, BUKAN DARI YANG SEDANG TAMPIL ──
     *
     * Halaman tagihan punya penyaring status. Angka uang yang dihitung
     * dari baris yang sedang tampil akan berubah setiap kali penyaringnya
     * digeser — menyaring "Lunas" membuat piutangnya nol, menyaring
     * "Menunggu bayar" membuat pendapatannya nol. Yang membacanya tidak
     * melihat galat; ia melihat angka yang salah, pada halaman yang
     * dipakai memutuskan uang.
     *
     * ── YANG DIANGGAP MASIH AKAN MASUK ──
     *
     * Bukan sekadar "belum lunas". Tagihan yang lewat tenggat tetap
     * berstatus menunggu_bayar di basis data sampai pembersihnya
     * dijalankan, sedangkan daftarnya sudah menuliskannya sebagai
     * KEDALUWARSA — lihat Pesanan::keadaan(). Menghitungnya sebagai
     * piutang membuat panel uang berselisih dengan tabel tepat di
     * bawahnya, dan yang membacanya akan mempercayai angka yang lebih
     * besar.
     *
     * Menunggu verifikasi tetap dihitung: uangnya boleh jadi sudah
     * ditransfer, hanya buktinya yang belum diperiksa.
     *
     * ── KAPAN UANG DISEBUT MASUK ──
     *
     * Pada diverifikasi_pada — saat seseorang memeriksa bukti bayarnya —
     * bukan pada created_at. Tagihan yang terbit Desember dan dibayar
     * Januari adalah pendapatan Januari; memakai tanggal terbitnya
     * memindahkan uang ke bulan yang tidak pernah menerimanya.
     *
     * @return array<string, array{nilai: int, jumlah: int}>
     */
    public static function arusKas(): array
    {
        $kini = now();

        $hitung = fn ($q) => (array) $q
            ->selectRaw('COALESCE(SUM(total), 0) AS nilai, COUNT(*) AS jumlah')
            ->first()?->only(['nilai', 'jumlah']);

        $rapi = fn (array $a) => [
            'nilai'  => (int) ($a['nilai'] ?? 0),
            'jumlah' => (int) ($a['jumlah'] ?? 0),
        ];

        return [
            /* Pelunasan lewat gerbang SIMULASI (Update 35) bukan uang. */
            'masuk' => $rapi($hitung(
                Pesanan::query()->where('status', Pesanan::LUNAS)->bukanSimulasi()
            )),

            'ditunggu' => $rapi($hitung(
                Pesanan::query()->where(function ($q) use ($kini) {
                    $q->where('status', Pesanan::MENUNGGU_VERIFIKASI)
                        ->orWhere(function ($w) use ($kini) {
                            $w->where('status', Pesanan::MENUNGGU_BAYAR)
                                ->where(function ($e) use ($kini) {
                                    $e->whereNull('kedaluwarsa_pada')
                                        ->orWhere('kedaluwarsa_pada', '>=', $kini);
                                });
                        });
                })
            )),

            'bulanIni' => $rapi($hitung(
                Pesanan::query()->where('status', Pesanan::LUNAS)->bukanSimulasi()
                    ->whereBetween('diverifikasi_pada', [
                        $kini->copy()->startOfMonth(),
                        $kini->copy()->endOfMonth(),
                    ])
            )),

            /* Yang tidak akan pernah masuk: ditolak, dibatalkan, dan yang
               lewat tenggat. Ditampilkan supaya kebocoran penagihan
               terlihat sebagai angka, bukan disimpulkan dari selisih. */
            'hangus' => $rapi($hitung(
                Pesanan::query()->where(function ($q) use ($kini) {
                    $q->whereIn('status', [
                        Pesanan::DITOLAK, Pesanan::BATAL, Pesanan::KEDALUWARSA,
                    ])->orWhere(function ($w) use ($kini) {
                        $w->where('status', Pesanan::MENUNGGU_BAYAR)
                            ->whereNotNull('kedaluwarsa_pada')
                            ->where('kedaluwarsa_pada', '<', $kini);
                    });
                })
            )),
        ];
    }

    /**
     * Banyaknya tagihan per keadaan, dari SELURUH tagihan.
     *
     * Alasannya sama dengan arusKas(): angka ringkasan yang dihitung dari
     * baris yang sedang tampil berubah mengikuti penyaringnya.
     *
     * @return array<string, int>
     */
    public static function jumlahPerKeadaan(): array
    {
        $kini = now();

        $menungguBayar = Pesanan::where('status', Pesanan::MENUNGGU_BAYAR)
            ->where(function ($e) use ($kini) {
                $e->whereNull('kedaluwarsa_pada')->orWhere('kedaluwarsa_pada', '>=', $kini);
            })->count();

        return [
            Pesanan::MENUNGGU_BAYAR      => $menungguBayar,
            Pesanan::MENUNGGU_VERIFIKASI => Pesanan::where('status', Pesanan::MENUNGGU_VERIFIKASI)->count(),
            Pesanan::LUNAS               => Pesanan::where('status', Pesanan::LUNAS)->count(),
        ];
    }

    /**
     * Kirim tagihan: statusnya berpindah, dan tenggatnya mulai berjalan.
     *
     * Pesanan tanpa satu baris pun tidak dapat dikirim. Tagihan nol
     * rupiah yang dapat "dibayar" akan menerbitkan lisensi tanpa uang
     * masuk — dan karena angkanya memang nol, tidak ada yang janggal
     * terlihat di layar mana pun.
     */
    public static function kirim(Pesanan $pesanan): bool
    {
        if ($pesanan->items()->count() < 1) return false;
        if ($pesanan->status !== Pesanan::DRAF) return false;

        $pesanan->forceFill([
            'status' => Pesanan::MENUNGGU_BAYAR,
            'kedaluwarsa_pada' => now()->addHours(
                max(1, (int) config('pembelian.kedaluwarsa_jam', 48))),
        ])->save();

        return true;
    }

    /**
     * Tandai lunas dan terbitkan lisensinya.
     *
     * Pemanggilnya WAJIB sudah memastikan orang yang menekan berhak.
     * Kelas ini tidak memeriksa peran: memeriksanya di dua tempat
     * membuat salah satunya tertinggal saat aturannya berubah, dan yang
     * tertinggal biasanya yang tidak pernah dibaca lagi.
     */
    public static function tandaiLunas(Pesanan $pesanan, ?User $oleh): void
    {
        /* $oleh null = dikonfirmasi gateway pembayaran lewat webhook
           (tanda tangan dan jumlahnya sudah diperiksa pemanggilnya). */
        $pesanan->forceFill([
            'status' => Pesanan::LUNAS,
            'diverifikasi_oleh' => $oleh?->getKey(),
            'diverifikasi_pada' => now(),
            'alasan_tolak' => null,
        ])->save();

        /* Tagihan membership mengaktifkan langganan, bukan lisensi. */
        if ($pesanan->tagihanLangganan()) {
            $langganan = \App\Support\Anggota\Siklus::aktifkan($pesanan, $oleh);

            /* Kwitansi lewat surel (Update 30) — sesudah transaksi tersimpan:
               pembayaran yang dibatalkan transaksinya tidak boleh berterima kasih. */
            \Illuminate\Support\Facades\DB::afterCommit(fn () => \App\Support\Anggota\Surel::kabari(
                \App\Support\Anggota\Surel::LUNAS, $langganan, $pesanan->fresh() ?? $pesanan));

            return;
        }

        self::terbitkanLisensi($pesanan);
    }

    public static function tolak(Pesanan $pesanan, User $oleh, string $alasan): void
    {
        $pesanan->forceFill([
            'status' => Pesanan::DITOLAK,
            'diverifikasi_oleh' => $oleh->getKey(),
            'diverifikasi_pada' => now(),
            'alasan_tolak' => $alasan,
        ])->save();
    }

    /**
     * Terbitkan satu lisensi per baris tagihan, sekali saja.
     *
     * @return int jumlah lisensi baru
     */
    public static function terbitkanLisensi(Pesanan $pesanan): int
    {
        $sudah = $pesanan->lisensi()->pluck('produk_id')->filter()->all();
        $n = 0;

        foreach ($pesanan->items()->with('produk')->get() as $item) {
            if ($item->produk_id === null) continue;
            if (in_array($item->produk_id, $sudah, true)) continue;

            // Membership Cloud tidak pernah menjadi lisensi dedicated.
            if (in_array($item->produk?->jenis, [Produk::PAKET_ANGGOTA, Produk::TAMBAHAN], true)) continue;

            $mulai = Carbon::today();

            Lisensi::create([
                'pesanan_id'  => $pesanan->id,
                'produk_id'   => $item->produk_id,
                'company_id'  => $pesanan->company_id,
                'kunci'       => self::kunci(),
                'modul_kunci' => $item->produk?->modul_kunci,
                'mulai'       => $mulai,

                /* Nol bulan berarti selamanya, dan itu ditulis sebagai
                   null — bukan sebagai tanggal yang sangat jauh. Tanggal
                   jauh tetap tanggal, dan suatu hari ia lewat. */
                'berakhir'    => $item->masa_bulan > 0
                    ? $mulai->copy()->addMonthsNoOverflow($item->masa_bulan)
                    : null,
                'aktif'       => true,
            ]);

            $sudah[] = $item->produk_id;
            $n++;
        }

        return $n;
    }

    /**
     * Kunci lisensi yang dapat dibacakan lewat telepon.
     *
     * Tanpa huruf I, O, angka 1 dan 0 — keempatnya tertukar saat
     * didikte, dan kunci yang salah satu hurufnya keliru tidak dapat
     * dibedakan dari kunci palsu oleh orang yang menerimanya.
     */
    public static function kunci(): string
    {
        $abjad = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $blok = [];

        for ($b = 0; $b < 4; $b++) {
            $s = '';
            for ($i = 0; $i < 4; $i++) $s .= $abjad[random_int(0, strlen($abjad) - 1)];
            $blok[] = $s;
        }

        return implode('-', $blok);
    }

    /**
     * Keterangan tujuan pembayaran untuk satu tagihan.
     *
     * QRIS dinamis dicoba lebih dulu; bila kode statisnya belum diatur
     * atau tidak lolos pemeriksaan CRC, yang dipulangkan menyebutkan
     * SEBABNYA. Layar yang hanya menerima "tidak ada QR" akan menggambar
     * kotak kosong, dan yang membacanya menyimpulkan aplikasinya rusak
     * alih-alih konfigurasinya belum diisi.
     *
     * @return array<string,mixed>
     */
    public static function tujuanBayar(Pesanan $pesanan): array
    {
        $statis = trim((string) config('pembelian.qris_statis', ''));
        $bank   = config('pembelian.bank', []);

        $qris = [
            'ada'      => false,
            'payload'  => null,
            'dinamis'  => false,
            'merchant' => null,
            'sebab'    => null,
        ];

        if ($statis === '') {
            $qris['sebab'] = 'Kode QRIS belum diatur. Isi QRIS_STATIS pada berkas .env '
                .'dengan kode QRIS statis milik merchant.';
        } elseif (! Qris::sah($statis)) {
            $qris['sebab'] = 'Kode QRIS pada konfigurasi tidak lolos pemeriksaan CRC — '
                .'biasanya karena terpotong saat disalin. Salin ulang seluruh kodenya.';
        } else {
            $dinamis = Qris::dinamis($statis, (int) $pesanan->total);

            $qris = [
                'ada'      => true,
                'payload'  => $dinamis ?? $statis,
                'dinamis'  => $dinamis !== null,
                'merchant' => Qris::merchant($statis),
                'sebab'    => $dinamis === null
                    ? 'Nominal tidak dapat disisipkan ke kode ini — masukkan nominalnya sendiri saat memindai.'
                    : null,
            ];
        }

        return [
            'qris' => $qris,
            'bank' => [
                'nama'      => $bank['nama'] ?? null,
                'rekening'  => ($bank['rekening'] ?? '') !== '' ? $bank['rekening'] : null,
                'atasNama'  => ($bank['atas_nama'] ?? '') !== '' ? $bank['atas_nama'] : null,
                'ada'       => ($bank['rekening'] ?? '') !== '',
            ],
        ];
    }
}
