<?php

namespace App\Providers;

use App\Listeners\CatatPeristiwaAuth;
use App\Models\User;
use App\Support\AturanSandi;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\{Failed, Lockout, Login, Logout, PasswordReset};
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Event, Gate, RateLimiter};
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Asisten AI audit SMKP (porting Aurorasys): satu klien di balik
        // antarmuka KlienAi, menumpang sambungan AI pemasangan ini
        // (App\Support\Ai — Pusat Kendali), bukan SDK penyedia sendiri.
        $this->app->singleton(\App\Services\Asisten\KlienAi::class, fn () => \App\Services\Asisten\KonfigurasiAsisten::klien());

        // Registri faktor energi menghafal faktor per permintaan; scoped
        // supaya hafalannya tidak terbawa ke permintaan berikutnya.
        $this->app->scoped(\App\Support\Energi\RegistriFaktor::class);
    }

    /**
     * Aturan sandi untuk pendaftaran, penggantian, dan penyetelan ulang.
     *
     * Sebelum ini, Password::defaults() tidak pernah disetel sama sekali,
     * jadi yang berlaku bawaan Laravel: minimal delapan huruf, tanpa
     * pemeriksaan apa pun. Akibatnya nyata dan dapat dicoba sendiri —
     * "password" diterima sebagai sandi.
     *
     * ── Panjang, bukan aturan susunan ──
     *
     * Tidak ada tuntutan huruf besar, angka, atau tanda baca, dan itu
     * disengaja. Tuntutan susunan menghasilkan "Sandi123!" berulang kali:
     * pola yang sulit diingat orangnya tetapi termasuk yang PERTAMA
     * dicoba mesin penebak, karena semua orang menuruti aturan yang sama
     * dengan cara yang sama. NIST SP 800-63B menyarankan justru
     * sebaliknya — panjangkan, lalu cocokkan ke daftar bocoran.
     *
     * Dua belas huruf (AturanSandi::MINIMAL) tanpa aturan susunan lebih mudah bagi orang yang
     * mengetik di ponsel dalam sarung tangan kerja ("kopi pagi tambang")
     * dan jauh lebih mahal ditebak daripada delapan huruf bercampur.
     *
     * ── Pemeriksaan daftar bocoran ──
     *
     * uncompromised() mencocokkan sandinya ke Have I Been Pwned. Yang
     * dikirim ke sana HANYA lima huruf pertama sirip SHA-1-nya; HIBP
     * memulangkan semua sirip berawalan itu, dan pencocokan terakhirnya
     * terjadi di server ini. Sandinya sendiri tidak pernah meninggalkan
     * mesin ini, dan HIBP tidak pernah tahu sandi mana yang ditanyakan.
     *
     * Ini yang menutup celah yang tidak disentuh Turnstile maupun
     * pembatas laju: penyerang yang memegang sandi bocoran tidak perlu
     * menebak berkali-kali. Ia cukup mencoba sekali, dengan tebakan yang
     * benar.
     *
     * Bila HIBP tidak dapat dihubungi, Laravel MELOLOSKAN sandinya —
     * sama seperti sikap Turnstile pada 'lolos', dan atas alasan yang
     * sama: gangguan pada layanan pihak ketiga tidak boleh berubah
     * menjadi situs yang tidak dapat dipakai mendaftar.
     *
     * ── Yang TIDAK dilakukannya ──
     *
     * Aturan ini hanya berlaku saat sandi dibuat atau diganti. Sandi
     * lemah yang sudah terlanjur ada tetap berlaku sampai pemiliknya
     * menggantinya; tidak ada yang dipaksa keluar. Memaksa seluruh
     * pengguna menyetel ulang sandinya adalah keputusan yang harus
     * diambil orang, bukan efek samping dari satu deploy.
     */
    private function aturanSandi(): void
    {
        Password::defaults(fn () => Password::min(AturanSandi::MINIMAL)->uncompromised());
    }

    public function boot(): void
    {
        /* Penyedia Microsoft (Entra ID) untuk Laravel Socialite — ditulis
           sendiri, lihat App\Support\Sso\PenyediaMicrosoft. */
        \Laravel\Socialite\Facades\Socialite::extend('microsoft', fn ($app) => \Laravel\Socialite\Facades\Socialite::buildProvider(
            \App\Support\Sso\PenyediaMicrosoft::class, (array) config('services.microsoft'),
        ));

        Gate::define('admin',   fn (User $u) => $u->isAdmin());

        /* Superadmin (keamanan Tahap 0): satu tingkat di atas admin — lihat
           App\Support\Superadmin. Mengangkat admin, Keamanan, Backup. */
        Gate::define('superadmin', fn (User $u) => $u->isSuperadmin());

        /* Hak membership Cloud: @can('hak', 'audit.smkp') / Gate::allows('hak', 'ekspor.excel').
           Selalu boleh di mode dedicated — lihat App\Support\Anggota\Hak. */
        Gate::define('hak', fn (User $u, string $kunci) => \App\Support\Anggota\Hak::boleh($u, $kunci));
        Gate::define('trainer', fn (User $u) => $u->isAdmin() || $u->isTrainer());

        // Audit SMKP (porting Aurorasys): administrator & auditor mengisi
        // audit; auditi menyampaikan tindak lanjut temuan.
        Gate::define('audit', fn (User $u) => $u->bisaAudit());
        Gate::define('tindak-lanjut', fn (User $u) => $u->isAuditi());

        /* Menu "Akun & langganan" di Dashboard (Update 33) — hanya di Cloud,
           dan hanya bagi yang halamannya memang terbuka untuknya. */
        Gate::define('anggota.cloud', fn (User $u) => \App\Support\Anggota\Hak::cloud() && ! $u->isAdmin());
        Gate::define('anggota.workspace', fn (User $u) => \App\Support\Anggota\Hak::cloud() && ! $u->isAdmin()
            && $u->company && ! $u->company->demo);
        /* Grup "Penjualan" di Dashboard (Update 34): alat penjual EQOHSEE —
           seluruh tagihan, verifikasi bukti, daftar harga — di Cloud hanya
           untuk admin. Di dedicated butirnya tetap di pilar Pembelian. */
        Gate::define('anggota.penjual', fn (User $u) => \App\Support\Anggota\Hak::cloud() && $u->isAdmin());

        // Manajemen Energi & Karbon (FSD Energi-Karbon §4). Kolom
        // `energi_role` berpola sama dengan ohse_role/audit_role; KTT
        // memakai lms_role = 'ktt' yang sudah ada.
        $peran = fn (User $u, array $daftar) => $u->isAdmin() || in_array($u->energi_role, $daftar, true);
        /* Akun TANPA peran energi tetap boleh menginput — begitulah modul
           ini dipakai sebelum peran diperkenalkan, dan mencabutnya diam-diam
           akan menghentikan input lapangan pada hari deploy. Yang ditutup
           hanya peran baca-saja: BOD, keuangan, auditor tamu. */
        Gate::define('energi.input',      fn (User $u) => $u->energi_role === null || $peran($u, ['operator', 'verifikator', 'manajer_energi', 'petugas_grk']));
        Gate::define('energi.verifikasi', fn (User $u) => $peran($u, ['verifikator', 'manajer_energi', 'petugas_grk']));
        Gate::define('energi.kelola',     fn (User $u) => $peran($u, ['manajer_energi', 'petugas_grk']));
        Gate::define('energi.faktor',     fn (User $u) => $peran($u, ['petugas_grk']));
        Gate::define('energi.harga',      fn (User $u) => $peran($u, ['petugas_grk', 'keuangan']));
        Gate::define('energi.setujui',    fn (User $u) => $peran($u, ['manajer_energi', 'petugas_grk']) || $u->isKtt());
        Gate::define('energi.lapor',      fn (User $u) => $peran($u, ['manajer_energi', 'petugas_grk', 'keuangan']));
        Gate::define('energi.bod',        fn (User $u) => $peran($u, ['bod', 'keuangan', 'manajer_energi', 'petugas_grk']) || $u->isKtt());
        Gate::define('energi.instruksi',  fn (User $u) => $peran($u, ['bod']) || $u->isKtt());
        Gate::define('energi.target',     fn (User $u) => $peran($u, ['bod']));

        // MERANTI: Data Master (penuh + data master), EMC (tambah/ubah/hapus),
        // Crew (tambah), Manager (lihat). Kosong = bawaan setara Crew.
        $mrt = fn (User $u, array $daftar) => $u->isAdmin() || in_array($u->meranti_role, $daftar, true);
        Gate::define('meranti.tambah', fn (User $u) => $u->meranti_role === null || $mrt($u, ['data_master', 'emc', 'crew']));
        Gate::define('meranti.ubah',   fn (User $u) => $mrt($u, ['data_master', 'emc']));
        Gate::define('meranti.hapus',  fn (User $u) => $mrt($u, ['data_master', 'emc']));
        Gate::define('meranti.master', fn (User $u) => $mrt($u, ['data_master']));

        // PROPERTIA, Crocolie, OHSEC Statistik, dan MOHIS: hak per peran ditulis di
        // katalog aplikasinya (HAK_PERAN); peran kosong = bawaan (HAK_BAWAAN) —
        // lihat dan tambah, kecuali MOHIS yang bawaannya tanpa akses sama sekali.
        foreach ([\App\Support\Propertia\Katalog::class, \App\Support\Crocolie\Katalog::class, \App\Support\Statistik\Katalog::class,
            \App\Support\Mohis\Katalog::class] as $katalog) {
            $app = $katalog::APLIKASI;
            foreach ($katalog::HAK as $hak) {
                Gate::define("$app.$hak", fn (User $u) => $u->isAdmin() || in_array($hak, $katalog::hak($u->{$app.'_role'}), true));
            }
        }

        // Seluruh antarmuka dan berkas cetak berbahasa Indonesia, termasuk
        // nama bulan pada kop dokumen terkendali. Disetel di sini agar tidak
        // bergantung pada APP_LOCALE yang berbeda-beda antar server.
        Carbon::setLocale('id');
        CarbonImmutable::setLocale('id');

        $this->aturanSandi();

        /* Jejak akses dipasang pada peristiwa auth, bukan pada
           controller — lihat CatatPeristiwaAuth untuk alasannya. */
        Event::listen(Login::class,         [CatatPeristiwaAuth::class, 'masuk']);
        Event::listen(Failed::class,        [CatatPeristiwaAuth::class, 'gagal']);
        Event::listen(Lockout::class,       [CatatPeristiwaAuth::class, 'terkunci']);
        Event::listen(Logout::class,        [CatatPeristiwaAuth::class, 'keluar']);
        Event::listen(PasswordReset::class, [CatatPeristiwaAuth::class, 'sandiDiatur']);

        $this->batasLaju();
    }

    /**
     * Batas laju pada pintu masuk.
     *
     * LoginRequest sudah punya penjagaannya sendiri: lima percobaan per
     * pasangan (email, IP). Penjagaan itu benar untuk satu jenis
     * serangan — menebak sandi satu akun dari satu tempat — dan buta
     * terhadap jenis yang justru dipakai menyerang aplikasi perusahaan.
     *
     * PENYEMPROTAN. Satu sandi yang paling sering dipakai, dicoba ke
     * seluruh alamat surel karyawan, satu kali masing-masing. Tiap
     * pasangan (email, IP) hanya terpakai satu dari lima jatahnya,
     * sehingga penjagaan yang ada tidak pernah menyala sama sekali —
     * padahal pada seratus akun, satu sandi lemah hampir pasti ada.
     * Karena itu ditambah batas per-IP di sini.
     *
     * Dan sebaliknya, penyerang yang berpindah-pindah IP terhadap SATU
     * akun juga lolos, sebab kuncinya memuat IP. Batas per-akun tanpa IP
     * menutup sisi itu — sengaja lebih longgar, sebab siapa pun dapat
     * mengunci akun orang lain hanya dengan mengetik surelnya, dan
     * penguncian semacam itu adalah gangguan layanan yang dilakukan
     * dengan tangan kosong.
     */
    private function batasLaju(): void
    {
        /* Percobaan masuk dari satu alamat, berapa pun akun yang dituju. */
        RateLimiter::for('masuk', fn (Request $r) => [
            Limit::perMinute(20)->by('ip:'.$r->ip()),
            Limit::perMinute(10)->by('akun:'.Str::lower((string) $r->input('email'))),
        ]);

        /* Pendaftaran. Tanpa batas, satu skrip dapat membuat akun tanpa
           henti — dan tiap akun memicu satu surel keluar, sehingga
           kuota SMTP habis dan surel yang sungguh-sungguh dinantikan
           berhenti terkirim. */
        /* Jaring kasar untuk halaman kode dua faktor, PER ALAMAT.
         *
         * Batas yang sebenarnya menjaga ada di dalam
         * DuaFaktorTantanganController, berkunci nomor akun. Yang di
         * sini hanya lapis luar, dan sengaja longgar: satu alamat di
         * site tambang dipakai bersama lewat NAT, jadi angka yang ketat
         * di sini akan menahan orang yang tidak menebak apa pun.
         *
         * Mengunci per SESI di tempat ini TIDAK BISA, dan itu sudah
         * dicoba. Middleware throttle berjalan sebelum sesinya dimuat,
         * sehingga session()->getId() memulangkan pengenal baru pada
         * setiap permintaan — kuncinya tidak pernah sama dua kali, dan
         * pembatasnya lulus tanpa menahan satu tebakan pun. Tidak ada
         * galat, tidak ada gejala; yang terlihat hanya baris middleware
         * yang tampak menjaga. */
        /* Asisten AI audit SMKP: batas permintaan per pengguna per jam —
           biaya API dihitung per token, satu akun tidak boleh
           menghabiskan kuota bersama. Jawabannya JSON, sebab pemanggilnya
           fetch dari halaman, bukan kunjungan halaman. */
        RateLimiter::for('asisten', function (Request $r) {
            $batas = max(1, (int) config('asisten.batas_per_jam', 30));

            return Limit::perHour($batas)
                ->by('asisten:'.($r->user()?->id ?? $r->ip()))
                ->response(fn (Request $q, array $kepala) => response()->json([
                    'pesan' => "Batas pemakaian Asisten AI tercapai ({$batas} permintaan per jam). Coba lagi nanti.",
                    'jenis' => 'batas',
                ], 429, $kepala));
        });

        RateLimiter::for('dua-faktor', fn (Request $r) => Limit::perMinute(30)->by('ip:'.$r->ip()));

        /* Masuk dengan Google/Microsoft: pengalihan dan kembalinya. */
        RateLimiter::for('masuk-sso', fn (Request $r) => Limit::perMinute(20)->by('ip:'.$r->ip()));

        RateLimiter::for('daftar', fn (Request $r) => Limit::perHour(5)->by($r->ip()));

        /* Permintaan tautan setel ulang. Batasnya per ALAMAT SUREL, bukan
           hanya per IP: yang dirugikan bukan server melainkan orang yang
           kotak masuknya dibanjiri, dan pembanjirnya dapat berpindah IP
           sesuka hati. */
        RateLimiter::for('lupa-sandi', fn (Request $r) => [
            Limit::perMinute(5)->by('ip:'.$r->ip()),
            Limit::perHour(5)->by('surel:'.Str::lower((string) $r->input('email'))),
        ]);

        /* ── Atap untuk SELURUH lalu lintas web ──
         *
         * Pembatas di atas menjaga pintu-pintu yang menerima rahasia.
         * Yang ini menjaga sisanya: halaman biasa yang tidak menerima
         * rahasia apa pun, tetapi masing-masing menyusun kueri, membaca
         * basis data, dan menggambar muatan Inertia. Diminta beribu kali
         * per menit, ia menghabiskan proses PHP-FPM tanpa satu pun
         * percobaan masuk — dan seluruh pembatas di atas tidak melihat
         * apa-apa sebab tidak satu pun pintu itu disentuh.
         *
         * Nginx sudah membatasi 30/detik per alamat lebih dulu (lihat
         * deploy/nginx-eqohsee-limits.conf). Batas ini TIDAK
         * menggantikannya melainkan menutup dua hal yang tidak dilihat
         * nginx: pemakaian berkelanjutan di bawah ambang per-detik, dan
         * satu AKUN yang dipakai dari banyak alamat sekaligus — kunci
         * yang dicuri, dipakai bersama-sama.
         *
         * Yang sudah masuk dapat jatah jauh lebih longgar daripada tamu.
         * Ia memang membuka lebih banyak halaman, dan ia dapat
         * dipertanggungjawabkan: kuncinya id akun, bukan alamat yang
         * dibagi sekantor lewat satu NAT.
         */
        RateLimiter::for('web', function (Request $r) {
            $u = $r->user();

            return $u
                ? Limit::perMinute(600)->by('akun:'.$u->getAuthIdentifier())
                : Limit::perMinute(180)->by('tamu:'.$r->ip());
        });

        /* Penukaran token setel ulang, dan penegasan sandi. Keduanya
           menerima rahasia yang dapat ditebak berulang-ulang. */
        RateLimiter::for('sandi', fn (Request $r) => [
            Limit::perMinute(6)->by('ip:'.$r->ip()),
            Limit::perMinute(6)->by('sesi:'.($r->user()?->getAuthIdentifier() ?? $r->ip())),
        ]);
    }
}
