<?php

namespace App\Http\Controllers;

use App\Models\Pembelian\{Pembayaran, Penawaran, Pesanan, Produk};
use App\Support\{Berkas, Media, Modules, Pembelian, PengaturanPenawaran, Pillars, Waktu};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Pembelian website dan aplikasi di dalamnya.
 *
 * ── TIGA PINTU, DAN PENJAGAAN YANG BERBEDA-BEDA ──
 *
 * Katalog dan daftar tagihan hanya untuk pengguna yang masuk. Halaman
 * BAYAR terbuka tanpa login, sebab pembelinya belum tentu punya akun —
 * dan yang menjaganya token acak pada alamatnya, bukan sesi.
 *
 * Karena itu halaman bayar tidak boleh menampilkan apa pun di luar
 * tagihan itu sendiri: tanpa sesi, tidak ada yang dapat dipakai
 * memastikan siapa yang membuka. Yang tampil hanya nama pembeli, baris
 * tagihan, nilainya, dan cara membayar — tidak ada daftar tagihan lain,
 * tidak ada tautan ke bagian mana pun dari aplikasi.
 */
class PembelianController extends Controller
{
    /* ═══════════════════ katalog jual — tanpa login ═══════════════════ */

    /**
     * Etalase publik: apa yang dijual, berapa, dan bagaimana membelinya.
     *
     * ── TERBUKA, DAN MEMANG HARUS ──
     *
     * Yang membacanya calon pembeli yang belum punya akun. Katalog di
     * balik layar masuk hanya dapat dibaca orang yang sudah membeli —
     * yaitu satu-satunya orang yang tidak perlu membacanya.
     *
     * ── KARTUNYA TETAP UTUH MESKI HARGANYA BELUM DIISI ──
     *
     * Daftar aplikasinya digambar dari App\Support\Modules, bukan dari
     * baris produk. Digambar dari produk, katalog yang harganya belum
     * ditetapkan akan tampil sebagai halaman kosong — dan halaman kosong
     * terbaca sebagai perusahaan yang tidak punya apa-apa untuk dijual,
     * bukan sebagai harga yang belum diumumkan.
     *
     * Harganya menempel bila ada, dan hanya butir berharga yang dapat
     * dimasukkan ke pesanan. Yang belum berharga tampil apa adanya:
     * "hubungi untuk penawaran".
     */
    public function publik()
    {
        $produk = Produk::aktif()->get()->keyBy('modul_kunci');
        $paket  = Produk::aktif()->where('jenis', Produk::WEBSITE)
            ->orderBy('urutan')->first();

        /* Layanan tahunan ditampilkan berdampingan dengan paketnya, bukan
           disembunyikan di halaman lain. Biaya yang datang lagi setiap
           tahun dan baru diketahui sesudah menandatangani adalah biaya
           yang merusak kepercayaan, seberapa pun wajar angkanya. */
        $layanan = Produk::aktif()->where('jenis', Produk::LAYANAN)
            ->orderBy('urutan')->first();

        $pilar = Pillars::all();

        /* Foto lapangan per aspek, dipakai kartu pilar dan latar bagian
           paket. Diambil dari galeri yang sama dengan halaman depan —
           bukan berkas tersendiri — supaya etalase tidak memajang
           tambang yang berbeda dari yang dipajang beranda.

           Media::url() mengembalikan null bila berkasnya belum ditaruh,
           dan layar memakai null itu untuk menggambar gradien sebagai
           gantinya. Tanpa itu yang tampil bingkai gambar rusak — dan
           gambar rusak di halaman jual lebih buruk daripada tidak ada
           gambar sama sekali. */
        $foto = [];

        foreach (Media::galeri() as $g) {
            $foto[$g['aspek']] = Media::url($g['gambar']);
        }

        $aplikasi  = [];
        $terpakai  = [];

        foreach (Modules::perKunciMenu() as $kunci => $modul) {
            $p = $produk->get($kunci);
            $w = $pilar[$modul['pilar']] ?? $pilar['engineering'];

            $aplikasi[] = [
                /* Tanpa produk, idnya null — dan layar memakai null itu
                   untuk menentukan kartu mana yang punya tombol beli,
                   alih-alih memeriksa harga di dua tempat berbeda. */
                'id'    => $p?->id,
                'nama'  => $modul['nama'],
                'ket'   => $modul['ket'],
                'ikon'  => $modul['ikon'],
                'harga' => $p?->harga,
                'masa'  => $p?->masaBerlaku(),
                'pilar'      => $modul['pilar'],
                'pilarNama'  => $w['nama'],
                'pilarWarna' => $w['warna'],
                'pilarDeep'  => $w['deep'],
            ];

            $terpakai[$modul['pilar']] = true;
        }

        return Inertia::render('Pembelian/Etalase', [
            'paket' => $paket ? [
                'id'    => $paket->id,
                'nama'  => $paket->nama,
                'ket'   => $paket->keterangan,
                'harga' => $paket->harga,
                'harga_tambahan' => $paket->harga_tambahan,
                'masa'  => $paket->masaBerlaku(),
            ] : null,

            'layanan' => $layanan ? [
                'id'    => $layanan->id,
                'nama'  => $layanan->nama,
                'ket'   => $layanan->keterangan,
                'harga' => $layanan->harga,
                'masa'  => $layanan->masaBerlaku(),

                /* Batas dan tarif tambahan server — null bila tidak dapat
                   diatur. Layar menghitung dengan aturan yang sama
                   dengan yang menagih (hargaBertingkat.ts). */
                'aturan' => $layanan->aturanServer(),
            ] : null,

            'aplikasi' => $aplikasi,

            /* Pemeliharaan tahunan — per kelipatan modul, dihitung layar
               dengan aturan yang sama dengan yang menagih. */
            'pemeliharaan' => $this->pemeliharaan(),
            'modulPaket'   => Pembelian::modulPaket(),

            /* Hanya pilar yang benar-benar punya kartu. Chip saring untuk
               pilar kosong menyaring seluruh kartu menjadi tidak ada, dan
               yang membacanya menduga katalognya yang habis. */
            'pilar'    => collect($pilar)
                ->filter(fn ($w, $slug) => isset($terpakai[$slug]))
                ->map(fn ($w, $slug) => [
                    'nama'   => $w['nama'],
                    'ket'    => $w['ket'],
                    'warna'  => $w['warna'],
                    'deep'   => $w['deep'],
                    'light'  => $w['light'],
                    'ikon'   => $w['ikon'] ?? 'shield',
                    'foto'   => $foto[$slug] ?? null,
                    'jumlah' => collect($aplikasi)->where('pilar', $slug)->count(),
                ])->all(),

            'latar' => [
                'video'  => Media::heroVideo(),
                'poster' => Media::heroPoster(),
                'paket'  => $foto['engineering'] ?? Media::heroPoster(),
            ],

            /* Kosong bila tidak satu butir pun berharga — layar memakainya
               untuk menukar seluruh ajakan beli menjadi ajakan bertanya,
               bukan untuk menyembunyikan katalognya. */
            'adaHarga' => $paket !== null || $produk->isNotEmpty(),

            'kontak' => [
                'whatsapp' => (string) config('pembelian.kontak.whatsapp'),
                'email'    => (string) config('pembelian.kontak.email'),
                'lain'     => array_values(array_filter(array_map(
                    fn (array $k) => ($n = \App\Support\Ekspor::nomorWa($k['nomor'] ?? null)) ? ['nama' => (string) $k['nama'], 'whatsapp' => $n] : null,
                    (array) config('pembelian.kontak.whatsapp_lain', []),
                ))),
            ],

            'tahun' => now()->year,
        ]);
    }

