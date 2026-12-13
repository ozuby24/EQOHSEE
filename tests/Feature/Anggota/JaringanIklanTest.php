<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\Langganan;
use App\Models\{Company, Pengaturan, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Google AdSense & Monetag (PASANG Update 29).
 *
 * Yang dijaga: skrip iklan hanya untuk akun yang memang diperlihatkan iklan
 * dan hanya di halaman yang boleh; CSP dilonggarkan untuk dokumen itu saja;
 * paket berbayar dan admin tidak pernah tersentuh.
 */
class JaringanIklanTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    private const SKRIP = 'pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-6858235159169781';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        config([
            'anggota.iklan.adsense.domain' => 'localhost',
            'anggota.iklan.adsense.slot' => '1234567890',
            'anggota.iklan.monetag.tautan' => 'https://monetag.contoh/dl/abc',
        ]);
    }

    private function csp($res): string
    {
        return (string) $res->headers->get('Content-Security-Policy');
    }

    private function skripDimuat($res): bool
    {
        return str_contains((string) $res->getContent(), self::SKRIP);
    }

    #[Test]
    public function kode_adsense_bawaan_adalah_milik_eqohsee(): void
    {
        $this->assertSame('ca-pub-6858235159169781', config('anggota.iklan.adsense.client'));
    }

    #[Test]
    public function bronze_memuat_skrip_di_halaman_modul_dengan_csp_khusus_dokumen_itu(): void
    {
        $u = $this->bukaDenganIklan($this->bronze());

        foreach (['/dashboard', '/smkp'] as $url) {
            $res = $this->actingAs($u)->get($url)->assertOk();

            $this->assertTrue($this->skripDimuat($res), "Skrip AdSense tidak dimuat di $url.");
            $csp = $this->csp($res);
            $this->assertStringContainsString("'strict-dynamic'", $csp);
            $this->assertStringContainsString("worker-src 'self'", $csp);
            $this->assertMatchesRegularExpression('/frame-src [^;]*https:/', $csp);

            // Nonce skrip AdSense sama dengan nonce CSP; pramuat Vite membawanya juga.
            preg_match("/'nonce-([A-Za-z0-9]+)'/", $csp, $n);
            $this->assertStringContainsString('async nonce="'.$n[1].'"', $res->getContent());
            $this->assertStringContainsString('<meta property="csp-nonce" nonce="'.$n[1].'">', $res->getContent());
            $this->assertStringContainsString('name="google-adsense-account" content="ca-pub-6858235159169781"', $res->getContent());
        }

        $prop = $this->actingAs($u)->get('/smkp')->inertiaProps('iklanJaringan');
        $this->assertSame('1234567890', $prop['adsense']['slot']);
        $this->assertSame(route('harga'), $prop['hilangkan']);
    }

    #[Test]
    public function berbayar_uji_coba_dan_admin_tidak_pernah_memuat_skrip(): void
    {
        foreach ([$this->pelanggan('SILVER'), $this->pelanggan('GOLD', Langganan::UJI_COBA), $this->admin()] as $u) {
            $res = $this->actingAs($u)->get('/dashboard')->assertOk();

            $this->assertFalse($this->skripDimuat($res));
            $this->assertStringNotContainsString("'strict-dynamic'", $this->csp($res));
            $this->assertDoesNotMatchRegularExpression('/script-src [^;]*https:/', $this->csp($res));
            $this->assertNull($res->inertiaProps('iklanJaringan'));
        }
    }

    #[Test]
    public function halaman_uang_akun_formulir_dan_pencarian_tidak_beriklan(): void
    {
        $u = $this->bukaDenganIklan($this->bronze());

        foreach (['/harga', '/langganan', '/profile', '/smkp?cari=Budi'] as $url) {
            $res = $this->actingAs($u)->get($url);
            $this->assertFalse($this->skripDimuat($res), "Skrip AdSense dimuat di $url.");
            $this->assertStringNotContainsString("'strict-dynamic'", $this->csp($res));
        }

        $prop = $this->actingAs($u)->get('/smkp?cari=Budi')->inertiaProps('iklanJaringan');
        $this->assertNull($prop['adsense'] ?? null);
    }

    #[Test]
    public function dedicated_hanya_akun_perusahaan_demo_dan_tidak_di_formulir(): void
    {
        config(['anggota.mode' => 'dedicated']);

        $demo = $this->bukaDenganIklan($this->bronze());
        $this->assertTrue($this->skripDimuat($this->actingAs($demo)->get('/dashboard')));
        $this->assertFalse($this->skripDimuat($this->actingAs($demo)->get(route('hazard.create'))),
            'Formulir isian tidak boleh beriklan.');
        $this->assertNull($this->actingAs($demo)->get('/dashboard')->inertiaProps('iklanJaringan')['hilangkan']);

        $c = Company::create(['name' => 'PT Pelanggan Dedicated', 'code' => 'PD', 'demo' => false]);
        $pelanggan = User::factory()->create(['company_id' => $c->id, 'email_verified_at' => now()]);
        $pelanggan->forceFill(['tur_selesai_pada' => now()])->save();
        $this->assertFalse($this->skripDimuat($this->actingAs($pelanggan)->get('/dashboard')));
    }

    #[Test]
    public function pengunjung_hanya_di_tulisan_panduan_dan_dapat_dimatikan(): void
    {
        /* Update 48: halaman depan tidak lagi beriklan. Bagi peninjau AdSense,
           halaman pemasaran produk sendiri bukan isi penerbit. Yang boleh
           hanya tulisan Panduan, yang memang bacaan. */
        $artikel = '/panduan/'.\App\Support\Panduan::semua()[0]['slug'];

        $this->assertTrue($this->skripDimuat($this->get($artikel)));

        foreach (['/', '/katalog', '/panduan', '/tentang', '/hubungi-kami', '/kebijakan-redaksi',
                  '/syarat-layanan', '/kebijakan-privasi', '/login', '/register'] as $url) {
            $this->assertFalse($this->skripDimuat($this->get($url)), "Skrip AdSense dimuat di $url.");
        }

        Pengaturan::simpan(['iklan.adsense.publik' => '0']);
        $this->assertFalse($this->skripDimuat($this->get($artikel)));
    }

    #[Test]
    public function domain_lain_tidak_memuat_apa_pun(): void
    {
        config(['anggota.iklan.adsense.domain' => 'eqohsee.id']);

        $res = $this->actingAs($this->bukaDenganIklan($this->bronze()))->get('/dashboard');
        $this->assertFalse($this->skripDimuat($res));
        $this->assertStringNotContainsString('google-adsense-account', $res->getContent());
        $this->get('/ads.txt')->assertNotFound();
    }

    #[Test]
    public function ads_txt_dan_robots_untuk_perayap_adsense(): void
    {
        $this->get('/ads.txt')->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('google.com, pub-6858235159169781, DIRECT, f08c47fec0942fa0', false);

        Pengaturan::simpan(['iklan.adsense.ads_txt' => 'contoh.com, 999, RESELLER']);
        $this->assertStringContainsString("contoh.com, 999, RESELLER\n", $this->get('/ads.txt')->getContent());

        $robots = $this->get('/robots.txt')->getContent();
        $this->assertStringContainsString("User-agent: Mediapartners-Google\nDisallow:\n", $robots);
        $this->assertStringContainsString('User-agent: *', $robots);
    }

    #[Test]
    public function klik_sponsor_dihitung_sekali_per_menit_lalu_dialihkan(): void
    {
        $u = $this->bukaDenganIklan($this->bronze());

        $prop = $this->actingAs($u)->get('/dashboard')->inertiaProps('iklanJaringan');
        $this->assertSame(route('sponsor.klik', 'dasbor'), $prop['monetag']['tautan']['dasbor']);

        $this->actingAs($u)->get('/sponsor/dasbor')->assertRedirect('https://monetag.contoh/dl/abc');
        $this->actingAs($u)->get('/sponsor/dasbor')->assertRedirect('https://monetag.contoh/dl/abc');

        $this->assertSame(1, (int) DB::table('iklan_klik_harian')->where('tempat', 'dasbor')->value('klik'));
        // Tanpa data pengguna — hanya agregat harian.
        $this->assertSame(['id', 'tanggal', 'jaringan', 'tempat', 'klik', 'created_at', 'updated_at'],
            array_keys((array) DB::table('iklan_klik_harian')->first()));
    }

    #[Test]
    public function klik_sponsor_ditolak_untuk_akun_dan_tempat_yang_tidak_berhak(): void
    {
        $this->actingAs($this->pelanggan('SILVER'))->get('/sponsor/dasbor')->assertRedirect(route('dashboard'));

        Pengaturan::simpan(['iklan.monetag.tempat' => 'kursus']);
        $this->actingAs($this->bukaDenganIklan($this->bronze()))->get('/sponsor/dasbor')->assertRedirect(route('dashboard'));
        $this->actingAs($this->bukaDenganIklan($this->bronze()))->get('/sponsor/entah')->assertRedirect(route('dashboard'));

        $this->assertSame(0, DB::table('iklan_klik_harian')->count());
    }

    #[Test]
    public function tautan_monetag_yang_bukan_https_tidak_pernah_dipakai(): void
    {
        config(['anggota.iklan.monetag.tautan' => 'javascript:alert(1)']);

        $prop = $this->actingAs($this->bukaDenganIklan($this->bronze()))->get('/dashboard')->inertiaProps('iklanJaringan');
        $this->assertNull($prop['monetag']);
        $this->actingAs($this->bukaDenganIklan($this->bronze()))->get('/sponsor/dasbor')->assertRedirect(route('dashboard'));
    }

    #[Test]
    public function masuk_lewat_inertia_memuat_ulang_dokumen_penuh(): void
    {
        $u = User::factory()->create(['company_id' => $this->demo->id, 'email_verified_at' => now(), 'password' => bcrypt('Rahasia-123!')]);

        $this->withHeaders(['X-Inertia' => 'true'])
            ->post('/login', ['email' => $u->email, 'password' => 'Rahasia-123!'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location');

        $this->assertAuthenticatedAs($u);
    }
}
