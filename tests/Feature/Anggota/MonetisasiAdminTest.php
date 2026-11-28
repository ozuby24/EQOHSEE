<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\Langganan;
use App\Models\Company;
use App\Models\Iklan\{Kampanye, Pengiklan};
use App\Support\Anggota\Metrik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Monetization Center & Iklan & Sponsor — hanya admin platform. */
class MonetisasiAdminTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
    }

    /** PNG 1×1 sungguhan tanpa GD (ekstensi GD tidak selalu terpasang di mesin pengembang). */
    private function png(string $nama): UploadedFile
    {
        $jalur = tempnam(sys_get_temp_dir(), 'png');
        file_put_contents($jalur, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));

        return new UploadedFile($jalur, $nama, 'image/png', null, true);
    }

    #[Test]
    public function mrr_menghitung_langganan_berbayar_dan_add_on(): void
    {
        $this->pelanggan('GOLD');
        $this->pelanggan('DIAMOND', tambahan: ['PAKET_ESG'], modul: []);
        $this->pelanggan('SILVER', siklus: 'tahunan');
        $this->pelanggan('GOLD', Langganan::UJI_COBA);

        $this->assertSame(399000 + 799000 + 999000 + (int) round(1490000 / 12), Metrik::mrr());
    }

    #[Test]
    public function halaman_admin_hanya_untuk_admin(): void
    {
        $this->actingAs($this->bronze())->get('/admin/monetisasi')->assertForbidden();
        $this->actingAs($this->bronze())->get('/admin/iklan')->assertForbidden();

        $a = $this->admin();
        $this->actingAs($a)->get('/admin/monetisasi')->assertOk()->assertInertia(fn ($p) => $p->component('Admin/Monetisasi'));
        $this->actingAs($a)->get('/admin/iklan')->assertOk()->assertInertia(fn ($p) => $p->component('Admin/Iklan'));
    }

    #[Test]
    public function admin_memberikan_paket_tanpa_tagihan(): void
    {
        $c = Company::create(['name' => 'PT Migrasi', 'code' => 'MIG', 'demo' => false]);

        $this->actingAs($this->admin())->post('/admin/monetisasi/berikan', [
            'company_id' => $c->id, 'paket' => 'GOLD', 'siklus' => 'tahunan',
            'sampai' => today()->addYear()->toDateString(), 'alasan' => 'Pelanggan lama pindah ke Cloud',
        ])->assertRedirect()->assertSessionHas('sukses');

        $this->assertSame('GOLD', Langganan::hidupUntuk($c->id)->paket->kode);

        $this->actingAs($this->admin())->post('/admin/monetisasi/berikan', [
            'company_id' => $this->demo->id, 'paket' => 'GOLD', 'siklus' => 'tahunan',
            'sampai' => today()->addYear()->toDateString(), 'alasan' => 'tidak boleh',
        ])->assertSessionHasErrors('company_id');
    }

    #[Test]
    public function admin_membuat_kampanye_sponsor_dan_eksklusif_tidak_boleh_bentrok(): void
    {
        $a = $this->admin();

        $this->actingAs($a)->post('/admin/iklan', [
            'model' => 'eksklusif', 'pengiklan' => 'PT Crane Andal', 'judul' => 'Sewa crane & riksa uji',
            'tautan' => 'https://contoh.id/crane', 'target' => ['angkat'], 'harga' => 2500000, 'aktif' => true,
            'gambar' => $this->png('crane.png'),
        ])->assertRedirect()->assertSessionHas('sukses');

        $k = Kampanye::query()->where('judul', 'Sewa crane & riksa uji')->firstOrFail();
        $this->assertSame('gambar', $k->jenis_materi);
        $this->assertSame(['angkat'], $k->target_modul);
        $this->assertTrue(Pengiklan::query()->where('nama', 'PT Crane Andal')->exists());

        $this->actingAs($a)->post('/admin/iklan', [
            'model' => 'eksklusif', 'pengiklan' => 'PT Lain', 'judul' => 'Bentrok', 'target' => ['angkat'], 'harga' => 1500000,
        ])->assertSessionHasErrors('target');

        $this->actingAs($a)->post('/admin/iklan', [
            'model' => 'ecpm', 'pengiklan' => 'PT Lain', 'judul' => 'Tautan berbahaya', 'tautan' => 'javascript:alert(1)', 'harga' => 60000,
        ])->assertSessionHasErrors('tautan');

        $this->actingAs($a)->get("/admin/iklan/{$k->id}/laporan.csv")->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }
}