    /**
     * Pesanan dari etalase publik.
     *
     * Terpisah dari `simpan()` karena UJUNGNYA berbeda, bukan karena
     * aturannya berbeda: pembeli publik tidak punya akun, jadi ia tidak
     * boleh dilempar ke layar kelola tagihan yang berada di balik login —
     * yang terjadi di sana bukan halaman tagihan melainkan halaman masuk,
     * tepat sesudah orangnya menekan "beli".
     *
     * Pembatasan lajunya dipasang pada rutenya. Tanpa itu, satu skrip
     * dapat menerbitkan ribuan tagihan semalaman; tidak satu pun berisi
     * uang, tetapi daftar tagihan yang sebenarnya tenggelam di baliknya.
     */
    public function pesanPublik(Request $request)
    {
        $data = $this->validasiPesanan($request);

        $pesanan = Pembelian::buat(
            $this->pembeli($data) + ['company_id' => $request->user()?->company_id],
            $data['produk'],
            $request->user(),
            $data['spesifikasi'] ?? [],
        );

        if ($pesanan->items()->count() < 1) {
            $pesanan->delete();

            return back()->withErrors(['produk' => self::TAK_TERSEDIA]);
        }

        Pembelian::kirim($pesanan);

        /* Ke halaman bayar lewat TOKEN — satu-satunya alamat pesanan yang
           terbuka tanpa login. */
        return redirect()->route('pembelian.bayar', $pesanan->token);
    }

    private const TAK_TERSEDIA = 'Tidak satu pun produk yang dipilih masih tersedia. '
        .'Muat ulang katalognya lalu pilih kembali.';

