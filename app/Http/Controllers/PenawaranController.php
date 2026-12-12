<?php

namespace App\Http\Controllers;

use App\Models\Pembelian\{Penawaran, PenawaranItem, Produk};
use App\Support\{KopSurat, Pembelian, PenawaranHarga, PengaturanPenawaran, Terbilang, Waktu};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule, ValidationException};
use Inertia\Inertia;

/**
 * Surat penawaran harga: alat penjual, hanya untuk admin.
 *
 * ── DUA PENJAGAAN, BUKAN SATU ──
 *
 * Di Cloud, PenjualCloud sudah menyaring seluruh /pembelian/*. Di instalasi
 * mandiri middleware itu meloloskan siapa pun yang masuk, dan penawaran
 * memuat harga yang ditawar-tawar, diskon, serta nama calon pembeli. Karena
 * itu setiap pintu di sini memeriksa isAdmin() sendiri, sama seperti
 * PembelianController::produk().
 *
 * ── HARGA SELALU DIHITUNG ULANG DI PELADEN ──
 *
 * Layar menampilkan jumlah yang dihitungnya sendiri supaya penjual melihat
 * hasilnya sebelum menyimpan, tetapi yang tersimpan dan tercetak adalah hasil
 * Penawaran::hitungUlang(). Angka total, diskon, dan PPN tidak diterima dari
 * layar sama sekali.
 */
