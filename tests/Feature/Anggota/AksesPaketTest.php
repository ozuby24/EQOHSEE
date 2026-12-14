<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\Langganan;
use App\Models\Pengaturan;
use App\Support\Anggota\{AksesPaket, Hak};
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Akses modul per paket (PASANG Update 56):
 *  - gratis: semua modul terkunci, dibuka dengan iklan (server menghitung detiknya), sementara, hanya baca;
 *  - Silver: modul yang dicentang admin;
 *  - Gold ke atas: semua modul (dijaga di HakAksesTest).
 */
class AksesPaketTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
    }

    #[Test]
    public function buka_dengan_iklan_ditolak_sebelum_detiknya_berlalu(): void
    {
        $u = $this->bronze();

        // Tanpa mulai: ditolak.
        $this->actingAs($u)->postJson('/hak/iklan/audit.smkp/buka')->assertStatus(422)->assertJsonPath('ok', false);

        $this->actingAs($u)->postJson('/hak/iklan/audit.smkp/mulai')->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('detik', 15)->assertJsonPath('menit', 60);

        // Langsung minta buka: belum cukup.
        $this->actingAs($u)->postJson('/hak/iklan/audit.smkp/buka')->assertStatus(422)->assertJsonPath('ok', false);
        $this->assertFalse(Hak::boleh($u, 'audit.smkp'));
        $this->actingAs($u)->get('/smkp')->assertStatus(402);

        $this->travel(16)->seconds();
        $this->actingAs($u)->postJson('/hak/iklan/audit.smkp/buka')->assertOk()->assertJsonPath('ok', true);

        Hak::lupakan();
        $this->assertTrue(Hak::boleh($u, 'audit.smkp'));
        $this->assertTrue(Hak::hanyaBaca($u, 'audit.smkp'));
        $this->assertNotSame(402, $this->actingAs($u)->get('/smkp')->getStatusCode());

        // Modul lain tetap terkunci.
        $this->actingAs($u)->get('/hazard')->assertStatus(402);
    }

    #[Test]
    public function iklan_pembuka_tidak_tampil_lagi_tepat_sesudah_membuka(): void
    {
        $u = $this->bronze();

        $this->actingAs($u)->postJson('/hak/iklan/audit.smkp/mulai')->assertOk();
        $this->travel(16)->seconds();
        $this->actingAs($u)->postJson('/hak/iklan/audit.smkp/buka')->assertOk();

        $this->assertNull($this->actingAs($u)->get('/smkp')->inertiaProps('iklanPembuka'));
    }

    #[Test]
    public function bukaan_berakhir_sesudah_lamanya(): void
    {
        $u = $this->bukaDenganIklan($this->bronze(), 'modul.hazrep');
        $this->assertTrue(Hak::boleh($u, 'modul.hazrep'));

        $this->travel(61)->minutes();
        Hak::lupakan();
        $this->assertFalse(Hak::boleh($u, 'modul.hazrep'));
        $this->actingAs($u)->get('/hazard')->assertStatus(402);
    }

    #[Test]
    public function berbayar_dan_admin_tidak_dapat_atau_tidak_perlu_membuka_dengan_iklan(): void
    {
        $silver = $this->pelanggan('SILVER');
        $this->actingAs($silver)->postJson('/hak/iklan/modul.perancah/mulai')->assertForbidden();
        $this->actingAs($silver)->get('/perancah')->assertStatus(402)
            ->assertInertia(fn ($p) => $p->where('iklan', null));

        $this->actingAs($this->admin())->postJson('/hak/iklan/audit.smkp/mulai')->assertForbidden();

        // Kunci yang bukan modul tidak dapat "dibuka".
        $this->actingAs($this->bronze())->postJson('/hak/iklan/ekspor.excel/mulai')->assertForbidden();
    }

    #[Test]
    public function admin_mematikan_buka_dengan_iklan(): void
    {
        Pengaturan::simpan([AksesPaket::KUNCI_IKLAN_AKTIF => '0']);
        $u = $this->bronze();

        $this->actingAs($u)->get('/smkp')->assertStatus(402)->assertInertia(fn ($p) => $p->where('iklan', null));
        $this->actingAs($u)->postJson('/hak/iklan/audit.smkp/mulai')->assertForbidden();
    }

    #[Test]
    public function silver_mengikuti_pilihan_admin(): void
    {
        $u = $this->pelanggan('SILVER', modul: []);

        // Bawaan (belum diatur): Hazard saja.
        $this->assertTrue(Hak::boleh($u, 'modul.hazrep'));
        $this->assertFalse(Hak::boleh($u, 'modul.miners'));

        $this->actingAs($this->admin())->post('/admin/akses-paket', [
            'silver' => ['modul.miners', 'modul.investigasi', 'audit.pjp'],
            'iklan' => true, 'menit' => 120, 'detik' => 20,
        ])->assertSessionHasNoErrors()->assertRedirect();

        Hak::lupakan();
        $this->assertTrue(Hak::boleh($u, 'modul.miners'));
        $this->assertTrue(Hak::boleh($u, 'modul.investigasi'));
        $this->assertTrue(Hak::boleh($u, 'audit.pjp'));
        $this->assertFalse(Hak::boleh($u, 'modul.hazrep'), 'Hazard tidak dicentang lagi.');
        $this->assertSame(['aktif' => true, 'menit' => 120, 'detik' => 20], AksesPaket::iklan());

        // Modul audit pilihan workspace tetap ikut di atas pilihan admin.
        $smkp = $this->pelanggan('SILVER', modul: ['audit.smkp']);
        $this->assertTrue(Hak::boleh($smkp, 'audit.smkp'));
        $this->assertTrue(Hak::boleh($smkp, 'modul.miners'));

        // Silver tanpa modul sama sekali pun sah.
        $this->actingAs($this->admin())->post('/admin/akses-paket', ['silver' => [], 'iklan' => true, 'menit' => 60, 'detik' => 15])
            ->assertSessionHasNoErrors();
        Hak::lupakan();
        $this->assertFalse(Hak::boleh($u, 'modul.miners'));
    }

    #[Test]
    public function halaman_admin_hanya_untuk_admin_dan_menolak_isian_asing(): void
    {
        $this->actingAs($this->admin())->get('/admin/akses-paket')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/AksesPaket')->where('silver', ['modul.hazrep', 'modul.studio', 'modul.darurat', 'modul.komite'])
                ->where('silverDiatur', false)->where('iklan.menit', 60));

        $this->actingAs($this->bronze())->get('/admin/akses-paket')->assertForbidden();
        $this->actingAs($this->pelanggan('GOLD'))->post('/admin/akses-paket', ['silver' => []])->assertForbidden();

        $this->actingAs($this->admin())->post('/admin/akses-paket', ['silver' => ['modul.palsu'], 'menit' => 60, 'detik' => 15])
            ->assertSessionHasErrors('silver');
        $this->actingAs($this->admin())->post('/admin/akses-paket', ['silver' => [], 'menit' => 1, 'detik' => 100])
            ->assertSessionHasErrors(['menit', 'detik']);
        $this->assertNull(AksesPaket::silver());
    }

    #[Test]
    public function uji_coba_dan_masa_terbatas_tidak_memakai_iklan(): void
    {
        $uji = $this->pelanggan('SILVER', Langganan::UJI_COBA);
        $this->actingAs($uji)->postJson('/hak/iklan/modul.miners/mulai')->assertForbidden();

        $terbatas = $this->pelanggan('GOLD', Langganan::TERBATAS);
        $this->assertTrue(Hak::boleh($terbatas, 'modul.miners'));
        $this->assertTrue(Hak::hanyaBaca($terbatas, 'modul.miners'));
    }
}