    /** @return array<string, mixed> */
    private function validasiPesanan(Request $request): array
    {
        return $request->validate([
            'pembeli_nama'       => ['required', 'string', 'max:150'],
            'pembeli_perusahaan' => ['nullable', 'string', 'max:150'],
            'pembeli_email'      => ['nullable', 'email', 'max:150'],
            'pembeli_telepon'    => ['nullable', 'string', 'max:40'],
            'catatan'            => ['nullable', 'string', 'max:2000'],

            /* Yang diterima hanya ID dan banyaknya. HARGA TIDAK PERNAH
               DITERIMA dari layar — lihat App\Support\Pembelian. */
            'produk'             => ['required', 'array', 'min:1'],
            'produk.*'           => ['integer', 'min:1', 'max:99'],

            /* Spesifikasi server yang dipilih, per id produk. Harganya
               TETAP dihitung di peladen dari tarif produknya — yang
               diterima dari layar hanya banyaknya vCPU dan GB RAM. */
            'spesifikasi'        => ['nullable', 'array'],
            'spesifikasi.*.cpu'  => ['nullable', 'integer', 'min:'.Produk::CPU_DASAR, 'max:'.Produk::CPU_MAKS],
            'spesifikasi.*.ram'  => ['nullable', 'integer', 'min:'.Produk::RAM_DASAR, 'max:'.Produk::RAM_MAKS],
        ], [
            'spesifikasi.*.cpu.*' => 'vCPU server harus antara '.Produk::CPU_DASAR.' dan '.Produk::CPU_MAKS.'.',
            'spesifikasi.*.ram.*' => 'RAM server harus antara '.Produk::RAM_DASAR.' dan '.Produk::RAM_MAKS.' GB.',
        ]);
    }

    /** @return array<string, mixed> */
    private function pembeli(array $data): array
    {
        return [
            'pembeli_nama'       => $data['pembeli_nama'],
            'pembeli_perusahaan' => $data['pembeli_perusahaan'] ?? null,
            'pembeli_email'      => $data['pembeli_email'] ?? null,
            'pembeli_telepon'    => $data['pembeli_telepon'] ?? null,
            'catatan'            => $data['catatan'] ?? null,
        ];
    }

    /* ═══════════════════ katalog dan tagihan ═══════════════════ */

    /**
     * Surat penawaran yang dapat ditagih sekarang: sudah dikirim atau
     * disetujui, masih berlaku, dan belum punya tagihan yang hidup. Sama
     * dengan syarat Pembelian::dariPenawaran, supaya pilihan di layar tidak
     * menawarkan surat yang pasti ditolak.
     *
     * @return list<array<string,mixed>>
     */
    private function penawaranDapatDitagih(): array
    {
        return Penawaran::query()
            ->whereIn('status', [Penawaran::TERKIRIM, Penawaran::DISETUJUI])
            ->orderByDesc('id')->limit(60)->get()
            ->filter(fn (Penawaran $s) => $s->keadaan() !== Penawaran::KEDALUWARSA && $s->tagihanAktif() === null)
            ->take(30)
            ->map(fn (Penawaran $s) => [
                'id' => $s->id, 'nomor' => $s->nomor,
                'penerima' => $s->perusahaan ?: $s->penerima_nama,
                'total' => (int) $s->total, 'statusLabel' => $s->keadaanLabel(),
            ])->values()->all();
    }

    public function katalog(Request $request)
    {
        $katalog = Pembelian::katalog();
        $admin = (bool) $request->user()?->isAdmin();

        return Inertia::render('Pembelian/Katalog', [
            'judul'    => 'Pembelian',
            'subjudul' => 'Website EQOHSEE dan aplikasi di dalamnya',

            /* Diskon dan penagihan dari surat penawaran hanya untuk admin. Di server
               dedicated halaman ini terbuka bagi pengguna biasa, yang tidak berhak
               memotong harganya sendiri. */
            'bisaDiskon'   => $admin,
            'ppnPersen'    => $admin ? (float) (PengaturanPenawaran::semua()['ppn_persen'] ?? 0) : 0,
            'penawaran'    => $admin ? $this->penawaranDapatDitagih() : [],

            'website'  => $this->barisProduk($katalog[Produk::WEBSITE] ?? []),
            'layanan'  => $this->barisProduk($katalog[Produk::LAYANAN] ?? []),
            'aplikasi' => $this->barisProduk($katalog[Produk::APLIKASI] ?? []),
            'pemeliharaan' => $this->pemeliharaan(),
            'modulPaket'   => Pembelian::modulPaket(),

            /* Katalog kosong disebut sebabnya, bukan dibiarkan sebagai
               halaman putih. Yang membacanya harus tahu bahwa yang
               kurang adalah datanya, bukan aplikasinya. */
            'kosong' => (! ($katalog[Produk::WEBSITE] ?? []))
                && (! ($katalog[Produk::LAYANAN] ?? []))
                && (! ($katalog[Produk::APLIKASI] ?? [])),
        ]);
    }

