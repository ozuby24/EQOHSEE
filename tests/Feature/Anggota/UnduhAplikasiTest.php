<?php

namespace Tests\Feature\Anggota;

use App\Models\Pengaturan;
use App\Support\Aplikasi\Unduhan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unduhan aplikasi Android dan gerbang iklannya (PASANG Update 54).
 *
 * Yang dijaga: gerbang MATI secara bawaan; saat menyala, berkas hanya
 * keluar sesudah waktu tayangan sponsor benar-benar berlalu (diperiksa
 * server, bukan hitung mundur peramban); admin dan paket berbayar tidak
 * pernah melihatnya; halaman unduhan tidak pernah memuat AdSense; dan
 * Multitag hanya tercetak di halaman itu ketika gerbangnya menyala.
 */
class UnduhAplikasiTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    private const SKRIP = 'quge5.com/88/tag.min.js';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        config(['anggota.iklan.adsense.domain' => 'localhost']);
        Storage::fake(Unduhan::DISK);
    }

    private function apk(string $nama = 'app-arm64-v8a-release.apk'): UploadedFile
    {
        $jalur = tempnam(sys_get_temp_dir(), 'apk');
        file_put_contents($jalur, "PK\x03\x04".Str::random(2048));

        return new UploadedFile($jalur, $nama, 'application/vnd.android.package-archive', null, true);
    }

    private function unggah(array $tambah = []): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/aplikasi', ['apk' => $this->apk(), 'versi' => '1.1.0'] + $tambah)
            ->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
    }

    #[Test]
    public function halaman_terbuka_tanpa_berkas_menyatakan_belum_tersedia(): void
    {
        $this->get('/aplikasi')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Aplikasi/Unduh')
                ->where('rilis.tersedia', false)->where('gerbang', null));

        $this->get('/aplikasi/unduh')->assertRedirect('/aplikasi');
    }

    #[Test]
    public function admin_mengunggah_apk_dan_sha_dihitung_server(): void
    {
        $this->unggah();

        $r = Unduhan::rilis();
        $this->assertSame('berkas', $r['sumber']);
        $this->assertSame('EQOHSEE-1.1.0.apk', $r['nama']);
        $this->assertSame(hash('sha256', Storage::disk(Unduhan::DISK)->get($r['berkas'])), $r['sha256']);
        $this->assertStringStartsWith(Unduhan::FOLDER.'/', $r['berkas']);
    }

    #[Test]
    public function berkas_bukan_apk_ditolak(): void
    {
        $palsu = UploadedFile::fake()->createWithContent('EQOHSEE.apk', '<?php echo 1;');

        $this->actingAs($this->admin())->post('/admin/aplikasi', ['apk' => $palsu])
            ->assertSessionHasErrors('apk');

        $this->assertNull(Unduhan::rilis()['sumber']);
    }

    #[Test]
    public function tanpa_gerbang_berkas_langsung_terunduh_tanpa_iklan(): void
    {
        $this->unggah();

        $res = $this->get('/aplikasi')->assertOk();
        $res->assertInertia(fn ($p) => $p->where('rilis.tersedia', true)->where('gerbang', null));
        $this->assertStringNotContainsString(self::SKRIP, (string) $res->getContent());
        $this->assertStringNotContainsString("'strict-dynamic'", (string) $res->headers->get('Content-Security-Policy'));

        $unduh = $this->get('/aplikasi/unduh')->assertOk();
        $this->assertStringContainsString('EQOHSEE-1.1.0.apk', (string) $unduh->headers->get('Content-Disposition'));
    }

    #[Test]
    public function gerbang_menahan_berkas_sampai_waktu_tayangan_berlalu(): void
    {
        $this->unggah(['gerbang' => '1', 'detik' => 10, 'langkah' => 2]);

        $res = $this->get('/aplikasi')->assertOk();
        $res->assertInertia(fn ($p) => $p->where('gerbang.detik', 10)->where('gerbang.langkah', 2));

        // Multitag tercetak di halaman ini, CSP dilonggarkan, dan tidak ada AdSense.
        $html = (string) $res->getContent();
        $this->assertStringContainsString(self::SKRIP, $html);
        $this->assertStringNotContainsString('adsbygoogle', $html);
        $this->assertStringContainsString("'strict-dynamic'", (string) $res->headers->get('Content-Security-Policy'));

        // Berkas belum boleh diambil, dan izin terlalu cepat ditolak.
        $this->get('/aplikasi/unduh')->assertRedirect('/aplikasi');
        $this->postJson('/aplikasi/izin')->assertStatus(422)->assertJson(['ok' => false]);
        $this->get('/aplikasi/unduh')->assertRedirect('/aplikasi');

        // Sesudah waktunya berlalu: izin diberikan, berkas terbuka.
        $this->travel(Unduhan::detikMinimum() + 1)->seconds();
        $this->postJson('/aplikasi/izin')->assertOk()->assertJson(['ok' => true]);
        $this->get('/aplikasi/unduh')->assertOk();

        // Izin kedaluwarsa.
        $this->travel(Unduhan::IZIN_MENIT + 1)->minutes();
        $this->get('/aplikasi/unduh')->assertRedirect('/aplikasi');
    }

    #[Test]
    public function admin_dan_paket_berbayar_tidak_melihat_gerbang(): void
    {
        $this->unggah(['gerbang' => '1']);

        foreach ([$this->admin(), $this->pelanggan('SILVER')] as $u) {
            $res = $this->actingAs($u)->get('/aplikasi')->assertOk();
            $res->assertInertia(fn ($p) => $p->where('gerbang', null));
            $this->assertStringNotContainsString(self::SKRIP, (string) $res->getContent());
            $this->actingAs($u)->get('/aplikasi/unduh')->assertOk();
        }

        // Akun paket gratis melihatnya, seperti pengunjung.
        $this->actingAs($this->bronze())->get('/aplikasi')
            ->assertInertia(fn ($p) => $p->where('gerbang.langkah', Unduhan::LANGKAH_BAWAAN));
    }

    #[Test]
    public function tautan_berkas_dialihkan_hanya_yang_https(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/aplikasi', ['tautan' => 'http://contoh.test/a.apk'])
            ->assertSessionHasErrors('tautan');

        $this->actingAs($admin)->post('/admin/aplikasi', ['tautan' => 'https://contoh.test/EQOHSEE.apk'])
            ->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();

        $this->get('/aplikasi/unduh')->assertRedirect('https://contoh.test/EQOHSEE.apk');
    }

    #[Test]
    public function halaman_admin_dan_menu_tersedia(): void
    {
        $this->actingAs($this->admin())->get('/admin/aplikasi')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/Aplikasi')->where('gerbang.aktif', false));

        $this->actingAs($this->bronze())->get('/admin/aplikasi')->assertForbidden();
    }

    #[Test]
    public function hapus_berkas_mengosongkan_rilis(): void
    {
        $this->unggah();
        $berkas = Unduhan::rilis()['berkas'];

        $this->actingAs($this->admin())->delete('/admin/aplikasi/berkas')->assertSessionHasNoErrors();

        Storage::disk(Unduhan::DISK)->assertMissing($berkas);
        $this->assertNull(Unduhan::rilis()['sumber']);
        $this->assertNull(Pengaturan::ambil('aplikasi.apk.berkas'));
    }
}
