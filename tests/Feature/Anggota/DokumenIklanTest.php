<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\Langganan;
use App\Support\Iklan\Jaringan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Dokumen beriklan dan diagnosis unit AdSense (PASANG Update 34).
 *
 * Yang dijaga: sesi Bronze yang dibuka dari halaman tanpa iklan berpindah
 * ke dokumen beriklan pada halaman beriklan pertamanya — sekali, sebelum
 * controller berjalan — tanpa melonggarkan CSP halaman uang, akun,
 * formulir, atau akun tanpa iklan; dan keadaan unit dari peramban tercatat
 * sebagai agregat harian yang menerangkan "kenapa iklan tidak muncul".
 */
class DokumenIklanTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        config(['anggota.iklan.adsense.domain' => 'localhost']);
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
    public function sesi_dari_halaman_tanpa_iklan_pindah_ke_dokumen_beriklan_sekali(): void
    {
        $this->actingAs($this->bukaDenganIklan($this->bronze()));

        // Sesi dibuka dari Langganan: dokumen tanpa iklan, CSP tetap ketat.
        $res = $this->get('/langganan')->assertOk();
        $this->assertStringNotContainsString("'strict-dynamic'", (string) $res->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('name="eq-iklan"', (string) $res->getContent());
        $ketat = $this->versiDokumen('/langganan');
        $this->assertStringEndsNotWith(Jaringan::VERSI, $ketat);

        // Halaman tanpa iklan berikutnya tetap kunjungan Inertia biasa.
        $this->kunjungi('/harga', $ketat)->assertOk()->assertHeader('X-Inertia', 'true');

        // Halaman beriklan pertama: dimuat penuh.
        $this->kunjungi('/dashboard', $ketat)->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/dashboard'));

        // Dokumen penuhnya beriklan: skrip, penanda, CSP iklan, versi berakhiran.
        $res = $this->get('/dashboard')->assertOk();
        $this->assertStringContainsString('pagead2.googlesyndication.com/pagead/js/adsbygoogle.js', (string) $res->getContent());
        $this->assertStringContainsString('<meta name="eq-iklan" content="adsense">', (string) $res->getContent());
        $this->assertStringContainsString("'strict-dynamic'", (string) $res->headers->get('Content-Security-Policy'));
        $iklan = $this->versiDokumen('/dashboard');
        $this->assertStringEndsWith(Jaringan::VERSI, $iklan);

        // Sesudahnya tidak ada muat ulang lagi, ke halaman mana pun.
        foreach (['/smkp', '/langganan', '/harga', '/dashboard'] as $url) {
            $this->kunjungi($url, $iklan)->assertOk()->assertHeader('X-Inertia', 'true');
        }
    }

    #[Test]
    public function akun_tanpa_iklan_tidak_pernah_dimuat_ulang(): void
    {
        foreach ([$this->pelanggan('SILVER'), $this->pelanggan('GOLD', Langganan::UJI_COBA), $this->admin()] as $u) {
            $this->actingAs($u);
            $versi = $this->versiDokumen('/dashboard');
            $this->assertStringEndsNotWith(Jaringan::VERSI, $versi);
            $this->kunjungi('/smkp', $versi)->assertOk();
        }
    }

    #[Test]
    public function layar_terkunci_beriklan_tanpa_skrip(): void
    {
        $this->actingAs($this->bukaDenganIklan($this->bronze()));

        // Modul di luar paket: layar Terkunci di alamat modul. Dokumennya
        // beriklan (CSP & penanda), tetapi skripnya tidak tercetak di layar itu.
        $res = $this->get('/hazard')->assertStatus(402);
        $this->assertStringContainsString('<meta name="eq-iklan" content="adsense">', (string) $res->getContent());
        $this->assertStringNotContainsString('pagead2.googlesyndication.com/pagead/js/adsbygoogle.js', (string) $res->getContent());
        $this->assertStringContainsString("'strict-dynamic'", (string) $res->headers->get('Content-Security-Policy'));
    }

    #[Test]
    public function admin_dapat_mempratinjau_iklan_uji_tanpa_terhitung(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        // Bawaan: admin tidak pernah melihat iklan.
        $this->assertNull($this->get('/dashboard')->inertiaProps('iklanJaringan'));

        $this->post('/iklan/pratinjau')->assertSessionHas('ok');
        $prop = $this->get('/dashboard')->inertiaProps('iklanJaringan');
        $this->assertTrue($prop['adsense']['uji']);
        $res = $this->get('/dashboard');
        $this->assertStringContainsString('pagead2.googlesyndication.com/pagead/js/adsbygoogle.js', (string) $res->getContent());

        // Iklan uji tidak masuk angka keadaan unit.
        $this->post('/iklan/adsense/status', ['jenis' => 'tampilan', 'status' => 'kosong'])->assertNoContent();
        $this->assertSame(0, Jaringan::rekapUnit()['diminta']);

        // Halaman admin tetap tanpa iklan; dimatikan lagi → kembali tanpa iklan.
        $this->assertNull($this->get('/admin/monetisasi/pengaturan')->inertiaProps('iklanJaringan')['adsense'] ?? null);
        $this->post('/iklan/pratinjau');
        $this->assertNull($this->get('/dashboard')->inertiaProps('iklanJaringan'));

        // Bukan admin tidak dapat menyalakannya.
        $this->actingAs($this->bukaDenganIklan($this->bronze()))->post('/iklan/pratinjau')->assertForbidden();
    }

    #[Test]
    public function tempat_iklan_yang_tidak_diisi_google_berisi_promosi_eqohsee(): void
    {
        // Bronze yang belum pernah uji coba: diajak uji coba Silver 7 hari.
        $bronze = $this->bukaDenganIklan($this->bronze());
        $c = $this->actingAs($bronze)->get('/dashboard')->inertiaProps('iklanJaringan.cadangan');
        $this->assertSame(['Coba Silver gratis 7 hari', route('workspace.baru')], [$c['judul'], $c['tautan']]);

        // Sudah pernah uji coba (kini Bronze tanpa kupon lanjut): "Hilangkan iklan" dengan harga Silver.
        \App\Models\Anggota\Riwayat::create(['user_id' => $bronze->id, 'peristiwa' => 'uji_coba', 'oleh' => 'user']);
        $c = $this->actingAs($bronze)->get('/dashboard')->inertiaProps('iklanJaringan.cadangan');
        $this->assertSame(['Hilangkan iklan', route('harga')], [$c['judul'], $c['tautan']]);
        $this->assertStringContainsString('Silver mulai Rp149.000/bulan', $c['uraian']);

        // Halaman tanpa iklan dan akun tanpa iklan tidak mendapat promosi.
        $this->assertNull($this->actingAs($bronze)->get('/langganan')->inertiaProps('iklanJaringan.cadangan'));
        $this->assertNull($this->actingAs($this->pelanggan('SILVER'))->get('/dashboard')->inertiaProps('iklanJaringan'));
        $this->assertNull($this->actingAs($this->admin())->get('/dashboard')->inertiaProps('iklanJaringan'));
    }

    #[Test]
    public function diagnosis_menyebut_hak_iklan_bronze_yang_dimatikan(): void
    {
        $bronze = \App\Models\Anggota\Paket::kode('BRONZE');
        \App\Models\Anggota\Fitur::query()->where('paket_id', $bronze->id)->where('kunci', 'iklan.tampil')->update(['nilai' => '0']);

        $r = Jaringan::rekapUnit();
        $this->assertSame('gawat', $r['nada']);
        $this->assertStringContainsString('Bronze', $r['diagnosis']);
    }

    #[Test]
    public function keadaan_unit_tercatat_dan_didiagnosis(): void
    {
        $bronze = $this->bukaDenganIklan($this->bronze());

        $this->assertSame('ingat', Jaringan::rekapUnit()['nada'], 'Tanpa laporan: belum ada unit yang diminta.');

        foreach (['kosong', 'kosong', 'diblokir'] as $status) {
            $this->actingAs($bronze)->post('/iklan/adsense/status', ['jenis' => 'tampilan', 'status' => $status])->assertNoContent();
        }
        $this->assertSame(2, (int) DB::table('iklan_adsense_harian')->where(['jenis' => 'tampilan', 'status' => 'kosong'])->value('jumlah'));
        $this->assertSame(['created_at', 'id', 'jenis', 'jumlah', 'status', 'tanggal', 'updated_at'],
            collect(array_keys((array) DB::table('iklan_adsense_harian')->first()))->sort()->values()->all(),
            'Hanya agregat harian — tanpa pengguna, IP, atau agen peramban.');

        $r = Jaringan::rekapUnit();
        $this->assertSame([3, 0, 2, 1], [$r['diminta'], $r['terisi'], $r['kosong'], $r['diblokir']]);
        $this->assertSame('gawat', $r['nada']);
        $this->assertStringContainsString('Situs', $r['diagnosis']);

        // Akun tanpa iklan tidak ikut terhitung; isian di luar daftar ditolak.
        $this->actingAs($this->pelanggan('SILVER'))->post('/iklan/adsense/status', ['jenis' => 'tampilan', 'status' => 'terisi'])->assertNoContent();
        $this->assertSame(3, Jaringan::rekapUnit()['diminta']);
        $this->actingAs($bronze)->postJson('/iklan/adsense/status', ['jenis' => 'popunder', 'status' => 'terisi'])->assertStatus(422);
        $this->actingAs($bronze)->postJson('/iklan/adsense/status', ['jenis' => 'tampilan', 'status' => 'diklik'])->assertStatus(422);

        $this->actingAs($bronze)->post('/iklan/adsense/status', ['jenis' => 'multipleks', 'status' => 'terisi'])->assertNoContent();
        $this->assertSame('baik', Jaringan::rekapUnit()['nada']);

        // Tampil di Monetisasi → Pengaturan.
        $this->actingAs($this->admin())->get('/admin/monetisasi/pengaturan')->assertOk()
            ->assertInertia(fn ($p) => $p->where('adsense.keadaan.kosong', 2)->where('adsense.keadaan.terisi', 1));
    }
}
