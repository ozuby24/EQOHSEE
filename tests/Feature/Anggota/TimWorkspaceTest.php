<?php

namespace Tests\Feature\Anggota;

use App\Mail\SurelLangganan;
use App\Models\Anggota\Undangan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Anggota tim workspace dan kuota pengguna paket (PASANG Update 30). */
class TimWorkspaceTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        Mail::fake();
    }

    /** Undang lewat layar dan kembalikan token mentah dari tautan yang ditampilkan sekali. */
    private function undang(User $pemilik, string $email): string
    {
        $this->actingAs($pemilik)->post('/workspace/tim/undang', ['email' => $email])->assertSessionHasNoErrors();
        $tautan = session('tautanUndangan');
        $this->assertNotNull($tautan);

        return basename(parse_url($tautan, PHP_URL_PATH));
    }

    #[Test]
    public function pemilik_mengundang_dan_yang_diundang_menerima(): void
    {
        $pemilik = $this->pelanggan('SILVER');
        $tamu = $this->bronze();

        $token = $this->undang($pemilik, strtoupper($tamu->email));

        Mail::assertSent(SurelLangganan::class, fn ($m) => $m->hasTo(strtolower($tamu->email)) && str_contains($m->judul, 'Undangan'));
        $this->assertDatabaseMissing('anggota_undangan', ['token_hash' => $token]);   // hanya sidiknya yang tersimpan

        auth()->logout();
        $this->get("/undangan/{$token}")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Workspace/Undangan')->where('status', 'berlaku')->where('akun', null));

        $this->actingAs($tamu)->post("/undangan/{$token}/terima")->assertRedirect(route('dashboard'));

        $this->assertSame($pemilik->company_id, $tamu->refresh()->company_id);
        $this->assertNotNull(Undangan::query()->first()->diterima_pada);
        $this->actingAs($tamu)->post("/undangan/{$token}/terima")->assertNotFound();
    }

    #[Test]
    public function kuota_pengguna_paket_dihitung_dengan_undangan_yang_belum_diterima(): void
    {
        $pemilik = $this->pelanggan('SILVER');   // kuota.pengguna Silver = 3

        $this->undang($pemilik, 'a@contoh.test');
        $this->undang($pemilik, 'b@contoh.test');
        $this->actingAs($pemilik)->post('/workspace/tim/undang', ['email' => 'c@contoh.test'])->assertSessionHasErrors('email');

        // Mengundang ulang alamat yang sama tidak memakan kursi baru.
        $this->actingAs($pemilik)->post('/workspace/tim/undang', ['email' => 'b@contoh.test'])->assertSessionHasNoErrors();
        $this->assertSame(2, Undangan::query()->berlaku()->count());

        // Membatalkan satu undangan mengembalikan kursinya.
        $u = Undangan::query()->berlaku()->where('email', 'a@contoh.test')->first();
        $this->actingAs($pemilik)->post("/workspace/tim/undangan/{$u->id}/batal")->assertRedirect();
        $this->actingAs($pemilik)->post('/workspace/tim/undang', ['email' => 'c@contoh.test'])->assertSessionHasNoErrors();
    }

    #[Test]
    public function bronze_tidak_dapat_menambah_anggota(): void
    {
        $pemilik = $this->pelanggan('SILVER', \App\Models\Anggota\Langganan::BERHENTI);   // kembali Bronze: kuota 1

        $this->actingAs($pemilik)->post('/workspace/tim/undang', ['email' => 'a@contoh.test'])->assertSessionHasErrors('email');
    }

    #[Test]
    public function undangan_hanya_untuk_alamat_surel_yang_diundang(): void
    {
        $pemilik = $this->pelanggan('GOLD');
        $token = $this->undang($pemilik, 'orang-lain@contoh.test');
        $tamu = $this->bronze();

        $this->actingAs($tamu)->get("/undangan/{$token}")->assertInertia(fn ($p) => $p->where('tolak', fn ($t) => str_contains($t, 'orang-lain@contoh.test')));
        $this->actingAs($tamu)->post("/undangan/{$token}/terima")->assertSessionHas('galat');
        $this->assertNotSame($pemilik->company_id, $tamu->refresh()->company_id);
    }

    #[Test]
    public function pemilik_workspace_lain_dan_admin_tidak_dapat_pindah(): void
    {
        $pemilik = $this->pelanggan('GOLD');
        $pemilikLain = $this->pelanggan('SILVER');

        $token = $this->undang($pemilik, $pemilikLain->email);
        $this->actingAs($pemilikLain)->post("/undangan/{$token}/terima")->assertSessionHas('galat');
        $this->assertNotSame($pemilik->company_id, $pemilikLain->refresh()->company_id);
    }

    #[Test]
    public function hanya_pemilik_yang_mengelola_dan_anggota_dapat_dikeluarkan(): void
    {
        $pemilik = $this->pelanggan('GOLD');
        $anggota = User::factory()->create(['company_id' => $pemilik->company_id, 'email_verified_at' => now()]);

        $this->actingAs($anggota)->post('/workspace/tim/undang', ['email' => 'x@contoh.test'])->assertForbidden();
        $this->actingAs($anggota)->post("/workspace/tim/anggota/{$pemilik->id}/keluarkan")->assertForbidden();
        $this->actingAs($anggota)->get('/workspace/tim')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Workspace/Tim')->where('pemilik', false)->where('undangan', []));

        $this->actingAs($pemilik)->post("/workspace/tim/anggota/{$anggota->id}/keluarkan")->assertRedirect();
        $this->assertSame($this->demo->id, $anggota->refresh()->company_id);

        $this->actingAs($pemilik)->post("/workspace/tim/anggota/{$pemilik->id}/keluarkan")->assertSessionHas('galat');
        $this->assertSame($pemilik->company_id, $pemilik->refresh()->company_id);
    }

    #[Test]
    public function undangan_kedaluwarsa_tidak_dapat_diterima(): void
    {
        $pemilik = $this->pelanggan('GOLD');
        $tamu = $this->bronze();
        $token = $this->undang($pemilik, $tamu->email);
        Undangan::query()->update(['kedaluwarsa_pada' => now()->subMinute()]);

        $this->get("/undangan/{$token}")->assertInertia(fn ($p) => $p->where('status', 'kedaluwarsa'));
        $this->actingAs($tamu)->post("/undangan/{$token}/terima")->assertNotFound();
        $this->get('/undangan/'.str_repeat('a', 48))->assertInertia(fn ($p) => $p->where('status', 'tidak_ada'));
    }

    #[Test]
    public function tamu_kembali_ke_undangan_sesudah_masuk(): void
    {
        $pemilik = $this->pelanggan('GOLD');
        $tamu = User::factory()->create(['company_id' => $this->demo->id, 'email_verified_at' => now(), 'password' => bcrypt('Rahasia-123!')]);
        $token = $this->undang($pemilik, $tamu->email);
        auth()->logout();

        $this->get("/undangan/{$token}")->assertOk();
        $this->post('/login', ['email' => $tamu->email, 'password' => 'Rahasia-123!'])
            ->assertRedirect(url("/undangan/{$token}"));
    }
}
