<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Backup\Setelan;
use App\Support\Superadmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Superadmin (keamanan Tahap 0).
 *
 * Diuji dari sisi penyerang: administrator biasa — misalnya akun admin
 * yang sandinya dicuri — tidak boleh dapat menanam administrator baru,
 * mengubah akun administrator lain, atau membuka Keamanan dan Backup.
 */
class SuperadminTest extends TestCase
{
    use RefreshDatabase;

    public function test_akar_superadmin_ditetapkan_di_kode(): void
    {
        $this->assertSame(['febrian@eqohsee.id', 'febrian24z@gmail.com'], Superadmin::akar());
    }

    public function test_alamat_akar_tanpa_verifikasi_atau_tanpa_admin_bukan_superadmin(): void
    {
        $belum = User::factory()->unverified()->create(['email' => 'febrian@eqohsee.id', 'is_admin' => true]);
        $this->assertFalse($belum->isSuperadmin(), 'surel belum terverifikasi');

        $bukanAdmin = User::factory()->create(['email' => 'febrian24z@gmail.com', 'is_admin' => false]);
        $this->assertFalse($bukanAdmin->isSuperadmin(), 'bukan administrator');

        $bukanAdmin->forceFill(['is_admin' => true])->save();
        $this->assertTrue($bukanAdmin->fresh()->isSuperadmin());
    }

    public function test_admin_biasa_tidak_dapat_membuka_keamanan_backup_dan_superadmin(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->get(route('admin.keamanan'))->assertForbidden();
        $this->get(route('admin.backup'))->assertForbidden();
        $this->get(route('admin.superadmin'))->assertForbidden();
    }

    public function test_superadmin_dapat_membuka_halaman_superadmin(): void
    {
        $this->actingAs(User::factory()->superadmin()->create())
            ->get(route('admin.superadmin'))->assertOk();
    }

    public function test_admin_biasa_tidak_dapat_mengangkat_administrator(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post('/admin/users', [
                'name' => 'Penyusup', 'email' => 'penyusup@contoh.id',
                'password' => 'SandiKuat#2026', 'is_admin' => true, 'active' => true,
            ])->assertSessionHasErrors('is_admin');

        $this->assertDatabaseMissing('users', ['email' => 'penyusup@contoh.id']);
    }

    public function test_admin_biasa_tidak_dapat_mengubah_atau_menghapus_administrator_lain(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $lain  = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('admin.users.edit', $lain))->assertForbidden();
        $this->actingAs($admin)->put(route('admin.users.update', $lain), [
            'name' => $lain->name, 'email' => $lain->email, 'is_admin' => true, 'active' => false,
        ])->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.users.destroy', $lain))->assertForbidden();

        $this->assertTrue((bool) $lain->fresh()->active);
    }

    public function test_superadmin_dapat_mengangkat_administrator(): void
    {
        $this->actingAs(User::factory()->superadmin()->create())
            ->post('/admin/users', [
                'name' => 'Admin Baru', 'email' => 'admin.baru@contoh.id',
                'password' => 'SandiKuat#2026', 'is_admin' => true, 'active' => true,
            ])->assertSessionHasNoErrors();

        $this->assertTrue((bool) User::where('email', 'admin.baru@contoh.id')->value('is_admin'));
    }

    public function test_sandi_wajib_saat_membuat_pengguna(): void
    {
        $this->actingAs(User::factory()->superadmin()->create())
            ->post('/admin/users', ['name' => 'Tanpa Sandi', 'email' => 'tanpa@contoh.id', 'active' => true])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'tanpa@contoh.id']);
    }

    public function test_mengangkat_superadmin_menuntut_akun_terverifikasi(): void
    {
        $this->withoutMiddleware(\Illuminate\Auth\Middleware\RequirePassword::class);
        $sa = User::factory()->superadmin()->create();
        User::factory()->unverified()->create(['email' => 'belum@contoh.id']);
        $calon = User::factory()->create(['email' => 'calon@contoh.id']);

        $this->actingAs($sa)->post(route('admin.superadmin.tambah'), ['email' => 'tidakada@contoh.id'])->assertSessionHasErrors('email');
        $this->actingAs($sa)->post(route('admin.superadmin.tambah'), ['email' => 'belum@contoh.id'])->assertSessionHasErrors('email');

        $this->actingAs($sa)->post(route('admin.superadmin.tambah'), ['email' => 'calon@contoh.id'])->assertSessionHasNoErrors();
        $this->assertTrue($calon->fresh()->isSuperadmin());

        $this->actingAs($sa)->delete(route('admin.superadmin.cabut'), ['email' => 'calon@contoh.id'])->assertSessionHasNoErrors();
        $this->assertFalse($calon->fresh()->isSuperadmin());
        $this->assertTrue((bool) $calon->fresh()->is_admin, 'dicabut dari superadmin, tetap administrator');
    }

    public function test_akar_tidak_dapat_dicabut(): void
    {
        $this->actingAs(User::factory()->superadmin()->create())
            ->delete(route('admin.superadmin.cabut'), ['email' => 'febrian@eqohsee.id'])
            ->assertSessionHasErrors('email');

        $this->assertContains('febrian@eqohsee.id', Superadmin::daftar());
    }

    public function test_dua_faktor_wajib_bagi_superadmin_bila_dinyalakan(): void
    {
        config(['keamanan.wajib_dua_faktor' => 'superadmin']);
        $sa = User::factory()->superadmin()->create();

        $this->actingAs($sa)->get(route('dashboard'))->assertRedirect(route('keamanan.dua-faktor'));
        $this->actingAs($sa)->get(route('keamanan.dua-faktor'))->assertOk();

        $sa->forceFill(['dua_faktor_aktif_at' => now()])->save();
        $this->actingAs($sa->fresh())->get(route('dashboard'))->assertOk();

        // Administrator biasa tidak diwajibkan pada setelan bawaan.
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('dashboard'))->assertOk();
    }

    public function test_pemberitahuan_backup_hanya_ke_superadmin(): void
    {
        User::factory()->create(['is_admin' => true, 'email' => 'admin.biasa@contoh.id']);
        User::factory()->superadmin()->create(['email' => 'super@contoh.id']);

        $this->assertSame(['super@contoh.id'], Setelan::penerima());
    }
}
