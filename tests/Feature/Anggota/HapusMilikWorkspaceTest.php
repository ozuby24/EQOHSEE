<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\Langganan;
use App\Models\{ComplianceSubject, Document, KoAction, KoObject, SmkpAudit, User};
use App\Support\Anggota\PeranWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Pemilik workspace Cloud menghapus data workspace-nya sendiri — dan
 * hanya itu (PASANG Update 31).
 *
 * Sebelumnya setiap rute hapus modul audit memakai can:admin: pemilik
 * workspace berbayar melihat tombol Hapus, menekannya, dan mendapat 403
 * untuk audit yang ia buat sendiri. Yang dibuka kini sempit dan
 * gagal-tertutup: baris bersama tanpa perusahaan dan baris penyewa lain
 * tetap hanya dapat dihapus admin.
 */
class HapusMilikWorkspaceTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    private User $pemilik;
    private User $staf;
    private User $tetangga;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();

        $this->pemilik = $this->pelanggan('DIAMOND', Langganan::AKTIF, []);
        PeranWorkspace::selaraskan($this->pemilik->company);
        $this->pemilik->refresh();
        $this->staf = User::factory()->create(['company_id' => $this->pemilik->company_id, 'email_verified_at' => now(),
            'audit_role' => User::ROLE_AUDITOR, 'ko_role' => 'pengawas']);
        $this->staf->forceFill(['tur_selesai_pada' => now()])->save();

        $this->tetangga = $this->pelanggan('DIAMOND', Langganan::AKTIF, []);
        PeranWorkspace::selaraskan($this->tetangga->company);
        $this->tetangga->refresh();
    }

    private function audit(?int $companyId, int $tahun = 2026): SmkpAudit
    {
        return SmkpAudit::withoutGlobalScopes()->create(['company_id' => $companyId, 'tahun' => $tahun, 'status' => 'draft', 'tahap' => 1, 'hasil' => []]);
    }

    private function objekKo(?int $companyId, string $kode = 'KO-1'): KoObject
    {
        return KoObject::withoutGlobalScopes()->create(['company_id' => $companyId, 'kode' => $kode, 'nama' => 'Crane', 'kategori' => 'Peralatan']);
    }

    #[Test]
    public function pemilik_menghapus_audit_smkp_workspace_sendiri_bukan_milik_orang(): void
    {
        $milik = $this->audit($this->pemilik->company_id);
        $orang = $this->audit($this->tetangga->company_id);

        $this->actingAs($this->pemilik)->get("/smkp/{$milik->id}/ubah")->assertInertia(fn ($p) => $p->where('bisaHapus', true));
        $this->actingAs($this->staf)->get("/smkp/{$milik->id}/ubah")->assertInertia(fn ($p) => $p->where('bisaHapus', false));

        $this->actingAs($this->staf)->delete("/smkp/{$milik->id}")->assertForbidden();        // auditor biasa: bukan pemilik
        $this->actingAs($this->pemilik)->delete("/smkp/{$orang->id}")->assertNotFound();     // di luar jangkauan
        $this->actingAs($this->pemilik)->delete("/smkp/{$milik->id}")->assertRedirect();

        $this->assertNull(SmkpAudit::withoutGlobalScopes()->find($milik->id));
        $this->assertNotNull(SmkpAudit::withoutGlobalScopes()->find($orang->id));
    }

    #[Test]
    public function baris_bersama_tanpa_perusahaan_hanya_dihapus_admin(): void
    {
        $bersama = Document::withoutGlobalScopes()->create(['kode' => 'SOP-BERSAMA', 'judul' => 'Prosedur bersama',
            'jenis' => 'Prosedur', 'status' => 'berlaku', 'revisi' => 0, 'company_id' => null]);
        $objekBersama = $this->objekKo(null, 'KO-BERSAMA');

        $this->actingAs($this->pemilik)->delete("/dokumen/{$bersama->id}")->assertForbidden();
        $this->actingAs($this->pemilik)->delete("/ko/objek/{$objekBersama->id}")->assertForbidden();
        $this->assertNotNull(Document::withoutGlobalScopes()->find($bersama->id));
        $this->assertNotNull(KoObject::withoutGlobalScopes()->find($objekBersama->id));

        $this->actingAs($this->admin())->delete("/dokumen/{$bersama->id}")->assertRedirect();
        $this->assertNull(Document::withoutGlobalScopes()->find($bersama->id));
    }

    #[Test]
    public function pemilik_menghapus_data_ko_dan_kepatuhan_workspace_sendiri(): void
    {
        $objek = $this->objekKo($this->pemilik->company_id);
        $subjek = ComplianceSubject::withoutGlobalScopes()->create([
            'company_id' => $this->pemilik->company_id, 'sumber' => 'Peraturan', 'kode' => 'S1', 'jenis' => 'Undang-Undang',
            'nomor' => 'Undang-Undang Nomor 1 Tahun 1970', 'judul' => 'Keselamatan Kerja', 'aspek' => 'safety', 'tahun' => 2026, 'status' => 'Tetap',
        ]);
        $butir = $subjek->points()->create(['penunjuk' => 'Pasal 3', 'rangkuman' => 'Syarat keselamatan', 'order_index' => 1]);

        $this->actingAs($this->staf)->delete("/ko/objek/{$objek->id}")->assertForbidden();
        $this->actingAs($this->pemilik)->delete("/kepatuhan/butir/{$butir->id}")->assertRedirect();
        $this->actingAs($this->pemilik)->delete("/kepatuhan/{$subjek->id}")->assertRedirect();
        $this->actingAs($this->pemilik)->delete("/ko/objek/{$objek->id}")->assertRedirect();

        $this->assertNull(KoObject::withoutGlobalScopes()->find($objek->id));
        $this->assertNull(ComplianceSubject::withoutGlobalScopes()->find($subjek->id));
    }

    #[Test]
    public function butir_kepatuhan_penyewa_lain_tidak_dapat_ditemukan(): void
    {
        $subjek = ComplianceSubject::withoutGlobalScopes()->create([
            'company_id' => $this->tetangga->company_id, 'sumber' => 'Peraturan', 'kode' => 'S9', 'jenis' => 'Undang-Undang',
            'nomor' => 'Undang-Undang Nomor 9 Tahun 1970', 'judul' => 'Milik tetangga', 'aspek' => 'safety', 'tahun' => 2026, 'status' => 'Tetap',
        ]);
        $butir = $subjek->points()->create(['penunjuk' => 'Pasal 9', 'rangkuman' => 'Milik tetangga', 'order_index' => 1]);

        $this->actingAs($this->pemilik)->delete("/kepatuhan/butir/{$butir->id}")->assertNotFound();
        $this->actingAs($this->pemilik)->put("/kepatuhan/butir/{$butir->id}", ['status' => 'Comply'])->assertNotFound();
        $this->assertNotNull($butir->fresh());
    }

    #[Test]
    public function tindak_lanjut_ko_penyewa_lain_tidak_dapat_ditimpa(): void
    {
        $objekOrang = $this->objekKo($this->tetangga->company_id, 'KO-T');
        $aksiOrang = KoAction::create(['ko_object_id' => $objekOrang->id, 'sumber' => 'Manual', 'uraian' => 'Rahasia tetangga',
            'prioritas' => 'Tinggi', 'status' => 'Terbuka']);
        $objekSaya = $this->objekKo($this->pemilik->company_id, 'KO-S');

        $this->actingAs($this->pemilik)->post('/ko/tindak', [
            'id' => $aksiOrang->id, 'ko_object_id' => $objekSaya->id, 'sumber' => 'Manual',
            'uraian' => 'Diambil alih', 'prioritas' => 'Rendah', 'status' => 'Selesai',
        ])->assertNotFound();
        $this->actingAs($this->pemilik)->delete("/ko/tindak/{$aksiOrang->id}")->assertNotFound();

        $aksiOrang->refresh();
        $this->assertSame([$objekOrang->id, 'Rahasia tetangga'], [$aksiOrang->ko_object_id, $aksiOrang->uraian]);
    }

    #[Test]
    public function server_dedicated_tidak_berubah(): void
    {
        config(['anggota.mode' => 'dedicated']);
        $milik = $this->audit($this->pemilik->company_id);

        $this->actingAs($this->pemilik)->delete("/smkp/{$milik->id}")->assertForbidden();
        $this->assertNotNull(SmkpAudit::withoutGlobalScopes()->find($milik->id));
    }
}
