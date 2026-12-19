<?php

namespace Tests\Feature;

use App\Models\SmkpAudit;
use App\Support\{Smkp, SmkpBerkasSah, SmkpLaporan, SmkpTahap};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Inertia;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/**
 * Laporan Audit tata KaIT 2025 (port DBEST): isian bagian 2.1, sebutan
 * singkat, pemberi kerja perusahaan jasa, Ruang Lingkup per area, dan berkas
 * sah (pindaian bertanda tangan) yang wajib sebelum audit selesai.
 */
class SmkpBerkasSahLaporanTest extends TestCase
{
    use RefreshDatabase, DataGrup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanGrup();
        Storage::fake('local');
    }

    private function audit(): SmkpAudit
    {
        $this->actingAs($this->auditor($this->induk))->post('/smkp', [
            'company_id' => $this->pjp->id, 'tahun' => 2026, 'status' => 'berjalan', 'ketua_auditor' => 'Ketua Uji',
        ])->assertRedirect();

        return SmkpAudit::withoutGlobalScopes()->firstOrFail();
    }

    private function pdf(string $nama = 'laporan.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nama, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
    }

    private function sampaiLapangan(SmkpAudit $a): void
    {
        $kecukupan = [];
        foreach (Smkp::elemen() as $e) $kecukupan[$e['kode']] = ['status' => SmkpTahap::LENGKAP, 'ket' => ''];
        $this->post("/smkp/{$a->id}/tahap-1", ['kecukupan' => $kecukupan, 'permulaan' => ['jumlah_pekerja' => '1820']])->assertSessionHasNoErrors();
        $this->post("/smkp/{$a->id}/rencana", [
            'tujuan' => 'Menilai penerapan SMKP', 'kriteria' => 'Kepdirjen 185.K/37.04/DJB/2019',
            'ruang_lingkup' => "Area Kantor IUP :\n- Kantor Site\nArea Penambangan :\n1. Front Penambangan\n2. Disposal",
            'tanggal_mulai' => '2026-10-20', 'tanggal_selesai' => '2026-10-22',
            'susunan' => [['tanggal' => '2026-10-20', 'waktu' => '08.00', 'kegiatan' => 'Rapat pembukaan', 'auditi' => 'KTT', 'auditor' => 'Tim']],
            'tugas' => [['nama' => 'Ketua Uji', 'peran' => 'Ketua', 'registrasi' => 'REG-1', 'lingkup' => 'Elemen I–VII']],
            'sumberdaya' => 'Kendaraan, APD', 'metode' => 'Wawancara, observasi, tinjauan dokumen',
            'pengesahan' => ['ktt' => ['nama' => 'KTT Uji'], 'pjo' => ['nama' => 'PJO Uji'], 'ketua' => ['nama' => 'Ketua Uji']],
        ])->assertSessionHasNoErrors();
        $this->post("/smkp/{$a->id}/tahap", ['tahap' => SmkpTahap::LAPANGAN])->assertSessionHasNoErrors();
    }

    public function test_unggah_lihat_ganti_dan_hapus_berkas_sah(): void
    {
        $a = $this->audit();

        $this->post("/smkp/{$a->id}/berkas-sah/laporan", ['berkas' => $this->pdf('Laporan TTD.pdf')])
            ->assertSessionHasNoErrors()->assertSessionHas('ok');
        $b = $a->fresh()->ttd_formulir['sah']['laporan'];
        $this->assertSame('Laporan TTD.pdf', $b['nama']);
        $this->assertSame('application/pdf', $b['mime']);
        $this->assertStringStartsWith('smkp-sah/'.$a->id.'/laporan-', $b['jalur']);
        Storage::disk('local')->assertExists($b['jalur']);

        $this->get("/smkp/{$a->id}/berkas-sah/laporan")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // Dokumen yang belum diunggah, atau kunci yang tidak dikenal.
        $this->get("/smkp/{$a->id}/berkas-sah/respon")->assertNotFound();
        $this->get("/smkp/{$a->id}/berkas-sah/lain")->assertNotFound();
        $this->post("/smkp/{$a->id}/berkas-sah/lain", ['berkas' => $this->pdf()])->assertNotFound();

        // Halaman isian menampilkan semua dokumen; Laporan wajib dan sudah ada.
        $this->get("/smkp/{$a->id}/laporan/isian")->assertOk()->assertInertia(fn (Inertia $p) => $p
            ->has('sah', count(SmkpBerkasSah::DOKUMEN))
            ->where('sah.0.kunci', 'laporan')->where('sah.0.wajib', true)->where('sah.0.berkas.nama', 'Laporan TTD.pdf')
            ->where('sah.1.berkas', null));

        // Ganti: berkas lama dihapus dari disk.
        $this->post("/smkp/{$a->id}/berkas-sah/laporan", ['berkas' => $this->pdf('Laporan Revisi.pdf')])->assertSessionHasNoErrors();
        $baru = $a->fresh()->ttd_formulir['sah']['laporan'];
        $this->assertNotSame($b['jalur'], $baru['jalur']);
        Storage::disk('local')->assertMissing($b['jalur']);
        Storage::disk('local')->assertExists($baru['jalur']);

        // Hapus: isian dan berkas hilang; tanda tangan formulir lain tidak tersentuh.
        $a->fresh()->forceFill(['ttd_formulir' => array_merge($a->fresh()->ttd_formulir, ['tanggal' => ['berita-acara' => ['ketua' => '2026-10-23']]])])->save();
        $this->delete("/smkp/{$a->id}/berkas-sah/laporan")->assertSessionHas('ok');
        $this->assertSame(['tanggal' => ['berita-acara' => ['ketua' => '2026-10-23']]], $a->fresh()->ttd_formulir);
        Storage::disk('local')->assertMissing($baru['jalur']);
    }

    public function test_hanya_pdf_atau_gambar_asli_yang_diterima(): void
    {
        $a = $this->audit();

        $this->post("/smkp/{$a->id}/berkas-sah/laporan", [])->assertSessionHasErrors(['berkas' => 'Pilih pindaian berkas yang sudah ditandatangani.']);
        $this->post("/smkp/{$a->id}/berkas-sah/laporan", ['berkas' => UploadedFile::fake()->createWithContent('laporan.docx', 'PK isi')])
            ->assertSessionHasErrors('berkas');
        // Ekstensi PDF tetapi isinya bukan PDF (berkas sungguhan: MIME dibaca dari isinya, bukan dari nama).
        $tmp = tempnam(sys_get_temp_dir(), 'sah');
        file_put_contents($tmp, "<?php echo 1;\n");
        $this->post("/smkp/{$a->id}/berkas-sah/laporan", ['berkas' => new UploadedFile($tmp, 'palsu.pdf', 'application/pdf', null, true)])
            ->assertSessionHasErrors('berkas');
        @unlink($tmp);
        $this->post("/smkp/{$a->id}/berkas-sah/laporan", ['berkas' => UploadedFile::fake()->create('besar.pdf', SmkpBerkasSah::MAKS_KB + 1, 'application/pdf')])
            ->assertSessionHasErrors('berkas');
        $this->assertNull($a->fresh()->ttd_formulir);
    }

    public function test_auditi_dan_penyewa_lain_tidak_dapat_mengubah_berkas_sah(): void
    {
        $a = $this->audit();
        $this->post("/smkp/{$a->id}/berkas-sah/laporan", ['berkas' => $this->pdf()])->assertSessionHasNoErrors();

        $auditi = $this->auditi($this->pjp);
        $this->actingAs($auditi)->post("/smkp/{$a->id}/berkas-sah/respon", ['berkas' => $this->pdf()])->assertForbidden();
        $this->actingAs($auditi)->delete("/smkp/{$a->id}/berkas-sah/laporan")->assertForbidden();

        // Penyewa lain: audit tidak terlihat sama sekali.
        $luar = $this->auditor($this->sister);
        $this->actingAs($luar)->post("/smkp/{$a->id}/berkas-sah/respon", ['berkas' => $this->pdf()])->assertNotFound();
        $this->actingAs($luar)->delete("/smkp/{$a->id}/berkas-sah/laporan")->assertNotFound();
        $this->actingAs($luar)->get("/smkp/{$a->id}/berkas-sah/laporan")->assertNotFound();

        $this->assertSame(['laporan'], array_keys($a->fresh()->ttd_formulir['sah']));
    }

    public function test_audit_baru_selesai_sesudah_laporan_bertanda_tangan_diunggah(): void
    {
        $a = $this->audit();
        $this->sampaiLapangan($a);

        $this->post("/smkp/{$a->id}/tahap", ['tahap' => SmkpTahap::PELAPORAN])
            ->assertSessionHasErrors(['tahap' => SmkpBerkasSah::pesanSelesai($a->fresh())]);
        $this->assertSame(SmkpTahap::LAPANGAN, (int) $a->fresh()->tahap);
        $this->assertNotSame('selesai', $a->fresh()->status);

        // Lampiran saja belum cukup: yang wajib Laporan Audit.
        $this->post("/smkp/{$a->id}/berkas-sah/respon", ['berkas' => $this->pdf('respon.pdf')])->assertSessionHasNoErrors();
        $this->post("/smkp/{$a->id}/tahap", ['tahap' => SmkpTahap::PELAPORAN])->assertSessionHasErrors('tahap');

        $this->post("/smkp/{$a->id}/berkas-sah/laporan", ['berkas' => $this->pdf()])->assertSessionHasNoErrors();
        $this->post("/smkp/{$a->id}/tahap", ['tahap' => SmkpTahap::PELAPORAN])->assertSessionHasNoErrors();
        $this->assertSame('selesai', $a->fresh()->status);

        // Hapus periode audit: folder berkas sah ikut dibersihkan.
        $folder = SmkpBerkasSah::folder($a->id);
        $this->assertNotEmpty(Storage::disk('local')->allFiles($folder));
        $this->actingAs($this->admin())->delete("/smkp/{$a->id}")->assertRedirect('/smkp');
        $this->assertEmpty(Storage::disk('local')->allFiles($folder));
    }

    public function test_isian_laporan_2025_tersimpan_dan_dipakai_cetakan(): void
    {
        $a = $this->audit();
        $this->sampaiLapangan($a);

        // Bawaan isian: sebutan singkat, PJO (audit perusahaan jasa), jumlah pekerja Tahap I.
        $this->get("/smkp/{$a->id}/laporan/isian")->assertOk()->assertInertia(fn (Inertia $p) => $p
            ->where('bawaan.singkatan', 'PT JU')->where('bawaan.pimpinan', 'PJO Uji')->where('bawaan.jumlahPekerja', '1.820')
            ->where('isian.direktur', ''));

        // Tanpa isian: cetakan memakai bawaan.
        $this->get("/smkp/{$a->id}/laporan")->assertOk()->assertInertia(fn (Inertia $p) => $p
            ->component('Print/Smkp/LaporanAudit')
            ->where('singkat', 'PT JU')->where('pemberiKerja', 'PT Induk Uji')->where('pimpinan', 'PJO Uji')->where('jumlahPekerjaTeks', '1.820')
            ->where('lingkup', [
                ['judul' => 'Area Kantor IUP', 'butir' => ['Kantor Site']],
                ['judul' => 'Area Penambangan', 'butir' => ['Front Penambangan', 'Disposal']],
            ]));

        $this->post("/smkp/{$a->id}/laporan", [
            'singkatan' => 'PT JASA', 'direktur' => 'Direktur Uji', 'pimpinan_ohse' => 'Manajer OHS Uji', 'jumlah_pekerja' => '1.900 orang',
        ])->assertRedirect("/smkp/{$a->id}/laporan/isian");
        $l = $a->fresh()->laporan;
        $this->assertSame(['PT JASA', 'Direktur Uji', 'Manajer OHS Uji', '1.900 orang'], [$l['singkatan'], $l['direktur'], $l['pimpinan_ohse'], $l['jumlah_pekerja']]);

        $this->get("/smkp/{$a->id}/laporan")->assertInertia(fn (Inertia $p) => $p
            ->where('singkat', 'PT JASA')->where('jumlahPekerjaTeks', '1.900 orang')
            ->where('isian.direktur', 'Direktur Uji')->where('isian.pimpinan_ohse', 'Manajer OHS Uji'));

        $this->post("/smkp/{$a->id}/laporan", ['singkatan' => str_repeat('A', 61)])->assertSessionHasErrors('singkatan');
    }

    public function test_bantu_laporan(): void
    {
        $this->assertSame('PT CAM', SmkpLaporan::singkatan('PT Cemerlang Asa Mandiri'));
        $this->assertSame('PT CAM', SmkpLaporan::singkatan('PT. Cemerlang Asa Mandiri Tbk'));
        $this->assertSame('CV MJ', SmkpLaporan::singkatan('CV Maju Jaya'));
        $this->assertSame('Aurora', SmkpLaporan::singkatan('Aurora'));

        $this->assertSame('1.820', SmkpLaporan::jumlahPekerja(null, '1820'));
        $this->assertSame('± 1.800 orang', SmkpLaporan::jumlahPekerja(null, '± 1.800 orang'));
        $this->assertSame('2.000 orang', SmkpLaporan::jumlahPekerja(' 2.000 orang ', '1820'));

        $this->assertSame([['judul' => '', 'butir' => ['Seluruh kegiatan tambang']]], SmkpLaporan::lingkup('Seluruh kegiatan tambang'));
        $this->assertSame([], SmkpLaporan::lingkup(" \n "));
    }
}
