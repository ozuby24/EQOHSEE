<?php

use App\Http\Controllers\InvestigasiController;
use App\Http\Controllers\Karbon\DasborController as KarbonDasbor;
use App\Http\Controllers\Energi\{ApiController as EnergiApi, BodController as EnergiBod, EnpiController as EnergiEnpi,
    FaktorController as EnergiFaktor, InventarisController as EnergiGrk, LaporanController as EnergiLapor,
    ManajemenEnergiController as EnergiMe, PeriodeController as EnergiPeriode};
use App\Support\Rute;
use App\Http\Controllers\FropController;
use App\Http\Controllers\{ApdController, ApdPantauController};
use App\Http\Controllers\{LimbahController, LimbahDaftarController, LimbahPantauController};
use App\Http\Controllers\{RklRplController, TitikPantauController};
use App\Http\Controllers\MinersController;
use App\Http\Controllers\MinersDokumenController;
use App\Http\Controllers\Miners\AlurPersetujuanController as MinersAlurPersetujuanController;
use App\Http\Controllers\Miners\MasterDataController as MinersMasterDataController;
use App\Http\Controllers\Miners\PerusahaanController as MinersPerusahaanController;
use App\Http\Controllers\Miners\RiwayatKaryawanController as MinersRiwayatKaryawanController;
use App\Http\Controllers\Miners\DataLamaController as MinersDataLamaController;
use App\Http\Controllers\Miners\McuController as MinersMcuController;
use App\Http\Controllers\Miners\InduksiController as MinersInduksiController;
use App\Http\Controllers\Miners\PermitController as MinersPermitController;
use App\Http\Controllers\Miners\SimperController as MinersSimperController;
use App\Http\Controllers\Miners\KartuController as MinersKartuController;
use App\Http\Controllers\Miners\SimperLanjutanController as MinersSimperLanjutanController;
use App\Http\Controllers\Miners\PerpanjanganPermitController as MinersPerpanjanganPermitController;
use App\Http\Controllers\Hris\AbsensiController;
use App\Http\Controllers\Hris\CutiController;
use App\Http\Controllers\Hris\GajiController;
use App\Http\Controllers\Hris\KontrakController;
use App\Http\Controllers\Hris\SayaController;
use App\Http\Controllers\PerusahaanDilihatController;
use App\Http\Controllers\Hris\LemburController;
use App\Http\Controllers\Hris\HrisController;
use App\Http\Controllers\Hris\RosterController;
use App\Http\Controllers\DasborController;
use App\Http\Controllers\PembelianController;
use App\Http\Controllers\PenawaranController;
use App\Http\Controllers\{PjpAspekController, PjpChecklistController, PjpController,
    PjpEvaluasiController, PjpKinerjaController, PjpKontrakController, PjpKontrakPantauController, PjpLaporanController};
use App\Http\Controllers\{
    CertificateController, CourseController, DashboardController, EvaluationController,
    LearnController, NewsController, PersonaliaController, ProcedureController, ProfileController,
    QuizController, SopController, LandingController
};
use App\Http\Controllers\{CourseContentController, DocumentController, EvaluasiTemuanController, HazardController,
    HazardExportController, InspectionController, InspectionTemplateController,
    AngkutJalanController, AngkutKelelahanController, AngkutLaluLintasController, BlastingController, BlastingGudangController, BlastingHariController, CostController, DispatchController, PermitController, PermitDetailController, PermitLanjutController, PermitPapanController, EnergyController, EngineeringController, EnvironmentController, GeotechnicalController, GudangController, IsoController, KoController, KonservasiController, MaintenanceController, WaterController, KuesionerController, PengujianController, MineOperationsController, SignatoryController, SmkpController,
    TpkkpController, TpkkpLanjutController};
use App\Http\Controllers\{BantuanController, BerkasController, ChatController, TemuanController};
use App\Http\Controllers\Admin\{AiController, CompanyController, KeamananController, PemilikController, PengingatController, SystemController, UserController};
use App\Http\Controllers\DuaFaktorController;
use App\Http\Controllers\AuditLingkunganController;
use App\Http\Controllers\SertifikatLingkunganController;
use App\Http\Controllers\KepatuhanController;
use App\Http\Controllers\PerangkatSayaController;
use App\Http\Controllers\TurController;
use App\Http\Controllers\{BuktiAuditController, RencanaImporController, SmkpDasborController, SmkpFormulirController, SmkpPakaiUlangController, TindakLanjutController};
use App\Http\Controllers\RtpLingkunganController;
use Illuminate\Support\Facades\Route;

/* ============ PENEMUAN (publik) ============

   robots.txt dan sitemap.xml dibangkitkan, bukan berupa berkas statis di
   public/. Berkas statis menua diam-diam: modul baru ditambahkan,
   alamatnya tidak pernah masuk ke robots.txt, dan tidak ada yang memberi
   tahu siapa pun. Lihat PenemuanController. */
Route::get('robots.txt', [\App\Http\Controllers\PenemuanController::class, 'robots']);
Route::get('sitemap.xml', [\App\Http\Controllers\PenemuanController::class, 'sitemap']);
/* Penjual resmi inventaris iklan (Google AdSense, PASANG Update 29),
   dibangkitkan dari kode penerbit di Monetisasi → Pengaturan. */
Route::get('ads.txt', [\App\Http\Controllers\IklanJaringanController::class, 'adsTxt']);

/* ============ VERIFIKASI SERTIFIKAT (publik) ============ */
Route::get('verifikasi/{kode}', [\App\Http\Controllers\CertificateController::class,'verify'])->name('certificates.verify');
/* Verifikasi publik kartu Mine Permit / SIMPER dan sertifikat Miners —
   `v/{kode}` Safe Track: tanpa login, 30 per menit, kode HMAC. */
Route::get('v/{kode}', [\App\Http\Controllers\Miners\VerifikasiController::class, 'kartu'])
    ->middleware('throttle:30,1')->where('kode', '[A-Za-z0-9.]{3,60}')->name('verifikasi.kartu');
/* Verifikasi scafftag dari QR di kaki tangga perancah — tanpa login,
   token acak (bukan kode tag yang berurutan), dibatasi 30 per menit. */
Route::get('scafftag/{token}', \App\Http\Controllers\Perancah\VerifikasiController::class)
    ->middleware('throttle:30,1')->where('token', '[a-z0-9]{32}')->name('perancah.verifikasi');
/* Papan siaga Tanggap Darurat (Update 66) dari QR di pos atau layar
   ruang kendali: tanpa login, token acak, dibatasi 60 per menit. */
Route::get('siaga/{token}', \App\Http\Controllers\Darurat\SiagaController::class)
    ->middleware('throttle:60,1')->where('token', '[a-z0-9]{32}')->name('darurat.siaga');
/* Izin Kerja (Update 69): cek izin dari QR di lembar izin, dan papan
   izin aktif untuk layar ruang kendali. Tanpa login, token acak. */
Route::get('cek-izin/{token}', [\App\Http\Controllers\PermitPapanController::class, 'cek'])
    ->middleware('throttle:60,1')->where('token', '[a-z0-9]{32}')->name('izin-publik.cek');
Route::get('papan-izin/{token}', [\App\Http\Controllers\PermitPapanController::class, 'papanPublik'])
    ->middleware('throttle:60,1')->where('token', '[a-z0-9]{32}')->name('izin-publik.papan');
/* Geoteknik (Update 74): papan status lereng untuk layar pit, tanpa masuk. */
Route::get('papan-lereng/{token}', [\App\Http\Controllers\GeoInspeksiController::class, 'papanPublik'])
    ->middleware('throttle:60,1')->where('token', '[a-z0-9]{32}')->name('lereng-publik.papan');
/* Angkutan (Update 78): papan status jalan tambang untuk layar pos dan dispatch, tanpa masuk. */
Route::get('papan-jalan/{token}', [\App\Http\Controllers\AngkutLaluLintasController::class, 'papanPublik'])
    ->middleware('throttle:60,1')->where('token', '[a-z0-9]{32}')->name('jalan-publik.papan');
/* Penirisan (Update 84): papan status kolam dan titik penaatan untuk layar ruang kendali, tanpa masuk. */
Route::get('papan-air/{token}', [\App\Http\Controllers\AirPapanController::class, 'papanPublik'])
    ->middleware('throttle:60,1')->where('token', '[a-z0-9]{32}')->name('air-publik.papan');
Route::get('verifikasi-lingkungan/{kode}', [\App\Http\Controllers\SertifikatLingkunganController::class, 'verifikasi'])
    ->middleware('throttle:30,1')->name('audit-lingkungan.verifikasi');

/* ============ KUESIONER PUBLIK (tanpa login) ============ */
Route::get('q/{token}',              [KuesionerController::class,'pilih'])->name('kuesioner.pilih');
Route::get('q/{token}/selesai',      [KuesionerController::class,'selesai'])->name('kuesioner.selesai');
Route::get('q/{token}/{cat}',        [KuesionerController::class,'form'])->name('kuesioner.form');
Route::post('q/{token}/{cat}',       [KuesionerController::class,'submit'])->name('kuesioner.submit');

/* ============ PENGUJIAN PUBLIK — kuis metode PJ (tanpa login) ============
 *
 * Alurnya dijalankan server langkah demi langkah, bukan satu halaman
 * JavaScript: soal berikutnya baru ada setelah yang sekarang dijawab,
 * dan batas waktunya disimpan di server. Lihat PengujianController.
 */
Route::get('uji/{token}',            [PengujianController::class,'mulai'])->name('pengujian.mulai');
Route::post('uji/{token}/siap',      [PengujianController::class,'siap'])->name('pengujian.siap');
Route::get('uji/{token}/aturan',     [PengujianController::class,'aturan'])->name('pengujian.aturan');
Route::post('uji/{token}/jalan',     [PengujianController::class,'jalan'])->name('pengujian.jalan');
Route::get('uji/{token}/soal',       [PengujianController::class,'soal'])->name('pengujian.soal');
Route::post('uji/{token}/jawab',     [PengujianController::class,'jawab'])->name('pengujian.jawab');
Route::get('uji/{token}/selesai',    [PengujianController::class,'selesai'])->name('pengujian.selesai');

/* Halaman bayar. TERBUKA TANPA LOGIN, dan itu memang keperluannya:
   pembelinya calon pelanggan yang belum punya akun. Yang menjaganya
   token acak 48 karakter pada alamatnya — sama seperti kuesioner dan
   pengujian di atas.

   Tidak memakai id pesanan. Id berurutan berarti mengganti angkanya
   menampilkan tagihan orang lain lengkap dengan nama, telepon, dan
   nilainya, pada halaman yang memang tidak meminta login. */
/* Webhook gateway (Midtrans). Tanpa sesi dan tanpa CSRF — yang menjaganya
   tanda tangan gateway dan pencocokan nominal (App\Support\Gerbang\ProsesBayar).
   Didaftarkan SEBELUM bayar/{token}: 'webhook' tidak boleh terbaca sebagai token. */
Route::post('bayar/webhook/{gerbang}', [\App\Http\Controllers\Anggota\BayarController::class, 'webhook'])
    ->middleware('throttle:120,1')->name('bayar.webhook');
/* Alamat webhook yang dibuka di peramban (Update 60). Tanpa ini peramban
   mendapat "405 Method Not Allowed" — benar secara HTTP, tetapi terbaca
   sebagai webhook yang rusak oleh siapa pun yang memeriksanya. */
Route::get('bayar/webhook/{gerbang}', [\App\Http\Controllers\Anggota\BayarController::class, 'webhookAktif'])
    ->middleware('throttle:30,1')->name('bayar.webhook.aktif');
Route::get('bayar/{token}/menunggu', [\App\Http\Controllers\Anggota\BayarController::class, 'menunggu'])->name('bayar.menunggu');
/* Faktur / kwitansi yang dapat dicetak (Update 29) — token yang sama dengan halaman bayar. */
Route::get('bayar/{token}/faktur', [\App\Http\Controllers\Anggota\BayarController::class, 'faktur'])
    ->middleware('throttle:30,1')->name('bayar.faktur');
/* Gambar tanda tangan di faktur: hanya bagi pemegang token tagihan yang sah (Update 50). */
Route::get('bayar/{token}/faktur/ttd', [\App\Http\Controllers\TandaTanganController::class, 'faktur'])
    ->middleware('throttle:60,1')->name('bayar.faktur.ttd');
/* Pendaftaran akun demo lewat tautan sekali pakai (Update 52) — dibuka
   tanpa masuk; yang menjaganya token acak 48 karakter dan batas laju. */
Route::get('demo/{token}', [\App\Http\Controllers\DemoDaftarController::class, 'lihat'])
    ->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('demo.daftar');
Route::post('demo/{token}', [\App\Http\Controllers\DemoDaftarController::class, 'simpan'])
    ->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('demo.daftar.simpan');
/* Undangan anggota tim workspace (Update 30) — dapat dibuka sebelum masuk. */
Route::get('undangan/{token}', [\App\Http\Controllers\Anggota\TimController::class, 'lihat'])
    ->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('undangan.lihat');
Route::post('bayar/{token}/gerbang', [\App\Http\Controllers\Anggota\BayarController::class, 'gerbang'])
    ->middleware('throttle:10,1')->name('bayar.gerbang');
/* Gerbang SIMULASI (Update 35) — halaman QRIS uji yang dapat dibuka siapa pun
   pemegang tautan bertoken (seperti halaman hosted gateway); tombol
   simulatornya hanya bagi admin & akun penguji, lewat rute di grup auth. */
Route::get('bayar/{token}/simulasi', [\App\Http\Controllers\Anggota\BayarController::class, 'simulasi'])
    ->where('token', '[A-Za-z0-9]{20,80}')->middleware('throttle:60,1')->name('bayar.simulasi');

/* Harga EQOHSEE Cloud — publik. Di server dedicated dialihkan ke katalog lisensi. */
Route::get('harga', [\App\Http\Controllers\Anggota\HargaController::class, 'index'])->name('harga');

Route::get('bayar/{token}',        [PembelianController::class, 'bayar'])->name('pembelian.bayar');
Route::post('bayar/{token}/bukti', [PembelianController::class, 'unggahBukti'])->name('pembelian.bukti');

/* ============ ETALASE JUAL (publik) ============

   Yang membacanya calon pembeli yang belum punya akun; di balik login
   ia hanya terbaca oleh orang yang sudah membeli.

   Pemesanannya dibatasi lajunya. Tanpa itu satu skrip dapat menerbitkan
   ribuan tagihan semalaman — tidak satu pun berisi uang, tetapi tagihan
   yang sungguhan tenggelam di baliknya, dan nomor registernya melompat
   ribuan angka. Enam per menit per alamat: cukup longgar untuk orang
   yang salah pilih lalu memesan ulang, cukup ketat untuk skrip. */
Route::get('katalog', [PembelianController::class, 'publik'])->name('katalog.publik');
Route::post('katalog/pesan', [PembelianController::class, 'pesanPublik'])
    ->middleware('throttle:6,1')->name('katalog.pesan');

Route::get('/', fn () => auth()->check()
    ? redirect(\App\Support\Lapangan::berandaUntuk())
    : app(LandingController::class)->index())->name('beranda');

/* ── Kebijakan privasi ──
 *
 * DI LUAR grup 'auth' dengan sengaja, dan uji penjagaannya memastikan
 * ia tetap begitu. Google Play memeriksa alamat ini dari perangkat
 * peninjau yang tidak punya akun di sini; begitu halamannya mengalihkan
 * ke /login, peninjauan gagal dengan pesan yang tidak menyinggung
 * sebabnya sama sekali — dan yang membacanya akan mencari di Play
 * Console, bukan di berkas rute.
 *
 * Dua bahasa pada dua alamat, bukan satu halaman dengan pengalih:
 * Play menyimpan SATU alamat, dan alamat yang isinya berubah menurut
 * tebakan bahasa peramban menyulitkan pembuktian isi mana yang dinilai.
 *
 * Digambar dengan Blade biasa, bukan Inertia: tidak ada bundel JS yang
 * harus dimuat lebih dulu, jadi tetap terbuka di jaringan site tambang
 * dan pada peramban peninjau yang mematikan JavaScript.
 */
Route::view('/kebijakan-privasi', 'hukum.kebijakan-privasi', [
    'surel' => config('hukum.surel'),
])->name('hukum.privasi');

Route::view('/privacy-policy', 'hukum.privacy-policy', [
    'surel' => config('hukum.surel'),
])->name('hukum.privacy');

/* ── Hapus akun ──
 *
 * Google Play mewajibkan aplikasi yang dapat membuat akun menyediakan
 * alamat web tempat penghapusan akun dapat DIMINTA tanpa memasang
 * aplikasinya. Sama seperti kebijakan privasi: di luar grup 'auth',
 * Blade biasa, terbuka tanpa JavaScript. */
Route::view('/hapus-akun', 'hukum.hapus-akun', [
    'surel' => config('hukum.surel'),
])->name('hukum.hapus-akun');

Route::view('/delete-account', 'hukum.delete-account', [
    'surel' => config('hukum.surel'),
])->name('hukum.delete-account');

/* ── Panduan dan halaman kepercayaan (PASANG Update 48) ──
 *
 * Bacaan terbuka yang digambar server, tanpa JavaScript: tulisan praktik
 * keselamatan di /panduan, ditambah Tentang, Hubungi kami, Kebijakan
 * redaksi, dan Syarat layanan. Di luar grup 'auth' dengan sengaja, dan
 * uji penjagaannya (PanduanTest) memastikan alamatnya tidak tertutup
 * robots.txt.
 *
 * Alamat kontak BUKAN /kontak: robots.txt menutup awalan /ko (modul KO,
 * SPIP), dan robots.txt mencocokkan AWALAN, jadi /kontak ikut tertutup.
 */
