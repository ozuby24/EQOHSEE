<?php

namespace Tests\Feature;

use App\Models\{SmkpAudit, SmkpBukti, SmkpFinding, User};
use App\Support\{Smkp, SmkpBuktiBersama, SmkpKesesuaian, SmkpMetode, SmkpRencanaTemuan};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Inertia;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/**
 * Bukti per dokumen/rekaman Rencana Audit (port DBEST #38–#45): slot unggah per
 * dokumen untuk audit IUP, tautan Google Drive, bukti bersama antar butir,
 * berkas yang sama persis, "Pakai juga untuk", pratinjau tanpa mengunduh, dan
 * bukti objektif bawaan dari Rencana Audit.
 */
class BuktiDokumenTest extends TestCase
{
    use RefreshDatabase, DataGrup;

    private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    private const DRIVE = 'https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQ/view?usp=sharing';

    private const SOP = 'Dokumen: SOP Identifikasi Bahaya';
    private const INSPEKSI = 'Rekaman: Laporan inspeksi bulanan';
    private const SOP_II22 = 'Dokumen: SOP identifikasi bahaya';
    private const INSPEKSI_AREA = 'Rekaman: Laporan inspeksi bulanan area penambangan';

    /** II.2.1 & II.2.2 meminta SOP bernama sama; II.2.3 rekaman yang mirip; I.1 hanya wawancara. */
    private const RENCANA = ['metode_sampel' => [
        'II.2.1' => [
            ['metode' => 'Tinjauan Dokumen', 'sampel' => 'SOP Identifikasi Bahaya (PIC: OHSEC, HRGA)'],
            ['metode' => 'Tinjauan Rekaman', 'sampel' => 'Laporan inspeksi bulanan'],
            ['metode' => 'Wawancara', 'sampel' => 'Pengawas operasional'],
        ],
        'II.2.2' => [['metode' => 'Tinjauan Dokumen', 'sampel' => 'SOP identifikasi bahaya']],
        'II.2.3' => [['metode' => 'Tinjauan Rekaman', 'sampel' => 'Laporan inspeksi bulanan area penambangan']],
        'I.1'    => [['metode' => 'Wawancara', 'sampel' => 'KTT']],
    ]];

    private const TEKS_II21 = "Dokumen:\n1. SOP Identifikasi Bahaya\nRekaman:\n1. Laporan inspeksi bulanan";

    private SmkpAudit $audit;

    private int $tahun = 2026;

