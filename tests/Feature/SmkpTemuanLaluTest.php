<?php

namespace Tests\Feature;

use App\Models\SmkpAudit;
use App\Support\SmkpTemuanLalu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Inertia;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/**
 * Temuan audit tahun sebelumnya sebagai pengingat (port DBEST #51): di
 * halaman Temuan dan penilaian elemen, tanpa mengubah apa pun.
 */
class SmkpTemuanLaluTest extends TestCase
{
    use RefreshDatabase, DataGrup;

    private function audit(int $tahun, array $lain = []): SmkpAudit
    {
        return SmkpAudit::withoutGlobalScopes()->create(['company_id' => $this->pjp->id, 'tahun' => $tahun, 'status' => 'berjalan', 'tahap' => 1] + $lain);
    }

    public function test_temuan_tahun_sebelumnya_terdekat_tampil_sebagai_pengingat(): void
    {
        $this->siapkanGrup();
        $lama = $this->audit(2023);
        $lama->findings()->create(['kode_kriteria' => 'I.1', 'jenis' => 'mayor', 'uraian' => 'Lama sekali', 'status' => 'Closed']);
        $lalu = $this->audit(2024);
        $lalu->findings()->create(['kode_kriteria' => 'I.1', 'jenis' => 'minor', 'uraian' => 'Kebijakan belum disosialisasikan', 'deskripsi' => 'Kebijakan belum disosialisasikan kepada pekerja.', 'status' => 'Open']);
        $lalu->findings()->create(['kode_kriteria' => 'II.2', 'jenis' => 'minor', 'uraian' => 'IBPR belum ditinjau', 'status' => 'Closed']);
        // Audit grup lebih baru tetapi bukan pembanding audit perusahaan sendiri.
        $this->audit(2025, ['lingkup' => SmkpAudit::LINGKUP_GRUP, 'perusahaan_luar' => 'PT Rekaan'])
            ->findings()->create(['kode_kriteria' => 'I.1', 'jenis' => 'minor', 'uraian' => 'Grup', 'status' => 'Open']);
        $kini = $this->audit(2026);

        $this->assertSame($lalu->id, SmkpTemuanLalu::sebelumnya($kini)?->id);
        $this->assertNull(SmkpTemuanLalu::sebelumnya($lama));

        $auditor = $this->auditor($this->induk);
        $this->actingAs($auditor)->get("/smkp/{$kini->id}/temuan")->assertOk()->assertInertia(fn (Inertia $p) => $p
            ->where('temuanLalu.tahun', 2024)
            ->has('temuanLalu.semua', 2)
            ->where('temuanLalu.semua.0.kode', 'I.1')
            ->where('temuanLalu.semua.0.deskripsi', 'Kebijakan belum disosialisasikan kepada pekerja.'));

        // Penilaian elemen I hanya memuat temuan berkode I.
        $this->get("/smkp/{$kini->id}/elemen/I")->assertOk()->assertInertia(fn (Inertia $p) => $p
            ->where('temuanLalu.tahun', 2024)
            ->has('temuanLalu.semua', 1)
            ->where('temuanLalu.semua.0.kode', 'I.1'));

        // Tanpa audit tahun sebelumnya: kosong.
        $this->get("/smkp/{$lama->id}/temuan")->assertInertia(fn (Inertia $p) => $p
            ->where('temuanLalu.tahun', null)->has('temuanLalu.semua', 0));
        $this->assertSame(0, $kini->findings()->count());
    }
}
