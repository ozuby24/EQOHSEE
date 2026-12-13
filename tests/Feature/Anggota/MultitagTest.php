<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\Langganan;
use App\Models\Pengaturan;
use App\Support\Iklan\Jaringan;
use App\Support\Panduan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Monetag Multitag (PASANG Update 51).
 *
 * Yang dijaga: tag ini membawa pop-under dan pesan iklan dalam halaman, jadi
 * bawaannya MATI dan hanya admin yang memasangnya per letak. Saat menyala ia
 * tercetak persis seperti yang diberikan Monetag (ditambah nonce), hanya di
 * halaman yang boleh, tidak pernah berbagi halaman terbuka dengan unit
 * AdSense, tidak pernah di halaman masuk, uang, formulir, cetak, admin, hukum,
 * dan kepercayaan, tidak bagi admin dan paket berbayar, dan dokumennya ditukar
 * masuk DAN keluar supaya skripnya tidak ikut terbawa ke halaman lain.
 */
class MultitagTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    private const SKRIP = 'quge5.com/88/tag.min.js';

    private const TAG = 'src="https://quge5.com/88/tag.min.js" data-zone="323027" data-cfasync="false"';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        config(['anggota.iklan.adsense.domain' => 'localhost']);
    }

    private function pasang(string ...$letak): void
    {
        Pengaturan::simpan(['iklan.monetag.multitag_tempat' => implode(',', $letak)]);
    }

    private function csp($res): string
    {
        return (string) $res->headers->get('Content-Security-Policy');
    }

    private function adaTag($res): bool
    {
        return str_contains((string) $res->getContent(), self::SKRIP);
    }

    private function artikel(): string
    {
        return '/panduan/'.Panduan::semua()[0]['slug'];
    }

    /** Versi Inertia yang dibawa dokumen penuh di $url. */
    private function versiDokumen(string $url): string
    {
        $html = (string) $this->get($url)->getContent();
        preg_match('#<script data-page="app" type="application/json">(.+?)</script>#s', $html, $m);

        return (string) (json_decode($m[1] ?? '{}', true)['version'] ?? '');
    }

    private function kunjungi(string $url, string $versi)
    {
        return $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => $versi]);
    }

    #[Test]
    public function mati_secara_bawaan_di_mana_pun(): void
    {
        $tamu = ['/', '/panduan', $this->artikel(), '/login', '/katalog'];
        foreach ($tamu as $url) {
            $res = $this->get($url);
            $this->assertFalse($this->adaTag($res), "Multitag tercetak di $url padahal belum dipasang.");
            $this->assertStringNotContainsString('data-zone=', (string) $res->getContent());
        }

        // CSP halaman terbuka tetap ketat.
        $this->assertStringNotContainsString("'strict-dynamic'", $this->csp($this->get('/panduan')));
        $this->assertStringNotContainsString("'strict-dynamic'", $this->csp($this->get('/')));

        // Versi dokumen tidak membawa penanda Multitag.
        $this->assertStringNotContainsString(Jaringan::VERSI_MULTITAG, $this->versiDokumen('/'));
    }

    #[Test]
    public function mati_juga_bagi_akun_gratis_di_dalam_aplikasi(): void
    {
        $u = $this->bukaDenganIklan($this->bronze());

        foreach (['/dashboard', '/smkp'] as $url) {
            $this->assertFalse($this->adaTag($this->actingAs($u)->get($url)->assertOk()), "Multitag tercetak di $url.");
        }
    }

    #[Test]
    public function halaman_terbuka_mencetak_tag_persis_seperti_dari_monetag_dengan_nonce(): void
    {
        $this->pasang('publik');

        foreach (['/', '/panduan'] as $url) {
            $res = $this->get($url)->assertOk();
            $html = (string) $res->getContent();

            $this->assertSame(1, preg_match("/'nonce-([A-Za-z0-9]+)'/", $this->csp($res), $n), "CSP $url tanpa nonce.");
            $this->assertStringContainsString('<script async nonce="'.$n[1].'" '.self::TAG.'></script>', $html,
                "Tag di $url tidak persis seperti dari Monetag.");
            $this->assertSame(1, substr_count($html, self::SKRIP), "Tag tercetak lebih dari sekali di $url.");

            // Di dalam <head>, seperti petunjuk Monetag.
            $this->assertLessThan(strpos($html, '</head>'), strpos($html, self::SKRIP));

            // CSP dilonggarkan untuk dokumen ini, dan nonce-nya sama dengan nonce tag.
            $this->assertStringContainsString("'strict-dynamic'", $this->csp($res));
        }
    }

    #[Test]
    public function tulisan_dengan_unit_adsense_tidak_pernah_berbagi_halaman_dengan_multitag(): void
    {
        $this->pasang('publik', 'aplikasi');

        // AdSense untuk pengunjung menyala (bawaan): tulisan memuat unit AdSense, jadi tanpa Multitag.
        $res = $this->get($this->artikel())->assertOk();
        $this->assertStringContainsString('adsbygoogle.js', (string) $res->getContent());
        $this->assertFalse($this->adaTag($res), 'Multitag berbagi halaman dengan unit AdSense.');

        // AdSense untuk pengunjung dimatikan: tulisan kembali memakai Multitag.
        Pengaturan::simpan(['iklan.adsense.publik' => '0']);
        $res = $this->get($this->artikel())->assertOk();
        $this->assertStringNotContainsString('adsbygoogle.js', (string) $res->getContent());
        $this->assertTrue($this->adaTag($res));
        $this->assertStringContainsString("'strict-dynamic'", $this->csp($res));
    }

    #[Test]
    public function tidak_pernah_di_halaman_masuk_uang_hukum_kepercayaan_atau_pencarian(): void
    {
        $this->pasang('publik', 'aplikasi');

        foreach (['/login', '/register', '/katalog', '/harga', '/tentang', '/hubungi-kami', '/kebijakan-redaksi',
                  '/syarat-layanan', '/kebijakan-privasi', '/privacy-policy', '/panduan?cari=helm'] as $url) {
            $res = $this->get($url);
            $this->assertFalse($this->adaTag($res), "Multitag tercetak di $url.");
            $this->assertStringNotContainsString("'strict-dynamic'", $this->csp($res), "CSP $url dilonggarkan tanpa Multitag.");
        }
    }

    #[Test]
    public function akun_gratis_tidak_dipasangi_di_halaman_uang_akun_formulir_dan_pencarian(): void
    {
        $this->pasang('publik', 'aplikasi');
        $u = $this->bukaDenganIklan($this->bronze());

        foreach (['/harga', '/langganan', '/profile', '/smkp?cari=Budi', route('hazard.create'), '/panduan?cari=helm'] as $url) {
            $res = $this->actingAs($u)->get($url);
            $this->assertFalse($this->adaTag($res), "Multitag tercetak di $url.");
        }
    }

    #[Test]
    public function aplikasi_hanya_untuk_akun_gratis_di_halaman_yang_boleh_beriklan(): void
    {
        $this->pasang('aplikasi');
        $u = $this->bukaDenganIklan($this->bronze());

        foreach (['/dashboard', '/smkp'] as $url) {
            $res = $this->actingAs($u)->get($url)->assertOk();

            $this->assertTrue($this->adaTag($res), "Multitag tidak tercetak di $url.");
            $this->assertSame(1, preg_match("/'nonce-([A-Za-z0-9]+)'/", $this->csp($res), $n));
            $this->assertStringContainsString('<script async nonce="'.$n[1].'" '.self::TAG.'></script>', (string) $res->getContent());
            $this->assertStringContainsString("'strict-dynamic'", $this->csp($res));
        }
    }

    #[Test]
    public function berbayar_uji_coba_dan_admin_tidak_pernah_dipasangi_juga_di_pratinjau(): void
    {
        $this->pasang('publik', 'aplikasi');

        foreach ([$this->pelanggan('SILVER'), $this->pelanggan('GOLD', Langganan::UJI_COBA), $this->admin()] as $u) {
            foreach (['/dashboard', '/panduan'] as $url) {
                $res = $this->actingAs($u)->withSession([Jaringan::PRATINJAU => true])->get($url)->assertOk();
                $this->assertFalse($this->adaTag($res), "Multitag tercetak di $url bagi akun yang tidak boleh melihat iklan.");
            }
        }
    }

    #[Test]
    public function halaman_terbuka_untuk_akun_gratis_dan_tidak_untuk_berbayar(): void
    {
        $this->pasang('publik');

        $this->assertTrue($this->adaTag($this->actingAs($this->bukaDenganIklan($this->bronze()))->get('/panduan')->assertOk()));
        $this->assertFalse($this->adaTag($this->actingAs($this->pelanggan('SILVER'))->get('/panduan')->assertOk()));
    }

    #[Test]
    public function letak_publik_tidak_memasang_di_dalam_aplikasi_dan_sebaliknya(): void
    {
        $this->pasang('publik');
        $this->assertFalse($this->adaTag($this->actingAs($this->bukaDenganIklan($this->bronze()))->get('/dashboard')->assertOk()));

        $this->pasang('aplikasi');
        $this->assertFalse($this->adaTag($this->actingAs($this->bukaDenganIklan($this->bronze()))->get('/panduan')->assertOk()));
    }

    #[Test]
    public function letak_aplikasi_tidak_memasang_di_halaman_terbuka_bagi_tamu(): void
    {
        $this->pasang('aplikasi');

        foreach (['/', '/panduan', $this->artikel()] as $url) {
            $this->assertFalse($this->adaTag($this->get($url)), "Multitag tercetak di $url padahal hanya letak aplikasi dipilih.");
        }
    }

    #[Test]
    public function domain_di_luar_daftar_tidak_dipasangi(): void
    {
        $this->pasang('publik');
        Pengaturan::simpan(['iklan.adsense.domain' => 'contoh.id']);

        $this->assertFalse($this->adaTag($this->get('/panduan')));
        $this->assertFalse($this->adaTag($this->get('/')));
    }

    #[Test]
    public function tag_yang_tidak_sah_tidak_pernah_dicetak(): void
    {
        $this->pasang('publik');

        foreach (['iklan.monetag.multitag_skrip' => 'http://quge5.com/88/tag.min.js',
                  'iklan.monetag.multitag_zona'  => 'abc'] as $kunci => $nilai) {
            Pengaturan::simpan([$kunci => $nilai]);
            $this->assertFalse($this->adaTag($this->get('/panduan')), "Tag tidak sah ($kunci) tetap dicetak.");
            Pengaturan::simpan([$kunci => null]);
        }

        $this->assertTrue($this->adaTag($this->get('/panduan')), 'Tag bawaan kembali tercetak setelah isian dikosongkan.');
    }

    #[Test]
    public function alamat_skrip_dan_zona_divalidasi_ketat(): void
    {
        foreach ([
            'https://quge5.com/88/tag.min.js',
            'https://quge5.com/tag.min.js',
            'https://cdn.contoh-monetag.com/9/tag.min.js',
        ] as $sah) {
            $this->assertTrue(Jaringan::skripMultitagSah($sah), "$sah seharusnya sah.");
        }

        foreach ([
            '', 'http://quge5.com/88/tag.min.js', '//quge5.com/88/tag.min.js', 'javascript:alert(1)',
            'https://quge5.com:8443/88/tag.min.js', 'https://user:sandi@quge5.com/88/tag.min.js',
            'https://quge5.com/88/tag.min.js?x=1', 'https://quge5.com/88/tag.min.js#x',
            'https://quge5.com/88/skrip-lain.js', 'https://quge5.com/88/tag.min.js/lagi', 'https://quge5.com/../tag.min.js',
            'https://1.2.3.4/88/tag.min.js', 'https://localhost/88/tag.min.js',
            'https://quge5.com"onload="x/88/tag.min.js', "https://quge5.com/88/tag.min.js\n<script>",
            'https://quge5.com/12345/tag.min.js', "https://quge5.com/88/tag.min.js\n",
        ] as $tidak) {
            $this->assertFalse(Jaringan::skripMultitagSah($tidak), "$tidak seharusnya ditolak.");
        }

        $this->assertTrue(Jaringan::zonaMultitagSah('323027'));
        foreach (['', '12', '12ab', '1234567890123', '323027 ', "323027\n", '-323027'] as $tidak) {
            $this->assertFalse(Jaringan::zonaMultitagSah($tidak), "Zona '$tidak' seharusnya ditolak.");
        }
    }

    #[Test]
    public function dokumen_ditukar_masuk_dan_keluar_halaman_ber_multitag(): void
    {
        $this->pasang('publik');

        // Tamu: halaman masuk = dokumen ketat; ke halaman depan (ber-Multitag) dimuat penuh.
        $ketat = $this->versiDokumen('/login');
        $this->assertStringEndsNotWith(Jaringan::VERSI_MULTITAG, $ketat);
        $this->kunjungi('/', $ketat)->assertStatus(409)->assertHeader('X-Inertia-Location', url('/'));

        // Dokumen halaman depan membawa penanda; kembali ke halaman masuk juga memuat dokumen baru,
        // supaya skrip, pop-under, dan pesan iklannya tidak ikut ke formulir masuk.
        $mt = $this->versiDokumen('/');
        $this->assertStringEndsWith(Jaringan::VERSI_MULTITAG, $mt);
        $this->kunjungi('/login', $mt)->assertStatus(409)->assertHeader('X-Inertia-Location', url('/login'));
        $this->kunjungi('/', $mt)->assertOk()->assertHeader('X-Inertia', 'true');
    }

    #[Test]
    public function akun_gratis_keluar_dari_halaman_ber_multitag_ke_halaman_uang_memuat_dokumen_baru(): void
    {
        $this->pasang('aplikasi');
        $this->actingAs($this->bukaDenganIklan($this->bronze()));

        // Dari halaman tanpa iklan ke halaman beriklan: dimuat penuh (aturan Update 34, tidak berubah).
        $ketat = $this->versiDokumen('/langganan');
        $this->assertStringNotContainsString(Jaringan::VERSI_MULTITAG, $ketat);
        $this->kunjungi('/dashboard', $ketat)->assertStatus(409);

        // Dokumen beriklan DAN ber-Multitag: penanda berurutan +iklan lalu +mt.
        $ganda = $this->versiDokumen('/dashboard');
        $this->assertStringEndsWith(Jaringan::VERSI.Jaringan::VERSI_MULTITAG, $ganda);

        // Antar halaman beriklan: tanpa muat ulang. Ke halaman uang: dokumen baru, tanpa Multitag.
        $this->kunjungi('/smkp', $ganda)->assertOk()->assertHeader('X-Inertia', 'true');
        $this->kunjungi('/harga', $ganda)->assertStatus(409)->assertHeader('X-Inertia-Location', url('/harga'));

        $baru = $this->versiDokumen('/harga');
        $this->assertStringNotContainsString(Jaringan::VERSI_MULTITAG, $baru);
        $this->assertFalse($this->adaTag($this->get('/harga')));
    }

    #[Test]
    public function tanpa_multitag_perilaku_dokumen_beriklan_tidak_berubah(): void
    {
        $this->actingAs($this->bukaDenganIklan($this->bronze()));

        $iklan = $this->versiDokumen('/dashboard');
        $this->assertStringEndsWith(Jaringan::VERSI, $iklan);
        $this->assertStringNotContainsString(Jaringan::VERSI_MULTITAG, $iklan);

        // Keluar dari dokumen beriklan ke halaman uang tetap kunjungan biasa (hanya Multitag yang dua arah).
        $this->kunjungi('/harga', $iklan)->assertOk()->assertHeader('X-Inertia', 'true');
    }

    #[Test]
    public function admin_memilih_letak_dan_tag_divalidasi(): void
    {
        $a = $this->admin();
        $url = '/admin/monetisasi/pengaturan/iklan';

        $this->actingAs($this->bukaDenganIklan($this->bronze()))->post($url, ['monetag_multitag_tempat' => ['publik']])->assertForbidden();
        $this->assertNull(Pengaturan::ambil('iklan.monetag.multitag_tempat'));

        // Form sungguhan selalu mengirim daftar domain AdSense; tanpanya domain tersimpan kosong.
        $domain = ['adsense_domain' => 'localhost'];

        $this->actingAs($a)->post($url, $domain + [
            'monetag_multitag_tempat' => ['publik'],
            'monetag_multitag_skrip'  => 'https://quge5.com/88/tag.min.js',
            'monetag_multitag_zona'   => '323027',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('publik', Pengaturan::ambil('iklan.monetag.multitag_tempat'));
        $this->assertSame('https://quge5.com/88/tag.min.js', Pengaturan::ambil('iklan.monetag.multitag_skrip'));
        $this->assertSame('323027', Pengaturan::ambil('iklan.monetag.multitag_zona'));

        $this->get('/admin/monetisasi/pengaturan')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/MonetisasiPengaturan')
                ->where('monetag.multitag.tempat', ['publik'])
                ->where('monetag.multitag.siap', true)
                ->where('monetag.multitag.hostCocok', true)
                ->where('monetag.multitag.zona', '323027')
                ->where('monetag.multitag.bawaan.zona', '323027'));

        // Isian yang tidak sah ditolak dan tidak menyentuh yang sudah tersimpan.
        $this->post($url, ['monetag_multitag_tempat' => ['publik'], 'monetag_multitag_skrip' => 'http://quge5.com/88/tag.min.js'])
            ->assertSessionHasErrors('monetag_multitag_skrip');
        $this->post($url, ['monetag_multitag_tempat' => ['publik'], 'monetag_multitag_skrip' => 'https://contoh.id/skrip-lain.js'])
            ->assertSessionHasErrors('monetag_multitag_skrip');
        $this->post($url, ['monetag_multitag_tempat' => ['publik'], 'monetag_multitag_zona' => 'abc'])
            ->assertSessionHasErrors('monetag_multitag_zona');
        $this->post($url, ['monetag_multitag_tempat' => ['semua-halaman']])
            ->assertSessionHasErrors('monetag_multitag_tempat.0');
        $this->assertSame('https://quge5.com/88/tag.min.js', Pengaturan::ambil('iklan.monetag.multitag_skrip'));

        // Form lama yang tidak mengirim letak Multitag tidak mematikannya diam-diam.
        $this->post($url, $domain + ['adsense_aktif' => true])->assertSessionHasNoErrors();
        $this->assertSame('publik', Pengaturan::ambil('iklan.monetag.multitag_tempat'));

        // Daftar kosong yang dikirim sengaja = mati.
        $this->postJson($url, $domain + ['monetag_multitag_tempat' => []])->assertRedirect();
        $this->assertSame('', Pengaturan::ambil('iklan.monetag.multitag_tempat'));
        $this->get('/admin/monetisasi/pengaturan')
            ->assertInertia(fn ($p) => $p->where('monetag.multitag.siap', false)->where('monetag.multitag.tempat', []));
    }

    #[Test]
    public function admin_diberi_tahu_bila_domain_tidak_cocok(): void
    {
        Pengaturan::simpan(['iklan.adsense.domain' => 'contoh.id']);

        $this->actingAs($this->admin())->post('/admin/monetisasi/pengaturan/iklan', ['monetag_multitag_tempat' => ['publik']])
            ->assertSessionHas('ok', fn ($v) => str_contains((string) $v, 'Multitag tidak dipasang di sini'));
    }

    #[Test]
    public function berkas_sw_js_di_akar_cocok_dengan_yang_ditunjukkan_admin(): void
    {
        $isi = (string) file_get_contents(public_path('sw.js'));
        $this->assertSame(1, preg_match('/"zoneId"\s*:\s*(\d+)/', $isi, $m), 'sw.js tidak memuat zoneId.');

        $this->actingAs($this->admin())->get('/admin/monetisasi/pengaturan')
            ->assertInertia(fn ($p) => $p->where('monetag.multitag.swAda', true)->where('monetag.multitag.swZona', $m[1]));
    }

    #[Test]
    public function kebijakan_privasi_menyebut_monetag_hanya_bila_multitag_menyala(): void
    {
        foreach (['/kebijakan-privasi', '/privacy-policy'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Monetag Multitag', false);
        }

        $this->get('/kebijakan-privasi')->assertSee('pernah tampil di daftar tulisan Panduan, halaman Tentang', false);
        $this->get('/privacy-policy')->assertSee('never on the Panduan index or the About, Contact,', false);

        // Hanya di dalam aplikasi: Monetag disebut, janji untuk halaman terbuka tetap.
        $this->pasang('aplikasi');
        $this->get('/kebijakan-privasi')->assertSee('Monetag Multitag sedang menyala', false)
            ->assertSee('halaman beriklan pada akun paket gratis', false)
            ->assertSee('pernah tampil di daftar tulisan Panduan, halaman Tentang', false);
        $this->get('/privacy-policy')->assertSee('Monetag Multitag is switched on', false)
            ->assertSee('never on the Panduan index or the About, Contact,', false);

        // Di halaman terbuka: janji "tidak pernah di daftar Panduan" tidak boleh lagi tertulis.
        $this->pasang('publik');
        $this->get('/kebijakan-privasi')->assertSee('Monetag Multitag sedang menyala', false)
            ->assertSee('halaman depan, daftar Panduan, dan tulisan Panduan', false)
            ->assertDontSee('daftar tulisan Panduan, halaman Tentang', false);
        $this->get('/privacy-policy')->assertSee('Monetag Multitag is switched on', false)
            ->assertDontSee('never on the Panduan index', false);

        // Domain di luar daftar: tidak ada Multitag, jadi tidak disebut.
        Pengaturan::simpan(['iklan.adsense.domain' => 'contoh.id']);
        $this->get('/kebijakan-privasi')->assertDontSee('Monetag Multitag', false);
    }
}
