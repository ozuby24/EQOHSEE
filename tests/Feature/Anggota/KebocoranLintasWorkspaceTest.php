<?php

namespace Tests\Feature\Anggota;

use App\Models\Company;
use App\Models\User;
use App\Support\Anggota\{Hak, Workspace};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tidak ada halaman yang memperlihatkan penyewa lain (PASANG Update 31).
 *
 * Di server dedicated, seluruh pengguna adalah karyawan satu pelanggan:
 * daftar "semua pengguna" di formulir PIC, peserta, atau anggota tim
 * tidak membocorkan apa pun. Di EQOHSEE Cloud daftar yang sama memuat
 * nama dan surel pelanggan lain — dan seluruh akun Bronze berbagi SATU
 * perusahaan demo, sehingga "rekan satu perusahaan" bagi mereka berarti
 * setiap orang asing yang pernah mendaftar.
 *
 * Uji ini membuka setiap halaman GET sebagai beberapa jenis akun dan
 * memastikan penanda milik workspace tetangga tidak pernah muncul di
 * halamannya — lebih dapat diandalkan daripada memeriksa daftar
 * controller satu per satu, sebab halaman baru ikut tersapu dengan
 * sendirinya.
 */
class KebocoranLintasWorkspaceTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    private const LEWATI = ['logout', 'sanctum.csrf-cookie', 'ignition.healthCheck', 'storage.local'];

    /** Penanda yang hanya dimiliki workspace tetangga dan akun Bronze lain. */
    private const PENANDA = [
        'Zubaedah Tetangga', 'zubaedah.rahasia@tetangga.test', 'PT Tetangga Rahasia Abadi',
        'Markonah Staf Tetangga', 'Bronze Asing Rahasia', 'asing.rahasia@bronze.test',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();

        // Workspace tetangga, dengan pemilik dan seorang staf.
        $tetangga = User::factory()->create(['name' => 'Zubaedah Tetangga', 'email' => 'zubaedah.rahasia@tetangga.test',
            'company_id' => $this->demo->id, 'email_verified_at' => now()]);
        Workspace::buat($tetangga, ['nama' => 'PT Tetangga Rahasia Abadi', 'izin' => 'IUP']);
        User::factory()->create(['name' => 'Markonah Staf Tetangga', 'company_id' => $tetangga->refresh()->company_id,
            'email_verified_at' => now()]);

        // Akun Bronze lain di perusahaan demo yang sama.
        User::factory()->create(['name' => 'Bronze Asing Rahasia', 'email' => 'asing.rahasia@bronze.test',
            'company_id' => $this->demo->id, 'email_verified_at' => now()]);
        Hak::lupakan();
    }

    /** @return list<string> */
    private function sapu(User $u): array
    {
        $bocor = [];

        foreach (Route::getRoutes() as $rute) {
            if (! in_array('GET', $rute->methods(), true)) continue;
            $nama = $rute->getName();
            if ($nama === null || in_array($nama, self::LEWATI, true)) continue;
            if (str_contains($rute->uri(), '{')) continue;
            if (! in_array('auth', $rute->gatherMiddleware(), true)) continue;

            Hak::lupakan();
            $isi = (string) $this->actingAs($u)->get('/'.ltrim($rute->uri(), '/'))->getContent();

            foreach (self::PENANDA as $p) {
                if (str_contains($isi, $p) || str_contains($isi, json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
                    || str_contains($isi, str_replace('@', '@', $p))) {
                    $bocor[] = "{$nama} ({$rute->uri()}) memuat \"{$p}\"";
                }
            }
        }

        return array_values(array_unique($bocor));
    }

    private function periksa(string $siapa, User $u): void
    {
        $bocor = $this->sapu($u);
        $this->assertSame([], $bocor, "Data penyewa lain terlihat oleh {$siapa}:\n  ".implode("\n  ", $bocor));
    }

    #[Test]
    public function pemilik_workspace_tidak_melihat_penyewa_lain(): void
    {
        $u = $this->bronze();
        Workspace::buat($u, ['nama' => 'PT Penyewa Jujur', 'izin' => 'IUP']);
        $this->periksa('pemilik workspace', $u->refresh());
    }

    #[Test]
    public function anggota_workspace_tidak_melihat_penyewa_lain(): void
    {
        $pemilik = $this->pelanggan('DIAMOND', \App\Models\Anggota\Langganan::AKTIF, []);
        $anggota = User::factory()->create(['company_id' => $pemilik->company_id, 'email_verified_at' => now()]);
        $anggota->forceFill(['tur_selesai_pada' => now()])->save();
        $this->periksa('anggota workspace Diamond', $anggota);
    }

    #[Test]
    public function akun_bronze_tidak_melihat_akun_bronze_lain(): void
    {
        $this->periksa('akun Bronze', $this->bronze());
    }
}
