<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\Langganan;
use App\Models\Company;
use App\Models\User;
use App\Support\Anggota\{Hak, Katalog};
use App\Support\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Mesin hak akses membership (FSD §4, §19). Yang dijaga:
 *  - mode dedicated (bawaan) TIDAK mengunci apa pun — server lama aman;
 *  - Bronze hanya membaca contoh audit di perusahaan demo;
 *  - paket membuka tepat yang dijual, add-on membuka paketnya;
 *  - masa terbatas hanya baca; admin melewati semuanya.
 */
class HakAksesTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    #[Test]
    public function mode_dedicated_tidak_mengunci_modul_apa_pun(): void
    {
        $c = Company::create(['name' => 'PT Lama', 'code' => 'LAMA']);
        $u = User::factory()->create(['company_id' => $c->id, 'email_verified_at' => now()]);

        $this->assertSame('dedicated', config('anggota.mode'));
        $this->assertFalse(Hak::aktif());
        $this->assertTrue(Hak::boleh($u, 'modul.perancah'));
        $this->assertNotSame(402, $this->actingAs($u)->get('/perancah')->getStatusCode());
        $this->assertNotSame(402, $this->actingAs($u)->get('/hazard')->getStatusCode());
        $this->assertNull(Hak::ringkas($u));
    }

    #[Test]
    public function anggota_paket_di_dedicated_tidak_menjual_paket_cloud(): void
    {
        $this->artisan('anggota:paket')->assertSuccessful();

        $this->assertSame(5, \App\Models\Anggota\Paket::query()->count());
        $this->assertFalse(\App\Models\Pembelian\Produk::query()
            ->whereIn('jenis', [\App\Models\Pembelian\Produk::PAKET_ANGGOTA, \App\Models\Pembelian\Produk::TAMBAHAN])->exists(),
            'Daftar Harga server dedicated tidak boleh berisi paket Cloud.');
    }

    #[Test]
    public function bronze_membaca_contoh_audit_tetapi_modul_berbayar_terkunci(): void
    {
        $this->siapkanCloud();
        $u = $this->bronze();

        $this->assertNotSame(402, $this->actingAs($u)->get('/tpkkp')->getStatusCode());

        $this->actingAs($u)->get('/hazard')->assertStatus(402)
            ->assertInertia(fn ($p) => $p->component('Hak/Terkunci')->where('kunci', 'modul.hazrep')
                ->where('pembuka.paket', 'SILVER'));

        $this->actingAs($u)->get('/perancah')->assertStatus(402)
            ->assertInertia(fn ($p) => $p->where('pembuka.paket', 'GOLD')->where('pembuka.tambahan', 'PAKET_SAFETY'));

        // Contoh audit demo hanya baca: menulis ditolak sebelum controller berjalan.
        $this->actingAs($u)->from('/tpkkp')->post('/tpkkp/profil', [])
            ->assertStatus(303)->assertRedirect('/tpkkp')->assertSessionHas('galat');
    }

    #[Test]
    public function permintaan_json_ke_modul_terkunci_mendapat_402_json(): void
    {
        $this->siapkanCloud();
        $u = $this->bronze();

        $this->actingAs($u)->getJson('/hazard')->assertStatus(402)
            ->assertJsonPath('hak', 'modul.hazrep')->assertJsonPath('paket_minimal', 'SILVER');
    }

    #[Test]
    public function gold_membuka_modul_pilihan_dan_hazard_tetapi_bukan_modul_lain(): void
    {
        $this->siapkanCloud();
        $u = $this->pelanggan('GOLD', modul: ['audit.smkp']);

        $this->assertTrue(Hak::boleh($u, 'audit.smkp'));
        $this->assertFalse(Hak::boleh($u, 'audit.tpkkp'));
        $this->assertTrue(Hak::boleh($u, 'modul.hazrep'));
        $this->assertTrue(Hak::boleh($u, 'ekspor.excel'));
        $this->assertFalse(Hak::boleh($u, 'modul.perancah'));
        $this->assertSame(3, Hak::kuota($u, 'kuota.iujp'));
        $this->assertFalse(Hak::boleh($u, 'iklan.pembuka_modul'));

        $this->actingAs($u)->get('/tpkkp')->assertStatus(402);
        $this->assertNotSame(402, $this->actingAs($u)->get('/hazard')->getStatusCode());
        $this->actingAs($u)->get('/perancah')->assertStatus(402);
    }

    #[Test]
    public function paket_safety_membuka_empat_modul_operasi(): void
    {
        $this->siapkanCloud();
        $u = $this->pelanggan('GOLD', tambahan: ['PAKET_SAFETY']);

        foreach (Katalog::PAKET_TAMBAHAN['PAKET_SAFETY']['kunci'] as $k) {
            $this->assertTrue(Hak::boleh($u, $k), $k);
        }
        $this->assertFalse(Hak::boleh($u, 'modul.lingkungan'));
        $this->assertNotSame(402, $this->actingAs($u)->get('/perancah')->getStatusCode());
    }

    #[Test]
    public function diamond_membuka_keenam_modul_audit(): void
    {
        $this->siapkanCloud();
        $u = $this->pelanggan('DIAMOND', modul: []);

        foreach (array_keys(Katalog::AUDIT) as $k) {
            $this->assertTrue(Hak::boleh($u, $k), $k);
        }
        $this->assertSame(10, Hak::kuota($u, 'kuota.iujp'));
    }

    #[Test]
    public function masa_terbatas_hanya_baca(): void
    {
        $this->siapkanCloud();
        $u = $this->pelanggan('GOLD', Langganan::TERBATAS, modul: ['audit.tpkkp']);

        $this->assertNotSame(402, $this->actingAs($u)->get('/tpkkp')->getStatusCode());
        $this->actingAs($u)->from('/tpkkp')->post('/tpkkp/profil', [])
            ->assertStatus(303)->assertSessionHas('galat');
        $this->assertTrue(Hak::hanyaBaca($u, 'audit.tpkkp'));
    }

    #[Test]
    public function admin_platform_melewati_semua_hak_dan_tidak_melihat_iklan(): void
    {
        $this->siapkanCloud();
        $a = $this->admin();

        $this->assertTrue(Hak::boleh($a, 'modul.perancah'));
        $this->assertFalse(Hak::boleh($a, 'iklan.pembuka_modul'));
        $this->assertNotSame(402, $this->actingAs($a)->get('/perancah')->getStatusCode());
    }

    #[Test]
    public function menu_menandai_modul_terkunci_tanpa_menyembunyikannya(): void
    {
        $this->siapkanCloud();
        $u = $this->bronze();

        $this->actingAs($u)->get('/dashboard')->assertInertia(function ($p) {
            $modul = collect($p->toArray()['props']['menu']['modul'])->keyBy('kunci');
            $this->assertTrue($modul['perancah']['terkunci']);
            $this->assertFalse($modul['dasbor']['terkunci']);
            $this->assertFalse($modul['smkp']['terkunci']);
        });
    }

    #[Test]
    public function setiap_modul_menu_punya_keputusan_dijual_atau_terbuka(): void
    {
        foreach (array_keys(Menu::all()) as $k) {
            $this->assertTrue(isset(Katalog::MODUL_MENU[$k]) || in_array($k, Katalog::TERBUKA, true),
                "Modul menu '{$k}' belum diputuskan dijual di paket mana (Katalog::MODUL_MENU / TERBUKA).");
        }

        $paket = Katalog::paket();
        foreach (Katalog::MODUL_MENU as $menu => $kunci) {
            foreach ($paket as $kode => $def) {
                $this->assertArrayHasKey($kunci, $def['fitur'], "Paket {$kode} tidak menyebut {$kunci} ({$menu}).");
            }
        }
    }
}
