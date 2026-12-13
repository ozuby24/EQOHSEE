<?php

namespace Tests\Feature;

use App\Http\Middleware\BahasaTamu;
use App\Support\TipK3;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Layar pembuka (resources/views/bagian/pembuka.blade.php, Update 57).
 *
 * Ia mengisi jeda sebelum skrip aplikasi tiba, lalu dibuang
 * resources/js/pembuka.ts. Yang diuji di sini adalah bagian yang dapat
 * rusak diam-diam dari sisi server.
 */
class LayarPembukaTest extends TestCase
{
    use RefreshDatabase;

    public function test_layar_pembuka_tercetak_dengan_satu_tip_k3(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('id="eq-pembuka"', $html);
        $this->assertStringContainsString('Menyiapkan ruang kerja K3', $html);

        $ada = array_filter(TipK3::ID, fn ($t) => str_contains($html, e($t)));
        $this->assertCount(1, $ada, 'Layar pembuka harus memuat tepat satu tip K3.');
    }

    /**
     * Tanpa JavaScript tidak ada yang membuang layar ini. Ia hanya boleh
     * tampil bila skrip tema sudah menandai <html> dengan kelas eq-js,
     * dan skrip itu wajib bernonce (CSP).
     */
    public function test_layar_pembuka_tersembunyi_tanpa_javascript(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('html:not(.eq-js) #eq-pembuka{display:none}', $html);
        $this->assertMatchesRegularExpression(
            '#<script nonce="[^"]+">\s*\(function\(\)\{.*?classList\.add\(\'eq-js\'\)#s',
            $html,
        );
    }

    /** Layar pembuka hadir sebelum titik pasang Inertia, bukan di dalamnya. */
    public function test_layar_pembuka_di_luar_akar_inertia(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        $pembuka = strpos($html, 'id="eq-pembuka"');
        $akar    = strpos($html, 'id="app"');

        $this->assertNotFalse($pembuka);
        $this->assertNotFalse($akar);
        $this->assertLessThan($akar, $pembuka);
    }

    public function test_layar_pembuka_berbahasa_inggris_untuk_tamu_inggris(): void
    {
        $html = $this->withUnencryptedCookie(BahasaTamu::KUKI, 'en')->get('/login')
            ->assertOk()->getContent();

        $this->assertStringContainsString('Preparing your HSE workspace', $html);
        $this->assertStringContainsString('SAFETY TIP', $html);

        $ada = array_filter(TipK3::EN, fn ($t) => str_contains($html, e($t)));
        $this->assertCount(1, $ada);
    }

    public function test_daftar_tip_seimbang_dan_pendek(): void
    {
        $this->assertCount(count(TipK3::ID), TipK3::EN);

        foreach ([...TipK3::ID, ...TipK3::EN] as $t) {
            $this->assertLessThanOrEqual(110, mb_strlen($t), "Tip terlalu panjang untuk dibaca sekilas: $t");
        }
    }
}