    private int $nomorPdf = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanGrup();
        $this->audit = $this->buatAudit($this->induk->id);
    }

    private function buatAudit(int $companyId): SmkpAudit
    {
        return SmkpAudit::withoutGlobalScopes()->create([
            'company_id' => $companyId, 'tahun' => $this->tahun++, 'status' => 'berjalan', 'tahap' => 2, 'hasil' => [],
            'rencana' => self::RENCANA,
        ]);
    }

    private function isiPdf(int $ke): string
    {
        return self::PDF."% {$ke}\n";
    }

    private function pdf(string $nama = 'sop.pdf', ?string $isi = null): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nama, $isi ?? $this->isiPdf(++$this->nomorPdf));
    }

    private function kirim(User $u, array $isi, string $kode = 'II.2.1', ?SmkpAudit $a = null)
    {
        $a ??= $this->audit;

        return $this->actingAs($u)->from("/smkp/{$a->id}/elemen/II")->post("/smkp/{$a->id}/bukti", $isi + ['kode' => $kode]);
    }

    /** Baris bukti langsung di basis data beserta berkasnya di disk. */
    private function bukti(?User $u, array $isi = []): SmkpBukti
    {
        $path = SmkpBukti::folder($this->audit->id).'/'.uniqid('uji', true).'.pdf';
        Storage::disk('local')->put($path, self::PDF);

        return SmkpBukti::create($isi + [
            'audit_id' => $this->audit->id, 'kode' => 'II.2.1', 'user_id' => $u?->id, 'path' => $path,
            'nama' => 'sop.pdf', 'mime' => 'application/pdf', 'ukuran' => strlen(self::PDF), 'status' => SmkpBukti::MENUNGGU,
        ]);
    }

    /* ---------------- dokumen diminta & bukti bersama ---------------- */

    public function test_dokumen_diminta_hanya_dari_metode_tinjauan_dokumen_dan_rekaman(): void
    {
        $d = SmkpMetode::dokumenDiminta(self::RENCANA);

        $this->assertSame(['II.2.1', 'II.2.2', 'II.2.3'], array_keys($d));   // I.1 hanya wawancara: tanpa slot
        $this->assertSame([
            ['jenis' => 'Dokumen', 'nama' => 'SOP Identifikasi Bahaya', 'kunci' => self::SOP, 'pic' => ['OHSEC', 'HRGA']],
            ['jenis' => 'Rekaman', 'nama' => 'Laporan inspeksi bulanan', 'kunci' => self::INSPEKSI, 'pic' => []],
        ], $d['II.2.1']);
        $this->assertSame(self::TEKS_II21, SmkpMetode::buktiObjektif(self::RENCANA)['II.2.1']);
        $this->assertSame([], SmkpMetode::dokumenDiminta(null));
    }

    public function test_bukti_bersama_untuk_dokumen_bernama_sama_dan_saran_yang_mirip(): void
    {
        $peta = SmkpBuktiBersama::peta(SmkpMetode::dokumenDiminta(self::RENCANA), []);

        // Nama sama (beda huruf besar) di butir lain terhubung otomatis.
        $this->assertSame(['II.2.2'], SmkpBuktiBersama::kembarLain($peta, 'II.2.1', self::SOP));
        $this->assertSame('kosong', SmkpBuktiBersama::status(SmkpBuktiBersama::isi($peta, 'II.2.1', self::SOP)));
        // Nama yang mirip hanya disarankan untuk "Pakai juga untuk".
        $this->assertSame(['II.2.3'], array_column(SmkpBuktiBersama::sesuai($peta, 'II.2.1', self::INSPEKSI), 'kode'));

        $b = new SmkpBukti(['kode' => 'II.2.1', 'dokumen' => self::SOP, 'status' => SmkpBukti::DITERIMA,
            'pakai' => [['kode' => 'II.2.3', 'dokumen' => self::INSPEKSI_AREA]]]);
        $b->id = 7;
        $peta = SmkpBuktiBersama::peta($peta['slot'], [$b]);
        $this->assertSame('asal', SmkpBuktiBersama::isi($peta, 'II.2.1', self::SOP)[0]['jenis']);
        $this->assertSame('sama', SmkpBuktiBersama::isi($peta, 'II.2.2', self::SOP_II22)[0]['jenis']);
        $this->assertSame('pakai', SmkpBuktiBersama::isi($peta, 'II.2.3', self::INSPEKSI_AREA)[0]['jenis']);
        $this->assertSame(SmkpBukti::DITERIMA, SmkpBuktiBersama::status(SmkpBuktiBersama::isi($peta, 'II.2.2', self::SOP_II22)));
        $this->assertSame([], SmkpBuktiBersama::isi($peta, 'II.2.1', self::INSPEKSI));
    }

    public function test_tautan_google_drive_disaring_dan_dipratinjau(): void
    {
        foreach ([self::DRIVE, 'https://docs.google.com/document/d/1AbCdEfGhIjKlMnOpQ/edit', 'HTTPS://Drive.Google.com/drive/folders/1AbCdEfGhIjKlMnOpQ'] as $u) {
            $this->assertTrue(SmkpBukti::tautanSah($u), $u);
        }
        foreach ([
            'http://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQ/view', 'https://drive.google.com.jahat.id/file/d/x',
            'https://jahat.id/?u=https://drive.google.com/', 'https://akun@drive.google.com/file/d/1AbCdEfGhIjKlMnOpQ/view',
            'https://drive.google.com:8443/file/d/1AbCdEfGhIjKlMnOpQ/view', 'javascript:alert(1)//drive.google.com',
            'https://drive.google.com/file/d/1AbCd"><script>', 'https://drive.google.com/a b', '', null,
        ] as $u) {
            $this->assertFalse(SmkpBukti::tautanSah($u), (string) $u);
        }

        $this->assertSame('https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQ/preview', SmkpBukti::tautanPratinjau(self::DRIVE));
        $this->assertSame('https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQ/preview', SmkpBukti::tautanPratinjau('https://drive.google.com/open?id=1AbCdEfGhIjKlMnOpQ'));
        $this->assertSame('https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQ/preview', SmkpBukti::tautanPratinjau('https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQ/edit#gid=0'));
        $this->assertSame('https://drive.google.com/embeddedfolderview?id=1AbCdEfGhIjKlMnOpQ#list', SmkpBukti::tautanPratinjau('https://drive.google.com/drive/u/0/folders/1AbCdEfGhIjKlMnOpQ'));
        $this->assertSame('', SmkpBukti::tautanPratinjau('https://drive.google.com/drive/my-drive'));
        $this->assertSame('', SmkpBukti::tautanPratinjau('https://jahat.id/file/d/1AbCdEfGhIjKlMnOpQ/view'));
    }

    /* ---------------- unggah per dokumen ---------------- */

    public function test_audit_iup_mengunggah_satu_kiriman_per_dokumen(): void
    {
        $auditi = $this->auditi($this->induk);

        // Butir bertinjauan dokumen: unggahan wajib menuju salah satu dokumen Rencana Audit.
        $this->kirim($auditi, ['berkas' => [$this->pdf()]])->assertSessionHasErrors('dokumen');
        $this->kirim($auditi, ['berkas' => [$this->pdf()], 'dokumen' => 'Dokumen: Lainnya'])->assertSessionHasErrors('dokumen');
        $this->assertSame(0, SmkpBukti::count());

        $this->kirim($auditi, ['berkas' => [$this->pdf('SOP.pdf', $this->isiPdf(77))], 'dokumen' => self::SOP])->assertSessionHasNoErrors()
            ->assertSessionHas('ok', '1 berkas bukti II.2.1 terunggah — menunggu verifikasi auditor.');
        $b = SmkpBukti::sole();
        $this->assertSame([self::SOP, SmkpBukti::MENUNGGU, hash('sha256', $this->isiPdf(77))], [$b->dokumen, $b->status, $b->sidik]);

        // Satu kiriman aktif per dokumen — juga dokumen bernama sama di butir lain.
        $this->kirim($auditi, ['berkas' => [$this->pdf()], 'dokumen' => self::SOP])
            ->assertSessionHasErrors(['berkas' => 'Bukti dokumen ini sudah diunggah dan menunggu verifikasi. Untuk menggantinya, hapus berkas itu lalu unggah lagi.']);
        $this->kirim($auditi, ['berkas' => [$this->pdf()], 'dokumen' => self::SOP_II22], 'II.2.2')->assertSessionHasErrors('berkas');
        // Dokumen lain di butir yang sama tetap terbuka.
        $this->kirim($auditi, ['berkas' => [$this->pdf()], 'dokumen' => self::INSPEKSI])->assertSessionHasNoErrors();

        // Dikembalikan "perlu perbaikan": auditi mengirim perbaikannya.
        $b->update(['status' => SmkpBukti::DITOLAK, 'catatan' => 'Belum ditandatangani']);
        $this->kirim($auditi, ['berkas' => [$this->pdf('SOP rev.pdf')], 'dokumen' => self::SOP])->assertSessionHasNoErrors();
        SmkpBukti::where('nama', 'SOP rev.pdf')->update(['status' => SmkpBukti::DITERIMA]);
        $this->kirim($auditi, ['berkas' => [$this->pdf()], 'dokumen' => self::SOP_II22], 'II.2.2')
            ->assertSessionHasErrors(['berkas' => 'Bukti dokumen ini sudah diterima auditor.']);

        // Auditor tetap dapat menambah bukti dokumen yang sudah terisi.
        $this->kirim($this->auditor($this->induk), ['berkas' => [$this->pdf()], 'dokumen' => self::SOP])->assertSessionHasNoErrors();
        $this->assertSame(4, SmkpBukti::count());
    }

    public function test_iujp_dan_butir_tanpa_tinjauan_dokumen_tetap_unggah_bebas(): void
    {
        $auditi = $this->auditi($this->induk);
        $this->kirim($auditi, ['berkas' => [$this->pdf()]], 'I.1')->assertSessionHasNoErrors();

        $jasa = $this->buatAudit($this->pjp->id);
        $this->kirim($this->auditi($this->pjp), ['berkas' => [$this->pdf()]], 'II.2.1', $jasa)->assertSessionHasNoErrors();
        $this->assertSame([null, null], SmkpBukti::orderBy('id')->pluck('dokumen')->all());
    }

    public function test_berkas_yang_sama_persis_tidak_diunggah_ulang(): void
    {
        $auditor = $this->auditor($this->induk);
        $sama = $this->isiPdf(99);

        // Dua berkas sama dalam satu kiriman: yang kedua dilewati dengan alasan.
        $this->kirim($auditor, ['berkas' => [$this->pdf('a.pdf', $sama), $this->pdf('b.pdf', $sama)], 'dokumen' => self::SOP])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('ok', '1 berkas bukti II.2.1 terunggah. "b.pdf" sama persis dengan berkas yang sudah ada — tidak diunggah ulang.');
        $this->assertSame(['a.pdf'], SmkpBukti::pluck('nama')->all());

        // Dokumen bernama sama di butir lain sudah terpenuhi berkas yang sama persis.
        $this->kirim($auditor, ['berkas' => [$this->pdf('salin.pdf', $sama)], 'dokumen' => self::SOP_II22], 'II.2.2')
            ->assertSessionHasErrors(['berkas' => '"salin.pdf" sama persis dengan berkas yang sudah ada (diunggah di butir II.2.1) — tidak diunggah ulang.']);
        // Dokumen lain boleh memakai berkas yang sama.
        $this->kirim($auditor, ['berkas' => [$this->pdf('c.pdf', $sama)], 'dokumen' => self::INSPEKSI])->assertSessionHasNoErrors();

        // Tanpa slot dokumen (IUJP): pembandingnya bukti butir itu sendiri.
        $jasa = $this->buatAudit($this->pjp->id);
        $u = $this->auditi($this->pjp);
        $this->kirim($u, ['berkas' => [$this->pdf('x.pdf', $sama)]], 'II.2.1', $jasa)->assertSessionHasNoErrors();
        $this->kirim($u, ['berkas' => [$this->pdf('y.pdf', $sama)]], 'II.2.1', $jasa)->assertSessionHasErrors('berkas');
        $this->kirim($u, ['berkas' => [$this->pdf('z.pdf', $sama)]], 'II.2.2', $jasa)->assertSessionHasNoErrors();

        $this->assertSame(4, SmkpBukti::count());
        $this->assertCount(4, Storage::disk('local')->allFiles());   // yang dilewati tidak tertulis ke disk
    }

    public function test_tautan_google_drive_sebagai_bukti(): void
    {
        $auditi = $this->auditi($this->induk);

        $this->kirim($auditi, ['tautan' => 'https://jahat.id/berkas.pdf', 'dokumen' => self::INSPEKSI])->assertSessionHasErrors('tautan');
        $this->kirim($auditi, ['tautan' => self::DRIVE, 'nama_tautan' => " Laporan\u{202E} inspeksi Q1 ", 'dokumen' => self::INSPEKSI])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('ok', 'Tautan Google Drive bukti II.2.1 tersimpan — menunggu verifikasi auditor.');

        $b = SmkpBukti::sole();
        $this->assertSame(['', null, 0, self::DRIVE, 'Laporan  inspeksi Q1', self::INSPEKSI, SmkpBukti::MENUNGGU],
            [$b->path, $b->mime, $b->ukuran, $b->tautan, $b->nama, $b->dokumen, $b->status]);
        $this->assertTrue($b->adalahTautan());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(['jenis' => 'drive', 'url' => 'https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQ/preview'], $b->pratinjau('/unduh'));

        // "Unduh" mengalihkan ke Drive — hanya selama tautannya masih sah.
        $this->actingAs($auditi)->get("/smkp/{$this->audit->id}/bukti/{$b->id}/berkas")->assertRedirect(self::DRIVE);
        $b->update(['tautan' => 'https://jahat.id/x']);
        $this->actingAs($auditi)->get("/smkp/{$this->audit->id}/bukti/{$b->id}/berkas")->assertNotFound();

        // Tanpa nama: nama bawaan.
        $this->kirim($this->auditor($this->induk), ['tautan' => self::DRIVE, 'dokumen' => self::SOP])->assertSessionHasNoErrors();
        $this->assertSame('Tautan Google Drive', SmkpBukti::latest('id')->first()->nama);
    }

    /* ---------------- kaitkan & pakai juga untuk ---------------- */

    public function test_auditor_mengaitkan_berkas_lama_ke_dokumen(): void
    {
        $auditor = $this->auditor($this->induk);
        $auditi = $this->auditi($this->induk);
        $b = $this->bukti($auditi, ['pakai' => [['kode' => 'II.2.3', 'dokumen' => self::INSPEKSI_AREA]]]);
        $url = "/smkp/{$this->audit->id}/bukti/{$b->id}/kaitkan";

        $this->actingAs($auditi)->post($url, ['dokumen' => self::SOP])->assertForbidden();
        $this->actingAs($auditor)->post($url, ['dokumen' => 'Dokumen: Lainnya'])->assertSessionHasErrors('dokumen');
        $this->actingAs($auditor)->post($url, ['dokumen' => self::SOP])->assertSessionHasNoErrors();
        $this->assertSame(self::SOP, $b->fresh()->dokumen);

        // Lepas kaitan ("Berkas lain") juga melepas "Pakai juga untuk".
        $this->actingAs($auditor)->post($url, ['dokumen' => ''])->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$b->fresh()->dokumen, $b->fresh()->pakai]);

        // Butir tanpa slot dokumen tidak dapat dikaitkan.
        $lain = $this->bukti($auditi, ['kode' => 'I.1']);
        $this->actingAs($auditor)->post("/smkp/{$this->audit->id}/bukti/{$lain->id}/kaitkan", ['dokumen' => self::SOP])->assertSessionHasErrors('dokumen');
    }

    public function test_pakai_juga_untuk_dokumen_lain(): void
    {
        $auditi = $this->auditi($this->induk);
        $b = $this->bukti($auditi, ['dokumen' => self::INSPEKSI]);
        $url = "/smkp/{$this->audit->id}/bukti/{$b->id}/pakai";

        // Slot asal, slot bernama sama (otomatis), dan slot tak dikenal disaring.
        $this->actingAs($auditi)->post($url, ['pakai' => [
            'II.2.3|'.self::INSPEKSI_AREA, 'II.2.1|'.self::INSPEKSI, 'II.2.2|'.self::SOP_II22, 'II.2.3|'.self::INSPEKSI_AREA, 'IX.9|Dokumen: X', 'tanpa-pemisah',
        ]])->assertSessionHasNoErrors();
        $this->assertSame([['kode' => 'II.2.3', 'dokumen' => self::INSPEKSI_AREA], ['kode' => 'II.2.2', 'dokumen' => self::SOP_II22]], $b->fresh()->pakai);

        // Hanya pengunggahnya (selama belum diterima) atau auditor.
        $this->actingAs($this->auditi($this->induk))->post($url, ['pakai' => []])->assertForbidden();
        $b->update(['status' => SmkpBukti::DITERIMA]);
        $this->actingAs($auditi)->post($url, ['pakai' => []])->assertForbidden();
        $this->actingAs($this->auditor($this->induk))->post($url, ['pakai' => []])->assertSessionHasNoErrors();
        $this->assertNull($b->fresh()->pakai);

        // Berkas tanpa kaitan dokumen tidak dapat dipakai untuk dokumen lain.
        $lepas = $this->bukti($auditi);
        $this->actingAs($auditi)->post("/smkp/{$this->audit->id}/bukti/{$lepas->id}/pakai", ['pakai' => ['II.2.3|'.self::INSPEKSI_AREA]])
            ->assertSessionHasErrors('pakai');
    }

    /* ---------------- halaman Penilaian ---------------- */

    public function test_penilaian_menampilkan_metode_slot_dan_bukti_bersama(): void
    {
        $auditi = $this->auditi($this->induk);
        $b = $this->bukti($auditi, ['dokumen' => self::SOP, 'pakai' => [['kode' => 'II.2.3', 'dokumen' => self::INSPEKSI_AREA]]]);

        $r = $this->actingAs($auditi)->get("/smkp/{$this->audit->id}/elemen/II?sub=II.2")->assertOk();
        $r->assertInertia(fn (Inertia $p) => $p
            ->where('sub.1.butir.0.kode', 'II.2.1')
            ->where('sub.1.butir.0.metode', [
                ['metode' => 'Tinjauan Dokumen', 'sampel' => 'SOP Identifikasi Bahaya (PIC: OHSEC, HRGA)'],
                ['metode' => 'Tinjauan Rekaman', 'sampel' => 'Laporan inspeksi bulanan'],
                ['metode' => 'Wawancara', 'sampel' => 'Pengawas operasional'],
            ])
            ->where('sub.1.butir.0.buktiRencana', self::TEKS_II21)
            ->where('sub.1.butir.0.dokumen.0.kunci', self::SOP)
            ->where('sub.1.butir.0.dokumen.0.pic', ['OHSEC', 'HRGA'])
            ->where('sub.1.butir.0.dokumen.0.juga', ['II.2.2'])
            ->where('sub.1.butir.0.dokumen.0.status', SmkpBukti::MENUNGGU)
            ->where('sub.1.butir.0.dokumen.0.boleh', false)          // satu kiriman per dokumen
            ->where('sub.1.butir.0.dokumen.0.isi.0.id', $b->id)
            ->where('sub.1.butir.0.dokumen.0.isi.0.asal', 'asal')
            ->where('sub.1.butir.0.dokumen.0.isi.0.drive', false)
            ->where('sub.1.butir.0.dokumen.0.isi.0.pratinjau', ['jenis' => 'pdf', 'url' => route('smkp.bukti.unduh', [$this->audit->id, $b->id]).'?lihat=1'])
            ->where('sub.1.butir.0.dokumen.1.status', 'kosong')
            ->where('sub.1.butir.0.dokumen.1.boleh', true)
            ->where('sub.1.butir.0.dokumen.1.saran.0.kode', 'II.2.3')
            // Bukti bersama: dokumen bernama sama dan "Pakai juga untuk" terpenuhi tanpa unggah ulang.
            ->where('sub.1.butir.1.dokumen.0.isi.0.id', $b->id)->where('sub.1.butir.1.dokumen.0.isi.0.asal', 'sama')
            ->where('sub.1.butir.2.dokumen.0.isi.0.id', $b->id)->where('sub.1.butir.2.dokumen.0.isi.0.asal', 'pakai')
            ->where('sub.1.butir.2.dokumen.0.status', SmkpBukti::MENUNGGU));

        // Pratinjau PDF & Google Drive dapat dibingkai halaman ini.
        $csp = (string) $r->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-src 'self' https://drive.google.com https://docs.google.com", $csp);

        // Audit IUJP: tanpa slot dokumen.
        $jasa = $this->buatAudit($this->pjp->id);
        $this->actingAs($this->auditi($this->pjp))->get("/smkp/{$jasa->id}/elemen/II?sub=II.2")->assertOk()
            ->assertInertia(fn (Inertia $p) => $p->where('sub.1.butir.0.dokumen', [])->where('sub.1.butir.0.buktiRencana', self::TEKS_II21));
    }

    public function test_bukti_objektif_bawaan_mengikuti_rencana_audit(): void
    {
        $maks = (int) collect(Smkp::butir())->firstWhere('kode', 'II.2.1')['maks'];
        $auditor = $this->auditor($this->induk);

        // Sama dengan bawaan Rencana Audit (termasuk akhir baris CRLF dari peramban): tidak disimpan.
        $this->actingAs($auditor)->post("/smkp/{$this->audit->id}/elemen/II", ['k' => [
            'II.2.1' => ['v' => $maks, 'bukti' => str_replace("\n", "\r\n", self::TEKS_II21)],
            'II.2.2' => ['v' => 0, 'bukti' => "Baris pertama\r\nBaris kedua"],
        ]])->assertSessionHasNoErrors();
        $h = $this->audit->fresh()->hasil;
        $this->assertSame('', $h['II.2.1']['bukti']);
        $this->assertSame("Baris pertama\nBaris kedua", $h['II.2.2']['bukti']);

        // Kesesuaian: bukti kosong memakai dokumen & rekaman Rencana Audit.
        $baris = collect(SmkpKesesuaian::otomatis($this->audit->fresh()))->firstWhere('kode', 'II.2.1');
        $this->assertSame(self::TEKS_II21, $baris['bukti']);

        // Batas isian bukti objektif 3000 karakter.
        $this->actingAs($auditor)->post("/smkp/{$this->audit->id}/elemen/II", ['k' => ['II.2.1' => ['v' => $maks, 'bukti' => str_repeat('x', SmkpMetode::MAKS_BUKTI + 1)]]])
            ->assertSessionHasErrors('k.II.2.1.bukti');
    }

    /* ---------------- Formulir Ketidaksesuaian ---------------- */

    public function test_formulir_ketidaksesuaian_mengambil_bukti_dari_rencana_audit(): void
    {
        $indeks = SmkpRencanaTemuan::indeks($this->audit->rencana);

        $t = new SmkpFinding(['kode_kriteria' => 'II.2.1', 'bukti' => 'isian temuan', 'lokasi' => 'Pit Utara']);
        $isi = SmkpRencanaTemuan::isianFormulir($indeks, $t, $this->audit);
        $this->assertSame(self::TEKS_II21, $isi['bukti']);
        $this->assertTrue($isi['rencana']['bukti']);
        // Tanpa jadwal Susunan Kegiatan: area dari lokasi isian temuan, departemen dari PIC dokumen.
        $this->assertSame("Area:\n1. Pit Utara\nDepartemen:\n1. OHSEC\n2. HRGA", $isi['lokasi']);
        $this->assertTrue($isi['rencana']['lokasi']);

        // Kode sub-elemen: gabungan dokumen rinciannya.
        $this->assertSame("Dokumen:\n1. SOP Identifikasi Bahaya\n2. SOP identifikasi bahaya\nRekaman:\n1. Laporan inspeksi bulanan\n2. Laporan inspeksi bulanan area penambangan",
            SmkpRencanaTemuan::teksBukti($indeks, 'II.2'));

        // Rencana Audit tidak meminta dokumen: isian temuan.
        $isi = SmkpRencanaTemuan::isianFormulir($indeks, new SmkpFinding(['kode_kriteria' => 'I.1', 'bukti' => 'isian temuan', 'lokasi' => '']), $this->audit);
        $this->assertFalse($isi['rencana']['bukti']);
        $this->assertNotSame('', $isi['bukti']);
    }
}
