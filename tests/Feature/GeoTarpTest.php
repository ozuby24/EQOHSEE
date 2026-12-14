<?php

namespace Tests\Feature;

use App\Models\{Company, GeoBacaan, GeoInstrumen, GeoKejadian, GeoLereng, GeoTarp, User};
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Geoteknik tahap A (Update 72): TARP lereng.
 */
class GeoTarpTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;
    private User $pengawas;
    private User $ktt;
    private GeoLereng $lereng;
    private GeoInstrumen $alat;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-08-31 08:00:00', Waktu::zona()));

        $this->company = Company::create(['name' => 'Tambang Uji']);
        $this->pengawas = User::factory()->create(['company_id' => $this->company->id]);
        $this->ktt = User::factory()->create(['company_id' => $this->company->id, 'lms_role' => 'ktt']);
        $this->lereng = GeoLereng::create([
            'company_id' => $this->company->id, 'kode' => 'HW-01', 'nama' => 'Highwall Pit A',
            'jenis' => 'highwall', 'status' => 'aktif',
        ]);
        $this->alat = $this->lereng->instrumen()->create(['kode' => 'PR-01', 'jenis' => 'prisma', 'status' => 'siap']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bacaan(int $hari, float $mm, string $status = 'disetujui'): GeoBacaan
    {
        $b = GeoBacaan::create([
            'company_id' => $this->company->id, 'user_id' => $this->pengawas->id, 'geo_lereng_id' => $this->lereng->id,
            'geo_instrumen_id' => $this->alat->id, 'tanggal' => Carbon::parse('2026-08-20')->addDays($hari)->toDateString(),
            'perpindahan_mm' => $mm,
        ]);
        $b->forceFill(['status' => $status])->save();

        return $b;
    }

    public function test_gejala_lapangan_langsung_membuka_kejadian_waspada(): void
    {
        $this->actingAs($this->pengawas)->post(route('geoteknik.bacaan.simpan'), [
            'geo_lereng_id' => $this->lereng->id, 'tanggal' => '2026-08-31', 'perpindahan_mm' => 0,
            'gejala' => 'Retakan tarik baru di crest',
        ])->assertSessionHasNoErrors();

        $k = GeoKejadian::firstOrFail();
        $this->assertSame('waspada', $k->tingkat);
        $this->assertSame('gejala', $k->pemicu);
        $this->assertCount(4, $k->tindakan);
    }

    public function test_hujan_lebat_membuka_kejadian(): void
    {
        $this->actingAs($this->pengawas)->post(route('geoteknik.bacaan.simpan'), [
            'geo_lereng_id' => $this->lereng->id, 'tanggal' => '2026-08-31', 'perpindahan_mm' => 0, 'curah_hujan_mm' => 80,
        ])->assertSessionHasNoErrors();

        $this->assertSame('hujan', GeoKejadian::firstOrFail()->pemicu);
    }

    public function test_laju_yang_disetujui_menaikkan_kejadian_ke_siaga(): void
    {
        $this->actingAs($this->ktt)->post(route('geoteknik.tarp.manual'), [
            'geo_lereng_id' => $this->lereng->id, 'tingkat' => 'waspada', 'nilai' => 'Pengamatan visual',
        ])->assertSessionHasNoErrors();

        foreach ([0, 12, 24] as $i => $mm) $this->bacaan($i, $mm);
        $b = $this->bacaan(3, 36, 'diajukan');

        $this->actingAs($this->ktt)->post(route('geoteknik.setujui', $b))->assertSessionHasNoErrors();

        $k = GeoKejadian::firstOrFail();
        $this->assertSame(1, GeoKejadian::count());
        $this->assertSame('siaga', $k->tingkat);
        $this->assertSame('laju', $k->pemicu);
        $this->assertCount(9, $k->tindakan);
        $this->assertNull($k->diakui_pada);
    }

    public function test_manual_tidak_menurunkan_tingkat(): void
    {
        $data = ['geo_lereng_id' => $this->lereng->id, 'nilai' => 'Penilaian lapangan'];
        $this->actingAs($this->pengawas)->post(route('geoteknik.tarp.manual'), $data + ['tingkat' => 'siaga'])->assertSessionHasNoErrors();
        $this->actingAs($this->pengawas)->post(route('geoteknik.tarp.manual'), $data + ['tingkat' => 'waspada'])->assertSessionHasErrors('tingkat');
        $this->assertSame('siaga', GeoKejadian::firstOrFail()->tingkat);
    }

    public function test_alur_akui_tindakan_dan_tutup(): void
    {
        $this->actingAs($this->pengawas)->post(route('geoteknik.tarp.manual'), [
            'geo_lereng_id' => $this->lereng->id, 'tingkat' => 'waspada', 'nilai' => 'Rembesan baru',
        ]);
        $k = GeoKejadian::firstOrFail();

        $this->actingAs($this->pengawas)->post(route('geoteknik.tarp.tindakan', $k), ['urutan' => 0])->assertSessionHasErrors('tarp');
        Carbon::setTestNow(Carbon::parse('2026-08-31 08:20:00', Waktu::zona()));
        $this->actingAs($this->pengawas)->post(route('geoteknik.tarp.akui', $k))->assertSessionHasNoErrors();
        $this->assertSame(20, $k->fresh()->menitRespons());

        $this->actingAs($this->pengawas)->post(route('geoteknik.tarp.zona', $k), ['zona_uraian' => 'Kaki lereng 50 m', 'orang_dievakuasi' => 3])->assertSessionHasNoErrors();

        $alasan = ['alasan_selesai' => 'Rembesan berhenti, drainase dibersihkan.'];
        $this->actingAs($this->ktt)->post(route('geoteknik.tarp.selesai', $k), $alasan)->assertSessionHasErrors('tarp');

        foreach (array_keys($k->fresh()->tindakan) as $i) {
            $this->actingAs($this->pengawas)->post(route('geoteknik.tarp.tindakan', $k), ['urutan' => $i]);
        }
        $this->actingAs($this->pengawas)->post(route('geoteknik.tarp.selesai', $k), $alasan)->assertForbidden();
        $this->actingAs($this->ktt)->post(route('geoteknik.tarp.selesai', $k), $alasan)->assertSessionHasNoErrors();

        $k = $k->fresh();
        $this->assertSame('selesai', $k->status);
        $this->assertTrue($k->zona_ditutup);
    }

    public function test_tidak_dapat_ditutup_selama_laju_masih_tinggi(): void
    {
        foreach ([0, 12, 24, 36] as $i => $mm) $this->bacaan($i, $mm);
        $this->actingAs($this->ktt)->post(route('geoteknik.tarp.manual'), [
            'geo_lereng_id' => $this->lereng->id, 'tingkat' => 'siaga', 'nilai' => 'Laju tinggi',
        ]);
        $k = GeoKejadian::firstOrFail();
        $this->actingAs($this->pengawas)->post(route('geoteknik.tarp.akui', $k));
        foreach (array_keys($k->fresh()->tindakan) as $i) {
            $this->actingAs($this->pengawas)->post(route('geoteknik.tarp.tindakan', $k), ['urutan' => $i]);
        }

        $this->actingAs($this->ktt)->post(route('geoteknik.tarp.selesai', $k), ['alasan_selesai' => 'Dianggap sudah aman sekarang.'])
            ->assertSessionHasErrors('tarp');
        $this->assertSame('terbuka', $k->fresh()->status);
    }

    public function test_rencana_tarp_perusahaan_dipakai_dan_dikelola_peninjau(): void
    {
        $data = ['tingkat' => 'waspada', 'tindakan' => ['Periksa visual', 'Lapor KTT'], 'respons_menit' => 30];
        $this->actingAs($this->pengawas)->post(route('geoteknik.tarp.rencana'), $data)->assertForbidden();
        $this->actingAs($this->ktt)->post(route('geoteknik.tarp.rencana'), $data)->assertSessionHasNoErrors();
        $this->assertSame(1, GeoTarp::count());

        $this->actingAs($this->pengawas)->post(route('geoteknik.tarp.manual'), [
            'geo_lereng_id' => $this->lereng->id, 'tingkat' => 'waspada', 'nilai' => 'Uji',
        ]);
        $k = GeoKejadian::firstOrFail();
        $this->assertCount(2, $k->tindakan);
        $this->assertSame(30, $k->respons_menit);
    }

    public function test_halaman_tarp_dan_peringatan_terlambat_di_dasbor(): void
    {
        $this->actingAs($this->pengawas)->post(route('geoteknik.tarp.manual'), [
            'geo_lereng_id' => $this->lereng->id, 'tingkat' => 'awas', 'nilai' => 'Longsoran kecil',
        ]);
        Carbon::setTestNow(Carbon::parse('2026-08-31 09:00:00', Waktu::zona()));

        $this->actingAs($this->pengawas)->get(route('geoteknik.tarp'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Geoteknik/Tarp')
                ->where('ringkas.terbuka', 1)->where('ringkas.terlambat', 1)->where('kejadian.0.terlambat', true));

        $this->actingAs($this->pengawas)->get(route('geoteknik.index'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('alerts', fn ($a) => collect($a)->contains(fn ($x) => str_starts_with($x['kode'], 'tarp-'))));
    }
}
