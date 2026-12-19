<?php

namespace Tests\Feature;

use App\Models\SmkpAudit;
use App\Models\SmkpFinding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/**
 * Uraian, bukti, dan deskripsi temuan yang panjang (rangkaian kalimat rubrik
 * sub-elemen bersub-sub) tersimpan; lewat batas ditolak dengan pesan (port DBEST #60).
 */
class SmkpTemuanPanjangTest extends TestCase
{
    use RefreshDatabase, DataGrup;

    public function test_teks_panjang_tersimpan_dan_lewat_batas_ditolak_dengan_pesan(): void
    {
        $this->siapkanGrup();
        $a = SmkpAudit::withoutGlobalScopes()->create(['company_id' => $this->pjp->id, 'tahun' => 2026, 'status' => 'berjalan', 'tahap' => 2]);
        $t = $a->findings()->create(['kode_kriteria' => 'IV.2', 'jenis' => 'mayor', 'uraian' => 'Awal', 'status' => 'Open']);
        $this->actingAs($this->auditor($this->induk));

        $panjang = str_repeat('Pengelolaan lingkungan kerja belum memadai. ', 250);   // sekitar 11.000 karakter
        $this->put("/smkp/{$a->id}/temuan/{$t->id}", ['status' => 'Open', 'uraian' => $panjang, 'deskripsi' => $panjang, 'bukti' => $panjang])
            ->assertSessionHasNoErrors();
        $this->assertSame(trim($panjang), trim((string) $t->fresh()->uraian));

        $this->put("/smkp/{$a->id}/temuan/{$t->id}", ['status' => 'Open', 'uraian' => str_repeat('a', SmkpFinding::MAKS_TEKS + 1)])
            ->assertSessionHasErrors('uraian');
    }
}
