<?php

namespace Tests\Feature;

use App\Models\{ActivityLog, SmkpAudit};
use App\Support\SmkpPakaiUlang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/**
 * Pakai audit lain sebagai acuan Tahap I (port DBEST #27): daftar & isi
 * audit sumber, isian yang sengaja tidak ikut, pergeseran tahun periode,
 * hasil audit tahun lalu, jangkauan, dan audit baru dari audit terakhir.
 */
class SmkpPakaiUlangTest extends TestCase
{
    use RefreshDatabase, DataGrup;

    private SmkpAudit $audit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanGrup();
        $this->audit = $this->buatAudit($this->induk, 2026);
    }

    private function buatAudit($company, int $tahun, ?array $permulaan = null): SmkpAudit
    {
        return SmkpAudit::withoutGlobalScopes()->create([
            'company_id' => $company->id, 'tahun' => $tahun, 'status' => 'berjalan', 'tahap' => 1, 'permulaan' => $permulaan,
        ]);
    }

    private function url(string $akhir = '', ?SmkpAudit $a = null): string
    {
        return '/smkp/'.($a ?? $this->audit)->id.'/tahap-1/sumber'.$akhir;
    }

    /** Tahap I lengkap seperti yang diisi auditor tahun 2025 (data fiktif). */
    private function permulaan2025(): array
    {
        return [
            'tanggal_kontak' => '2025-02-03', 'sifat_kontak' => 'formal', 'media_kontak' => 'Pertemuan tatap muka',
            'wakil_auditi' => 'Wakil Uji', 'jabatan_wakil' => 'Kepala Teknik Tambang', 'surat_nomor' => '001/ST/2025', 'surat_tanggal' => '2025-02-01',
            'izin' => 'IUP Operasi Produksi', 'alamat' => 'Jl. Uji No. 1', 'alamat_site' => 'Site Uji', 'periode' => '1 Januari - 31 Desember 2024',
            'sk_auditor' => '002/SK/2025', 'tanggal_kelayakan' => '2025-02-10', 'layak' => 'ya', 'tanggal_ba' => '2025-02-12', 'kesimpulan' => 'Layak',
            'bukti_integritas' => 'Pakta integritas auditor', 'form_rapat' => 'FRM-UJI-01',
            'jumlah_pekerja' => '420', 'kelas_risiko' => 'Tinggi', 'mandays_dasar' => '12', 'jumlah_auditor' => '3', 'penyesuaian' => '0,4',
            'kelayakan' => ['profil_organisasi' => 'Tersedia', 'kerjasama' => ''],
            'faktor' => ['kecelakaan' => true],
            'persiapan' => [
                'tren' => ['penyebab' => ['Kurang pengawasan', '']],
                'peralatan' => [['jenis' => 'Dump truck', 'pa' => '90', 'ma' => '85'], ['jenis' => '', 'pa' => '1', 'ma' => '']],
                'kli' => [['indikator' => 'Inspeksi terencana', 'status' => '95%']],
                'masukan' => [['sumber' => 'Manajemen', 'isi' => 'Catatan tahun lalu']],
            ],
        ];
    }

    public function test_auditi_dan_tamu_ditolak(): void
    {
        $lain = $this->buatAudit($this->induk, 2025, $this->permulaan2025());
        $this->getJson($this->url())->assertUnauthorized();
        $this->actingAs($this->auditi($this->induk))->getJson($this->url())->assertForbidden();
        $this->actingAs($this->auditi($this->induk))->getJson($this->url('/'.$lain->id))->assertForbidden();
    }

    public function test_jangkauan_dan_audit_sendiri_404(): void
    {
        $sister = $this->buatAudit($this->sister, 2025, $this->permulaan2025());
        $this->actingAs($this->auditor($this->sister))->getJson($this->url())->assertNotFound();

        $u = $this->auditor($this->induk);
        $this->actingAs($u)->getJson($this->url('/'.$sister->id))->assertNotFound();
        $this->actingAs($u)->getJson($this->url('/'.$this->audit->id))->assertNotFound();
    }

    public function test_daftar_sumber_urutan_dan_saran(): void
    {
        $depan = $this->buatAudit($this->induk, 2027, $this->permulaan2025());
        $lalu  = $this->buatAudit($this->induk, 2025, $this->permulaan2025());
        $pjp   = $this->buatAudit($this->pjp, 2025, ['izin' => 'IUJP']);
        $this->buatAudit($this->induk, 2024, ['tanggal_kontak' => '2024-01-01', 'kelayakan' => ['profil_organisasi' => '']]); // tidak ada yang dapat disalin
        $this->buatAudit($this->induk, 2023);
        $this->buatAudit($this->sister, 2025, $this->permulaan2025());

        $res = $this->actingAs($this->auditor($this->induk))->getJson($this->url())->assertOk();

        $this->assertSame([$depan->id, $lalu->id, $pjp->id], array_column($res->json('sumber'), 'id'));
        $res->assertJsonPath('saran', $lalu->id)
            ->assertJsonPath('sumber.2.samaPerusahaan', false)
            ->assertJsonPath('sumber.1.isi.a', 8)
            ->assertJsonPath('sumber.1.isi.c', 1)
            ->assertJsonPath('bagian.0.kode', 'a')
            ->assertJsonCount(4, 'bagian');
    }

    public function test_salin_hanya_isian_yang_tetap_dan_geser_tahun(): void
    {
        $lalu = $this->buatAudit($this->induk, 2025, $this->permulaan2025());
        $lalu->findings()->create(['kode_kriteria' => 'I.1', 'jenis' => 'mayor', 'uraian' => 'Uji', 'status' => 'Closed']);
        $lalu->findings()->create(['kode_kriteria' => 'I.2', 'jenis' => 'mayor', 'uraian' => 'Uji', 'status' => 'Open']);

        $isi = $this->actingAs($this->auditor($this->induk))->getJson($this->url('/'.$lalu->id))->assertOk()
            ->assertJsonPath('sumber.id', $lalu->id)->json('isi');

        $this->assertSame('1 Januari - 31 Desember 2025', $isi['a']['periode']);
        $this->assertSame('Wakil Uji', $isi['a']['wakil_auditi']);
        foreach (['tanggal_kontak', 'surat_nomor', 'surat_tanggal', 'sk_auditor'] as $k) $this->assertArrayNotHasKey($k, $isi['a']);
        $this->assertSame(['profil_organisasi' => 'Tersedia'], $isi['c']['kelayakan']);
        $this->assertSame('420', $isi['d']['jumlah_pekerja']);
        $this->assertTrue($isi['d']['faktor']['kecelakaan']);
        $this->assertSame(['penyebab' => ['Kurang pengawasan']], $isi['f']['tren']);
        $this->assertSame([['jenis' => 'Dump truck', 'pa' => '', 'ma' => '']], $isi['f']['peralatan']);
        $this->assertSame([['indikator' => 'Inspeksi terencana', 'status' => '']], $isi['f']['kli']);
        $this->assertSame('FRM-UJI-01', $isi['f']['form_rapat']);
        $this->assertSame('1 dari 2 ketidaksesuaian selesai (Closed)', $isi['f']['audit_lalu']['mayor']);
        $this->assertSame('Tidak ada ketidaksesuaian', $isi['f']['audit_lalu']['kritikal']);
        $this->assertArrayNotHasKey('masukan', $isi['f']);

        // Sumber dua tahun lalu: periode bergeser 2, data audit tahun lalu tidak ikut.
        $jauh = $this->buatAudit($this->induk, 2024, $this->permulaan2025());
        $isi = $this->actingAs($this->auditor($this->induk))->getJson($this->url('/'.$jauh->id))->json('isi');
        $this->assertSame('1 Januari - 31 Desember 2026', $isi['a']['periode']);
        $this->assertArrayNotHasKey('audit_lalu', $isi['f']);
    }

    public function test_geser_tahun_dan_terapkan_tidak_menimpa(): void
    {
        $this->assertSame('Periode 2026 s.d. 2027, kode 12025', SmkpPakaiUlang::geserTahun('Periode 2025 s.d. 2026, kode 12025', 1));

        $p = SmkpPakaiUlang::terapkan(
            ['izin' => 'IUJP', 'kelayakan' => ['kebijakan' => 'Ada']],
            ['a' => ['izin' => 'IUP', 'alamat' => 'Jl. Uji'], 'c' => ['kelayakan' => ['kebijakan' => 'Tersedia', 'program' => 'Ada']], 'f' => ['kli' => [['indikator' => 'X', 'status' => '']]]],
            ['a', 'c'],
        );
        $this->assertSame('IUJP', $p['izin']);
        $this->assertSame('Jl. Uji', $p['alamat']);
        $this->assertSame(['kebijakan' => 'Ada', 'program' => 'Ada'], $p['kelayakan']);
        $this->assertArrayNotHasKey('persiapan', $p);
    }

    public function test_audit_baru_dari_audit_terakhir(): void
    {
        $this->audit->update(['permulaan' => $this->permulaan2025()]); // audit 2026 perusahaan induk
        $u = $this->auditor($this->induk);

        $this->actingAs($u)->get('/smkp/buat')->assertOk()
            ->assertInertia(fn ($p) => $p->where('tahunAudit.'.$this->induk->id, [2026]));

        $res = $this->actingAs($u)->post('/smkp', [
            'company_id' => $this->induk->id, 'tahun' => 2027, 'judul' => '', 'status' => 'draft', 'pakai_audit_lalu' => true,
        ]);
        $baru = SmkpAudit::withoutGlobalScopes()->where('tahun', 2027)->firstOrFail();
        $res->assertRedirect(route('smkp.tahap1', $baru))->assertSessionHas('ok', fn ($m) => str_contains($m, 'Audit SMKP 2026') && !str_contains($m, '2026 (2026)'));

        $p = $baru->permulaan;
        $this->assertSame('1 Januari - 31 Desember 2025', $p['periode']);
        $this->assertSame('Tersedia', $p['kelayakan']['profil_organisasi']);
        $this->assertSame([['jenis' => 'Dump truck', 'pa' => '', 'ma' => '']], $p['persiapan']['peralatan']);
        $this->assertArrayNotHasKey('surat_nomor', $p);
        $this->assertTrue(ActivityLog::where('action', 'Salin isian audit SMKP')->exists());

        // Tanpa pilihan itu, audit baru kosong.
        $this->actingAs($u)->post('/smkp', ['company_id' => $this->induk->id, 'tahun' => 2028, 'status' => 'draft'])->assertRedirect();
        $this->assertNull(SmkpAudit::withoutGlobalScopes()->where('tahun', 2028)->firstOrFail()->permulaan);
    }
}
