<?php

namespace Tests\Feature;

use App\Models\{ActivityLog, User};
use App\Support\Keamanan;
use App\Support\Perisai\{Analisa, LokasiIp};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Http};
use Inertia\Testing\AssertableInertia as Inertia;
use Tests\TestCase;

/**
 * Perisai Akun (Update 88): karantina dan analisa asal akun.
 *
 * Diuji dari sisi yang penting: akun yang dikarantina benar-benar tidak
 * dapat masuk, tidak dapat dihidupkan lagi oleh administrator biasa, dan
 * hanya superadmin yang dapat membuka, mengarantina, dan melepasnya.
 */
class PerisaiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['perisai.lokasi' => false]);
    }

    public function test_admin_biasa_tidak_dapat_membuka_perisai(): void
    {
        $sasaran = User::factory()->create();
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->get(route('admin.perisai'))->assertForbidden();
        $this->get(route('admin.perisai.analisa', $sasaran))->assertForbidden();
        $this->post(route('admin.perisai.karantina', $sasaran), ['alasan' => 'coba-coba'])->assertForbidden();
    }

    public function test_superadmin_melihat_akun_mencurigakan_dan_analisanya(): void
    {
        $spam = User::factory()->create(['name' => 'Balans 5000$ fartuna-mura.com', 'email' => 'ua2mk6zs8ju@euploading.com']);
        $this->actingAs(User::factory()->superadmin()->create());

        $this->get(route('admin.perisai'))->assertOk()
            ->assertInertia(fn (Inertia $p) => $p->component('Admin/Perisai/Index')
                ->where('curiga.0.email', 'ua2mk6zs8ju@euploading.com')
                ->where('curiga.0.tingkat.0', 'Tinggi'));

        $this->get(route('admin.perisai.analisa', $spam))->assertOk()
            ->assertInertia(fn (Inertia $p) => $p->component('Admin/Perisai/Analisa')
                ->where('akun.email', 'ua2mk6zs8ju@euploading.com')
                ->where('hasil.tingkat.0', 'Tinggi'));
    }

    public function test_superadmin_tidak_dapat_dianalisa_atau_dikarantina(): void
    {
        $saya = User::factory()->superadmin()->create();
        $lain = User::factory()->superadmin()->create(['email' => 'febrian24z@gmail.com']);
        $this->actingAs($saya);

        $this->get(route('admin.perisai.analisa', $lain))->assertNotFound();
        $this->post(route('admin.perisai.karantina', $lain), ['alasan' => 'percobaan'])->assertSessionHasErrors('alasan');
        $this->assertNull($lain->fresh()->karantina_at);
    }

    public function test_karantina_mengunci_akun_dan_lepas_mengembalikannya(): void
    {
        $sasaran = User::factory()->create(['is_admin' => true, 'password' => 'sandi-lama-123']);
        $this->actingAs(User::factory()->superadmin()->create());

        $this->post(route('admin.perisai.karantina', $sasaran), ['alasan' => 'akun tidak dikenal'])
            ->assertSessionHasNoErrors();

        $u = $sasaran->fresh();
        $this->assertNotNull($u->karantina_at);
        $this->assertFalse((bool) $u->is_admin);
        $this->assertFalse((bool) $u->active);
        $this->assertFalse(Hash::check('sandi-lama-123', $u->password), 'sandi lama harus tidak berlaku');
        $this->assertTrue(ActivityLog::where('action', 'Akun dikarantina')->exists());

        $this->post(route('admin.perisai.lepas', $sasaran))->assertSessionHasNoErrors()->assertSessionHas('sandi_baru');

        $u = $sasaran->fresh();
        $this->assertNull($u->karantina_at);
        $this->assertTrue((bool) $u->is_admin, 'peran sebelum karantina dikembalikan');
        $this->assertTrue((bool) $u->active);
    }

    public function test_akun_dikarantina_tidak_dapat_masuk(): void
    {
        $sasaran = User::factory()->create(['password' => 'sandi-benar-123']);
        $sasaran->forceFill(['karantina_at' => now(), 'active' => true])->save();

        $this->post(route('login'), ['email' => $sasaran->email, 'password' => 'sandi-benar-123']);
        $this->assertGuest();
    }

    public function test_sesi_akun_dikarantina_diputus(): void
    {
        $sasaran = User::factory()->create();
        $this->actingAs($sasaran);
        $sasaran->forceFill(['karantina_at' => now()])->save();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_kelola_pengguna_tidak_dapat_menghidupkan_akun_dikarantina(): void
    {
        $sasaran = User::factory()->create();
        $sasaran->forceFill(['karantina_at' => now(), 'active' => false])->save();
        $this->actingAs(User::factory()->superadmin()->create());

        $this->put(route('admin.users.update', $sasaran), [
            'name' => $sasaran->name, 'email' => $sasaran->email, 'active' => true,
        ])->assertSessionHasErrors('active');

        $this->assertFalse((bool) $sasaran->fresh()->active);
    }

    public function test_lokasi_ip_ditembolok_dan_pusat_data_ditandai(): void
    {
        config(['perisai.lokasi' => true]);
        Http::fake(['ipinfo.io/*' => Http::response([
            'ip' => '203.0.113.9', 'city' => 'Amsterdam', 'region' => 'North Holland', 'country' => 'NL',
            'loc' => '52.37,4.89', 'org' => 'AS14061 DigitalOcean, LLC',
        ])]);

        $hasil = LokasiIp::banyak(['203.0.113.9', '10.0.0.5']);

        $this->assertSame('Belanda', $hasil['203.0.113.9']['namaNegara']);
        $this->assertTrue($hasil['203.0.113.9']['pusatData']);
        $this->assertNull($hasil['10.0.0.5'], 'IP lokal tidak dicari');
        $this->assertSame(1, DB::table('perisai_lokasi_ip')->count());

        LokasiIp::banyak(['203.0.113.9']);
        Http::assertSentCount(1);
    }

    public function test_analisa_menandai_masuk_dari_luar_negeri(): void
    {
        $sasaran = User::factory()->create();
        DB::table('perisai_lokasi_ip')->insert([
            'ip' => '198.51.100.7', 'negara' => 'RU', 'kota' => 'Moskow', 'jaringan' => 'AS1 Contoh',
            'pusat_data' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        ActivityLog::create([
            'user_id' => $sasaran->id, 'username' => $sasaran->name, 'module' => Keamanan::MODUL,
            'action' => Keamanan::MASUK, 'ip' => '198.51.100.7', 'user_agent' => 'curl/8.4.0',
        ]);

        $hasil = Analisa::akun($sasaran);

        $this->assertStringContainsString('Rusia', implode(' ', $hasil['tanda']));
        $this->assertStringContainsString('skrip', implode(' ', $hasil['tanda']));
        $this->assertSame('198.51.100.7', $hasil['ip'][0]['ip']);
    }
}
