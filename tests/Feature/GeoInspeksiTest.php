<?php

namespace Tests\Feature;

use App\Models\{Company, GeoInspeksi, GeoKejadian, GeoLereng, GeoPapan, TindakLanjut, User};
use App\Support\Tarp;
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Geoteknik tahap B (Update 74): inspeksi visual lereng dan papan status
 * lereng.
 */
class GeoInspeksiTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;
    private User $pengawas;
    private User $ktt;
    private GeoLereng $lereng;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-08-31 08:00:00', Waktu::zona()));

        $this->company = Company::create(['name' => 'Tambang Uji']);
        $this->pengawas = User::factory()->create(['company_id' => $this->company->id]);
        $this->ktt = User::factory()->create(['company_id' => $this->company->id, 'lms_role' => 'ktt']);
        $this->lereng = GeoLereng::create([
            'company_id' => $this->company->id, 'kode' => 'HW-01', 'nama' => 'Highwall Pit A', 'jenis' => 'highwall', 'status' => 'aktif',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function inspeksi(array $ubah = [], array $lain = [])
    {
        $jawaban = array_merge(array_fill_keys(array_keys(Tarp::BUTIR_INSPEKSI), 'baik'), $ubah);

        return $this->actingAs($this->pengawas)->post(route('geoteknik.inspeksi.simpan'), array_merge([
            'geo_lereng_id' => $this->lereng->id, 'waktu' => '2026-08-31 07:30', 'pemeriksa' => 'Pengawas Uji', 'jawaban' => $jawaban,
        ], $lain));
    }

    public function test_inspeksi_baik_tersimpan_dengan_skor_penuh(): void
    {
        $this->inspeksi(['alat-pantau' => 'na'])->assertSessionHasNoErrors();

        $i = GeoInspeksi::firstOrFail();
        $this->assertSame(100, $i->skor);
        $this->assertSame(0, GeoKejadian::count());
    }

    public function test_semua_butir_wajib_dinilai_dan_temuan_wajib_diuraikan(): void
    {
        $this->actingAs($this->pengawas)->post(route('geoteknik.inspeksi.simpan'), [
            'geo_lereng_id' => $this->lereng->id, 'waktu' => '2026-08-31 07:30', 'pemeriksa' => 'Pengawas Uji', 'jawaban' => ['drainase' => 'baik'],
        ])->assertSessionHasErrors('jawaban');

        $this->inspeksi(['drainase' => 'temuan'])->assertSessionHasErrors('temuan');
        $this->assertSame(0, GeoInspeksi::count());
    }

    public function test_temuan_biasa_menjadi_tindak_lanjut(): void
    {
        $this->inspeksi(['drainase' => 'temuan'], ['temuan' => 'Paritan jenjang 2 tersumbat lumpur'])->assertSessionHasNoErrors();

        $i = GeoInspeksi::firstOrFail();
        $this->assertSame(90, $i->skor);
        $this->assertTrue(TindakLanjut::where('kode_pemicu', 'inspeksi-lereng-'.$i->id)->exists());
        $this->assertSame(0, GeoKejadian::count());
    }

    public function test_temuan_kritis_membuka_tarp_waspada(): void
    {
        $this->inspeksi(['retakan-crest' => 'temuan'], ['temuan' => 'Retakan tarik 3 cm sepanjang 12 m'])->assertSessionHasNoErrors();

        $k = GeoKejadian::firstOrFail();
        $this->assertSame('waspada', $k->tingkat);
        $this->assertSame('gejala', $k->pemicu);
        $this->assertSame($k->id, GeoInspeksi::firstOrFail()->geo_kejadian_id);
    }

    public function test_papan_status_lereng_publik(): void
    {
        $this->actingAs($this->pengawas)->post(route('geoteknik.papan.simpan'), ['nama' => 'Pos pit'])->assertForbidden();
        $this->actingAs($this->ktt)->post(route('geoteknik.papan.simpan'), ['nama' => 'Pos pit'])->assertSessionHasNoErrors();
        $p = GeoPapan::firstOrFail();

        $this->actingAs($this->ktt)->post(route('geoteknik.tarp.manual'), [
            'geo_lereng_id' => $this->lereng->id, 'tingkat' => 'siaga', 'nilai' => 'Penilaian lapangan',
        ]);
        auth()->logout();

        $this->get(route('lereng-publik.papan', $p->token))->assertOk()
            ->assertInertia(fn (Assert $x) => $x->component('Geoteknik/PapanPublik')
                ->where('baris.0.kode', 'HW-01')->where('baris.0.tingkat', 'siaga')->where('baris.0.tarp', 'Siaga'));

        $p->update(['aktif' => false]);
        $this->get(route('lereng-publik.papan', $p->token))->assertNotFound();
        $this->get('/papan-lereng/'.str_repeat('c', 32))->assertNotFound();
    }

    public function test_papan_tidak_menampilkan_lereng_perusahaan_lain(): void
    {
        $lain = Company::create(['name' => 'Tambang Lain']);
        $p = GeoPapan::withoutGlobalScopes()->create(['company_id' => $lain->id, 'nama' => 'Papan lain', 'aktif' => true]);

        $this->get(route('lereng-publik.papan', $p->token))->assertInertia(fn (Assert $x) => $x->has('baris', 0));
    }

    public function test_halaman_inspeksi_menandai_lereng_terlambat(): void
    {
        $this->inspeksi();
        GeoLereng::create(['company_id' => $this->company->id, 'kode' => 'LW-02', 'nama' => 'Lowwall', 'jenis' => 'lowwall', 'status' => 'aktif']);

        $this->actingAs($this->pengawas)->get(route('geoteknik.inspeksi'))->assertOk()
            ->assertInertia(fn (Assert $x) => $x->component('Geoteknik/Inspeksi')
                ->where('lereng.0.kode', 'HW-01')->where('lereng.0.terlambat', false)
                ->where('lereng.1.kode', 'LW-02')->where('lereng.1.terlambat', true));

        $this->actingAs($this->pengawas)->get(route('geoteknik.index'))->assertOk()
            ->assertInertia(fn (Assert $x) => $x->where('alerts', fn ($a) => collect($a)->contains(fn ($y) => $y['kode'] === 'inspeksi-lereng-terlambat')));
    }
}
