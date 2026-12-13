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
 *  - Bronze: semua modul terkunci, dibuka sementara dengan iklan (hanya baca);
 *  - Silver: modul pilihan admin; Gold ke atas: semua modul (Update 56);
 *  - add-on membuka paketnya;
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
    public function bronze_semua_modul_terkunci_dan_dapat_dibuka_dengan_iklan(): void
    {
        $this->siapkanCloud();
        $u = $this->bronze();

        foreach (\App\Support\Anggota\AksesPaket::semuaModul() as $k) {
            $this->assertFalse(Hak::boleh($u, $k), $k);
        }

        $this->actingAs($u)->get('/tpkkp')->assertStatus(402)
            ->assertInertia(fn ($p) => $p->component('Hak/Terkunci')->where('kunci', 'audit.tpkkp')
                ->where('iklan.detik', 15)->where('iklan.menit', 60));

        $this->actingAs($u)->get('/hazard')->assertStatus(402)
            ->assertInertia(fn ($p) => $p->component('Hak/Terkunci')->where('kunci', 'modul.hazrep')
                ->where('pembuka.paket', 'SILVER'));

        // Gold kini membuka semua modul: tidak ada lagi add-on yang perlu ditawarkan.
        $this->actingAs($u)->get('/perancah')->assertStatus(402)
            ->assertInertia(fn ($p) => $p->where('pembuka.paket', 'GOLD')->where('pembuka.tambahan', null));

        // Sesudah iklan: terbuka, tetapi hanya baca.
        $this->bukaDenganIklan($u, 'audit.tpkkp');
        $this->assertNotSame(402, $this->actingAs($u)->get('/tpkkp')->getStatusCode());
        $this->assertTrue(Hak::hanyaBaca($u, 'audit.tpkkp'));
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
    public function gold_membuka_semua_modul(): void
    {
        $this->siapkanCloud();
        $u = $this->pelanggan('GOLD', modul: ['audit.smkp']);

        foreach (\App\Support\Anggota\AksesPaket::semuaModul() as $k) {
            $this->assertTrue(Hak::boleh($u, $k), $k);
            $this->assertFalse(Hak::hanyaBaca($u, $k), $k);
        }
        $this->assertTrue(Hak::boleh($u, 'ekspor.excel'));
        $this->assertSame(3, Hak::kuota($u, 'kuota.iujp'));
        $this->assertFalse(Hak::boleh($u, 'iklan.pembuka_modul'));

        foreach (['/tpkkp', '/hazard', '/perancah', '/miners', '/pjp'] as $url) {
            $this->assertNotSame(402, $this->actingAs($u)->get($url)->getStatusCode(), $url);
        }
    }

    #[Test]
    public function gold_tetap_semua_modul_walau_matriks_lama_masih_di_basis_data(): void
    {
        $this->siapkanCloud();
        // Server yang belum menjalankan ulang anggota:paket: baris lama Gold masih '0'.
        $gold = \App\Models\Anggota\Paket::kode('GOLD');
        \App\Models\Anggota\Fitur::query()->where('paket_id', $gold->id)->where('kunci', 'modul.miners')->update(['nilai' => '0']);
        $u = $this->pelanggan('GOLD');

        $this->assertTrue(Hak::boleh($u, 'modul.miners'));
    }

    #[Test]
    public function paket_safety_membuka_modulnya_di_silver(): void
    {
        $this->siapkanCloud();
        $u = $this->pelanggan('SILVER', tambahan: ['PAKET_SAFETY']);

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
            $this->assertTrue($modul['smkp']['terkunci']);
        });

        // Modul yang dibuka dengan iklan tidak bergembok selama masih berlaku.
        $this->bukaDenganIklan($u, 'audit.smkp');
        $this->actingAs($u)->get('/dashboard')->assertInertia(function ($p) {
            $modul = collect($p->toArray()['props']['menu']['modul'])->keyBy('kunci');
            $this->assertFalse($modul['smkp']['terkunci']);
            $this->assertTrue($modul['perancah']['terkunci']);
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
