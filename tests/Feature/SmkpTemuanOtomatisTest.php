<?php

namespace Tests\Feature;

use App\Models\{SmkpAudit, SmkpFinding};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Inertia;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/**
 * Update 94 (port DBEST #37): butir Minor/Mayor langsung menjadi temuan saat
 * penilaian disimpan, mengikuti nilai selama belum disunting, dan temuan yang
 * sudah disunting hanya diberi tanda untuk ditinjau.
 */
class SmkpTemuanOtomatisTest extends TestCase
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

        return SmkpAudit::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    private function nilai(SmkpAudit $a, array $v): void
    {
        $this->post("/smkp/{$a->id}/elemen/I", ['k' => array_map(fn ($x) => ['v' => $x, 'ket' => 'Catatan '.$x], $v)])
            ->assertSessionHasNoErrors();
    }

    private function temuan(SmkpAudit $a): array
    {
        return SmkpFinding::where('audit_id', $a->id)->orderBy('id')->get()
            ->mapWithKeys(fn (SmkpFinding $t) => [$t->kode_kriteria => $t->jenis.' '.$t->nomor])->all();
    }

    public function test_nilai_minor_mayor_langsung_menjadi_temuan_yang_mengikuti_nilai(): void
    {
        $a = $this->buat();
        $this->nilai($a, ['I.1' => 0, 'I.2' => 2, 'I.3' => 99]);
        $this->assertSame(['I.1' => 'mayor IU-MYR-01-2026', 'I.2' => 'minor IU-MNR-01-2026'], $this->temuan($a));
        $i1 = SmkpFinding::where('audit_id', $a->id)->where('kode_kriteria', 'I.1')->firstOrFail();
        $this->assertNull($i1->akar_masalah, 'Catatan auditor tidak menjadi akar masalah.');
        $this->assertNotEmpty($i1->sidik_otomatis);

        // Mayor menjadi Minor: kategori dan nomor ikut berpindah; butir yang kini sesuai dihapus.
        $this->nilai($a, ['I.1' => 2, 'I.2' => 99]);
        $this->assertSame(['I.1' => 'minor IU-MNR-01-2026'], $this->temuan($a));

        // Seri yang seluruhnya otomatis dinomori urut kriteria.
        $this->nilai($a, ['I.4' => 2, 'I.2' => 2]);
        $this->get("/smkp/{$a->id}/temuan")->assertInertia(fn (Inertia $p) => $p
            ->where('usulan', [])
            ->where('temuan', fn ($t) => collect($t)->pluck('nomor', 'kode')->all() === ['I.1' => 'IU-MNR-01-2026', 'I.2' => 'IU-MNR-02-2026', 'I.4' => 'IU-MNR-03-2026'])
            ->where('temuan.0.otomatis', true)->where('temuan.0.tinjau', false));
    }

    public function test_temuan_yang_disunting_tidak_diubah_dan_ditandai_untuk_ditinjau(): void
    {
        $a = $this->buat();
        $this->nilai($a, ['I.1' => 0, 'I.2' => 2]);
        $i1 = SmkpFinding::where('audit_id', $a->id)->where('kode_kriteria', 'I.1')->firstOrFail();
        $this->put("/smkp/{$a->id}/temuan/{$i1->id}", ['status' => 'Open', 'penanggung_jawab' => 'KTT'])->assertSessionHasNoErrors();
        $this->assertSame('disunting', $i1->fresh()->sidik_otomatis);

        $this->nilai($a, ['I.1' => 99, 'I.2' => 99]);
        $this->assertSame(['I.1' => 'mayor IU-MYR-01-2026'], $this->temuan($a), 'Suntingan auditor tidak dihapus atau diubah.');
        $this->get("/smkp/{$a->id}/temuan")->assertInertia(fn (Inertia $p) => $p
            ->where('temuan.0.tinjau', true)->where('temuan.0.otomatis', false));

        // Temuan manual (tanpa sidik) tidak pernah diberi tanda tinjau.
        $a->findings()->create(['nomor' => 'M-1', 'kode_kriteria' => 'I.3', 'jenis' => 'minor', 'uraian' => 'Manual', 'status' => 'Open']);
        $this->get("/smkp/{$a->id}/temuan")->assertInertia(fn (Inertia $p) => $p
            ->where('temuan', fn ($t) => collect($t)->where('kode', 'I.3')->first()['tinjau'] === false));
    }

    public function test_temuan_yang_dihapus_tidak_muncul_lagi_tanpa_nilai_baru(): void
    {
        $a = $this->buat();
        $this->nilai($a, ['I.1' => 0, 'I.2' => 2]);
        $i1 = SmkpFinding::where('audit_id', $a->id)->where('kode_kriteria', 'I.1')->firstOrFail();
        $this->delete("/smkp/{$a->id}/temuan/{$i1->id}")
            ->assertSessionHas('ok', 'Temuan dihapus. Butir I.1 masih bernilai di bawah 100% dan tetap tercantum di usulan temuan.');

        // Butir lain disimpan: I.1 tetap di usulan, bukan temuan.
        $this->nilai($a, ['I.1' => 0, 'I.4' => 2]);
        $this->assertSame(['I.2', 'I.4'], array_keys($this->temuan($a)));
        $this->get("/smkp/{$a->id}/temuan")->assertInertia(fn (Inertia $p) => $p
            ->where('usulan', fn ($u) => collect($u)->pluck('kode')->all() === ['I.1']));

        // Nilainya diubah: menjadi temuan lagi.
        $this->nilai($a, ['I.1' => 1]);
        $this->assertArrayHasKey('I.1', $this->temuan($a));

        // Angkat manual memakai pembuat yang sama dan tidak menggandakan.
        $this->post("/smkp/{$a->id}/temuan/angkat")->assertSessionHas('ok', 'Tidak ada temuan baru.');
        $this->assertCount(3, $this->temuan($a));
    }

    public function test_auditi_tidak_dapat_menyimpan_nilai(): void
    {
        $a = $this->buat();
        $this->actingAs($this->auditi($this->induk))->post("/smkp/{$a->id}/elemen/I", ['k' => ['I.1' => ['v' => 0]]])->assertForbidden();
        $this->assertSame([], $this->temuan($a));
    }

    public function test_nomor_selalu_urut_kategori_lalu_kriteria_termasuk_suntingan(): void
    {
        $a = $this->buat();
        $this->nilai($a, ['I.2' => 2, 'I.4' => 2]);
        $i4 = SmkpFinding::where('audit_id', $a->id)->where('kode_kriteria', 'I.4')->firstOrFail();
        // Nomor ketikan diabaikan selama audit belum selesai; temuan suntingan tetap ikut disusun.
        $this->put("/smkp/{$a->id}/temuan/{$i4->id}", ['status' => 'Open', 'nomor' => 'KTS-99'])->assertSessionHasNoErrors();
        $this->assertSame('IU-MNR-02-2026', $i4->fresh()->nomor);

        // Butir di tengah urutan: suntingan ikut bergeser.
        $this->nilai($a, ['I.3' => 2]);
        $this->assertSame(['I.2' => 'minor IU-MNR-01-2026', 'I.4' => 'minor IU-MNR-03-2026', 'I.3' => 'minor IU-MNR-02-2026'], $this->temuan($a));

        // Temuan yang dihapus masih di usulan dan memegang nomornya; nomor lain tidak bergeser.
        $i3 = SmkpFinding::where('audit_id', $a->id)->where('kode_kriteria', 'I.3')->firstOrFail();
        $this->delete("/smkp/{$a->id}/temuan/{$i3->id}")->assertSessionHasNoErrors();
        $this->assertSame(['I.2' => 'minor IU-MNR-01-2026', 'I.4' => 'minor IU-MNR-03-2026'], $this->temuan($a));
        $this->get("/smkp/{$a->id}/temuan")->assertInertia(fn (Inertia $p) => $p
            ->where('usulan.0.kode', 'I.3')->where('usulan.0.nomor', 'IU-MNR-02-2026')
            ->where('nomorOtomatis', true)->where('nomorBaku', true));

        // Pindah kategori: kedua seri disusun ulang.
        $this->put("/smkp/{$a->id}/temuan/{$i4->id}", ['status' => 'Open', 'jenis' => 'mayor'])->assertSessionHasNoErrors();
        $this->assertSame(['I.2' => 'minor IU-MNR-01-2026', 'I.4' => 'mayor IU-MYR-01-2026'], $this->temuan($a));

        // Audit selesai tidak diubah dan nomornya boleh diketik; Susun ulang nomor memakai nomor baku.
        $a->forceFill(['status' => 'selesai'])->save();
        $this->put("/smkp/{$a->id}/temuan/{$i4->id}", ['status' => 'Open', 'nomor' => 'KTS-99'])->assertSessionHasNoErrors();
        $this->assertSame('KTS-99', $i4->fresh()->nomor);
        $this->get("/smkp/{$a->id}/temuan")->assertInertia(fn (Inertia $p) => $p->where('nomorOtomatis', false)->where('nomorBaku', false));
        $this->post("/smkp/{$a->id}/temuan/nomor-ulang")->assertSessionHasNoErrors();
        $this->assertSame('IU-MYR-01-2026', $i4->fresh()->nomor);
    }
}