Route::get('/panduan', [\App\Http\Controllers\PublikController::class, 'panduan'])->name('panduan.indeks');
Route::get('/panduan/{slug}', [\App\Http\Controllers\PublikController::class, 'artikel'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('panduan.artikel');
Route::get('/tentang', [\App\Http\Controllers\PublikController::class, 'tentang'])->name('publik.tentang');
Route::get('/hubungi-kami', [\App\Http\Controllers\PublikController::class, 'hubungi'])->name('publik.kontak');
Route::get('/kebijakan-redaksi', [\App\Http\Controllers\PublikController::class, 'redaksi'])->name('publik.redaksi');
Route::get('/syarat-layanan', [\App\Http\Controllers\PublikController::class, 'syarat'])->name('publik.syarat');

/* ── Unduh aplikasi Android (PASANG Update 54) ──
 *
 * Terbuka tanpa masuk. Gerbang iklan Monetag sebelum unduhan diatur admin
 * (mati secara bawaan); izin dan berkasnya diperiksa server, jadi alamat
 * berkas tidak dapat dipakai melompati gerbang. Nama rutenya bersegmen
 * `unduh`, yang tidak pernah memuat unit AdSense (Jaringan). */
Route::get('/aplikasi', [\App\Http\Controllers\AplikasiController::class, 'unduh'])->name('aplikasi.unduh');
Route::post('/aplikasi/izin', [\App\Http\Controllers\AplikasiController::class, 'izin'])
    ->middleware('throttle:20,1')->name('aplikasi.unduh.izin');
Route::get('/aplikasi/unduh', [\App\Http\Controllers\AplikasiController::class, 'berkas'])
    ->middleware('throttle:20,1')->name('aplikasi.unduh.berkas');

/* 'verified' dipasang di sini, bukan per rute: halaman yang lupa
   memakainya tidak menimbulkan galat apa pun — ia hanya diam-diam
   terbuka bagi akun yang emailnya belum terbukti dimiliki pendaftarnya.
   Halaman verifikasi sendiri berada di routes/auth.php, di luar grup ini,
   supaya tidak menghalangi jalan menuju dirinya sendiri. */
Route::middleware(['auth', 'verified'])->group(function () {

    /* /dashboard adalah RINGKASAN SITUS, bukan dasbor pembelajaran.
     *
       Sebelumnya terbalik: seluruh pengalihan sesudah masuk menuju
       route('dashboard'), dan nama itu dipegang dasbor LMS. Akibatnya
       setiap orang — kepala teknik tambang sekalipun — mendarat di
       halaman kursusnya sendiri, dan harus mencari sendiri jalan ke
       ringkasan situs yang seharusnya ia lihat lebih dulu.

       Ditukar di sini, bukan dengan mengubah kedelapan pemanggil
       route('dashboard') satu per satu: nama rutenya yang salah tuju,
       bukan pemanggilnya. Menukarnya di satu tempat membuat kedelapannya
       benar sekaligus, dan tidak ada yang tertinggal. */
    Route::get('/dashboard', [DasborController::class, 'index'])->name('dashboard');

    /* Dasbor pembelajaran, sekarang beralamat sesuai modulnya.
       Ia menjawab pertanyaan seorang PESERTA tentang kursusnya sendiri —
       pertanyaan yang sah, tetapi bukan pertanyaan pertama yang dibawa
       orang saat membuka aplikasi ini. */
    Route::get('/lms', [DashboardController::class, 'index'])->name('lms.dasbor');

    /* Pengenalan situs bagi akun baru.
     *
     * Isinya diambil terpisah, bukan dititipkan pada prop bersama:
     * sembilan setengah kilobita yang ikut pada tiap pembukaan halaman
     * adalah harga yang dibayar terus-menerus untuk sesuatu yang dibaca
     * sekali. Lihat TurController.
     *
     * Berada di dalam grup 'verified' seperti halaman lain — pengenalan
     * modul bagi akun yang emailnya belum terbukti dimiliki pendaftarnya
     * memperkenalkan situs kepada orang yang belum tentu berhak ada di
     * dalamnya. */
    Route::get('/tur', [TurController::class, 'isi'])->name('tur.isi');
    Route::post('/tur/selesai', [TurController::class, 'selesai'])->name('tur.selesai');

    /* /dasbor dipertahankan sebagai PENGALIHAN, bukan dihapus.
       Alamat ini sudah beredar — ditandai orang di peramban, ditempel di
       grup WhatsApp, dan tertulis pada tangkapan layar yang sudah
       dikirim. Menghapusnya mengubah tautan yang pernah dibagikan
       menjadi halaman galat, dan yang membukanya menyimpulkan
       aplikasinya rusak, bukan alamatnya yang pindah. */
    Route::redirect('/dasbor', '/dashboard')->name('dasbor');

    /* Register temuan lintas modul. Berdiri di luar modul mana pun karena
       ia justru menyatukan kelimanya — menaruhnya di dalam salah satu modul
       akan menyiratkan bahwa isinya hanya milik modul itu. */
    Route::get('/temuan', [TemuanController::class, 'index'])->name('temuan.index');

    /* Menetapkan penanggung jawab dan tenggat dari register. Sumbernya
       dibatasi ke lima yang dikenal — alamat yang menerima nama kelas
       sembarang dari luar adalah cara paling mudah membuat pengguna
       menyentuh model yang tidak dimaksudkan. */
    Route::post('/temuan/{sumber}/{id}/tugaskan', [TemuanController::class, 'tugaskan'])
        ->whereIn('sumber', ['tindak-lanjut', 'smkp', 'ko', 'hazard', 'inspeksi'])
        ->whereNumber('id')
        ->name('temuan.tugaskan');

    /* ---- Berkas tertutup ----

       Satu pintu bagi dokumen, tanda tangan, foto bahaya, foto inspeksi,
       dan MSDS. Sebelumnya kelimanya tergeletak di disk publik, dan
       `storage:link` menjadikannya terbaca dari eqohsee.id/storage/…
       tanpa login — termasuk gambar tanda tangan yang dicetak pada tiap
       sertifikat sebagai bukti persetujuan.

       Berada di dalam grup ini, jadi 'auth' dan 'verified' berlaku
       tanpa perlu disebut. Batas perusahaannya ditegakkan oleh scope
       modelnya sendiri; lihat BerkasController. */
    Route::get('berkas/{jenis}/{baris}/{i?}', [BerkasController::class, 'sajikan'])
        ->whereIn('jenis', array_keys(\App\Support\Berkas::tersaji()))
        ->whereNumber('baris')->whereNumber('i')
        ->name('berkas.sajikan');

    Route::get('berkas/{jenis}/{baris}/unduh/{i?}', [BerkasController::class, 'unduh'])
        ->whereIn('jenis', array_keys(\App\Support\Berkas::tersaji()))
        ->whereNumber('baris')->whereNumber('i')
        ->name('berkas.unduh');

    /* ---- Kursus ---- */
    /* Rute admin didaftarkan LEBIH DULU: 'courses/create' harus dicoba
       sebelum 'courses/{course}', kalau tidak "create" tertangkap sebagai
       id kursus, pengikatan modelnya gagal, dan tombol Tambah Kursus
       berujung 404. Urutan ini tidak terlihat pada `route:list` — daftar
       itu diurutkan menurut abjad, bukan menurut urutan pendaftaran. */
    Route::resource('courses', CourseController::class)->except(['index', 'show'])->middleware('can:admin');
    Route::resource('courses', CourseController::class)->only(['index', 'show']);

    /* ---- Belajar ---- */
    Route::post('courses/{course}/enroll',  [LearnController::class, 'enroll'])->name('courses.enroll');
    Route::get('learn/{course}',            [LearnController::class, 'show'])->name('learn.show');

    /* Satu materi punya alamatnya sendiri, di bawah kursusnya.
       Kursusnya ikut di alamat — bukan demi kerapian melainkan supaya
       ada yang dapat diperiksa: materi milik kursus lain yang nomornya
       kebetulan ditebak harus 404, dan pemeriksaan itu butuh kedua
       nomornya. */
    Route::get('learn/{course}/materi/{material}', [LearnController::class, 'materi'])->name('learn.materi');

    Route::post('materials/{material}/complete', [LearnController::class, 'selesaiMateri'])->name('materials.complete');
    Route::post('materials/{material}/tanya',    [LearnController::class, 'tanya'])->name('materials.tanya');
    Route::delete('diskusi/{discussion}',        [LearnController::class, 'hapusTanya'])->name('materials.tanya.hapus');

    Route::post('modules/{module}/complete',[LearnController::class, 'complete'])->name('modules.complete');
    Route::post('notes/{module}',           [LearnController::class, 'saveNote'])->name('notes.save');

    /* ---- Kuis (dinilai di server) ---- */
    Route::get('quizzes/{quiz}',        [QuizController::class, 'show'])->name('quizzes.show');
    Route::post('quizzes/{quiz}/submit',[QuizController::class, 'submit'])->name('quizzes.submit');

    /* Hasil punya alamatnya sendiri. Menggambarnya langsung dari POST
       membuat halaman itu tidak dapat dimuat ulang maupun ditautkan:
       peramban akan mengirim ulang jawabannya, dan percobaan kedua
       tercatat tanpa ada yang benar-benar mengerjakannya lagi. */
    Route::get('quizzes/{quiz}/hasil/{attempt}', [QuizController::class, 'hasil'])->name('quizzes.result');

    /* ---- Prosedur ---- */
    Route::resource('procedures', ProcedureController::class)->only(['index']);
    Route::resource('procedures', ProcedureController::class)->except(['index','show'])->middleware('can:admin');

    /* ---- Evaluasi SOP (kunci jawaban tidak dikirim ke klien) ---- */
    Route::get('sop',                     [SopController::class, 'index'])->name('sop.index');
    Route::get('sop/{evaluation}',        [SopController::class, 'show'])->name('sop.show');
    Route::post('sop/{evaluation}/grade', [SopController::class, 'grade'])->name('sop.grade');
    Route::get('sop/{evaluation}/hasil/{attempt}', [SopController::class, 'hasil'])->name('sop.result');

    /* ---- Observasi operator loader (FROP) ----
       Program pembinaan operator excavator: sesi observasi cycle time,
       performa per operator, KPI bulanan, temuan & CA, coaching log. */
    Route::prefix('frop')->name('frop.')->group(function () {
        Route::get('sesi',                     [FropController::class, 'index'])->name('index');
        Route::get('sesi/buat',                [FropController::class, 'create'])->name('create');
        Route::post('sesi',                    [FropController::class, 'store'])->name('store');
        Route::get('sesi/{observasi}',         [FropController::class, 'show'])->whereNumber('observasi')->name('show');
        Route::get('sesi/{observasi}/ubah',    [FropController::class, 'edit'])->whereNumber('observasi')->name('edit');
        Route::put('sesi/{observasi}',         [FropController::class, 'update'])->whereNumber('observasi')->name('update');
        Route::delete('sesi/{observasi}',      [FropController::class, 'destroy'])->whereNumber('observasi')
            ->middleware('can:admin')->name('destroy');
        Route::put('sesi/{observasi}/ca',      [FropController::class, 'ca'])->whereNumber('observasi')->name('ca');

        Route::get('operator',                 [FropController::class, 'operator'])->name('operator');
        Route::get('kpi',                      [FropController::class, 'kpi'])->name('kpi');
        Route::get('tracker',                  [FropController::class, 'tracker'])->name('tracker');

        Route::get('coaching',                 [FropController::class, 'coaching'])->name('coaching');
        Route::post('coaching',                [FropController::class, 'simpanCoaching'])->name('coaching.store');
        Route::put('coaching/{coaching}',      [FropController::class, 'ubahCoaching'])->whereNumber('coaching')->name('coaching.update');
        Route::delete('coaching/{coaching}',   [FropController::class, 'hapusCoaching'])->whereNumber('coaching')
            ->middleware('can:admin')->name('coaching.destroy');

        Route::get('impor',                    [FropController::class, 'impor'])->name('impor');
        Route::post('impor',                   [FropController::class, 'kirimImpor'])->name('impor.kirim');
        Route::get('panduan',                  [FropController::class, 'panduan'])->name('panduan');
    });

    /* ---- Sertifikat ---- */
    Route::get('certificates',               [CertificateController::class, 'index'])->name('certificates.index');
    Route::post('certificates/{course}',     [CertificateController::class, 'store'])->name('certificates.store');
    Route::get('certificates/{certificate}', [CertificateController::class, 'show'])->name('certificates.show');

    /* ---- Berita ----

       Rute admin didaftarkan lebih dulu. Kalau tidak, 'news/{news}'
       menangkap 'news/create' sebagai id berita, pengikatan modelnya
       gagal, dan tombol "Berita Baru" berujung 404 — bukan galat izin
       yang menjelaskan apa pun. */
    Route::resource('news', NewsController::class)->except(['index','show'])->middleware('can:admin');
    Route::resource('news', NewsController::class)->only(['index','show']);

    /* Tandai sudah dibaca. DI LUAR grup admin: yang menandainya adalah
       pembacanya, bukan yang menerbitkannya. Pengumuman keselamatan
       yang hanya dapat ditandai administrator tidak menjawab satu pun
       pertanyaan yang membuatnya dicatat. */
    Route::post('news/{news}/baca', [NewsController::class, 'baca'])->name('news.baca');

    /* ---- Evaluasi Pasca-Pelatihan (oleh trainer) ---- */
    Route::get('evaluations',              [EvaluationController::class, 'index'])->name('evaluations.index');
    Route::get('evaluations/{evaluation}', [EvaluationController::class, 'show'])->name('evaluations.show');
    Route::middleware('can:trainer')->group(function () {
        Route::get('evaluations-create',          [EvaluationController::class, 'create'])->name('evaluations.create');
        Route::post('evaluations',                [EvaluationController::class, 'store'])->name('evaluations.store');
        Route::get('evaluations/{evaluation}/edit',[EvaluationController::class, 'edit'])->name('evaluations.edit');
        Route::put('evaluations/{evaluation}',    [EvaluationController::class, 'update'])->name('evaluations.update');
        Route::delete('evaluations/{evaluation}', [EvaluationController::class, 'destroy'])->name('evaluations.destroy');
    });

    /* ---- Kelola konten kursus (admin) ---- */
    Route::middleware('can:admin')->group(function () {
        Route::get('courses/{course}/manage',      [CourseContentController::class,'manage'])->name('manage.course');
        Route::post('courses/{course}/modules',    [CourseContentController::class,'storeModule'])->name('manage.module.store');
        Route::put('modules/{module}',             [CourseContentController::class,'updateModule'])->name('manage.module.update');
        Route::delete('modules/{module}',          [CourseContentController::class,'destroyModule'])->name('manage.module.destroy');
        Route::post('modules/{module}/materials',  [CourseContentController::class,'storeMaterial'])->name('manage.material.store');

        /* 'materials/{material}/kelola', bukan 'materials/{material}/edit'.
           Alamat '…/edit' sudah dipakai konvensi resource di modul lain
           dan mengundang orang mengira ada resource controller penuh di
           sini — padahal yang ada hanya satu formulir ikhtisar. */
        Route::get('materials/{material}/kelola',  [CourseContentController::class,'editMaterial'])->name('manage.material.edit');
        Route::put('materials/{material}',         [CourseContentController::class,'updateMaterial'])->name('manage.material.update');
        Route::post('materials/{material}/lampiran',[CourseContentController::class,'storeAttachment'])->name('manage.attachment.store');
        Route::delete('lampiran/{attachment}',     [CourseContentController::class,'destroyAttachment'])->name('manage.attachment.destroy');

        Route::delete('materials/{material}',      [CourseContentController::class,'destroyMaterial'])->name('manage.material.destroy');
        Route::post('courses/{course}/quizzes',    [CourseContentController::class,'storeQuiz'])->name('manage.quiz.store');
        Route::delete('quizzes/{quiz}',            [CourseContentController::class,'destroyQuiz'])->name('manage.quiz.destroy');
        Route::post('quizzes/{quiz}/questions',    [CourseContentController::class,'storeQuestion'])->name('manage.question.store');
        Route::delete('questions/{question}',      [CourseContentController::class,'destroyQuestion'])->name('manage.question.destroy');

        Route::get('signatories',               [SignatoryController::class,'index'])->name('signatories.index');
        Route::post('signatories',              [SignatoryController::class,'store'])->name('signatories.store');
        Route::put('signatories/{signatory}',   [SignatoryController::class,'update'])->name('signatories.update');
        Route::delete('signatories/{signatory}',[SignatoryController::class,'destroy'])->name('signatories.destroy');
    });


    /* ================= WEBSITE #1b — Authority: kelayakan kerja =================

       Diletakkan tepat sesudah LMS: keduanya berbicara tentang orang yang
       sama. LMS menerbitkan sertifikat pelatihan internal; Authority
       menyimpan seluruh berkas kelayakan kerjanya — kompetensi, MCU, dan
       kartu masuk tambang — dan menjawab satu pertanyaan yang ditanyakan
       setiap pagi di gerbang: boleh atau tidak orang ini bekerja hari ini. */
    /* ================= MINERS =================
     *
     * MCU → Mine Permit → SIMPER, satu rantai berurutan. Rutenya
     * mengikuti urutan itu, bukan abjad: bilah samping adalah tempat
     * orang belajar urutan sebuah proses tanpa membaca petunjuk.
     */
    Route::prefix('miners')->name('miners.')->where(Rute::id('ajuan', 'company', 'id', 'induksi', 'iup', 'mcu', 'orang', 'pekerja', 'pelanggaran', 'permit', 'perpanjangan', 'rujukan', 'simper', 'unit'))->group(function () {
        Route::get('dasbor', [MinersController::class, 'dasbor'])->name('dasbor');

        /* Seluruh rute berkata-tetap didaftarkan SEBELUM rute
           ber-{pekerja}. `miners/mcu` cocok pula dengan pola
           `miners/{pekerja}`, dan yang terdaftar lebih dahulu yang
           menang — terbalik, halaman MCU akan mencari pekerja bernomor
           "mcu" lalu memulangkan 404 yang membingungkan. */

        /* MCU — mcusController, mcu_detailsController, rujukan_formsController
           Safe Track. Rute berkata-tetap (ekspor, orang/…, rujukan/…)
           didaftarkan sebelum yang berparameter. */
        Route::prefix('mcu')->name('mcu.')->group(function () {
            Route::get('/',  [MinersMcuController::class, 'index'])->name('index');
            Route::post('/', [MinersMcuController::class, 'store'])->name('store');
            Route::get('ekspor', [MinersMcuController::class, 'ekspor'])->name('ekspor');

            Route::get('orang/{orang}/sertifikat', [MinersMcuController::class, 'sertifikat'])
                ->name('sertifikat');
            Route::get('rujukan/{rujukan}/surat', [MinersMcuController::class, 'suratRujukan'])
                ->name('rujukan.surat');
            Route::delete('rujukan/{rujukan}', [MinersMcuController::class, 'hapusRujukan'])
                ->name('rujukan.hapus');

            Route::put('{mcu}',    [MinersMcuController::class, 'update'])->name('update');
            Route::delete('{mcu}', [MinersMcuController::class, 'destroy'])->name('destroy');

            Route::post('{mcu}/orang',                  [MinersMcuController::class, 'tambahOrang'])->name('orang.tambah');
            Route::put('{mcu}/orang/{orang}',           [MinersMcuController::class, 'ubahOrang'])->name('orang.ubah');
            Route::delete('{mcu}/orang/{orang}',        [MinersMcuController::class, 'hapusOrang'])->name('orang.hapus');
            Route::post('{mcu}/orang/{orang}/hasil',    [MinersMcuController::class, 'hasil'])->name('hasil');
            Route::post('{mcu}/orang/{orang}/perbaiki', [MinersMcuController::class, 'perbaiki'])->name('perbaiki');
            Route::post('{mcu}/orang/{orang}/rujukan',  [MinersMcuController::class, 'rujukan'])->name('rujukan');
            Route::post('{mcu}/tindak',                 [MinersMcuController::class, 'tindak'])->name('tindak');

            Route::get('{id}', [MinersMcuController::class, 'rincian'])->name('rincian');

            Route::post('{id}/ajukan-ulang', [MinersDokumenController::class, 'ajukanUlang'])
                ->defaults('jenis', 'mcu')->name('ajukan-ulang');

            /* "Kirim" — langkah pengaju disetujui oleh pengajunya sendiri. */
            Route::post('{id}/kirim', [MinersDokumenController::class, 'kirim'])
                ->defaults('jenis', 'mcu')->name('kirim');
        });

        /* Induksi — induction_registrationsController Safe Track. */
        Route::prefix('induksi')->name('induksi.')->group(function () {
            Route::get('/',  [MinersInduksiController::class, 'index'])->name('index');
            Route::post('/', [MinersInduksiController::class, 'store'])->name('store');
            Route::get('ekspor', [MinersInduksiController::class, 'ekspor'])->name('ekspor');

            Route::get('peserta/{orang}/sertifikat', [MinersInduksiController::class, 'sertifikat'])
                ->name('sertifikat');

            Route::put('{induksi}',    [MinersInduksiController::class, 'update'])->name('update');
            Route::delete('{induksi}', [MinersInduksiController::class, 'destroy'])->name('destroy');

            Route::post('{induksi}/orang',               [MinersInduksiController::class, 'tambahOrang'])->name('orang.tambah');
            Route::delete('{induksi}/orang/{orang}',     [MinersInduksiController::class, 'hapusOrang'])->name('orang.hapus');
            Route::post('{induksi}/orang/{orang}/nilai', [MinersInduksiController::class, 'nilai'])->name('nilai');
            Route::post('{induksi}/jadwal',              [MinersInduksiController::class, 'jadwal'])->name('jadwal');
            Route::post('{induksi}/tindak',              [MinersInduksiController::class, 'tindak'])->name('tindak');

            Route::get('{id}', [MinersInduksiController::class, 'rincian'])->name('rincian');

            Route::post('{id}/ajukan-ulang', [MinersDokumenController::class, 'ajukanUlang'])
                ->defaults('jenis', 'induksi')->name('ajukan-ulang');

            Route::post('{id}/kirim', [MinersDokumenController::class, 'kirim'])
                ->defaults('jenis', 'induksi')->name('kirim');
        });

        /* Mine Permit — mine_permitsController dan MasaBerlakuController Safe Track. */
        Route::prefix('permit')->name('permit.')->group(function () {
            Route::get('/',  [MinersPermitController::class, 'index'])->name('index');
            Route::post('/', [MinersPermitController::class, 'store'])->name('store');
            Route::get('ekspor', [MinersPermitController::class, 'ekspor'])->name('ekspor');
            Route::post('sinkron', [MinersPermitController::class, 'sinkron'])->name('sinkron');

            Route::put('{permit}',    [MinersPermitController::class, 'update'])->name('update');
            Route::delete('{permit}', [MinersPermitController::class, 'destroy'])
                ->middleware('can:admin')->name('destroy');

            Route::post('{permit}/berkas',       [MinersPermitController::class, 'berkas'])->name('berkas');
            Route::post('{permit}/foto',         [MinersPermitController::class, 'foto'])->name('foto');
            Route::post('{permit}/masa-berlaku', [MinersPermitController::class, 'masaBerlaku'])->name('masa-berlaku');
            Route::post('{permit}/status',       [MinersPermitController::class, 'status'])->name('status');
            Route::post('{permit}/cabut',        [MinersPermitController::class, 'cabut'])->name('cabut');
            Route::post('{permit}/tindak',       [MinersPermitController::class, 'tindak'])->name('tindak');

            Route::get('{id}', [MinersPermitController::class, 'rincian'])->name('rincian');

            Route::post('{id}/ajukan-ulang', [MinersDokumenController::class, 'ajukanUlang'])
                ->defaults('jenis', 'permit')->name('ajukan-ulang');

            Route::post('{id}/kirim', [MinersDokumenController::class, 'kirim'])
                ->defaults('jenis', 'permit')->name('kirim');
        });

        /* Perpanjangan Mine Permit — extendcardsController Safe Track. */
        Route::prefix('perpanjangan-permit')->name('perpanjangan-permit.')->group(function () {
            Route::get('/',  [MinersPerpanjanganPermitController::class, 'index'])->name('index');
            Route::post('/', [MinersPerpanjanganPermitController::class, 'store'])->name('store');
            Route::get('{id}', [MinersPerpanjanganPermitController::class, 'rincian'])->name('rincian');
            Route::post('{perpanjangan}/tindak', [MinersPerpanjanganPermitController::class, 'tindak'])
                ->name('tindak');
            Route::post('{perpanjangan}/ajukan-ulang', [MinersPerpanjanganPermitController::class, 'ajukanUlang'])
                ->name('ajukan-ulang');
        });

        /* SIMPER — form_simpersController, form_simper_detailsController Safe Track. */
        Route::prefix('simper')->name('simper.')->group(function () {
            Route::get('/',  [MinersSimperController::class, 'index'])->name('index');
            Route::post('/', [MinersSimperController::class, 'store'])->name('store');
            Route::post('deteksi-sim', [MinersSimperController::class, 'deteksi'])->name('deteksi');
            Route::get('ekspor', [MinersSimperController::class, 'ekspor'])->name('ekspor');

            Route::put('{simper}',    [MinersSimperController::class, 'update'])->name('update');
            Route::delete('{simper}', [MinersSimperController::class, 'destroy'])
                ->middleware('can:admin')->name('destroy');

            Route::post('{simper}/unit',          [MinersSimperController::class, 'unit'])->name('unit.tambah');
            Route::put('{simper}/unit/{unit}',    [MinersSimperController::class, 'unitUbah'])->name('unit.ubah');
            Route::delete('{simper}/unit/{unit}', [MinersSimperController::class, 'unitHapus'])->name('unit.hapus');

            Route::post('{simper}/masa-berlaku', [MinersSimperController::class, 'masaBerlaku'])->name('masa-berlaku');
            Route::post('{simper}/status',       [MinersSimperController::class, 'status'])->name('status');
            Route::post('{simper}/tindak',       [MinersSimperController::class, 'tindak'])->name('tindak');

            Route::get('{id}', [MinersSimperController::class, 'rincian'])->name('rincian');

            Route::post('{id}/ajukan-ulang', [MinersDokumenController::class, 'ajukanUlang'])
                ->defaults('jenis', 'simper')->name('ajukan-ulang');

            /* "Kirim" — langkah pengaju disetujui oleh pengajunya sendiri. */
            Route::post('{id}/kirim', [MinersDokumenController::class, 'kirim'])
                ->defaults('jenis', 'simper')->name('kirim');
        });

        /* SIMPER Lanjutan — Penambahan Unit, Upgrade SIMPER, Perpanjangan
           SIMPER (form_simper_exts, form_upgrade_simpers, extendsimpers). */
        Route::prefix('simper-lanjutan')->name('lanjutan.')->group(function () {
            Route::post('/', [MinersSimperLanjutanController::class, 'store'])->name('store');
            Route::get('ekspor', [MinersSimperLanjutanController::class, 'ekspor'])->name('ekspor');
            Route::get('{id}', [MinersSimperLanjutanController::class, 'rincian'])->name('rincian');
            Route::post('{ajuan}/unit', [MinersSimperLanjutanController::class, 'unit'])->name('unit');
            Route::delete('{ajuan}/unit/{unit}', [MinersSimperLanjutanController::class, 'unitHapus'])->name('unit.hapus');
            Route::post('{ajuan}/kirim', [MinersSimperLanjutanController::class, 'kirim'])->name('kirim');
            Route::post('{ajuan}/ajukan-ulang', [MinersSimperLanjutanController::class, 'ajukanUlang'])->name('ajukan-ulang');
            Route::post('{ajuan}/tindak', [MinersSimperLanjutanController::class, 'tindak'])->name('tindak');
            Route::delete('{ajuan}', [MinersSimperLanjutanController::class, 'destroy'])->name('destroy');
        });

        /* Cetak Kartu — Kartu\KartuController Safe Track. */
        Route::get('daftar/cetak-kartu', [MinersKartuController::class, 'index'])->name('daftar.cetak-kartu');
        Route::prefix('kartu')->name('kartu.')->group(function () {
            Route::get('lembar', [MinersKartuController::class, 'lembar'])->name('lembar');
            Route::post('tata-cetak', [MinersKartuController::class, 'simpanTata'])->name('tata');
            Route::get('{permit}', [MinersKartuController::class, 'cetak'])->name('cetak');
        });

        foreach (['penambahan-unit', 'upgrade-simper', 'perpanjangan'] as $jenis) {
            Route::get('daftar/'.$jenis, [MinersSimperLanjutanController::class, 'index'])
                ->defaults('jenis', $jenis)->name('daftar.'.$jenis);
        }

        /* Riwayat per tahap, urut mengikuti alurnya.
         *
         * Lima nama rute tersendiri, bukan satu rute berparameter.
         * Sebabnya bukan gaya: RuteInertiaTest memanggil SETIAP nama
         * rute terdaftar tanpa parameter untuk memastikan halamannya
         * benar-benar Inertia. Satu rute berparameter memaksa uji itu
         * menyimpan daftar parameter contoh — dan daftar semacam itu
         * adalah tempat pertama yang tertinggal saat rutenya berubah. */
        foreach ([
            'mcu'          => [MinersMcuController::class, 'index'],
            'induksi'      => [MinersInduksiController::class, 'index'],
            'mine-permit'  => [MinersPermitController::class, 'index'],
            'mine-license' => [MinersSimperController::class, 'index'],
            'authority'    => [MinersController::class, 'riwayat'],
        ] as $tahap => $aksi) {
            Route::get('riwayat/'.$tahap, $aksi)
                ->defaults('tahap', $tahap)
                ->name('riwayat.'.$tahap);
        }

        /* Daftar menyilang orang — antrean di meja saya, SIMPER
           lanjutan, rujukan, dan kartu siap cetak. Satu nama rute per
           jenis, dengan alasan yang sama seperti riwayat di atas. */
        foreach ([
            'outstanding-mcu', 'outstanding-permit', 'outstanding-simper', 'outstanding-induksi',
            'perpanjangan-permit',
            'rujukan',
        ] as $jenis) {
            Route::get('daftar/'.$jenis, [MinersController::class, 'daftar'])
                ->defaults('jenis', $jenis)
                ->name('daftar.'.$jenis);
        }

        /* Pemantauan masa berlaku — halaman tersendiri, sebab
           pertanyaannya berbeda dari daftar orang: bukan "siapa saja
           pekerja kita" melainkan "siapa yang hari ini tidak boleh
           masuk". */
        Route::get('kedaluwarsa', [MinersController::class, 'kedaluwarsa'])->name('kedaluwarsa');
        Route::get('kedaluwarsa/ekspor', [MinersController::class, 'kedaluwarsaEkspor'])->name('kedaluwarsa.ekspor');

        /* Riwayat Karyawan lintas perusahaan dalam satu grup IUP (port
           DBEST #22): cek orang lewat NIK/nama, karyawan nonaktif beserta
           alasannya, dan rekap pelanggaran + verifikasi. Didaftarkan
           sebelum rute {pekerja}. */
        Route::get('riwayat-karyawan', [MinersRiwayatKaryawanController::class, 'index'])->name('riwayat-karyawan');
        Route::post('riwayat-karyawan/{pekerja}/status', [MinersRiwayatKaryawanController::class, 'status'])->name('riwayat-karyawan.status');
        Route::post('riwayat-karyawan/{pekerja}/pelanggaran', [MinersRiwayatKaryawanController::class, 'catat'])->name('riwayat-karyawan.catat');
        Route::put('riwayat-karyawan/pelanggaran/{pelanggaran}', [MinersRiwayatKaryawanController::class, 'ubah'])
            ->name('riwayat-karyawan.ubah');
        Route::delete('riwayat-karyawan/pelanggaran/{pelanggaran}', [MinersRiwayatKaryawanController::class, 'hapus'])
            ->name('riwayat-karyawan.hapus');
        Route::post('riwayat-karyawan/pelanggaran/{pelanggaran}/verifikasi', [MinersRiwayatKaryawanController::class, 'verifikasi'])
            ->name('riwayat-karyawan.verifikasi');

        /* Alur persetujuan per IUP — penyetuju bernama dan penerima
           tembusannya (Administrasi Sistem → Alur Persetujuan Safe Track). */
        Route::get('alur-persetujuan', [MinersAlurPersetujuanController::class, 'index'])->name('alur.index');
        Route::put('alur-persetujuan/{iup}', [MinersAlurPersetujuanController::class, 'simpan'])
            ->name('alur.simpan');

        /* Master Data. Satu nama rute per daftar, dengan alasan yang sama
           seperti riwayat di atas: RuteInertiaTest memanggil tiap nama
           rute tanpa parameter. */
        foreach (MinersMasterDataController::DAFTAR as $jenis) {
            Route::get('master/'.$jenis, [MinersMasterDataController::class, 'index'])
                ->defaults('jenis', $jenis)->name('master.'.$jenis);
            Route::post('master/'.$jenis, [MinersMasterDataController::class, 'store'])
                ->defaults('jenis', $jenis)->name('master.'.$jenis.'.store');
            Route::put('master/'.$jenis.'/{id}', [MinersMasterDataController::class, 'update'])
                ->defaults('jenis', $jenis)->name('master.'.$jenis.'.update');
            Route::delete('master/'.$jenis.'/{id}', [MinersMasterDataController::class, 'destroy'])
                ->defaults('jenis', $jenis)->name('master.'.$jenis.'.destroy');
        }

        /* Upload Data Lama — DataLamaController Safe Track. */
        Route::get('data-lama', [MinersDataLamaController::class, 'index'])->name('data-lama');
        Route::get('data-lama/templat/{jenis}', [MinersDataLamaController::class, 'templat'])
            ->whereIn('jenis', ['permit', 'simper'])->name('data-lama.templat');
        Route::post('data-lama/{jenis}', [MinersDataLamaController::class, 'unggah'])
            ->whereIn('jenis', ['permit', 'simper'])->name('data-lama.unggah');
        Route::get('master/perusahaan', [MinersPerusahaanController::class, 'index'])
            ->middleware('can:admin')->name('master.perusahaan');
        Route::put('master/perusahaan/{company}', [MinersPerusahaanController::class, 'update'])
            ->middleware('can:admin')->name('master.perusahaan.update');

        Route::get('ekspor', [MinersController::class, 'ekspor'])->name('ekspor');
        Route::get('/',  [MinersController::class, 'index'])->name('index');
        Route::post('/', [MinersController::class, 'store'])->name('store');

        Route::get('{pekerja}',    [MinersController::class, 'show'])->name('show');
        /* Aktif / tidak aktif — `masa-berlaku/manpower/{id}/status`
           Safe Track. Pekerja tidak pernah dihapus keras bila masih
           punya riwayat. */
        Route::post('{pekerja}/status', [MinersController::class, 'status'])->name('status');
        Route::put('{pekerja}',    [MinersController::class, 'update'])->name('update');
        Route::delete('{pekerja}', [MinersController::class, 'destroy'])->name('destroy');
    });


    /* ================= HRIS =================
     *
     * SATU MODUL, BUKAN SATU PER FITUR. Roster menjawab kapan
     * seseorang seharusnya bekerja; absensi menjawab apakah ia
     * benar-benar bekerja. Keduanya membaca daftar orang yang sama,
     * dijalankan bagian yang sama, dan saling merujuk pada tiap
     * layarnya — dipisah menjadi dua modul bilah samping, yang
     * mengurusnya berpindah-pindah antar dua tempat untuk satu
     * pekerjaan.
     *
     * Dan yang berikutnya masih banyak: cuti, lembur, kontrak PKWT,
     * penggajian. Tiap-tiapnya sebagai modul tersendiri akan
     * menambahkan satu baris lagi ke bilah samping yang sudah berisi
     * dua puluh delapan — sampai tidak ada lagi yang dapat menemukan
     * apa pun di sana. Sebagai grup di dalam HRIS, bilahnya tidak
     * bertambah panjang sama sekali.
     *
     * TETAP TERPISAH DARI MINERS, dan itu disengaja. Miners menjawab
     * "BOLEH atau tidak orang ini bekerja" menurut Kepmen ESDM 1827 —
     * MCU, induksi, Mine Permit, SIMPER — dan yang membacanya
     * paramedis, OHSE, dan KTT. HRIS menjawab "KAPAN dan APAKAH ia
     * bekerja", dan yang membacanya bagian personalia serta pengawas
     * pos jaga. Dilebur, satu daftar berkas K3 yang diminta Inspektur
     * Tambang harus dicari lewat layar penggajian.
     */
    /* Perusahaan yang sedang dilihat seorang administrator.
       Penjagaannya di Perusahaan::pilih dan sekali lagi di lingkup
       datanya; di sini tidak ada pemeriksaan peran supaya tidak ada
       dua sumber kebenaran yang dapat berselisih. */
    Route::post('perusahaan-dilihat', PerusahaanDilihatController::class)
        ->name('perusahaan.dilihat');

    Route::prefix('hris')->name('hris.')->group(function () {

        /* ---- Roster & shift ---- */
        Route::prefix('roster')->name('roster.')->group(function () {
            /* Rute berkata-tetap didaftarkan lebih dahulu, sebab `pola`
               dan `kebutuhan` cocok pula dengan pola berparameter di
               bawahnya. */
            Route::get('pola',      [RosterController::class, 'pola'])->name('pola');
            Route::get('kebutuhan', [RosterController::class, 'kebutuhan'])->name('kebutuhan');

            Route::post('pola',          [RosterController::class, 'polaSimpan'])->name('pola.simpan');
            Route::put('pola/{pola}',    [RosterController::class, 'polaUbah'])->name('pola.ubah');
            Route::delete('pola/{pola}', [RosterController::class, 'polaHapus'])
                ->middleware('can:admin')->name('pola.hapus');

            Route::post('regu',          [RosterController::class, 'reguSimpan'])->name('regu.simpan');
            Route::put('regu/{regu}',    [RosterController::class, 'reguUbah'])->name('regu.ubah');
            Route::delete('regu/{regu}', [RosterController::class, 'reguHapus'])
                ->middleware('can:admin')->name('regu.hapus');

            Route::post('regu/{regu}/anggota',             [RosterController::class, 'anggotaTambah'])->name('anggota.tambah');
            Route::delete('regu/{regu}/anggota/{anggota}', [RosterController::class, 'anggotaHapus'])->name('anggota.hapus');

            Route::post('regu/{regu}/susun',     [RosterController::class, 'susun'])->name('susun');
            Route::post('regu/{regu}/terbitkan', [RosterController::class, 'terbitkan'])->name('terbitkan');

            Route::post('kebutuhan',               [RosterController::class, 'kebutuhanSimpan'])->name('kebutuhan.simpan');
            Route::delete('kebutuhan/{kebutuhan}', [RosterController::class, 'kebutuhanHapus'])
                ->middleware('can:admin')->name('kebutuhan.hapus');

            Route::put('{roster}', [RosterController::class, 'ubah'])->name('ubah');

            Route::get('/', [RosterController::class, 'index'])->name('index');
        });

        /* ---- Absensi ---- */
        Route::prefix('absensi')->name('absensi.')->group(function () {
            Route::get('rekap', [AbsensiController::class, 'rekap'])->name('rekap');
            Route::get('mesin', [AbsensiController::class, 'mesin'])->name('mesin');

            Route::post('mesin',               [AbsensiController::class, 'mesinSimpan'])->name('mesin.simpan');
            Route::put('mesin/{mesin}',        [AbsensiController::class, 'mesinUbah'])->name('mesin.ubah');
            Route::post('mesin/{mesin}/token', [AbsensiController::class, 'mesinToken'])
                ->middleware('can:admin')->name('mesin.token');
            Route::delete('mesin/{mesin}',     [AbsensiController::class, 'mesinHapus'])
                ->middleware('can:admin')->name('mesin.hapus');

            Route::post('catat',        [AbsensiController::class, 'catat'])->name('catat');
            Route::post('rekonsiliasi', [AbsensiController::class, 'rekonsiliasi'])->name('rekonsiliasi');

            Route::put('{absensi}', [AbsensiController::class, 'koreksi'])->name('koreksi');

            Route::get('/', [AbsensiController::class, 'index'])->name('index');
        });

        /* ---- Cuti & izin ---- */
        Route::prefix('cuti')->name('cuti.')->group(function () {
            Route::get('saldo', [CutiController::class, 'saldo'])->name('saldo');

            Route::post('/', [CutiController::class, 'store'])->name('simpan');

            /* Tindakan atas pengajuan orang lain. Penjagaan "yang
               mengajukan tidak boleh menyetujui sendiri" ada di
               JalurCuti, bukan di middleware — middleware tidak tahu
               siapa yang mengajukan baris ini. */
            Route::post('{cuti}/setujui',  [CutiController::class, 'setujui'])->name('setujui');
            Route::post('{cuti}/tolak',    [CutiController::class, 'tolak'])->name('tolak');
            Route::post('{cuti}/teruskan', [CutiController::class, 'teruskan'])->name('teruskan');
            Route::post('{cuti}/batalkan', [CutiController::class, 'batalkan'])->name('batalkan');

            Route::get('/', [CutiController::class, 'index'])->name('index');
        });

        /* ---- Lembur (SPL) ---- */
        Route::prefix('lembur')->name('lembur.')->group(function () {
            Route::get('upah',  [LemburController::class, 'upah'])->name('upah');
            Route::post('upah', [LemburController::class, 'upahSimpan'])->name('upah.simpan');

            Route::post('usulkan', [LemburController::class, 'usulkan'])->name('usulkan');

            Route::post('{lembur}/setujui',  [LemburController::class, 'setujui'])->name('setujui');
            Route::post('{lembur}/tolak',    [LemburController::class, 'tolak'])->name('tolak');
            Route::post('{lembur}/batalkan', [LemburController::class, 'batalkan'])->name('batalkan');

            Route::get('/', [LemburController::class, 'index'])->name('index');
        });

        /* ---- Penggajian ---- */
        Route::prefix('gaji')->name('gaji.')->group(function () {
            Route::get('acuan', [GajiController::class, 'acuan'])->name('acuan');

            /* MENANDAI ACUAN SUDAH DIPERIKSA HANYA UNTUK ADMIN, dan
               itu bukan kerapian: tanda itulah yang membuka kunci
               periode gaji. Dibuka untuk semua, siapa pun dapat
               mencentangnya tanpa pernah membuka naskah peraturannya. */
            Route::post('acuan/{acuan}', [GajiController::class, 'verifikasi'])
                ->middleware('can:admin')->name('acuan.verifikasi');

            Route::post('pekerja', [GajiController::class, 'pekerja'])->name('pekerja');

            Route::post('/', [GajiController::class, 'buat'])->name('buat');

            Route::post('{periode}/hitung', [GajiController::class, 'hitung'])->name('hitung');

            /* Penguncian hanya admin: sesudah ini angkanya berhenti
               menjadi pratinjau dan mulai menjadi dasar pembayaran. */
            Route::post('{periode}/kunci', [GajiController::class, 'kunci'])
                ->middleware('can:admin')->name('kunci');

            Route::get('/', [GajiController::class, 'index'])->name('index');
        });

        /* ---- Layanan mandiri pekerja ----

           SELURUH PENJAGAANNYA DI SayaController LEWAT Ess, bukan di
           middleware. Middleware peran akan menjawab "boleh membuka
           halaman ini atau tidak"; yang perlu dijawab di sini adalah
           "baris siapa yang boleh terbaca", dan jawabannya berbeda bagi
           tiap orang yang membukanya. */
        Route::prefix('saya')->name('saya.')->group(function () {
            Route::get('kehadiran', [SayaController::class, 'kehadiran'])->name('kehadiran');
            Route::get('cuti',      [SayaController::class, 'cuti'])->name('cuti');
            Route::get('gaji',      [SayaController::class, 'gaji'])->name('gaji');
            Route::get('kontrak',   [SayaController::class, 'kontrak'])->name('kontrak');

            Route::post('cuti',             [SayaController::class, 'ajukanCuti'])->name('cuti.ajukan');
            Route::post('cuti/{id}/batal',  [SayaController::class, 'batalkanCuti'])->name('cuti.batal');

            Route::get('/', [SayaController::class, 'index'])->name('index');
        });

        /* ---- Kontrak kerja ---- */
        Route::prefix('kontrak')->name('kontrak.')->group(function () {
            Route::post('/', [KontrakController::class, 'simpan'])->name('simpan');

            Route::post('{kontrak}/terbitkan',  [KontrakController::class, 'terbitkan'])->name('terbitkan');
            Route::post('{kontrak}/perpanjang', [KontrakController::class, 'perpanjang'])->name('perpanjang');

            /* MENGAKHIRI KONTRAK HANYA ADMIN. Yang terjadi di sini bukan
               perubahan status: uang kompensasi dihitung dan dibekukan,
               dan angkanya menjadi tagihan. */
            Route::post('{kontrak}/akhiri', [KontrakController::class, 'akhiri'])
                ->middleware('can:admin')->name('akhiri');

            Route::post('{kontrak}/pkwtt', [KontrakController::class, 'jadikanPkwtt'])
                ->middleware('can:admin')->name('pkwtt');

            Route::get('/', [KontrakController::class, 'index'])->name('index');
        });

        Route::get('/', [HrisController::class, 'index'])->name('index');
    });
    /* ================= INVESTIGASI KECELAKAAN =================
     *
     * Modul tersendiri, TERPISAH dari Miners. Miners menjawab "boleh
     * atau tidak orang ini bekerja hari ini"; modul ini menjawab
     * "mengapa kejadian ini terjadi dan apa yang membuatnya tidak
     * terulang". Keduanya dibaca orang berbeda pada waktu berbeda, dan
     * menyelipkan yang kedua ke dalam yang pertama membuat berkas
     * investigasi hanya dapat ditemukan lewat halaman seorang pekerja —
     * padahal yang dicari selalu kejadiannya, bukan orangnya.
     */
    /* ================= Membership EQOHSEE Cloud =================
       Seluruhnya 404 di mode dedicated (bawaan). */
    Route::get('harga/checkout/{paket}', [\App\Http\Controllers\Anggota\HargaController::class, 'checkout'])
        ->where('paket', '[A-Za-z]+')->name('harga.checkout');
    Route::post('harga/checkout', [\App\Http\Controllers\Anggota\HargaController::class, 'bayar'])
        ->middleware('throttle:10,1')->name('harga.bayar');
    /* Pratinjau kupon (Update 30). Dibatasi: kode kupon tidak boleh dapat ditebak beruntun. */
    Route::post('harga/kupon', [\App\Http\Controllers\Anggota\HargaController::class, 'kupon'])
        ->middleware('throttle:15,1')->name('harga.kupon');

    Route::get('workspace/baru',  [\App\Http\Controllers\Anggota\WorkspaceController::class, 'baru'])->name('workspace.baru');
    /* Anggota tim workspace (Update 30). */
    Route::get('workspace/tim', [\App\Http\Controllers\Anggota\TimController::class, 'index'])->name('workspace.tim');
    Route::post('workspace/tim/undang', [\App\Http\Controllers\Anggota\TimController::class, 'undang'])
        ->middleware('throttle:10,1')->name('workspace.tim.undang');
    Route::post('workspace/tim/undangan/{undangan}/batal', [\App\Http\Controllers\Anggota\TimController::class, 'batal'])
        ->whereNumber('undangan')->name('workspace.tim.batal');
    Route::post('workspace/tim/anggota/{anggota}/keluarkan', [\App\Http\Controllers\Anggota\TimController::class, 'keluarkan'])
        ->whereNumber('anggota')->name('workspace.tim.keluarkan');
    Route::post('workspace/tim/anggota/{anggota}/peran', [\App\Http\Controllers\Anggota\TimController::class, 'peran'])
        ->whereNumber('anggota')->name('workspace.tim.peran');
    Route::post('workspace/tim/iujp', [\App\Http\Controllers\Anggota\TimController::class, 'iujp'])
        ->middleware('throttle:10,1')->name('workspace.tim.iujp');
    Route::post('workspace/tim/iujp/{iujp}/hapus', [\App\Http\Controllers\Anggota\TimController::class, 'hapusIujp'])
        ->whereNumber('iujp')->name('workspace.tim.iujp.hapus');
    Route::post('undangan/{token}/terima', [\App\Http\Controllers\Anggota\TimController::class, 'terima'])
        ->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('undangan.terima');
    Route::post('workspace/baru', [\App\Http\Controllers\Anggota\WorkspaceController::class, 'simpan'])
        ->middleware('throttle:5,10')->name('workspace.simpan');

    Route::prefix('langganan')->name('langganan')->group(function () {
        Route::get('/', [\App\Http\Controllers\Anggota\LanggananController::class, 'index'])->name('');
        /* Tagihan milik workspace/akun ini sendiri (Update 34). */
        Route::get('tagihan', [\App\Http\Controllers\Anggota\LanggananController::class, 'tagihan'])->name('.tagihan');
        Route::post('tambahan', [\App\Http\Controllers\Anggota\LanggananController::class, 'tambahan'])->name('.tambahan');
        Route::post('modul', [\App\Http\Controllers\Anggota\LanggananController::class, 'modul'])->name('.modul');
        Route::post('perpanjang-otomatis', [\App\Http\Controllers\Anggota\LanggananController::class, 'otomatis'])->name('.otomatis');
        Route::post('perpanjang', [\App\Http\Controllers\Anggota\LanggananController::class, 'perpanjang'])->name('.perpanjang');
        Route::post('batal-turun', [\App\Http\Controllers\Anggota\LanggananController::class, 'batalTurun'])->name('.batal-turun');
    });

    /* Item bersponsor Monetag (Update 29): dihitung lalu dialihkan ke Direct
       Link dari pengaturan — tujuan tidak pernah dibaca dari permintaan. */
    /* Simulator gerbang pembayaran (Update 35): admin & akun penguji. */
    Route::post('bayar/{token}/simulasi/mulai', [\App\Http\Controllers\Anggota\BayarController::class, 'mulaiSimulasi'])
        ->where('token', '[A-Za-z0-9]{20,80}')->middleware('throttle:20,1')->name('bayar.simulasi.mulai');
    Route::post('bayar/{token}/simulasi', [\App\Http\Controllers\Anggota\BayarController::class, 'simulasikan'])
        ->where('token', '[A-Za-z0-9]{20,80}')->middleware('throttle:20,1')->name('bayar.simulasi.kirim');

    /* Keadaan unit AdSense dari peramban (Update 34) — diagnosis untuk
       Monetization Center: terisi, kosong, atau diblokir. */
    Route::post('iklan/adsense/status', [\App\Http\Controllers\IklanJaringanController::class, 'status'])
        ->middleware('throttle:60,1')->name('iklan.adsense.status');
    /* Pratinjau iklan uji untuk admin (Update 35) — admin tidak pernah melihat iklan. */
    Route::post('iklan/pratinjau', [\App\Http\Controllers\IklanJaringanController::class, 'pratinjau'])
        ->middleware('throttle:20,1')->name('iklan.pratinjau');
    Route::get('sponsor/{tempat}', [\App\Http\Controllers\IklanJaringanController::class, 'klik'])
        ->where('tempat', '[a-z]+')->middleware('throttle:30,1')->name('sponsor.klik');

    /* Beacon iklan pembuka modul (Bronze). Bertoken HMAC terikat akun;
       dikecualikan dari CSRF karena navigator.sendBeacon tidak membawa tajuk. */
    Route::post('iklan/pembuka/{token}/{peristiwa}', [\App\Http\Controllers\Anggota\IklanPembukaController::class, 'beacon'])
        ->where('peristiwa', 'tampil|selesai|lewati|klik|klik_upgrade')
        ->middleware('throttle:120,1')->name('iklan.pembuka.beacon');
    Route::post('iklan/pembuka/{token}/prospek', [\App\Http\Controllers\Anggota\IklanPembukaController::class, 'prospek'])
        ->middleware('throttle:10,10')->name('iklan.pembuka.prospek');

    /* Paket gratis membuka modul dengan menonton iklan (Update 56): waktu
       tayangan dicatat di server; modul terbuka sementara, hanya baca. */
    Route::post('hak/iklan/{kunci}/mulai', [\App\Http\Controllers\Anggota\BukaModulIklanController::class, 'mulai'])
        ->where('kunci', '[a-z]+\.[a-z_.]+')->middleware('throttle:30,1')->name('hak.iklan.mulai');
    Route::post('hak/iklan/{kunci}/buka', [\App\Http\Controllers\Anggota\BukaModulIklanController::class, 'buka'])
        ->where('kunci', '[a-z]+\.[a-z_.]+')->middleware('throttle:30,1')->name('hak.iklan.buka');

    /* ================= Pembelian & lisensi =================
       Di Cloud seluruh /pembelian/* adalah alat penjual — admin saja;
       pelanggan diantar ke tagihannya sendiri di Dashboard (Update 34). */
    Route::prefix('pembelian')->name('pembelian.')->middleware(\App\Http\Middleware\PenjualCloud::class)->group(function () {
        Route::get('/',        [PembelianController::class, 'katalog'])->name('katalog');
        Route::post('pesan',   [PembelianController::class, 'simpan'])->name('simpan');

        /* 'tagihan' didaftarkan SEBELUM 'tagihan/{pesanan}': tanpa itu
           kata "tagihan" terbaca sebagai nomor pesanan. */
        /* Daftar harga. Sebelum 'tagihan/{pesanan}' karena alasan yang
           sama: kata yang bukan angka tidak boleh terbaca sebagai nomor. */
        Route::get('produk',   [PembelianController::class, 'produk'])->name('produk');
        Route::put('produk/{produk}', [PembelianController::class, 'simpanProduk'])
            ->name('produk.simpan');

        Route::get('tagihan',  [PembelianController::class, 'daftar'])->name('daftar');
        Route::get('tagihan/{pesanan}', [PembelianController::class, 'tagihan'])
            ->whereNumber('pesanan')->name('tagihan');

        /* Ketiganya mengubah keadaan uang, jadi POST — bukan tautan GET
           yang dapat terpicu prefetch peramban tanpa disentuh siapa pun.
           Kewenangannya diperiksa di dalam controller supaya pesan
           penolakannya dapat menyebut alasannya. */
        Route::post('tagihan/{pesanan}/verifikasi', [PembelianController::class, 'verifikasi'])->name('verifikasi');
        Route::post('tagihan/{pesanan}/tolak',      [PembelianController::class, 'tolak'])->name('tolak');
        Route::post('tagihan/{pesanan}/batal',      [PembelianController::class, 'batal'])->name('batal');

        /* Surat penawaran harga (Update 45): alat penjual, admin saja.
           Rute berkata tetap ('baru', 'pengaturan') didaftarkan SEBELUM
           'penawaran/{penawaran}', sebab kata itu bukan nomor surat. */
        Route::get('penawaran',            [PenawaranController::class, 'daftar'])->name('penawaran.daftar');
        Route::get('penawaran/baru',       [PenawaranController::class, 'baru'])->name('penawaran.baru');
        Route::get('penawaran/pengaturan', [PenawaranController::class, 'pengaturan'])->name('penawaran.pengaturan');
        /* Gambar tanda tangan di surat penawaran: admin saja (Update 50). */
        Route::get('penawaran/ttd',        [\App\Http\Controllers\TandaTanganController::class, 'penawaran'])->name('penawaran.ttd');
        Route::put('penawaran/pengaturan', [PenawaranController::class, 'simpanPengaturan'])->name('penawaran.pengaturan.simpan');
        Route::post('penawaran',           [PenawaranController::class, 'simpan'])->name('penawaran.simpan');

        Route::get('penawaran/{penawaran}',        [PenawaranController::class, 'lihat'])
            ->whereNumber('penawaran')->name('penawaran.lihat');
        Route::get('penawaran/{penawaran}/ubah',   [PenawaranController::class, 'ubah'])
            ->whereNumber('penawaran')->name('penawaran.ubah');
        Route::get('penawaran/{penawaran}/cetak',  [PenawaranController::class, 'cetak'])
            ->whereNumber('penawaran')->name('penawaran.cetak');
        Route::put('penawaran/{penawaran}',        [PenawaranController::class, 'perbarui'])
            ->whereNumber('penawaran')->name('penawaran.perbarui');

        /* Mengubah keadaan surat, jadi bukan GET: tautan yang dapat terpicu
           prefetch peramban tidak boleh menandai surat sebagai terkirim. */
        Route::post('penawaran/{penawaran}/status',   [PenawaranController::class, 'status'])
            ->whereNumber('penawaran')->name('penawaran.status');
        Route::post('penawaran/{penawaran}/tagihan',  [PenawaranController::class, 'tagih'])
            ->whereNumber('penawaran')->name('penawaran.tagih');
        Route::post('penawaran/{penawaran}/gandakan', [PenawaranController::class, 'gandakan'])
            ->whereNumber('penawaran')->name('penawaran.gandakan');
        Route::delete('penawaran/{penawaran}',        [PenawaranController::class, 'hapus'])
            ->whereNumber('penawaran')->name('penawaran.hapus');
    });

    Route::prefix('investigasi')->name('investigasi.')->group(function () {
        Route::get('/', [InvestigasiController::class, 'dasbor'])->name('dasbor');

        /* Register insiden dan formulir laporannya didaftarkan SEBELUM
           rute ber-{insiden}: `insiden/baru` cocok pula dengan pola
           `insiden/{insiden}`, dan yang terdaftar lebih dahulu yang
           menang. Terbalik, halaman formulir akan mencari insiden
           bernomor "baru" dan memulangkan 404 yang membingungkan. */
        Route::get('insiden',       [InvestigasiController::class, 'insiden'])->name('insiden');
        Route::get('insiden/baru',  [InvestigasiController::class, 'insidenBaru'])->name('insiden.baru');
        Route::post('insiden',      [InvestigasiController::class, 'insidenSimpan'])->name('insiden.simpan');

        Route::get('insiden/{insiden}', [InvestigasiController::class, 'insidenDetail'])
            ->whereNumber('insiden')->name('insiden.detail');

        Route::get('insiden/{insiden}/triase',  [InvestigasiController::class, 'triase'])
            ->whereNumber('insiden')->name('triase');
        Route::post('insiden/{insiden}/triase', [InvestigasiController::class, 'triaseSimpan'])
            ->whereNumber('insiden')->name('triase.simpan');

        /* Membuka investigasi memakai POST, bukan tautan GET: aksinya
           membuat baris baru, dan tautan GET dapat terpicu prefetch
           peramban tanpa pengguna menyentuh apa pun. */
        Route::post('insiden/{insiden}/buka', [InvestigasiController::class, 'investigasiBuka'])
            ->whereNumber('insiden')->name('buka');

        Route::get('berkas', [InvestigasiController::class, 'investigasi'])->name('daftar');

        Route::get('berkas/{investigasi}', [InvestigasiController::class, 'detail'])
            ->whereNumber('investigasi')->name('detail');

        /* ── aksi tulis pada ruang kerja ──
         *
         * SELURUHNYA POST, termasuk penghapusan dan pemajuan tahap.
         * Tautan GET yang menghapus bukti atau memajukan tahap dapat
         * terpicu prefetch peramban tanpa pengguna menyentuh apa pun,
         * dan pada berkas yang dapat diminta Inspektur Tambang, satu
         * penghapusan yang tidak disengaja tidak dapat dijelaskan
         * kepada siapa pun. */
        Route::prefix('berkas/{investigasi}')->whereNumber('investigasi')->group(function () {
            Route::post('keterangan', [InvestigasiController::class, 'simpanKeterangan'])->name('keterangan');

            Route::post('tim',                 [InvestigasiController::class, 'timTambah'])->name('tim.tambah');
            Route::post('tim/{tim}/hapus',     [InvestigasiController::class, 'timHapus'])->name('tim.hapus');

            Route::post('kronologi',                     [InvestigasiController::class, 'kronologiTambah'])->name('kronologi.tambah');
            Route::post('kronologi/{kronologi}/hapus',   [InvestigasiController::class, 'kronologiHapus'])->name('kronologi.hapus');

            Route::post('bukti',                 [InvestigasiController::class, 'buktiTambah'])->name('bukti.tambah');
            Route::post('bukti/{bukti}/kunci',   [InvestigasiController::class, 'buktiKunci'])->name('bukti.kunci');
            Route::post('bukti/{bukti}/hapus',   [InvestigasiController::class, 'buktiHapus'])->name('bukti.hapus');

            Route::post('akar',               [InvestigasiController::class, 'akarTambah'])->name('akar.tambah');
            Route::post('akar/{akar}/hapus',  [InvestigasiController::class, 'akarHapus'])->name('akar.hapus');

            Route::post('temuan',                          [InvestigasiController::class, 'temuanTambah'])->name('temuan.tambah');
            Route::post('temuan/{temuan}/hapus',           [InvestigasiController::class, 'temuanHapus'])->name('temuan.hapus');
            Route::post('temuan/{temuan}/tindakan',        [InvestigasiController::class, 'tindakanTambah'])->name('tindakan.tambah');
            Route::post('tindakan/{tindakan}/status',      [InvestigasiController::class, 'tindakanStatus'])->name('tindakan.status');
            Route::post('tindakan/{tindakan}/hapus',       [InvestigasiController::class, 'tindakanHapus'])->name('tindakan.hapus');

            Route::post('tahap/maju',   [InvestigasiController::class, 'tahapMaju'])->name('tahap.maju');
            Route::post('tahap/mundur', [InvestigasiController::class, 'tahapMundur'])->name('tahap.mundur');
            Route::post('tutup',        [InvestigasiController::class, 'tutup'])->name('tutup');
            Route::post('buka-lagi',    [InvestigasiController::class, 'bukaLagi'])->name('bukaLagi');

            Route::post('pembelajaran', [InvestigasiController::class, 'pembelajaranTambah'])->name('pembelajaran');

            /* Analisis SCAT dan wawancara punya LAYARNYA SENDIRI.
               Keduanya memang bagian dari berkas yang sama, tetapi
               masing-masing menampung katalog panjang — 252 butir
               penyebab dan 46 pertanyaan — dan menempelkannya ke ruang
               kerja membuat halaman yang sudah sepuluh blok menjadi
               tidak terbaca. Alamatnya tetap di bawah berkasnya supaya
               kepemilikan dan lingkup perusahaannya diperiksa di satu
               tempat yang sama. */
            Route::get('analisis',  [InvestigasiController::class, 'analisis'])->name('analisis');
            Route::post('scat',                  [InvestigasiController::class, 'scatPilih'])->name('scat.pilih');
            Route::post('scat/{pilihan}/hapus',  [InvestigasiController::class, 'scatHapus'])->name('scat.hapus');
            Route::post('scat/catatan',          [InvestigasiController::class, 'scatCatatan'])->name('scat.catatan');

            Route::get('wawancara', [InvestigasiController::class, 'wawancara'])->name('wawancara');
            Route::post('wawancara',                       [InvestigasiController::class, 'wawancaraTambah'])->name('wawancara.tambah');
            Route::post('wawancara/{wawancara}/jawab',     [InvestigasiController::class, 'wawancaraJawab'])->name('wawancara.jawab');
            Route::post('wawancara/{wawancara}/hapus',     [InvestigasiController::class, 'wawancaraHapus'])->name('wawancara.hapus');
        });
    });

    /* ================= PJP — PERUSAHAAN JASA PERTAMBANGAN =================
     *
     * Seluruhnya di dalam grup auth+verified di atas, dan itu perubahan
     * yang disengaja terhadap kit asalnya: di sana modul ini berdiri
     * sendiri tanpa satu pun lapis autentikasi, sehingga daftar mitra,
     * dokumen laporannya, dan nilai evaluasinya terbuka bagi siapa saja
     * yang tahu alamatnya.
     *
     * Awalan alamatnya tetap `pjp`, bukan diganti mengikuti nama modul
     * yang lebih panjang. Alamat ini sudah hidup dan sudah ditandai
     * orang; menggantinya membuat setiap tautan lama memulangkan 404
     * tanpa satu pun pesan yang menerangkan ke mana ia pindah.
     */
    Route::prefix('pjp')->name('pjp.')->group(function () {
        Route::get('/',            [PjpAspekController::class, 'index'])->name('index');
        Route::get('persyaratan',  [PjpAspekController::class, 'persyaratan'])->name('persyaratan');
        Route::get('pelaporan',    [PjpAspekController::class, 'pelaporan'])->name('pelaporan');
        Route::get('evaluasi',     [PjpAspekController::class, 'evaluasi'])->name('evaluasi');
        Route::get('bantuan',      [PjpAspekController::class, 'bantuan'])->name('bantuan');

        /* Yang beralamat tetap didaftarkan SEBELUM rute ber-{pjp}, dan
           pola {pjp} dibatasi angka. Keduanya menjaga hal yang sama:
           `pjp/daftar` cocok pula dengan pola `pjp/{pjp}`, dan yang
           terdaftar lebih dahulu yang menang. Terbalik, halaman daftar
           akan mencari mitra bernomor "daftar" lalu memulangkan 404 yang
           membingungkan — dan batas angka membuat alamat baru yang
           ditulis orang kemudian tidak pernah tertelan pola itu. */
        /* CSMS kontraktor (Update 79): kontrak kerja, penilaian risiko,
           syarat pra-kerja, dan izin mulai kerja. Didaftarkan sebelum rute
           ber-{pjp} karena alasan yang sama dengan `daftar` di bawah. */
        Route::get('kontrak',  [PjpKontrakController::class, 'index'])->name('kontrak');
        Route::post('kontrak', [PjpKontrakController::class, 'simpan'])->name('kontrak.simpan');
        // Update 80: dasbor kinerja K3 kontraktor.
        Route::get('kinerja',  [PjpKinerjaController::class, 'index'])->name('kinerja');
        Route::prefix('kontrak/{kontrak}')->whereNumber('kontrak')->name('kontrak.')->group(function () {
            Route::get('/',          [PjpKontrakController::class, 'detail'])->name('detail');
            Route::put('/',          [PjpKontrakController::class, 'ubah'])->name('ubah');
            Route::post('syarat',    [PjpKontrakController::class, 'syarat'])->name('syarat');
            Route::post('mulai',     [PjpKontrakController::class, 'mulai'])->name('mulai');
            Route::post('hentikan',  [PjpKontrakController::class, 'hentikan'])->name('hentikan');
            Route::post('lanjutkan', [PjpKontrakController::class, 'lanjutkan'])->name('lanjutkan');
            Route::post('selesai',   [PjpKontrakController::class, 'selesai'])->name('selesai');

            /* Update 80: pemantauan selama pekerjaan dan evaluasi sesudahnya.
               Inspeksi dan laporan bulanan boleh diisi siapa pun yang dapat
               membuka kontraknya; evaluasi akhir dijaga di pengendalinya
               (KTT atau admin). */
            Route::get('inspeksi',         [PjpKontrakPantauController::class, 'inspeksi'])->name('inspeksi');
            Route::post('inspeksi',        [PjpKontrakPantauController::class, 'simpanInspeksi'])->name('inspeksi.simpan');
            Route::post('tindak/{tindak}', [PjpKontrakPantauController::class, 'ubahTindak'])->whereNumber('tindak')->name('tindak');
            Route::get('kinerja',          [PjpKontrakPantauController::class, 'kinerja'])->name('kinerja');
            Route::post('kinerja',         [PjpKontrakPantauController::class, 'simpanKinerja'])->name('kinerja.simpan');
            Route::get('evaluasi',         [PjpKontrakPantauController::class, 'evaluasi'])->name('evaluasi');
            Route::post('evaluasi',        [PjpKontrakPantauController::class, 'simpanEvaluasi'])->name('evaluasi.simpan');

            Route::delete('/',       [PjpKontrakController::class, 'hapus'])
                ->middleware(\App\Http\Middleware\HapusMilikWorkspace::class)->name('hapus');
        });

        Route::get('daftar',        [PjpController::class, 'daftar'])->name('daftar');
        Route::get('daftar/ekspor', [PjpController::class, 'ekspor'])->name('ekspor');
        Route::get('daftar/baru',   [PjpController::class, 'baru'])->name('baru');
        Route::post('daftar',       [PjpController::class, 'simpan'])->name('simpan');

        Route::prefix('{pjp}')->whereNumber('pjp')->group(function () {
            Route::get('/',           [PjpController::class, 'detail'])->name('detail');
            Route::get('ubah',        [PjpController::class, 'ubah'])->name('ubah');
            Route::put('/',           [PjpController::class, 'perbarui'])->name('perbarui');
            Route::get('cetak',       [PjpController::class, 'cetak'])->name('cetak');

            Route::get('checklist',   [PjpChecklistController::class, 'tampil'])->name('checklist');
            Route::post('checklist',  [PjpChecklistController::class, 'simpan'])->name('checklist.simpan');

            Route::post('laporan',            [PjpLaporanController::class, 'simpan'])->name('laporan.simpan');
            Route::patch('laporan/{laporan}', [PjpLaporanController::class, 'nilai'])->name('laporan.nilai');

            Route::post('evaluasi',           [PjpEvaluasiController::class, 'simpan'])->name('evaluasi.simpan');

            /* PENGHAPUSAN HANYA UNTUK ADMINISTRATOR, sama seperti modul
               lain di berkas ini.

               Bukan sekadar keseragaman. Yang dihapus di sini adalah
               bukti pemantauan yang dapat diminta Inspektur Tambang:
               dokumen laporan mitra, nilai evaluasinya, dan — pada rute
               pertama — seluruh berkas mitra sekaligus, beserta jawaban
               daftar periksa yang mungkin disusun berbulan-bulan.
               Layarnya memang menyembunyikan tombolnya dari yang bukan
               admin, tetapi penjagaan yang hanya ada di peramban
               dilewati satu permintaan yang disusun tangan.
               Update 31: di Cloud, pemilik workspace setara admin bagi
               data workspace-nya sendiri (HapusMilikWorkspace). */
            Route::middleware(\App\Http\Middleware\HapusMilikWorkspace::class)->group(function () {
                Route::delete('/',                   [PjpController::class, 'hapus'])->name('hapus');
                Route::delete('laporan/{laporan}',   [PjpLaporanController::class, 'hapus'])->name('laporan.hapus');
                Route::delete('evaluasi/{evaluasi}', [PjpEvaluasiController::class, 'hapus'])->name('evaluasi.hapus');
            });
        });
    });

    /* ================= WEBSITE #2 — SafeMine TPKKP ================= */
        /* ================= KO / SPIP ================= */
        Route::prefix('ko')->name('ko.')->group(function () {
            Route::get('/',                    [KoController::class,'index'])->name('index');
            Route::get('register',             [KoController::class,'register'])->name('register');
            Route::get('objek/baru',           [KoController::class,'create'])->name('create');
            Route::post('objek',               [KoController::class,'store'])->name('store');
            Route::get('objek/{objek}',        [KoController::class,'show'])->name('show');
            Route::get('objek/{objek}/edit',   [KoController::class,'edit'])->name('edit');
            Route::put('objek/{objek}',        [KoController::class,'update'])->name('update');
            Route::delete('objek/{objek}',     [KoController::class,'destroy'])->name('destroy');

            Route::get('kelayakan',            [KoController::class,'kelayakan'])->name('kelayakan');

            /* Daftar acuan jenis unit SPIP — dipelihara pemakainya. */
            Route::get('unit',                 [KoController::class,'unit'])->name('unit');
            Route::post('unit',                [KoController::class,'simpanUnit'])->name('unit.simpan');
            Route::put('unit/{unit}',          [KoController::class,'ubahUnit'])->name('unit.ubah');
            Route::delete('unit/{unit}',       [KoController::class,'hapusUnit'])->name('unit.hapus');

            /* Uji kelayakan — riwayat, bukan satu tanggal yang ditimpa. */
            Route::get('uji',                  [KoController::class,'uji'])->name('uji');
            Route::post('uji',                 [KoController::class,'simpanUji'])->name('uji.simpan');
            Route::delete('uji/{uji}',         [KoController::class,'hapusUji'])->name('uji.hapus');
            Route::post('uji/{uji}/ajukan',    [KoController::class,'ajukanUji'])->name('uji.ajukan');
            Route::post('uji/{uji}/tinjau',    [KoController::class,'tinjauUji'])->name('uji.tinjau');

            Route::get('perawatan',            [KoController::class,'perawatan'])->name('perawatan');
            Route::post('perawatan/{objek}',   [KoController::class,'catatPm'])->name('perawatan.catat');

            Route::get('pengaman',             [KoController::class,'pengaman'])->name('pengaman');
            Route::post('pengaman/{objek}',    [KoController::class,'simpanPengaman'])->name('pengaman.simpan');
            Route::delete('pengaman/{objek}/{pengaman}', [KoController::class,'hapusPengaman'])->name('pengaman.hapus');

            Route::get('kajian',               [KoController::class,'kajian'])->name('kajian');
            Route::post('kajian',              [KoController::class,'simpanKajian'])->name('kajian.simpan');
            Route::delete('kajian/{kajian}',   [KoController::class,'hapusKajian'])->name('kajian.hapus');

            Route::get('tenaga',               [KoController::class,'tenaga'])->name('tenaga');
            Route::post('tenaga',              [KoController::class,'simpanTenaga'])->name('tenaga.simpan');
            Route::delete('tenaga/{tenaga}',   [KoController::class,'hapusTenaga'])->name('tenaga.hapus');

            Route::get('tindak',               [KoController::class,'tindak'])->name('tindak');
            Route::post('tindak/tarik',        [KoController::class,'tarikPeringatan'])->name('tindak.tarik');
            Route::post('tindak',              [KoController::class,'simpanTindak'])->name('tindak.simpan');
            Route::delete('tindak/{tindak}',   [KoController::class,'hapusTindak'])->name('tindak.hapus');

            Route::get('pengaturan',           [KoController::class,'pengaturan'])->name('pengaturan');
            Route::post('pengaturan',          [KoController::class,'simpanPengaturan'])->name('pengaturan.simpan');
        });

    Route::prefix('tpkkp')->name('tpkkp.')->group(function () {
        Route::get('/',           [TpkkpController::class,'index'])->name('index');
        Route::get('profil',      [TpkkpController::class,'profile'])->name('profile');
        Route::post('profil',     [TpkkpController::class,'saveProfile'])->name('profile.save');
        Route::get('penilaian',   [TpkkpController::class,'assess'])->name('assess');
        Route::post('penilaian',  [TpkkpController::class,'saveAssess'])->name('assess.save');
        Route::get('rekap',       [TpkkpController::class,'rekap'])->name('rekap');
        Route::get('visual',      [TpkkpController::class,'visual'])->name('visual');
        Route::get('program',     [TpkkpController::class,'program'])->name('program');
        Route::get('sampling',    [TpkkpController::class,'sampling'])->name('sampling');
        Route::post('sampling',   [TpkkpController::class,'saveSampling'])->name('sampling.save');
        Route::post('program',           [TpkkpController::class,'storeProgram'])->name('program.store');
        Route::put('program/{id}/status', [TpkkpController::class,'updateProgramStatus'])->name('program.status');
        Route::delete('program/{id}',    [TpkkpController::class,'destroyProgram'])->name('program.destroy');
        Route::get('kuesioner',          [KuesionerController::class,'admin'])->name('kuesioner');
        Route::get('pengujian',          [PengujianController::class,'admin'])->name('pengujian');
        Route::get('metode',      [TpkkpController::class,'metode'])->name('metode');
        Route::get('tentang',     [TpkkpController::class,'tentang'])->name('tentang');

        /* --- halaman lanjutan (paket 2) --- */
        Route::get('matriks',  [TpkkpLanjutController::class,'matriks'])->name('matriks');
        Route::get('summary',  [TpkkpLanjutController::class,'summary'])->name('summary');
        Route::get('hasil',    [TpkkpLanjutController::class,'hasil'])->name('hasil');
        Route::get('rubrik',   [TpkkpLanjutController::class,'rubrik'])->name('rubrik');
        Route::get('jadwal',   [TpkkpLanjutController::class,'jadwal'])->name('jadwal');
        Route::post('jadwal',  [TpkkpLanjutController::class,'saveJadwal'])->name('jadwal.save');
        Route::get('sampel',   [TpkkpLanjutController::class,'sampel'])->name('sampel');
        /* --- paket 4 --- */
        Route::get('roster',       [TpkkpLanjutController::class,'roster'])->name('roster');
        Route::post('roster',      [TpkkpLanjutController::class,'saveRoster'])->name('roster.save');
        Route::get('data',         [TpkkpLanjutController::class,'data'])->name('data');
        Route::get('data/ekspor',  [TpkkpLanjutController::class,'ekspor'])->name('data.ekspor');
        Route::post('data/impor',  [TpkkpLanjutController::class,'impor'])->name('data.impor');
        Route::post('data/reset',  [TpkkpLanjutController::class,'reset'])->name('data.reset');
    });

    Route::post('kuesioner/token',           [KuesionerController::class,'resetToken'])->name('kuesioner.token.reset');
    Route::post('kuesioner/tarik',           [KuesionerController::class,'tarikKs'])->name('kuesioner.tarik');
    Route::delete('kuesioner/{response}',    [KuesionerController::class,'destroyResponse'])->middleware('can:admin')->name('kuesioner.response.destroy');
    Route::get('kuesioner',                  [KuesionerController::class,'admin'])->name('kuesioner.admin');

    Route::get('pengujian',                  [PengujianController::class,'admin'])->name('pengujian.admin');
    Route::post('pengujian/terapkan',        [PengujianController::class,'terapkan'])->name('pengujian.terapkan');
    Route::delete('pengujian/{peserta}',     [PengujianController::class,'destroyPeserta'])->middleware('can:admin')->name('pengujian.peserta.destroy');

    /* ================= WEBSITE #5 — ISO & Dokumen ================= */
    Route::prefix('dokumen')->name('dokumen.')->group(function () {
        Route::get('/',                [DocumentController::class,'index'])->name('index');
        Route::get('baru',             [DocumentController::class,'create'])->name('create');
        Route::post('/',               [DocumentController::class,'store'])->name('store');
        Route::get('{dokumen}',        [DocumentController::class,'show'])->name('show');
        Route::get('{dokumen}/ubah',   [DocumentController::class,'edit'])->name('edit');
        Route::put('{dokumen}',        [DocumentController::class,'update'])->name('update');
        Route::delete('{dokumen}',     [DocumentController::class,'destroy'])->middleware(\App\Http\Middleware\HapusMilikWorkspace::class)->name('destroy');
        Route::post('{dokumen}/revisi',[DocumentController::class,'revisi'])->name('revisi');
        Route::get('{dokumen}/unduh',  [DocumentController::class,'unduh'])->name('unduh');
    });

    // Struktur dokumen — ditaruh di luar prefix agar tidak tertangkap {dokumen}.
    Route::get('struktur-dokumen', [DocumentController::class,'piramida'])->name('dokumen.piramida');
    Route::get('daftar-induk',     [DocumentController::class,'daftarInduk'])->name('dokumen.daftar-induk');

    /* ================= WEBSITE #7 — Mining Engineering Hub =================
       Halaman acuan rekayasa. Alamatnya dipertahankan seperti saat masih
       berupa berkas statis supaya tautan yang sudah beredar tetap sampai. */
    Route::prefix('mining-engineering-hub')->name('meh.')->group(function () {
        Route::get('/',            [EngineeringController::class,'index'])->name('index');
        Route::get('monitor',      [EngineeringController::class,'monitor'])->name('monitor');
        Route::get('energy',       [EngineeringController::class,'energy'])->name('energy');
        Route::get('fleet',        [EngineeringController::class,'fleet'])->name('fleet');
        Route::get('equipment',    [EngineeringController::class,'equipment'])->name('equipment');
        Route::get('maintenance',  [EngineeringController::class,'maintenance'])->name('maintenance');
        Route::get('hse',          [EngineeringController::class,'hse'])->name('hse');
        Route::get('kpi',          [EngineeringController::class,'kpi'])->name('kpi');
        Route::get('tools',        [EngineeringController::class,'tools'])->name('tools');
        Route::get('regulations',  [EngineeringController::class,'regulations'])->name('regulations');
    });

    /* ================= WEBSITE #6 — Energy Performance Center ================= */
    Route::prefix('energi')->name('energi.')->group(function () {
        Route::get('/',            [EnergyController::class,'index'])->name('index');
        Route::get('input',        [EnergyController::class,'input'])->name('input');

        /* Input lapangan. `energi.input` meloloskan akun tanpa peran energi
           (seperti sebelum peran ada) dan menolak peran baca-saja. */
        Route::middleware('can:energi.input')->group(function () {
            Route::post('input/produksi', [EnergyController::class,'simpanProduksi'])->name('input.production');
            Route::post('input/fuel', [EnergyController::class,'simpanFuel'])->name('input.fuel');
            Route::post('input/listrik', [EnergyController::class,'simpanListrik'])->name('input.power');
            Route::post('input/rekonsiliasi', [EnergyController::class,'simpanRekonsiliasi'])->name('input.recon');
            Route::post('input/lain', [EnergyController::class,'simpanLain'])->name('input.other');
        });
        Route::get('konsumsi',     [EnergyController::class,'konsumsi'])->name('konsumsi');
        Route::get('bahan-bakar',  [EnergyController::class,'fuel'])->name('fuel');
        Route::get('listrik',      [EnergyController::class,'listrik'])->name('listrik');

        Route::get('alat',         [EnergyController::class,'equipment'])->name('equipment');
        Route::get('alat/{unit}',  [EnergyController::class,'equipmentShow'])->name('equipment.show');

        Route::get('kpi',          [EnergyController::class,'kpi'])->name('kpi');
        Route::get('baseline',     [EnergyController::class,'baseline'])->name('baseline');
        Route::post('baseline',    [EnergyController::class,'simpanBaseline'])->middleware('can:energi.input')->name('baseline.simpan');

        Route::get('penghematan',  [EnergyController::class,'hemat'])->name('hemat');
        Route::post('penghematan', [EnergyController::class,'simpanPeluang'])->middleware('can:energi.input')->name('hemat.simpan');
        Route::put('penghematan/{peluang}',   [EnergyController::class,'ubahPeluang'])->middleware('can:energi.input')->name('hemat.ubah');
        Route::delete('penghematan/{peluang}',[EnergyController::class,'hapusPeluang'])->middleware('can:admin')->name('hemat.hapus');

        Route::permanentRedirect('karbon', '/karbon/inventaris')->name('karbon');
        Route::get('kalkulator',   [EnergyController::class,'kalkulator'])->name('kalkulator');
        Route::get('laporan',      [EnergyController::class,'laporan'])->name('laporan');

        Route::get('data-induk',   [EnergyController::class,'master'])->name('master');
        Route::post('data-induk',  [EnergyController::class,'simpanUnit'])->middleware('can:energi.input')->name('master.simpan');
        Route::delete('data-induk/{unit}', [EnergyController::class,'hapusUnit'])->middleware('can:admin')->name('master.hapus');
        Route::post('data-induk/site', [EnergyController::class,'simpanSite'])->middleware('can:energi.kelola')->name('master.site');
        Route::put('data-induk/site/{site}', [EnergyController::class,'ubahSite'])->middleware('can:energi.kelola')->name('master.site.ubah');
        Route::put('data-induk/{unit}', [EnergyController::class,'ubahUnit'])->middleware('can:energi.input')->name('master.ubah');

        /* ═════ Manajemen Energi & Karbon (PRD/FSD Energi-Karbon) ═════ */

        /* Inventarisasi GRK dan registri faktor pindah ke aplikasi
           Carbon Management (/karbon). Alamat lamanya dialihkan supaya
           markah dan tautan yang sudah beredar tetap sampai. */
        Route::permanentRedirect('grk', '/karbon/inventaris');
        Route::permanentRedirect('grk/batas', '/karbon/batas');
        Route::permanentRedirect('grk/scope3', '/karbon/scope3');
        Route::permanentRedirect('grk/mitigasi', '/karbon/mitigasi');
        Route::permanentRedirect('faktor', '/karbon/faktor');

        // Manajemen energi PP 33/2023 & ISO 50001.
        Route::get('manajemen', [EnergiMe::class, 'index'])->name('me.index');
        Route::post('manajemen/pengaturan', [EnergiMe::class, 'simpanPengaturan'])->name('me.pengaturan');
        Route::get('manajemen/personel', [EnergiMe::class, 'personel'])->name('me.personel');
        Route::post('manajemen/personel', [EnergiMe::class, 'simpanPersonel'])->name('me.personel.simpan');
        Route::put('manajemen/personel/{personel}', [EnergiMe::class, 'ubahPersonel'])->name('me.personel.ubah');
        Route::get('manajemen/program', [EnergiMe::class, 'program'])->name('me.program');
        Route::post('manajemen/program', [EnergiMe::class, 'simpanProgram'])->name('me.program.simpan');
        Route::put('manajemen/program/{program}', [EnergiMe::class, 'ubahProgram'])->name('me.program.ubah');
        Route::get('manajemen/audit', [EnergiMe::class, 'audit'])->name('me.audit');
        Route::post('manajemen/audit', [EnergiMe::class, 'simpanAudit'])->name('me.audit.simpan');
        Route::get('manajemen/audit/{audit}', [EnergiMe::class, 'auditShow'])->name('me.audit.show');
        Route::put('manajemen/audit/{audit}', [EnergiMe::class, 'ubahAudit'])->name('me.audit.ubah');
        Route::post('manajemen/audit/{audit}/rekomendasi', [EnergiMe::class, 'simpanRekomendasi'])->name('me.rek.simpan');
        Route::put('manajemen/rekomendasi/{rek}', [EnergiMe::class, 'ubahRekomendasi'])->name('me.rek');
        Route::get('manajemen/tinjauan', [EnergiMe::class, 'tinjauan'])->name('me.tinjauan');
        Route::post('manajemen/tinjauan', [EnergiMe::class, 'simpanTinjauan'])->name('me.tinjauan.simpan');
        Route::get('enpi', [EnergiEnpi::class, 'index'])->name('enpi');
        Route::post('enpi', [EnergiEnpi::class, 'simpan'])->name('enpi.simpan');
        Route::get('seu', [EnergiEnpi::class, 'seu'])->name('seu');
        Route::post('seu/{unit}', [EnergiEnpi::class, 'tandaiSeu'])->name('seu.tandai');

        // Verifikasi, kunci periode, dan koreksi.
        Route::get('periode', [EnergiPeriode::class, 'index'])->name('periode.index');
        Route::post('periode/verifikasi', [EnergiPeriode::class, 'verifikasi'])->name('periode.verifikasi');
        Route::post('periode/{periode}/kunci', [EnergiPeriode::class, 'kunci'])->name('periode.kunci');
        Route::post('periode/koreksi', [EnergiPeriode::class, 'ajukanKoreksi'])->name('periode.koreksi');
        Route::post('periode/koreksi/{koreksi}', [EnergiPeriode::class, 'putusKoreksi'])->name('periode.koreksi.putus');

        // Pusat Pelaporan & kalender kepatuhan.
        Route::get('pelaporan', [EnergiLapor::class, 'index'])->name('lapor.index');
        Route::get('kalender', [EnergiLapor::class, 'kalender'])->name('kalender');
        Route::post('pelaporan/{templat}/susun', [EnergiLapor::class, 'susun'])->name('lapor.susun');
        Route::get('pelaporan/terbit/{laporan}', [EnergiLapor::class, 'show'])->name('lapor.show');
        Route::post('pelaporan/terbit/{laporan}/susun-ulang', [EnergiLapor::class, 'susunUlang'])->name('lapor.susun-ulang');
        Route::post('pelaporan/terbit/{laporan}/ajukan', [EnergiLapor::class, 'ajukan'])->name('lapor.ajukan');
        Route::post('pelaporan/terbit/{laporan}/setujui', [EnergiLapor::class, 'setujui'])->name('lapor.setujui');
        Route::post('pelaporan/terbit/{laporan}/terbitkan', [EnergiLapor::class, 'terbitkan'])->name('lapor.terbitkan');
        Route::post('pelaporan/terbit/{laporan}/revisi', [EnergiLapor::class, 'revisi'])->name('lapor.revisi');
        Route::post('pelaporan/terbit/{laporan}/sampaikan', [EnergiLapor::class, 'sampaikan'])->name('lapor.sampaikan');
        Route::get('pelaporan/terbit/{laporan}/unduh/{format}', [EnergiLapor::class, 'unduh'])->name('lapor.unduh');

        // Executive Control Tower — dasbor kontrol direksi.
        Route::middleware('can:energi.bod')->group(function () {
            Route::get('bod', [EnergiBod::class, 'index'])->name('bod.index');
            Route::get('bod/layar', [EnergiBod::class, 'layar'])->name('bod.layar');
            Route::get('bod/drill', [EnergiBod::class, 'drill'])->name('bod.drill');
            Route::post('bod/simulasi', [EnergiBod::class, 'simulasi'])->name('bod.simulasi');
            Route::post('bod/board-pack', [EnergiBod::class, 'boardPack'])->name('bod.pack');
            Route::post('bod/instruksi', [EnergiBod::class, 'instruksi'])->name('bod.instruksi');
            Route::put('bod/instruksi/{tindak}', [EnergiBod::class, 'ubahInstruksi'])->name('bod.instruksi.ubah');
            Route::post('bod/target/{baseline}', [EnergiBod::class, 'setujuiTarget'])->name('bod.target');
        });

        // API internal (JSON, sesi web).
        Route::post('api/kalkulator', [EnergiApi::class, 'kalkulator'])->name('api.kalkulator');
        Route::get('api/faktor', [EnergiApi::class, 'faktor'])->name('api.faktor');
        Route::get('api/agregat', [EnergiApi::class, 'agregat'])->name('api.agregat');
    });

    /* ================= Life Cycle Assessment =================
       ISO 14040/14044: goal & scope, inventori lima tahap, LCIA enam
       kategori, hotspot, skenario, tinjauan kritis & versi. */
    Route::prefix('lca')->name('lca.')->group(function () {
        $L = \App\Http\Controllers\Lca\LcaController::class;
        Route::get('/',                                  [$L, 'index'])->name('index');
        Route::get('studi',                              [$L, 'studi'])->name('studi');
        Route::post('studi',                             [$L, 'simpan'])->name('studi.simpan');
        Route::get('faktor',                             [$L, 'faktor'])->name('faktor');
        Route::post('faktor',                            [$L, 'simpanFaktor'])->name('faktor.simpan');
        Route::post('faktor/{faktor}/cocok',             [$L, 'cocokkanFaktor'])->whereNumber('faktor')->name('faktor.cocok');
        Route::get('studi/{studi}',                      [$L, 'rincian'])->whereNumber('studi')->name('rincian');
        Route::put('studi/{studi}',                      [$L, 'perbarui'])->whereNumber('studi')->name('perbarui');
        Route::post('studi/{studi}/pratinjau',           [$L, 'pratinjau'])->whereNumber('studi')->name('pratinjau');
        Route::post('studi/{studi}/inventori',           [$L, 'simpanItem'])->whereNumber('studi')->name('item.simpan');
        Route::delete('studi/{studi}/inventori/{item}',  [$L, 'hapusItem'])->whereNumber(['studi', 'item'])->name('item.hapus');
        Route::post('studi/{studi}/impor-energi',        [$L, 'imporEnergi'])->whereNumber('studi')->name('impor');
        Route::post('studi/{studi}/simulasi',            [$L, 'simulasi'])->whereNumber('studi')->name('simulasi');
        Route::post('studi/{studi}/skenario',            [$L, 'simpanSkenario'])->whereNumber('studi')->name('skenario.simpan');
        Route::delete('studi/{studi}/skenario/{skenario}', [$L, 'hapusSkenario'])->whereNumber(['studi', 'skenario'])->name('skenario.hapus');
        Route::post('studi/{studi}/status',              [$L, 'status'])->whereNumber('studi')->name('status');
        Route::post('studi/{studi}/versi',               [$L, 'versi'])->whereNumber('studi')->name('versi');
        Route::get('studi/{studi}/ekspor/csv',           [$L, 'csv'])->whereNumber('studi')->name('csv');
    });

    /* ================= Scaffolding Management =================
       Perancah dari rancangan sampai dibongkar: kalkulator BoM & beban,
       kajian kelayakan, inspeksi 16 butir, scafftag otomatis, peta. */
    Route::prefix('perancah')->name('perancah.')->group(function () {
        $P = \App\Http\Controllers\Perancah\PerancahController::class;
        Route::get('/',                 [$P, 'index'])->name('index');
        Route::get('peta',              [$P, 'peta'])->name('peta');
        Route::get('baru',              [$P, 'baru'])->name('baru');
        Route::post('hitung',           [$P, 'hitung'])->name('hitung');
        Route::get('ekspor/geojson',    [$P, 'geojson'])->name('geojson');
        Route::get('ekspor/csv',        [$P, 'csv'])->name('csv');
        Route::get('tag/{tag}',         [$P, 'tag'])->name('tag');
        Route::post('/',                [$P, 'simpan'])->name('simpan');
        Route::get('{unit}',            [$P, 'rincian'])->whereNumber('unit')->name('rincian');
        Route::get('{unit}/ubah',       [$P, 'ubah'])->whereNumber('unit')->name('ubah');
        Route::put('{unit}',            [$P, 'perbarui'])->whereNumber('unit')->name('perbarui');
        Route::post('{unit}/kaji',      [$P, 'kajiUlang'])->whereNumber('unit')->name('kaji');
        Route::post('{unit}/bongkar',   [$P, 'bongkar'])->whereNumber('unit')->name('bongkar');
        Route::get('{unit}/inspeksi',   [$P, 'formInspeksi'])->whereNumber('unit')->name('inspeksi');
        Route::post('{unit}/inspeksi',  [$P, 'simpanInspeksi'])->whereNumber('unit')->name('inspeksi.simpan');
    });

    /* ================= Studio Dokumen (Update 58) =================
       Penyusun SOP, IK, IBPR, dan JSEA berbantuan AI: buat dari bekal
       atau unggah berkas lama, saran per bagian, periksa kelengkapan,
       paraf pemeriksa, pengesahan, terbit ke register ISO & Dokumen. */
    Route::prefix('studio')->name('studio.')->group(function () {
        $S = \App\Http\Controllers\Studio\StudioController::class;
        Route::get('/',                          [$S, 'index'])->name('index');
        Route::get('buat',                       [$S, 'buat'])->name('buat');
        Route::post('/',                         [$S, 'simpan'])->middleware('throttle:20,1')->name('simpan');
        Route::get('unggah',                     [$S, 'unggah'])->name('unggah');
        Route::post('unggah',                    [$S, 'unggahSimpan'])->middleware('throttle:10,1')->name('unggah.simpan');
        Route::post('saran/{saran}/{putusan}',   [$S, 'saran'])->whereNumber('saran')->whereIn('putusan', ['terima', 'tolak'])->name('saran');
        Route::get('{dok}',                      [$S, 'edit'])->whereNumber('dok')->name('edit');
        Route::delete('{dok}',                   [$S, 'hapus'])->whereNumber('dok')->name('hapus');
        Route::patch('{dok}/bagian/{kunci}',     [$S, 'simpanBagian'])->whereNumber('dok')->where('kunci', '[a-z_]{2,40}')->name('bagian');
        Route::post('{dok}/ai',                  [$S, 'ai'])->whereNumber('dok')->middleware('throttle:20,1')->name('ai');
        Route::post('{dok}/saran-semua',         [$S, 'terimaSemua'])->whereNumber('dok')->name('saran.semua');
        Route::post('{dok}/ajukan',              [$S, 'ajukan'])->whereNumber('dok')->name('ajukan');
        Route::post('{dok}/paraf',               [$S, 'paraf'])->whereNumber('dok')->name('paraf');
        Route::post('{dok}/sahkan',              [$S, 'sahkan'])->whereNumber('dok')->name('sahkan');
        Route::post('{dok}/revisi',              [$S, 'revisi'])->whereNumber('dok')->name('revisi');
        Route::post('{dok}/revisi-baru',         [$S, 'revisiBaru'])->whereNumber('dok')->name('revisi-baru');
        Route::post('{dok}/turunan',             [$S, 'turunan'])->whereNumber('dok')->name('turunan');
        Route::get('{dok}/cetak',                [$S, 'cetak'])->whereNumber('dok')->name('cetak');
    });

    /* ================= Tanggap Darurat (Update 62) =================
       Skenario keadaan darurat, Tim Tanggap Darurat, sarana darurat dan
       pemeriksaannya, program dan laporan latihan dengan pengukur waktu
       evakuasi, kontak darurat. Rilis pertama tanpa aktivasi darurat
       nyata dan tanpa halaman publik. */
    Route::prefix('darurat')->name('darurat.')->group(function () {
        $D = \App\Http\Controllers\Darurat\DaruratController::class;
        Route::get('/',                                  [$D, 'index'])->name('index');

        Route::get('skenario',                           [$D, 'skenario'])->name('skenario');
        Route::post('skenario',                          [$D, 'skenarioSimpan'])->name('skenario.simpan');
        Route::put('skenario/{skenario}',                [$D, 'skenarioUbah'])->whereNumber('skenario')->name('skenario.ubah');
        Route::delete('skenario/{skenario}',             [$D, 'skenarioHapus'])->whereNumber('skenario')->name('skenario.hapus');

        Route::get('tim',                                [$D, 'tim'])->name('tim');
        Route::post('tim',                               [$D, 'timSimpan'])->name('tim.simpan');
        Route::put('tim/{tim}',                          [$D, 'timUbah'])->whereNumber('tim')->name('tim.ubah');
        Route::delete('tim/{tim}',                       [$D, 'timHapus'])->whereNumber('tim')->name('tim.hapus');
        Route::post('tim/{tim}/anggota',                 [$D, 'anggotaSimpan'])->whereNumber('tim')->name('anggota.simpan');
        Route::put('anggota/{anggota}',                  [$D, 'anggotaUbah'])->whereNumber('anggota')->name('anggota.ubah');
        Route::delete('anggota/{anggota}',               [$D, 'anggotaHapus'])->whereNumber('anggota')->name('anggota.hapus');
        Route::get('tim/cetak',                          [$D, 'cetakErt'])->name('ert.cetak');

        Route::get('sarana',                             [$D, 'sarana'])->name('sarana');
        Route::post('sarana',                            [$D, 'saranaSimpan'])->name('sarana.simpan');
        Route::put('sarana/{sarana}',                    [$D, 'saranaUbah'])->whereNumber('sarana')->name('sarana.ubah');
        Route::delete('sarana/{sarana}',                 [$D, 'saranaHapus'])->whereNumber('sarana')->name('sarana.hapus');
        Route::get('sarana/{sarana}/cek',                [$D, 'cek'])->whereNumber('sarana')->name('sarana.cek');
        Route::post('sarana/{sarana}/cek',               [$D, 'cekSimpan'])->whereNumber('sarana')->name('sarana.cek.simpan');
        Route::get('sarana/cetak',                       [$D, 'cetakSarana'])->name('sarana.cetak');

        Route::get('latihan',                            [$D, 'latihan'])->name('latihan');
        Route::post('latihan',                           [$D, 'latihanSimpan'])->name('latihan.simpan');
        Route::post('latihan/{latihan}/setujui',         [$D, 'latihanSetujui'])->whereNumber('latihan')->name('latihan.setujui');
        Route::post('latihan/{latihan}/batal',           [$D, 'latihanBatal'])->whereNumber('latihan')->name('latihan.batal');
        Route::get('latihan/{latihan}',                  [$D, 'laporan'])->whereNumber('latihan')->name('latihan.laporan');
        Route::patch('latihan/{latihan}',                [$D, 'laporanSimpan'])->whereNumber('latihan')->name('latihan.laporan.simpan');
        Route::post('latihan/{latihan}/waktu/{titik}',   [$D, 'waktu'])->whereNumber('latihan')->whereIn('titik', ['alarm', 'kumpul', 'hitung'])->name('latihan.waktu');
        Route::post('latihan/{latihan}/temuan',          [$D, 'temuanSimpan'])->whereNumber('latihan')->name('latihan.temuan');
        Route::delete('temuan/{temuan}',                 [$D, 'temuanHapus'])->whereNumber('temuan')->name('temuan.hapus');
        Route::post('latihan/{latihan}/ajukan',          [$D, 'ajukan'])->whereNumber('latihan')->name('latihan.ajukan');
        Route::post('latihan/{latihan}/sahkan',          [$D, 'sahkan'])->whereNumber('latihan')->name('latihan.sahkan');
        Route::post('latihan/{latihan}/revisi',          [$D, 'revisi'])->whereNumber('latihan')->name('latihan.revisi');
        Route::post('latihan/{latihan}/ai',              [$D, 'ai'])->whereNumber('latihan')->middleware('throttle:20,1')->name('latihan.ai');
        Route::post('latihan/{latihan}/ai/{putusan}',    [$D, 'aiPutus'])->whereNumber('latihan')->whereIn('putusan', ['terima', 'tolak'])->name('latihan.ai.putus');
        Route::get('latihan/{latihan}/cetak',            [$D, 'cetakLatihan'])->whereNumber('latihan')->name('latihan.cetak');

        Route::get('kontak',                             [$D, 'kontak'])->name('kontak');
        Route::post('kontak',                            [$D, 'kontakSimpan'])->name('kontak.simpan');
        Route::put('kontak/{kontak}',                    [$D, 'kontakUbah'])->whereNumber('kontak')->name('kontak.ubah');
        Route::delete('kontak/{kontak}',                 [$D, 'kontakHapus'])->whereNumber('kontak')->name('kontak.hapus');

        /* Update 64: organisasi ERT (struktur, mitra, roster, zona, kompetensi). */
        $E = \App\Http\Controllers\Darurat\ErtController::class;
        Route::get('struktur',                           [$E, 'struktur'])->name('struktur');
        Route::post('struktur/baku',                     [$E, 'strukturBaku'])->name('struktur.baku');
        Route::post('posisi',                            [$E, 'posisiSimpan'])->name('posisi.simpan');
        Route::put('posisi/{posisi}',                    [$E, 'posisiUbah'])->whereNumber('posisi')->name('posisi.ubah');
        Route::delete('posisi/{posisi}',                 [$E, 'posisiHapus'])->whereNumber('posisi')->name('posisi.hapus');
        Route::post('mitra',                             [$E, 'mitraSimpan'])->name('mitra.simpan');
        Route::put('mitra/{mitra}',                      [$E, 'mitraUbah'])->whereNumber('mitra')->name('mitra.ubah');
        Route::delete('mitra/{mitra}',                   [$E, 'mitraHapus'])->whereNumber('mitra')->name('mitra.hapus');

        Route::get('roster',                             [$E, 'roster'])->name('roster');
        Route::post('roster',                            [$E, 'rosterSimpan'])->name('roster.simpan');
        Route::post('roster/salin',                      [$E, 'rosterSalin'])->name('roster.salin');
        Route::put('roster/{roster}',                    [$E, 'rosterUbah'])->whereNumber('roster')->name('roster.ubah');
        Route::delete('roster/{roster}',                 [$E, 'rosterHapus'])->whereNumber('roster')->name('roster.hapus');

        Route::get('zona',                               [$E, 'zona'])->name('zona');
        Route::post('zona',                              [$E, 'zonaSimpan'])->name('zona.simpan');
        Route::put('zona/{zona}',                        [$E, 'zonaUbah'])->whereNumber('zona')->name('zona.ubah');
        Route::delete('zona/{zona}',                     [$E, 'zonaHapus'])->whereNumber('zona')->name('zona.hapus');
        Route::post('jarak',                             [$E, 'jarakSimpan'])->name('jarak.simpan');

        Route::get('kompetensi',                         [$E, 'kompetensi'])->name('kompetensi');
        Route::post('anggota/{anggota}/kompetensi',      [$E, 'kompetensiSimpan'])->whereNumber('anggota')->name('kompetensi.simpan');
        Route::put('kompetensi/{kompetensi}',            [$E, 'kompetensiUbah'])->whereNumber('kompetensi')->name('kompetensi.ubah');
        Route::delete('kompetensi/{kompetensi}',         [$E, 'kompetensiHapus'])->whereNumber('kompetensi')->name('kompetensi.hapus');
        Route::put('anggota/{anggota}/fisik',            [$E, 'fisikSimpan'])->whereNumber('anggota')->name('fisik');
        Route::post('pelatihan',                         [$E, 'pelatihanSimpan'])->name('pelatihan.simpan');
        Route::post('pelatihan/{pelatihan}/hasil',       [$E, 'pelatihanHasil'])->whereNumber('pelatihan')->name('pelatihan.hasil');
        Route::delete('pelatihan/{pelatihan}',           [$E, 'pelatihanHapus'])->whereNumber('pelatihan')->name('pelatihan.hapus');

        /* Update 65: aktivasi darurat, layar ECC, korban, panduan medis. */
        $A = \App\Http\Controllers\Darurat\AktivasiController::class;
        Route::get('aktivasi',                           [$A, 'index'])->name('aktivasi');
        Route::post('aktivasi',                          [$A, 'simpan'])->name('aktivasi.simpan');
        Route::get('aktivasi/{aktivasi}',                [$A, 'ecc'])->whereNumber('aktivasi')->name('aktivasi.ecc');
        Route::put('aktivasi/{aktivasi}',                [$A, 'ubah'])->whereNumber('aktivasi')->name('aktivasi.ubah');
        Route::delete('aktivasi/{aktivasi}',             [$A, 'hapus'])->whereNumber('aktivasi')->name('aktivasi.hapus');
        Route::post('aktivasi/{aktivasi}/log',           [$A, 'log'])->whereNumber('aktivasi')->name('aktivasi.log');
        Route::post('aktivasi/{aktivasi}/terkendali',    [$A, 'terkendali'])->whereNumber('aktivasi')->name('aktivasi.terkendali');
        Route::post('aktivasi/{aktivasi}/tutup',         [$A, 'tutup'])->whereNumber('aktivasi')->name('aktivasi.tutup');
        Route::get('aktivasi/{aktivasi}/cetak',          [$A, 'cetak'])->whereNumber('aktivasi')->name('aktivasi.cetak');
        Route::post('aktivasi/{aktivasi}/pengerahan',    [$A, 'pengerahanSimpan'])->whereNumber('aktivasi')->name('pengerahan.simpan');
        Route::post('pengerahan/{pengerahan}/{titik}',   [$A, 'pengerahanWaktu'])->whereNumber('pengerahan')->whereIn('titik', ['tiba', 'kembali'])->name('pengerahan.waktu');
        Route::delete('pengerahan/{pengerahan}',         [$A, 'pengerahanHapus'])->whereNumber('pengerahan')->name('pengerahan.hapus');
        Route::post('aktivasi/{aktivasi}/korban',        [$A, 'korbanSimpan'])->whereNumber('aktivasi')->name('korban.simpan');
        Route::put('korban/{korban}',                    [$A, 'korbanUbah'])->whereNumber('korban')->name('korban.ubah');
        Route::delete('korban/{korban}',                 [$A, 'korbanHapus'])->whereNumber('korban')->name('korban.hapus');
        Route::get('medis',                              [$A, 'medis'])->name('medis');

        /* Update 66: bank soal, ujian ERT, papan siaga. */
        $U = \App\Http\Controllers\Darurat\UjianController::class;
        Route::get('bank-soal',                          [$U, 'bank'])->name('bank');
        Route::post('bank-soal/impor',                   [$U, 'impor'])->name('bank.impor');
        Route::get('bank-soal/contoh',                   [$U, 'contoh'])->name('bank.contoh');
        Route::post('soal',                              [$U, 'soalSimpan'])->name('soal.simpan');
        Route::put('soal/{soal}',                        [$U, 'soalUbah'])->whereNumber('soal')->name('soal.ubah');
        Route::delete('soal/{soal}',                     [$U, 'soalHapus'])->whereNumber('soal')->name('soal.hapus');
        Route::delete('bab/{bab}',                       [$U, 'babHapus'])->whereNumber('bab')->name('bab.hapus');
        Route::get('ujian',                              [$U, 'ujian'])->name('ujian');
        Route::post('ujian',                             [$U, 'ujianSimpan'])->name('ujian.simpan');
        Route::put('ujian/{ujian}',                      [$U, 'ujianUbah'])->whereNumber('ujian')->name('ujian.ubah');
        Route::delete('ujian/{ujian}',                   [$U, 'ujianHapus'])->whereNumber('ujian')->name('ujian.hapus');
        Route::post('ujian/{ujian}/mulai',               [$U, 'mulai'])->whereNumber('ujian')->name('ujian.mulai');
        Route::get('sesi/{sesi}',                        [$U, 'sesi'])->whereNumber('sesi')->name('sesi');
        Route::post('sesi/{sesi}/kumpul',                [$U, 'kumpul'])->whereNumber('sesi')->name('sesi.kumpul');
        Route::get('papan',                              [$U, 'papan'])->name('papan');
        Route::post('papan',                             [$U, 'papanSimpan'])->name('papan.simpan');
        Route::put('papan/{papan}',                      [$U, 'papanUbah'])->whereNumber('papan')->name('papan.ubah');
        Route::delete('papan/{papan}',                   [$U, 'papanHapus'])->whereNumber('papan')->name('papan.hapus');
    });

    /* ================= Komite KP & P5M (Update 63) =================
       Susunan Komite Keselamatan Pertambangan, program rapat, notulen
       dengan keputusan yang menjadi tindak lanjut, P5M harian per regu,
       pustaka topik P5M. */
    Route::prefix('komite')->name('komite.')->group(function () {
        $K = \App\Http\Controllers\Komite\KomiteController::class;
        Route::get('/',                              [$K, 'index'])->name('index');
        Route::get('cetak',                          [$K, 'cetak'])->name('cetak');

        Route::get('anggota',                        [$K, 'anggota'])->name('anggota');
        Route::post('anggota',                       [$K, 'anggotaSimpan'])->name('anggota.simpan');
        Route::put('anggota/{anggota}',              [$K, 'anggotaUbah'])->whereNumber('anggota')->name('anggota.ubah');
        Route::delete('anggota/{anggota}',           [$K, 'anggotaHapus'])->whereNumber('anggota')->name('anggota.hapus');

        Route::get('rapat',                          [$K, 'rapat'])->name('rapat');
        Route::post('rapat',                         [$K, 'rapatSimpan'])->name('rapat.simpan');
        Route::post('rapat/program',                 [$K, 'rapatProgram'])->name('rapat.program');
        Route::get('rapat/{rapat}',                  [$K, 'notulen'])->whereNumber('rapat')->name('rapat.notulen');
        Route::patch('rapat/{rapat}',                [$K, 'notulenSimpan'])->whereNumber('rapat')->name('rapat.notulen.simpan');
        Route::post('rapat/{rapat}/hadir',           [$K, 'hadir'])->whereNumber('rapat')->name('rapat.hadir');
        Route::post('rapat/{rapat}/keputusan',       [$K, 'keputusan'])->whereNumber('rapat')->name('rapat.keputusan');
        Route::delete('keputusan/{keputusan}',       [$K, 'keputusanHapus'])->whereNumber('keputusan')->name('keputusan.hapus');
        Route::post('rapat/{rapat}/ajukan',          [$K, 'ajukan'])->whereNumber('rapat')->name('rapat.ajukan');
        Route::post('rapat/{rapat}/sahkan',          [$K, 'sahkan'])->whereNumber('rapat')->name('rapat.sahkan');
        Route::post('rapat/{rapat}/revisi',          [$K, 'revisi'])->whereNumber('rapat')->name('rapat.revisi');
        Route::post('rapat/{rapat}/batal',           [$K, 'rapatBatal'])->whereNumber('rapat')->name('rapat.batal');
        Route::get('rapat/{rapat}/cetak',            [$K, 'cetakNotulen'])->whereNumber('rapat')->name('rapat.cetak');

        Route::get('p5m',                            [$K, 'p5m'])->name('p5m');
        Route::get('p5m/baru',                       [$K, 'p5mBaru'])->name('p5m.baru');
        Route::post('p5m',                           [$K, 'p5mSimpan'])->middleware('throttle:30,1')->name('p5m.simpan');
        Route::get('p5m/cetak',                      [$K, 'cetakP5m'])->name('p5m.cetak');
        Route::get('p5m/{p5m}',                      [$K, 'p5mRincian'])->whereNumber('p5m')->name('p5m.rincian');
        Route::delete('p5m/{p5m}',                   [$K, 'p5mHapus'])->whereNumber('p5m')->name('p5m.hapus');

        Route::get('topik',                          [$K, 'topik'])->name('topik');
        Route::post('topik',                         [$K, 'topikSimpan'])->name('topik.simpan');
        Route::put('topik/{topik}',                  [$K, 'topikUbah'])->whereNumber('topik')->name('topik.ubah');
        Route::delete('topik/{topik}',               [$K, 'topikHapus'])->whereNumber('topik')->name('topik.hapus');
    });

    /* ================= Lifting & Rigging Management =================
       Register PAA & alat bantu angkat, riksa uji, rencana pengangkatan
       dengan simulasi 4 fase, kajian teknis 6 pilar, persetujuan KTT. */
    Route::prefix('pengangkatan')->name('angkat.')->group(function () {
        $A = \App\Http\Controllers\Angkat\AngkatController::class;
        Route::get('/',                       [$A, 'index'])->name('index');
        Route::get('rencana',                 [$A, 'daftar'])->name('daftar');
        Route::get('rencana/baru',            [$A, 'baru'])->name('baru');
        Route::post('rencana/hitung',         [$A, 'hitung'])->name('hitung');
        Route::post('rencana',                [$A, 'simpan'])->name('simpan');
        Route::get('rencana/ekspor/csv',      [$A, 'csv'])->name('csv');
        Route::get('rencana/{rencana}',       [$A, 'rincian'])->whereNumber('rencana')->name('rincian');
        Route::get('rencana/{rencana}/ubah',  [$A, 'ubah'])->whereNumber('rencana')->name('ubah');
        Route::put('rencana/{rencana}',       [$A, 'perbarui'])->whereNumber('rencana')->name('perbarui');
        Route::post('rencana/{rencana}/kajian', [$A, 'kajian'])->whereNumber('rencana')->name('kajian');
        Route::post('rencana/{rencana}/status', [$A, 'status'])->whereNumber('rencana')->name('status');
        Route::get('peralatan',               [$A, 'peralatan'])->name('peralatan');
        Route::post('peralatan/alat',         [$A, 'simpanAlat'])->name('alat.simpan');
        Route::post('peralatan/gear',         [$A, 'simpanGear'])->name('gear.simpan');
        Route::post('peralatan/gear/{gear}/afkir', [$A, 'afkir'])->whereNumber('gear')->name('gear.afkir');
        Route::get('riksa-uji',               [$A, 'riksa'])->name('riksa');
        Route::get('riksa-uji/baru',          [$A, 'formRiksa'])->name('riksa.baru');
        Route::post('riksa-uji/pratinjau',    [$A, 'pratinjauRiksa'])->name('riksa.pratinjau');
        Route::post('riksa-uji',              [$A, 'simpanRiksa'])->name('riksa.simpan');
        Route::get('riksa-uji/{riksa}',       [$A, 'lihatRiksa'])->whereNumber('riksa')->name('riksa.lihat');
    });

    /* ================= Rehabilitasi DAS =================
       Kewajiban penanaman pemegang PPKH dari penetapan lokasi sampai
       serah terima: kewajiban 1:1, blok & petak berpeta, Petak Ukur,
       log kegiatan, penilaian keberhasilan & BAST, laporan, kejadian. */
    Route::prefix('rehab-das')->name('rdas.')->group(function () {
        $R = \App\Http\Controllers\Rdas\RdasController::class;
        Route::get('/',                          [$R, 'index'])->name('index');
        Route::get('peta',                       [$R, 'peta'])->name('peta');
        Route::get('ekspor/geojson',             [$R, 'geojson'])->name('geojson');
        Route::get('ekspor/csv',                 [$R, 'csv'])->name('csv');
        Route::get('acuan',                      [$R, 'acuan'])->name('acuan');
        Route::get('kewajiban',                  [$R, 'ppkh'])->name('ppkh');
        Route::post('kewajiban',                 [$R, 'simpanPpkh'])->name('ppkh.simpan');
        Route::get('kewajiban/{ppkh}',           [$R, 'rincianPpkh'])->whereNumber('ppkh')->name('ppkh.rincian');
        Route::put('kewajiban/{ppkh}',           [$R, 'perbaruiPpkh'])->whereNumber('ppkh')->name('ppkh.perbarui');
        Route::post('kewajiban/{ppkh}/reklamasi', [$R, 'reklamasi'])->whereNumber('ppkh')->name('ppkh.reklamasi');
        Route::post('kewajiban/{ppkh}/kejadian', [$R, 'simpanKejadian'])->whereNumber('ppkh')->name('kejadian.simpan');
        Route::post('kejadian/{kejadian}',       [$R, 'perbaruiKejadian'])->whereNumber('kejadian')->name('kejadian.perbarui');
        Route::post('laporan/{laporan}',         [$R, 'kirimLaporan'])->whereNumber('laporan')->name('laporan.kirim');
        Route::get('blok/baru',                  [$R, 'baruBlok'])->name('blok.baru');
        Route::post('blok',                      [$R, 'simpanBlok'])->name('blok.simpan');
        Route::get('blok/{blok}',                [$R, 'rincianBlok'])->whereNumber('blok')->name('blok.rincian');
        Route::get('blok/{blok}/ubah',           [$R, 'ubahBlok'])->whereNumber('blok')->name('blok.ubah');
        Route::put('blok/{blok}',                [$R, 'perbaruiBlok'])->whereNumber('blok')->name('blok.perbarui');
        Route::post('blok/{blok}/geotag',        [$R, 'geotag'])->whereNumber('blok')->name('blok.geotag');
        Route::post('blok/{blok}/petak',         [$R, 'simpanPetak'])->whereNumber('blok')->name('petak.simpan');
        Route::post('blok/{blok}/kegiatan',      [$R, 'simpanKegiatan'])->whereNumber('blok')->name('kegiatan.simpan');
        Route::post('blok/{blok}/penilaian',     [$R, 'ajukanPenilaian'])->whereNumber('blok')->name('penilaian.ajukan');
        Route::post('kegiatan/{kegiatan}/verifikasi', [$R, 'verifikasiKegiatan'])->whereNumber('kegiatan')->name('kegiatan.verifikasi');
        Route::get('petak/{petak}/pantau',       [$R, 'formPantau'])->whereNumber('petak')->name('pantau.baru');
        Route::post('petak/{petak}/pantau',      [$R, 'simpanPantau'])->whereNumber('petak')->name('pantau.simpan');
        Route::post('pantau/hitung',             [$R, 'hitungPantau'])->name('pantau.hitung');
        Route::get('penilaian',                  [$R, 'penilaian'])->name('penilaian');
        Route::post('penilaian/{penilaian}',     [$R, 'perbaruiPenilaian'])->whereNumber('penilaian')->name('penilaian.perbarui');
    });

    /* ================= MERANTI — Reklamasi & Nursery =================
       Monitoring, Evaluation of Reclamation and Nursery Information:
       nursery & material, progres mingguan rehabilitasi DAS dan Aktual
       Pencapaian P0/P1/P2, reklamasi (Matrik 17, jaminan), administrasi,
       data master, peta spasial KML/KMZ/GeoJSON, dan impor lembar Google
       Sheets. Satu halaman per modul — namanya meranti.{kunci katalog}. */
    Route::prefix('meranti')->name('meranti.')->group(function () {
        $M = \App\Http\Controllers\Meranti\MerantiController::class;
        $K = \App\Http\Controllers\Meranti\KelolaController::class;
        $kunci = \App\Support\Meranti\Katalog::kunci();

        Route::get('/',                          [$M, 'index'])->name('index');
        Route::get('aktual-pencapaian',          [$M, 'capaian'])->name('capaian');
        Route::get('peta',                       [$M, 'peta'])->name('peta');
        Route::post('peta/unggah',               [$M, 'unggahPeta'])->name('peta.unggah');
        Route::get('peta/geojson',               [$M, 'geojson'])->name('peta.geojson');
        Route::get('log',                        [$K, 'log'])->name('log');
        Route::get('pengguna',                   [$K, 'pengguna'])->name('pengguna');
        Route::put('pengguna/{user}',            [$K, 'aturPeran'])->whereNumber('user')->name('pengguna.peran');
        Route::get('impor',                      [$K, 'impor'])->name('impor');
        Route::post('impor',                     [$K, 'jalankanImpor'])->name('impor.jalankan');
        Route::put('setelan',                    [$K, 'setelan'])->name('setelan');

        Route::post('data/{modul}',              [$M, 'simpan'])->whereIn('modul', $kunci)->name('simpan');
        Route::put('data/{modul}/{id}',          [$M, 'perbarui'])->whereIn('modul', $kunci)->whereNumber('id')->name('perbarui');
        Route::delete('data/{modul}/{id}',       [$M, 'hapus'])->whereIn('modul', $kunci)->whereNumber('id')->name('hapus');
        Route::get('data/{modul}/csv',           [$M, 'csv'])->whereIn('modul', $kunci)->name('csv');

        foreach (\App\Support\Meranti\Katalog::semua() as $k => $m) {
            Route::get($m['slug'], [$M, 'daftar'])->defaults('modul', $k)->name($k);
        }
    });

    /* ================= PROPERTIA — Property Management System =================
       Developer perumahan: properti & kavling, lead sampai akad, KPR &
       legal, pembayaran & biaya, konstruksi berbobot, marketing. Satu
       halaman per modul katalog — namanya propertia.{kunci katalog}. */
    Route::prefix('propertia')->name('propertia.')->group(function () {
        $P = \App\Http\Controllers\Propertia\PropertiaController::class;
        $kunci = \App\Support\Propertia\Katalog::kunci();

        Route::get('/',                          [$P, 'index'])->name('index');
        Route::get('site-plan',                  [$P, 'sitePlan'])->name('siteplan');
        Route::get('pipeline',                   [$P, 'pipeline'])->name('pipeline');
        Route::put('pipeline/{id}',              [$P, 'pindahTahap'])->whereNumber('id')->name('pipeline.tahap');
        Route::get('simulasi-kpr',               [$P, 'simulasi'])->name('simulasi');
        Route::get('unit',                       [$P, 'unit'])->name('unit');
        // Iklan & media (Update 37). Nama rutenya bukan propertia.peta: nama itu milik daftar modul Peta Kavling.
        Route::get('peta-satelit',               [$P, 'peta'])->name('petasatelit');
        Route::post('peta-satelit',              [$P, 'unggahPeta'])->name('petasatelit.unggah');
        Route::get('peta-satelit/kmz',           [$P, 'kmz'])->name('petasatelit.kmz');
        Route::get('peta-satelit/geojson',       [$P, 'geojson'])->name('petasatelit.geojson');
        Route::get('galeri',                     [$P, 'galeri'])->name('galeri');
        Route::post('galeri',                    [$P, 'unggahFoto'])->name('galeri.unggah');
        Route::get('studio-iklan',               [$P, 'studio'])->name('studio');
        Route::get('log',                        [$P, 'log'])->name('log');
        Route::get('pengguna',                   [$P, 'pengguna'])->name('pengguna');
        Route::put('pengguna/{user}',            [$P, 'aturPeran'])->whereNumber('user')->name('pengguna.peran');

        Route::post('data/{modul}',              [$P, 'simpan'])->whereIn('modul', $kunci)->name('simpan');
        Route::put('data/{modul}/{id}',          [$P, 'perbarui'])->whereIn('modul', $kunci)->whereNumber('id')->name('perbarui');
        Route::delete('data/{modul}/{id}',       [$P, 'hapus'])->whereIn('modul', $kunci)->whereNumber('id')->name('hapus');
        Route::get('data/{modul}/csv',           [$P, 'csv'])->whereIn('modul', $kunci)->name('csv');

        foreach (\App\Support\Propertia\Katalog::semua() as $k => $m) {
            Route::get($m['slug'], [$P, 'daftar'])->defaults('modul', $k)->name($k);
        }
    });

    /* ================= Crocolie Garage — Toko Thrift =================
       Toko preloved satu-penjual: katalog barang ber-grade, drop
       terjadwal, pesanan dengan stok satu-satunya, komplain 2×24 jam,
       voucher. Satu halaman per modul katalog — crocolie.{kunci}. */
    Route::prefix('crocolie')->name('crocolie.')->group(function () {
        $C = \App\Http\Controllers\Crocolie\CrocolieController::class;
        $kunci = \App\Support\Crocolie\Katalog::kunci();

        Route::get('/',                          [$C, 'index'])->name('index');
        Route::get('antrean',                    [$C, 'antrean'])->name('antrean');
        Route::put('antrean/{id}',               [$C, 'majukan'])->whereNumber('id')->name('antrean.majukan');
        Route::get('pesanan/{id}/label',         [$C, 'label'])->whereNumber('id')->name('label');
        Route::get('galeri',                     [$C, 'galeri'])->name('galeri');
        Route::post('galeri',                    [$C, 'unggahFoto'])->name('galeri.unggah');
        Route::get('studio-iklan',               [$C, 'studio'])->name('studio');
        Route::get('log',                        [$C, 'log'])->name('log');
        Route::get('pengguna',                   [$C, 'pengguna'])->name('pengguna');
        Route::put('pengguna/{user}',            [$C, 'aturPeran'])->whereNumber('user')->name('pengguna.peran');

        Route::post('data/{modul}',              [$C, 'simpan'])->whereIn('modul', $kunci)->name('simpan');
        Route::put('data/{modul}/{id}',          [$C, 'perbarui'])->whereIn('modul', $kunci)->whereNumber('id')->name('perbarui');
        Route::delete('data/{modul}/{id}',       [$C, 'hapus'])->whereIn('modul', $kunci)->whereNumber('id')->name('hapus');
        Route::get('data/{modul}/csv',           [$C, 'csv'])->whereIn('modul', $kunci)->name('csv');

        foreach (\App\Support\Crocolie\Katalog::semua() as $k => $m) {
            Route::get($m['slug'], [$C, 'daftar'])->defaults('modul', $k)->name($k);
        }
    });

    /* ================= OHSEC Statistik — Keselamatan & Kesehatan Pertambangan =================
       Statistik regulasi Kepmen ESDM 1827 K/30/MEM/2018, Kepdirjen
       185/2019, Permen ESDM 10/2023: jam kerja harian berjenjang, FR/SR
       dengan carry-over hari hilang, enam indikator kesehatan, spell, PAK,
       KAPTK, SLA pelaporan, rapor IUJP, kunci periode, dan bundel formulir
       MINERS. Insiden, 5 kriteria, SCAT/ICAM, dan CAPA dibaca dari modul
       Investigasi — tidak diinput ulang. */
    Route::prefix('statistik')->name('statistik.')->group(function () {
        $S = \App\Http\Controllers\Statistik\StatistikController::class;
        $M = \App\Http\Controllers\Statistik\ManpowerController::class;
        $K = \App\Http\Controllers\Statistik\KeselamatanController::class;
        $H = \App\Http\Controllers\Statistik\KesehatanController::class;
        $P = \App\Http\Controllers\Statistik\KepatuhanController::class;
        $kunci = \App\Support\Statistik\Katalog::kunci();
        $ym = '\d{4}-(0[1-9]|1[0-2])';

        Route::get('/',                          [$S, 'index'])->name('index');

        Route::get('manpower',                   [$M, 'index'])->name('manpower');
        Route::post('manpower',                  [$M, 'simpanHarian'])->name('manpower.simpan');
        Route::post('manpower/putuskan',         [$M, 'putuskan'])->name('manpower.putuskan');
        Route::delete('manpower/{id}',           [$M, 'hapusBaris'])->whereNumber('id')->name('manpower.hapus');
        Route::post('manpower/impor',            [$M, 'impor'])->name('manpower.impor');
        Route::get('manpower/csv',               [$M, 'unduh'])->name('manpower.csv');
        Route::put('setelan',                    [$M, 'setelan'])->name('setelan');

        Route::get('kecelakaan',                 [$K, 'index'])->name('kecelakaan');
        Route::put('kecelakaan/{insiden}',       [$K, 'kejadian'])->whereNumber('insiden')->name('kecelakaan.kejadian');
        Route::put('kecelakaan/{insiden}/lapor-kait', [$K, 'laporKait'])->whereNumber('insiden')->name('kecelakaan.lapor');
        Route::put('korban/{orang}',             [$K, 'korban'])->whereNumber('orang')->name('korban');
        Route::get('akar-masalah',               [$K, 'akar'])->name('akar');

        Route::get('kesehatan',                  [$H, 'index'])->name('kesehatan');
        Route::post('kesehatan/absen',           [$H, 'simpanAbsen'])->name('absen.simpan');
        Route::put('kesehatan/absen/{id}',       [$H, 'ubahAbsen'])->whereNumber('id')->name('absen.ubah');
        Route::delete('kesehatan/absen/{id}',    [$H, 'hapusAbsen'])->whereNumber('id')->name('absen.hapus');
        Route::post('kesehatan/absen/{id}/gabung', [$H, 'gabung'])->whereNumber('id')->name('absen.gabung');
        Route::post('kesehatan/absen/{id}/pisah',  [$H, 'pisah'])->whereNumber('id')->name('absen.pisah');
        Route::post('kesehatan/pak',             [$H, 'simpanPak'])->name('pak.simpan');
        Route::put('kesehatan/pak/{id}',         [$H, 'ubahPak'])->whereNumber('id')->name('pak.ubah');
        Route::delete('kesehatan/pak/{id}',      [$H, 'hapusPak'])->whereNumber('id')->name('pak.hapus');
        Route::post('kesehatan/kaptk',           [$H, 'simpanKaptk'])->name('kaptk.simpan');
        Route::put('kesehatan/kaptk/{id}',       [$H, 'ubahKaptk'])->whereNumber('id')->name('kaptk.ubah');
        Route::delete('kesehatan/kaptk/{id}',    [$H, 'hapusKaptk'])->whereNumber('id')->name('kaptk.hapus');
        Route::post('impor-miners',              [$H, 'imporMiners'])->name('impor.miners');

        Route::get('kepatuhan',                  [$P, 'index'])->name('kepatuhan');
        Route::get('rapor-iujp',                 [$P, 'rapor'])->name('rapor');
        Route::get('periode',                    [$P, 'periode'])->name('periode');
        Route::post('periode/{bulan}/kunci',     [$P, 'kunci'])->where('bulan', $ym)->name('periode.kunci');
        Route::post('periode/{bulan}/buka',      [$P, 'mintaBuka'])->where('bulan', $ym)->name('periode.buka');
        Route::post('periode/buka/{id}',         [$P, 'putusBuka'])->whereNumber('id')->name('periode.putus');
        Route::post('laporan',                   [$P, 'laporan'])->name('laporan');
        Route::get('miners/{bulan}',             [$P, 'miners'])->where('bulan', $ym)->name('miners');

        Route::get('log',                        [$S, 'log'])->name('log');
        Route::get('pengguna',                   [$S, 'pengguna'])->name('pengguna');
        Route::put('pengguna/{user}',            [$S, 'aturPeran'])->whereNumber('user')->name('pengguna.peran');

        Route::post('data/{modul}',              [$S, 'simpan'])->whereIn('modul', $kunci)->name('simpan');
        Route::put('data/{modul}/{id}',          [$S, 'perbarui'])->whereIn('modul', $kunci)->whereNumber('id')->name('perbarui');
        Route::delete('data/{modul}/{id}',       [$S, 'hapus'])->whereIn('modul', $kunci)->whereNumber('id')->name('hapus');
        Route::get('data/{modul}/csv',           [$S, 'csv'])->whereIn('modul', $kunci)->name('csv');

        foreach (\App\Support\Statistik\Katalog::semua() as $k => $m) {
            Route::get($m['slug'], [$S, 'daftar'])->defaults('modul', $k)->name($k);
        }
    });

    /* ================= MOHIS — Mining Occupational Health Intelligence System =================
       Kesehatan kerja tambang: MCU dengan nilai mentah dan baku, skor
       terversi (RAHMA 3×3, CKD-EPI 2021, FIB-4, STOP-BANG, ESS,
       spirometri, audiometri STS), antrean tindak lanjut ber-SLA,
       kelayakan kerja bertanda tangan dokter, PAK tujuh langkah,
       surveilans pajanan, dan jejak audit berantai hash. Setiap aksi
       memeriksa hak MOHIS-nya sendiri; penolakan tercatat di jejak. */
    Route::prefix('mohis')->name('mohis.')->group(function () {
        $M = \App\Http\Controllers\Mohis\MohisController::class;
        $K = \App\Http\Controllers\Mohis\KlinisController::class;
        $L = \App\Http\Controllers\Mohis\KelayakanController::class;
        $P = \App\Http\Controllers\Mohis\PakController::class;
        $S = \App\Http\Controllers\Mohis\SurveilansController::class;
        $I = \App\Http\Controllers\Mohis\ImporController::class;
        $kunci = \App\Support\Mohis\Katalog::kunci();

        Route::get('/',                                [$M, 'index'])->name('index');
        Route::get('kohort',                           [$M, 'kohort'])->name('kohort');
        Route::get('kalkulator',                       [$M, 'kalkulator'])->name('kalkulator');
        Route::get('pengaturan',                       [$M, 'pengaturan'])->name('pengaturan');
        Route::put('pengaturan',                       [$M, 'simpanPengaturan'])->name('pengaturan.simpan');
        Route::get('jejak',                            [$M, 'jejak'])->name('jejak');

        Route::get('antrean',                          [$K, 'antrean'])->name('antrean');
        Route::put('antrean/{id}',                     [$K, 'ubahTugas'])->whereNumber('id')->name('antrean.ubah');
        Route::get('pekerja/{id}',                     [$K, 'profil'])->whereNumber('id')->name('profil');
        Route::get('pemeriksaan/baru',                 [$K, 'formPeriksa'])->name('periksa');
        Route::post('pemeriksaan',                     [$K, 'simpanPeriksa'])->name('periksa.simpan');
        Route::post('pemeriksaan/{id}/hitung',         [$K, 'hitungUlang'])->whereNumber('id')->name('periksa.hitung');
        Route::post('pemeriksaan/{id}/observasi',      [$K, 'tambahObservasi'])->whereNumber('id')->name('periksa.observasi');
        Route::post('observasi/{id}/koreksi',          [$K, 'koreksi'])->whereNumber('id')->name('observasi.koreksi');

        Route::get('kelayakan',                        [$L, 'index'])->name('kelayakan');
        Route::post('kelayakan',                       [$L, 'tandaTangan'])->name('kelayakan.simpan');
        Route::post('kelayakan/{id}/amandemen',        [$L, 'amandemen'])->whereNumber('id')->name('kelayakan.amandemen');
        Route::post('kelayakan/{id}/sinkron',          [$L, 'sinkron'])->whereNumber('id')->name('kelayakan.sinkron');

        Route::get('pak',                              [$P, 'index'])->name('pak');
        Route::post('pak',                             [$P, 'buat'])->name('pak.simpan');
        Route::get('pak/{id}',                         [$P, 'lihat'])->whereNumber('id')->name('pak.lihat');
        Route::put('pak/{id}',                         [$P, 'ubah'])->whereNumber('id')->name('pak.ubah');
        Route::post('pak/{id}/tetapkan',               [$P, 'tetapkan'])->whereNumber('id')->name('pak.tetapkan');
        Route::post('pak/{id}/buka',                   [$P, 'bukaKembali'])->whereNumber('id')->name('pak.buka');
        Route::post('pak/{id}/sinkron',                [$P, 'sinkron'])->whereNumber('id')->name('pak.sinkron');

        Route::get('surveilans',                       [$S, 'index'])->name('surveilans');

        Route::get('impor',                            [$I, 'index'])->name('impor');
        Route::post('impor',                           [$I, 'unggah'])->name('impor.unggah');
        Route::get('impor/templat',                    [$I, 'templat'])->name('impor.templat');
        Route::post('impor/{id}/terapkan',             [$I, 'terapkan'])->whereNumber('id')->name('impor.terapkan');
        Route::post('impor/{id}/batal',                [$I, 'batal'])->whereNumber('id')->name('impor.batal');

        Route::get('log',                              [$M, 'log'])->name('log');
        Route::get('pengguna',                         [$M, 'pengguna'])->name('pengguna');
        Route::put('pengguna/{user}',                  [$M, 'aturPeran'])->whereNumber('user')->name('pengguna.peran');

        Route::post('data/{modul}',                    [$M, 'simpan'])->whereIn('modul', $kunci)->name('simpan');
        Route::put('data/{modul}/{id}',                [$M, 'perbarui'])->whereIn('modul', $kunci)->whereNumber('id')->name('perbarui');
        Route::delete('data/{modul}/{id}',             [$M, 'hapus'])->whereIn('modul', $kunci)->whereNumber('id')->name('hapus');
        Route::get('data/{modul}/csv',                 [$M, 'csv'])->whereIn('modul', $kunci)->name('csv');

        foreach (\App\Support\Mohis\Katalog::semua() as $k => $m) {
            Route::get($m['slug'], [$M, 'daftar'])->defaults('modul', $k)->name($k);
        }
    });

    /* ================= Carbon Management ================= */
    Route::prefix('karbon')->name('karbon.')->group(function () {
        Route::get('/',            [KarbonDasbor::class, 'index'])->name('index');

        // Inventarisasi GRK: Scope 1, 2, 3, batas organisasi, tahun dasar.
        Route::get('inventaris', [EnergiGrk::class, 'index'])->name('grk');
        Route::get('batas', [EnergiGrk::class, 'batas'])->name('batas');
        Route::post('batas', [EnergiGrk::class, 'simpanBatas'])->name('batas.simpan');
        Route::post('batas/{batas}/setujui', [EnergiGrk::class, 'setujuiBatas'])->name('batas.setujui');
        Route::post('tahun-dasar', [EnergiGrk::class, 'simpanDasar'])->name('dasar');
        Route::get('scope3', [EnergiGrk::class, 'scope3'])->name('s3');
        Route::post('scope3', [EnergiGrk::class, 'simpanScope3'])->name('s3.simpan');
        Route::post('scope3/{scope3}/verifikasi', [EnergiGrk::class, 'verifikasiScope3'])->name('s3.verifikasi');
        Route::delete('scope3/{scope3}', [EnergiGrk::class, 'hapusScope3'])->middleware('can:energi.kelola')->name('s3.hapus');
        Route::get('mitigasi', [EnergiGrk::class, 'mitigasi'])->name('mitigasi');
        Route::post('mitigasi', [EnergiGrk::class, 'simpanMitigasi'])->name('mitigasi.simpan');
        Route::put('mitigasi/{mitigasi}', [EnergiGrk::class, 'ubahMitigasi'])->name('mitigasi.ubah');

        // Registri faktor emisi & konversi berversi — dipakai bersama modul Energi.
        Route::get('faktor', [EnergiFaktor::class, 'index'])->name('faktor.index');
        Route::get('faktor/uji-dampak', [EnergiFaktor::class, 'ujiDampak'])->name('faktor.uji');
        Route::post('faktor', [EnergiFaktor::class, 'simpan'])->name('faktor.simpan');
        Route::put('faktor/{faktor}', [EnergiFaktor::class, 'ubah'])->name('faktor.ubah');
        Route::post('faktor/{faktor}/setujui', [EnergiFaktor::class, 'setujui'])->name('faktor.setujui');
        Route::post('faktor/{faktor}/tarik', [EnergiFaktor::class, 'tarik'])->name('faktor.tarik');
        Route::post('faktor/{faktor}/cocokkan', [EnergiFaktor::class, 'cocokkan'])->name('faktor.cocokkan');
    });

    /* ============ Pengelolaan Air & Penirisan ============
       Pompanya memakai registri Keselamatan Operasi; yang didaftarkan
       di sini adalah kolam beserta daerah tangkapan airnya. */
    Route::prefix('penirisan')->name('air.')->group(function () {
        Route::get('/',        [WaterController::class, 'index'])->name('index');
        Route::get('catatan',  [WaterController::class, 'catatan'])->name('catatan');
        Route::get('kolam',    [WaterController::class, 'kolam'])->name('kolam');
        Route::get('cetak',    [WaterController::class, 'cetak'])->name('cetak');

        Route::post('kolam',            [WaterController::class, 'simpanKolam'])->name('kolam.simpan');
        Route::delete('kolam/{sump}',   [WaterController::class, 'hapusKolam'])->middleware('can:admin')->name('kolam.hapus');
        Route::post('kolam/{sump}/pompa', [WaterController::class, 'simpanPompa'])->name('pompa.simpan');
        Route::put('pompa/{pompa}',     [WaterController::class, 'ubahPompa'])->name('pompa.ubah');

        Route::post('catatan',              [WaterController::class, 'simpanCatatan'])->name('catatan.simpan');
        Route::delete('catatan/{catatan}',  [WaterController::class, 'hapusCatatan'])->middleware('can:admin')->name('catatan.hapus');
        Route::post('catatan/{catatan}/ajukan',  [WaterController::class, 'ajukan'])->name('ajukan');
        Route::post('catatan/{catatan}/setujui', [WaterController::class, 'setujui'])->name('setujui');
        Route::post('catatan/{catatan}/tolak',   [WaterController::class, 'tolak'])->name('tolak');

        Route::post('tindak',         [WaterController::class, 'simpanTindakLanjut'])->name('tindak.simpan');
        Route::put('tindak/{tindak}', [WaterController::class, 'ubahTindakLanjut'])->name('tindak.ubah');

        /* Penaatan air limbah (Update 84): titik penaatan, baku mutu per titik,
           pelampauan, laporan triwulan (Kepmen LH 113/2003), papan status. */
        Route::get('limbah',                         [\App\Http\Controllers\AirLimbahController::class, 'index'])->name('limbah');
        Route::get('limbah/laporan',                 [\App\Http\Controllers\AirLimbahController::class, 'laporan'])->name('limbah.laporan');
        Route::get('limbah/cetak',                   [\App\Http\Controllers\AirLimbahController::class, 'cetak'])->name('limbah.cetak');
        Route::post('limbah',                        [\App\Http\Controllers\AirLimbahController::class, 'simpanTitik'])->name('limbah.simpan');
        Route::put('limbah/{penaatan}',              [\App\Http\Controllers\AirLimbahController::class, 'ubahTitik'])->whereNumber('penaatan')->name('limbah.ubah');
        Route::post('limbah/{penaatan}/baku',        [\App\Http\Controllers\AirLimbahController::class, 'simpanBaku'])->whereNumber('penaatan')->name('limbah.baku.simpan');
        Route::post('limbah/{penaatan}/baku-kepmen', [\App\Http\Controllers\AirLimbahController::class, 'bakuKepmen'])->whereNumber('penaatan')->name('limbah.baku.kepmen');
        Route::delete('limbah/baku/{baku}',          [\App\Http\Controllers\AirLimbahController::class, 'hapusBaku'])->whereNumber('baku')->name('limbah.baku.hapus');
        Route::post('limbah/pelampauan',             [\App\Http\Controllers\AirLimbahController::class, 'simpanPelampauan'])->name('limbah.pelampauan.simpan');
        Route::put('limbah/pelampauan/{pelampauan}', [\App\Http\Controllers\AirLimbahController::class, 'ubahPelampauan'])->whereNumber('pelampauan')->name('limbah.pelampauan.ubah');
        Route::post('limbah/laporan',                [\App\Http\Controllers\AirLimbahController::class, 'simpanLaporan'])->name('limbah.laporan.simpan');

        Route::get('papan',            [\App\Http\Controllers\AirPapanController::class, 'index'])->name('papan');
        Route::post('papan',           [\App\Http\Controllers\AirPapanController::class, 'simpan'])->name('papan.simpan');
        Route::put('papan/{papan}',    [\App\Http\Controllers\AirPapanController::class, 'ubah'])->whereNumber('papan')->name('papan.ubah');
        Route::delete('papan/{papan}', [\App\Http\Controllers\AirPapanController::class, 'hapus'])->whereNumber('papan')->name('papan.hapus');
    });

    /* ============ Pengelolaan Lingkungan & Reklamasi ============
       Tahapan petak berpindah hanya lewat laporan kemajuan yang
       disetujui; baku mutunya berupa data, bukan tetapan di dalam kode. */
    Route::prefix('lingkungan')->name('lingkungan.')->group(function () {
        Route::get('/',           [EnvironmentController::class, 'index'])->name('index');
        Route::get('lahan',       [EnvironmentController::class, 'lahan'])->name('lahan');
        Route::get('pemantauan',  [EnvironmentController::class, 'pemantauan'])->name('pemantauan');
        Route::get('baku-mutu',   [EnvironmentController::class, 'baku'])->name('baku');
        Route::get('cetak',       [EnvironmentController::class, 'cetak'])->name('cetak');

        Route::post('area',          [EnvironmentController::class, 'simpanArea'])->name('area.simpan');
        Route::put('area/{area}',    [EnvironmentController::class, 'ubahArea'])->name('area.ubah');
        Route::delete('area/{area}', [EnvironmentController::class, 'hapusArea'])->middleware('can:admin')->name('area.hapus');

        Route::post('kemajuan',              [EnvironmentController::class, 'simpanKemajuan'])->name('kemajuan.simpan');
        Route::delete('kemajuan/{kemajuan}', [EnvironmentController::class, 'hapusKemajuan'])->middleware('can:admin')->name('kemajuan.hapus');
        Route::post('kemajuan/{kemajuan}/ajukan',  [EnvironmentController::class, 'ajukanKemajuan'])->name('kemajuan.ajukan');
        Route::post('kemajuan/{kemajuan}/setujui', [EnvironmentController::class, 'setujuiKemajuan'])->name('kemajuan.setujui');
        Route::post('kemajuan/{kemajuan}/tolak',   [EnvironmentController::class, 'tolakKemajuan'])->name('kemajuan.tolak');

        Route::post('baku-mutu',               [EnvironmentController::class, 'simpanParameter'])->name('parameter.simpan');
        Route::delete('baku-mutu/{parameter}', [EnvironmentController::class, 'hapusParameter'])->middleware('can:admin')->name('parameter.hapus');

        Route::post('pantau',            [EnvironmentController::class, 'simpanPantau'])->name('pantau.simpan');
        Route::delete('pantau/{pantau}', [EnvironmentController::class, 'hapusPantau'])->middleware('can:admin')->name('pantau.hapus');
        Route::post('pantau/{pantau}/ajukan',  [EnvironmentController::class, 'ajukanPantau'])->name('pantau.ajukan');
        Route::post('pantau/{pantau}/setujui', [EnvironmentController::class, 'setujuiPantau'])->name('pantau.setujui');
        Route::post('pantau/{pantau}/tolak',   [EnvironmentController::class, 'tolakPantau'])->name('pantau.tolak');

        Route::post('tindak',         [EnvironmentController::class, 'simpanTindakLanjut'])->name('tindak.simpan');
        Route::put('tindak/{tindak}', [EnvironmentController::class, 'ubahTindakLanjut'])->name('tindak.ubah');

        /* Limbah B3 (Update 82): logbook TPS dengan batas simpan Permen LHK
           6/2021 Pasal 79, penyerahan bermanifes kepada pihak berizin,
           inspeksi TPS, dan neraca semester Pasal 80. */
        Route::get('limbah', [LimbahController::class, 'index'])->name('limbah');
        Route::prefix('limbah')->name('limbah.')->group(function () {
            Route::get('logbook',                    [LimbahController::class, 'logbook'])->name('logbook');
            Route::get('logbook/cetak',              [LimbahController::class, 'cetakLogbook'])->name('logbook.cetak');
            Route::post('masuk',                     [LimbahController::class, 'simpanMasuk'])->name('masuk.simpan');
            Route::post('masuk/{masuk}/label',       [LimbahController::class, 'labelMasuk'])->whereNumber('masuk')->name('masuk.label');
            Route::post('masuk/{masuk}/batal',       [LimbahController::class, 'batalMasuk'])->whereNumber('masuk')->name('masuk.batal');
            Route::post('keluar',                    [LimbahController::class, 'simpanKeluar'])->name('keluar.simpan');
            Route::post('keluar/{keluar}/manifes',   [LimbahController::class, 'manifes'])->whereNumber('keluar')->name('keluar.manifes');
            Route::post('keluar/{keluar}/batal',     [LimbahController::class, 'batalKeluar'])->whereNumber('keluar')->name('keluar.batal');

            Route::get('tps',                        [LimbahPantauController::class, 'tps'])->name('tps');
            Route::post('tps/{tps}/inspeksi',        [LimbahPantauController::class, 'simpanInspeksi'])->whereNumber('tps')->name('tps.inspeksi');
            Route::get('neraca',                     [LimbahPantauController::class, 'neraca'])->name('neraca');
            Route::get('neraca/cetak',               [LimbahPantauController::class, 'cetakNeraca'])->name('neraca.cetak');
            Route::post('neraca/laporan',            [LimbahPantauController::class, 'simpanLaporan'])->name('neraca.laporan');

            Route::get('daftar',                     [LimbahDaftarController::class, 'index'])->name('daftar');
            Route::post('jenis',                     [LimbahDaftarController::class, 'simpanJenis'])->name('jenis.simpan');
            Route::put('jenis/{jenis}',              [LimbahDaftarController::class, 'ubahJenis'])->whereNumber('jenis')->name('jenis.ubah');
            Route::post('tps',                       [LimbahDaftarController::class, 'simpanTps'])->name('tps.simpan');
            Route::put('tps/{tps}',                  [LimbahDaftarController::class, 'ubahTps'])->whereNumber('tps')->name('tps.ubah');
            Route::post('pihak',                     [LimbahDaftarController::class, 'simpanPihak'])->name('pihak.simpan');
            Route::put('pihak/{pihak}',              [LimbahDaftarController::class, 'ubahPihak'])->whereNumber('pihak')->name('pihak.ubah');
        });

        /* RKL-RPL (Update 83): dokumen persetujuan lingkungan, matriks
           RKL-RPL, realisasi per semester, dan laporan pelaksanaan enam
           bulanan (PP 22/2021 Pasal 49 dan 63); titik dan jadwal pemantauan
           dengan cakupan per slot. */
        Route::get('rkl', [RklRplController::class, 'index'])->name('rkl');
        Route::prefix('rkl')->name('rkl.')->group(function () {
            Route::get('cetak',                          [RklRplController::class, 'cetak'])->name('cetak');
            Route::post('dokumen',                       [RklRplController::class, 'simpanDokumen'])->name('dokumen.simpan');
            Route::put('dokumen/{dokumen}',              [RklRplController::class, 'ubahDokumen'])->whereNumber('dokumen')->name('dokumen.ubah');
            Route::post('komitmen',                      [RklRplController::class, 'simpanKomitmen'])->name('komitmen.simpan');
            Route::put('komitmen/{komitmen}',            [RklRplController::class, 'ubahKomitmen'])->whereNumber('komitmen')->name('komitmen.ubah');
            Route::post('komitmen/{komitmen}/realisasi', [RklRplController::class, 'simpanRealisasi'])->whereNumber('komitmen')->name('realisasi.simpan');
            Route::post('laporan',                       [RklRplController::class, 'simpanLaporan'])->name('laporan.simpan');
        });
        Route::get('titik', [TitikPantauController::class, 'index'])->name('titik');
        Route::prefix('titik')->name('titik.')->group(function () {
            Route::post('/',               [TitikPantauController::class, 'simpanTitik'])->name('simpan');
            Route::put('{titik}',          [TitikPantauController::class, 'ubahTitik'])->whereNumber('titik')->name('ubah');
            Route::post('{titik}/jadwal',  [TitikPantauController::class, 'simpanJadwal'])->whereNumber('titik')->name('jadwal.simpan');
        });
    });

    /* ============ Pengeboran & Peledakan ============
       Satu-satunya alur yang persetujuannya mendahului pekerjaannya:
       rencana yang disetujui berarti boleh diledakkan, dan hasil hanya
       dapat dicatat pada rencana yang izinnya sudah keluar. */
    Route::prefix('peledakan')->name('peledakan.')->group(function () {
        Route::get('/',        [BlastingController::class, 'index'])->name('index');
        Route::get('rencana',  [BlastingController::class, 'rencana'])->name('rencana');
        Route::get('titik',    [BlastingController::class, 'titik'])->name('titik');
        Route::get('getaran',  [BlastingController::class, 'getaran'])->name('getaran');
        Route::get('cetak',    [BlastingController::class, 'cetak'])->name('cetak');

        /* Update 70 — juru ledak (KIM) dan gudang bahan peledak. */
        Route::get('juru',             [BlastingGudangController::class, 'juru'])->name('juru');
        Route::post('juru',            [BlastingGudangController::class, 'simpanJuru'])->name('juru.simpan');
        Route::put('juru/{juru}',      [BlastingGudangController::class, 'ubahJuru'])->whereNumber('juru')->name('juru.ubah');
        Route::delete('juru/{juru}',   [BlastingGudangController::class, 'hapusJuru'])->whereNumber('juru')->name('juru.hapus');
        Route::get('gudang',           [BlastingGudangController::class, 'gudang'])->name('gudang');
        Route::post('gudang',          [BlastingGudangController::class, 'simpanGudang'])->name('gudang.simpan');
        Route::put('gudang/{gudang}',  [BlastingGudangController::class, 'ubahGudang'])->whereNumber('gudang')->name('gudang.ubah');
        Route::post('barang',          [BlastingGudangController::class, 'simpanBarang'])->name('barang.simpan');
        Route::post('mutasi',          [BlastingGudangController::class, 'simpanMutasi'])->name('mutasi.simpan');
        Route::delete('mutasi/{mutasi}', [BlastingGudangController::class, 'hapusMutasi'])->whereNumber('mutasi')->name('mutasi.hapus');
        Route::post('opname',          [BlastingGudangController::class, 'simpanOpname'])->name('opname.simpan');

        /* Update 71 — pengamanan hari peledakan dan misfire. */
        Route::get('hari',                               [BlastingHariController::class, 'hari'])->name('hari');
        Route::post('rencana/{rencana}/pengamanan',      [BlastingHariController::class, 'simpanPengamanan'])->name('pengamanan.simpan');
        Route::post('pengamanan/{pengamanan}/pos',       [BlastingHariController::class, 'simpanPos'])->name('pos.simpan');
        Route::post('pos/{pos}/siap',                    [BlastingHariController::class, 'siapPos'])->name('pos.siap');
        Route::delete('pos/{pos}',                       [BlastingHariController::class, 'hapusPos'])->name('pos.hapus');
        Route::post('pengamanan/{pengamanan}/langkah',   [BlastingHariController::class, 'langkah'])->name('pengamanan.langkah');
        Route::post('rencana/{rencana}/misfire',         [BlastingHariController::class, 'simpanMisfire'])->name('misfire.simpan');
        Route::post('misfire/{misfire}/tangani',         [BlastingHariController::class, 'tanganiMisfire'])->name('misfire.tangani');

        Route::post('titik',           [BlastingController::class, 'simpanTitik'])->name('titik.simpan');
        Route::delete('titik/{titik}', [BlastingController::class, 'hapusTitik'])->middleware('can:admin')->name('titik.hapus');

        Route::post('rencana',             [BlastingController::class, 'simpanRencana'])->name('rencana.simpan');
        Route::delete('rencana/{rencana}', [BlastingController::class, 'hapusRencana'])->middleware('can:admin')->name('rencana.hapus');
        Route::post('rencana/{rencana}/ajukan',  [BlastingController::class, 'ajukanRencana'])->name('rencana.ajukan');
        Route::post('rencana/{rencana}/setujui', [BlastingController::class, 'setujuiRencana'])->name('rencana.setujui');
        Route::post('rencana/{rencana}/tolak',   [BlastingController::class, 'tolakRencana'])->name('rencana.tolak');

        Route::post('rencana/{rencana}/hasil', [BlastingController::class, 'simpanHasil'])->name('hasil.simpan');
        Route::post('hasil/{hasil}/ajukan',    [BlastingController::class, 'ajukanHasil'])->name('hasil.ajukan');
        Route::post('hasil/{hasil}/setujui',   [BlastingController::class, 'setujuiHasil'])->name('hasil.setujui');
        Route::post('hasil/{hasil}/tolak',     [BlastingController::class, 'tolakHasil'])->name('hasil.tolak');

        Route::post('rencana/{rencana}/ukur', [BlastingController::class, 'simpanUkur'])->name('ukur.simpan');
        Route::delete('ukur/{ukur}',          [BlastingController::class, 'hapusUkur'])->middleware('can:admin')->name('ukur.hapus');

        Route::post('tindak',         [BlastingController::class, 'simpanTindakLanjut'])->name('tindak.simpan');
        Route::put('tindak/{tindak}', [BlastingController::class, 'ubahTindakLanjut'])->name('tindak.ubah');
    });

    /* ============ Dispatch & Pengangkutan ============
       Mencatat bagaimana tonase terangkut, bukan berapa — tonase di sini
       adalah bagian dari tonase pit pada Mine Operations, bukan
       tambahannya. Penimbangan sengaja berdiri di luar alur tinjauan:
       ia pembacaan alat, bukan pendapat. */
    Route::prefix('angkutan')->name('angkutan.')->group(function () {
        Route::get('/',       [DispatchController::class, 'index'])->name('index');
        Route::get('regu',    [DispatchController::class, 'regu'])->name('regu');
        Route::get('armada',  [DispatchController::class, 'armada'])->name('armada');
        Route::get('muatan',  [DispatchController::class, 'muatan'])->name('muatan');
        Route::get('cetak',   [DispatchController::class, 'cetak'])->name('cetak');

        Route::post('armada',         [DispatchController::class, 'simpanAlat'])->name('alat.simpan');
        Route::delete('armada/{alat}', [DispatchController::class, 'hapusAlat'])->middleware('can:admin')->name('alat.hapus');

        Route::post('regu',           [DispatchController::class, 'simpanRegu'])->name('regu.simpan');
        Route::delete('regu/{regu}',  [DispatchController::class, 'hapusRegu'])->middleware('can:admin')->name('regu.hapus');
        Route::post('regu/{regu}/ajukan',  [DispatchController::class, 'ajukan'])->name('ajukan');
        Route::post('regu/{regu}/setujui', [DispatchController::class, 'setujui'])->name('setujui');
        Route::post('regu/{regu}/tolak',   [DispatchController::class, 'tolak'])->name('tolak');

        Route::post('regu/{regu}/muatan',  [DispatchController::class, 'simpanMuatan'])->name('muatan.simpan');
        Route::delete('muatan/{muatan}',   [DispatchController::class, 'hapusMuatan'])->middleware('can:admin')->name('muatan.hapus');

        Route::post('tindak',         [DispatchController::class, 'simpanTindakLanjut'])->name('tindak.simpan');
        Route::put('tindak/{tindak}', [DispatchController::class, 'ubahTindakLanjut'])->name('tindak.ubah');

        /* Kesiapan kerja operator dan kejadian kelelahan (Update 76). */
        Route::get('kesiapan',               [AngkutKelelahanController::class, 'index'])->name('kesiapan');
        Route::post('kesiapan',              [AngkutKelelahanController::class, 'simpanKesiapan'])->name('kesiapan.simpan');
        Route::delete('kesiapan/{kesiapan}', [AngkutKelelahanController::class, 'hapusKesiapan'])->middleware('can:admin')->name('kesiapan.hapus');
        Route::post('lelah',                 [AngkutKelelahanController::class, 'simpanLelah'])->name('lelah.simpan');
        Route::delete('lelah/{lelah}',       [AngkutKelelahanController::class, 'hapusLelah'])->middleware('can:admin')->name('lelah.hapus');

        /* Jalan tambang: register, syarat geometri, status, inspeksi (Update 77). */
        Route::get('jalan',                  [AngkutJalanController::class, 'index'])->name('jalan');
        Route::post('jalan',                 [AngkutJalanController::class, 'simpan'])->name('jalan.simpan');
        Route::put('jalan/{jalan}',          [AngkutJalanController::class, 'ubah'])->name('jalan.ubah');
        Route::delete('jalan/{jalan}',       [AngkutJalanController::class, 'hapus'])->middleware('can:admin')->name('jalan.hapus');
        Route::post('jalan/{jalan}/status',  [AngkutJalanController::class, 'ubahStatus'])->name('jalan.status');
        Route::get('inspeksi-jalan',         [AngkutJalanController::class, 'inspeksi'])->name('jalan.inspeksi');
        Route::post('inspeksi-jalan',        [AngkutJalanController::class, 'simpanInspeksi'])->name('jalan.inspeksi.simpan');

        /* Lalu lintas tambang: survei kecepatan, pelanggaran, papan status jalan (Update 78). */
        Route::get('kecepatan',                [AngkutLaluLintasController::class, 'kecepatan'])->name('kecepatan');
        Route::post('kecepatan',               [AngkutLaluLintasController::class, 'simpanSurvei'])->name('kecepatan.simpan');
        Route::delete('kecepatan/{survei}',    [AngkutLaluLintasController::class, 'hapusSurvei'])->middleware('can:admin')->whereNumber('survei')->name('kecepatan.hapus');
        Route::get('pelanggaran',              [AngkutLaluLintasController::class, 'pelanggaran'])->name('pelanggaran');
        Route::post('pelanggaran',             [AngkutLaluLintasController::class, 'simpanPelanggaran'])->name('pelanggaran.simpan');
        Route::delete('pelanggaran/{pelanggaran}', [AngkutLaluLintasController::class, 'hapusPelanggaran'])->middleware('can:admin')->whereNumber('pelanggaran')->name('pelanggaran.hapus');
        Route::post('pelanggaran/{pelanggaran}/miners', [AngkutLaluLintasController::class, 'ajukanMiners'])->whereNumber('pelanggaran')->name('pelanggaran.miners');
        Route::get('papan',                    [AngkutLaluLintasController::class, 'papan'])->name('papan');
        Route::post('papan',                   [AngkutLaluLintasController::class, 'simpanPapan'])->name('papan.simpan');
        Route::put('papan/{papan}',            [AngkutLaluLintasController::class, 'ubahPapan'])->whereNumber('papan')->name('papan.ubah');
        Route::delete('papan/{papan}',         [AngkutLaluLintasController::class, 'hapusPapan'])->whereNumber('papan')->name('papan.hapus');
    });

    /* ============ Pengendalian Biaya Operasi ============
       Akuntansi manajemen untuk mengendalikan operasi, bukan pembukuan.
       Denominator produksinya diambil dari Mine Operations yang sudah
       disetujui — tonase tidak pernah diketik ulang di sini. */
    Route::prefix('biaya')->name('biaya.')->group(function () {
        Route::get('/',          [CostController::class, 'index'])->name('index');
        Route::get('realisasi',  [CostController::class, 'realisasi'])->name('realisasi');
        Route::get('anggaran',   [CostController::class, 'anggaran'])->name('anggaran');
        Route::get('bagan-akun', [CostController::class, 'akun'])->name('akun');
        Route::get('cetak',      [CostController::class, 'cetak'])->name('cetak');

        Route::post('bagan-akun',        [CostController::class, 'simpanAkun'])->name('akun.simpan');
        Route::delete('bagan-akun/{akun}', [CostController::class, 'hapusAkun'])->middleware('can:admin')->name('akun.hapus');

        Route::post('anggaran',              [CostController::class, 'simpanAnggaran'])->name('anggaran.simpan');
        Route::delete('anggaran/{anggaran}', [CostController::class, 'hapusAnggaran'])->middleware('can:admin')->name('anggaran.hapus');

        Route::post('realisasi',               [CostController::class, 'simpanRealisasi'])->name('realisasi.simpan');
        Route::delete('realisasi/{realisasi}', [CostController::class, 'hapusRealisasi'])->middleware('can:admin')->name('realisasi.hapus');
        Route::post('realisasi/{realisasi}/ajukan',  [CostController::class, 'ajukan'])->name('ajukan');
        Route::post('realisasi/{realisasi}/setujui', [CostController::class, 'setujui'])->name('setujui');
        Route::post('realisasi/{realisasi}/tolak',   [CostController::class, 'tolak'])->name('tolak');

        Route::post('tindak',         [CostController::class, 'simpanTindakLanjut'])->name('tindak.simpan');
        Route::put('tindak/{tindak}', [CostController::class, 'ubahTindakLanjut'])->name('tindak.ubah');
    });

    /* ============ Izin Kerja Aman ============
       Persetujuan di sini ADALAH izinnya, dan izinnya kedaluwarsa.
       Syarat wajib yang belum terpenuhi serta uji gas yang basi
       MENGHALANGI penerbitan, bukan sekadar memperingatkan. */
    Route::prefix('izin-kerja')->name('izin.')->group(function () {
        Route::get('/',        [PermitController::class, 'index'])->name('index');
        Route::get('daftar',   [PermitController::class, 'daftar'])->name('daftar');
        Route::get('syarat',   [PermitController::class, 'syarat'])->name('syarat');
        Route::get('ambang-gas', [PermitController::class, 'ambang'])->name('ambang');
        Route::get('cetak',    [PermitController::class, 'cetak'])->name('cetak');

        Route::post('syarat',            [PermitController::class, 'simpanSyarat'])->name('syarat.simpan');
        Route::delete('syarat/{syarat}', [PermitController::class, 'hapusSyarat'])->middleware('can:admin')->name('syarat.hapus');

        Route::post('ambang-gas',            [PermitController::class, 'simpanAmbang'])->name('ambang.simpan');
        Route::delete('ambang-gas/{ambang}', [PermitController::class, 'hapusAmbang'])->middleware('can:admin')->name('ambang.hapus');

        Route::post('/',           [PermitController::class, 'simpanIzin'])->name('simpan');
        Route::delete('{izin}',    [PermitController::class, 'hapusIzin'])->middleware('can:admin')->name('hapus');
        Route::post('{izin}/ajukan',    [PermitController::class, 'ajukan'])->name('ajukan');
        Route::post('{izin}/terbitkan', [PermitController::class, 'terbitkan'])->name('terbitkan');
        Route::post('{izin}/tolak',     [PermitController::class, 'tolak'])->name('tolak');
        Route::post('{izin}/tutup',     [PermitController::class, 'tutup'])->name('tutup');

        Route::put('periksa/{periksa}', [PermitController::class, 'ubahPeriksa'])->name('periksa.ubah');
        Route::post('{izin}/gas',       [PermitController::class, 'simpanGas'])->name('gas.simpan');
        Route::delete('gas/{gas}',      [PermitController::class, 'hapusGas'])->middleware('can:admin')->name('gas.hapus');

        Route::post('tindak',         [PermitController::class, 'simpanTindakLanjut'])->name('tindak.simpan');
        Route::put('tindak/{tindak}', [PermitController::class, 'ubahTindakLanjut'])->name('tindak.ubah');

        /* Update 67 — isolasi energi (LOTO), pekerja di bawah izin, penerbit berwenang. */
        Route::get('isolasi',   [PermitDetailController::class, 'isolasi'])->name('isolasi');
        Route::get('penerbit',  [PermitDetailController::class, 'penerbit'])->name('penerbit');
        Route::post('penerbit', [PermitDetailController::class, 'simpanPenerbit'])->name('penerbit.simpan');
        Route::delete('penerbit/{penerbit}', [PermitDetailController::class, 'hapusPenerbit'])->name('penerbit.hapus');

        Route::get('{izin}', [PermitDetailController::class, 'detail'])->whereNumber('izin')->name('detail');
        Route::put('{izin}/keselamatan', [PermitDetailController::class, 'simpanKeselamatan'])->name('keselamatan');

        Route::post('{izin}/isolasi',              [PermitDetailController::class, 'simpanIsolasi'])->name('isolasi.simpan');
        Route::post('isolasi/{isolasi}/pasang',     [PermitDetailController::class, 'pasangIsolasi'])->name('isolasi.pasang');
        Route::post('isolasi/{isolasi}/verifikasi', [PermitDetailController::class, 'verifikasiIsolasi'])->name('isolasi.verifikasi');
        Route::post('isolasi/{isolasi}/lepas',      [PermitDetailController::class, 'lepasIsolasi'])->name('isolasi.lepas');
        Route::delete('isolasi/{isolasi}',          [PermitDetailController::class, 'hapusIsolasi'])->name('isolasi.hapus');

        Route::post('{izin}/pekerja',           [PermitDetailController::class, 'masuk'])->name('pekerja.masuk');
        Route::post('pekerja/{pekerja}/keluar', [PermitDetailController::class, 'keluar'])->name('pekerja.keluar');

        /* Update 68 — penangguhan, perpanjangan, serah terima shift, audit lapangan. */
        Route::get('audit', [PermitLanjutController::class, 'audit'])->name('audit');
        Route::post('{izin}/hentikan',   [PermitLanjutController::class, 'hentikan'])->name('hentikan');
        Route::post('jeda/{jeda}/lanjut', [PermitLanjutController::class, 'lanjutkan'])->name('lanjutkan');
        Route::post('{izin}/perpanjangan', [PermitLanjutController::class, 'ajukanPerpanjangan'])->name('perpanjangan.ajukan');
        Route::post('perpanjangan/{perpanjangan}/tinjau', [PermitLanjutController::class, 'tinjauPerpanjangan'])->name('perpanjangan.tinjau');
        Route::post('{izin}/serah-terima', [PermitLanjutController::class, 'serahTerima'])->name('serah-terima');
        Route::post('{izin}/audit',      [PermitLanjutController::class, 'simpanAudit'])->name('audit.simpan');

        /* Update 69 — lembar izin ber-QR dan papan izin aktif. */
        Route::get('{izin}/lembar', [PermitPapanController::class, 'lembar'])->whereNumber('izin')->name('lembar');
        Route::get('papan',          [PermitPapanController::class, 'papan'])->name('papan');
        Route::post('papan',         [PermitPapanController::class, 'simpanPapan'])->name('papan.simpan');
        Route::put('papan/{papan}',  [PermitPapanController::class, 'ubahPapan'])->whereNumber('papan')->name('papan.ubah');
        Route::delete('papan/{papan}', [PermitPapanController::class, 'hapusPapan'])->whereNumber('papan')->name('papan.hapus');
    });

    /* ============ Pemantauan Kestabilan Lereng ============
       Alat bantu keputusan, bukan pengganti penilaian geoteknik oleh
       tenaga kompeten: yang dicatat pengamatan lapangan dan acuan dari
       kajian yang sudah ada, bukan kesimpulan tentang kestabilannya. */
    Route::prefix('geoteknik')->name('geoteknik.')->group(function () {
        Route::get('/',       [GeotechnicalController::class, 'index'])->name('index');
        Route::get('bacaan',  [GeotechnicalController::class, 'bacaan'])->name('bacaan');
        Route::get('lereng',  [GeotechnicalController::class, 'lereng'])->name('lereng');
        Route::get('cetak',   [GeotechnicalController::class, 'cetak'])->name('cetak');

        /* Update 72 — TARP lereng. */
        Route::get('tarp',                          [\App\Http\Controllers\GeoTarpController::class, 'index'])->name('tarp');
        Route::post('tarp/manual',                  [\App\Http\Controllers\GeoTarpController::class, 'manual'])->name('tarp.manual');
        Route::post('tarp/rencana',                 [\App\Http\Controllers\GeoTarpController::class, 'simpanRencana'])->name('tarp.rencana');
        Route::post('tarp/{kejadian}/akui',         [\App\Http\Controllers\GeoTarpController::class, 'akui'])->whereNumber('kejadian')->name('tarp.akui');
        Route::post('tarp/{kejadian}/tindakan',     [\App\Http\Controllers\GeoTarpController::class, 'tindakan'])->whereNumber('kejadian')->name('tarp.tindakan');
        Route::post('tarp/{kejadian}/zona',         [\App\Http\Controllers\GeoTarpController::class, 'zona'])->whereNumber('kejadian')->name('tarp.zona');
        Route::post('tarp/{kejadian}/selesai',      [\App\Http\Controllers\GeoTarpController::class, 'selesai'])->whereNumber('kejadian')->name('tarp.selesai');

        /* Update 74 — inspeksi visual lereng dan papan status lereng. */
        Route::get('inspeksi',          [\App\Http\Controllers\GeoInspeksiController::class, 'index'])->name('inspeksi');
        Route::post('inspeksi',         [\App\Http\Controllers\GeoInspeksiController::class, 'simpan'])->name('inspeksi.simpan');
        Route::get('papan',             [\App\Http\Controllers\GeoInspeksiController::class, 'papan'])->name('papan');
        Route::post('papan',            [\App\Http\Controllers\GeoInspeksiController::class, 'simpanPapan'])->name('papan.simpan');
        Route::put('papan/{papan}',     [\App\Http\Controllers\GeoInspeksiController::class, 'ubahPapan'])->whereNumber('papan')->name('papan.ubah');
        Route::delete('papan/{papan}',  [\App\Http\Controllers\GeoInspeksiController::class, 'hapusPapan'])->whereNumber('papan')->name('papan.hapus');

        Route::post('lereng',           [GeotechnicalController::class, 'simpanLereng'])->name('lereng.simpan');
        Route::put('lereng/{lereng}',   [GeotechnicalController::class, 'ubahLereng'])->name('lereng.ubah');
        Route::delete('lereng/{lereng}', [GeotechnicalController::class, 'hapusLereng'])->middleware('can:admin')->name('lereng.hapus');

        Route::post('lereng/{lereng}/instrumen', [GeotechnicalController::class, 'simpanInstrumen'])->name('instrumen.simpan');
        Route::put('instrumen/{instrumen}',      [GeotechnicalController::class, 'ubahInstrumen'])->name('instrumen.ubah');

        Route::post('bacaan',             [GeotechnicalController::class, 'simpanBacaan'])->name('bacaan.simpan');
        Route::delete('bacaan/{bacaan}',  [GeotechnicalController::class, 'hapusBacaan'])->middleware('can:admin')->name('bacaan.hapus');
        Route::post('bacaan/{bacaan}/ajukan',  [GeotechnicalController::class, 'ajukan'])->name('ajukan');
        Route::post('bacaan/{bacaan}/setujui', [GeotechnicalController::class, 'setujui'])->name('setujui');
        Route::post('bacaan/{bacaan}/tolak',   [GeotechnicalController::class, 'tolak'])->name('tolak');

        Route::post('tindak',         [GeotechnicalController::class, 'simpanTindakLanjut'])->name('tindak.simpan');
        Route::put('tindak/{tindak}', [GeotechnicalController::class, 'ubahTindakLanjut'])->name('tindak.ubah');
    });

    /* ============ Pusat Pemeliharaan & Keandalan ============
       Alatnya memakai registri Keselamatan Operasi; yang ditambahkan di
       sini adalah catatan gangguan dan perbaikannya. */
    Route::prefix('pemeliharaan')->name('maintenance.')->group(function () {
        Route::get('/',       [MaintenanceController::class, 'index'])->name('index');

        /* P2H unit — register unit dan catatan pemeriksaan pra-operasi. */
        Route::get('p2h',          [\App\Http\Controllers\P2hController::class, 'index'])->name('p2h');
        Route::post('p2h',         [\App\Http\Controllers\P2hController::class, 'simpan'])->name('p2h.simpan');
        Route::put('p2h/{unit}',   [\App\Http\Controllers\P2hController::class, 'ubah'])->name('p2h.ubah');
        Route::get('order',   [MaintenanceController::class, 'order'])->name('order');
        Route::get('armada',  [MaintenanceController::class, 'armada'])->name('armada');

        Route::post('order',                 [MaintenanceController::class, 'simpan'])->name('simpan');
        Route::put('order/{order}/status',   [MaintenanceController::class, 'ubahStatus'])->name('status');
        Route::post('order/{order}/part',    [MaintenanceController::class, 'simpanPart'])->name('part');
        Route::delete('order/{order}',       [MaintenanceController::class, 'hapus'])->middleware('can:admin')->name('hapus');

        /* Verifikasi penutupan. Hak diperiksa di dalam model supaya
           aturan "penutup bukan pemverifikasi" berlaku juga bagi
           pemanggil selain rute ini. */
        Route::post('order/{order}/verifikasi',       [MaintenanceController::class, 'verifikasi'])->name('verifikasi');
        Route::post('order/{order}/batal-verifikasi', [MaintenanceController::class, 'batalVerifikasi'])->middleware('can:admin')->name('batalVerifikasi');

        Route::post('tindak',         [MaintenanceController::class, 'simpanTindakLanjut'])->name('tindak.simpan');
        Route::put('tindak/{tindak}', [MaintenanceController::class, 'ubahTindakLanjut'])->name('tindak.ubah');

        Route::get('cetak', [MaintenanceController::class, 'cetak'])->name('cetak');
    });

    /* ================= WEBSITE #8 - Konservasi Minerba ================= */
    Route::prefix('konservasi')->name('konservasi.')->group(function () {
        Route::get('/', [KonservasiController::class, 'index'])->name('index');
        Route::get('data', [KonservasiController::class, 'data'])->name('data');
        Route::get('laporan', [KonservasiController::class, 'laporan'])->name('laporan');
        Route::get('cetak',   [KonservasiController::class, 'cetak'])->name('cetak');

        Route::post('records', [KonservasiController::class, 'simpanRecord'])->name('record.simpan');
        Route::put('records/{record}', [KonservasiController::class, 'ubahRecord'])->name('record.ubah');
        Route::delete('records/{record}', [KonservasiController::class, 'hapusRecord'])->middleware('can:admin')->name('record.hapus');

        /* Alur tinjauan. Hak meninjau diperiksa di dalam model — bukan di
           sini — supaya aturan "pengaju bukan peninjau" berlaku juga bagi
           pemanggil selain rute ini, seperti perintah artisan dan antrean. */
        Route::post('records/{record}/ajukan',  [KonservasiController::class, 'ajukanRecord'])->name('record.ajukan');
        Route::post('records/{record}/setujui', [KonservasiController::class, 'setujuiRecord'])->name('record.setujui');
        Route::post('records/{record}/tolak',   [KonservasiController::class, 'tolakRecord'])->name('record.tolak');

        Route::post('actions', [KonservasiController::class, 'simpanAction'])->name('action.simpan');
        Route::put('actions/{action}', [KonservasiController::class, 'ubahAction'])->name('action.ubah');
        Route::delete('actions/{action}', [KonservasiController::class, 'hapusAction'])->middleware('can:admin')->name('action.hapus');
    });

    /* ================= WEBSITE #9 — Operasi Tambang & peta GIS ================= */
    Route::prefix('operasi-tambang')->name('operasi.')->group(function () {
        Route::get('/', [MineOperationsController::class, 'index'])->name('index');
        Route::get('data', [MineOperationsController::class, 'data'])->name('data');
        Route::get('target', [MineOperationsController::class, 'target'])->name('target');
        Route::get('gis', [MineOperationsController::class, 'gis'])->name('gis');
        Route::get('cetak', [MineOperationsController::class, 'cetak'])->name('cetak');
        Route::post('records', [MineOperationsController::class, 'simpanRecord'])->name('record.simpan');
        Route::delete('records/{record}', [MineOperationsController::class, 'hapusRecord'])->middleware('can:admin')->name('record.hapus');

        Route::post('records/{record}/ajukan',  [MineOperationsController::class, 'ajukanRecord'])->name('record.ajukan');
        Route::post('records/{record}/setujui', [MineOperationsController::class, 'setujuiRecord'])->name('record.setujui');
        Route::post('records/{record}/tolak',   [MineOperationsController::class, 'tolakRecord'])->name('record.tolak');

        /* Tindak lanjut. Tabelnya dipakai bersama seluruh modul; yang
           membedakan hanya saringan 'modul' di dalam controller. */
        Route::post('tindak',            [MineOperationsController::class, 'simpanTindakLanjut'])->name('tindak.simpan');
        Route::put('tindak/{tindak}',    [MineOperationsController::class, 'ubahTindakLanjut'])->name('tindak.ubah');
        Route::delete('tindak/{tindak}', [MineOperationsController::class, 'hapusTindakLanjut'])->middleware('can:admin')->name('tindak.hapus');
        Route::post('targets', [MineOperationsController::class, 'simpanTarget'])->name('target.simpan');
        Route::post('layers', [MineOperationsController::class, 'simpanLayer'])->name('layer.simpan');
        Route::delete('layers/{layer}', [MineOperationsController::class, 'hapusLayer'])->middleware('can:admin')->name('layer.hapus');
    });

    /* ================= Identifikasi & Evaluasi Pemenuhan =================

       Satu modul untuk tiga sumber kewajiban: peraturan perundangan,
       klausul standar ISO, dan dokumen terkendali. Dasbor lebih dulu,
       register kemudian — yang dibuka manajemen bukan "kewajiban apa
       saja yang terdaftar" melainkan "berapa yang sudah dipenuhi", dan
       pertanyaan kedua tidak terjawab oleh daftar. */
    Route::prefix('kepatuhan')->name('kepatuhan.')->group(function () {
        Route::get('/',            [KepatuhanController::class, 'dasbor'])->name('dasbor');
        Route::get('register',     [KepatuhanController::class, 'index'])->name('index');
        Route::get('rekap',        [KepatuhanController::class, 'rekap'])->name('rekap');
        Route::post('rekap',       [KepatuhanController::class, 'simpanRekap'])->name('rekap.simpan');
        Route::get('unggah',       [KepatuhanController::class, 'unggah'])->name('unggah');
        Route::get('pustaka',      [KepatuhanController::class, 'pustaka'])->name('pustaka');
        Route::post('pustaka',     [KepatuhanController::class, 'terbitkanPustaka'])->name('pustaka.terbitkan');
        Route::post('rangkum',     [KepatuhanController::class, 'rangkum'])->name('rangkum');
        Route::post('rangkum/simpan', [KepatuhanController::class, 'simpanRangkuman'])->name('rangkum.simpan');
        /* Analisis AI dipanggil halaman per giliran kecil. Dibatasi per
           menit: tiap permintaan dibayar dengan kunci API pemasangnya. */
        Route::post('rangkum/analisis',  [KepatuhanController::class, 'rangkumAi'])->middleware('throttle:60,1')->name('rangkum.analisis');
        Route::post('rangkum/identitas', [KepatuhanController::class, 'rangkumIdentitas'])->middleware('throttle:10,1')->name('rangkum.identitas');
        Route::post('rangkum/gambar',    [KepatuhanController::class, 'rangkumGambar'])->middleware('throttle:60,1')->name('rangkum.gambar');
        Route::post('rangkum/baca',      [KepatuhanController::class, 'rangkumBaca'])->middleware('throttle:40,1')->name('rangkum.baca');
        Route::get('buat',         [KepatuhanController::class, 'create'])->name('create');
        Route::post('/',           [KepatuhanController::class, 'store'])->name('store');

        /* Unduhan register, DI ATAS rute {kepatuhan}: ditaruh di
           bawahnya, "ekspor" terbaca sebagai nomor subjek dan
           permintaannya berakhir sebagai 404 pada baris yang tidak
           pernah ada. */
        Route::get('ekspor',       [KepatuhanController::class, 'ekspor'])->name('ekspor');

        /* Butir berdiri di jalurnya sendiri, tidak bersarang di bawah
           subjeknya: satu butir dinilai berkali-kali sepanjang tahun,
           dan kiriman yang ikut membawa nomor subjeknya berarti satu
           penilaian dapat menunjuk subjek yang bukan pemiliknya. */
        Route::post('{kepatuhan}/butir',  [KepatuhanController::class, 'storeButir'])->name('butir.store');
        Route::put('butir/{butir}',       [KepatuhanController::class, 'updateButir'])->name('butir.update');
        Route::delete('butir/{butir}',    [KepatuhanController::class, 'destroyButir'])
            ->middleware(\App\Http\Middleware\HapusMilikWorkspace::class)->name('butir.destroy');

        Route::get('{kepatuhan}',         [KepatuhanController::class, 'show'])->name('show');
        Route::get('{kepatuhan}/ubah',    [KepatuhanController::class, 'edit'])->name('edit');
        Route::put('{kepatuhan}',         [KepatuhanController::class, 'update'])->name('update');
        /* Penghapusan hanya untuk administrator, seperti seluruh modul
           lain. Register pemenuhan adalah rekaman audit: barisnya
           dirujuk berita acara dan laporan tahun sebelumnya, dan yang
           terhapus tidak dapat dipulihkan dari layar mana pun. */
        Route::delete('{kepatuhan}',      [KepatuhanController::class, 'destroy'])
            ->middleware(\App\Http\Middleware\HapusMilikWorkspace::class)->name('destroy');
        Route::post('{kepatuhan}/salin',  [KepatuhanController::class, 'salin'])->name('salin');
        Route::get('{kepatuhan}/lembar',  [KepatuhanController::class, 'lembar'])->name('lembar');
    });

    /* ============ Audit Kinerja Pengelolaan & Pemantauan Lingkungan ============

       Bagiannya dibuka SATU PER SATU. Bagian B sendirian berisi seratus
       lima puluh kriteria, dan satu halaman berisi dua ratus baris
       berpenilaian tiga kolom adalah halaman yang tidak pernah selesai
       dimuat maupun selesai diisi. */
    Route::prefix('audit-lingkungan')->name('audit-lingkungan.')->group(function () {
        Route::get('/',                 [AuditLingkunganController::class, 'index'])->name('index');
        Route::get('buat',              [AuditLingkunganController::class, 'create'])->name('create');
        Route::post('/',                [AuditLingkunganController::class, 'store'])->name('store');

        Route::post('berkas/{skor}',    [AuditLingkunganController::class, 'berkas'])->name('berkas');

        /* Bukti per kriteria, dikunci pada KODE kriteria — bukan pada
           baris nilai. Kriteria yang belum pernah dinilai belum punya
           baris, dan justru bukti itulah yang biasanya diunggah lebih
           dulu sebelum nilainya diberikan. */
        Route::post('{audit}/bukti/{kode}',       [AuditLingkunganController::class, 'buktiUnggah'])
            ->where('kode', '[a-z0-9.]+')->name('bukti');
        Route::post('{audit}/bukti/{kode}/hapus', [AuditLingkunganController::class, 'buktiHapus'])
            ->where('kode', '[a-z0-9.]+')->name('bukti.hapus');

        /* Sertifikat Penghargaan — disebut SEBELUM {audit}, supaya
           "sertifikat" tidak pernah dibaca sebagai id audit. Pencabutan
           hanya oleh administrator: sertifikat yang dicabut mengubah
           bunyi halaman verifikasi yang dibaca pihak luar. */
        Route::get('sertifikat/{sertifikat}',        [SertifikatLingkunganController::class, 'lihat'])->name('sertifikat.lihat');
        Route::post('sertifikat/{sertifikat}/cabut', [SertifikatLingkunganController::class, 'cabut'])
            ->middleware('can:admin')->name('sertifikat.cabut');
        Route::post('{audit}/sertifikat',            [SertifikatLingkunganController::class, 'terbitkan'])->name('sertifikat.terbitkan');

        Route::get('{audit}',           [AuditLingkunganController::class, 'show'])->name('show');
        Route::get('{audit}/ubah',      [AuditLingkunganController::class, 'edit'])->name('edit');
        Route::put('{audit}',           [AuditLingkunganController::class, 'update'])->name('update');
        Route::delete('{audit}',        [AuditLingkunganController::class, 'destroy'])
            ->middleware(\App\Http\Middleware\HapusMilikWorkspace::class)->name('destroy');

        Route::get('{audit}/lembar',    [AuditLingkunganController::class, 'lembar'])->name('lembar');
        Route::post('{audit}/pengurang',[AuditLingkunganController::class, 'pengurang'])->name('pengurang');
        Route::post('{audit}/nilai',    [AuditLingkunganController::class, 'simpanNilai'])->name('nilai');
        Route::get('{audit}/bagian/{bagian}', [AuditLingkunganController::class, 'bagian'])->name('bagian');

        /* Rencana Tindak Perbaikan (mengikuti Audit Lingkungan DBEST):
           temuan terbit otomatis dari nilai verifikasi ≤ 2. Auditee
           mengisi rencana & bukti; auditor memutuskan dari kartu RTP. */
        Route::get('{audit}/rtp',                     [RtpLingkunganController::class, 'index'])->name('rtp');
        Route::put('{audit}/rtp/{rtp}',               [RtpLingkunganController::class, 'simpan'])->whereNumber('rtp')->middleware(\App\Http\Middleware\AksesAuditPerusahaan::class.':unggah')->name('rtp.simpan');
        Route::post('{audit}/rtp/{rtp}/bukti',        [RtpLingkunganController::class, 'bukti'])->whereNumber('rtp')->middleware(\App\Http\Middleware\AksesAuditPerusahaan::class.':unggah')->name('rtp.bukti');
        Route::post('{audit}/rtp/{rtp}/bukti/hapus',  [RtpLingkunganController::class, 'hapusBukti'])->whereNumber('rtp')->middleware(\App\Http\Middleware\AksesAuditPerusahaan::class.':unggah')->name('rtp.bukti.hapus');
        Route::post('{audit}/rtp/{rtp}/verifikasi',   [RtpLingkunganController::class, 'verifikasi'])->whereNumber('rtp')
            ->middleware(['can:audit', \App\Http\Middleware\AksesAuditPerusahaan::class.':audit'])->name('rtp.verifikasi');
    });

    /* ================= WEBSITE #5b — ISO: pemenuhan klausul ================= */
    Route::prefix('iso')->name('iso.')->group(function () {
        Route::get('/',                 [IsoController::class,'index'])->name('index');
        Route::get('{standar}',         [IsoController::class,'show'])->name('show');
        Route::get('{standar}/cetak',   [IsoController::class,'cetak'])->name('cetak');
    });

    /* ================= WEBSITE #4 — Audit SMKP Minerba =================
       Modul porting Aurorasys (7 Nov 2026). Urutan penting: alamat statis
       sebelum {smkp}. Peran: can:audit (administrator & auditor) mengisi
       audit; auditi membaca, mengunggah bukti, dan menyampaikan tindak
       lanjut. Batas perusahaan ditegakkan global scope model
       (Scopes\JangkauanAudit) lewat route model binding. */
    Route::prefix('smkp')->name('smkp.')->where(Rute::id('bukti', 'grup', 'hadir', 'smkp', 'sumber', 'temuan'))->group(function () {
        Route::get('/',      [SmkpController::class, 'index'])->name('index');
        Route::get('acuan',  [SmkpController::class, 'acuan'])->name('acuan');
        /* Dasbor v2 (mengikuti dasbor DBEST): KPI, benchmark & pembanding
           antartahun, analisis temuan, ekspor Excel. Didaftarkan sebelum
           rute {smkp} agar "dasbor" tidak dibaca sebagai nomor audit. */
        /* Audit perusahaan grup bernama manual (port DBEST #21) — administrator. */
        Route::middleware('can:admin')->group(function () {
            Route::get('grup',          [\App\Http\Controllers\SmkpGrupController::class, 'index'])->name('grup');
            Route::post('grup',         [\App\Http\Controllers\SmkpGrupController::class, 'store'])->name('grup.store');
            Route::put('grup/{grup}',   [\App\Http\Controllers\SmkpGrupController::class, 'update'])->name('grup.update');
            // Rata-rata nasional FR/SR/ASR/MFR Surat Edaran (port DBEST #23) di Kriteria & Acuan.
            Route::post('acuan/rata-nasional',          [\App\Http\Controllers\SmkpRataNasionalController::class, 'simpan'])->name('rata-nasional.simpan');
            Route::delete('acuan/rata-nasional/{tahun}', [\App\Http\Controllers\SmkpRataNasionalController::class, 'hapus'])
                ->where('tahun', '[0-9]{1,9}')->name('rata-nasional.hapus');
        });
        Route::get('dasbor',        [SmkpDasborController::class, 'index'])->name('dasbor');
        Route::get('dasbor/ekspor', [SmkpDasborController::class, 'ekspor'])->name('dasbor.ekspor');
        Route::get('lanjut/{bagian}', [SmkpController::class, 'lanjut'])->name('lanjut');
        Route::get('tindak-lanjut', [TindakLanjutController::class, 'index'])->name('tindak-lanjut');

        Route::middleware('can:audit')->group(function () {
            Route::get('buat', [SmkpController::class, 'create'])->name('create');
            Route::post('/',   [SmkpController::class, 'store'])->name('store');
        });

        Route::get('{smkp}',                       [SmkpController::class, 'show'])->name('show');
        Route::get('{smkp}/tahap-1',               [SmkpController::class, 'tahap1'])->name('tahap1');
        Route::get('{smkp}/berita-acara',          [SmkpController::class, 'beritaAcara'])->name('berita-acara');
        Route::get('{smkp}/rencana',               [SmkpController::class, 'rencana'])->name('rencana');
        Route::get('{smkp}/rencana/cetak',         [SmkpController::class, 'rencanaCetak'])->name('rencana.cetak');
        Route::get('{smkp}/rapat',                 [SmkpController::class, 'rapat'])->name('rapat');
        Route::get('{smkp}/daftar-hadir/{rapat}',  [SmkpController::class, 'daftarHadir'])->name('hadir.cetak');
        Route::get('{smkp}/temuan',                [SmkpController::class, 'temuan'])->name('temuan');
        Route::get('{smkp}/elemen/{elemen}',       [SmkpController::class, 'nilai'])->name('nilai');
        Route::get('{smkp}/evaluasi',              [SmkpController::class, 'evaluasi'])->name('evaluasi');
        Route::get('{smkp}/laporan',               [SmkpController::class, 'laporan'])->name('laporan');
        Route::get('{smkp}/laporan/isian',         [SmkpController::class, 'laporanIsian'])->name('laporan.isian');
        Route::get('{smkp}/formulir',              [SmkpFormulirController::class, 'halaman'])->name('formulir');
        Route::get('{smkp}/kesesuaian-ofi',        [SmkpFormulirController::class, 'kesesuaianOfi'])->name('kesesuaian-ofi');
        // Respon Manajemen (port DBEST #24): disunting tim audit dan auditi perusahaan itu (izin di pengendali).
        Route::get('{smkp}/respon',                [\App\Http\Controllers\SmkpResponController::class, 'halaman'])->name('respon');
        Route::post('{smkp}/respon',               [\App\Http\Controllers\SmkpResponController::class, 'simpan'])->name('respon.simpan');
        Route::get('{smkp}/respon/cetak',          [\App\Http\Controllers\SmkpResponController::class, 'cetak'])->name('respon.cetak');
        Route::get('{smkp}/formulir/{jenis}/cetak', [SmkpFormulirController::class, 'cetak'])
            ->whereIn('jenis', array_keys(SmkpFormulirController::CETAK))->name('formulir.cetak');
        Route::get('{smkp}/formulir/ttd/{pihak}',  [SmkpFormulirController::class, 'lihatTtd'])
            ->whereIn('pihak', SmkpFormulirController::PIHAK)->name('formulir.ttd');
        Route::get('{smkp}/formulir/sah/{dok}',    [SmkpFormulirController::class, 'lihatSah'])
            ->whereIn('dok', array_keys(\App\Support\SmkpBerkasSah::DOKUMEN))->name('formulir.sah');
        Route::get('{smkp}/laporan/gambar/{kunci}', [\App\Http\Controllers\SmkpGambarLaporanController::class, 'lihat'])
            ->where('kunci', '[a-f0-9]{16}')->name('laporan.gambar');
        // Tanda tangan formulir: auditor & auditi (untuk tanda tangannya sendiri) — izin per pihak di pengendali.
        Route::post('{smkp}/formulir/tanggal',     [SmkpFormulirController::class, 'simpanTanggal'])
            ->middleware('throttle:60,1,ttd-isian')->name('formulir.tanggal');
        Route::post('{smkp}/formulir/ttd/bubuh',   [SmkpFormulirController::class, 'bubuhTtd'])
            ->middleware('throttle:60,1,ttd-isian')->name('formulir.ttd.bubuh');
        Route::post('{smkp}/formulir/ttd',         [SmkpFormulirController::class, 'unggahTtd'])
            ->middleware('throttle:20,1,ttd-formulir')->name('formulir.ttd.unggah');
        Route::delete('{smkp}/formulir/ttd/{pihak}', [SmkpFormulirController::class, 'hapusTtd'])
            ->whereIn('pihak', SmkpFormulirController::PIHAK)->name('formulir.ttd.hapus');

        // Bukti kelengkapan per butir: auditi mengunggah sesuai Rencana Audit; auditor memverifikasi.
        Route::get('{smkp}/bukti',                         [BuktiAuditController::class, 'halaman'])->name('bukti');
        Route::post('{smkp}/bukti',                        [BuktiAuditController::class, 'unggah'])
            ->middleware(['throttle:20,1,bukti-audit', \App\Http\Middleware\AksesAuditPerusahaan::class.':unggah'])->name('bukti.unggah');
        Route::get('{smkp}/bukti/{bukti}/berkas',          [BuktiAuditController::class, 'unduh'])->name('bukti.unduh');
        Route::delete('{smkp}/bukti/{bukti}',              [BuktiAuditController::class, 'hapus'])->middleware(\App\Http\Middleware\AksesAuditPerusahaan::class.':unggah')->name('bukti.hapus');
        Route::post('{smkp}/bukti/{bukti}/verifikasi',     [BuktiAuditController::class, 'verifikasi'])
            ->middleware(['can:audit', \App\Http\Middleware\AksesAuditPerusahaan::class.':audit'])->name('bukti.verifikasi');

        // Tindak lanjut temuan: auditi mengirim isian & bukti; auditor memverifikasi.
        Route::get('{smkp}/temuan/{temuan}/tindak-lanjut/{kiriman}/berkas/{berkas}', [TindakLanjutController::class, 'unduh'])
            ->where(['kiriman' => '[0-9]{1,9}', 'berkas' => '[0-9]{1,2}'])->name('tindak-lanjut.unduh');
        Route::post('{smkp}/temuan/{temuan}/tindak-lanjut', [TindakLanjutController::class, 'kirim'])
            ->middleware(['can:tindak-lanjut', 'throttle:10,1,tindak-lanjut', \App\Http\Middleware\AksesAuditPerusahaan::class.':unggah'])->name('tindak-lanjut.kirim');
        Route::delete('{smkp}/temuan/{temuan}/tindak-lanjut/{kiriman}', [TindakLanjutController::class, 'hapus'])
            ->where('kiriman', '[0-9]{1,9}')->name('tindak-lanjut.hapus');

        /* Aturan Akses Audit (port DBEST): perusahaan yang punya auditor
           ditugaskan hanya diaudit auditor itu (dan administrator). */
        Route::middleware(['can:audit', \App\Http\Middleware\AksesAuditPerusahaan::class.':audit'])->group(function () {
            Route::get('{smkp}/ubah',                [SmkpController::class, 'edit'])->name('edit');
            Route::put('{smkp}',                     [SmkpController::class, 'update'])->name('update');
            Route::post('{smkp}/tahap',              [SmkpController::class, 'ubahTahap'])->name('tahap');
            Route::post('{smkp}/tahap-1',            [SmkpController::class, 'simpanTahap1'])->name('tahap1.simpan');
            Route::post('{smkp}/rencana',            [SmkpController::class, 'simpanRencana'])->name('rencana.simpan');
            Route::post('{smkp}/laporan',            [SmkpController::class, 'simpanLaporan'])->name('laporan.simpan');
            // Pakai audit lain sebagai acuan Tahap I (port DBEST #27).
            Route::get('{smkp}/tahap-1/sumber',          [SmkpPakaiUlangController::class, 'sumber'])->name('tahap1.sumber');
            Route::get('{smkp}/tahap-1/sumber/{sumber}', [SmkpPakaiUlangController::class, 'salin'])->name('tahap1.salin');
            // Pakai ulang Rencana Audit: salin dari audit lain, templat & impor CSV/XLSX.
            Route::get('{smkp}/rencana/sumber',          [RencanaImporController::class, 'sumber'])->name('rencana.sumber');
            Route::get('{smkp}/rencana/sumber/{sumber}', [RencanaImporController::class, 'salin'])->name('rencana.salin');
            Route::get('{smkp}/rencana/templat',         [RencanaImporController::class, 'templat'])->name('rencana.templat');
            Route::post('{smkp}/rencana/impor',          [RencanaImporController::class, 'impor'])
                ->middleware('throttle:20,1,rencana-impor')->name('rencana.impor');
            // Susunan kegiatan lewat Excel (port DBEST): templat berisi isian sekarang, unggahan → pratinjau.
            Route::get('{smkp}/rencana/susunan/templat', [RencanaImporController::class, 'templatSusunan'])->name('rencana.susunan.templat');
            Route::post('{smkp}/rencana/susunan/impor',  [RencanaImporController::class, 'imporSusunan'])
                ->middleware('throttle:20,1,rencana-impor')->name('rencana.susunan.impor');
            Route::post('{smkp}/rapat',              [SmkpController::class, 'simpanHadir'])->name('rapat.simpan');
            Route::delete('{smkp}/rapat/{hadir}',    [SmkpController::class, 'hapusHadir'])->name('rapat.hapus');
            Route::post('{smkp}/temuan/angkat',      [SmkpController::class, 'angkatTemuan'])->name('temuan.angkat');
            Route::post('{smkp}/temuan/pengingat-pic', [SmkpController::class, 'kirimPengingatPic'])->middleware('throttle:10,1')->name('temuan.pengingatPic');
            Route::post('{smkp}/temuan/nomor-ulang', [SmkpController::class, 'nomorUlangTemuan'])->name('temuan.nomorUlang');
            Route::put('{smkp}/temuan/{temuan}',     [SmkpController::class, 'simpanTemuan'])->name('temuan.simpan');
            Route::delete('{smkp}/temuan/{temuan}',  [SmkpController::class, 'hapusTemuan'])->name('temuan.hapus');
            Route::post('{smkp}/elemen/{elemen}',    [SmkpController::class, 'simpanNilai'])->name('nilai.simpan');
            Route::post('{smkp}/formulir',           [SmkpFormulirController::class, 'simpan'])->name('formulir.simpan');
            // Berkas sah: pindaian bertanda tangan & bercap (port DBEST #34).
            Route::post('{smkp}/formulir/sah/{dok}',   [SmkpFormulirController::class, 'unggahSah'])
                ->whereIn('dok', array_keys(\App\Support\SmkpBerkasSah::DOKUMEN))->middleware('throttle:20,1,berkas-sah')->name('formulir.sah.unggah');
            Route::delete('{smkp}/formulir/sah/{dok}', [SmkpFormulirController::class, 'hapusSah'])
                ->whereIn('dok', array_keys(\App\Support\SmkpBerkasSah::DOKUMEN))->name('formulir.sah.hapus');
            // Gambar Laporan Audit: struktur organisasi, KKP, bisnis proses (port DBEST #55).
            Route::post('{smkp}/laporan/gambar',          [\App\Http\Controllers\SmkpGambarLaporanController::class, 'unggah'])
                ->middleware('throttle:20,1,gambar-laporan')->name('laporan.gambar.unggah');
            Route::put('{smkp}/laporan/gambar/{kunci}',   [\App\Http\Controllers\SmkpGambarLaporanController::class, 'ubah'])
                ->where('kunci', '[a-f0-9]{16}')->name('laporan.gambar.ubah');
            Route::post('{smkp}/laporan/gambar/{kunci}/geser', [\App\Http\Controllers\SmkpGambarLaporanController::class, 'geser'])
                ->where('kunci', '[a-f0-9]{16}')->name('laporan.gambar.geser');
            Route::delete('{smkp}/laporan/gambar/{kunci}', [\App\Http\Controllers\SmkpGambarLaporanController::class, 'hapus'])
                ->where('kunci', '[a-f0-9]{16}')->name('laporan.gambar.hapus');
        });

        Route::delete('{smkp}', [SmkpController::class, 'destroy'])->middleware(\App\Http\Middleware\HapusMilikWorkspace::class)->name('destroy');
    });

    // Asisten AI audit SMKP — rekomendasi, akar masalah, RTP (routes/asisten.php).
    Route::prefix('asisten')->name('asisten.')->group(base_path('routes/asisten.php'));

    /* ================= WEBSITE #3 — Hazard Report & Inspeksi ================= */
    /* ============ Mode Lapangan (pendamping seluler) ============
       Layar ringkas untuk muka tambang. Kiriman laporan dan P2H
       menerima JSON dari antrean luring perangkat; kiriman ulangnya
       dikenali lewat klien_id, jadi tidak pernah menggandakan catatan. */
    Route::prefix('lapangan')->name('lapangan.')->group(function () {
        Route::get('/',                 [\App\Http\Controllers\LapanganController::class, 'beranda'])->name('beranda');
        Route::get('modul',             [\App\Http\Controllers\LapanganController::class, 'modul'])->name('modul');
        Route::get('tugas',             [\App\Http\Controllers\LapanganController::class, 'tugas'])->name('tugas');
        Route::get('profil',            [\App\Http\Controllers\LapanganController::class, 'profil'])->name('profil');
        Route::get('lapor',             [\App\Http\Controllers\LapanganController::class, 'lapor'])->name('lapor');
        Route::post('lapor',            [\App\Http\Controllers\LapanganController::class, 'laporSimpan'])
            ->middleware('throttle:30,1')->name('lapor.simpan');
        Route::get('laporan/{hazard}',  [\App\Http\Controllers\LapanganController::class, 'laporan'])->name('laporan');
        Route::get('izin',              [\App\Http\Controllers\LapanganController::class, 'izin'])->name('izin');
        Route::get('sertifikat',        [\App\Http\Controllers\LapanganController::class, 'sertifikat'])->name('sertifikat');
        Route::get('p2h',               [\App\Http\Controllers\LapanganController::class, 'p2h'])->name('p2h');
        Route::get('p2h/{unit}',        [\App\Http\Controllers\LapanganController::class, 'p2hIsi'])->name('p2h.isi');
        Route::post('p2h/{unit}',       [\App\Http\Controllers\LapanganController::class, 'p2hSimpan'])
            ->middleware('throttle:30,1')->name('p2h.simpan');
        Route::post('p2h/{unit}/lepas', [\App\Http\Controllers\LapanganController::class, 'p2hLepas'])->name('p2h.lepas');
    });

    Route::prefix('hazard')->name('hazard.')->group(function () {
        Route::get('/',                  [HazardController::class,'index'])->name('index');
        Route::get('buat',               [HazardController::class,'create'])->name('create');
        Route::post('/',                 [HazardController::class,'store'])->name('store');
        Route::get('analitik',           [HazardController::class,'analytics'])->name('analytics');
        Route::get('analitik/ekspor',    [HazardController::class,'analitikEkspor'])->name('analitik.ekspor');
        Route::get('evaluasi',           [EvaluasiTemuanController::class,'index'])->name('evaluasi');
        Route::get('evaluasi/cetak',     [EvaluasiTemuanController::class,'cetak'])->name('evaluasi.cetak');
        Route::get('berulang',           [EvaluasiTemuanController::class,'berulang'])->name('berulang');
        Route::get('pengingat',          [HazardExportController::class,'pengingat'])->name('pengingat');
        Route::get('ekspor/csv',         [HazardExportController::class,'hazardCsv'])->name('ekspor.csv');
        Route::get('ekspor/cetak',       [HazardExportController::class,'hazardCetak'])->name('ekspor.cetak');

        /* Register Tindakan Perbaikan — lembar terkendali yang diserahkan
           ke rapat, bukan ekspor data. Jumlahnya punya rutenya sendiri
           supaya dialog pilihan dapat menghitung tanpa memuat ulang
           seluruh halaman monitor pada tiap pilihan yang digeser. */
        Route::get('register',           [HazardExportController::class,'register'])->name('register');
        Route::get('register/jumlah',    [HazardExportController::class,'registerJumlah'])->name('register.jumlah');
        Route::get('analitik/statistik', [HazardController::class,'analitikXlsx'])->name('analitik.xlsx');
        Route::get('{hazard}',           [HazardController::class,'show'])->name('show');
        Route::get('{hazard}/cetak',     [HazardController::class,'cetak'])->name('cetak');
        Route::post('{hazard}/tindak',   [HazardController::class,'follow'])->name('follow');
        Route::delete('{hazard}',        [HazardController::class,'destroy'])->middleware('can:admin')->name('destroy');
    });

    Route::prefix('inspeksi')->name('inspeksi.')->group(function () {
        // Jenis inspeksi (template + parameter)
        Route::prefix('jenis')->name('template.')->group(function () {
            Route::get('/',                 [InspectionTemplateController::class,'index'])->name('index');
            Route::get('buat',              [InspectionTemplateController::class,'create'])->name('create');
            Route::post('/',                [InspectionTemplateController::class,'store'])->name('store');
            Route::get('{template}/kelola', [InspectionTemplateController::class,'edit'])->name('edit');
            Route::put('{template}',        [InspectionTemplateController::class,'update'])->name('update');
            Route::delete('{template}',     [InspectionTemplateController::class,'destroy'])->middleware('can:admin')->name('destroy');
            Route::post('{template}/param', [InspectionTemplateController::class,'storeItem'])->name('item.store');
            Route::post('{template}/salin', [InspectionTemplateController::class,'salin'])->name('salin');
        });
        Route::delete('param/{item}', [InspectionTemplateController::class,'destroyItem'])->middleware('can:admin')->name('template.item.destroy');

        // KPI inspeksi
        Route::get('kpi', [InspectionController::class,'kpi'])->name('kpi');
        Route::get('ekspor/csv',   [HazardExportController::class,'inspeksiCsv'])->name('ekspor.csv');
        Route::get('ekspor/cetak', [HazardExportController::class,'inspeksiCetak'])->name('ekspor.cetak');

        /* Lembar satu inspeksi — dokumen terkendali yang ditandatangani
           dan diarsipkan, bukan register seluruh inspeksi. */
        Route::get('{inspeksi}/lembar', [HazardExportController::class,'inspeksiLembar'])->name('lembar');

        // Pelaksanaan
        Route::get('/',                   [InspectionController::class,'index'])->name('index');
        Route::get('buat',                [InspectionController::class,'create'])->name('create');
        Route::post('/',                  [InspectionController::class,'store'])->name('store');
        Route::get('{inspeksi}',          [InspectionController::class,'show'])->name('show');
        Route::get('{inspeksi}/ubah',     [InspectionController::class,'edit'])->name('edit');
        Route::put('{inspeksi}',          [InspectionController::class,'update'])->name('update');
        Route::delete('{inspeksi}',       [InspectionController::class,'destroy'])->middleware('can:admin')->name('destroy');

        // Inspektur
        Route::post('{inspeksi}/inspektur',  [InspectionController::class,'addInspector'])->name('inspector.store');
        Route::delete('inspektur/{inspector}',[InspectionController::class,'removeInspector'])->middleware('can:admin')->name('inspector.destroy');

        // Item pemeriksaan
        Route::post('{inspeksi}/items',   [InspectionController::class,'saveItems'])->name('items.save');
        Route::post('{inspeksi}/item',    [InspectionController::class,'storeItem'])->name('item.store');
        Route::delete('item/{item}',      [InspectionController::class,'destroyItem'])->middleware('can:admin')->name('item.destroy');
        Route::post('item/{item}/angkat', [InspectionController::class,'angkat'])->name('item.angkat');

        /* Foto satu butir, terpisah dari penyimpanan seluruh baris:
           mengunggah foto tidak boleh ikut mengirim dua puluh delapan
           isian yang lain. */
        Route::post('item/{item}/foto',   [InspectionController::class,'fotoItem'])->name('item.foto');
    });

    /* ---- Panel Admin ---- */
    Route::middleware('can:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', UserController::class)->except(['show']);
        Route::resource('companies', CompanyController::class)->except(['show']);
        Route::get('system',        [SystemController::class, 'index'])->name('system');
        Route::delete('system/logs',[SystemController::class, 'clearLogs'])->name('system.logs.clear');
        Route::post('system/maintenance/{aksi}', [SystemController::class,'maintenance'])->name('system.maintenance');

        Route::get('system/diagnosa',           [SystemController::class,'diagnosa'])->name('system.diagnosa');

        /* Integrasi AI. Kunci API dimasukkan lewat halaman ini, bukan
           lewat .env di server — yang paling berkepentingan menyalakan
           asisten justru yang paling tidak punya akses SSH. */
        Route::get('ai',            [AiController::class,'index'])->name('ai');
        Route::post('ai',           [AiController::class,'simpan'])->name('ai.simpan');
        Route::post('ai/uji',       [AiController::class,'uji'])->name('ai.uji');
        Route::delete('ai/kunci',   [AiController::class,'hapus'])->name('ai.hapus');
        Route::post('ai/diagnosa',  [AiController::class,'tanyaDiagnosa'])->name('ai.diagnosa');
        Route::post('system/perbaiki/{aksi}',   [SystemController::class,'perbaiki'])->name('system.perbaiki');

        /* Pengingat batas waktu tindak lanjut temuan audit SMKP (porting
           Aurorasys). Server emailnya tetap MAIL_* di .env. */
        /* Aturan Akses Audit per perusahaan (port DBEST): auditor & pengunggah data. */
        Route::get('monetisasi',          [\App\Http\Controllers\Admin\MonetisasiController::class, 'index'])->name('monetisasi');
        Route::post('monetisasi/berikan', [\App\Http\Controllers\Admin\MonetisasiController::class, 'berikan'])->name('monetisasi.berikan');
        /* Pengaturan pembayaran & iklan (Update 29): gateway beserta kuncinya,
           Google AdSense, Monetag — dari layar, bukan dari .env. */
        Route::get('monetisasi/pengaturan',        [\App\Http\Controllers\Admin\MonetisasiPengaturanController::class, 'index'])->name('monetisasi.pengaturan');
        Route::post('monetisasi/pengaturan/bayar', [\App\Http\Controllers\Admin\MonetisasiPengaturanController::class, 'bayar'])->name('monetisasi.pengaturan.bayar');
        Route::post('monetisasi/pengaturan/iklan', [\App\Http\Controllers\Admin\MonetisasiPengaturanController::class, 'iklan'])->name('monetisasi.pengaturan.iklan');
        /* Kupon promo checkout (Update 30). */
        Route::get('kupon',                [\App\Http\Controllers\Admin\KuponController::class, 'index'])->name('kupon');
        Route::post('kupon',               [\App\Http\Controllers\Admin\KuponController::class, 'simpan'])->name('kupon.simpan');
        Route::post('kupon/{kupon}/aktif', [\App\Http\Controllers\Admin\KuponController::class, 'aktif'])->whereNumber('kupon')->name('kupon.aktif');

        /* Iklan & Sponsor — kampanye iklan pembuka modul, laporan untuk sponsor, prospek. */
        Route::get('iklan',                       [\App\Http\Controllers\Admin\IklanController::class, 'index'])->name('iklan');
        Route::post('iklan',                      [\App\Http\Controllers\Admin\IklanController::class, 'simpan'])->name('iklan.simpan');
        Route::post('iklan/{kampanye}',           [\App\Http\Controllers\Admin\IklanController::class, 'ubah'])->whereNumber('kampanye')->name('iklan.ubah');
        Route::post('iklan/{kampanye}/aktif',     [\App\Http\Controllers\Admin\IklanController::class, 'aktif'])->whereNumber('kampanye')->name('iklan.aktif');
        Route::get('iklan/{kampanye}/laporan.csv', [\App\Http\Controllers\Admin\IklanController::class, 'laporan'])->whereNumber('kampanye')->name('iklan.laporan');
        Route::get('iklan/{kampanye}/prospek.csv', [\App\Http\Controllers\Admin\IklanController::class, 'prospek'])->whereNumber('kampanye')->name('iklan.prospek');

        /* Unduh aplikasi (Update 54): berkas APK, keterangan rilis, gerbang iklan Monetag. */
        Route::get('aplikasi',          [\App\Http\Controllers\Admin\AplikasiController::class, 'index'])->name('aplikasi');
        Route::post('aplikasi',         [\App\Http\Controllers\Admin\AplikasiController::class, 'simpan'])->name('aplikasi.simpan');
        Route::delete('aplikasi/berkas',[\App\Http\Controllers\Admin\AplikasiController::class, 'hapus'])->name('aplikasi.hapus');

        /* Akses modul per paket (Update 56): modul Silver dan buka-dengan-iklan paket gratis. */
        Route::get('akses-paket',  [\App\Http\Controllers\Admin\AksesPaketController::class, 'index'])->name('akses-paket');
        Route::post('akses-paket', [\App\Http\Controllers\Admin\AksesPaketController::class, 'simpan'])->name('akses-paket.simpan');

        /* Akun demo (Update 52): tautan pendaftaran sekali pakai dan daftar prospeknya. */
        Route::get('demo',                    [\App\Http\Controllers\Admin\AkunDemoController::class, 'index'])->name('demo');
        Route::post('demo',                   [\App\Http\Controllers\Admin\AkunDemoController::class, 'buat'])->middleware('throttle:30,1')->name('demo.buat');
        Route::post('demo/tautan/{tautan}/cabut', [\App\Http\Controllers\Admin\AkunDemoController::class, 'cabut'])->whereNumber('tautan')->name('demo.cabut');
        Route::post('demo/akun/{akun}/perpanjang', [\App\Http\Controllers\Admin\AkunDemoController::class, 'perpanjang'])->whereNumber('akun')->name('demo.perpanjang');
        Route::post('demo/akun/{akun}/akhiri',     [\App\Http\Controllers\Admin\AkunDemoController::class, 'akhiri'])->whereNumber('akun')->name('demo.akhiri');

        Route::get('akses-audit',             [\App\Http\Controllers\Admin\AksesAuditController::class, 'index'])->name('akses-audit');
        Route::post('akses-audit',            [\App\Http\Controllers\Admin\AksesAuditController::class, 'simpan'])->name('akses-audit.simpan');
        Route::delete('akses-audit/{akses}',  [\App\Http\Controllers\Admin\AksesAuditController::class, 'hapus'])->whereNumber('akses')->name('akses-audit.hapus');
        Route::post('akses-audit/impor',      [\App\Http\Controllers\Admin\AksesAuditController::class, 'impor'])->middleware('throttle:20,1')->name('akses-audit.impor');

        Route::get('pengingat',        [PengingatController::class,'index'])->name('pengingat');
        Route::middleware('throttle:20,1')->group(function () {
            Route::post('pengingat',       [PengingatController::class,'simpan'])->name('pengingat.simpan');
            Route::post('pengingat/kirim', [PengingatController::class,'kirim'])->name('pengingat.kirim');
        });

        // Data contoh. Penandaan dan pemuatan sengaja dua rute terpisah:
        // menandai perusahaan sebagai perusahaan contoh harus menjadi
        // tindakan tersendiri yang disengaja, bukan efek samping dari
        // menekan tombol muat.
        Route::post('system/demo/{company}/tandai', [SystemController::class,'tandaiContoh'])
            ->name('system.demo.tandai');
        Route::post('system/demo/{company}/muat',   [SystemController::class,'muatContoh'])
            ->name('system.demo.muat');

        /* Terpisah dari muat: yang satu menyegarkan, yang ini
           mengosongkan. Data contoh bertahan sampai ini ditekan. */
        Route::delete('system/demo/{company}',      [SystemController::class,'hapusContoh'])
            ->name('system.demo.hapus');

        /* Kendali keamanan. Terpisah dari Diagnosa: diagnosa menjawab
           "apakah pemasangannya benar", halaman ini menjawab "apa yang
           sedang terjadi padanya sekarang". */
        /* Keamanan Tahap 0: khusus SUPERADMIN, bukan admin mana pun —
           halaman ini memutus sesi siapa saja dan memangkas jejak. */
        Route::middleware('can:superadmin')->group(function () {
            Route::get('keamanan',              [KeamananController::class,'index'])->name('keamanan');
            Route::delete('keamanan/sesi',      [KeamananController::class,'putusSesi'])->name('keamanan.sesi.putus');
            Route::post('keamanan/sesi/bersih', [KeamananController::class,'bersihSesi'])->name('keamanan.sesi.bersih');
            Route::post('keamanan/jejak/pangkas',[KeamananController::class,'pangkasJejak'])->name('keamanan.jejak.pangkas');

            /* Daftar superadmin: akar di kode, tambahan diangkat di sini. */
            Route::get('superadmin',            [\App\Http\Controllers\Admin\SuperadminController::class,'index'])->name('superadmin');
            Route::post('superadmin',           [\App\Http\Controllers\Admin\SuperadminController::class,'tambah'])->middleware('password.confirm')->name('superadmin.tambah');
            Route::delete('superadmin',         [\App\Http\Controllers\Admin\SuperadminController::class,'cabut'])->name('superadmin.cabut');

            /* Perisai Akun (Update 88): karantina dan analisa asal akun. */
            Route::get('perisai',                 [\App\Http\Controllers\Admin\PerisaiController::class,'index'])->name('perisai');
            Route::get('perisai/{user}',          [\App\Http\Controllers\Admin\PerisaiController::class,'analisa'])->name('perisai.analisa');
            Route::post('perisai/{user}/karantina',[\App\Http\Controllers\Admin\PerisaiController::class,'karantina'])->name('perisai.karantina');
            Route::post('perisai/{user}/lepas',   [\App\Http\Controllers\Admin\PerisaiController::class,'lepas'])->name('perisai.lepas');
        });

        /* Penetapan pemilik bagi prosedur dan berita lama yang belum
           bertuan — akibat yang disengaja dari migrasi tanpa backfill. */
        Route::get('pemilik',           [PemilikController::class,'index'])->name('pemilik');
        Route::post('pemilik/tetapkan', [PemilikController::class,'tetapkan'])->name('pemilik.tetapkan');

        /* Backup Data (Update 73). Unduh arsip dan menghubungkan Google
           Drive menuntut sandi akun diketik ulang (password.confirm);
           perubahan pengaturan menuntut sandi akun di formulirnya.
           Restore sengaja TIDAK ada di sini: hanya artisan di server. */
        /* Keamanan Tahap 0: backup berisi SELURUH data — khusus superadmin. */
        Route::prefix('backup')->name('backup')->middleware('can:superadmin')->group(function () {
            $B = \App\Http\Controllers\Admin\BackupController::class;
            Route::get('/',                         [$B, 'index']);
            Route::post('jalankan',                 [$B, 'jalankan'])->middleware('throttle:3,60')->name('.jalankan');
            Route::get('pengaturan',                [$B, 'pengaturan'])->name('.pengaturan');
            Route::put('pengaturan',                [$B, 'simpanPengaturan'])->middleware('throttle:20,1')->name('.pengaturan.simpan');
            Route::put('jadwal',                    [$B, 'simpanJadwal'])->name('.jadwal.simpan');
            Route::post('tujuan',                   [$B, 'simpanTujuan'])->name('.tujuan.buat');
            Route::put('tujuan/{tujuan}',           [$B, 'simpanTujuan'])->whereNumber('tujuan')->name('.tujuan.simpan');
            Route::post('tujuan/{tujuan}/uji',      [$B, 'ujiTujuan'])->whereNumber('tujuan')->middleware('throttle:10,1')->name('.tujuan.uji');
            Route::delete('tujuan/{tujuan}',        [$B, 'hapusTujuan'])->whereNumber('tujuan')->name('.tujuan.hapus');
            Route::get('{jalan}',                   [$B, 'rinci'])->name('.rinci');
            Route::get('{jalan}/status',            [$B, 'status'])->name('.status');
            Route::get('{jalan}/unduh',             [$B, 'unduh'])->middleware('password.confirm')->name('.unduh');
            Route::patch('{jalan}/simpan',          [$B, 'simpanPermanen'])->name('.simpan');
            Route::delete('{jalan}',                [$B, 'hapus'])->name('.hapus');
        });
    });

    /* ---- Backup Data: sambungan OAuth Google Drive (Update 73) ----
       Di luar nama rute `admin.*` karena bukan halaman: yang satu
       mengalihkan ke Google, yang lain menerima kembaliannya. Gerbangnya
       tetap admin, dan menghubungkan menuntut sandi akun diketik ulang. */
    Route::middleware('can:superadmin')->prefix('admin/backup/google')->name('backup.google.')->group(function () {
        Route::get('hubungkan', [\App\Http\Controllers\Admin\BackupController::class, 'googleHubungkan'])
            ->middleware('password.confirm')->name('hubungkan');
        Route::get('kembali',   [\App\Http\Controllers\Admin\BackupController::class, 'googleKembali'])->name('kembali');
    });

    /* ---- Perangkat saya ----
       Sengaja di luar grup admin: memutus perangkat yang mencurigakan
       adalah tindakan pertama pemilik akun, bukan tindakan yang harus
       ia mintakan lebih dulu kepada orang lain. */
    Route::get('akun/perangkat',        [PerangkatSayaController::class,'index'])->name('keamanan.perangkat');
    Route::delete('akun/perangkat',     [PerangkatSayaController::class,'putus'])->name('keamanan.perangkat.putus');
    Route::post('akun/perangkat/lain',  [PerangkatSayaController::class,'putusLain'])->name('keamanan.perangkat.putus-lain');

    /* ---- Verifikasi dua langkah ----
       Di luar grup admin atas alasan yang sama seperti perangkat:
       memasang pengaman pada akun sendiri tidak boleh perlu izin
       siapa pun. Mematikannya menuntut sandi lagi — lihat
       DuaFaktorController. */
    Route::get('akun/dua-faktor',            [DuaFaktorController::class,'index'])->name('keamanan.dua-faktor');
    Route::post('akun/dua-faktor/mulai',     [DuaFaktorController::class,'mulai'])->name('keamanan.dua-faktor.mulai');
    Route::post('akun/dua-faktor/sahkan',    [DuaFaktorController::class,'sahkan'])->name('keamanan.dua-faktor.sahkan');
    Route::delete('akun/dua-faktor',         [DuaFaktorController::class,'matikan'])->name('keamanan.dua-faktor.matikan');
    Route::post('akun/dua-faktor/pemulihan', [DuaFaktorController::class,'terbitkanUlang'])->name('keamanan.dua-faktor.pemulihan');

    /* ---- Gudang & Penyimpanan ---- */
    Route::prefix('gudang')->name('gudang.')->group(function () {
        Route::get('/',          [GudangController::class, 'index'])->name('index');
        Route::get('barang',     [GudangController::class, 'barang'])->name('barang');
        Route::get('mutasi',     [GudangController::class, 'mutasi'])->name('mutasi');
        Route::get('opname',     [GudangController::class, 'opname'])->name('opname');
        Route::get('lokasi',     [GudangController::class, 'lokasi'])->name('lokasi');
        Route::get('b3',         [GudangController::class, 'b3'])->name('b3');
        Route::get('laporan',    [GudangController::class, 'laporan'])->name('laporan');

        /* Update 81 — APD pekerja: matriks per jabatan, penyerahan dari stok,
           masa pakai, observasi kepatuhan, dan pemusnahan. Tidak di bawah
           can:admin: KTT dan petugas OHSE ikut mengelola (Apd::bolehKelola,
           diperiksa di pengendali), dan observasi boleh dicatat siapa pun. */
        Route::get('apd', [ApdController::class, 'index'])->name('apd');
        Route::prefix('apd')->name('apd.')->group(function () {
            Route::get('matriks',                         [ApdController::class, 'matriks'])->name('matriks');
            Route::post('matriks/{jabatan}',              [ApdController::class, 'simpanMatriks'])->whereNumber('jabatan')->name('matriks.simpan');
            Route::get('pekerja',                         [ApdController::class, 'pekerja'])->name('pekerja');
            Route::get('pekerja/{pekerja}',               [ApdController::class, 'kartu'])->whereNumber('pekerja')->name('kartu');
            Route::get('pekerja/{pekerja}/cetak',         [ApdController::class, 'cetakKartu'])->whereNumber('pekerja')->name('kartu.cetak');
            Route::post('pekerja/{pekerja}/distribusi',   [ApdController::class, 'simpanDistribusi'])->whereNumber('pekerja')->name('distribusi.simpan');
            Route::post('distribusi/{distribusi}/kembali',[ApdController::class, 'kembalikan'])->whereNumber('distribusi')->name('distribusi.kembali');
            Route::post('distribusi/{distribusi}/batal',  [ApdController::class, 'batal'])->whereNumber('distribusi')->name('distribusi.batal');
            Route::get('kepatuhan',                       [ApdPantauController::class, 'kepatuhan'])->name('kepatuhan');
            Route::post('kepatuhan',                      [ApdPantauController::class, 'simpanObservasi'])->name('kepatuhan.simpan');
            Route::get('pemusnahan',                      [ApdPantauController::class, 'pemusnahan'])->name('pemusnahan');
            Route::post('pemusnahan',                     [ApdPantauController::class, 'simpanPemusnahan'])->name('pemusnahan.simpan');
            Route::post('pemusnahan/{pemusnahan}/manifes',[ApdPantauController::class, 'manifes'])->whereNumber('pemusnahan')->name('pemusnahan.manifes');
            Route::get('pemusnahan/{pemusnahan}/cetak',   [ApdPantauController::class, 'cetakPemusnahan'])->whereNumber('pemusnahan')->name('pemusnahan.cetak');
        });

        /* Pencatatan dibatasi admin dan petugas gudang. Rute 'baru'
           didaftarkan sebelum '{barang}' — kalau tidak, "baru" tertangkap
           sebagai id barang dan formulirnya berujung 404. */
        Route::middleware('can:admin')->group(function () {
            Route::get('barang/baru',          [GudangController::class, 'barangForm'])->name('barang.baru');
            Route::post('barang',              [GudangController::class, 'barangSimpan'])->name('barang.simpan');
            Route::get('barang/{barang}/edit', [GudangController::class, 'barangForm'])->name('barang.edit');
            Route::put('barang/{barang}',      [GudangController::class, 'barangSimpan'])->name('barang.ubah');
            Route::delete('barang/{barang}',   [GudangController::class, 'barangHapus'])->name('barang.hapus');

            Route::post('mutasi',              [GudangController::class, 'mutasiSimpan'])->name('mutasi.simpan');
            Route::post('opname',              [GudangController::class, 'opnameSimpan'])->name('opname.simpan');
            Route::post('lokasi',              [GudangController::class, 'lokasiSimpan'])->name('lokasi.simpan');
            Route::put('lokasi/{lokasi}',      [GudangController::class, 'lokasiSimpan'])->name('lokasi.ubah');
        });
    });

    /* ---- Personalia ---- */
    Route::prefix('personalia')->name('personalia.')->group(function () {
        Route::get('/',            [PersonaliaController::class, 'index'])->name('index');
        Route::post('/',           [PersonaliaController::class, 'simpanProfil'])->name('simpan');
        Route::delete('avatar',    [PersonaliaController::class, 'hapusAvatar'])->name('avatar.hapus');
        Route::post('tema',        [PersonaliaController::class, 'tema'])->name('tema');
        Route::get('perusahaan',   [PersonaliaController::class, 'perusahaan'])->name('perusahaan');
        Route::post('perusahaan',  [PersonaliaController::class, 'simpanPerusahaan'])->name('perusahaan.simpan');
        Route::delete('perusahaan/logo', [PersonaliaController::class, 'hapusLogo'])->name('logo.hapus');
        Route::post('perusahaan/baru',   [PersonaliaController::class, 'tambahPerusahaan'])->name('perusahaan.tambah');
        Route::get('direktori',    [PersonaliaController::class, 'direktori'])->name('direktori');
        Route::post('direktori/{pengguna}/perusahaan',
            [PersonaliaController::class, 'tetapkanPerusahaan'])->name('direktori.perusahaan');
    });

    /* ---- Pesan (chat langsung + grup perusahaan) ---- */
    Route::prefix('pesan')->name('pesan.')->group(function () {
        Route::get('/',      [ChatController::class, 'index'])->name('index');
        Route::post('mulai', [ChatController::class, 'mulai'])->name('mulai');
        Route::post('{percakapan}', [ChatController::class, 'kirim'])->name('kirim');
    });

    /* ---- Bantuan (asisten AI + admin) ---- */
    Route::prefix('bantuan')->name('bantuan.')->group(function () {
        Route::get('/',       [BantuanController::class, 'index'])->name('index');
        Route::post('/',      [BantuanController::class, 'kirim'])->name('kirim');
        Route::get('masuk',   [BantuanController::class, 'masuk'])->name('masuk');
        Route::post('{percakapan}/balas',   [BantuanController::class, 'balas'])->name('balas');
        Route::post('{percakapan}/selesai', [BantuanController::class, 'selesai'])->name('selesai');
    });

    /* ---- Profil (bawaan Breeze) ---- */
    Route::get('/profile',    [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile',  [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

require __DIR__.'/pilar.php';
