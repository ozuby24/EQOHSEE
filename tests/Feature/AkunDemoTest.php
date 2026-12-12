<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\RegisteredUserController;
use App\Models\Company;
use App\Models\Demo\{Akun, Tautan};
use App\Models\HazardReport;
use App\Models\User;
use App\Support\Anggota\{Hak, Katalog, Terlihat, Workspace};
use App\Support\Demo\AkunDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Anggota\BantuAnggota;
use Tests\TestCase;

/** Akun demo lewat tautan pendaftaran sekali pakai (PASANG Update 52). */
class AkunDemoTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    private const SANDI = 'kalimat sandi demo yang panjang';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();   // pemeriksaan sandi bocor (uncompromised) tanpa jaringan
        config(['demo.isi_contoh' => false, 'demo.lama_hari' => 3, 'demo.tautan_jam' => 24, 'demo.simpan_hari' => 14]);
    }

    private function adminLokal(): User
    {
        return User::factory()->create(['is_admin' => true, 'email_verified_at' => now()]);
    }

    /** Buat tautan lewat layar admin; kembalikan token mentah dari alamat yang tampil sekali. */
    private function tautan(?User $admin = null): string
    {
        $admin ??= $this->adminLokal();
        $this->actingAs($admin)->post('/admin/demo', ['catatan' => 'PT Prospek via WA'])->assertSessionHasNoErrors();
        $baru = session('demo.tautanBaru');
        $this->assertNotNull($baru);
        auth()->logout();

        return basename(parse_url($baru['alamat'], PHP_URL_PATH));
    }

    private function isian(array $ubah = []): array
    {
        return array_merge([
            'nama_perusahaan' => 'PT Prospek Tambang',
            'bidang_usaha' => AkunDemo::BIDANG_USAHA[0],
            'nama_pic' => 'Rina Prospek',
            'jabatan' => 'HSE Manager',
            'email' => 'rina@prospek.test',
            'kontak' => '0812 3456 7890',
            'modul_diminati' => ['smkp', 'hazrep'],
            'kebutuhan' => 'Audit SMKP internal',
            'password' => self::SANDI,
            'password_confirmation' => self::SANDI,
        ], $ubah);
    }

    private function daftar(?string $token = null, array $ubah = []): User
    {
        $token ??= $this->tautan();
        $this->post("/demo/{$token}", $this->isian($ubah))->assertSessionHasNoErrors()->assertRedirect();

        return User::query()->where('email', $ubah['email'] ?? 'rina@prospek.test')->firstOrFail();
    }

    #[Test]
    public function admin_membuat_tautan_dan_hanya_sidiknya_disimpan(): void
    {
        $token = $this->tautan();

        $this->assertSame(48, strlen($token));
        $this->assertDatabaseMissing('demo_tautan', ['token_hash' => $token]);
        $this->assertDatabaseHas('demo_tautan', ['token_hash' => hash('sha256', $token), 'catatan' => 'PT Prospek via WA']);

        $t = Tautan::query()->firstOrFail();
        $this->assertEqualsWithDelta(now()->addHours(24)->timestamp, $t->kedaluwarsa_pada->timestamp, 5);

        // Bukan admin: tidak dapat membuka maupun membuat.
        $biasa = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($biasa)->get('/admin/demo')->assertForbidden();
        $this->actingAs($biasa)->post('/admin/demo')->assertForbidden();
    }

    #[Test]
    public function prospek_mendaftar_sekali_lewat_tautan(): void
    {
        $token = $this->tautan();

        $this->get("/demo/{$token}")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Demo/Daftar')->where('berlaku', true)->where('lamaHari', 3));

        $u = $this->daftar($token);

        $this->assertAuthenticatedAs($u);
        $this->assertFalse($u->isAdmin());
        $this->assertNotNull($u->email_verified_at);
        $this->assertSame('auditor', $u->audit_role);
        $this->assertSame('ktt', $u->lms_role);
        $this->assertEqualsWithDelta(now()->addDays(3)->timestamp, $u->demo_berakhir_at->timestamp, 5);

        $c = Company::withoutGlobalScopes()->findOrFail($u->company_id);
        $this->assertTrue((bool) $c->sandbox_demo);
        $this->assertFalse((bool) $c->demo);
        $this->assertSame('PT Prospek Tambang', $c->name);
        $this->assertSame($u->id, (int) $c->pemilik_user_id);

        $a = Akun::query()->firstOrFail();
        $this->assertSame(['smkp', 'hazrep'], $a->modul_diminati);
        $this->assertSame('0812 3456 7890', $a->kontak);
        $this->assertNotNull(Tautan::query()->first()->dipakai_pada);

        // Sekali pakai: tautan yang sama tidak membuat akun kedua.
        auth()->logout();
        $this->get("/demo/{$token}")->assertStatus(410)
            ->assertInertia(fn ($p) => $p->component('Demo/Daftar')->where('berlaku', false));
        $this->post("/demo/{$token}", $this->isian(['email' => 'lain@prospek.test']))->assertStatus(410);
        $this->assertSame(1, Akun::query()->count());
    }

    #[Test]
    public function tautan_kedaluwarsa_dicabut_atau_karangan_ditolak(): void
    {
        $lama = $this->tautan();
        $this->travel(25)->hours();
        $this->get("/demo/{$lama}")->assertStatus(410);
        $this->post("/demo/{$lama}", $this->isian())->assertStatus(410);

        $admin = $this->adminLokal();
        $dicabut = $this->tautan($admin);
        $t = Tautan::query()->where('token_hash', hash('sha256', $dicabut))->firstOrFail();
        $this->actingAs($admin)->post("/admin/demo/tautan/{$t->id}/cabut")->assertRedirect();
        auth()->logout();
        $this->get("/demo/{$dicabut}")->assertStatus(410);

        $this->get('/demo/'.str_repeat('a', 48))->assertStatus(410);
        $this->assertSame(0, User::query()->where('email', 'rina@prospek.test')->count());
    }

    #[Test]
    public function isian_wajib_diperiksa_dan_surel_terdaftar_ditolak(): void
    {
        $token = $this->tautan();
        User::factory()->create(['email' => 'ada@prospek.test']);

        $this->post("/demo/{$token}", $this->isian(['email' => 'ada@prospek.test', 'modul_diminati' => [], 'kontak' => 'hubungi saya']))
            ->assertSessionHasErrors(['email', 'modul_diminati', 'kontak']);
        $this->post("/demo/{$token}", $this->isian(['bidang_usaha' => 'Karangan']))->assertSessionHasErrors('bidang_usaha');

        // Tautannya belum terpakai oleh kiriman yang ditolak.
        $this->assertNull(Tautan::query()->first()->dipakai_pada);
    }

    #[Test]
    public function di_mode_cloud_akun_demo_membuka_semua_modul(): void
    {
        $this->siapkanCloud();
        $u = $this->daftar();
        Hak::lupakan();

        foreach (Katalog::MODUL_MENU as $kunci) {
            $this->assertTrue(Hak::boleh($u, $kunci), "Akun demo harus membuka {$kunci}.");
            $this->assertFalse(Hak::hanyaBaca($u, $kunci), "{$kunci} tidak boleh hanya-baca bagi akun demo.");
        }
        $this->assertFalse(Hak::boleh($u, 'iklan.tampil'));
        $this->assertSame(1, Hak::kuota($u, 'kuota.pengguna'));
        $this->assertSame(20, Hak::kuota($u, 'ai.kredit_bulanan'));
        $this->assertFalse(Workspace::pemilik($u), 'Akun demo tidak mengurus langganan sandbox-nya.');

        $this->actingAs($u)->get('/hazard')->assertOk();
    }

    #[Test]
    public function akun_yang_berakhir_ditolak_masuk_dan_dikeluarkan(): void
    {
        $u = $this->daftar();
        $this->actingAs($u)->get('/dashboard')->assertOk();

        $this->travel(3)->days();
        $this->travel(1)->minutes();

        $this->actingAs($u)->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post('/login', ['email' => 'rina@prospek.test', 'password' => self::SANDI])
            ->assertSessionHasErrors(['email' => AkunDemo::pesanHabis($u->fresh())]);
        $this->assertGuest();
    }

    #[Test]
    public function rapikan_menonaktifkan_lalu_membuang_sandbox_dan_menyimpan_prospek(): void
    {
        $u = $this->daftar();
        $cid = $u->company_id;

        $this->artisan('demo:rapikan')->assertSuccessful();
        $this->assertTrue((bool) $u->fresh()->active, 'Belum berakhir: belum disentuh.');

        $this->travel(3)->days();
        $this->travel(1)->hours();
        $this->artisan('demo:rapikan')->assertSuccessful();
        $this->assertFalse((bool) $u->fresh()->active);
        $this->assertNotNull(Akun::query()->first()->dinonaktifkan_pada);
        $this->assertNotNull(Company::withoutGlobalScopes()->find($cid), 'Sandbox disimpan selama masa simpan.');

        $this->travel(15)->days();
        $this->artisan('demo:rapikan')->assertSuccessful();

        $a = Akun::query()->firstOrFail();
        $this->assertNotNull($a->dibersihkan_pada);
        $this->assertNull($a->user_id);
        $this->assertNull(User::query()->find($u->id));
        $this->assertNull(Company::withoutGlobalScopes()->find($cid));
        $this->assertSame('rina@prospek.test', $a->email);   // data prospek tetap
        $this->assertSame('PT Prospek Tambang', $a->nama_perusahaan);
    }

    #[Test]
    public function admin_memperpanjang_dan_mengakhiri_akun(): void
    {
        $u = $this->daftar();
        $a = Akun::query()->firstOrFail();
        $admin = $this->adminLokal();

        $this->actingAs($admin)->post("/admin/demo/akun/{$a->id}/perpanjang")->assertRedirect();
        $this->assertEqualsWithDelta(now()->addDays(6)->timestamp, $u->fresh()->demo_berakhir_at->timestamp, 5);

        $this->actingAs($admin)->post("/admin/demo/akun/{$a->id}/akhiri")->assertRedirect();
        $this->assertTrue(AkunDemo::habis($u->fresh()));
        $this->assertFalse((bool) $u->fresh()->active);

        $this->actingAs($admin)->get('/admin/demo')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/AkunDemo')->where('akun.0.email', 'rina@prospek.test')->where('akun.0.status', 'berakhir'));
    }

    #[Test]
    public function sandbox_bukan_perusahaan_demo_bersama(): void
    {
        $this->siapkanCloud();
        $u = $this->daftar();
        $sandbox = Company::withoutGlobalScopes()->findOrFail($u->company_id);

        // Juga selama data contohnya dimuat (bertanda demo sementara).
        $sandbox->forceFill(['demo' => true])->save();
        $bronze = $this->bronze();

        $this->assertNotContains($sandbox->id, Terlihat::perusahaan($bronze));
        $this->assertSame($this->demo->id, RegisteredUserController::perusahaanDemoBawaan());
    }

    #[Test]
    public function data_contoh_dimuat_ke_sandbox_lalu_ikut_dibuang(): void
    {
        $u = $this->daftar();
        $a = Akun::query()->firstOrFail();
        config(['demo.isi_contoh' => true]);

        $this->assertTrue(AkunDemo::isiContoh($a));
        $this->assertSame(Akun::CONTOH_DIMUAT, $a->fresh()->status_contoh);

        $c = Company::withoutGlobalScopes()->findOrFail($u->company_id);
        $this->assertFalse((bool) $c->demo, 'Tanda demo dilepas lagi sesudah pemuatan.');
        $this->assertGreaterThan(0, HazardReport::withoutGlobalScopes()->where('company_id', $c->id)->count());

        $this->assertSame('dihapus', AkunDemo::bersihkan($a->fresh()));
        $this->assertSame(0, HazardReport::withoutGlobalScopes()->where('company_id', $c->id)->count());
        $this->assertNull(Company::withoutGlobalScopes()->find($c->id));
    }
}