    /** Butir pemeliharaan tahunan yang berlaku, atau null bila tidak dijual. */
    private function pemeliharaan(): ?array
    {
        $p = Produk::aktif()->where('jenis', Produk::PEMELIHARAAN)->orderBy('urutan')->first();

        return $p ? [
            'id'           => $p->id,
            'nama'         => $p->nama,
            'ket'          => $p->keterangan,
            'harga'        => $p->harga,
            'modulPerBlok' => (int) ($p->modul_per_blok ?? 1),
            'masa'         => $p->masaBerlaku(),
        ] : null;
    }

    /** @param iterable<Produk> $daftar */
    private function barisProduk(iterable $daftar): array
    {
        return collect($daftar)->map(fn (Produk $p) => [
            'id'         => $p->id,
            'kode'       => $p->kode,
            'nama'       => $p->nama,
            'keterangan' => $p->keterangan,
            'harga'      => $p->harga,

            /* Ikut dikirim supaya layar menghitung dengan aturan yang
               SAMA dengan yang menagih. Tanpa angka ini, layar hanya
               bisa mengalikan — dan pembeli membaca total yang berbeda
               dari tagihan yang ia terima, tanpa satu pun galat yang
               menyebutkannya. */
            'harga_tambahan' => $p->harga_tambahan,
            'aturan'         => $p->aturanServer(),

            'masa'       => $p->masaBerlaku(),
        ])->values()->all();
    }

    /**
     * Diskon dan PPN tagihan buatan admin.
     *
     * Hanya admin. Pengguna biasa (halaman ini terbuka bagi mereka di server
     * dedicated) dibiarkan tanpa potongan dan tanpa galat: kolom itu bukan
     * hak mereka, bukan kesalahan mereka. PPN tidak pernah dari layar; ia
     * mengikuti Pengaturan surat penawaran, sama dengan surat yang kelak
     * ditagihkan.
     *
     * @return array<string,mixed>
     */
    private function penyesuaianAdmin(Request $request): array
    {
        if (! $request->user()?->isAdmin()) return [];

        $d = $request->validate([
            'diskon_jenis'   => ['nullable', Rule::in([Penawaran::DISKON_PERSEN, Penawaran::DISKON_NOMINAL])],
            'diskon_persen'  => ['nullable', 'numeric', 'min:0', 'max:100'],
            'diskon_nominal' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'diskon_label'   => ['nullable', 'string', 'max:100'],
        ]);

        $jenis = $d['diskon_jenis'] ?? Penawaran::DISKON_PERSEN;

        return [
            'diskon_jenis'   => $jenis,
            'diskon_bp'      => $jenis === Penawaran::DISKON_PERSEN ? (int) round(((float) ($d['diskon_persen'] ?? 0)) * 100) : 0,
            'diskon_nominal' => $jenis === Penawaran::DISKON_NOMINAL ? (int) ($d['diskon_nominal'] ?? 0) : 0,
            'diskon_label'   => filled($d['diskon_label'] ?? null) ? trim((string) $d['diskon_label']) : null,
            'ppn_bp'         => max(0, (int) round(((float) (PengaturanPenawaran::semua()['ppn_persen'] ?? 0)) * 100)),
        ];
    }

    public function simpan(Request $request)
    {
        $data = $this->validasiPesanan($request);
        $penyesuaian = $this->penyesuaianAdmin($request);

        $pesanan = Pembelian::buat(
            $this->pembeli($data) + ['company_id' => $request->user()?->company_id],
            $data['produk'],
            $request->user(),
            $data['spesifikasi'] ?? [],
            $penyesuaian,
        );

        if ($pesanan->items()->count() < 1) {
            $pesanan->delete();

            return back()->withErrors(['produk' => self::TAK_TERSEDIA]);
        }

        Pembelian::kirim($pesanan);

        return redirect()->route('pembelian.tagihan', $pesanan)
            ->with('ok', 'Tagihan '.$pesanan->no_pesanan.' dibuat.');
    }

