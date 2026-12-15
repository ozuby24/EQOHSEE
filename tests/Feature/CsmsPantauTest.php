<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Pjp;
use App\Models\PjpKontrak;
use App\Models\PjpKontrakEvaluasi;
use App\Models\PjpKontrakInspeksi;
use App\Models\PjpKontrakKinerja;
use App\Models\TindakLanjut;
use App\Models\User;
use App\Support\CsmsPantau;
use App\Support\PeringatanCsms;
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * CSMS kontraktor tahap B (Update 80): inspeksi lapangan dan tindak
 * lanjutnya, laporan kinerja K3 bulanan, evaluasi akhir, peringatannya,
 * dan dasbor Kinerja Kontraktor.
 */
class CsmsPantauTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private User $admin;
    private Pjp $pjp;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-08-20 09:00:00', Waktu::zona()));
        $this->c = Company::create(['name' => 'PT Uji Pantau CSMS']);
        $this->admin = User::factory()->create(['company_id' => $this->c->id, 'is_admin' => true]);
        $this->pjp = Pjp::factory()->create(['company_id' => $this->c->id, 'nama_perusahaan' => 'PT Kontraktor Uji']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function lokal(string $waktu): Carbon
    {
        return Carbon::parse($waktu, Waktu::zona());
    }

    /** Kontrak yang sudah melewati izin mulai kerja (atau status lain yang diminta). */
    private function kontrak(array $isi = [], array $jejak = [], ?Pjp $pjp = null): PjpKontrak
    {
        $pjp ??= $this->pjp;
        $k = PjpKontrak::withoutGlobalScopes()->create($isi + [
            'company_id'     => $pjp->company_id,
            'pjp_id'         => $pjp->id,
            'nomor'          => 'KTR-'.uniqid(),
            'judul'          => 'Pekerjaan uji',
            'mulai'          => $this->lokal('2026-07-01')->startOfDay(),
            'pj_kontraktor'  => 'Pengawas Kontraktor Uji',
            'faktor'         => [],
            'tingkat_risiko' => 'rendah',
            'status'         => 'berjalan',
        ]);

        $mulai = $this->lokal('2026-07-01 08:00');
        $k->forceFill($jejak + ['izin_mulai_pada' => $mulai, 'mulai_kerja_pada' => $mulai])->save();

        return $k->fresh();
    }

    private function jawaban(array $ubah = []): array
    {
        return $ubah + array_fill_keys(array_keys(CsmsPantau::BUTIR), 'baik');
    }

    private function inspeksi(PjpKontrak $k, string $waktu, array $jawaban, bool $henti = false): PjpKontrakInspeksi
    {
        return PjpKontrakInspeksi::withoutGlobalScopes()->create([
            'company_id' => $k->company_id, 'pjp_kontrak_id' => $k->id, 'waktu' => $this->lokal($waktu), 'pemeriksa' => 'Pengawas',
            'jawaban' => $jawaban, 'skor' => CsmsPantau::skor($jawaban), 'jumlah_temuan' => count(CsmsPantau::temuan($jawaban)),
            'kritis' => CsmsPantau::kritis($jawaban) !== [], 'hentikan' => $henti,
        ]);
    }

    private function tindak(PjpKontrakInspeksi $i, string $target, string $status = 'rencana', ?string $selesai = null, string $prioritas = 'sedang'): TindakLanjut
    {
        return TindakLanjut::withoutGlobalScopes()->create([
            'company_id' => $i->company_id, 'modul' => 'pjp', 'sumber_type' => PjpKontrakInspeksi::class, 'sumber_id' => $i->id,
            'kode_pemicu' => 'csms-inspeksi-'.$i->id, 'judul' => 'Temuan uji '.$i->id, 'kategori' => 'CSMS kontraktor',
            'prioritas' => $prioritas, 'status' => $status, 'target_selesai' => $target, 'selesai_pada' => $selesai,
        ]);
    }

    private function laporan(PjpKontrak $k, string $periode, string $dilaporkan, array $isi = []): PjpKontrakKinerja
    {
        return PjpKontrakKinerja::withoutGlobalScopes()->create($isi + [
            'company_id' => $k->company_id, 'pjp_kontrak_id' => $k->id, 'periode' => $periode,
            'jumlah_pekerja' => 10, 'jam_kerja' => 2000, 'dilaporkan_pada' => $this->lokal($dilaporkan),
        ]);
    }

    /* ═══════════ inspeksi lapangan ═══════════ */

    public function test_inspeksi_dengan_temuan_membuat_tindak_lanjut(): void
    {
        $this->actingAs($this->admin);
        $k = $this->kontrak();

        $this->post(route('pjp.kontrak.inspeksi.simpan', $k), [
            'waktu' => '2026-08-20T08:30', 'pemeriksa' => 'Pengawas Uji', 'lokasi' => 'Front A', 'jumlah_pekerja' => 12,
            'jawaban' => $this->jawaban(['kerapian' => 'temuan']),
            'temuan' => 'Sisa material berserakan di jalur pejalan kaki.',
        ])->assertSessionHasNoErrors();

        $i = PjpKontrakInspeksi::query()->sole();
        $this->assertSame(92, $i->skor, '12 baik dari 13 butir yang berlaku.');
        $this->assertSame(1, $i->jumlah_temuan);
        $this->assertFalse($i->kritis);
        $this->assertSame('2026-08-20 08:30', $i->waktu->format('Y-m-d H:i'), 'Jam isian disimpan sebagai jam setempat.');

        $t = TindakLanjut::query()->sole();
        $this->assertSame(PjpKontrakInspeksi::class, $t->sumber_type);
        $this->assertSame($i->id, (int) $t->sumber_id);
        $this->assertSame('sedang', $t->prioritas);
        $this->assertSame('2026-08-27', $t->target_selesai->toDateString(), 'Temuan biasa bertenggat 7 hari.');
        $this->assertSame('Pengawas Kontraktor Uji', $t->penanggung_jawab);
        $this->assertSame('berjalan', $k->fresh()->status);
    }

    public function test_temuan_kritis_wajib_dikoreksi_atau_pekerjaan_dihentikan(): void
    {
        $this->actingAs($this->admin);
        $k = $this->kontrak();
        $isian = [
            'waktu' => '2026-08-20T08:30', 'pemeriksa' => 'Pengawas Uji', 'jawaban' => $this->jawaban(['apd' => 'temuan']),
            'temuan' => 'Dua pekerja di ketinggian tanpa full body harness.',
        ];

        $this->post(route('pjp.kontrak.inspeksi.simpan', $k), $isian)->assertSessionHasErrors('koreksi');
        $this->assertSame(0, PjpKontrakInspeksi::query()->count());

        // Tanpa uraian temuan pun ditolak.
        $this->post(route('pjp.kontrak.inspeksi.simpan', $k), ['temuan' => ''] + $isian + ['hentikan' => true])
            ->assertSessionHasErrors('temuan');

        $this->post(route('pjp.kontrak.inspeksi.simpan', $k), $isian + ['hentikan' => true])->assertSessionHasNoErrors();

        $k->refresh();
        $this->assertSame('dihentikan', $k->status);
        $this->assertSame($this->admin->id, (int) $k->dihentikan_oleh);
        $this->assertStringContainsString('Inspeksi lapangan 20-08-2026 08:30', $k->dihentikan_alasan);
        $this->assertStringContainsString('APD', $k->dihentikan_alasan);

        $t = TindakLanjut::query()->sole();
        $this->assertSame('tinggi', $t->prioritas);
        $this->assertSame('2026-08-21', $t->target_selesai->toDateString(), 'Temuan kritis bertenggat 1 hari.');

        // Pekerjaan yang sudah dihentikan tidak dapat dihentikan lagi, tetapi masih dapat diinspeksi.
        $this->post(route('pjp.kontrak.inspeksi.simpan', $k), $isian + ['hentikan' => true])->assertSessionHasErrors('hentikan');
        $this->post(route('pjp.kontrak.inspeksi.simpan', $k), $isian + ['koreksi' => 'Pekerja diturunkan dan dipasangi harness.'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, PjpKontrakInspeksi::query()->count());
    }

    public function test_inspeksi_hanya_sejak_mobilisasi_dan_semua_butir_dinilai(): void
    {
        $this->actingAs($this->admin);
        $rencana = $this->kontrak(['status' => 'rencana'], ['izin_mulai_pada' => null, 'mulai_kerja_pada' => null]);
        $isian = ['waktu' => '2026-08-20T08:30', 'pemeriksa' => 'Pengawas Uji', 'jawaban' => $this->jawaban()];

        $this->post(route('pjp.kontrak.inspeksi.simpan', $rencana), $isian)->assertSessionHasErrors('waktu');

        $k = $this->kontrak();
        $sebagian = $this->jawaban();
        unset($sebagian['lingkungan']);
        $this->post(route('pjp.kontrak.inspeksi.simpan', $k), ['jawaban' => $sebagian] + $isian)->assertSessionHasErrors('jawaban');
        $this->post(route('pjp.kontrak.inspeksi.simpan', $k), ['waktu' => '2026-08-20T11:00'] + $isian)->assertSessionHasErrors('waktu');

        $this->post(route('pjp.kontrak.inspeksi.simpan', $k), $isian)->assertSessionHasNoErrors();
        $this->assertSame(100, PjpKontrakInspeksi::query()->sole()->skor);
        $this->assertSame(0, TindakLanjut::query()->count(), 'Inspeksi tanpa temuan tidak membuat tindak lanjut.');
    }

    public function test_tindak_lanjut_hanya_dapat_diubah_lewat_kontraknya(): void
    {
        $this->actingAs($this->admin);
        $k1 = $this->kontrak();
        $k2 = $this->kontrak();
        $t2 = $this->tindak($this->inspeksi($k2, '2026-08-18 09:00', $this->jawaban(['area' => 'temuan'])), '2026-08-25');

        $this->post(route('pjp.kontrak.tindak', ['kontrak' => $k1->id, 'tindak' => $t2->id]), ['status' => 'selesai'])->assertNotFound();
        $this->assertSame('rencana', $t2->fresh()->status);

        $this->post(route('pjp.kontrak.tindak', ['kontrak' => $k2->id, 'tindak' => $t2->id]), ['status' => 'selesai'])->assertSessionHasNoErrors();
        $t2->refresh();
        $this->assertSame('selesai', $t2->status);
        $this->assertSame('2026-08-20', $t2->selesai_pada->toDateString());

        $this->post(route('pjp.kontrak.tindak', ['kontrak' => $k2->id, 'tindak' => $t2->id]), ['status' => 'berjalan']);
        $this->assertNull($t2->fresh()->selesai_pada, 'Dibuka lagi: tanggal selesainya dikosongkan.');
    }

    /* ═══════════ kinerja bulanan ═══════════ */

    public function test_laporan_bulanan_dalam_masa_kerja_dan_diperbarui_tanpa_menggeser_tanggal_lapor(): void
    {
        $this->actingAs($this->admin);
        $k = $this->kontrak();
        $isian = ['periode' => '2026-07', 'jumlah_pekerja' => 20, 'jam_kerja' => 4400, 'kecelakaan_ringan' => 1, 'hari_hilang' => 4, 'nyaris' => 2];

        $this->post(route('pjp.kontrak.kinerja.simpan', $k), ['periode' => '2026-06'] + $isian)->assertSessionHasErrors('periode');
        $this->post(route('pjp.kontrak.kinerja.simpan', $k), ['periode' => '2026-09'] + $isian)->assertSessionHasErrors('periode');
        $this->post(route('pjp.kontrak.kinerja.simpan', $k), ['jam_kerja' => 20 * 24 * 31 + 1] + $isian)->assertSessionHasErrors('jam_kerja');
        $this->post(route('pjp.kontrak.kinerja.simpan', $k), ['jumlah_pekerja' => 0] + $isian)->assertSessionHasErrors('jumlah_pekerja');
        $this->post(route('pjp.kontrak.kinerja.simpan', $k), ['kecelakaan_berat' => 1] + $isian)->assertSessionHasErrors('catatan');

        $this->post(route('pjp.kontrak.kinerja.simpan', $k), $isian)->assertSessionHasNoErrors();
        $r = PjpKontrakKinerja::query()->sole();
        $this->assertSame('2026-07-01', $r->periode->toDateString());
        $this->assertFalse($r->tepatWaktu(), 'Juli dilaporkan 20 Agustus, lewat batas 3 Agustus.');
        $pertama = $r->dilaporkan_pada->format('Y-m-d H:i');

        Carbon::setTestNow(Carbon::parse('2026-08-21 10:00:00', Waktu::zona()));
        $this->post(route('pjp.kontrak.kinerja.simpan', $k), ['jam_kerja' => 4500] + $isian)->assertSessionHasNoErrors();
        $r = PjpKontrakKinerja::query()->sole();
        $this->assertSame(4500.0, $r->jam_kerja);
        $this->assertSame($pertama, $r->dilaporkan_pada->format('Y-m-d H:i'), 'Perbaikan isi tidak mengubah tanggal lapor pertama.');

        // Laporan nol (pekerjaan berhenti sebulan) sah.
        $this->post(route('pjp.kontrak.kinerja.simpan', $k), ['periode' => '2026-08', 'jumlah_pekerja' => 0, 'jam_kerja' => 0])->assertSessionHasNoErrors();
        $this->assertSame(2, PjpKontrakKinerja::query()->count());
    }

    public function test_laporan_bulanan_ditolak_sebelum_pekerjaan_dimulai(): void
    {
        $this->actingAs($this->admin);
        $k = $this->kontrak(['status' => 'mobilisasi'], ['izin_mulai_pada' => null, 'mulai_kerja_pada' => null]);

        $this->post(route('pjp.kontrak.kinerja.simpan', $k), ['periode' => '2026-08', 'jumlah_pekerja' => 5, 'jam_kerja' => 100])
            ->assertSessionHasErrors('periode');
    }

    public function test_fr_sr_memakai_rumus_statistik_dan_beban_kematian(): void
    {
        $k = $this->kontrak();
        $baris = [
            $this->laporan($k, '2026-07-01', '2026-08-02 10:00', ['jam_kerja' => 100000, 'kecelakaan_ringan' => 1, 'hari_hilang' => 5]),
            $this->laporan($k, '2026-08-01', '2026-08-20 08:00', ['jam_kerja' => 100000, 'kecelakaan_mati' => 1, 'catatan' => 'Uji']),
        ];

        $m = CsmsPantau::metrik($baris);
        $this->assertSame(2, $m['kasus']);
        $this->assertSame(10.0, $m['fr']);
        $this->assertSame(30025.0, $m['sr'], '(5 + 6.000) ÷ 200.000 × 1.000.000.');
        $this->assertTrue($baris[0]->tepatWaktu(), 'Juli dilaporkan 2 Agustus, sebelum batas tanggal 3.');
    }

    public function test_bulan_kerja_tidak_bergeser_saat_pekerjaan_dilanjutkan(): void
    {
        // Mulai Juni, dihentikan dan dilanjutkan Agustus: izin_mulai_pada berganti, awal masa kerja tidak.
        $k = $this->kontrak([], ['mulai_kerja_pada' => $this->lokal('2026-06-10 08:00'), 'izin_mulai_pada' => $this->lokal('2026-08-05 08:00')]);

        $this->assertSame(['2026-06-01', '2026-07-01', '2026-08-01'], CsmsPantau::bulanKontrak($k));
        $this->assertSame(['2026-06-01', '2026-07-01'], CsmsPantau::bulanWajib($k), 'Agustus belum jatuh tempo.');
    }

    /* ═══════════ evaluasi akhir ═══════════ */

    private function nilaiEvaluasi(int $nilai, array $ubah = []): array
    {
        return $ubah + [
            'tanggal' => '2026-08-20', 'evaluator' => 'KTT Uji',
            'skor_kecelakaan' => $nilai, 'skor_inspeksi' => $nilai, 'skor_temuan' => $nilai, 'skor_pelaporan' => $nilai, 'skor_kepatuhan' => $nilai,
        ];
    }

    public function test_evaluasi_akhir_dan_rekomendasinya(): void
    {
        $ohse = User::factory()->create(['company_id' => $this->c->id, 'ohse_role' => 'ohse']);
        $k = $this->kontrak(['status' => 'selesai'], ['selesai_pada' => $this->lokal('2026-08-10 16:00')]);
        $jalan = $this->kontrak();

        $this->actingAs($ohse);
        $this->post(route('pjp.kontrak.evaluasi.simpan', $k), $this->nilaiEvaluasi(90, ['rekomendasi' => 'lanjut']))->assertForbidden();

        $this->actingAs($this->admin);
        $this->post(route('pjp.kontrak.evaluasi.simpan', $jalan), $this->nilaiEvaluasi(90, ['rekomendasi' => 'lanjut']))->assertSessionHasErrors('tanggal');
        // Kontrak ditutup 10 Agustus: evaluasi bertanggal sebelumnya ditolak.
        $this->post(route('pjp.kontrak.evaluasi.simpan', $k), $this->nilaiEvaluasi(90, ['rekomendasi' => 'lanjut', 'tanggal' => '2026-08-09']))
            ->assertSessionHasErrors('tanggal');
        $this->assertSame(0, PjpKontrakEvaluasi::query()->count());

        // 40×30% + 50×70% = 47: Kurang, "dapat dipakai lagi" tertutup.
        $kurang = $this->nilaiEvaluasi(50, ['skor_kecelakaan' => 40]);
        $this->assertSame(47.0, CsmsPantau::total(['kecelakaan' => 40, 'inspeksi' => 50, 'temuan' => 50, 'pelaporan' => 50, 'kepatuhan' => 50]));
        $this->post(route('pjp.kontrak.evaluasi.simpan', $k), $kurang + ['rekomendasi' => 'lanjut'])->assertSessionHasErrors('rekomendasi');
        $this->post(route('pjp.kontrak.evaluasi.simpan', $k), $kurang + ['rekomendasi' => 'bersyarat'])->assertSessionHasErrors('perbaikan');

        $this->post(route('pjp.kontrak.evaluasi.simpan', $k), $kurang + ['rekomendasi' => 'tidak', 'perbaikan' => 'Ganti pengawas lapangan.'])
            ->assertSessionHasNoErrors();
        $e = PjpKontrakEvaluasi::query()->sole();
        $this->assertSame(47.0, $e->total());
        $this->assertSame('kurang', $e->peringkat());
        $this->assertSame('perlu_tindak_lanjut', $this->pjp->fresh()->status, 'Tidak direkomendasikan: status PJP berubah.');

        // Diubah, bukan ditambah.
        $this->post(route('pjp.kontrak.evaluasi.simpan', $k), $this->nilaiEvaluasi(90, ['rekomendasi' => 'lanjut']))->assertSessionHasNoErrors();
        $this->assertSame(1, PjpKontrakEvaluasi::query()->count());
        $this->assertSame('sangat_baik', PjpKontrakEvaluasi::query()->sole()->peringkat());
    }

    public function test_kematian_menutup_rekomendasi_tanpa_syarat(): void
    {
        $this->actingAs($this->admin);
        $k = $this->kontrak(['status' => 'selesai'], ['selesai_pada' => $this->lokal('2026-08-10 16:00')]);
        $this->laporan($k, '2026-07-01', '2026-08-02 10:00', ['kecelakaan_mati' => 1, 'catatan' => 'Uji']);

        $this->post(route('pjp.kontrak.evaluasi.simpan', $k), $this->nilaiEvaluasi(100, ['rekomendasi' => 'lanjut']))->assertSessionHasErrors('rekomendasi');
        $this->post(route('pjp.kontrak.evaluasi.simpan', $k), $this->nilaiEvaluasi(100, ['rekomendasi' => 'bersyarat', 'perbaikan' => 'Audit SMKP ulang.']))
            ->assertSessionHasNoErrors();
        $this->assertSame('aktif', $this->pjp->fresh()->status, 'Bersyarat tidak mengubah status PJP.');
    }

    public function test_usulan_evaluasi_dihitung_dari_data_kontrak(): void
    {
        $k = $this->kontrak(['status' => 'selesai'], [
            'mulai_kerja_pada' => $this->lokal('2026-05-10 08:00'), 'izin_mulai_pada' => $this->lokal('2026-05-10 08:00'),
            'selesai_pada' => $this->lokal('2026-07-25 16:00'),
        ]);

        // Mei tepat waktu dengan satu kecelakaan ringan, Juni terlambat, Juli tidak dilaporkan.
        $this->laporan($k, '2026-05-01', '2026-06-02 10:00', ['kecelakaan_ringan' => 1]);
        $this->laporan($k, '2026-06-01', '2026-07-05 10:00');

        $i1 = $this->inspeksi($k, '2026-05-20 09:00', $this->jawaban(['kerapian' => 'temuan']));
        $i2 = $this->inspeksi($k, '2026-06-10 09:00', $this->jawaban(['apd' => 'temuan']));
        $this->inspeksi($k, '2026-07-10 09:00', $this->jawaban());
        $this->tindak($i1, '2026-05-27', 'selesai', '2026-05-25');
        $this->tindak($i2, '2026-06-11', 'berjalan', null, 'tinggi');

        $u = CsmsPantau::usulan($k->fresh());
        $this->assertSame(85, $u['kecelakaan']['nilai']);
        $this->assertSame(95, $u['inspeksi']['nilai'], 'Rata-rata 92, 92, dan 100.');
        $this->assertSame(50, $u['temuan']['nilai'], 'Satu tepat, satu terbuka lewat tenggat.');
        $this->assertSame(33, $u['pelaporan']['nilai'], 'Satu dari tiga bulan tepat waktu.');
        $this->assertSame(90, $u['kepatuhan']['nilai'], 'Satu temuan kritis tanpa penghentian.');
    }

    /* ═══════════ peringatan ═══════════ */

    public function test_peringatan_pemantauan(): void
    {
        $this->actingAs($this->admin);

        // Risiko tinggi: inspeksi terakhir 1 Agustus, batas 15 Agustus; Juli belum dilaporkan.
        $k1 = $this->kontrak(['nomor' => 'K-1', 'tingkat_risiko' => 'tinggi']);
        $this->inspeksi($k1, '2026-08-01 09:00', $this->jawaban());

        // Kecelakaan berat bulan lalu dan temuan kritis yang lewat tenggat.
        $k2 = $this->kontrak(['nomor' => 'K-2'], ['mulai_kerja_pada' => $this->lokal('2026-06-01 08:00'), 'izin_mulai_pada' => $this->lokal('2026-06-01 08:00')]);
        $this->laporan($k2, '2026-06-01', '2026-07-02 10:00');
        $this->laporan($k2, '2026-07-01', '2026-08-02 10:00', ['kecelakaan_berat' => 1, 'hari_hilang' => 25, 'catatan' => 'Tangan operator terjepit.']);
        $this->tindak($this->inspeksi($k2, '2026-08-10 09:00', $this->jawaban(['apd' => 'temuan'])), '2026-08-11', 'rencana', null, 'tinggi');

        // PJP yang tidak direkomendasikan dipakai lagi.
        $lain = Pjp::factory()->create(['company_id' => $this->c->id, 'nama_perusahaan' => 'PT Tidak Direkomendasikan']);
        $lama = $this->kontrak(['nomor' => 'K-LAMA', 'status' => 'selesai'], [], $lain);
        PjpKontrakEvaluasi::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'pjp_kontrak_id' => $lama->id, 'tanggal' => '2026-07-30', 'evaluator' => 'KTT',
            'skor_kecelakaan' => 20, 'skor_inspeksi' => 40, 'skor_temuan' => 30, 'skor_pelaporan' => 50, 'skor_kepatuhan' => 0,
            'rekomendasi' => 'tidak', 'perbaikan' => 'Ganti seluruh pengawas.',
        ]);
        $baru = $this->kontrak(['nomor' => 'K-BARU', 'status' => 'rencana', 'mulai' => $this->lokal('2026-09-15')], ['izin_mulai_pada' => null, 'mulai_kerja_pada' => null], $lain);

        // Selesai tanpa evaluasi.
        $tanpa = $this->kontrak(['nomor' => 'K-SELESAI', 'status' => 'selesai'], ['selesai_pada' => $this->lokal('2026-08-15 16:00')]);

        $kode = collect(PeringatanCsms::susun())->keyBy('kode');

        $this->assertSame('sedang', $kode['csms-inspeksi-'.$k1->id]['level']);
        $this->assertStringContainsString('5 hari', $kode['csms-inspeksi-'.$k1->id]['judul']);
        $this->assertSame('sedang', $kode['csms-kinerja-'.$k1->id]['level']);
        $this->assertStringContainsString('Juli 2026', $kode['csms-kinerja-'.$k1->id]['ket']);

        $this->assertSame('tinggi', $kode['csms-celaka-'.$k2->id.'-202607']['level']);
        $this->assertSame('tinggi', $kode['csms-temuan-'.$k2->id]['level']);
        $this->assertArrayNotHasKey('csms-kinerja-'.$k2->id, $kode->all());
        $this->assertArrayNotHasKey('csms-inspeksi-'.$k2->id, $kode->all());

        $this->assertSame('tinggi', $kode['csms-rekomendasi-'.$baru->id]['level']);
        $this->assertStringContainsString('Ganti seluruh pengawas', $kode['csms-rekomendasi-'.$baru->id]['ket']);

        $this->assertSame('sedang', $kode['csms-evaluasi-'.$tanpa->id]['level']);
        $this->assertArrayNotHasKey('csms-evaluasi-'.$lama->id, $kode->all());
    }

    /* ═══════════ halaman ═══════════ */

    public function test_halaman_pemantauan_dan_dasbor(): void
    {
        $this->actingAs($this->admin);
        $k = $this->kontrak(['nomor' => 'K-HAL']);
        $this->laporan($k, '2026-07-01', '2026-08-02 10:00', ['jam_kerja' => 5000, 'kecelakaan_ringan' => 1]);
        $i = $this->inspeksi($k, '2026-08-18 09:00', $this->jawaban(['kerapian' => 'temuan']));
        $this->tindak($i, '2026-08-25');
        $selesai = $this->kontrak(['nomor' => 'K-SLS', 'status' => 'selesai'], ['selesai_pada' => $this->lokal('2026-08-15 16:00')]);

        $this->get(route('pjp.kontrak.inspeksi', $k))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Pjp/KontrakInspeksi')
            ->where('ringkas.jumlah', 1)
            ->where('ringkas.temuanTerbuka', 1)
            ->where('kontrak.bolehHenti', true)
            ->where('kontrak.berikut', '17-09-2026')
            ->has('butir', count(CsmsPantau::BUTIR))
            ->has('tindak', 1));

        $this->get(route('pjp.kontrak.kinerja', $k))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Pjp/KontrakKinerja')
            ->has('bulan', 2)
            ->where('bulan.0.nilai', '2026-08')
            ->where('bulan.1.ada', true)
            ->where('bulan.1.tepat', true)
            ->where('kumulatif.kasus', 1));

        $this->get(route('pjp.kontrak.evaluasi', $selesai))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Pjp/KontrakEvaluasi')
            ->where('bolehIsi', true)
            ->where('evaluasi', null)
            ->has('usulan.kecelakaan'));

        $this->get(route('pjp.kontrak.detail', $k))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Pjp/KontrakDetail')
            ->where('pantau.inspeksi', 1)
            ->where('pantau.temuanTerbuka', 1)
            ->where('pantau.laporanKurang', 0));

        $this->get(route('pjp.kinerja'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Pjp/Kinerja')
            ->where('tahun', 2026)
            ->where('ringkas.jam', 5000)
            ->where('ringkas.kasus', 1)
            ->where('ringkas.inspeksi', 1)
            ->where('ringkas.laporanTepat', 1)
            ->has('pantau', 2)
            ->has('perPjp', 1)
            ->has('tren.label', 8));

        // Tahun yang tidak ada datanya kembali ke tahun berjalan.
        $this->get(route('pjp.kinerja', ['tahun' => 1999]))->assertOk()->assertInertia(fn (Assert $p) => $p->where('tahun', 2026));
    }

    public function test_kontrak_perusahaan_lain_tidak_terjangkau(): void
    {
        $lain = Company::create(['name' => 'PT Lain Pantau']);
        $pjpLain = Pjp::factory()->create(['company_id' => $lain->id]);
        $kLain = $this->kontrak(['nomor' => 'LAIN-1'], [], $pjpLain);

        $u = User::factory()->create(['company_id' => $this->c->id, 'ohse_role' => 'ohse']);
        $this->actingAs($u);

        $this->get(route('pjp.kontrak.inspeksi', $kLain))->assertNotFound();
        $this->get(route('pjp.kontrak.kinerja', $kLain))->assertNotFound();
        $this->get(route('pjp.kontrak.evaluasi', $kLain))->assertNotFound();
        $this->post(route('pjp.kontrak.inspeksi.simpan', $kLain), [
            'waktu' => '2026-08-20T08:30', 'pemeriksa' => 'X', 'jawaban' => $this->jawaban(),
        ])->assertNotFound();
        $this->get(route('pjp.kinerja'))->assertInertia(fn (Assert $p) => $p->where('ringkas.inspeksi', 0)->has('pantau', 0));
    }
}
