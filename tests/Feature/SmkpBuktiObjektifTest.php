<?php

namespace Tests\Feature;

use App\Models\SmkpAudit;
use App\Support\{SmkpKesesuaian, SmkpSampel};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Inertia;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/**
 * Update 95 (port DBEST #38): bukti objektif tiap butir penilaian berisi
 * dokumen dan rekaman yang diminta Rencana Audit selama tidak disunting.
 */
class SmkpBuktiObjektifTest extends TestCase
{
    use RefreshDatabase, DataGrup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanGrup();
    }

    private function buat(): SmkpAudit
    {
        $this->actingAs($this->auditor($this->induk))->post('/smkp', [
            'company_id' => $this->induk->id, 'tahun' => 2026, 'status' => 'berjalan', 'ketua_auditor' => 'Ketua Uji',
        ])->assertSessionHasNoErrors();
        $a = SmkpAudit::withoutGlobalScopes()->latest('id')->firstOrFail();
        $a->forceFill(['rencana' => ['metode_sampel' => [
            'I.1' => ['metode' => 'Tinjauan Dokumen dan Rekaman, Wawancara', 'sampel' => "I.1-D01 SOP Penyusunan Kebijakan (PIC: HSE)\nIBPR:\n- Dept. Produksi\n- Dept. Plant\nWawancara 2 orang:\n1 orang KTT\n1 orang Pengawas\nJumlah sampel: 3 dari 10 dokumen (persen 30%)"],
            'I.2' => ['metode' => 'Observasi', 'sampel' => 'Area pit'],
        ]]])->save();

        return $a;
    }

    public function test_teks_bukti_objektif_dari_sampel_rencana(): void
    {
        $this->assertSame('Dokumen dan rekaman: SOP A; Daftar hadir (Dept. HSE)',
            SmkpSampel::teksBuktiObjektif(['metode' => '', 'sampel' => "SOP A; Daftar hadir\n- Dept. HSE\nJumlah sampel: 1 dari 7 departemen"]));
        $this->assertSame('', SmkpSampel::teksBuktiObjektif(['metode' => 'Observasi, Wawancara', 'sampel' => 'SOP A']));
    }

    public function test_bukti_temuan_menggabungkan_rincian_sub_elemen(): void
    {
        $r = ['metode_sampel' => [
            'III.12.1' => ['metode' => 'Tinjauan Dokumen', 'sampel' => 'SOP A; Daftar hadir'],
            'III.12.2' => ['metode' => 'Tinjauan Rekaman', 'sampel' => "SOP A\nCatatan inspeksi"],
        ]];
        $this->assertSame('Dokumen dan rekaman: SOP A; Daftar hadir; Catatan inspeksi', SmkpSampel::buktiTemuan($r, 'III.12'));
        $this->assertSame('Dokumen dan rekaman: SOP A; Catatan inspeksi', SmkpSampel::buktiTemuan($r, 'III.12.2'));
        $this->assertSame('', SmkpSampel::buktiTemuan($r, 'III.1'));
    }

    public function test_bukti_bawaan_tidak_disimpan_dan_suntingan_disimpan(): void
    {
        $a = $this->buat();
        $bawaan = 'Dokumen dan rekaman: SOP Penyusunan Kebijakan; IBPR (Dept. Produksi, Dept. Plant)';

        $this->get("/smkp/{$a->id}/elemen/I")->assertInertia(fn (Inertia $p) => $p
            ->where('sub.0.butir.0.kode', 'I.1')->where('sub.0.butir.0.buktiRencana', $bawaan)
            ->where('sub.1.butir.0.buktiRencana', ''));

        $this->post("/smkp/{$a->id}/elemen/I", ['k' => ['I.1' => ['v' => 4, 'bukti' => $bawaan]]])->assertSessionHasNoErrors();
        $this->assertSame('', $a->fresh()->hasil['I.1']['bukti'], 'Sama dengan bawaan: tetap mengikuti Rencana Audit.');
        $this->assertSame($bawaan, collect(SmkpKesesuaian::otomatis($a->fresh()))->firstWhere('kode', 'I.1')['bukti']);

        $panjang = 'SOP-K3-012 rev. 2; '.str_repeat('x', 900);
        $this->post("/smkp/{$a->id}/elemen/I", ['k' => ['I.1' => ['v' => 4, 'bukti' => $panjang]]])->assertSessionHasNoErrors();
        $this->assertSame($panjang, $a->fresh()->hasil['I.1']['bukti']);
        $this->assertSame($panjang, collect(SmkpKesesuaian::otomatis($a->fresh()))->firstWhere('kode', 'I.1')['bukti']);

        $this->post("/smkp/{$a->id}/elemen/I", ['k' => ['I.1' => ['v' => 4, 'bukti' => str_repeat('y', 3001)]]])->assertSessionHasErrors('k.I.1.bukti');
    }
}
