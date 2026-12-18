<?php

namespace Tests\Feature;

use App\Models\SmkpAudit;
use App\Support\Smkp;
use App\Support\SmkpBerkasSah;
use App\Support\SmkpTahap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Inertia;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/** Berkas sah: pindaian bertanda tangan & bercap (port DBEST #34). */
class SmkpBerkasSahTest extends TestCase
{
    use DataGrup, RefreshDatabase;

    private function audit(): SmkpAudit
    {
        return SmkpAudit::withoutGlobalScopes()->create(['company_id' => $this->induk->id, 'tahun' => 2026, 'status' => 'berjalan', 'tahap' => 1]);
    }

    private function pdf(string $nama = 'laporan bertanda tangan.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nama, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    public function test_unggah_lihat_ganti_dan_hapus(): void
    {
        Storage::fake('local');
        $this->siapkanGrup();
        $a = $this->audit();
        $admin = $this->admin();

        $this->actingAs($admin)->post("/smkp/{$a->id}/formulir/sah/laporan", ['berkas' => $this->pdf()])->assertSessionHasNoErrors();
        $b = SmkpBerkasSah::daftar($a->fresh())['laporan'];
        $this->assertStringStartsWith(SmkpBerkasSah::folder($a->id).'/laporan-', $b['jalur']);
        $this->assertSame('laporan bertanda tangan.pdf', $b['nama']);
        Storage::disk('local')->assertExists($b['jalur']);

        $this->get("/smkp/{$a->id}/formulir")->assertInertia(fn (Inertia $p) => $p
            ->where('sah.laporan.nama', 'laporan bertanda tangan.pdf')->missing('sah.laporan.jalur')->where('sahWajib', ['laporan']));
        $this->get("/smkp/{$a->id}/formulir/sah/laporan")->assertOk();
        $this->get("/smkp/{$a->id}/formulir/sah/respon")->assertNotFound();

        // Ganti: berkas lama dihapus.
        $this->post("/smkp/{$a->id}/formulir/sah/laporan", ['berkas' => $this->pdf('ulang.pdf')])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($b['jalur']);
        $baru = SmkpBerkasSah::daftar($a->fresh())['laporan']['jalur'];

        // Jenis berkas lain ditolak.
        $this->post("/smkp/{$a->id}/formulir/sah/laporan", ['berkas' => UploadedFile::fake()->create('x.docx', 10)])->assertSessionHasErrors('berkas');
        $this->post("/smkp/{$a->id}/formulir/sah/sembarang", ['berkas' => $this->pdf()])->assertNotFound();

        $this->delete("/smkp/{$a->id}/formulir/sah/laporan")->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($baru);
        $this->assertSame([], SmkpBerkasSah::daftar($a->fresh()));
    }

    public function test_hanya_auditor_yang_mengunggah_dan_jalur_titipan_diabaikan(): void
    {
        Storage::fake('local');
        $this->siapkanGrup();
        $a = $this->audit();

        $this->actingAs($this->auditi($this->induk))->post("/smkp/{$a->id}/formulir/sah/laporan", ['berkas' => $this->pdf()])->assertForbidden();
        $this->assertSame([], SmkpBerkasSah::daftar($a->fresh()));

        // Jalur di luar folder audit ini tidak pernah dikirim.
        $a->forceFill(['ttd_formulir' => ['sah' => ['laporan' => ['nama' => 'x.pdf', 'jalur' => 'lain/1/x.pdf']]]])->save();
        $this->assertSame([], SmkpBerkasSah::daftar($a->fresh()));
        $this->actingAs($this->admin())->get("/smkp/{$a->id}/formulir/sah/laporan")->assertNotFound();
    }

    public function test_pelaporan_menunggu_laporan_bertanda_tangan(): void
    {
        Storage::fake('local');
        $this->siapkanGrup();
        $a = $this->audit();
        $this->actingAs($this->admin());
        $kecukupan = [];
        foreach (Smkp::elemen() as $e) $kecukupan[$e['kode']] = ['status' => SmkpTahap::LENGKAP, 'ket' => ''];
        $this->post("/smkp/{$a->id}/tahap-1", ['kecukupan' => $kecukupan])->assertSessionHasNoErrors();
        $this->post("/smkp/{$a->id}/rencana", [
            'tujuan' => 'Menilai penerapan SMKP', 'kriteria' => 'Kepdirjen 185.K/37.04/DJB/2019', 'ruang_lingkup' => 'Seluruh kegiatan tambang',
            'tanggal_mulai' => '2026-10-20', 'tanggal_selesai' => '2026-10-22',
            'susunan' => [['tanggal' => '2026-10-20', 'waktu' => '08.00', 'kegiatan' => 'Rapat pembukaan', 'auditi' => 'KTT', 'auditor' => 'Tim']],
            'tugas' => [['nama' => 'Ketua Uji', 'peran' => 'Ketua', 'registrasi' => 'REG-1', 'lingkup' => 'Elemen I–VII']],
            'sumberdaya' => 'Kendaraan, APD', 'metode' => 'Wawancara, observasi, tinjauan dokumen',
            'pengesahan' => ['ktt' => ['nama' => 'KTT Uji'], 'ketua' => ['nama' => 'Ketua Uji']],
        ])->assertSessionHasNoErrors();
        $this->assertTrue($a->fresh()->siapTahapDua());

        $this->post("/smkp/{$a->id}/tahap", ['tahap' => SmkpTahap::PELAPORAN])
            ->assertSessionHasErrors(['tahap' => SmkpBerkasSah::pesanSelesai($a->fresh())]);
        $this->assertNotSame(SmkpTahap::PELAPORAN, (int) $a->fresh()->tahap);

        $this->post("/smkp/{$a->id}/formulir/sah/laporan", ['berkas' => $this->pdf()]);
        $this->post("/smkp/{$a->id}/tahap", ['tahap' => SmkpTahap::PELAPORAN])->assertSessionHasNoErrors();
        $this->assertSame('selesai', $a->fresh()->status);
    }
}
