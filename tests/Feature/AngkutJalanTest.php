<?php

namespace Tests\Feature;

use App\Models\{AngkutAlat, AngkutJalan, AngkutJalanInspeksi, AngkutJalanStatus, Company, TindakLanjut, User};
use App\Support\{JalanTambang, PeringatanJalan, Waktu};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Angkutan tahap B (Update 77): jalan tambang, syarat geometri
 * Kepmen ESDM 1827 K/30/MEM/2018, status jalan, dan inspeksi jalan.
 */
class AngkutJalanTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;
    private User $pengawas;
    private AngkutAlat $truk;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-08-31 08:00:00', Waktu::zona()));

        $this->company = Company::create(['name' => 'Tambang Uji']);
        $this->pengawas = User::factory()->create(['company_id' => $this->company->id]);
        $this->truk = AngkutAlat::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'kode' => 'DT-U1', 'nama' => 'Truk uji', 'kelas' => 'truk',
            'kapasitas_ton' => 91, 'aktif' => true, 'lebar_m' => 6.9, 'diameter_roda_m' => 2.7, 'lebar_roda_m' => 0.8,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function ruas(array $ubah = [])
    {
        return $this->actingAs($this->pengawas)->post(route('angkutan.jalan.simpan'), array_merge([
            'kode' => 'HR-01', 'nama' => 'Jalan angkut uji', 'jenis' => 'angkut', 'arah' => 'dua', 'angkut_alat_id' => $this->truk->id,
            'panjang_m' => 3000, 'lebar_m' => 25, 'grade_persen' => 8, 'cross_slope_persen' => 2.5, 'tinggi_tanggul_m' => 2.1,
        ], $ubah));
    }

    private function inspeksi(AngkutJalan $j, array $ubah = [], array $jawaban = [])
    {
        return $this->actingAs($this->pengawas)->post(route('angkutan.jalan.inspeksi.simpan'), array_merge([
            'angkut_jalan_id' => $j->id, 'waktu' => '2026-08-31 06:30', 'pemeriksa' => 'Pengawas Jalan Uji', 'cuaca' => 'Cerah',
            'jawaban' => array_merge(array_fill_keys(array_keys(JalanTambang::BUTIR), 'baik'), $jawaban), 'status' => 'buka',
        ], $ubah));
    }

    /* ═══════════ syarat geometri ═══════════ */

    public function test_syarat_geometri_mengikuti_unit_terbesar(): void
    {
        $hasil = fn (array $isi, ?AngkutAlat $unit = null) => collect(JalanTambang::geometri(new AngkutJalan($isi + ['arah' => 'dua']), $unit ?? $this->truk))
            ->pluck('hasil', 'kode')->all();

        // Dua arah: 3,5 × 6,9 = 24,15 m. Tanggul: 3/4 × 2,7 = 2,03 m.
        $this->assertSame(['lebar' => 'memenuhi', 'tanggul' => 'memenuhi', 'grade' => 'memenuhi', 'cross-slope' => 'memenuhi'],
            $hasil(['lebar_m' => 25, 'tinggi_tanggul_m' => 2.1, 'grade_persen' => 8, 'cross_slope_persen' => 2.5]));
        $this->assertSame(['lebar' => 'kurang', 'tanggul' => 'kurang', 'grade' => 'kurang', 'cross-slope' => 'kurang'],
            $hasil(['lebar_m' => 24, 'tinggi_tanggul_m' => 2.0, 'grade_persen' => 13, 'cross_slope_persen' => 1.5]));

        // Satu arah cukup 2 × lebar unit (13,8 m); box cut tanpa tanggul;
        // grade di atas 12% dengan kajian teknis; angka kosong belum terukur.
        $this->assertSame(['lebar' => 'memenuhi', 'tanggul' => 'tidak-berlaku', 'grade' => 'kajian', 'cross-slope' => 'belum-terukur'],
            $hasil(['arah' => 'satu', 'lebar_m' => 14, 'box_cut' => true, 'grade_persen' => 13, 'kajian_grade' => true]));

        // Separator: tinggi 1/2 roda (1,35 m) dan lebar atas selebar roda (0,8 m); sudut pertigaan ≥ 70°.
        $simpang = fn (float $tinggi, float $lebar, float $sudut) => array_intersect_key($hasil([
            'ada_simpang' => true, 'tinggi_separator_m' => $tinggi, 'lebar_separator_m' => $lebar, 'sudut_simpang_derajat' => $sudut,
        ]), ['separator' => 0, 'sudut' => 0]);
        $this->assertSame(['separator' => 'memenuhi', 'sudut' => 'memenuhi'], $simpang(1.4, 0.9, 75));
        $this->assertSame(['separator' => 'kurang', 'sudut' => 'kurang'], $simpang(1.3, 0.9, 65));
        $this->assertSame('kurang', $simpang(1.4, 0.7, 75)['separator']);
        $this->assertArrayNotHasKey('separator', $hasil(['lebar_m' => 25]));

        // Unit tanpa ukuran: lebar dan tanggul tidak boleh dinyatakan lulus.
        $tanpaUkur = $hasil(['lebar_m' => 25, 'tinggi_tanggul_m' => 2.1], new AngkutAlat(['kode' => 'X']));
        $this->assertSame('belum-terukur', $tanpaUkur['lebar']);
        $this->assertSame('belum-terukur', $tanpaUkur['tanggul']);

        $ringkas = JalanTambang::ringkas(JalanTambang::geometri(new AngkutJalan(['arah' => 'dua', 'lebar_m' => 24, 'grade_persen' => 8]), $this->truk));
        $this->assertSame(['terukur' => 2, 'memenuhi' => 1, 'kurang' => 1, 'persen' => 50], $ringkas);
    }

    /* ═══════════ register dan status ═══════════ */

    public function test_daftarkan_ruas_mencatat_status_buka(): void
    {
        $this->ruas()->assertSessionHasNoErrors();
        $j = AngkutJalan::firstOrFail();

        $this->assertSame('buka', $j->status);
        $this->assertNotNull($j->status_sejak);
        $this->assertSame(['buka'], AngkutJalanStatus::where('angkut_jalan_id', $j->id)->pluck('status')->all());

        $this->ruas(['nama' => 'Kembar'])->assertSessionHasErrors('kode');
        $this->assertSame(1, AngkutJalan::count());
    }

    public function test_ubah_status_wajib_alasan_dan_tercatat(): void
    {
        $this->ruas()->assertSessionHasNoErrors();
        $j = AngkutJalan::firstOrFail();

        $this->actingAs($this->pengawas)->post(route('angkutan.jalan.status', $j), ['status' => 'tutup'])->assertSessionHasErrors('alasan');
        $this->actingAs($this->pengawas)->post(route('angkutan.jalan.status', $j), ['status' => 'buka', 'alasan' => 'Tetap'])->assertSessionHasErrors('status');

        $this->actingAs($this->pengawas)->post(route('angkutan.jalan.status', $j), ['status' => 'tutup', 'alasan' => 'Hujan lebat'])->assertSessionHasNoErrors();
        $j->refresh();
        $this->assertSame('tutup', $j->status);
        $this->assertSame('Hujan lebat', $j->status_alasan);
        $this->assertSame(['buka', 'tutup'], AngkutJalanStatus::where('angkut_jalan_id', $j->id)->orderBy('id')->pluck('status')->all());
        $this->assertSame($this->pengawas->name, AngkutJalanStatus::latest('id')->first()->oleh);
    }

    /* ═══════════ inspeksi ═══════════ */

    public function test_inspeksi_ditolak_bila_tidak_lengkap_atau_kritis_tetap_buka(): void
    {
        $this->ruas()->assertSessionHasNoErrors();
        $j = AngkutJalan::firstOrFail();

        $sebagian = array_slice(array_fill_keys(array_keys(JalanTambang::BUTIR), 'baik'), 0, 5, true);
        $this->actingAs($this->pengawas)->post(route('angkutan.jalan.inspeksi.simpan'), [
            'angkut_jalan_id' => $j->id, 'waktu' => '2026-08-31 06:30', 'pemeriksa' => 'Uji', 'jawaban' => $sebagian, 'status' => 'buka',
        ])->assertSessionHasErrors('jawaban');

        $this->inspeksi($j, [], ['rambu' => 'temuan'])->assertSessionHasErrors('temuan');
        $this->inspeksi($j, ['temuan' => 'KM 1 licin'], ['licin' => 'temuan'])->assertSessionHasErrors('status');
        $this->inspeksi($j, ['waktu' => '2026-08-31 09:30'])->assertSessionHasErrors('waktu');

        $this->assertSame(0, AngkutJalanInspeksi::count());
    }

    public function test_inspeksi_kritis_menutup_jalan_dan_membuat_tindak_lanjut(): void
    {
        $this->ruas()->assertSessionHasNoErrors();
        $j = AngkutJalan::firstOrFail();

        $this->inspeksi($j, ['status' => 'tutup', 'temuan' => 'Tanggul KM 0+380 tergerus.', 'tinggi_tanggul_m' => 1.5], ['tanggul' => 'temuan'])
            ->assertSessionHasNoErrors();

        $i = AngkutJalanInspeksi::firstOrFail();
        // Jam isian disimpan sebagai jam dinding setempat.
        $this->assertSame('2026-08-31 06:30:00', $i->getRawOriginal('waktu'));
        $this->assertSame(90, $i->skor);

        $j->refresh();
        $this->assertSame('tutup', $j->status);
        $this->assertEqualsWithDelta(1.5, $j->tinggi_tanggul_m, 0.001);
        $this->assertSame('Inspeksi menemukan tanggul rusak atau kurang tinggi.', $j->status_alasan);
        $this->assertSame($i->id, AngkutJalanStatus::where('status', 'tutup')->firstOrFail()->angkut_jalan_inspeksi_id);

        $t = TindakLanjut::where('kode_pemicu', 'inspeksi-jalan-'.$i->id)->firstOrFail();
        $this->assertSame('tinggi', $t->prioritas);
        $this->assertStringContainsString('tanggul rusak', $t->judul);

        // Geometri kini kurang: tanggul 1,5 m di bawah 2,03 m.
        $this->assertSame('kurang', collect($j->fresh()->geometri())->firstWhere('kode', 'tanggul')['hasil']);
    }

    public function test_jalan_dibuka_kembali_hanya_sesudah_inspeksi_ulang(): void
    {
        $this->ruas()->assertSessionHasNoErrors();
        $j = AngkutJalan::firstOrFail();
        $this->inspeksi($j, ['status' => 'terbatas', 'temuan' => 'Licin sesudah hujan.', 'cuaca' => 'Sesudah hujan'], ['licin' => 'temuan'])
            ->assertSessionHasNoErrors();
        $this->assertSame('terbatas', $j->fresh()->status);

        $this->actingAs($this->pengawas)->post(route('angkutan.jalan.status', $j), ['status' => 'buka', 'alasan' => 'Sudah kering'])
            ->assertSessionHasErrors('status');
        $this->assertSame('terbatas', $j->fresh()->status);

        $this->inspeksi($j, ['waktu' => '2026-08-31 07:45'])->assertSessionHasNoErrors();
        $this->assertSame('buka', $j->fresh()->status);
        $this->assertSame(['buka', 'terbatas', 'buka'], AngkutJalanStatus::where('angkut_jalan_id', $j->id)->orderBy('id')->pluck('status')->all());
    }

    public function test_inspeksi_lama_tidak_menimpa_keadaan_kini(): void
    {
        $this->ruas()->assertSessionHasNoErrors();
        $j = AngkutJalan::firstOrFail();
        $this->inspeksi($j, ['waktu' => '2026-08-31 07:00', 'lebar_m' => 25.5])->assertSessionHasNoErrors();

        // Inspeksi kemarin yang baru dicatat sekarang.
        $this->inspeksi($j, ['waktu' => '2026-08-30 18:00', 'status' => 'tutup', 'temuan' => 'Debu tebal.', 'lebar_m' => 20], ['debu' => 'temuan'])
            ->assertSessionHasNoErrors();

        $j->refresh();
        $this->assertSame('buka', $j->status);
        $this->assertEqualsWithDelta(25.5, $j->lebar_m, 0.001);
        $this->assertSame(2, AngkutJalanInspeksi::count());
    }

    /* ═══════════ peringatan dan halaman ═══════════ */

    public function test_peringatan_geometri_inspeksi_dan_acuan(): void
    {
        $this->ruas(['lebar_m' => 24])->assertSessionHasNoErrors();
        $this->ruas(['kode' => 'AK-01', 'nama' => 'Akses tanpa acuan', 'jenis' => 'akses', 'arah' => 'satu', 'angkut_alat_id' => null])
            ->assertSessionHasNoErrors();
        [$hr, $ak] = [AngkutJalan::where('kode', 'HR-01')->firstOrFail(), AngkutJalan::where('kode', 'AK-01')->firstOrFail()];

        $this->actingAs($this->pengawas);
        $kode = collect(PeringatanJalan::susun())->pluck('level', 'kode');
        $this->assertSame('tinggi', $kode['jalan-geometri-'.$hr->id]);
        $this->assertSame('sedang', $kode['jalan-inspeksi-'.$hr->id]);
        $this->assertSame('sedang', $kode['jalan-acuan-'.$ak->id]);
        $this->assertFalse($kode->has('jalan-acuan-'.$hr->id));

        // Sesudah diinspeksi, peringatan inspeksi hilang; status terbatas muncul.
        $this->inspeksi($hr, ['status' => 'terbatas', 'temuan' => 'Licin.'], ['licin' => 'temuan'])->assertSessionHasNoErrors();
        $kode = collect(PeringatanJalan::susun())->pluck('level', 'kode');
        $this->assertFalse($kode->has('jalan-inspeksi-'.$hr->id));
        $this->assertTrue($kode->keys()->contains(fn ($k) => str_starts_with($k, 'jalan-status-'.$hr->id.'-')));

        $this->get(route('angkutan.index'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('alerts', fn ($a) => collect($a)->contains(fn ($x) => $x['kode'] === 'jalan-geometri-'.$hr->id && $x['level'] === 'tinggi'))
            ->where('tautan.jalan', route('angkutan.jalan')));
    }

    public function test_halaman_jalan_dan_inspeksi(): void
    {
        $this->ruas()->assertSessionHasNoErrors();
        $j = AngkutJalan::firstOrFail();
        $this->inspeksi($j, ['temuan' => 'Rambu roboh.'], ['rambu' => 'temuan'])->assertSessionHasNoErrors();

        $this->get(route('angkutan.jalan'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Angkutan/Jalan')
            ->has('jalan', 1)
            ->where('jalan.0.kode', 'HR-01')
            ->where('jalan.0.ringkas.kurang', 0)
            ->where('jalan.0.terlambat', false)
            ->where('ringkas.aktif', 1)
            ->where('ringkas.buka', 1)
            ->has('riwayat', 1));

        $this->get(route('angkutan.jalan.inspeksi'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Angkutan/JalanInspeksi')
            ->has('butir', count(JalanTambang::BUTIR))
            ->has('inspeksi', 1)
            ->where('inspeksi.0.butirTemuan', ['rambu hilang atau tak terbaca'])
            ->where('butirSering.0.n', 1));
    }

    public function test_jalan_perusahaan_lain_tidak_tersentuh(): void
    {
        $lain = Company::create(['name' => 'Tambang Lain']);
        $asing = AngkutJalan::withoutGlobalScopes()->create([
            'company_id' => $lain->id, 'kode' => 'HR-01', 'nama' => 'Jalan lain', 'jenis' => 'angkut', 'arah' => 'dua',
        ]);

        // Kode boleh sama dengan perusahaan lain.
        $this->ruas()->assertSessionHasNoErrors();
        $this->inspeksi($asing)->assertSessionHasErrors('angkut_jalan_id');
        $this->actingAs($this->pengawas)->post(route('angkutan.jalan.status', $asing), ['status' => 'tutup', 'alasan' => 'x'])->assertNotFound();
        $this->assertSame('buka', $asing->fresh()->status);
    }

    public function test_hapus_hanya_administrator(): void
    {
        $this->ruas()->assertSessionHasNoErrors();
        $j = AngkutJalan::firstOrFail();
        $this->inspeksi($j)->assertSessionHasNoErrors();

        $this->actingAs($this->pengawas)->delete(route('angkutan.jalan.hapus', $j))->assertForbidden();

        $admin = User::factory()->create(['company_id' => $this->company->id, 'is_admin' => true]);
        $this->actingAs($admin)->delete(route('angkutan.jalan.hapus', $j))->assertRedirect();
        $this->assertSame(0, AngkutJalan::withoutGlobalScopes()->count());
        $this->assertSame(0, AngkutJalanInspeksi::withoutGlobalScopes()->count());
        $this->assertSame(0, AngkutJalanStatus::withoutGlobalScopes()->count());
    }
}
