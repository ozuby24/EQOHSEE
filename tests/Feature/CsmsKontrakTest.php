<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Miners\HasilMcu;
use App\Models\Miners\Induksi;
use App\Models\Miners\InduksiOrang;
use App\Models\Miners\Mcu;
use App\Models\Miners\McuOrang;
use App\Models\Miners\Pekerja;
use App\Models\Miners\Subkontraktor;
use App\Models\Pjp;
use App\Models\PjpKontrak;
use App\Models\PjpKontrakSyarat;
use App\Models\SmkpChecklistAnswer;
use App\Models\SmkpChecklistCategory;
use App\Models\SmkpChecklistItem;
use App\Models\User;
use App\Support\Csms;
use App\Support\PeringatanCsms;
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * CSMS kontraktor tahap A (Update 79): penilaian risiko, kelayakan PJP,
 * syarat pra-kerja, izin mulai kerja, penghentian, dan peringatannya.
 */
class CsmsKontrakTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-08-31 08:00:00', Waktu::zona()));
        $this->c = Company::create(['name' => 'PT Uji CSMS']);
        $this->admin = User::factory()->create(['company_id' => $this->c->id, 'is_admin' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** PJP dengan checklist terisi penuh (100%, legalitas lengkap) atau nol seluruhnya. */
    private function pjpBerskor(bool $penuh, ?Company $c = null): Pjp
    {
        $pjp = Pjp::factory()->create(['company_id' => ($c ?? $this->c)->id]);

        foreach (SmkpChecklistItem::query()->with('category')->get() as $item) {
            $legal = $item->category?->kode === SmkpChecklistCategory::LEGALITAS;
            SmkpChecklistAnswer::withoutGlobalScopes()->create([
                'pjp_id' => $pjp->id,
                'smkp_checklist_item_id' => $item->id,
                'jawaban' => $legal ? ($penuh ? 'ya' : 'tidak') : null,
                'nilai'   => $legal ? null : ($penuh ? '3' : '0'),
            ]);
        }

        return $pjp;
    }

    private function kontrak(Pjp $pjp, array $faktor = [], array $isi = []): PjpKontrak
    {
        return PjpKontrak::withoutGlobalScopes()->create($isi + [
            'company_id'     => $pjp->company_id,
            'pjp_id'         => $pjp->id,
            'nomor'          => 'KTR-'.uniqid(),
            'judul'          => 'Pekerjaan uji',
            'mulai'          => Waktu::kini()->addDays(3)->startOfDay(),
            'faktor'         => $faktor,
            'tingkat_risiko' => Csms::tingkat($faktor),
        ]);
    }

    /** Penuhi seluruh syarat wajib yang diisi tangan, lewat rutenya. */
    private function penuhi(PjpKontrak $k, array $kecuali = []): void
    {
        foreach (Csms::syaratWajib($k->tingkat_risiko, $k->faktorTerpilih()) as $kunci) {
            if (in_array($kunci, $kecuali, true)) continue;
            if (Csms::SYARAT[$kunci][3] !== null && $k->mnr_subkontraktor_id) continue;

            $this->post(route('pjp.kontrak.syarat', $k), ['kunci' => $kunci, 'status' => 'terpenuhi', 'bukti' => 'Dokumen '.$kunci])
                ->assertSessionHasNoErrors();
        }
    }

    private function pekerjaMiners(Subkontraktor $sub, ?HasilMcu $hasil, string $nama): Pekerja
    {
        $p = Pekerja::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'nama' => $nama, 'status' => 'aktif', 'subkontraktor_id' => $sub->id,
        ]);

        if ($hasil) {
            $surat = Mcu::withoutGlobalScopes()->create(['company_id' => $this->c->id, 'tanggal' => Waktu::kini()->startOfDay(), 'kepada' => 'Klinik']);
            McuOrang::create([
                'mcu_id' => $surat->id, 'pekerja_id' => $p->id, 'nama' => $p->nama, 'hasil_id' => $hasil->id,
                'tanggal_periksa' => Waktu::kini()->startOfDay(), 'berlaku_sampai' => Waktu::kini()->addMonths(6)->startOfDay(), 'aktif' => true,
            ]);
        }

        $ind = Induksi::withoutGlobalScopes()->create(['company_id' => $this->c->id, 'tanggal' => Waktu::kini()->startOfDay(), 'status' => 'selesai']);
        InduksiOrang::create([
            'induksi_id' => $ind->id, 'pekerja_id' => $p->id, 'tanggal_induksi' => Waktu::kini()->startOfDay(),
            'nilai' => 90, 'percobaan' => 1, 'status' => 'lulus', 'berlaku_sampai' => Waktu::kini()->addYear()->startOfDay(),
        ]);

        return $p;
    }

    /* ═══════════ aturan ═══════════ */

    public function test_tingkat_risiko_mengikuti_bahaya_terberat_dan_tumpukannya(): void
    {
        $this->assertSame('rendah', Csms::tingkat([]));
        $this->assertSame('rendah', Csms::tingkat(['manual', 'malam', 'bising_debu']));
        $this->assertSame('sedang', Csms::tingkat(['panas']));
        $this->assertSame('tinggi', Csms::tingkat(['alat_berat', 'jalan_tambang', 'b3']), 'Tiga bahaya bobot 2 naik ke tinggi.');
        $this->assertSame('tinggi', Csms::tingkat(['lereng', 'manual']));
        $this->assertSame('kritis', Csms::tingkat(['peledakan']));
        $this->assertSame('kritis', Csms::tingkat(['listrik', 'ketinggian', 'angkat']), 'Tiga kegiatan berizin khusus naik ke kritis.');
        $this->assertSame('rendah', Csms::tingkat(['tidak_dikenal']));
    }

    public function test_tingkat_boleh_dinaikkan_tidak_boleh_diturunkan(): void
    {
        $this->assertSame('sedang', Csms::tingkatAkhir(['panas'], 'rendah'));
        $this->assertSame('kritis', Csms::tingkatAkhir(['panas'], 'kritis'));
        $this->assertSame('sedang', Csms::tingkatAkhir(['panas'], null));
        $this->assertSame('sedang', Csms::tingkatAkhir(['panas'], 'ngawur'));
    }

    public function test_kelayakan_pjp_mengikuti_kategori_prakualifikasi(): void
    {
        $this->assertTrue(Csms::layak(100.0, 'kritis'));
        $this->assertFalse(Csms::layak(75.0, 'kritis'), 'Kategori Kritis baru di atas 75%.');
        $this->assertTrue(Csms::layak(75.0, 'tinggi'));
        $this->assertFalse(Csms::layak(54.9, 'tinggi'));
        $this->assertTrue(Csms::layak(36.0, 'sedang'));
        $this->assertTrue(Csms::layak(20.0, 'rendah'));
        $this->assertFalse(Csms::layak(19.9, 'rendah'));

        $this->assertSame('tinggi', Csms::tingkatMaks(60.0));
        $this->assertNull(Csms::tingkatMaks(10.0));
    }

    public function test_syarat_wajib_mengikuti_tingkat_dan_faktor_pemicu(): void
    {
        $this->assertSame(['rapat_awal', 'ibpr', 'pengawas', 'induksi', 'mcu', 'apd', 'bpjs'], Csms::syaratWajib('rendah', []));

        $panas = Csms::syaratWajib('sedang', ['panas']);
        $this->assertContains('izin_kerja', $panas, 'Pekerjaan panas tetap butuh izin kerja walau tingkatnya sedang.');
        $this->assertContains('kompetensi', $panas);
        $this->assertNotContains('tanggap_darurat', $panas);

        $this->assertCount(count(Csms::SYARAT), Csms::syaratWajib('kritis', []));
    }

    /* ═══════════ alur ═══════════ */

    public function test_kontrak_tersimpan_dengan_tingkat_hitungan_server(): void
    {
        $this->actingAs($this->admin);
        $pjp = $this->pjpBerskor(true);
        $isi = [
            'pjp_id' => $pjp->id, 'nomor' => 'KTR/UJI/001', 'judul' => 'Pemasangan menara lampu', 'mulai' => '2026-09-05',
            'faktor' => ['lereng', 'alat_berat'], 'tingkat_pilihan' => 'rendah',
        ];

        $r = $this->post(route('pjp.kontrak.simpan'), $isi);
        $k = PjpKontrak::query()->where('nomor', 'KTR/UJI/001')->firstOrFail();
        $r->assertRedirect(route('pjp.kontrak.detail', $k));

        $this->assertSame('tinggi', $k->tingkat_risiko, 'Pilihan yang lebih rendah dari hasil hitung diabaikan.');
        $this->assertSame('rencana', $k->status);
        $this->assertEquals($this->c->id, $k->company_id);
        $this->assertSame('2026-09-05', $k->mulai->toDateString());

        $this->post(route('pjp.kontrak.simpan'), $isi)->assertSessionHasErrors('nomor');

        $this->put(route('pjp.kontrak.ubah', $k), ['tingkat_pilihan' => 'kritis'] + $isi)->assertSessionHasNoErrors();
        $this->assertSame('kritis', $k->fresh()->tingkat_risiko);

        $this->get(route('pjp.kontrak'))->assertInertia(fn (Assert $p) => $p
            ->component('Pjp/Kontrak')
            ->where('ringkas.jumlah', 1)
            ->where('ringkas.perStatus.rencana', 1)
            ->where('kontrak.0.tingkat', 'kritis')
            ->where('kontrak.0.layak', true));

        $this->get(route('pjp.kontrak.detail', $k))->assertInertia(fn (Assert $p) => $p
            ->component('Pjp/KontrakDetail')
            ->where('kontrak.tingkatHitung', 'tinggi')
            ->where('pjp.layak', true)
            ->where('gerbang.boleh', false));

        $this->get(route('pjp.detail', $pjp))->assertInertia(fn (Assert $p) => $p->where('kontraks.0.nomor', 'KTR/UJI/001'));
        $this->get(route('pjp.index'))->assertInertia(fn (Assert $p) => $p->has('peringatanCsms'));
    }

    public function test_izin_mulai_tertahan_sampai_seluruh_syarat_wajib_terpenuhi(): void
    {
        $this->actingAs($this->admin);
        $k = $this->kontrak($this->pjpBerskor(true), ['panas']);
        $this->assertSame('sedang', $k->tingkat_risiko);

        $this->post(route('pjp.kontrak.mulai', $k))->assertSessionHasErrors('gerbang');
        $this->assertSame('rencana', $k->fresh()->status);

        $this->penuhi($k, ['izin_kerja']);
        $this->assertSame('mobilisasi', $k->fresh()->status, 'Syarat pertama yang diperiksa memulai mobilisasi.');

        // Izin kerja panas tetap menahan izin mulai walau tingkatnya sedang.
        $this->post(route('pjp.kontrak.mulai', $k))->assertSessionHasErrors('gerbang');

        $this->post(route('pjp.kontrak.syarat', $k), ['kunci' => 'izin_kerja', 'status' => 'terpenuhi', 'bukti' => 'Izin kerja panas'])
            ->assertSessionHasNoErrors();
        $this->post(route('pjp.kontrak.mulai', $k), ['catatan' => 'Diawasi langsung minggu pertama'])->assertSessionHasNoErrors();

        $k->refresh();
        $this->assertSame('berjalan', $k->status);
        $this->assertSame($this->admin->id, (int) $k->izin_mulai_oleh);
        $this->assertNotNull($k->izin_mulai_pada);
        $this->assertSame('Diawasi langsung minggu pertama', $k->izin_catatan);
        // Update 80: awal masa kerja untuk laporan bulanan.
        $this->assertSame($k->izin_mulai_pada->format('Y-m-d H:i'), $k->mulai_kerja_pada?->format('Y-m-d H:i'));
    }

    public function test_pjp_belum_layak_dan_legalitas_kurang_menahan_izin(): void
    {
        $this->actingAs($this->admin);
        $pjp = $this->pjpBerskor(false);
        $k = $this->kontrak($pjp);
        $this->penuhi($k);

        $k = $k->fresh(['pjp', 'syarats']);
        $nilai = Csms::nilaiPjp($k->pjp);
        $g = Csms::gerbang($k, Csms::syarat($k, null), $nilai['skor'], $nilai['legalitas']);

        $this->assertFalse($g['boleh']);
        $this->assertCount(2, $g['alasan'], implode(' | ', $g['alasan']));
        $this->assertStringContainsString('Skor prakualifikasi PJP 0%', $g['alasan'][0]);
        $this->assertStringContainsString('legalitas', $g['alasan'][1]);

        $this->post(route('pjp.kontrak.mulai', $k))->assertSessionHasErrors('gerbang');
        $this->assertSame('mobilisasi', $k->fresh()->status);
    }

    public function test_aturan_pengisian_syarat(): void
    {
        $this->actingAs($this->admin);
        $k = $this->kontrak($this->pjpBerskor(true));
        $url = route('pjp.kontrak.syarat', $k);

        $this->post($url, ['kunci' => 'ibpr', 'status' => 'tidak_berlaku', 'catatan' => 'Tidak perlu'])->assertSessionHasErrors('status');
        $this->post($url, ['kunci' => 'tanggap_darurat', 'status' => 'tidak_berlaku'])->assertSessionHasErrors('catatan');
        $this->post($url, ['kunci' => 'tanggap_darurat', 'status' => 'tidak_berlaku', 'catatan' => 'Tidak ada kegiatan berisiko khusus'])
            ->assertSessionHasNoErrors();
        $this->post($url, ['kunci' => 'ibpr', 'status' => 'terpenuhi'])->assertSessionHasErrors('bukti');
        $this->post($url, ['kunci' => 'bpjs', 'status' => 'terpenuhi', 'bukti' => 'BPJS', 'berlaku_sampai' => Waktu::kini()->subDay()->toDateString()])
            ->assertSessionHasErrors('berlaku_sampai');
        $this->post($url, ['kunci' => 'bpjs', 'status' => 'terpenuhi', 'bukti' => 'BPJS', 'berlaku_sampai' => Waktu::kini()->addDays(30)->toDateString()])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, PjpKontrakSyarat::query()->where('pjp_kontrak_id', $k->id)->count());
        $bpjs = PjpKontrakSyarat::query()->where('pjp_kontrak_id', $k->id)->where('kunci', 'bpjs')->firstOrFail();
        $this->assertSame('2026-09-30', $bpjs->berlaku_sampai->toDateString());
        $this->assertSame($this->admin->id, (int) $bpjs->diperiksa_oleh);
    }

    public function test_induksi_dan_mcu_dibaca_otomatis_dari_miners(): void
    {
        $this->actingAs($this->admin);
        $sub = Subkontraktor::withoutGlobalScopes()->create(['company_id' => $this->c->id, 'nama' => 'PT Mitra Uji']);
        $fit = HasilMcu::withoutGlobalScopes()->create(['nama' => 'Fit Uji', 'nilai' => 100, 'layak' => true]);
        $this->pekerjaMiners($sub, $fit, 'Pekerja Siap');
        $this->pekerjaMiners($sub, null, 'Pekerja Tanpa MCU');
        Pekerja::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'nama' => 'Sudah Keluar', 'status' => 'resign', 'subkontraktor_id' => $sub->id,
        ]);

        $t = Csms::tenagaKerja($sub->id);
        $this->assertSame(2, $t['jumlah'], 'Pekerja yang sudah keluar tidak dihitung.');
        $this->assertSame(1, $t['siap']);
        $this->assertSame(1, $t['tanpaMcu']);
        $this->assertSame(0, $t['tanpaInduksi']);

        $k = $this->kontrak($this->pjpBerskor(true), [], ['mnr_subkontraktor_id' => $sub->id]);
        $syarat = collect(Csms::syarat($k, $t))->keyBy('kunci');
        $this->assertTrue($syarat['induksi']['otomatis']);
        $this->assertSame('terpenuhi', $syarat['induksi']['status']);
        $this->assertSame('belum', $syarat['mcu']['status']);
        $this->assertSame('1 dari 2 pekerja', $syarat['mcu']['bukti']);

        $this->post(route('pjp.kontrak.syarat', $k), ['kunci' => 'mcu', 'status' => 'terpenuhi', 'bukti' => 'Rekap MCU'])
            ->assertSessionHasErrors('kunci');

        $this->get(route('pjp.kontrak.detail', $k))->assertInertia(fn (Assert $p) => $p
            ->component('Pjp/KontrakDetail')
            ->where('tenaga.jumlah', 2)
            ->where('tenaga.siap', 1)
            ->where('gerbang.boleh', false));
    }

    public function test_siapa_pun_boleh_menghentikan_hanya_peninjau_yang_melanjutkan(): void
    {
        $this->actingAs($this->admin);
        $k = $this->kontrak($this->pjpBerskor(true));
        $this->penuhi($k);
        $this->post(route('pjp.kontrak.mulai', $k))->assertSessionHasNoErrors();
        $awal = $k->fresh()->mulai_kerja_pada?->format('Y-m-d H:i');
        $this->assertNotNull($awal);

        $pengawas = User::factory()->create(['company_id' => $this->c->id, 'ohse_role' => 'ohse']);
        $this->actingAs($pengawas);
        $this->post(route('pjp.kontrak.hentikan', $k), [])->assertSessionHasErrors('alasan');
        $this->post(route('pjp.kontrak.hentikan', $k), ['alasan' => 'Pekerja tanpa APD di tepi lereng'])->assertSessionHasNoErrors();
        $this->assertSame('dihentikan', $k->fresh()->status);
        $this->post(route('pjp.kontrak.lanjutkan', $k), ['tindakan' => 'APD dilengkapi'])->assertForbidden();
        $this->post(route('pjp.kontrak.selesai', $k))->assertForbidden();
        $this->post(route('pjp.kontrak.mulai', $k))->assertForbidden();

        $ktt = User::factory()->create(['company_id' => $this->c->id, 'lms_role' => 'ktt']);
        $this->actingAs($ktt);
        Carbon::setTestNow(Waktu::kini()->addDays(3));
        $this->post(route('pjp.kontrak.lanjutkan', $k), ['tindakan' => 'APD dilengkapi dan diperiksa'])->assertSessionHasNoErrors();

        $k->refresh();
        $this->assertSame('berjalan', $k->status);
        // Izinnya diperbarui, awal masa kerjanya tidak (Update 80).
        $this->assertNotSame($awal, $k->izin_mulai_pada->format('Y-m-d H:i'));
        $this->assertSame($awal, $k->mulai_kerja_pada->format('Y-m-d H:i'));
        $this->assertSame('Dilanjutkan: APD dilengkapi dan diperiksa', $k->izin_catatan);
        $this->assertSame('Pekerja tanpa APD di tepi lereng', $k->dihentikan_alasan);
        $this->assertSame($pengawas->id, (int) $k->dihentikan_oleh);

        $this->post(route('pjp.kontrak.selesai', $k))->assertSessionHasNoErrors();
        $this->assertSame('selesai', $k->fresh()->status);
        $this->post(route('pjp.kontrak.syarat', $k), ['kunci' => 'ibpr', 'status' => 'terpenuhi', 'bukti' => 'x'])
            ->assertSessionHasErrors('kunci');
    }

    public function test_peringatan_kontrak(): void
    {
        $this->actingAs($this->admin);
        $baik = $this->pjpBerskor(true);
        $buruk = $this->pjpBerskor(false);

        // Pra-kerja, mulai tiga hari lagi, syarat belum lengkap, PJP belum layak.
        $a = $this->kontrak($buruk, ['lereng'], ['nomor' => 'A-1']);
        // Jadwal mulai sudah lewat tanpa izin.
        $b = $this->kontrak($baik, [], ['nomor' => 'B-1', 'mulai' => Waktu::kini()->subDays(2)->startOfDay()]);
        // Berjalan, BPJS habis kemarin, tanggal selesai lewat.
        $c = $this->kontrak($baik, [], [
            'nomor' => 'C-1', 'status' => 'berjalan',
            'mulai' => Waktu::kini()->subDays(30)->startOfDay(), 'selesai' => Waktu::kini()->subDay()->startOfDay(),
        ]);
        foreach (Csms::syaratWajib('rendah', []) as $kunci) {
            PjpKontrakSyarat::create([
                'company_id' => $this->c->id, 'pjp_kontrak_id' => $c->id, 'kunci' => $kunci, 'status' => 'terpenuhi', 'bukti' => 'Dokumen',
                'berlaku_sampai' => $kunci === 'bpjs' ? Waktu::kini()->subDay()->startOfDay() : null,
            ]);
        }
        // Selesai: hanya diingatkan evaluasi akhirnya (Update 80).
        $d = $this->kontrak($buruk, ['peledakan'], ['nomor' => 'D-1', 'status' => 'selesai', 'mulai' => Waktu::kini()->subDays(90)->startOfDay()]);

        $daftar = PeringatanCsms::susun();
        $kode = collect($daftar)->keyBy('kode');

        $this->assertSame('sedang', $kode['csms-layak-'.$a->id]['level']);
        $this->assertSame('sedang', $kode['csms-mulai-'.$a->id]['level']);
        $this->assertSame('tinggi', $kode['csms-telat-'.$b->id]['level']);
        $this->assertSame('tinggi', $kode['csms-habis-'.$c->id.'-bpjs']['level']);
        $this->assertSame('sedang', $kode['csms-lewat-'.$c->id]['level']);
        $this->assertArrayNotHasKey('csms-layak-'.$c->id, $kode->all());
        $this->assertSame('sedang', $kode['csms-evaluasi-'.$d->id]['level']);
        $this->assertArrayNotHasKey('csms-layak-'.$d->id, $kode->all());
        // C-1 mulai tepat 30 hari lalu: batas inspeksi risiko rendah jatuh hari ini, belum terlambat.
        $this->assertArrayNotHasKey('csms-inspeksi-'.$c->id, $kode->all());
        $this->assertCount(6, $daftar, implode(' | ', $kode->keys()->all()));
        $this->assertSame('tinggi', $daftar[0]['level'], 'Peringatan tinggi tampil lebih dulu.');
    }

    public function test_kontrak_perusahaan_lain_tidak_terjangkau(): void
    {
        $lain = Company::create(['name' => 'PT Lain CSMS']);
        $pjpLain = $this->pjpBerskor(true, $lain);
        $kLain = $this->kontrak($pjpLain, [], ['nomor' => 'LAIN-1']);

        $u = User::factory()->create(['company_id' => $this->c->id, 'ohse_role' => 'ohse']);
        $this->actingAs($u);

        $this->get(route('pjp.kontrak.detail', $kLain))->assertNotFound();
        $this->post(route('pjp.kontrak.hentikan', $kLain), ['alasan' => 'Coba'])->assertNotFound();
        $this->post(route('pjp.kontrak.simpan'), ['pjp_id' => $pjpLain->id, 'nomor' => 'X-1', 'judul' => 'Titip', 'mulai' => '2026-09-05'])
            ->assertSessionHasErrors('pjp_id');
        $this->get(route('pjp.kontrak'))->assertInertia(fn (Assert $p) => $p->component('Pjp/Kontrak')->where('ringkas.jumlah', 0));

        $milik = $this->kontrak($this->pjpBerskor(true), [], ['nomor' => 'MILIK-1']);
        $this->delete(route('pjp.kontrak.hapus', $milik))->assertForbidden();

        $this->actingAs($this->admin);
        $this->delete(route('pjp.kontrak.hapus', $milik))->assertRedirect(route('pjp.kontrak'));
        $this->assertNull(PjpKontrak::withoutGlobalScopes()->find($milik->id));
    }
}
