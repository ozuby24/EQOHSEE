<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\Langganan;
use App\Models\Iklan\{Kampanye, Pengiklan, Prospek};
use App\Support\Iklan\Pembuka;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Iklan pembuka modul untuk Bronze (FSD §11.4, §19) dan sponsor yang menghasilkan uang. */
class IklanPembukaTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
    }

    private function iklan($u, string $url): ?array
    {
        $res = $this->actingAs($u)->get($url);
        $this->assertNotSame(500, $res->getStatusCode());

        return $res->inertiaProps('iklanPembuka');
    }

    #[Test]
    public function tampil_setiap_berpindah_ke_modul_lain(): void
    {
        $u = $this->bukaDenganIklan($this->bronze());

        $n = 0;
        foreach (['/dashboard', '/smkp', '/smkp', '/smkp/acuan', '/dashboard'] as $url) {
            if ($this->iklan($u, $url)) $n++;
        }

        // dasbor → smkp → (smkp, smkp sama) → dasbor = 3 tayangan
        $this->assertSame(3, $n);
    }

    #[Test]
    public function tidak_tampil_untuk_berbayar_uji_coba_admin_dan_dedicated(): void
    {
        foreach ([$this->pelanggan('SILVER'), $this->pelanggan('GOLD', Langganan::UJI_COBA), $this->admin()] as $u) {
            $this->assertNull($this->iklan($u, '/dashboard'));
            $this->assertNull($this->iklan($u, '/smkp'));
        }

        config(['anggota.mode' => 'dedicated']);
        $b = $this->bukaDenganIklan($this->bronze());
        $this->assertNull($this->iklan($b, '/dashboard'));
    }

    #[Test]
    public function tidak_tampil_di_halaman_uang_dan_layar_terkunci_serta_kunjungan_sebagian(): void
    {
        $u = $this->bukaDenganIklan($this->bronze());

        $awal = $this->actingAs($u)->get('/langganan');
        $this->assertNull($awal->inertiaProps('iklanPembuka'));
        $this->assertNull($this->iklan($u, '/workspace/baru'));
        $this->assertNull($this->iklan($u, '/hazard'), 'Layar Terkunci sudah ajakan upgrade.');

        // Kunjungan sebagian (partial reload) Inertia — versi aset sama, hanya prop 'menu'.
        $res = $this->actingAs($u)->get('/smkp', [
            'X-Inertia' => 'true', 'X-Inertia-Version' => (string) ($awal->inertiaPage()['version'] ?? ''),
            'X-Inertia-Partial-Data' => 'menu', 'X-Inertia-Partial-Component' => 'Smkp/Index',
        ]);
        $res->assertOk();
        $this->assertNull($res->json('props.iklanPembuka'));
        $this->assertNotNull($this->iklan($u, '/smkp'), 'Kunjungan sebagian tidak memakai jatah modul.');
    }

    #[Test]
    public function beacon_menaikkan_statistik_sekali_per_token(): void
    {
        $u = $this->bukaDenganIklan($this->bronze());
        $iklan = $this->iklan($u, '/smkp');
        $url = fn ($p) => str_replace('PERISTIWA', $p, $iklan['beacon']);

        $this->actingAs($u)->post($url('tampil'))->assertNoContent();
        $this->actingAs($u)->post($url('tampil'))->assertNoContent();
        $this->actingAs($u)->post($url('klik_upgrade'))->assertNoContent();

        $s = DB::table('iklan_statistik_harian')->where('modul', 'smkp')->first();
        $this->assertSame(1, (int) $s->tayang);
        $this->assertSame(1, (int) $s->klik_upgrade);

        // Token akun lain tidak dihitung.
        $lain = $this->bukaDenganIklan($this->bronze());
        $this->actingAs($lain)->post($url('selesai'))->assertNoContent();
        $this->assertSame(0, (int) DB::table('iklan_statistik_harian')->sum('selesai'));
    }

    #[Test]
    public function sponsor_eksklusif_menguasai_modul_targetnya(): void
    {
        $vendor = Pengiklan::create(['nama' => 'PT Perancah Kuat']);
        Kampanye::create([
            'pengiklan_id' => $vendor->id, 'slot' => 'pembuka_modul', 'judul' => 'Scaffolding bersertifikat',
            'model_harga' => Kampanye::EKSKLUSIF, 'harga' => 2000000, 'target_modul' => ['smkp'], 'aktif' => true,
        ]);
        $u = $this->bukaDenganIklan($this->bronze());

        $this->assertSame('Scaffolding bersertifikat', $this->iklan($u, '/smkp')['kampanye']['judul']);
        $this->assertSame('PT Perancah Kuat', Pembuka::pilih('smkp')->pengiklan->nama);
        $this->assertTrue((bool) Pembuka::pilih('dasbor')->cadangan, 'Modul lain tetap promosi sendiri.');
    }

    #[Test]
    public function minta_penawaran_butuh_persetujuan_dan_tersimpan_sekali(): void
    {
        $vendor = Pengiklan::create(['nama' => 'PT APD Aman']);
        Kampanye::create([
            'pengiklan_id' => $vendor->id, 'slot' => 'pembuka_modul', 'judul' => 'APD lengkap', 'model_harga' => Kampanye::PROSPEK,
            'harga' => 150000, 'terima_prospek' => true, 'aktif' => true,
        ]);
        $u = $this->bukaDenganIklan($this->bronze());
        $iklan = $this->iklan($u, '/smkp');
        $this->assertTrue($iklan['kampanye']['prospek']);

        $this->actingAs($u)->postJson($iklan['prospekUrl'], ['nama' => 'Budi', 'surel' => 'budi@contoh.id'])
            ->assertStatus(422)->assertJsonValidationErrors('setuju');
        $this->assertSame(0, Prospek::query()->count());

        $this->actingAs($u)->postJson($iklan['prospekUrl'], ['nama' => 'Budi', 'surel' => 'budi@contoh.id', 'setuju' => true])
            ->assertOk()->assertJsonPath('message', 'Terima kasih — PT APD Aman akan menghubungi Anda.');
        $this->actingAs($u)->postJson($iklan['prospekUrl'], ['nama' => 'Budi', 'surel' => 'budi@contoh.id', 'setuju' => true])
            ->assertStatus(409);

        $this->assertSame(1, Prospek::query()->count());
        $this->assertSame(1, (int) DB::table('iklan_statistik_harian')->sum('prospek'));
    }

    #[Test]
    public function iklan_ditunda_selama_tur_sambutan_belum_selesai(): void
    {
        $u = $this->bukaDenganIklan($this->bronze(turSelesai: false));

        $this->assertNull($this->iklan($u, '/dashboard'));

        $u->forceFill(['tur_selesai_pada' => now()])->save();
        $this->assertNotNull($this->iklan($u, '/smkp'));
    }

    #[Test]
    public function kampanye_yang_dimatikan_tidak_pernah_tampil(): void
    {
        Kampanye::query()->update(['aktif' => false]);
        $u = $this->bukaDenganIklan($this->bronze());

        $this->assertNull($this->iklan($u, '/smkp'));
        $this->assertNull(Pembuka::pilih('smkp'));
    }

    #[Test]
    public function promosi_sendiri_tidak_mengumpulkan_kontak(): void
    {
        $u = $this->bukaDenganIklan($this->bronze());
        $iklan = $this->iklan($u, '/smkp');

        $this->assertFalse($iklan['kampanye']['prospek']);
        $this->actingAs($u)->postJson($iklan['prospekUrl'], ['nama' => 'X', 'surel' => 'x@contoh.id', 'setuju' => true])->assertStatus(410);
    }
}