    public function daftar(Request $request)
    {
        $baris = Pesanan::with(['items', 'company'])
            ->when($request->get('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('id')->get();

        return Inertia::render('Pembelian/Daftar', [
            'judul'    => 'Pembelian — Tagihan',
            'subjudul' => 'Seluruh tagihan beserta keadaannya',
            'saring'   => ['status' => $request->get('status')],
            'opsiStatus' => Pesanan::LABEL,
            'baris'    => $baris->map(fn (Pesanan $p) => $this->barisPesanan($p))->values(),

            /* Dihitung dari SELURUH tagihan, bukan dari $baris.
             *
               $baris sudah disaring penyaring status di atas, jadi
               menghitung ringkasannya dari situ membuat angkanya berubah
               setiap kali penyaringnya digeser: menyaring "Lunas"
               menampilkan "Menunggu bayar 0" padahal ada tujuh. Tidak ada
               galat yang muncul — hanya angka yang salah, pada halaman
               yang dipakai memutuskan uang. */
            'ringkas'  => $this->ringkasKeadaan(),

            /* Panel uang. Ada di halaman ini, bukan di halaman
               tersendiri: yang memutuskan penagihan sedang membaca daftar
               tagihannya, dan angka yang harus dibuka di tempat lain
               adalah angka yang tidak ikut menentukan keputusan. */
            'arusKas'  => $this->arusKas(),
        ]);
    }

    /** @return list<array{0:string,1:int,2:string}> */
    private function ringkasKeadaan(): array
    {
        $n = Pembelian::jumlahPerKeadaan();

        return [
            ['Menunggu bayar',      $n[Pesanan::MENUNGGU_BAYAR] ?? 0, 'netral'],
            ['Menunggu verifikasi', $n[Pesanan::MENUNGGU_VERIFIKASI] ?? 0, 'ingat'],
            ['Lunas',               $n[Pesanan::LUNAS] ?? 0, 'baik'],
        ];
    }

    /**
     * Angka uang untuk panel arus kas, berikut kalimat yang
     * menerangkannya.
     *
     * Keterangannya disusun di sini, bukan di Vue: yang menerangkan
     * angka harus lahir dari tempat yang sama dengan angkanya, supaya
     * keduanya tidak dapat menceritakan hal yang berbeda.
     */
    private function arusKas(): array
    {
        $k = Pembelian::arusKas();

        return [
            [
                'label'  => 'Pendapatan masuk',
                'nilai'  => $k['masuk']['nilai'],
                'ket'    => $k['masuk']['jumlah'].' tagihan lunas',
                'nada'   => 'baik',
                'utama'  => true,
            ],
            [
                'label'  => 'Belum masuk',
                'nilai'  => $k['ditunggu']['nilai'],
                'ket'    => $k['ditunggu']['jumlah'] > 0
                    ? $k['ditunggu']['jumlah'].' tagihan masih berlaku'
                    : 'Tidak ada tagihan berjalan',
                'nada'   => 'ingat',
                'utama'  => false,
            ],
            [
                'label'  => 'Masuk bulan ini',
                'nilai'  => $k['bulanIni']['nilai'],
                'ket'    => Waktu::kini()->translatedFormat('F Y')
                    .' · '.$k['bulanIni']['jumlah'].' tagihan',
                'nada'   => 'netral',
                'utama'  => false,
            ],
            [
                'label'  => 'Tidak tertagih',
                'nilai'  => $k['hangus']['nilai'],
                'ket'    => $k['hangus']['jumlah'].' ditolak, batal, atau lewat tenggat',
                'nada'   => 'netral',
                'utama'  => false,
            ],
        ];
    }

    private function barisPesanan(Pesanan $p): array
    {
        return [
            'id'        => $p->id,
            'nomor'     => $p->no_pesanan ?? '#'.$p->id,
            'pembeli'   => $p->pembeli_nama,
            'perusahaan' => $p->pembeli_perusahaan ?: $p->company?->name,
            'total'     => $p->total,
            'status'    => $p->keadaan(),
            'statusLabel' => $p->keadaanLabel(),
            'tanggal'   => $p->created_at?->toDateString(),
            'butir'     => $p->items->count(),
        ];
    }

    /** Halaman kelola satu tagihan — untuk penjual, bukan pembeli. */
    public function tagihan(Pesanan $pesanan)
    {
        $pesanan->load(['items', 'pembayaran', 'lisensi.produk', 'pemverifikasi']);

        return Inertia::render('Pembelian/Tagihan', [
            'judul'    => 'Tagihan '.($pesanan->no_pesanan ?? '#'.$pesanan->id),
            'subjudul' => 'Rincian, bukti bayar, dan lisensinya',
            'pesanan'  => $this->rincianPesanan($pesanan),

            /* Tautan bayar yang dikirim ke pembeli. Ditampilkan supaya
               dapat disalin — itu satu-satunya cara pembeli sampai ke
               halaman bayarnya. */
            'tautanBayar' => route('pembelian.bayar', $pesanan->token),

            /* Admin menguji pelunasan otomatis (Update 35): notifikasi QRIS
               "lunas" simulasi lewat ProsesBayar — tanpa uang, tanpa
               unggah bukti, tidak dihitung sebagai pendapatan. */
            'simulasi' => $pesanan->bolehDibayar() && (int) $pesanan->total > 0
                && \App\Support\Gerbang\Simulasi::boleh(request()->user(), $pesanan)
                ? route('bayar.simulasi.kirim', $pesanan->token) : null,
        ]);
    }

    private function rincianPesanan(Pesanan $p): array
    {
        return $this->barisPesanan($p) + [
            'email'    => $p->pembeli_email,
            'telepon'  => $p->pembeli_telepon,
            'catatan'  => $p->catatan,
            'alasanTolak' => $p->alasan_tolak,
            'kedaluwarsa' => $p->kedaluwarsa_pada?->toDateTimeString(),
            'diverifikasiOleh' => $p->pemverifikasi?->name,
            'selesai'  => $p->selesai(),

            /* Angka yang tersimpan, bukan jumlah baris: bila ada diskon atau PPN,
               total tidak sama dengan jumlah baris dan harus diterangkan di layar. */
            'rincian' => [
                'subtotal' => (int) ($p->subtotal ?? $p->items->sum('subtotal')),
                'diskon'   => (int) $p->diskon,
                'diskonLabel' => $p->diskon_label ?: 'Diskon',
                'dpp'      => (int) ($p->dpp ?? max(0, (int) ($p->subtotal ?? $p->items->sum('subtotal')) - (int) $p->diskon)),
                'ppn'      => (int) $p->ppn,
            ],

            /* Surat asal tagihan ini, bila ada: tautan dua arah dengan halaman surat. */
            'penawaran' => $p->penawaran ? [
                'id' => $p->penawaran->id, 'nomor' => $p->penawaran->nomor,
                'url' => route('pembelian.penawaran.lihat', $p->penawaran),
            ] : null,

            'items' => $p->items->map(fn ($i) => [
                'id' => $i->id, 'nama' => $i->nama, 'harga' => $i->harga,
                'jumlah' => $i->jumlah, 'subtotal' => $i->subtotal,
            ])->values(),

            'pembayaran' => $p->pembayaran->map(fn (Pembayaran $b) => [
                'id'      => $b->id,
                'metode'  => Pembayaran::METODE[$b->metode] ?? $b->metode,
                'jumlah'  => $b->jumlah,
                'atasNama' => $b->atas_nama,
                'tanggal' => $b->tanggal_bayar?->toDateString(),
                'bukti'   => Berkas::url($b, 'bkt'),
                'catatan' => $b->catatan,
            ])->values(),

            'lisensi' => $p->lisensi->map(fn ($l) => [
                'id' => $l->id, 'kunci' => $l->kunci,
                'produk' => $l->produk?->nama,
                'mulai' => $l->mulai?->toDateString(),
                'berakhir' => $l->berakhir?->toDateString(),
                'berlaku' => $l->berlaku(),
            ])->values(),
        ];
    }

    /* ═══════════════════ halaman bayar — tanpa login ═══════════════════ */

    /**
     * Dicari lewat TOKEN, bukan id.
     *
     * `firstOrFail` atas kolom token: id berurutan pada alamat berarti
     * mengganti angkanya menampilkan tagihan orang lain lengkap dengan
     * nama, telepon, dan nilainya — pada halaman yang memang tidak
     * meminta login.
     */
    public function bayar(string $token)
    {
        $pesanan = Pesanan::with('items')->where('token', $token)->firstOrFail();

        return Inertia::render('Pembelian/Bayar', [
            'judul'    => 'Pembayaran',
            'subjudul' => $pesanan->no_pesanan ?? '',

            'pesanan' => [
                'nomor'   => $pesanan->no_pesanan ?? '#'.$pesanan->id,
                'pembeli' => $pesanan->pembeli_nama,
                'total'   => $pesanan->total,
                'status'  => $pesanan->keadaan(),
                'statusLabel' => $pesanan->keadaanLabel(),
                'bolehDibayar' => $pesanan->bolehDibayar(),
                'alasanTolak'  => $pesanan->alasan_tolak,
                'kedaluwarsa'  => $pesanan->kedaluwarsa_pada?->toDateTimeString(),
                'items' => $pesanan->items->map(fn ($i) => [
                    'nama' => $i->nama, 'jumlah' => $i->jumlah, 'subtotal' => $i->subtotal,
                ])->values(),
            ],

            'tujuan' => Pembelian::tujuanBayar($pesanan),
            'token'  => $pesanan->token,

            /* Membership Cloud: rincian pajak, dan tombol gateway bila
               Midtrans aktif (QRIS, VA, e-wallet, kartu — konfirmasi
               otomatis lewat webhook bertanda tangan). */
            'membership' => $pesanan->tagihanLangganan(),
            'pajak' => (int) $pesanan->ppn > 0
                ? ['dpp' => (int) $pesanan->dpp, 'ppn' => (int) $pesanan->ppn] : null,

            /* Diskon admin pada tagihan pembelian. Tanpa baris ini, pembeli membaca
               daftar baris yang jumlahnya lebih besar dari total tanpa keterangan. */
            'potongan' => (int) $pesanan->diskon > 0 && ! $pesanan->tagihanLangganan()
                ? ['subtotal' => (int) ($pesanan->subtotal ?? $pesanan->items->sum('subtotal')),
                   'diskon' => (int) $pesanan->diskon, 'label' => $pesanan->diskon_label ?: 'Diskon']
                : null,
            'gerbang' => $pesanan->bolehDibayar() && \App\Support\Gerbang\Gerbang::aktif() && (int) $pesanan->total > 0
                ? route('bayar.gerbang', $pesanan->token) : null,

            /* Uji pembayaran (Update 35): admin & akun penguji dapat membayar
               tagihan ini lewat gerbang SIMULASI — QRIS dinamis yang dilunasi
               notifikasi bertanda tangan, tanpa uang. Pelanggan tidak melihatnya. */
            'simulasi' => $pesanan->bolehDibayar() && (int) $pesanan->total > 0
                && \App\Support\Gerbang\Simulasi::boleh(request()->user(), $pesanan)
                ? route('bayar.simulasi.mulai', $pesanan->token) : null,

            /* Menggantikan kalimat bawaan kerangka publik, yang menyebut
               jawaban anonim untuk penilaian PTPKKP — keliru di halaman
               tagihan, dan cukup keliru untuk membuat pembacanya menduga
               ia berada di halaman yang salah. */
            'catatanKaki' => 'Tagihan ini diterbitkan EQOHSEE. Simpan bukti pembayaran '
                .'Anda sampai tagihannya dinyatakan lunas.',
        ]);
    }

    /**
     * Pembeli mengunggah bukti bayar.
     *
     * Tidak menetapkan lunas. Yang terjadi hanya "ada yang mengaku sudah
     * membayar" — dan itu memang seluruh yang diketahui aplikasi tanpa
     * penyedia pembayaran.
     */
    public function unggahBukti(Request $request, string $token)
    {
        $pesanan = Pesanan::where('token', $token)->firstOrFail();

        abort_unless($pesanan->bolehDibayar(), 422,
            'Tagihan ini sudah '.strtolower($pesanan->keadaanLabel()).'.');

        $data = $request->validate([
            'metode'    => ['required', Rule::in(array_keys(Pembayaran::METODE))],
            'atas_nama' => ['required', 'string', 'max:150'],
            'tanggal_bayar' => ['required', 'date'],
            'catatan'   => ['nullable', 'string', 'max:1000'],

            /* Gambar atau PDF saja, dan berukuran wajar. Tanpa batas
               jenis, kolom ini menjadi tempat mengunggah berkas apa pun
               ke server oleh siapa pun yang punya tautannya. */
            'bukti'     => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        Pembayaran::create([
            'pesanan_id' => $pesanan->id,
            'metode'     => $data['metode'],

            /* Nilainya diambil dari TAGIHAN, bukan dari isian. Pembeli
               yang mengetik nilai lain hanya menimbulkan selisih yang
               harus ditelusuri manusia; yang menentukan tetap nilai
               tagihannya. */
            'jumlah'     => $pesanan->total,
            'atas_nama'  => $data['atas_nama'],
            /* Dipangkas ke tanggal. Aturan `date` menerima
               "2026-09-02T14:30" juga, dan jam yang lolos ke kolom DATE
               menjawab berbeda di MySQL dan SQLite pada kueri rentang —
               lihat KolomTanggalTest. */
            'tanggal_bayar' => \Illuminate\Support\Carbon::parse($data['tanggal_bayar'])->startOfDay(),
            'bukti'      => Berkas::simpan($request->file('bukti'), 'pembelian/bukti'),
            'catatan'    => $data['catatan'] ?? null,
        ]);

        $pesanan->forceFill(['status' => Pesanan::MENUNGGU_VERIFIKASI])->save();

        return back()->with('ok',
            'Bukti pembayaran terkirim. Tagihan akan diperiksa lebih dulu sebelum dinyatakan lunas.');
    }

    /* ═══════════════════ harga — hanya admin ═══════════════════ */

    /**
     * Daftar harga: satu-satunya layar yang membuat katalog dapat dijual.
     *
     * `pembelian:katalog` sengaja memasang butir baru berharga nol dan
     * tidak aktif — harga adalah keputusan dagang, bukan keputusan
     * pemrogram. Tanpa layar ini keputusan itu tidak punya tempat untuk
     * dituliskan selain langsung ke basis data, dan katalog yang hanya
     * dapat diisi lewat SQL adalah katalog yang tidak pernah terisi.
     */
    public function produk(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403,
            'Hanya admin yang dapat mengubah daftar harga.');

        $baris = Produk::orderBy('urutan')->orderBy('nama')->get();

        return Inertia::render('Pembelian/Produk', [
            'judul'    => 'Pembelian — Daftar harga',
            'subjudul' => 'Harga, masa berlaku, dan butir mana yang dijual',

            'baris' => $baris->map(fn (Produk $p) => [
                'id'    => $p->id,
                'kode'  => $p->kode,
                'nama'  => $p->nama,
                'jenis' => $p->jenis,
                'keterangan' => $p->keterangan,
                'harga' => $p->harga,
                'masa_bulan' => $p->masa_bulan,
                'aktif' => $p->aktif,

                /* Butir berharga nol tidak dapat diaktifkan — dan
                   layarnya menyebutkannya di baris itu sendiri, bukan
                   membiarkan tombolnya ditekan lalu ditolak diam-diam
                   oleh server. */
                'bolehAktif' => $p->harga > 0,
            ])->values(),

            'tautanEtalase' => route('katalog.publik'),
        ]);
    }

    /**
     * Simpan satu baris harga.
     *
     * ── NOL TIDAK DAPAT AKTIF ──
     *
     * Butir aktif berharga nol dapat dipesan, ditagihkan, "dibayar", dan
     * lisensinya terbit — tanpa satu rupiah pun masuk dan tanpa satu pun
     * angka yang terlihat janggal di layar mana pun, sebab nol itu
     * memang yang tersimpan. Karena itu keaktifan dipaksa mati ketika
     * harganya nol, di sini, bukan hanya disembunyikan tombolnya.
     */
    public function simpanProduk(Request $request, Produk $produk)
    {
        abort_unless($request->user()?->isAdmin(), 403,
            'Hanya admin yang dapat mengubah daftar harga.');

        $data = $request->validate([
            /* Rupiah bulat. Pecahan rupiah tidak ada di dunia nyata, dan
               harga pecahan yang tersimpan sebagai bilangan bulat
               dibulatkan diam-diam entah ke mana. */
            'harga'      => ['required', 'integer', 'min:0', 'max:99999999999'],
            'masa_bulan' => ['required', 'integer', 'min:0', 'max:600'],
            'aktif'      => ['required', 'boolean'],
        ]);

        $produk->update([
            'harga'      => $data['harga'],
            'masa_bulan' => $data['masa_bulan'],
            'aktif'      => $data['harga'] > 0 && $data['aktif'],
        ]);

        return back()->with('ok', $data['harga'] > 0 || ! $data['aktif']
            ? 'Harga '.$produk->nama.' disimpan.'
            : 'Harga '.$produk->nama.' disimpan, tetapi butir berharga nol tidak dapat diaktifkan.');
    }

    /* ═══════════════════ verifikasi — hanya admin ═══════════════════ */

    public function verifikasi(Request $request, Pesanan $pesanan)
    {
        abort_unless($request->user()?->isAdmin(), 403,
            'Hanya admin yang dapat menyatakan sebuah tagihan lunas.');

        if ($pesanan->status === Pesanan::LUNAS) {
            return back()->withErrors(['status' => 'Tagihan ini sudah lunas.']);
        }

        Pembelian::tandaiLunas($pesanan, $request->user());

        return back()->with('ok', 'Tagihan dinyatakan lunas dan lisensinya diterbitkan.');
    }

    public function tolak(Request $request, Pesanan $pesanan)
    {
        abort_unless($request->user()?->isAdmin(), 403,
            'Hanya admin yang dapat menolak bukti pembayaran.');

        $data = $request->validate([
            'alasan' => ['required', 'string', 'max:500'],
        ]);

        Pembelian::tolak($pesanan, $request->user(), $data['alasan']);

        return back()->with('ok', 'Bukti ditolak. Pembeli dapat mengirim ulang lewat tautan yang sama.');
    }

    public function batal(Request $request, Pesanan $pesanan)
    {
        abort_unless($request->user()?->isAdmin(), 403, 'Hanya admin yang dapat membatalkan tagihan.');

        if ($pesanan->status === Pesanan::LUNAS) {
            return back()->withErrors([
                'status' => 'Tagihan yang sudah lunas tidak dapat dibatalkan — lisensinya sudah terbit.',
            ]);
        }

        $pesanan->forceFill(['status' => Pesanan::BATAL])->save();

        return back()->with('ok', 'Tagihan dibatalkan.');
    }
}
