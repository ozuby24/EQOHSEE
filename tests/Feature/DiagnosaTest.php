<?php

namespace Tests\Feature;

use App\Models\{Certificate, Company, Course, User};
use App\Support\{Alur, Diagnosa};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pemeriksaan mandiri sistem.
 *
 * Yang diuji di sini bukan bahwa pemeriksaannya berjalan, melainkan
 * bahwa ia MENEMUKAN. Pemeriksaan yang selalu menjawab "aman" lulus
 * setiap uji yang hanya memanggilnya, dan justru itulah bentuk
 * kegagalan yang paling berbahaya di kelas ini: ia memindahkan
 * kewaspadaan orang ke tempat yang keliru, sehingga lebih buruk
 * daripada tidak ada pemeriksaan sama sekali.
 *
 * Karena itu tiap pemeriksaan penting diuji dua arah — keadaan yang
 * sehat harus terbaca aman, dan keadaan yang rusak harus terbaca
 * rusak.
 */
class DiagnosaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        /* Pemetaan skema di-memo untuk seumur proses. Antar uji itu
           membuat hasilnya bergantung pada urutan berjalan — cacat yang
           muncul dan hilang sendiri, dan yang paling mahal dikejar. */
        Diagnosa::lupakanSkema();
    }

    /** @return array<string,array<string,mixed>> hasil, dikunci per kode */
    private function periksa(): array
    {
        $h = [];
        foreach (Diagnosa::jalankan() as $x) $h[$x['kode']] = $x;

        return $h;
    }

    private function keadaan(string $kode): string
    {
        $h = $this->periksa();
        $this->assertArrayHasKey($kode, $h, "Pemeriksaan '{$kode}' tidak ada.");

        return $h[$kode]['keadaan'];
    }

    /* ---------- bentuk keluaran ---------- */

    public function test_setiap_pemeriksaan_menyebut_bidang_yang_sama(): void
    {
        foreach (Diagnosa::jalankan() as $x) {
            foreach (['kode', 'kelompok', 'judul', 'keadaan', 'nilai', 'uraian', 'tindakan'] as $b) {
                $this->assertArrayHasKey($b, $x, "Pemeriksaan '{$x['kode']}' tidak menyebut {$b}.");
            }

            $this->assertContains($x['keadaan'],
                [Diagnosa::AMAN, Diagnosa::PERHATIAN, Diagnosa::GAWAT, Diagnosa::TAK_TAHU]);
        }
    }

    /**
     * Baris merah tanpa langkah hanya melahirkan kebiasaan mengabaikan
     * warna merah.
     */
    public function test_yang_tidak_aman_selalu_menyebut_langkahnya(): void
    {
        foreach (Diagnosa::jalankan() as $x) {
            if ($x['keadaan'] === Diagnosa::AMAN) continue;

            $this->assertNotEmpty($x['tindakan'],
                "Pemeriksaan '{$x['kode']}' berkeadaan {$x['keadaan']} tanpa menyebut langkahnya.");
        }
    }

    public function test_yang_aman_tidak_menuntut_langkah(): void
    {
        foreach (Diagnosa::jalankan() as $x) {
            if ($x['keadaan'] !== Diagnosa::AMAN) continue;

            $this->assertNull($x['tindakan'],
                "Pemeriksaan '{$x['kode']}' berkeadaan aman tetapi masih menuntut langkah.");
        }
    }

    public function test_yang_gawat_diurutkan_paling_atas(): void
    {
        config(['app.debug' => true]);
        $this->app['env'] = 'production';

        $hasil = Diagnosa::jalankan();

        $this->assertSame(Diagnosa::GAWAT, $hasil[0]['keadaan']);
    }

    public function test_ringkasan_menjumlah_seluruh_pemeriksaan(): void
    {
        $hasil = Diagnosa::jalankan();

        $this->assertSame(count($hasil), array_sum(Diagnosa::ringkas($hasil)));
    }

    /* ---------- keamanan ---------- */

    public function test_debug_menyala_di_produksi_terbaca_gawat(): void
    {
        config(['app.debug' => true]);
        $this->app['env'] = 'production';

        $this->assertSame(Diagnosa::GAWAT, $this->keadaan('debug'));
    }

    public function test_debug_mati_terbaca_aman(): void
    {
        config(['app.debug' => false]);

        $this->assertSame(Diagnosa::AMAN, $this->keadaan('debug'));
    }

    public function test_kunci_aplikasi_kosong_terbaca_gawat(): void
    {
        config(['app.key' => null]);

        $this->assertSame(Diagnosa::GAWAT, $this->keadaan('kunci-aplikasi'));
    }

    public function test_kuki_tanpa_secure_pada_situs_https_terbaca_perhatian(): void
    {
        config(['app.url' => 'https://eqohsee.test', 'session.secure' => false]);

        $this->assertSame(Diagnosa::PERHATIAN, $this->keadaan('kuki-aman'));
    }

    /**
     * Pada situs http, kuki bertanda secure justru TIDAK PERNAH
     * terkirim — dan akibatnya tidak seorang pun dapat masuk.
     * Pemeriksaan ini tidak boleh menuntutnya di sana.
     */
    public function test_kuki_tanpa_secure_pada_situs_http_tidak_dipersoalkan(): void
    {
        config(['app.url' => 'http://localhost', 'session.secure' => false]);

        $this->assertSame(Diagnosa::AMAN, $this->keadaan('kuki-aman'));
    }

    public function test_berkas_rahasia_di_direktori_publik_terbaca_gawat(): void
    {
        $umpan = public_path('.env');
        $adaSebelumnya = file_exists($umpan);

        if (!$adaSebelumnya) file_put_contents($umpan, "APP_KEY=palsu\n");

        try {
            $this->assertSame(Diagnosa::GAWAT, $this->keadaan('bocor-publik'));
        } finally {
            if (!$adaSebelumnya) @unlink($umpan);
        }
    }

    public function test_tanpa_berkas_rahasia_di_publik_terbaca_aman(): void
    {
        $this->assertSame(Diagnosa::AMAN, $this->keadaan('bocor-publik'));
    }

    public function test_tanpa_administrator_terbaca_gawat(): void
    {
        $this->assertSame(Diagnosa::GAWAT, $this->keadaan('administrator'));
    }

    public function test_administrator_berlebihan_terbaca_perhatian(): void
    {
        User::factory()->count(6)->create(['is_admin' => true]);

        $this->assertSame(Diagnosa::PERHATIAN, $this->keadaan('administrator'));
    }

    /**
     * Perusahaan demo kini tempat mulai akun baru — punya satu adalah
     * keadaan normal. Namanya tetap disebut, supaya terlihat perusahaan
     * mana yang dapat dikosongkan tombol muat ulang.
     */
    public function test_perusahaan_contoh_disebut_tanpa_peringatan(): void
    {
        User::factory()->create(['is_admin' => true]);
        $c = Company::create(['name' => 'PT Contoh', 'demo' => true]);

        // Akun yang mendaftar sendiri: peserta pelatihan, tanpa peran kerja.
        User::factory()->create(['company_id' => $c->id, 'lms_role' => 'trainee', 'active' => true]);

        $h = $this->periksa()['perusahaan-contoh'];

        $this->assertSame(Diagnosa::AMAN, $h['keadaan']);
        $this->assertStringContainsString('PT Contoh', $h['nilai']);
        $this->assertStringContainsString('1 akun sungguhan', $h['nilai']);
    }

    /** Akun sungguhan yang diberi peran kerja di perusahaan contoh: tanda dipakai bekerja. */
    public function test_perusahaan_contoh_yang_dipakai_bekerja_diperingatkan(): void
    {
        User::factory()->create(['is_admin' => true]);
        $c = Company::create(['name' => 'PT Contoh', 'demo' => true]);
        User::factory()->create(['company_id' => $c->id, 'audit_role' => User::ROLE_AUDITOR, 'active' => true]);

        // Akun contoh bawaan tidak dihitung, berperan apa pun.
        User::factory()->create(['company_id' => $c->id, 'email' => 'ktt.x@contoh.test', 'lms_role' => 'ktt']);

        $h = $this->periksa()['perusahaan-contoh'];

        $this->assertSame(Diagnosa::PERHATIAN, $h['keadaan']);
        $this->assertStringContainsString('1 berperan kerja', $h['nilai']);
        $this->assertNotNull($h['tindakan']);
    }

    /* ---------- kop laporan ---------- */

    public function test_kop_perusahaan_contoh_tidak_dihitung(): void
    {
        Company::create(['name' => 'PT Contoh', 'demo' => true]);
        Company::create(['name' => 'PT Sungguhan', 'demo' => false, 'doc_no_prefix' => 'PTS', 'logo' => 'logo/pts.png']);

        $h = $this->periksa()['kop-laporan'];

        $this->assertSame(Diagnosa::AMAN, $h['keadaan']);
        $this->assertStringContainsString('1 perusahaan contoh tidak dihitung', $h['uraian']);
    }

    public function test_kop_perusahaan_sungguhan_yang_belum_lengkap_tetap_dilaporkan(): void
    {
        Company::create(['name' => 'PT Contoh', 'demo' => true]);
        Company::create(['name' => 'PT Sungguhan', 'demo' => false]);

        $h = $this->periksa()['kop-laporan'];

        $this->assertSame(Diagnosa::PERHATIAN, $h['keadaan']);
        $this->assertStringContainsString('(dari 1)', $h['nilai']);
    }

    /* ---------- lingkungan ---------- */

    public function test_server_umum_tanpa_app_env_production_dilaporkan(): void
    {
        config(['app.url' => 'https://eqohsee.id']);
        $this->app['env'] = '';

        $h = $this->periksa()['lingkungan'];

        $this->assertSame(Diagnosa::PERHATIAN, $h['keadaan']);
        $this->assertStringContainsString('APP_ENV kosong', $h['nilai']);
        $this->assertStringContainsString('APP_ENV=production', $h['tindakan']);
    }

    /**
     * Cache konfigurasi di server umum yang APP_ENV-nya salah setel tidak
     * boleh disuruh dibuang: itu membuat produksi lebih lambat tanpa
     * memperbaiki apa pun.
     */
    public function test_cache_di_server_umum_tidak_disuruh_dibuang(): void
    {
        config(['app.url' => 'https://eqohsee.id']);
        $this->app['env'] = '';

        $h = $this->periksa()['cache-siap'];

        $this->assertStringNotContainsString('Bersihkan', (string) $h['tindakan']);
    }

    public function test_mesin_pengembang_bukan_server_umum(): void
    {
        config(['app.url' => 'http://localhost:8000']);
        $this->app['env'] = 'local';

        $this->assertSame(Diagnosa::AMAN, $this->keadaan('lingkungan'));
    }

    /** APP_ENV yang dikosongkan berarti production — bawaan Laravel sendiri. */
    public function test_app_env_kosong_berarti_production(): void
    {
        $asli = getenv('APP_ENV');
        putenv('APP_ENV=');
        $_ENV['APP_ENV'] = ''; $_SERVER['APP_ENV'] = '';

        try {
            $config = require config_path('app.php');
            $this->assertSame('production', $config['env']);
        } finally {
            putenv('APP_ENV='.$asli);
            $_ENV['APP_ENV'] = $asli; $_SERVER['APP_ENV'] = $asli;
        }
    }

    /* ---------- basis data ---------- */

    public function test_migrasi_tertunda_terbaca_gawat(): void
    {
        // Buang satu catatan migrasi: berkasnya masih ada, catatannya
        // tidak — persis keadaan server yang belum dimigrasi.
        DB::table('migrations')->orderByDesc('id')->limit(1)->delete();

        $h = $this->periksa()['migrasi'];

        $this->assertSame(Diagnosa::GAWAT, $h['keadaan']);
        $this->assertStringContainsString('1 tertunda', $h['nilai']);
    }

    public function test_migrasi_mutakhir_terbaca_aman(): void
    {
        $this->assertSame(Diagnosa::AMAN, $this->keadaan('migrasi'));
    }

    /* ---------- keutuhan data ---------- */

    public function test_nomor_sertifikat_kembar_terbaca_gawat(): void
    {
        $k = Course::create(['title' => 'K', 'slug' => 'k-'.uniqid()]);
        $c = Company::create(['name' => 'PT A']);

        foreach ([1, 2] as $i) {
            Certificate::withoutGlobalScopes()->create([
                'user_id' => User::factory()->create(['company_id' => $c->id])->id,
                'course_id' => $k->id, 'company_id' => $c->id,
                'certificate_number' => 'A/SRT/2026/0001',
                'issued_at' => now(),
            ]);
        }

        $h = $this->periksa()['nomor-kembar'];

        $this->assertSame(Diagnosa::GAWAT, $h['keadaan']);
        $this->assertStringContainsString('A/SRT/2026/0001', $h['nilai']);
    }

    public function test_nomor_sertifikat_unik_terbaca_aman(): void
    {
        $this->assertSame(Diagnosa::AMAN, $this->keadaan('nomor-kembar'));
    }

    /* ---------- segel laporan energi/GRK ---------- */

    private function laporanEnergi(Company $c, array $lain = []): \App\Models\Energi\Laporan
    {
        // Lewat json_encode/json_decode dulu, seperti penerbitan laporan: hash dihitung atas bentuk yang tersimpan.
        $snap = json_decode(json_encode(['dasar' => 'Permen ESDM 11/2020', 'ringkas' => ['gj' => 1234.5, 's1' => 100]]), true);

        return \App\Models\Energi\Laporan::withoutGlobalScopes()->create($lain + [
            'company_id' => $c->id, 'templat' => 'GRK_PU', 'tahun' => 2025, 'versi' => 1, 'status' => 'terbit',
            'periode_mulai' => '2025-01-01', 'periode_sampai' => '2025-12-31', 'judul' => 'Inventarisasi GRK 2025',
            'snapshot' => $snap, 'hash_snapshot' => \App\Models\Energi\Laporan::hash($snap),
        ]);
    }

    public function test_segel_laporan_energi_terbaca_aman_bila_hash_cocok_atau_belum_ada_laporan(): void
    {
        $this->assertSame(Diagnosa::AMAN, $this->keadaan('segel-laporan-energi'), 'Tanpa laporan tidak ada yang tidak cocok.');

        $this->laporanEnergi(Company::create(['name' => 'PT A']));

        $this->assertSame(Diagnosa::AMAN, $this->keadaan('segel-laporan-energi'));
    }

    public function test_segel_laporan_energi_terbaca_gawat_bila_snapshot_berubah_sesudah_terbit(): void
    {
        $l = $this->laporanEnergi(Company::create(['name' => 'PT A']));
        DB::table('energi_laporan')->where('id', $l->id)->update(['snapshot' => json_encode(['dasar' => 'diubah'])]);

        $h = $this->periksa()['segel-laporan-energi'];

        $this->assertSame(Diagnosa::GAWAT, $h['keadaan']);
        $this->assertStringContainsString('Inventarisasi GRK 2025 v1', $h['nilai']);
        $this->assertNotEmpty($h['tindakan'], 'Pemeriksaan yang merah wajib menyebut langkahnya.');
    }

    public function test_segel_laporan_energi_tidak_menghitung_draf(): void
    {
        $this->laporanEnergi(Company::create(['name' => 'PT A']), ['status' => 'draf', 'hash_snapshot' => str_repeat('a', 64)]);

        $this->assertSame(Diagnosa::AMAN, $this->keadaan('segel-laporan-energi'), 'Draf belum dijanjikan segelnya kepada siapa pun.');
    }

    public function test_baris_tanpa_perusahaan_dilaporkan(): void
    {
        DB::table('mine_operational_records')->insert([
            'company_id' => null, 'tanggal' => '2026-01-05', 'shift' => 'siang',
            'produksi_ton' => 1000, 'status' => Alur::DRAF,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $h = $this->periksa()['tanpa-pemilik'];

        $this->assertNotSame(Diagnosa::AMAN, $h['keadaan']);
        $this->assertStringContainsString('mine_operational_records', $h['nilai']);
    }

    public function test_tanpa_baris_yatim_terbaca_aman(): void
    {
        $this->assertSame(Diagnosa::AMAN, $this->keadaan('tanpa-pemilik'));
    }

    /**
     * Daftar acuan bersama memang tanpa perusahaan. Pemasangan sungguhan
     * pernah membaca 309 baris acuan sebagai GAWAT — merah yang tidak
     * pernah dapat dipadamkan, dan karena itu mengajari orang
     * mengabaikan merah.
     */
    public function test_daftar_acuan_bersama_tidak_terbaca_sebagai_yatim(): void
    {
        $this->artisan('miners:pasang')->assertSuccessful();
        $this->artisan('roster:pasang')->assertSuccessful();

        $h = $this->periksa()['tanpa-pemilik'];

        $this->assertSame(Diagnosa::AMAN, $h['keadaan']);
        $this->assertStringContainsString('daftar acuan bersama', $h['uraian']);
    }

    /** Prosedur dan berita punya pemeriksaannya sendiri — tidak dihitung dua kali. */
    public function test_prosedur_tanpa_pemilik_tidak_dihitung_dua_kali(): void
    {
        DB::table('procedures')->insert(['code' => 'SOP-X', 'title' => 'Prosedur X', 'company_id' => null,
            'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(Diagnosa::AMAN, $this->keadaan('tanpa-pemilik'));
        $this->assertSame(Diagnosa::PERHATIAN, $this->keadaan('tanpa-pemilik-lingkup'));
    }

    /** Yang sudah diputuskan milik bersama tidak lagi menunggu apa pun. */
    public function test_prosedur_milik_bersama_tidak_lagi_diperingatkan(): void
    {
        DB::table('procedures')->insert(['code' => 'SOP-X', 'title' => 'Prosedur X', 'company_id' => null,
            'bersama' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(Diagnosa::AMAN, $this->keadaan('tanpa-pemilik-lingkup'));
    }

    public function test_pengguna_tanpa_perusahaan_dilaporkan(): void
    {
        User::factory()->create(['company_id' => null, 'is_admin' => false, 'active' => true]);

        $this->assertSame(Diagnosa::PERHATIAN, $this->keadaan('pengguna-yatim'));
    }

    /** Administrator memang tidak terikat perusahaan; itu bukan temuan. */
    public function test_administrator_tanpa_perusahaan_bukan_temuan(): void
    {
        User::factory()->create(['company_id' => null, 'is_admin' => true]);

        $this->assertSame(Diagnosa::AMAN, $this->keadaan('pengguna-yatim'));
    }

    public function test_pengajuan_yang_menggantung_lama_dilaporkan(): void
    {
        $c = Company::create(['name' => 'PT A']);

        DB::table('mine_operational_records')->insert([
            'company_id' => $c->id, 'tanggal' => '2026-01-05', 'shift' => 'siang',
            'produksi_ton' => 1000, 'status' => Alur::DIAJUKAN,
            'diajukan_pada' => now()->subDays(30),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $h = $this->periksa()['tertahan'];

        $this->assertNotSame(Diagnosa::AMAN, $h['keadaan']);
        $this->assertStringContainsString('mine_operational_records', $h['nilai']);
    }

    public function test_pengajuan_yang_baru_belum_dipersoalkan(): void
    {
        $c = Company::create(['name' => 'PT A']);

        DB::table('mine_operational_records')->insert([
            'company_id' => $c->id, 'tanggal' => '2026-01-05', 'shift' => 'siang',
            'produksi_ton' => 1000, 'status' => Alur::DIAJUKAN,
            'diajukan_pada' => now()->subHours(3),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(Diagnosa::AMAN, $this->keadaan('tertahan'));
    }

    /* ---------- ketahanan ---------- */

    /**
     * Satu pemeriksaan yang meledak tidak boleh mematikan halaman yang
     * justru dibuka untuk mencari tahu apa yang rusak.
     */
    public function test_tabel_yang_hilang_tidak_mematikan_seluruh_diagnosa(): void
    {
        DB::statement('DROP TABLE failed_jobs');

        $h = $this->periksa();

        $this->assertArrayHasKey('antrean-gagal', $h);
        $this->assertSame(Diagnosa::TAK_TAHU, $h['antrean-gagal']['keadaan']);
        $this->assertGreaterThan(15, count($h), 'Pemeriksaan lain ikut berhenti.');
    }
}
