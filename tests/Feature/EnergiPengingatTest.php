<?php

namespace Tests\Feature;

use App\Models\{Company, User};
use App\Models\Energi\Laporan;
use App\Notifications\PemberitahuanMiners;
use App\Support\Energi\{Kewajiban, PaketFaktor};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Artisan, Notification};
use Tests\TestCase;

/**
 * Pengingat kewajiban energi & GRK: kapan sebuah kewajiban dianggap tuntas
 * dan seberapa sering yang belum tuntas diingatkan.
 *
 * Kasus yang melahirkan berkas ini: inventarisasi GRK sudah disampaikan lalu
 * direvisi. Versi lama berstatus `diganti` dan dilewati, versi baru belum
 * dicatat penyampaiannya, sehingga kewajiban kembali "terlambat" dan
 * surelnya datang setiap pagi tanpa henti.
 */
class EnergiPengingatTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;

    protected function setUp(): void
    {
        parent::setUp();

        PaketFaktor::pasang();
        $this->c = Company::create(['name' => 'PT Tambang Uji', 'doc_no_prefix' => 'TU']);
        Carbon::setTestNow('2026-12-08 07:10:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function laporan(array $lain = []): Laporan
    {
        return Laporan::withoutGlobalScopes()->create($lain + [
            'company_id' => $this->c->id, 'templat' => 'GRK_PU', 'tahun' => 2025, 'versi' => 1, 'status' => 'terbit',
            'periode_mulai' => '2025-01-01', 'periode_sampai' => '2025-12-31', 'judul' => 'Inventarisasi GRK 2025', 'snapshot' => [],
        ]);
    }

    /** Baris kalender inventarisasi GRK 2025 perusahaan uji (tenggat 31 Maret 2026). */
    private function grk(): array
    {
        return collect(Kewajiban::daftar($this->c->id))->firstWhere('kode', 'GRK_PU');
    }

    private function manajer(): User
    {
        return User::factory()->create(['company_id' => $this->c->id, 'energi_role' => 'manajer_energi', 'active' => true, 'email_verified_at' => now()]);
    }

    /** Hanya surel tentang GRK yang diperiksa; kewajiban lain tidak berlaku bagi perusahaan uji. */
    private function suratGrk(User $u): \Illuminate\Support\Collection
    {
        return Notification::sent($u, PemberitahuanMiners::class)->filter(fn ($n) => str_contains($n->judul, 'GRK'));
    }

    /* ═══════════ kapan kewajiban dianggap tuntas ═══════════ */

    public function test_penyampaian_pada_versi_lama_tetap_menutup_kewajiban_setelah_revisi(): void
    {
        $v1 = $this->laporan(['status' => 'diganti', 'disampaikan_pada' => '2026-03-20', 'bukti_penyampaian' => 'SRN-2026-0042']);
        $v2 = $this->laporan(['versi' => 2, 'status' => 'terbit', 'pengganti_id' => $v1->id]);

        $k = $this->grk();

        $this->assertSame('selesai', $k['status'], 'Revisi sesudah penyampaian tidak boleh membuka tenggat baru.');
        $this->assertSame($v2->id, $k['laporan_id'], 'Tautan menuju versi terbaru, tempat penyampaian ulang dicatat.');
        $this->assertStringContainsString('(v1)', $k['keterangan']);
        $this->assertStringContainsString('Revisi v2 sudah terbit', $k['keterangan']);
        $this->assertStringContainsString('penyampaian ke regulator belum dicatat', $k['keterangan']);
        $this->assertSame([], array_column(Kewajiban::perluDiingatkan([$k]), 'kode'));
    }

    public function test_laporan_perlu_revisi_yang_sudah_disampaikan_tetap_patuh(): void
    {
        $v1 = $this->laporan(['status' => 'perlu_revisi', 'disampaikan_pada' => '2026-03-20', 'bukti_penyampaian' => 'SRN-2026-0042']);

        $k = $this->grk();

        $this->assertSame('selesai', $k['status']);
        $this->assertSame($v1->id, $k['laporan_id']);
        $this->assertStringContainsString('perlu direvisi', $k['keterangan']);
    }

    public function test_laporan_terbit_dan_disampaikan_patuh_tanpa_keterangan(): void
    {
        $this->laporan(['disampaikan_pada' => '2026-03-20', 'bukti_penyampaian' => 'SRN-2026-0042']);

        $k = $this->grk();

        $this->assertSame('selesai', $k['status']);
        $this->assertNull($k['keterangan']);
    }

    public function test_terbit_tetapi_belum_disampaikan_tetap_terlambat_dan_menyebut_langkah_yang_kurang(): void
    {
        $v1 = $this->laporan();

        $k = $this->grk();

        $this->assertSame('terlambat', $k['status']);
        $this->assertSame($v1->id, $k['laporan_id']);
        $this->assertStringContainsString('v1 sudah terbit', $k['keterangan']);
        $this->assertStringContainsString('Catat penyampaian', $k['keterangan']);
    }

    public function test_versi_diganti_yang_tidak_pernah_disampaikan_tidak_dihitung_sebagai_berjalan(): void
    {
        $v1 = $this->laporan(['status' => 'diganti']);
        $v2 = $this->laporan(['versi' => 2, 'status' => 'diajukan', 'pengganti_id' => $v1->id]);

        $k = $this->grk();

        $this->assertSame('terlambat', $k['status']);
        $this->assertSame($v2->id, $k['laporan_id']);
        $this->assertStringContainsString('v2 menunggu persetujuan', $k['keterangan']);
    }

    public function test_belum_ada_laporan_ditulis_apa_adanya(): void
    {
        $this->assertSame('terlambat', $this->grk()['status']);
        $this->assertSame('Laporan belum disusun.', $this->grk()['keterangan']);

        Carbon::setTestNow('2026-02-01 07:10:00');
        $this->assertSame('belum', $this->grk()['status']);
    }

    /* ═══════════ seberapa sering diingatkan ═══════════ */

    public function test_jadwal_pengingat_sebelum_dan_sesudah_tenggat(): void
    {
        foreach ([60, 30, 7, 1, -1, -7, -14, -21, -28, -30, -60, -90, -240] as $sisa) {
            $this->assertTrue(Kewajiban::hariIngat($sisa), "Hari {$sisa} seharusnya diingatkan.");
        }

        foreach ([61, 59, 45, 14, 2, 0, -2, -3, -6, -8, -13, -27, -29, -31, -35, -45, -59, -61] as $sisa) {
            $this->assertFalse(Kewajiban::hariIngat($sisa), "Hari {$sisa} tidak boleh diingatkan.");
        }
    }

    public function test_dalam_sebulan_sesudah_tenggat_hanya_enam_surel_bukan_tiga_puluh(): void
    {
        $hari = array_filter(range(-1, -30), fn ($s) => Kewajiban::hariIngat($s));

        $this->assertCount(6, $hari); // H+1, +7, +14, +21, +28, +30
    }

    /* ═══════════ hari dan tahun menurut waktu tambang ═══════════ */

    public function test_hitungan_hari_memakai_tanggal_wita_saat_perintah_berjalan_pagi(): void
    {
        // energi:pengingat berjalan 07.10 WITA = 23.10 UTC hari sebelumnya.
        // Pagi 8 Desember 2026 di tambang, GRK 2025 sudah terlambat 252 hari, bukan 251.
        Carbon::setTestNow('2026-12-07 23:10:00');
        $this->assertSame(-252, $this->grk()['sisa_hari']);

        // H+270 jatuh pada 26 Desember WITA, yaitu pukul 23.10 UTC tanggal 25.
        Carbon::setTestNow('2026-12-25 23:10:00');
        $k = $this->grk();
        $this->assertSame(-270, $k['sisa_hari']);
        $this->assertSame(['GRK_PU'], array_column(Kewajiban::perluDiingatkan([$k]), 'kode'));
    }

    public function test_pagi_satu_januari_wita_sudah_membaca_tahun_baru(): void
    {
        $this->laporan(['disampaikan_pada' => '2026-03-20', 'bukti_penyampaian' => 'SRN-2026-0042']);

        Carbon::setTestNow('2026-12-31 23:10:00'); // 1 Januari 2027, 07.10 WITA
        $k = $this->grk();

        $this->assertSame(2026, $k['tahun_lapor']);
        $this->assertSame('2027-03-31', $k['tenggat']);
    }

    public function test_grk_tahun_lalu_yang_belum_disampaikan_tidak_hilang_saat_tahun_berganti(): void
    {
        Carbon::setTestNow('2027-01-05 01:00:00');
        $k = $this->grk();

        $this->assertSame('Inventarisasi emisi GRK 2025', $k['judul']);
        $this->assertSame(2025, $k['tahun_lapor']);
        $this->assertSame('2026-03-31', $k['tenggat']);
        $this->assertSame('terlambat', $k['status']);
        $this->assertStringContainsString('Inventarisasi 2026 menyusul, tenggat 31 Maret 2027.', $k['keterangan']);

        // Begitu GRK 2025 disampaikan, baris berpindah ke inventarisasi 2026.
        $this->laporan(['disampaikan_pada' => '2027-01-04', 'bukti_penyampaian' => 'SRN-2027-0001']);
        $k = $this->grk();

        $this->assertSame(2026, $k['tahun_lapor']);
        $this->assertSame('2027-03-31', $k['tenggat']);
        $this->assertSame('belum', $k['status']);
    }

    public function test_tahun_sebelum_perusahaan_terdaftar_tidak_ditagih(): void
    {
        // Perusahaan terdaftar 2028: kalender 2029 tidak menagih GRK 2025 atau 2026.
        $baru = Company::create(['name' => 'PT Tambang Baru', 'doc_no_prefix' => 'TB']);
        $baru->forceFill(['created_at' => '2028-02-01 00:00:00'])->saveQuietly();

        Carbon::setTestNow('2029-01-10 01:00:00');
        $k = collect(Kewajiban::daftar($baru->id))->firstWhere('kode', 'GRK_PU');

        $this->assertSame(2027, $k['tahun_lapor']);
    }

    /* ═══════════ perintah energi:pengingat ═══════════ */

    public function test_perintah_diam_untuk_kewajiban_yang_sudah_tuntas_walau_laporannya_direvisi(): void
    {
        config(['mail.default' => 'smtp']);
        Notification::fake();
        $u = $this->manajer();

        $v1 = $this->laporan(['status' => 'diganti', 'disampaikan_pada' => '2026-03-20', 'bukti_penyampaian' => 'SRN-2026-0042']);
        $this->laporan(['versi' => 2, 'status' => 'terbit', 'pengganti_id' => $v1->id]);

        // H+7 dan H+30: hari yang dulu maupun kini jatuh pada jadwal pengingat.
        foreach (['2026-04-07', '2026-04-30', '2026-12-08'] as $tgl) {
            Carbon::setTestNow($tgl.' 07:10:00');
            Artisan::call('energi:pengingat');
        }

        $this->assertCount(0, $this->suratGrk($u), 'Kewajiban yang sudah disampaikan tidak boleh diingatkan lagi.');
    }

    public function test_perintah_mengirim_hanya_pada_jadwalnya_dan_menyebut_apa_yang_belum_ada(): void
    {
        config(['mail.default' => 'smtp']);
        Notification::fake();
        $u = $this->manajer();
        $this->laporan(); // terbit, penyampaian belum dicatat

        $dikirim = [];
        foreach (range(1, 31) as $hari) {
            $tgl = Carbon::create(2026, 3, 31)->addDays($hari);
            Carbon::setTestNow($tgl->toDateString().' 07:10:00');
            $sebelum = $this->suratGrk($u)->count();
            Artisan::call('energi:pengingat');
            if ($this->suratGrk($u)->count() > $sebelum) $dikirim[] = $hari;
        }

        $this->assertSame([1, 7, 14, 21, 28, 30], $dikirim);

        $surat = $this->suratGrk($u)->last();
        $this->assertSame('Pengingat kewajiban energi: Inventarisasi emisi GRK 2025', $surat->judul);
        $isi = implode(' ', $surat->baris);
        $this->assertStringContainsString('penyampaian ke regulator belum dicatat', $isi);
        $this->assertStringContainsString('mingguan sampai 28 hari', $isi);
    }

    public function test_pengingat_sebelum_tenggat_tidak_memuat_kalimat_tentang_keterlambatan(): void
    {
        config(['mail.default' => 'smtp']);
        Notification::fake();
        $u = $this->manajer();

        Carbon::setTestNow('2026-03-24 07:10:00'); // H-7, belum ada laporan
        Artisan::call('energi:pengingat');

        $surat = $this->suratGrk($u)->first();
        $this->assertNotNull($surat);
        $isi = implode(' ', $surat->baris);
        $this->assertStringContainsString('Laporan belum disusun.', $isi);
        $this->assertStringNotContainsString('mingguan', $isi);
    }
}
