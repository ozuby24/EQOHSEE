<?php

namespace Tests\Feature;

use App\Models\{Company, LedakJuru, LedakMisfire, LedakPengamanan, LedakPosJaga, LedakRencana, User};
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Peledakan tahap B (Update 71): pengamanan hari peledakan dan misfire.
 */
class PeledakanHariTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;
    private User $pengawas;
    private User $ktt;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-08-15 11:00:00', Waktu::zona()));

        $this->company = Company::create(['name' => 'Tambang Uji']);
        $this->pengawas = User::factory()->create(['company_id' => $this->company->id]);
        $this->ktt = User::factory()->create(['company_id' => $this->company->id, 'lms_role' => 'ktt']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rencanaDisetujui(): LedakRencana
    {
        $r = LedakRencana::create([
            'company_id' => $this->company->id, 'kode' => 'BL-01',
            'tanggal_rencana' => '2026-08-15', 'faktor_batuan' => 7,
            'diameter_lubang_mm' => 150, 'burden_m' => 4, 'spasi_m' => 5,
            'kedalaman_m' => 11.2, 'subdrill_m' => 1.2, 'stemming_m' => 3.2,
            'tinggi_jenjang_m' => 10, 'jumlah_lubang' => 10, 'pola' => 'selang-seling',
            'kekuatan_relatif' => 100, 'isi_per_lubang_kg' => 50, 'isi_per_tunda_kg' => 50,
        ]);
        $this->actingAs($this->pengawas)->post(route('peledakan.rencana.ajukan', $r));
        $this->actingAs($this->ktt)->post(route('peledakan.rencana.setujui', $r))->assertSessionHasNoErrors();

        return $r->fresh();
    }

    private function pengamanan(LedakRencana $r): LedakPengamanan
    {
        $this->actingAs($this->pengawas)->post(route('peledakan.pengamanan.simpan', $r), [
            'radius_orang_m' => $r->radiusOrangMin(), 'radius_alat_m' => 300, 'pengawas' => 'Pengawas Uji',
        ])->assertSessionHasNoErrors();

        return LedakPengamanan::firstOrFail();
    }

    private function langkah(LedakPengamanan $p, string $l, array $isi = [])
    {
        return $this->actingAs($this->pengawas)->post(route('peledakan.pengamanan.langkah', $p), ['langkah' => $l] + $isi);
    }

    public function test_radius_tidak_boleh_kurang_dari_radius_lemparan(): void
    {
        $r = $this->rencanaDisetujui();
        $this->assertGreaterThan(500, $r->radiusOrangMin());

        $this->actingAs($this->pengawas)->post(route('peledakan.pengamanan.simpan', $r), [
            'radius_orang_m' => 500, 'radius_alat_m' => 300, 'pengawas' => 'Pengawas Uji',
        ])->assertSessionHasErrors('radius_orang_m');
        $this->actingAs($this->pengawas)->post(route('peledakan.pengamanan.simpan', $r), [
            'radius_orang_m' => $r->radiusOrangMin(), 'radius_alat_m' => 100, 'pengawas' => 'Pengawas Uji',
        ])->assertSessionHasErrors('radius_alat_m');
    }

    public function test_pengamanan_hanya_untuk_rencana_disetujui(): void
    {
        $r = LedakRencana::create([
            'company_id' => $this->company->id, 'kode' => 'BL-02', 'tanggal_rencana' => '2026-08-15', 'faktor_batuan' => 7,
            'diameter_lubang_mm' => 150, 'burden_m' => 4, 'spasi_m' => 5, 'kedalaman_m' => 11.2, 'tinggi_jenjang_m' => 10,
            'jumlah_lubang' => 10, 'pola' => 'selang-seling', 'kekuatan_relatif' => 100, 'isi_per_lubang_kg' => 50, 'isi_per_tunda_kg' => 50,
        ]);
        $this->actingAs($this->pengawas)->post(route('peledakan.pengamanan.simpan', $r), [
            'radius_orang_m' => 2000, 'radius_alat_m' => 300, 'pengawas' => 'Pengawas Uji',
        ])->assertSessionHasErrors('pengamanan');
    }

    public function test_urutan_sirene_pos_siap_kunci_tembak_aman(): void
    {
        $p = $this->pengamanan($this->rencanaDisetujui());

        $this->langkah($p, 'sirene')->assertSessionHasErrors('langkah');   // belum ada pos
        $this->actingAs($this->pengawas)->post(route('peledakan.pos.simpan', $p), ['nama' => 'Pos 1', 'penjaga' => 'Penjaga A']);
        $this->actingAs($this->pengawas)->post(route('peledakan.pos.simpan', $p), ['nama' => 'Pos 2', 'penjaga' => 'Penjaga B']);

        $this->langkah($p, 'kunci')->assertSessionHasErrors('langkah');    // sirene belum
        $this->langkah($p, 'tembak')->assertSessionHasErrors('langkah');   // belum terkunci
        $this->langkah($p, 'sirene')->assertSessionHasNoErrors();
        $this->langkah($p, 'kunci')->assertSessionHasErrors('langkah');    // pos belum siap

        foreach (LedakPosJaga::all() as $pos) $this->actingAs($this->pengawas)->post(route('peledakan.pos.siap', $pos));
        $this->langkah($p, 'kunci')->assertSessionHasNoErrors();
        $this->langkah($p, 'tembak')->assertSessionHasNoErrors();
        $this->assertSame('ditembak', $p->fresh()->status);

        $this->langkah($p, 'aman', ['pemeriksaan_pasca' => 'Semua lubang meledak'])->assertSessionHasErrors('langkah'); // waktu tunggu
        Carbon::setTestNow(Carbon::parse('2026-08-15 11:06:00', Waktu::zona()));
        $this->langkah($p, 'aman')->assertSessionHasErrors('pemeriksaan_pasca');
        $this->langkah($p, 'aman', ['pemeriksaan_pasca' => 'Semua lubang meledak'])->assertSessionHasNoErrors();
        $this->assertSame('aman', $p->fresh()->status);
    }

    public function test_misfire_menahan_pernyataan_aman_sampai_ditangani(): void
    {
        $r = $this->rencanaDisetujui();
        $p = $this->pengamanan($r);
        $this->actingAs($this->pengawas)->post(route('peledakan.pos.simpan', $p), ['nama' => 'Pos 1', 'penjaga' => 'Penjaga A']);
        $this->langkah($p, 'sirene');
        $this->actingAs($this->pengawas)->post(route('peledakan.pos.siap', LedakPosJaga::firstOrFail()));
        $this->langkah($p, 'kunci');
        $this->langkah($p, 'tembak');

        Carbon::setTestNow(Carbon::parse('2026-08-15 11:10:00', Waktu::zona()));
        $this->actingAs($this->pengawas)->post(route('peledakan.misfire.simpan', $r), [
            'ditemukan_pada' => '2026-08-15 11:08', 'jumlah_lubang' => 1, 'ditemukan_oleh' => 'Pengawas Uji',
        ])->assertSessionHasNoErrors();
        $m = LedakMisfire::firstOrFail();

        $this->langkah($p, 'aman', ['pemeriksaan_pasca' => 'Periksa'])->assertSessionHasErrors('langkah');

        $tangani = ['cara_penanganan' => 'ledak-ulang', 'catatan' => 'Diledakkan ulang'];
        $this->actingAs($this->pengawas)->post(route('peledakan.misfire.tangani', $m), $tangani)->assertSessionHasErrors('misfire'); // tunggu 30 menit

        Carbon::setTestNow(Carbon::parse('2026-08-15 11:40:00', Waktu::zona()));
        $this->actingAs($this->pengawas)->post(route('peledakan.misfire.tangani', $m), $tangani)->assertSessionHasNoErrors();
        $this->assertFalse($m->fresh()->terbuka());

        $this->langkah($p, 'aman', ['pemeriksaan_pasca' => 'Aman'])->assertSessionHasNoErrors();
    }

    public function test_mode_ketat_misfire_ditangani_juru_berkim(): void
    {
        $r = $this->rencanaDisetujui();
        $juru = LedakJuru::create(['company_id' => $this->company->id, 'nama' => 'Juru Uji', 'nomor_kim' => 'K1', 'kelas' => 'kelas-1', 'berlaku_sampai' => '2027-01-01', 'aktif' => true]);
        $m = LedakMisfire::create(['company_id' => $this->company->id, 'ledak_rencana_id' => $r->id, 'ditemukan_pada' => '2026-08-15 09:00', 'jumlah_lubang' => 1]);

        $this->actingAs($this->pengawas)->post(route('peledakan.misfire.tangani', $m), ['cara_penanganan' => 'netralisasi', 'catatan' => 'Dibilas'])
            ->assertSessionHasErrors('ledak_juru_id');
        $this->actingAs($this->pengawas)->post(route('peledakan.misfire.tangani', $m), ['cara_penanganan' => 'netralisasi', 'catatan' => 'Dibilas', 'ledak_juru_id' => $juru->id])
            ->assertSessionHasNoErrors();
    }

    public function test_halaman_hari_dan_peringatan_misfire_terbuka(): void
    {
        $r = $this->rencanaDisetujui();
        LedakMisfire::create(['company_id' => $this->company->id, 'ledak_rencana_id' => $r->id, 'ditemukan_pada' => '2026-08-15 10:00', 'jumlah_lubang' => 2]);

        $this->actingAs($this->pengawas)->get(route('peledakan.hari'))->assertOk()
            ->assertInertia(fn (Assert $x) => $x->component('Peledakan/Hari')
                ->where('rencana.0.kode', 'BL-01')->where('rencana.0.misfireTerbuka', 1)
                ->has('grafik', 12)->where('peringatan.0.level', 'tinggi'));

        $this->actingAs($this->pengawas)->get(route('peledakan.index'))->assertOk()
            ->assertInertia(fn (Assert $x) => $x->has('grafik', 12));
    }
}