class PenawaranController extends Controller
{
    private function izin(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403, 'Hanya admin yang dapat mengelola surat penawaran.');
    }

    /* ═══════════════════ daftar ═══════════════════ */

    public function daftar(Request $request)
    {
        $this->izin($request);

        $status  = (string) $request->query('status', '');
        $cari    = trim((string) $request->query('cari', ''));
        $hariIni = Waktu::kini()->toDateString();

        $kueri = Penawaran::query()->withCount('items')->orderByDesc('tahun')->orderByDesc('urut');

        /* Kedaluwarsa tidak tersimpan; ia diturunkan dari tanggal. Penyaring
           memakai aturan yang sama dengan Penawaran::keadaan(), kalau tidak
           daftar "Terkirim" memuat surat yang barisnya berlabel kedaluwarsa. */
        match ($status) {
            Penawaran::KEDALUWARSA => $kueri->whereIn('status', [Penawaran::DRAF, Penawaran::TERKIRIM])
                ->where('berlaku_sampai', '<', $hariIni),
            Penawaran::DRAF, Penawaran::TERKIRIM => $kueri->where('status', $status)
                ->where('berlaku_sampai', '>=', $hariIni),
            Penawaran::DISETUJUI, Penawaran::DITOLAK => $kueri->where('status', $status),
            default => null,
        };

        if ($cari !== '') {
            $kueri->where(fn ($q) => $q
                ->where('nomor', 'like', "%{$cari}%")
                ->orWhere('penerima_nama', 'like', "%{$cari}%")
                ->orWhere('perusahaan', 'like', "%{$cari}%")
                ->orWhere('perihal', 'like', "%{$cari}%"));
        }

        /* Ringkasan dihitung dari SELURUH surat, bukan dari baris yang tampil:
           menyaring "Disetujui" tidak boleh membuat hitungan "Terkirim" jadi nol. */
        $ringkas = [
            Penawaran::DRAF => 0, Penawaran::TERKIRIM => 0, Penawaran::DISETUJUI => 0,
            Penawaran::DITOLAK => 0, Penawaran::KEDALUWARSA => 0,
            'nilaiTerkirim' => 0, 'nilaiDisetujui' => 0,
        ];

        foreach (Penawaran::query()->get(['id', 'status', 'berlaku_sampai', 'total']) as $p) {
            $k = $p->keadaan();
            $ringkas[$k]++;

            if ($k === Penawaran::TERKIRIM)  $ringkas['nilaiTerkirim']  += (int) $p->total;
            if ($k === Penawaran::DISETUJUI) $ringkas['nilaiDisetujui'] += (int) $p->total;
        }

        return Inertia::render('Penawaran/Daftar', [
            'judul'    => 'Penawaran harga',
            'subjudul' => 'Surat penawaran untuk calon pembeli: dibuat, dikirim, dan dijawab',
            'saring'   => ['status' => $status, 'cari' => $cari],
            'opsiStatus' => Penawaran::LABEL,
            'ringkas'  => $ringkas,
            'baris'    => $kueri->limit(300)->get()->map(fn (Penawaran $p) => [
                'id'         => $p->id,
                'nomor'      => $p->nomor,
                'tanggal'    => $p->tanggal?->toDateString(),
                'berlaku'    => $p->berlaku_sampai?->toDateString(),
                'penerima'   => $p->penerima_nama,
                'perusahaan' => $p->perusahaan,
                'perihal'    => $p->perihal,
                'butir'      => (int) $p->items_count,
                'total'      => (int) $p->total,
                'status'     => $p->keadaan(),
                'statusLabel' => $p->keadaanLabel(),
            ])->values(),
        ]);
    }

    /* ═══════════════════ formulir ═══════════════════ */

    public function baru(Request $request)
    {
        $this->izin($request);

        $set  = PengaturanPenawaran::semua();
        $awal = Waktu::kini();

        return Inertia::render('Penawaran/Form', [
            'judul'     => 'Penawaran baru',
            'subjudul'  => 'Isi penerima, pilih modul, atur diskon. Nomor surat terbit saat disimpan.',
            'penawaran' => null,
            'nilai'     => [
                'penerima_nama' => '', 'penerima_jabatan' => '', 'perusahaan' => '',
                'alamat' => '', 'email' => '', 'telepon' => '',
                'perihal' => $set['perihal'], 'pembuka' => '', 'penutup' => '', 'catatan' => '',
                'tanggal' => $awal->toDateString(),
                'berlaku_sampai' => $awal->copy()->addDays(max(1, (int) $set['masa_berlaku_hari']))->toDateString(),
                'diskon_jenis' => Penawaran::DISKON_PERSEN, 'diskon_persen' => 0, 'diskon_nominal' => 0, 'diskon_label' => '',
                'ppn_persen' => (float) $set['ppn_persen'],
                'sertakan_pemeliharaan' => PengaturanPenawaran::aktif($set, 'sertakan_pemeliharaan'),
                'termin' => [],
                'butir'  => [],
            ],
        ] + $this->bahanFormulir($set));
    }

    public function ubah(Request $request, Penawaran $penawaran)
    {
        $this->izin($request);

        if (! $penawaran->dapatDiubah()) {
            return redirect()->route('pembelian.penawaran.lihat', $penawaran)->withErrors([
                'status' => 'Surat yang sudah dikirim tidak dapat diubah. Tarik kembali ke draf, atau gandakan.',
            ]);
        }

        $penawaran->load('items.produk');
        $set = PengaturanPenawaran::semua();

        return Inertia::render('Penawaran/Form', [
            'judul'     => 'Ubah '.$penawaran->nomor,
            'subjudul'  => 'Draf ini masih dapat diubah. Setelah ditandai terkirim, isinya dikunci.',
            'penawaran' => ['id' => $penawaran->id, 'nomor' => $penawaran->nomor],
            'nilai'     => [
                'penerima_nama' => $penawaran->penerima_nama, 'penerima_jabatan' => $penawaran->penerima_jabatan ?? '',
                'perusahaan' => $penawaran->perusahaan ?? '', 'alamat' => $penawaran->alamat ?? '',
                'email' => $penawaran->email ?? '', 'telepon' => $penawaran->telepon ?? '',
                'perihal' => $penawaran->perihal, 'pembuka' => $penawaran->pembuka ?? '',
                'penutup' => $penawaran->penutup ?? '', 'catatan' => $penawaran->catatan ?? '',
                'tanggal' => $penawaran->tanggal?->toDateString(),
                'berlaku_sampai' => $penawaran->berlaku_sampai?->toDateString(),
                'diskon_jenis' => $penawaran->diskon_jenis,
                'diskon_persen' => $penawaran->diskonPersen(), 'diskon_nominal' => (int) $penawaran->diskon_nominal,
                'diskon_label' => $penawaran->diskon_label ?? '',
                'ppn_persen' => $penawaran->ppnPersen(),
                'sertakan_pemeliharaan' => (bool) $penawaran->sertakan_pemeliharaan,
                'termin' => collect($penawaran->termin ?? [])->map(fn ($t) => [
                    'label' => (string) ($t['label'] ?? ''), 'persen' => ((int) ($t['bp'] ?? 0)) / 100,
                ])->values()->all(),
                'butir' => $penawaran->items->map(function (PenawaranItem $i) {
                    $m = PenawaranHarga::masukan($i);
                    if ($m === null) return null;

                    return $m + [
                        /* Nama yang tertulis di surat, untuk baris katalog yang namanya tidak
                           ditimpa; dan apakah produknya masih dijual. Yang tidak, dilewati
                           saat disimpan, dan layar memberitahukannya di barisnya. */
                        'label'    => $i->nama,
                        'tersedia' => $i->produk_id === null ? true : (bool) $i->produk?->aktif,
                    ];
                })->filter()->values()->all(),
            ],
        ] + $this->bahanFormulir($set));
    }

    /**
     * Bahan layar formulir: katalog yang dapat dipilih dan angka yang dibutuhkan
     * layar untuk menghitung pratinjau dengan aturan yang sama dengan peladen.
     *
     * @param array<string,string> $set
     * @return array<string,mixed>
     */
    private function bahanFormulir(array $set): array
    {
        $katalog = Produk::aktif()->whereIn('jenis', PenawaranHarga::DAPAT_DIPILIH)
            ->orderBy('urutan')->orderBy('nama')->get();

        $kelompok = fn (string $jenis) => $katalog->where('jenis', $jenis)->map(fn (Produk $p) => [
            'id'             => $p->id,
            'nama'           => $p->nama,
            'keterangan'     => $p->keterangan,
            'harga'          => (int) $p->harga,
            'harga_tambahan' => $p->harga_tambahan,
            'aturan'         => $p->aturanServer(),
            'masa'           => $p->masaBerlaku(),
        ])->values()->all();

        $pelihara = Produk::aktif()->where('jenis', Produk::PEMELIHARAAN)->orderBy('urutan')->first();

        return [
            'katalog' => [
                'website'   => $kelompok(Produk::WEBSITE),
                'aplikasi'  => $kelompok(Produk::APLIKASI),
                'layanan'   => $kelompok(Produk::LAYANAN),
                'langganan' => $kelompok(Produk::PAKET_ANGGOTA),
                'tambahan'  => $kelompok(Produk::TAMBAHAN),
            ],
            'pemeliharaan' => $pelihara ? [
                'nama' => $pelihara->nama, 'harga' => (int) $pelihara->harga,
                'modulPerBlok' => (int) ($pelihara->modul_per_blok ?? 1),
            ] : null,
            'modulPaket' => Pembelian::modulPaket(),
            'teksBawaan' => ['pembuka' => $set['pembuka'], 'penutup' => $set['penutup']],
            'tautan'     => ['pengaturan' => route('pembelian.penawaran.pengaturan')],
        ];
    }

    /* ═══════════════════ simpan ═══════════════════ */

    public function simpan(Request $request)
    {
        $this->izin($request);

        [$atribut, $butir] = $this->masukan($request, baru: true);

        $p = Penawaran::terbit($atribut, $butir, $request->user(), PengaturanPenawaran::semua()['awalan_nomor']);

        return redirect()->route('pembelian.penawaran.lihat', $p)
            ->with('ok', $this->pesanSimpan($p, 'dibuat sebagai draf'));
    }

    public function perbarui(Request $request, Penawaran $penawaran)
    {
        $this->izin($request);

        if (! $penawaran->dapatDiubah()) {
            return back()->withErrors([
                'status' => 'Surat yang sudah dikirim tidak dapat diubah. Tarik kembali ke draf, atau gandakan.',
            ]);
        }

        [$atribut, $butir] = $this->masukan($request, baru: false);

        DB::transaction(function () use ($penawaran, $atribut, $butir) {
            $penawaran->fill($atribut)->save();
            $penawaran->dilewati = PenawaranHarga::susun($penawaran, $butir);
        });

        return redirect()->route('pembelian.penawaran.lihat', $penawaran)
            ->with('ok', $this->pesanSimpan($penawaran, 'disimpan'));
    }

    private function pesanSimpan(Penawaran $p, string $kata): string
    {
        return 'Penawaran '.$p->nomor.' '.$kata.'.'
            .($p->dilewati > 0 ? ' '.$p->dilewati.' baris dilewati karena produknya sudah tidak dijual.' : '');
    }

    /**
     * Validasi kiriman formulir, lalu pecah menjadi atribut surat dan baris.
     *
     * Angka hasil hitung (subtotal, diskon, PPN, total) TIDAK ada di sini dan
     * tidak diterima: semuanya lahir dari Penawaran::hitungUlang().
     *
     * @return array{0: array<string,mixed>, 1: list<array<string,mixed>>}
     */
    private function masukan(Request $request, bool $baru): array
    {
        $d = $request->validate([
            'penerima_nama'    => ['required', 'string', 'max:150'],
            'penerima_jabatan' => ['nullable', 'string', 'max:150'],
            'perusahaan'       => ['nullable', 'string', 'max:150'],
            'alamat'           => ['nullable', 'string', 'max:500'],
            'email'            => ['nullable', 'email', 'max:150'],
            'telepon'          => ['nullable', 'string', 'max:40'],

            'perihal' => ['required', 'string', 'max:200'],
            'pembuka' => ['nullable', 'string', 'max:3000'],
            'penutup' => ['nullable', 'string', 'max:3000'],
            'catatan' => ['nullable', 'string', 'max:3000'],

            /* Tanggal hanya dipakai saat surat dibuat: nomornya memuat bulan
               dan tahun tanggal itu, dan surat yang tanggalnya digeser setelah
               bernomor akan memuat dua tanggal yang saling bertentangan. Pada
               perubahan, kiriman tanggal diabaikan. "Hari ini" menurut zona
               tampilan, bukan UTC, supaya tanggal WITA hari ini tidak ditolak. */
            'tanggal'        => $baru ? ['required', 'date'] : ['nullable', 'date'],
            'berlaku_sampai' => ['required', 'date', $baru
                ? 'after_or_equal:tanggal'
                : 'after_or_equal:'.Waktu::kini()->toDateString()],

            'diskon_jenis'   => ['required', Rule::in([Penawaran::DISKON_PERSEN, Penawaran::DISKON_NOMINAL])],
            'diskon_persen'  => ['nullable', 'numeric', 'min:0', 'max:100'],
            'diskon_nominal' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'diskon_label'   => ['nullable', 'string', 'max:100'],
            'ppn_persen'     => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sertakan_pemeliharaan' => ['required', 'boolean'],

            'termin'          => ['nullable', 'array', 'max:12'],
            'termin.*.label'  => ['required', 'string', 'max:100'],
            'termin.*.persen' => ['required', 'numeric', 'min:0.01', 'max:100'],

            /* Baris. Harga satuan boleh dikirim (penawaran adalah tempat
               tawar-menawar), tetapi hanya sebagai penimpa yang disengaja;
               kosong berarti ikut daftar harga (lihat PenawaranHarga). */
            'butir'              => ['required', 'array', 'min:1', 'max:60'],
            'butir.*.produk_id'  => ['nullable', 'integer', 'min:1'],
            'butir.*.nama'       => ['nullable', 'string', 'max:200', 'required_without:butir.*.produk_id'],
            'butir.*.keterangan' => ['nullable', 'string', 'max:1000'],
            'butir.*.jumlah'     => ['required', 'integer', 'min:1', 'max:999'],
            'butir.*.harga'      => ['nullable', 'integer', 'min:0', 'max:99999999999', 'required_without:butir.*.produk_id'],
            'butir.*.cpu'        => ['nullable', 'integer', 'min:'.Produk::CPU_DASAR, 'max:'.Produk::CPU_MAKS],
            'butir.*.ram'        => ['nullable', 'integer', 'min:'.Produk::RAM_DASAR, 'max:'.Produk::RAM_MAKS],
            'butir.*.masa_bulan' => ['nullable', 'integer', 'min:0', 'max:600'],
        ], [
            'butir.required'                      => 'Pilih minimal satu produk, atau isi satu baris sendiri.',
            'butir.*.nama.required_without'       => 'Baris tanpa produk katalog harus diberi nama.',
            'butir.*.harga.required_without'      => 'Baris tanpa produk katalog harus diberi harga.',
            'butir.*.cpu.*'                       => 'vCPU server harus antara '.Produk::CPU_DASAR.' dan '.Produk::CPU_MAKS.'.',
            'butir.*.ram.*'                       => 'RAM server harus antara '.Produk::RAM_DASAR.' dan '.Produk::RAM_MAKS.' GB.',
            'berlaku_sampai.after_or_equal'       => $baru
                ? 'Tanggal berlaku tidak boleh sebelum tanggal surat.'
                : 'Tanggal berlaku tidak boleh sudah lewat.',
        ]);

        /* Termin: tiap persen disimpan sebagai basis poin dan jumlahnya wajib
           tepat 100. Jumlah selain itu membuat surat menagih lebih atau
           kurang dari totalnya sendiri. */
        $termin = collect($d['termin'] ?? [])->map(fn ($t) => [
            'label' => trim((string) $t['label']),
            'bp'    => (int) round(((float) $t['persen']) * 100),
        ])->values()->all();

        if ($termin !== [] && array_sum(array_column($termin, 'bp')) !== 10000) {
            throw ValidationException::withMessages(['termin' => 'Jumlah persen termin harus tepat 100.']);
        }

        $atribut = [
            'penerima_nama'    => trim($d['penerima_nama']),
            'penerima_jabatan' => $d['penerima_jabatan'] ?? null,
            'perusahaan'       => $d['perusahaan'] ?? null,
            'alamat'           => $d['alamat'] ?? null,
            'email'            => $d['email'] ?? null,
            'telepon'          => $d['telepon'] ?? null,
            'perihal'          => trim($d['perihal']),
            'pembuka'          => $d['pembuka'] ?? null,
            'penutup'          => $d['penutup'] ?? null,
            'catatan'          => $d['catatan'] ?? null,
            'berlaku_sampai'   => $d['berlaku_sampai'],

            'diskon_jenis'     => $d['diskon_jenis'],
            'diskon_bp'        => (int) round(((float) ($d['diskon_persen'] ?? 0)) * 100),
            'diskon_nominal'   => (int) ($d['diskon_nominal'] ?? 0),
            'diskon_label'     => $d['diskon_label'] ?? null,
            'ppn_bp'           => (int) round(((float) ($d['ppn_persen'] ?? 0)) * 100),
            'sertakan_pemeliharaan' => (bool) $d['sertakan_pemeliharaan'],
            'termin'           => $termin !== [] ? $termin : null,
        ];

        if ($baru) $atribut['tanggal'] = $d['tanggal'];

        return [$atribut, array_values($d['butir'])];
    }

    /* ═══════════════════ lihat, cetak, status ═══════════════════ */

    public function lihat(Request $request, Penawaran $penawaran)
    {
        $this->izin($request);

        $penawaran->load(['items', 'pembuat:id,name']);

        return Inertia::render('Penawaran/Lihat', [
            'judul'    => 'Penawaran '.$penawaran->nomor,
            'subjudul' => $penawaran->perihal,
            'p' => [
                'id' => $penawaran->id, 'nomor' => $penawaran->nomor,
                'tanggal' => $penawaran->tanggal?->toDateString(),
                'berlaku' => $penawaran->berlaku_sampai?->toDateString(),
                'status' => $penawaran->keadaan(), 'statusLabel' => $penawaran->keadaanLabel(),
                'dikirimPada' => $penawaran->dikirim_pada?->toIso8601String(),
                'dibuatOleh' => $penawaran->pembuat?->name,
                'dibuatPada' => $penawaran->created_at?->toIso8601String(),

                'penerima' => [
                    'nama' => $penawaran->penerima_nama, 'jabatan' => $penawaran->penerima_jabatan,
                    'perusahaan' => $penawaran->perusahaan, 'alamat' => $penawaran->alamat,
                    'email' => $penawaran->email, 'telepon' => $penawaran->telepon,
                ],
                'perihal' => $penawaran->perihal,
                'catatan' => $penawaran->catatan,

                'butir' => $this->butirCetak($penawaran),
                'subtotal' => (int) $penawaran->subtotal, 'diskon' => (int) $penawaran->diskon,
                'diskonLabel' => $penawaran->diskon_label ?: 'Diskon',
                'diskonJenis' => $penawaran->diskon_jenis, 'diskonPersen' => $penawaran->diskonPersen(),
                'dpp' => (int) $penawaran->dpp, 'ppn' => (int) $penawaran->ppn,
                'ppnPersen' => $penawaran->ppnPersen(), 'total' => (int) $penawaran->total,
                'termin' => $penawaran->terminRinci(),
                'pemeliharaan' => (bool) $penawaran->sertakan_pemeliharaan,
            ],

            /* Pilihan status berikutnya, sudah disaring aturan giliran dan masa
               berlaku, supaya layar tidak menggambar tombol yang pasti ditolak. */
            'giliran' => collect(Penawaran::GILIRAN[$penawaran->status] ?? [])
                ->reject(fn ($s) => in_array($s, [Penawaran::TERKIRIM, Penawaran::DISETUJUI], true)
                    && $penawaran->keadaan() === Penawaran::KEDALUWARSA)
                ->map(fn ($s) => ['status' => $s, 'label' => Penawaran::LABEL[$s]])
                ->values()->all(),
            'dapatDiubah'  => $penawaran->dapatDiubah(),
            'dapatDihapus' => $penawaran->dapatDihapus(),

            /* Tagihan yang lahir dari surat ini, dan apakah surat ini boleh ditagih
               sekarang (final, masih berlaku, belum punya tagihan hidup). */
            'tagihan' => ($t = $penawaran->tagihanAktif()) ? [
                'id' => $t->id, 'nomor' => $t->no_pesanan ?? '#'.$t->id,
                'statusLabel' => $t->keadaanLabel(), 'total' => (int) $t->total,
                'url' => route('pembelian.tagihan', $t),
            ] : null,
            'dapatDitagih' => in_array($penawaran->status, [Penawaran::TERKIRIM, Penawaran::DISETUJUI], true)
                && $penawaran->keadaan() !== Penawaran::KEDALUWARSA && $t === null,
        ]);
    }

    public function cetak(Request $request, Penawaran $penawaran)
    {
        $this->izin($request);

        return Inertia::render('Print/Penawaran', [
            'p'       => $this->susunCetak($penawaran),
            'kembali' => route('pembelian.penawaran.lihat', $penawaran),
        ]);
    }

    public function status(Request $request, Penawaran $penawaran)
    {
        $this->izin($request);

        $data = $request->validate([
            'status' => ['required', Rule::in([
                Penawaran::DRAF, Penawaran::TERKIRIM, Penawaran::DISETUJUI, Penawaran::DITOLAK,
            ])],
        ]);

        if (! $penawaran->bolehKe($data['status'])) {
            return back()->withErrors([
                'status' => 'Surat berstatus '.strtolower(Penawaran::LABEL[$penawaran->status])
                    .' tidak dapat dipindah ke '.strtolower(Penawaran::LABEL[$data['status']]).'.',
            ]);
        }

        /* Surat yang masa berlakunya sudah lewat tidak dikirim dan tidak
           disetujui apa adanya: harga di dalamnya sudah tidak dijamin. */
        if (in_array($data['status'], [Penawaran::TERKIRIM, Penawaran::DISETUJUI], true)
            && $penawaran->keadaan() === Penawaran::KEDALUWARSA) {
            return back()->withErrors([
                'status' => 'Masa berlaku surat ini sudah lewat. Tarik ke draf lalu perpanjang tanggalnya, atau gandakan.',
            ]);
        }

        /* Surat yang sudah ditagih tidak ditarik kembali ke draf atau diubah
           statusnya: tagihannya membawa angka surat ini, dan menyunting
           surat sesudahnya membuat dua dokumen berselisih tanpa seorang pun
           menyadarinya. */
        if ($ada = $penawaran->tagihanAktif()) {
            return back()->withErrors([
                'status' => 'Surat ini sudah ditagih sebagai '.($ada->no_pesanan ?? '#'.$ada->id)
                    .'. Batalkan tagihan itu dulu bila statusnya perlu diubah.',
            ]);
        }

        $penawaran->tandai($data['status']);

        return back()->with('ok', 'Penawaran '.$penawaran->nomor.' ditandai '.strtolower(Penawaran::LABEL[$data['status']]).'.');
    }

    /**
     * Terbitkan tagihan dari surat ini: baris, harga, diskon, dan PPN disalin
     * apa adanya, jadi tagihan dan surat selalu sama sampai rupiah terakhir.
     * Aturannya ada di Pembelian::dariPenawaran.
     */
    public function tagih(Request $request, Penawaran $penawaran)
    {
        $this->izin($request);

        try {
            $pesanan = Pembelian::dariPenawaran($penawaran, $request->user(), $request->user()?->company_id);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('pembelian.tagihan', $pesanan)
            ->with('ok', 'Tagihan '.$pesanan->no_pesanan.' diterbitkan dari surat '.$penawaran->nomor.'. Totalnya sama dengan surat.');
    }

    /**
     * Salinan baru dari sebuah surat: nomor baru, tanggal hari ini, draf.
     *
     * Baris katalog memakai daftar harga HARI INI, kecuali harga yang dahulu
     * ditimpa penjual: harga itu ikut disalin. Menyalin harga lama berarti surat baru
     * menjanjikan harga yang mungkin sudah tidak berlaku.
     */
    public function gandakan(Request $request, Penawaran $penawaran)
    {
        $this->izin($request);

        $penawaran->load('items.produk');
        $set  = PengaturanPenawaran::semua();
        $awal = Waktu::kini();

        $atribut = $penawaran->only([
            'penerima_nama', 'penerima_jabatan', 'perusahaan', 'alamat', 'email', 'telepon',
            'perihal', 'pembuka', 'penutup', 'catatan',
            'diskon_jenis', 'diskon_bp', 'diskon_nominal', 'diskon_label', 'ppn_bp',
            'sertakan_pemeliharaan', 'termin',
        ]) + [
            'tanggal'        => $awal->toDateString(),
            'berlaku_sampai' => $awal->copy()->addDays(max(1, (int) $set['masa_berlaku_hari']))->toDateString(),
        ];

        $butir = $penawaran->items->map(fn (PenawaranItem $i) => PenawaranHarga::masukan($i))
            ->filter()->values()->all();

        $salinan = Penawaran::terbit($atribut, $butir, $request->user(), $set['awalan_nomor']);

        return redirect()->route('pembelian.penawaran.lihat', $salinan)->with('ok',
            'Salinan dibuat sebagai '.$salinan->nomor.'. Harga katalog mengikuti daftar harga hari ini.'
            .($salinan->dilewati > 0 ? ' '.$salinan->dilewati.' baris dilewati karena produknya sudah tidak dijual.' : ''));
    }

    public function hapus(Request $request, Penawaran $penawaran)
    {
        $this->izin($request);

        if (! $penawaran->dapatDihapus()) {
            return back()->withErrors([
                'status' => 'Hanya draf yang dapat dihapus. Surat yang sudah dikirim tinggal sebagai arsip.',
            ]);
        }

        $nomor = $penawaran->nomor;

        DB::transaction(function () use ($penawaran) {
            $penawaran->items()->delete();
            $penawaran->delete();
        });

        return redirect()->route('pembelian.penawaran.daftar')->with('ok', 'Draf '.$nomor.' dihapus.');
    }

    /* ═══════════════════ pengaturan surat ═══════════════════ */

    public function pengaturan(Request $request)
    {
        $this->izin($request);

        $bank = (array) config('pembelian.bank', []);

        return Inertia::render('Penawaran/Pengaturan', [
            'judul'    => 'Pengaturan surat penawaran',
            'subjudul' => 'Kalimat, syarat, dan penandatangan yang dipakai setiap surat',
            'nilai'    => PengaturanPenawaran::semua(),
            'bawaan'   => PengaturanPenawaran::bawaan(),
            'kataGanti' => PengaturanPenawaran::KATA_GANTI,

            /* Rekening datang dari konfigurasi server, bukan dari layar ini:
               nomor rekening yang dapat disunting dari browser adalah nomor
               rekening yang dapat diganti penyerang yang membajak satu sesi. */
            'rekeningTerisi' => filled($bank['rekening'] ?? null),
            'tautan' => ['daftar' => route('pembelian.penawaran.daftar')],
        ]);
    }

    public function simpanPengaturan(Request $request)
    {
        $this->izin($request);

        $d = $request->validate([
            'awalan_nomor'          => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\/.\-]+$/'],
            'masa_berlaku_hari'     => ['required', 'integer', 'min:1', 'max:365'],
            'kota'                  => ['nullable', 'string', 'max:80'],
            'alamat'                => ['nullable', 'string', 'max:500'],
            'penandatangan_nama'    => ['nullable', 'string', 'max:120'],
            'penandatangan_jabatan' => ['nullable', 'string', 'max:120'],
            'perihal'               => ['required', 'string', 'max:200'],
            'pembuka'               => ['nullable', 'string', 'max:3000'],
            'penutup'               => ['nullable', 'string', 'max:3000'],
            'judul_sampul'          => ['nullable', 'string', 'max:160'],
            'jaminan_judul'         => ['nullable', 'string', 'max:60'],
            /* Paling banyak empat butir "Judul | keterangan": panelnya empat kolom,
               butir kelima tidak punya tempat dan akan dibuang diam-diam. */
            'jaminan'               => ['nullable', 'string', 'max:700', function (string $atribut, mixed $nilai, \Closure $gagal) {
                $butir = PengaturanPenawaran::pasangan((string) $nilai);

                if (count($butir) > 4) {
                    $gagal('Jaminan paling banyak empat butir, satu butir per baris.');
                }

                foreach ($butir as $b) {
                    if (mb_strlen((string) $b['istilah']) > 40) {
                        $gagal('Judul jaminan paling panjang 40 karakter, supaya muat di kolomnya.');
                        break;
                    }
                    if (mb_strlen($b['isi']) > 130) {
                        $gagal('Keterangan satu jaminan paling panjang 130 karakter.');
                        break;
                    }
                }
            }],
            'ruang_lingkup'         => ['nullable', 'string', 'max:4000'],
            'tidak_termasuk'        => ['nullable', 'string', 'max:2000'],
            'tentang'               => ['nullable', 'string', 'max:600'],
            /* Paling banyak lima langkah "Judul | keterangan": barisnya lima kolom di atas kertas. */
            'langkah'               => ['nullable', 'string', 'max:900', function (string $atribut, mixed $nilai, \Closure $gagal) {
                $butir = PengaturanPenawaran::pasangan((string) $nilai);

                if (count($butir) > 5) {
                    $gagal('Langkah paling banyak lima butir, satu butir per baris.');
                }

                foreach ($butir as $b) {
                    if (mb_strlen((string) $b['istilah']) > 30) {
                        $gagal('Judul langkah paling panjang 30 karakter, supaya muat di kolomnya.');
                        break;
                    }
                    if (mb_strlen($b['isi']) > 120) {
                        $gagal('Keterangan satu langkah paling panjang 120 karakter.');
                        break;
                    }
                }
            }],
            'syarat'                => ['nullable', 'string', 'max:4000'],
            'pembayaran'            => ['nullable', 'string', 'max:2000'],
            'tampilkan_rekening'    => ['required', 'boolean'],
            'lembar_persetujuan'    => ['required', 'boolean'],
            'sertakan_pemeliharaan' => ['required', 'boolean'],
            /* `sometimes`: kiriman dari layar yang lebih lama tidak membawanya, dan nilai tersimpan dibiarkan. */
            'ttd_otomatis'          => ['sometimes', 'boolean'],
            'ppn_persen'            => ['required', 'numeric', 'min:0', 'max:100'],
            /* Dicetak di kaki setiap halaman, di sisi kiri nomor halaman: lebih dari
               dua baris kecil tidak muat di kaki dan akan terpotong. */
            'catatan_kaki'          => ['nullable', 'string', 'max:160'],
        ], [
            'awalan_nomor.regex' => 'Awalan nomor hanya boleh huruf, angka, garis miring, titik, dan tanda hubung.',
        ]);

        foreach (['tampilkan_rekening', 'lembar_persetujuan', 'sertakan_pemeliharaan'] as $kunci) {
            $d[$kunci] = $d[$kunci] ? '1' : '0';
        }

        if (array_key_exists('ttd_otomatis', $d)) {
            $d['ttd_otomatis'] = $d['ttd_otomatis'] ? '1' : '0';
        }

        /* "11", bukan "11.00": angka ini muncul di layar dan di surat. */
        $d['ppn_persen']        = rtrim(rtrim(number_format((float) $d['ppn_persen'], 2, '.', ''), '0'), '.') ?: '0';
        $d['masa_berlaku_hari'] = (string) $d['masa_berlaku_hari'];

        PengaturanPenawaran::simpan($d);

        return back()->with('ok', 'Pengaturan surat penawaran disimpan.');
    }

    /* ═══════════════════ isi cetakan ═══════════════════ */

    /** @return list<array<string,mixed>> */
    private function butirCetak(Penawaran $p): array
    {
        return $p->items->values()->map(fn (PenawaranItem $i, int $n) => [
            'no'            => $n + 1,
            'nama'          => $i->nama,
            'keterangan'    => $i->keterangan,
            'jenis'         => $i->jenis,
            'kelompok'      => $i->jenisSebutan(),
            'jumlah'        => (int) $i->jumlah,
            'harga'         => (int) $i->harga,
            'hargaTambahan' => $i->harga_tambahan,
            'subtotal'      => (int) $i->subtotal,
            'masa'          => $i->masa(),
            /* Sekali bayar bila tanpa masa (masa 0 bulan), selain itu berlangganan:
               tiap tahun atau tiap masa yang tercantum di baris itu. */
            'siklus'        => (int) $i->masa_bulan === 0 ? 'sekali' : 'berlangganan',
            'spesifikasi'   => $i->spesifikasi(),
            'otomatis'      => (bool) $i->otomatis,
            'disesuaikan'   => (bool) $i->harga_disesuaikan,
        ])->all();
    }

    /**
     * Isi surat yang dicetak.
     *
     * Kata ganti ({nama}, {total}, ...) diganti DI SINI, di peladen, dengan
     * angka yang tersimpan, bukan di komponen cetak dari angka yang dihitung
     * ulang. Total di dalam kalimat pembuka dan total di tabel harus berasal
     * dari satu sumber.
     *
     * @return array<string,mixed>
     */
    private function susunCetak(Penawaran $p): array
    {
        $p->load(['items.produk', 'pembuat:id,name']);

        $set    = PengaturanPenawaran::semua();
        $bank   = (array) config('pembelian.bank', []);
        $usaha  = $p->perusahaan ?: $p->penerima_nama;

        $kata = [
            'nama'       => $p->penerima_nama,
            'perusahaan' => $usaha,
            'nomor'      => $p->nomor,
            'tanggal'    => $p->tanggal?->translatedFormat('j F Y') ?? '',
            'berlaku'    => $p->berlaku_sampai?->translatedFormat('j F Y') ?? '',
            'total'      => 'Rp '.number_format((int) $p->total, 0, ',', '.'),
            'modul'      => (string) $p->jumlahModul(),
            'jam'        => (string) max(1, (int) config('pembelian.kedaluwarsa_jam', 48)),
        ];

        $isi = fn (?string $teks) => PengaturanPenawaran::isi((string) $teks, $kata);

        return [
            'nomor'          => $p->nomor,
            'tanggal'        => $p->tanggal?->toDateString(),
            'tanggalPanjang' => $kata['tanggal'],
            'kota'           => $set['kota'],
            'berlaku'        => $p->berlaku_sampai?->toDateString(),
            'berlakuPanjang' => $kata['berlaku'],
            'status'         => $p->keadaan(),
            'statusLabel'    => $p->keadaanLabel(),

            'penerima' => [
                'nama' => $p->penerima_nama, 'jabatan' => $p->penerima_jabatan,
                'perusahaan' => $p->perusahaan, 'alamat' => $p->alamat,
                'email' => $p->email, 'telepon' => $p->telepon,
            ],

            'perihal' => $p->perihal ?: $set['perihal'],
            'pembuka' => PengaturanPenawaran::paragraf($isi($p->pembuka ?: $set['pembuka'])),
            'penutup' => PengaturanPenawaran::paragraf($isi($p->penutup ?: $set['penutup'])),

            'butir'    => $this->butirCetak($p),
            'modul'    => $p->jumlahModul(),
            'subtotal' => (int) $p->subtotal,
            'diskon'   => (int) $p->diskon, 'diskonLabel' => $p->diskon_label ?: 'Diskon',
            'diskonJenis' => $p->diskon_jenis, 'diskonPersen' => $p->diskonPersen(),
            'dpp'      => (int) $p->dpp,
            'ppn'      => (int) $p->ppn, 'ppnPersen' => $p->ppnPersen(),
            'total'    => (int) $p->total,
            'terbilang' => Terbilang::rupiah((int) $p->total),
            'termin'   => $p->terminRinci(),

            /* Judul sampul: yang diketik pemilik menang. Kosong berarti disusun dari data
               surat ini, tanpa angka atau klaim yang tidak ada di dalamnya. */
            'judulSampul'  => $set['judul_sampul'] !== ''
                ? $isi($set['judul_sampul'])
                : ($p->jumlahModul() > 0
                    ? $p->jumlahModul().' modul EQOHSEE untuk '.$usaha
                    : 'Penawaran platform EQOHSEE untuk '.$usaha),
            'jaminanJudul' => $set['jaminan_judul'] !== '' ? $set['jaminan_judul'] : 'Jaminan',
            'jaminan'      => array_map(
                fn (array $b) => ['judul' => $b['istilah'] ?? $b['isi'], 'ket' => $b['istilah'] !== null ? $b['isi'] : null],
                array_slice(PengaturanPenawaran::pasangan($isi($set['jaminan'])), 0, 4),
            ),
            'ruangLingkup' => PengaturanPenawaran::butir($isi($set['ruang_lingkup'])),
            'tidakTermasuk' => PengaturanPenawaran::butir($isi($set['tidak_termasuk'])),
            'tentang'      => trim($isi($set['tentang'])) !== '' ? trim($isi($set['tentang'])) : null,
            'langkah'      => array_map(
                fn (array $b) => ['judul' => $b['istilah'] ?? $b['isi'], 'ket' => $b['istilah'] !== null ? $b['isi'] : null],
                array_slice(PengaturanPenawaran::pasangan($isi($set['langkah'])), 0, 5),
            ),
            'syarat'       => PengaturanPenawaran::pasangan($isi($set['syarat'])),
            'pembayaran'   => PengaturanPenawaran::paragraf($isi($set['pembayaran'])),
            'catatan'      => PengaturanPenawaran::paragraf($isi($p->catatan)),

            /* Rekening tercetak hanya bila diizinkan DAN sudah diisi di server.
               Rekening kosong tidak dicetak sebagai baris kosong. */
            'rekening' => PengaturanPenawaran::aktif($set, 'tampilkan_rekening') && filled($bank['rekening'] ?? null)
                ? ['bank' => $bank['nama'] ?? null, 'nomor' => $bank['rekening'], 'atasNama' => $bank['atas_nama'] ?? null]
                : null,

            'penjual' => KopSurat::penjual(),
            'penandatangan' => KopSurat::penandatangan(route('pembelian.penawaran.ttd')),
            'catatanKaki'       => KopSurat::catatanKaki(),
            'lembarPersetujuan' => PengaturanPenawaran::aktif($set, 'lembar_persetujuan'),
        ];
    }
}
