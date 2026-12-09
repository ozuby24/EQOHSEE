<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{ActivityLog, Certificate, Company, Course, Enrollment, Material, Module, News,
    PostTrainingEvaluation, Procedure, Quiz, QuizAttempt, Signatory, SopEvaluation,
    SopEvaluationAttempt, TpkkpAssessment, TpkkpResponse, User};
use App\Support\{Ai, DataContoh, Diagnosa, Ikon, Kesesuaian, RingkasGalat};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class SystemController extends Controller
{
    public function index()
    {
        /* TIDAK SATU PUN UBIN BOLEH KOSONG.
           Nilai yang kosong menggambar kotak berlabel tanpa isi, dan
           kotak semacam itu terbaca sebagai halaman yang gagal dimuat —
           bukan sebagai pengaturan yang belum diisi. Terlihat pada satu
           pemasangan yang `.env`-nya memuat APP_NAME=production tanpa
           APP_ENV: ubin "Lingkungan" berdiri kosong di samping tujuh
           ubin yang terisi, dan yang tampak rusak adalah halamannya. */
        $isi = fn ($v) => trim((string) $v) === '' ? 'belum diisi' : (string) $v;

        $server = [
            'Aplikasi'     => $isi(config('app.name')),
            'Laravel'      => app()->version(),
            'PHP'          => PHP_VERSION,
            'Basis data'   => $isi(config('database.default')),
            'Lingkungan'   => $isi(app()->environment()),
            'Mode debug'   => config('app.debug') ? 'AKTIF' : 'nonaktif',
            'Zona waktu'   => $isi(config('app.timezone')),
            'Waktu server' => now()->format('d M Y · H:i:s'),
        ];
        try {
            $free = @disk_free_space(base_path()); $total = @disk_total_space(base_path());
            $server['Ruang disk'] = ($free && $total) ? $this->human($free).' / '.$this->human($total) : '—';
        } catch (\Throwable $e) { $server['Ruang disk'] = '—'; }

        // Statistik per modul — mencakup seluruh website
        $modul = [
            'Inti' => [
                'route' => null,
                'items' => ['Pengguna' => User::count(), 'Perusahaan' => Company::count(), 'Log aktivitas' => ActivityLog::count()],
            ],
            'LMS — Learning' => [
                'route' => 'courses.index',
                'items' => [
                    'Kursus' => Course::count(), 'Modul' => Module::count(), 'Materi' => Material::count(),
                    'Kuis' => Quiz::count(), 'Pendaftaran' => Enrollment::count(),
                    'Percobaan kuis' => QuizAttempt::count(), 'Sertifikat' => Certificate::count(),
                    'Penanda tangan' => Signatory::count(), 'Evaluasi trainer' => PostTrainingEvaluation::count(),
                    'Prosedur' => Procedure::count(), 'Evaluasi SOP' => SopEvaluation::count(),
                    'Percobaan SOP' => SopEvaluationAttempt::count(), 'Berita' => News::count(),
                ],
            ],
            'Safety Maturity Level' => [
                'route' => 'tpkkp.index',
                'items' => [
                    'Penilaian' => TpkkpAssessment::count(),
                    'Responden kuesioner' => TpkkpResponse::count(),
                    'Sudah dinilai' => TpkkpAssessment::whereNotNull('scores')->get()
                                        ->filter(fn($a) => !empty($a->scores))->count(),
                ],
            ],
        ];

        /* Sebaran peran: SATU peran per orang, jumlahnya = seluruh pengguna.

           Sebelumnya tiap peran dihitung dengan kuerinya sendiri. Kategorinya
           saling tumpang tindih — administrator yang juga KTT terhitung dua
           kali, akun nonaktif terhitung lagi di perannya — sehingga donatnya
           tidak proporsional dan angka "N pengguna" di atasnya tidak sama
           dengan kartu Pengguna di bawahnya. "Peserta" pun hanya mencari
           'trainee' atau null, jadi akun berperan lain yang bukan pelatih
           maupun KTT jatuh ke luar semua kategori dan hilang dari donat.

           Urutannya prioritas: yang nonaktif lebih dulu (perannya tidak
           berlaku selama nonaktif), lalu hak terluas, lalu sisanya Peserta. */
        $roles = array_fill_keys(['Administrator', 'Trainer', 'KTT', 'Auditor', 'Perusahaan', 'Peserta', 'Nonaktif'], 0);

        User::query()
            ->selectRaw('is_admin, lms_role, audit_role, active, count(*) as n')
            ->groupBy('is_admin', 'lms_role', 'audit_role', 'active')
            ->get()
            ->each(function ($b) use (&$roles) {
                $peran = match (true) {
                    $b->active === false         => 'Nonaktif',
                    (bool) $b->is_admin          => 'Administrator',
                    $b->lms_role === 'trainer'   => 'Trainer',
                    $b->lms_role === 'ktt'       => 'KTT',
                    $b->audit_role === 'auditor' => 'Auditor',
                    $b->audit_role === 'company' => 'Perusahaan',
                    default                      => 'Peserta',
                };
                $roles[$peran] += (int) $b->n;
            });

        $companies = Company::withCount('users')->orderBy('name')->get();
        $logs = ActivityLog::latest()->take(30)->get();

        // Aktivitas tujuh hari terakhir, dihitung sekali di sini.
        // Menghitungnya di peramban berarti seluruh log harus dikirim
        // hanya untuk menggambar tujuh angka.
        $hari = collect(range(6, 0))->map(fn ($i) => now()->subDays($i));
        $tren = $hari->map(fn ($d) => [
            'label'  => $d->isoFormat('dd'),
            'jumlah' => $logs->filter(fn ($l) => $l->created_at && $l->created_at->isSameDay($d))->count(),
        ])->values()->all();

        return Inertia::render('Admin/Sistem', [
            'judul'    => 'Pusat Kendali Sistem',
            'subjudul' => 'Status server, statistik modul, dan log aktivitas',

            'server' => array_map(fn ($k) => ['label' => $k, 'nilai' => (string) $server[$k]],
                                  array_keys($server)),

            'modul' => array_map(fn ($nama) => [
                'nama'  => $nama,
                'url'   => $modul[$nama]['route'] ? route($modul[$nama]['route']) : null,
                'items' => array_map(fn ($label) => [
                    'label' => $label,
                    'nilai' => $modul[$nama]['items'][$label],
                    'ikon'  => Ikon::untuk($label),
                ], array_keys($modul[$nama]['items'])),
            ], array_keys($modul)),

            'peran' => array_map(fn ($k) => ['label' => $k, 'jumlah' => $roles[$k]], array_keys($roles)),
            'tren'  => $tren,

            'perusahaan' => $companies->map(fn ($c) => [
                'id'        => $c->id,
                'nama'      => $c->name,
                'komoditas' => $c->commodity ?: null,
                'lokasi'    => $c->location ?: null,
                'pekerja'   => $c->totalWorkers(),
                'pengguna'  => $c->users_count,
                'urlUbah'   => route('admin.companies.edit', $c),

                'demo'      => (bool) $c->demo,
                // Dihitung hanya untuk perusahaan contoh: menghitungnya
                // untuk semua berarti tiga puluh kueri per perusahaan
                // pada halaman yang tidak memerlukannya.
                'isi'       => $c->demo ? DataContoh::rincianIsi($c) : null,
                'urlTandai' => route('admin.system.demo.tandai', $c),
                'urlMuat'   => route('admin.system.demo.muat', $c),
                'urlHapus'  => route('admin.system.demo.hapus', $c),
            ])->all(),

            'log' => $logs->map(fn ($l) => [
                'id'      => $l->id,
                'aksi'    => $l->action,
                'modul'   => $l->module,
                'detail'  => $l->detail,
                'oleh'    => $l->username ?: null,
                'waktu'   => $l->created_at?->format('d M · H:i'),
            ])->all(),

            'pintasan' => [
                ['url' => route('admin.companies.index'), 'label' => 'Kelola Perusahaan',
                 'sub' => 'tambah · ubah · hapus', 'warna' => '#2E6BE6',
                 'ikon' => 'M3 21V8l7-4 7 4v13M17 21V11l4 2v8M8 21v-4h4v4'],
                ['url' => route('admin.users.index'), 'label' => 'Kelola Pengguna',
                 'sub' => 'peran & akses', 'warna' => '#0FA08F',
                 'ikon' => 'M9 8a3.2 3.2 0 100 6.4 3.2 3.2 0 000-6.4zM3.5 20a5.5 5.5 0 0111 0M17 8.5a3 3 0 010 5.4M20.5 20a5 5 0 00-3-4.6'],
                ['url' => route('signatories.index'), 'label' => 'Penanda Tangan',
                 'sub' => 'sertifikat', 'warna' => '#F57C00',
                 'ikon' => 'M12 3l2 4 4 .6-3 3 .8 4-3.8-2-3.8 2 .8-4-3-3 4-.6zM6 21s2-4 6-4 6 4 6 4'],
                ['url' => route('admin.ai'), 'label' => 'Integrasi AI',
                 'sub' => 'kunci API sendiri', 'warna' => '#7C3AED',
                 'ikon' => 'M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M5.6 18.4l2.1-2.1M16.3 7.7l2.1-2.1'],
                ['url' => route('admin.pengingat'), 'label' => 'Pengingat Tindak Lanjut',
                 'sub' => 'temuan audit SMKP · email', 'warna' => '#E5484D',
                 'ikon' => 'M12 20.5a7.5 7.5 0 100-15 7.5 7.5 0 000 15zM12 9.5V13l2.3 1.6M9.5 2.8h5'],
                ['url' => route('admin.pemilik'), 'label' => 'Penetapan Pemilik',
                 'sub' => 'prosedur & berita lama', 'warna' => '#0891B2',
                 'ikon' => 'M4 7h16M4 12h10M4 17h7M17 14l2 2 4-4'],
                ['url' => route('admin.keamanan'), 'label' => 'Keamanan & Jaringan',
                 'sub' => 'jejak akses · perangkat', 'warna' => '#B91C1C',
                 'ikon' => 'M12 3l7 3v5c0 4.4-2.9 8.3-7 9.5-4.1-1.2-7-5.1-7-9.5V6l7-3zM9.5 12l1.8 1.8 3.4-3.4'],
                ['url' => route('kuesioner.admin'), 'label' => 'Kuesioner PTPKKP',
                 'sub' => 'tautan & hasil', 'warna' => '#22C55E',
                 'ikon' => 'M7 3h7l4 4v14H7a1 1 0 01-1-1V4a1 1 0 011-1zM14 3v4h4M9.5 12h5M9.5 15.5h5'],
            ],

            /* Ringkasan diagnosa ikut di halaman ini, bukan hanya di
               halamannya sendiri. Halaman diagnosa hanya dibuka orang
               yang sudah curiga ada yang salah — sementara justru
               hal-hal yang diperiksanya adalah hal yang tidak
               menimbulkan kecurigaan apa pun. */
            'diagnosa' => [
                // Simpanan, bukan hitung ulang: pemeriksaan lengkapnya
                // menyentuh skema tiap tabel, dan halaman ini hanya
                // menggambar satu lencana. Simpanannya dibuang oleh
                // setiap tindakan yang dapat mengubah jawabannya.
                'ringkas' => Diagnosa::ringkasTersimpan(),
                'url'     => route('admin.system.diagnosa'),
            ],

            'tautan' => [
                'perusahaanBaru' => route('admin.companies.create'),
                'bersihkanLog'   => route('admin.system.logs.clear'),
            ],

            'pemeliharaan' => array_map(fn ($a) => [
                'aksi'  => $a[0],
                'label' => $a[1],
                'url'   => route('admin.system.maintenance', $a[0]),
            ], [
                ['cache',  'Bersihkan semua cache'],
                ['view',   'Cache tampilan'],
                ['config', 'Cache konfigurasi'],
                ['route',  'Cache rute'],
            ]),
        ]);
    }

    public function clearLogs()
    {
        ActivityLog::truncate();
        ActivityLog::write('Bersihkan log', 'Log aktivitas dikosongkan');
        return back()->with('ok', 'Log aktivitas dibersihkan.');
    }

    /** Aksi pemeliharaan sistem */
    public function maintenance(string $aksi)
    {
        $peta = [
            'cache'  => ['optimize:clear', 'Cache aplikasi dibersihkan.'],
            'view'   => ['view:clear',     'Cache tampilan dibersihkan.'],
            'config' => ['config:clear',   'Cache konfigurasi dibersihkan.'],
            'route'  => ['route:clear',    'Cache rute dibersihkan.'],
        ];
        abort_unless(isset($peta[$aksi]), 404);

        Diagnosa::lupakanRingkas();
        Artisan::call($peta[$aksi][0]);
        ActivityLog::write('Pemeliharaan sistem', $peta[$aksi][0]);

        return back()->with('ok', $peta[$aksi][1]);
    }

    /* ═══════════ diagnosa ═══════════ */

    /**
     * Perbaikan yang dapat dijalankan dari halaman diagnosa.
     *
     * Yang di sini semuanya dapat diulang tanpa akibat berbeda, kecuali
     * dua yang ditandai `berat`: migrasi mengubah skema, dan pemotongan
     * log membuang isinya. Keduanya tetap disediakan — orang yang
     * membuka halaman ini biasanya sedang tidak punya akses SSH — tetapi
     * ditandai supaya tampilannya dapat meminta penegasan lebih dulu.
     */
    private const PERBAIKAN = [
        'tautan-storage' => [
            'label' => 'Pasang tautan storage',
            'ket'   => 'Menghubungkan public/storage ke storage/app/public supaya berkas unggahan tampil.',
            'berat' => false,
        ],
        'bangun-cache' => [
            'label' => 'Bangun cache produksi',
            'ket'   => 'Menyusun cache konfigurasi, rute, dan tampilan. Jalankan setelah menerbitkan.',
            'berat' => false,
        ],
        'antrean-ulang' => [
            'label' => 'Coba ulang antrean gagal',
            'ket'   => 'Mengembalikan seluruh pekerjaan gagal ke antrean untuk dicoba lagi.',
            'berat' => false,
        ],
        'migrasi' => [
            'label' => 'Jalankan migrasi',
            'ket'   => 'Menerapkan perubahan skema basis data yang belum jalan. Mengubah struktur data.',
            'berat' => true,
        ],
        'potong-log' => [
            'label' => 'Potong berkas log',
            'ket'   => 'Mengosongkan laravel.log. Isinya hilang — salin dulu bila masih ditelusuri.',
            'berat' => true,
        ],
    ];

    public function diagnosa()
    {
        $hasil   = Diagnosa::jalankan();
        $ringkas = Diagnosa::ringkas($hasil);

        // Lencana Pusat Kendali ikut disegarkan dari hitungan ini,
        // supaya keduanya tidak pernah menyebut angka yang berbeda.
        Diagnosa::simpanRingkas($ringkas);

        /* Kesesuaian dihitung di halaman yang sama, bukan halaman
           tersendiri. Keduanya menjawab pertanyaan yang orang datangi
           berbarengan — "sistemnya sehat?" dan "angkanya benar?" — dan
           memisahkannya berarti separuh jawabannya tidak pernah dibuka. */
        $sesuai = Kesesuaian::jalankan();

        return Inertia::render('Admin/Diagnosa', [
            'judul'    => 'Diagnosa Sistem',
            'subjudul' => 'Hal yang bila salah tidak menimbulkan galat',

            'hasil'   => $hasil,
            'ringkas' => $ringkas,
            'dijalankan' => now()->format('d M Y · H:i:s'),

            'sesuai'        => $sesuai,
            'ringkasSesuai' => Kesesuaian::ringkas($sesuai),

            'perbaikan' => array_map(fn ($k) => [
                'aksi'  => $k,
                'label' => self::PERBAIKAN[$k]['label'],
                'ket'   => self::PERBAIKAN[$k]['ket'],
                'berat' => self::PERBAIKAN[$k]['berat'],
                'url'   => route('admin.system.perbaiki', $k),
            ], array_keys(self::PERBAIKAN)),

            /* Pendamping AI hanya ditawarkan bila kuncinya memang
               terpasang. Tombol yang selalu ada lalu selalu menjawab
               "belum diaktifkan" mengajari orang untuk tidak
               menekannya. */
            'ai' => [
                'aktif' => Ai::aktif(),
                'url'   => route('admin.ai.diagnosa'),
                'atur'  => route('admin.ai'),
            ],

            'tautan' => [
                'sistem'      => route('admin.system'),
                'pemeliharaan' => route('admin.system.maintenance', 'cache'),
            ],
        ]);
    }

    /**
     * Jalankan satu perbaikan.
     *
     * Keluarannya dikembalikan apa adanya, termasuk saat gagal. Tombol
     * yang hanya berkata "berhasil" atau "gagal" memindahkan pekerjaan
     * menebak kepada orangnya — dan orang yang membuka halaman ini
     * sedang mencari tahu, bukan sedang ingin diyakinkan.
     */
    public function perbaiki(string $aksi)
    {
        abort_unless(isset(self::PERBAIKAN[$aksi]), 404);

        try {
            $keluaran = match ($aksi) {
                'tautan-storage' => $this->artisan('storage:link'),
                'bangun-cache'   => $this->artisan('config:cache')."\n"
                                   .$this->artisan('route:cache')."\n"
                                   .$this->artisan('view:cache'),
                'antrean-ulang'  => $this->artisan('queue:retry', ['id' => ['all']]),
                'migrasi'        => tap($this->artisan('migrate', ['--force' => true]),
                    fn () => Diagnosa::lupakanSkema()),
                'potong-log'     => $this->potongLog(),
            };
        } catch (\Throwable $e) {
            /* Dibuang juga di jalur gagal. Perbaikan yang gagal di
               tengah — migrasi yang menerapkan separuh berkasnya lalu
               berhenti — tetap mengubah keadaan, dan lencana yang
               menyimpan jawaban sebelumnya justru paling menyesatkan
               tepat di saat itu. */
            Diagnosa::lupakanSkema();
            Diagnosa::lupakanRingkas();

            ActivityLog::write('Perbaikan sistem gagal', $aksi.' · '.$e->getMessage(), 'sistem');

            return back()->withErrors(['perbaikan' =>
                self::PERBAIKAN[$aksi]['label'].' gagal: '.$e->getMessage()]);
        }

        Diagnosa::lupakanRingkas();
        ActivityLog::write('Perbaikan sistem', self::PERBAIKAN[$aksi]['label'], 'sistem');

        $ringkas = trim(preg_replace('/\s*\n\s*/', ' · ', trim($keluaran)));

        return back()->with('ok', self::PERBAIKAN[$aksi]['label'].' selesai.'
            .($ringkas !== '' ? ' '.mb_substr($ringkas, 0, 400) : ''));
    }

    private function artisan(string $perintah, array $argumen = []): string
    {
        Artisan::call($perintah, $argumen);

        return Artisan::output();
    }

    private function potongLog(): string
    {
        $berkas = storage_path('logs/laravel.log');

        if (!is_file($berkas)) return 'Berkas log belum ada.';

        $besar = filesize($berkas);

        /* Dipotong, bukan dihapus. Menghapus berkas yang sedang terbuka
           membuat penulisan berikutnya masuk ke berkas yang tidak lagi
           punya nama — lognya seolah berhenti sama sekali sampai proses
           web dimulai ulang. */
        file_put_contents($berkas, '');

        return $this->human((float) $besar).' dibuang.';
    }

    /* ═══════════ data contoh ═══════════ */

    /**
     * Tandai atau lepas tanda perusahaan contoh.
     *
     * Yang dijaga di sini adalah arah MENANDAI, bukan melepasnya:
     * menandai berarti membuka perusahaan itu bagi pemuat yang membuang
     * seluruh datanya. Perusahaan yang sudah berisi tidak boleh ditandai
     * begitu saja — bukan karena tidak mungkin disengaja, melainkan
     * karena kesengajaan itu perlu dikatakan dengan kalimat, bukan
     * dengan satu klik pada baris yang salah.
     */
    public function tandaiContoh(Request $request, Company $company)
    {
        $data = $request->validate([
            'demo'  => ['required', 'boolean'],
            'sadar' => ['nullable', 'string'],
        ]);

        if ($data['demo'] && !$company->demo) {
            $isi = DataContoh::hitungIsi($company);

            /* Dibandingkan setelah dipangkas dan diseragamkan hurufnya.
               Yang diminta di sini KESENGAJAAN, bukan ketepatan mengetik:
               spasi di ujung nama dan beda huruf besar-kecil tidak
               terlihat di layar, sehingga penolakannya tampak seperti
               kerusakan. Terjadi sungguhan pada perusahaan bernama
               "DEMO" — pemiliknya mengetik persis apa yang terbaca dan
               tetap ditolak. */
            $diketik = mb_strtolower(trim((string) ($data['sadar'] ?? '')));
            $harusnya = mb_strtolower(trim($company->name));

            if ($isi > 0 && $diketik !== $harusnya) {
                return back()->withErrors(['demo' =>
                    'Perusahaan "'.$company->name.'" sudah berisi '.number_format($isi, 0, ',', '.')
                    .' baris data. Menandainya sebagai perusahaan contoh membuat seluruh data itu '
                    .'dapat dibuang oleh tombol muat ulang. Ketik nama perusahaannya untuk '
                    .'menegaskan bahwa itu memang yang dimaksud — huruf besar-kecil dan spasi '
                    .'di ujung tidak diperhitungkan.']);
            }
        }

        $company->update(['demo' => $data['demo']]);

        Diagnosa::lupakanRingkas();
        ActivityLog::write($data['demo'] ? 'Tandai perusahaan contoh' : 'Lepas tanda perusahaan contoh',
            $company->name, 'sistem');

        return back()->with('ok', $data['demo']
            ? $company->name.' ditandai sebagai perusahaan contoh.'
            : 'Tanda perusahaan contoh dilepas dari '.$company->name.'.');
    }

    /**
     * Muat ulang data contoh satu perusahaan.
     *
     * Dibungkus transaksi: pemuatan yang gagal di tengah meninggalkan
     * perusahaan yang datanya sudah terbuang tetapi belum terisi —
     * keadaan yang lebih buruk daripada kedua ujungnya.
     */
    public function muatContoh(Company $company)
    {
        $this->longgarkanBatasWaktu();

        try {
            $hasil = DB::transaction(fn () => DataContoh::muat($company, auth()->user()));
        } catch (\Throwable $e) {
            return $this->galatContoh($e, 'Muat ulang data contoh '.$company->name);
        }

        Diagnosa::lupakanRingkas();
        ActivityLog::write('Muat ulang data contoh',
            $company->name.' · '.$hasil['dihapus'].' dibuang, '
            .array_sum($hasil['dibuat']).' dibuat', 'sistem');

        $pesan = 'Data contoh '.$company->name.' dimuat ulang: '
            .$hasil['dihapus'].' baris dibuang, '.array_sum($hasil['dibuat']).' baris dibuat.';

        // Catatan pemuat dinaikkan menjadi galat, bukan disisipkan ke
        // pesan berhasil: yang paling berguna dilaporkannya adalah
        // "datanya masuk tetapi masih draf", dan itu terbaca sebagai
        // kegagalan hitungan bila tidak menonjol.
        return $hasil['catatan'] === []
            ? back()->with('ok', $pesan)
            : back()->with('ok', $pesan)->withErrors(['demo' => implode(' ', $hasil['catatan'])]);
    }

    /**
     * Buang data contoh, tanpa mengisinya lagi.
     *
     * Terpisah dari "muat ulang" dan sengaja begitu: yang satu
     * menyegarkan isinya, yang ini mengosongkannya. Data contoh
     * bertahan sampai tombol INI ditekan — itulah yang membuatnya
     * dapat dipakai memeriksa alur dari input sampai laporan tanpa
     * takut hilang di tengah jalan.
     */
    public function hapusContoh(Company $company)
    {
        $this->longgarkanBatasWaktu();

        try {
            $hasil = DB::transaction(fn () => DataContoh::buang($company));
        } catch (\Throwable $e) {
            return $this->galatContoh($e, 'Pembuangan data contoh '.$company->name);
        }

        Diagnosa::lupakanRingkas();

        ActivityLog::write('Buang data contoh',
            $company->name.' · '.$hasil['dihapus'].' baris', 'sistem');

        if ($hasil['dihapus'] === 0) {
            return back()->with('ok', 'Tidak ada data contoh '.$company->name.' yang perlu dibuang.');
        }

        return back()->with('ok',
            $hasil['dihapus'].' baris data contoh '.$company->name.' dibuang dari '
            .count($hasil['rincian']).' tabel. Modulnya kini kosong.');
    }

    /**
     * Memuat atau membuang data contoh menyentuh puluhan tabel dan puluhan
     * ribu baris: 13 sampai 17 detik di SQLite dan MariaDB, 20 sampai 29 detik
     * di MySQL 8, lebih lama di server bersama. Batas bawaan PHP-FPM 30 detik
     * terlalu dekat. 115 detik mengikuti fastcgi_read_timeout 120 detik di
     * deploy/nginx-eqohsee-ssl.conf, seperti di KepatuhanController.
     *
     * Hanya menaikkan, tidak pernah menurunkan atau memasang batas baru. Nol
     * berarti tanpa batas (CLI, sebagian pemasangan); memasang 115 di sana
     * justru mengikat sisa prosesnya, termasuk proses uji yang berjalan
     * jauh lebih lama dari itu.
     *
     * ignore_user_abort: menutup tab di tengah jalan tidak boleh meninggalkan
     * pekerjaan separuh. Transaksinya selesai, atau dibatalkan seluruhnya.
     */
    private function longgarkanBatasWaktu(): void
    {
        $batas = (int) ini_get('max_execution_time');

        if ($batas > 0 && $batas < 115 && function_exists('set_time_limit')) {
            @set_time_limit(115);
        }

        ignore_user_abort(true);
    }

    /**
     * Jawaban atas pemuatan atau pembuangan data contoh yang gagal.
     *
     * Kalimat yang ditulis pemuatnya sendiri ("bukan perusahaan contoh")
     * tampil apa adanya. Selebihnya galat sungguhan, hampir selalu dari basis
     * data: pesan aslinya memuat SQL lengkap dan isi kolom, jadi yang
     * ditampilkan hanya ringkasannya (tahap, tabel, alasan dari mesin basis
     * data). Rincian lengkapnya ke log.
     *
     * Pemanggilnya membungkus kerjanya dalam transaksi, jadi sesudah galat apa
     * pun data perusahaan itu kembali ke keadaan sebelum tombolnya ditekan.
     */
    private function galatContoh(\Throwable $e, string $aksi)
    {
        if ($e instanceof \RuntimeException && !$e instanceof \PDOException) {
            return back()->withErrors(['demo' => $e->getMessage()]);
        }

        report($e);

        return back()->withErrors(['demo' => $aksi.' gagal '.RingkasGalat::dari($e).'. '
            .'Semua perubahan dibatalkan dan data sebelumnya tetap utuh. '
            .'Rincian lengkap ada di storage/logs/laravel.log.']);
    }

    private function human(float $b): string
    {
        $u = ['B','KB','MB','GB','TB']; $i = 0;
        while ($b >= 1024 && $i < 4) { $b /= 1024; $i++; }
        return round($b, 1).' '.$u[$i];
    }
}
