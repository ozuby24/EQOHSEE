<?php

namespace Tests\Feature;

use App\Models\{SmkpAudit, SmkpFinding};
use App\Support\{Smkp, SmkpPlor, SmkpTahap, SmkpTemuanOtomatis};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Inertia;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/**
 * Port audit SMKP DBEST (Update 89): nilai Minor/Mayor langsung menjadi temuan
 * bernomor baku, temuan otomatis yang belum disunting mengikuti nilai, deskripsi
 * PLOR dari Rencana Audit, pengingat temuan tahun lalu, dan sebutan
 * Lead Auditor / PJO / KTT / PTL.
 */
class SmkpTemuanOtomatisTest extends TestCase
{
    use RefreshDatabase, DataGrup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanGrup();
    }

    private function buat(array $isi = []): SmkpAudit
    {
        $this->actingAs($this->auditor($this->induk))->post('/smkp', $isi + [
            'company_id' => $this->induk->id, 'tahun' => 2026, 'status' => 'berjalan', 'ketua_auditor' => 'Ketua Uji',
        ])->assertSessionHasNoErrors();

        return SmkpAudit::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    /** @return array<string,SmkpFinding> per kode kriteria */
    private function temuan(SmkpAudit $a): array
    {
        return SmkpFinding::where('audit_id', $a->id)->get()->keyBy('kode_kriteria')->all();
    }

    private function maks(string $kode): int
    {
        foreach (Smkp::butir() as $b) {
            if ($b['kode'] === $kode) return (int) $b['maks'];
        }
        $this->fail("butir {$kode} tidak ada");
    }

    private function rencanaI4(): array
    {
        return ['metode_sampel' => [
            'I.4' => [
                ['metode' => 'Tinjauan Dokumen', 'sampel' => "Purposive Sampling\n1. SOP Komunikasi KP (PIC: OHSEC)"],
                ['metode' => 'Tinjauan Rekaman', 'sampel' => "Purposive Sampling\n1. Rekaman Daftar Hadir Sosialisasi (PIC: OHSEC)"],
                ['metode' => 'Observasi', 'sampel' => "Key Area\nArea kantor PT Induk Uji\nArea port"],
            ],
            'II.5' => [['metode' => 'Tinjauan Dokumen; Wawancara dengan KTT', 'sampel' => '']],
        ]];
    }

    public function test_nilai_minor_dan_mayor_langsung_menjadi_temuan_bernomor_baku(): void
    {
        $a = $this->buat();
        $this->post("/smkp/{$a->id}/elemen/I", ['k' => ['I.1' => ['v' => 3], 'I.2' => ['v' => 1], 'I.4' => ['v' => 3]]])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('ok', fn ($m) => str_contains($m, '3 ketidaksesuaian otomatis masuk ke tab Temuan'));

        $f = $this->temuan($a);
        $this->assertSame(['I.1', 'I.2', 'I.4'], collect($f)->keys()->sort()->values()->all());
        foreach ($f as $t) {
            $this->assertSame(40, strlen((string) $t->sidik_otomatis), "sidik {$t->kode_kriteria}");
            $this->assertSame('Open', $t->status);
        }
        // Nomor baku: Mayor dulu, lalu Minor — masing-masing urut elemen/sub-elemen.
        $this->assertSame(['I.2' => 'IU-MYR-01-2026', 'I.1' => 'IU-MNR-01-2026', 'I.4' => 'IU-MNR-02-2026'],
            ['I.2' => $f['I.2']->nomor, 'I.1' => $f['I.1']->nomor, 'I.4' => $f['I.4']->nomor]);

        // Butir yang kini sesuai melepas temuan otomatisnya; nomor sisanya dirapatkan.
        $this->post("/smkp/{$a->id}/elemen/I", ['k' => ['I.1' => ['v' => $this->maks('I.1')]]])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, '1 temuan otomatis dilepas'));
        $f = $this->temuan($a);
        $this->assertArrayNotHasKey('I.1', $f);
        $this->assertSame('IU-MNR-01-2026', $f['I.4']->nomor);

        // Nilai turun ke Mayor: temuan berpindah kategori dan nomornya mengikuti.
        $this->post("/smkp/{$a->id}/elemen/I", ['k' => ['I.4' => ['v' => 1]]])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, '1 temuan otomatis berpindah kategori'));
        $f = $this->temuan($a);
        $this->assertSame(['mayor', 'IU-MYR-02-2026'], [$f['I.4']->jenis, $f['I.4']->nomor]);
        $this->assertSame('IU-MYR-01-2026', $f['I.2']->nomor);

        $this->get("/smkp/{$a->id}/temuan")->assertInertia(fn (Inertia $p) => $p
            ->where('nomorOtomatis', true)->where('usulan', [])
            ->where('temuan', fn ($t) => collect($t)->every(fn ($x) => $x['otomatis'] === true)));
    }

    public function test_temuan_yang_disunting_auditor_tidak_ikut_dilepas(): void
    {
        $a = $this->buat();
        $this->post("/smkp/{$a->id}/elemen/I", ['k' => ['I.4' => ['v' => 3]]]);
        $t = $this->temuan($a)['I.4'];

        // Nomor diatur sistem selama audit belum selesai: isian nomor diabaikan.
        $this->put("/smkp/{$a->id}/temuan/{$t->id}", [
            'nomor' => 'KETIK-99', 'uraian' => 'PT Induk Uji belum mengevaluasi ketersampaian kebijakan', 'status' => 'Open',
        ])->assertSessionHasNoErrors();
        $t->refresh();
        $this->assertSame(['IU-MNR-01-2026', SmkpTemuanOtomatis::DISUNTING], [$t->nomor, $t->sidik_otomatis]);

        $this->post("/smkp/{$a->id}/elemen/I", ['k' => ['I.4' => ['v' => $this->maks('I.4')]]])->assertSessionHasNoErrors();
        $this->assertNotNull($t->fresh(), 'temuan yang disunting auditor tetap ada');

        // Temuan manual (tanpa sidik) juga tidak pernah dilepas sinkron nilai.
        $manual = $a->findings()->create(['kode_kriteria' => 'I.1', 'jenis' => 'minor', 'uraian' => 'Manual', 'status' => 'Open']);
        $this->post("/smkp/{$a->id}/elemen/I", ['k' => ['I.1' => ['v' => $this->maks('I.1')]]]);
        $this->assertNotNull($manual->fresh());
    }

    public function test_deskripsi_otomatis_berpola_plor_dari_rencana_audit(): void
    {
        $a = $this->buat();
        $a->update(['rencana' => $this->rencanaI4()]);
        $ks = SmkpPlor::konteks($a->fresh(['company']));
        $this->assertSame('Area kantor PT Induk Uji dan Area port', SmkpPlor::frasaLokasi($ks, 'I.4'));
        $this->assertSame('', SmkpPlor::frasaLokasi($ks, 'VII.1'));
        $this->assertSame('hasil tinjauan dokumen serta wawancara dengan KTT', SmkpPlor::frasaBukti($ks, 'II.5'));
        $this->assertSame('', SmkpPlor::frasaBukti($ks, 'VII.1'));

        // Rekomendasi catatan auditor per nilai 0..maks: di bawah nilai penuh "tidak sesuai", nilai penuh "sesuai".
        $maks = $this->maks('I.4');
        $this->get("/smkp/{$a->id}/elemen/I")->assertInertia(fn (Inertia $p) => $p->where('sub', function ($sub) use ($maks) {
            $b = collect($sub)->flatMap(fn ($s) => $s['butir'])->firstWhere('kode', 'I.4');

            return count($b['plor']) === $maks + 1
                && str_ends_with($b['plor'][0], ' di Area kantor PT Induk Uji dan Area port. Hal ini tidak sesuai dengan Sub Elemen I.4 Komunikasi Kebijakan.')
                && str_starts_with($b['plor'][$maks], 'PT Induk Uji telah ')
                && str_ends_with($b['plor'][$maks], 'Hal ini sesuai dengan Sub Elemen I.4 Komunikasi Kebijakan.');
        }));
        // Catatan PLOR panjang (> 2000 karakter lama) tetap tersimpan.
        $this->post("/smkp/{$a->id}/elemen/I", ['k' => ['I.1' => ['v' => $this->maks('I.1'), 'ket' => str_repeat('x', 2500)]]])->assertSessionHasNoErrors();

        $this->post("/smkp/{$a->id}/elemen/I", ['k' => ['I.4' => ['v' => 3]]]);
        $this->get("/smkp/{$a->id}/temuan")->assertInertia(fn (Inertia $p) => $p->where('temuan.0', function ($t) {
            $d = (string) $t['deskripsiOtomatis'];

            return $t['kode'] === 'I.4'
                && str_contains($d, ', berdasarkan hasil tinjauan dokumen')
                && str_contains($d, ' di Area kantor PT Induk Uji dan Area port.')
                && str_ends_with($d, 'Hal ini tidak sesuai dengan Sub Elemen I.4 Komunikasi Kebijakan.')
                && !str_contains($d, 'Ditemukan bukti yang menunjukkan bahwa')
                && $t['lokasiRencana'] === 'Area kantor PT Induk Uji dan Area port';
        }));

        // Keterangan bawaan Formulir Kesesuaian juga berpola PLOR.
        $k = collect(\App\Support\SmkpKesesuaian::otomatis($a->fresh(['company'])))->firstWhere('kode', 'I.1');
        $this->assertStringStartsWith('PT Induk Uji telah ', $k['keterangan']);
        $this->assertStringEndsWith('Hal ini sesuai dengan Sub Elemen I.1 Penyusunan Kebijakan.', $k['keterangan']);
        $this->assertFalse($k['diubah']);
    }

    /** Isian Rencana Audit EQOHSEE: satu teks metode & sampel per kriteria, kelompok sampel dipisah ";". */
    public function test_area_observasi_dari_isian_rencana_satu_teks(): void
    {
        $a = $this->buat();
        $lokasi = function (string $metode, string $sampel) use ($a) {
            $a->rencana = ['metode_sampel' => ['I.4' => ['metode' => $metode, 'sampel' => $sampel]]];

            return SmkpPlor::frasaLokasi(SmkpPlor::konteks($a), 'I.4');
        };
        // Kelompok per metode: kelompok Observasi = area.
        $this->assertSame('Area kantor dan Area port', $lokasi('Tinjauan dokumen; Observasi', 'SOP Komunikasi KP; Area kantor, Area port'));
        // Satu kelompok untuk semua metode: dokumen tidak dibaca sebagai area, hanya kelompok Key Area.
        $this->assertSame('Area kantor dan Area port', $lokasi("Tinjauan dokumen\nTinjauan rekaman\nObservasi",
            "SOP Komunikasi KP\nDaftar hadir sosialisasi\nKey Area: Area kantor, Area port"));
        $this->assertSame('', $lokasi('Tinjauan dokumen, Observasi', 'SOP Komunikasi KP'));
        // Baris jumlah & nama teknik sampling bukan area.
        $this->assertSame('Pit Utara dan Workshop', $lokasi('Observasi', "Purposive Sampling\nJumlah sampel: 2\nPit Utara\nWorkshop"));
    }

    public function test_deskripsi_mayor_dan_minor_sesuai_contoh_laporan(): void
    {
        // Mayor sub-elemen berincian: pembuka, tiap butir dengan dasarnya, penutup di baris sendiri.
        $uraian = Smkp::pembukaMayor('Manajemen Risiko', 'PT A')
            ."\n1. PT A telah melakukan identifikasi bahaya, namun belum seluruh bahaya diidentifikasi;\n2. PT A belum melakukan pemantauan dan peninjauan berdasarkan hasil wawancara dengan KTT di Kantor.";
        $this->assertSame(
            "Pengelolaan Manajemen Risiko di PT A belum memadai dengan ketentuan sebagai berikut:\n"
            ."1. PT A telah melakukan identifikasi bahaya, namun belum seluruh bahaya diidentifikasi, berdasarkan hasil tinjauan dokumen, rekaman dan wawancara di Kantor dan Pit;\n"
            ."2. PT A belum melakukan pemantauan dan peninjauan berdasarkan hasil wawancara dengan KTT di Kantor.\n"
            .'Hal ini '.Smkp::referensi('II.2')['kalimat'],
            Smkp::deskripsiTemuan('II.2', $uraian, 'hasil tinjauan dokumen, rekaman dan wawancara', '', 'Kantor dan Pit')
        );
        $this->assertSame('Pelaksanaan Pengelolaan Kesehatan Kerja di PT A belum memadai dengan ketentuan sebagai berikut:',
            Smkp::pembukaMayor('Pelaksanaan Pengelolaan Kesehatan Kerja', 'PT A'));

        // Minor: uraian, bukti & lokasi, penutup — tanpa "Ditemukan bukti yang menunjukkan bahwa".
        $this->assertSame('PT A telah melakukan komunikasi kebijakan, namun belum melakukan evaluasi ketersampaian, berdasarkan hasil tinjauan rekaman '
            .'evaluasi ketersampaian 343 dari 1.820 pekerja di area office. Hal ini '.Smkp::referensi('I.4')['kalimat'],
            Smkp::deskripsiTemuan('I.4', 'PT A telah melakukan komunikasi kebijakan, namun belum melakukan evaluasi ketersampaian',
                'hasil tinjauan rekaman evaluasi ketersampaian 343 dari 1.820 pekerja', 'area office'));
        // "Ditemukan PT X telah ..." dibaca "PT X telah ..."; dasar yang sudah diketik tidak ditambah lagi.
        $this->assertSame('PT A telah melakukan komunikasi kebijakan namun belum seluruh pekerja mitra kerja memahami isi kebijakan '
            .'berdasarkan wawancara di area Pit. Hal ini '.Smkp::referensi('I.4')['kalimat'],
            Smkp::deskripsiTemuan('I.4', 'Ditemukan PT A telah melakukan komunikasi kebijakan namun belum seluruh pekerja mitra kerja memahami isi kebijakan berdasarkan wawancara di area Pit.', '', '', 'Area kantor'));
        $this->assertStringStartsWith('Ditemukan bukti bahwa PT A belum', Smkp::deskripsiTemuan('I.4', 'Ditemukan bukti bahwa PT A belum melakukan evaluasi', '', ''));
        // Teks tempelan yang terpotong baris (bukan butir) tetap satu kalimat.
        $this->assertSame([], Smkp::butirUraian("PT A belum melakukan identifikasi\nbahaya di seluruh area kerja."));
        $this->assertStringNotContainsString("\n", Smkp::deskripsiTemuan('II.2', "PT A belum melakukan identifikasi\nbahaya di seluruh area kerja.", '', ''));
    }

    public function test_pengingat_temuan_audit_tahun_sebelumnya(): void
    {
        $lalu = $this->buat(['tahun' => 2025]);
        $lalu->findings()->create(['kode_kriteria' => 'I.4', 'jenis' => 'minor', 'nomor' => 'IU-MNR-01-2025',
            'uraian' => 'Uji', 'deskripsi' => 'Kebijakan belum dikomunikasikan ke mitra kerja.', 'status' => 'Closed']);
        $lalu->findings()->create(['kode_kriteria' => 'II.2', 'jenis' => 'mayor', 'nomor' => 'IU-MYR-01-2025', 'uraian' => 'Uji', 'status' => 'Open']);
        // Audit perusahaan lain tidak ikut.
        $this->actingAs($this->auditor($this->sister))->post('/smkp', [
            'company_id' => $this->sister->id, 'tahun' => 2025, 'status' => 'berjalan', 'ketua_auditor' => 'Ketua Lain',
        ])->assertSessionHasNoErrors();

        $kini = $this->buat();
        $this->assertSame($lalu->id, $kini->sebelumnya()?->id);

        $this->get("/smkp/{$kini->id}/temuan")->assertInertia(fn (Inertia $p) => $p
            ->where('temuanLalu.tahun', 2025)
            ->where('temuanLalu.kode', fn ($k) => $k['I.4'][0]['deskripsi'] === 'Kebijakan belum dikomunikasikan ke mitra kerja.'
                && $k['I.4'][0]['status'] === 'Closed' && $k['II.2'][0]['jenis'] === 'mayor')
            ->where('temuanLalu.semua', fn ($s) => count($s) === 2 && $s[0]['jenis'] === 'mayor'));

        // Halaman Penilaian hanya membawa kode elemen yang dibuka.
        $this->get("/smkp/{$kini->id}/elemen/I")->assertInertia(fn (Inertia $p) => $p
            ->where('temuanLalu.tahun', 2025)
            ->where('temuanLalu.kode', fn ($k) => array_keys((array) collect($k)->all()) === ['I.4']));
        $this->get("/smkp/{$kini->id}/elemen/III")->assertInertia(fn (Inertia $p) => $p
            ->where('temuanLalu.kode', fn ($k) => collect($k)->isEmpty()));

        // Audit tahun pertama tanpa pendahulu.
        $this->get("/smkp/{$lalu->id}/temuan")->assertInertia(fn (Inertia $p) => $p->where('temuanLalu.tahun', null));
    }

    public function test_sebutan_lead_auditor_pjo_ktt_dan_ptl(): void
    {
        $this->assertSame('Lead Auditor', SmkpTahap::pengesah()['ketua']['peran']);
        $this->assertTrue(SmkpTahap::pengesah('pjp')['pjo']['wajib']);
        $this->assertFalse(SmkpTahap::pengesah('induk')['pjo']['wajib']);

        $a = $this->buat();
        $a->setRelation('company', $this->induk);
        $this->assertSame(SmkpTahap::KTT, SmkpTahap::labelKtt($a));
        $a->permulaan = ['izin' => 'IUP Operasi Produksi khusus untuk Pengolahan dan/atau Pemurnian'];
        $this->assertSame(SmkpTahap::PTL, SmkpTahap::labelKtt($a));
        $this->assertSame(SmkpTahap::PTL, SmkpTahap::pengesah('induk', $a)['ktt']['peran']);
        // IUP OP biasa juga mencakup pengolahan — tanpa kata "khusus" tetap KTT.
        $a->permulaan = ['izin' => 'IUP Operasi Produksi (penambangan, pengolahan dan pemurnian)'];
        $this->assertSame(SmkpTahap::KTT, SmkpTahap::labelKtt($a));
        // Audit mitra (IUJP) selalu KTT pemegang izin.
        $a->setRelation('company', $this->pjp);
        $a->permulaan = ['izin' => 'IUP Operasi Produksi khusus Pengolahan'];
        $this->assertSame(SmkpTahap::KTT, SmkpTahap::labelKtt($a));

        // Jabatan bawaan lama tercetak dengan sebutan baru; isian sendiri apa adanya.
        $this->assertSame('Lead Auditor', SmkpTahap::jabatan('Ketua Tim Audit', 'Lead Auditor'));
        $this->assertSame('Lead Auditor', SmkpTahap::jabatan('', 'Lead Auditor'));
        $this->assertSame('Manajer HSE', SmkpTahap::jabatan('Manajer HSE', 'Lead Auditor'));
    }
}
