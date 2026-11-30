<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\Langganan;
use App\Models\User;
use App\Support\Anggota\{Hak, Workspace};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Uji asap seluruh rute GET dalam mode Cloud, untuk setiap jenis akun
 * (PASANG Update 31).
 *
 * AsapRuteTest membuka semuanya sebagai admin di mode dedicated — persis
 * keadaan yang PALING jarang dialami pelanggan Cloud. Galat yang hanya
 * muncul untuk pemilik workspace berpaket, anggota tim, akun Bronze, atau
 * workspace yang sedang dibatasi lolos dari sana. Di sini setiap halaman
 * dibuka oleh setiap jenis akun itu, dan workspace-nya dibuat lewat alur
 * yang sama dengan pelanggan sungguhan (Workspace::buat), bukan dirakit
 * langsung di basis data.
 */
class AsapCloudTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    private const LEWATI = ['logout', 'sanctum.csrf-cookie', 'ignition.healthCheck', 'storage.local'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        config(['anggota.iklan.adsense.domain' => 'localhost', 'anggota.iklan.adsense.slot' => '1234567890',
            'anggota.iklan.monetag.tautan' => 'https://monetag.contoh/dl/1']);
    }

    /** Pemilik workspace yang dibuat lewat layar "Buat workspace" (uji coba Gold). */
    private function pemilikUjiCoba(): User
    {
        $u = $this->bronze();
        Workspace::buat($u, ['nama' => 'PT Uji Coba Tambang', 'izin' => 'IUP']);
        Hak::lupakan();

        return $u->refresh();
    }

    /** @return list<string> */
    private function sapu(User $u): array
    {
        $gagal = [];
        $dibuka = 0;

        foreach (Route::getRoutes() as $rute) {
            if (! in_array('GET', $rute->methods(), true)) continue;
            $nama = $rute->getName();
            if ($nama === null || in_array($nama, self::LEWATI, true)) continue;
            if (str_contains($rute->uri(), '{')) continue;
            if (! in_array('auth', $rute->gatherMiddleware(), true)) continue;

            $dibuka++;
            Hak::lupakan();

            try {
                $status = $this->actingAs($u)->get('/'.ltrim($rute->uri(), '/'))->getStatusCode();
            } catch (\Throwable $e) {
                $gagal[] = "{$nama} ({$rute->uri()}) — lempar: ".mb_substr($e->getMessage(), 0, 200);
                continue;
            }

            if ($status >= 500) $gagal[] = "{$nama} ({$rute->uri()}) — HTTP {$status}";
        }

        $this->assertGreaterThan(50, $dibuka);

        return $gagal;
    }

    private function periksa(string $siapa, User $u): void
    {
        $gagal = $this->sapu($u);
        $this->assertSame([], $gagal, "Galat server untuk {$siapa}:\n  ".implode("\n  ", $gagal));
    }

    #[Test]
    public function admin_platform(): void
    {
        $this->pemilikUjiCoba();   // ada workspace pelanggan di basis data
        $this->periksa('admin', $this->admin());
    }

    #[Test]
    public function pemilik_workspace_uji_coba_gold(): void
    {
        $this->periksa('pemilik uji coba Gold', $this->pemilikUjiCoba());
    }

    #[Test]
    public function pemilik_gold_berbayar_dan_anggota_timnya(): void
    {
        $pemilik = $this->pelanggan('GOLD', Langganan::AKTIF, ['audit.smkp'], ['PAKET_SAFETY']);
        $this->periksa('pemilik Gold berbayar', $pemilik);

        $anggota = User::factory()->create(['company_id' => $pemilik->company_id, 'email_verified_at' => now()]);
        $anggota->forceFill(['tur_selesai_pada' => now()])->save();
        $this->periksa('anggota tim Gold', $anggota);
    }

    #[Test]
    public function pemilik_silver_dan_workspace_terbatas(): void
    {
        $this->periksa('pemilik Silver', $this->pelanggan('SILVER'));
        $this->periksa('workspace masa terbatas', $this->pelanggan('GOLD', Langganan::TERBATAS));
    }

    #[Test]
    public function akun_bronze_di_perusahaan_demo(): void
    {
        $this->periksa('Bronze demo', $this->bronze());
    }

    /** Update 31: pemilik IUP berdata audit, IUJP terhubung, dan auditinya. */
    #[Test]
    public function pemilik_iup_dengan_iujp_terhubung_dan_auditinya(): void
    {
        $pemilik = $this->pemilikUjiCoba();
        $this->actingAs($pemilik)->post('/workspace/tim/iujp', ['nama' => 'PT Kontraktor Asap'])->assertSessionHasNoErrors();
        $iujp = \App\Models\Company::query()->where('parent_id', $pemilik->company_id)->sole();

        $pemilik = $pemilik->fresh();
        foreach ([$pemilik->company_id, $iujp->id] as $cid) {
            $this->actingAs($pemilik)->post('/smkp', ['company_id' => $cid, 'tahun' => 2026, 'status' => 'berjalan'])->assertSessionHasNoErrors();
        }

        $auditi = User::factory()->create(['company_id' => $iujp->id, 'email_verified_at' => now(), 'audit_role' => User::ROLE_AUDITI]);
        $auditi->forceFill(['tur_selesai_pada' => now()])->save();

        $this->periksa('pemilik IUP berdata', $pemilik->fresh());
        $this->periksa('auditi IUJP terhubung', $auditi);
    }
}
