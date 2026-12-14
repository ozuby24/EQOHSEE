<?php

namespace Tests\Feature;

use App\Models\{Company, LedakBarang, LedakGudang, LedakJuru, LedakMutasi, LedakOpname, LedakRencana, TindakLanjut, User};
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Peledakan tahap A (Update 70): juru ledak (KIM) dan gudang bahan
 * peledak.
 */
class PeledakanGudangTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;
    private User $petugas;
    private User $ktt;
    private LedakGudang $gudang;
    private LedakBarang $anfo;
    private LedakBarang $det;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-08-15 08:00:00', Waktu::zona()));

        $this->company = Company::create(['name' => 'Tambang Uji']);
        $this->petugas = User::factory()->create(['company_id' => $this->company->id]);
        $this->ktt = User::factory()->create(['company_id' => $this->company->id, 'lms_role' => 'ktt']);

        $c = ['company_id' => $this->company->id];
        $this->gudang = LedakGudang::create($c + ['kode' => 'G1', 'nama' => 'Gudang 1', 'jenis' => 'utama', 'kapasitas_kg' => 1000, 'kapasitas_detonator' => 100, 'izin_berlaku_sampai' => '2027-01-01', 'aktif' => true]);
        $this->anfo = LedakBarang::create($c + ['kode' => 'ANFO', 'nama' => 'ANFO', 'golongan' => 'bahan-peledak', 'satuan' => 'kg', 'aktif' => true]);
        $this->det = LedakBarang::create($c + ['kode' => 'DET', 'nama' => 'Detonator', 'golongan' => 'detonator', 'satuan' => 'buah', 'aktif' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rencana(array $ganti = []): LedakRencana
    {
        return LedakRencana::create(array_merge([
            'company_id' => $this->company->id, 'kode' => 'BL-01',
            'tanggal_rencana' => '2026-08-15', 'faktor_batuan' => 7,
            'diameter_lubang_mm' => 150, 'burden_m' => 4, 'spasi_m' => 5,
            'kedalaman_m' => 11.2, 'subdrill_m' => 1.2, 'stemming_m' => 3.2,
            'tinggi_jenjang_m' => 10, 'jumlah_lubang' => 10, 'pola' => 'selang-seling',
            'kekuatan_relatif' => 100, 'isi_per_lubang_kg' => 50, 'isi_per_tunda_kg' => 50,
        ], $ganti));
    }

    private function juru(array $ganti = []): LedakJuru
    {
        return LedakJuru::create(array_merge([
            'company_id' => $this->company->id, 'nama' => 'Juru Uji', 'nomor_kim' => 'KIM-1', 'kelas' => 'kelas-1',
            'berlaku_sampai' => '2027-01-01', 'aktif' => true,
        ], $ganti));
    }

    private function mutasi(array $isi)
    {
        return $this->actingAs($this->petugas)->post(route('peledakan.mutasi.simpan'), array_merge([
            'ledak_gudang_id' => $this->gudang->id, 'ledak_barang_id' => $this->anfo->id, 'waktu' => '2026-08-15 07:00',
        ], $isi));
    }

    private function setujui(LedakRencana $r)
    {
        $this->actingAs($this->petugas)->post(route('peledakan.rencana.ajukan', $r));

        return $this->actingAs($this->ktt)->post(route('peledakan.rencana.setujui', $r));
    }

    /* ---------- juru ledak ---------- */

    public function test_tanpa_juru_terdaftar_rencana_disetujui_seperti_dulu(): void
    {
        $r = $this->rencana();
        $this->setujui($r)->assertSessionHasNoErrors();
        $this->assertTrue($r->fresh()->sudahDisetujui());
    }

    public function test_mode_ketat_menuntut_juru_dengan_kim_berlaku(): void
    {
        $habis = $this->juru(['nama' => 'Juru Habis', 'nomor_kim' => 'KIM-2', 'berlaku_sampai' => '2026-08-01']);

        $r = $this->rencana();
        $this->setujui($r)->assertSessionHasErrors('alur');
        $this->assertFalse($r->fresh()->sudahDisetujui());

        $r->forceFill(['ledak_juru_id' => $habis->id, 'status' => 'draf'])->save();
        $this->setujui($r->fresh())->assertSessionHasErrors('alur');

        $baik = $this->juru();
        $r->forceFill(['ledak_juru_id' => $baik->id, 'status' => 'draf'])->save();
        $this->setujui($r->fresh())->assertSessionHasNoErrors();
        $this->assertTrue($r->fresh()->sudahDisetujui());
    }

    public function test_juru_dikelola_peninjau_saja(): void
    {
        $data = ['nama' => 'Juru Baru', 'nomor_kim' => 'KIM-9', 'kelas' => 'kelas-1'];
        $this->actingAs($this->petugas)->post(route('peledakan.juru.simpan'), $data)->assertForbidden();
        $this->actingAs($this->ktt)->post(route('peledakan.juru.simpan'), $data)->assertSessionHasNoErrors();
        $this->assertSame(1, LedakJuru::count());

        $this->actingAs($this->petugas)->get(route('peledakan.juru'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Peledakan/Juru')->where('modeKetat', true)->where('bolehKelola', false));
    }

    /* ---------- buku gudang ---------- */

    public function test_stok_dihitung_dari_mutasi_dan_keluar_tidak_melebihi_stok(): void
    {
        $this->mutasi(['jenis' => 'masuk', 'jumlah' => 600])->assertSessionHasNoErrors();
        $r = $this->rencana();
        $this->setujui($r);

        $this->mutasi(['jenis' => 'keluar', 'jumlah' => 700, 'ledak_rencana_id' => $r->id])->assertSessionHasErrors('jumlah');
        $this->mutasi(['jenis' => 'keluar', 'jumlah' => 520, 'ledak_rencana_id' => $r->id])->assertSessionHasNoErrors();
        $this->mutasi(['jenis' => 'kembali', 'jumlah' => 30, 'ledak_rencana_id' => $r->id])->assertSessionHasNoErrors();
        $this->mutasi(['jenis' => 'kembali', 'jumlah' => 500, 'ledak_rencana_id' => $r->id])->assertSessionHasErrors('jumlah');

        $this->assertEqualsWithDelta(110.0, $this->gudang->stok($this->anfo->id), 0.001);
    }

    public function test_masuk_ditolak_bila_melebihi_kapasitas_atau_izin_gudang_habis(): void
    {
        $this->mutasi(['jenis' => 'masuk', 'jumlah' => 1200])->assertSessionHasErrors('jumlah');
        $this->mutasi(['jenis' => 'masuk', 'jumlah' => 150, 'ledak_barang_id' => $this->det->id])->assertSessionHasErrors('jumlah');

        $this->gudang->update(['izin_berlaku_sampai' => '2026-08-01']);
        $this->mutasi(['jenis' => 'masuk', 'jumlah' => 10])->assertSessionHasErrors('ledak_gudang_id');
        $this->assertSame(0, LedakMutasi::count());
    }

    public function test_keluar_hanya_untuk_rencana_disetujui_dan_juru_berkim(): void
    {
        $this->mutasi(['jenis' => 'masuk', 'jumlah' => 600]);
        $r = $this->rencana();

        $this->mutasi(['jenis' => 'keluar', 'jumlah' => 100])->assertSessionHasErrors('ledak_rencana_id');
        $this->mutasi(['jenis' => 'keluar', 'jumlah' => 100, 'ledak_rencana_id' => $r->id])->assertSessionHasErrors('ledak_rencana_id');

        $juru = $this->juru();
        $habis = $this->juru(['nama' => 'Juru Habis', 'nomor_kim' => 'KIM-2', 'berlaku_sampai' => '2026-08-01']);
        $r->update(['ledak_juru_id' => $juru->id]);
        $this->setujui($r)->assertSessionHasNoErrors();

        $this->mutasi(['jenis' => 'keluar', 'jumlah' => 100, 'ledak_rencana_id' => $r->id])->assertSessionHasErrors('ledak_juru_id');
        $this->mutasi(['jenis' => 'keluar', 'jumlah' => 100, 'ledak_rencana_id' => $r->id, 'ledak_juru_id' => $habis->id])->assertSessionHasErrors('ledak_juru_id');
        $this->mutasi(['jenis' => 'keluar', 'jumlah' => 100, 'ledak_rencana_id' => $r->id, 'ledak_juru_id' => $juru->id])->assertSessionHasNoErrors();
    }

    public function test_koreksi_dan_musnah_wajib_beralasan(): void
    {
        $this->mutasi(['jenis' => 'masuk', 'jumlah' => 100]);
        $this->mutasi(['jenis' => 'koreksi', 'jumlah' => -5])->assertSessionHasErrors('catatan');
        $this->mutasi(['jenis' => 'koreksi', 'jumlah' => -5, 'catatan' => 'Salah timbang'])->assertSessionHasNoErrors();
        $this->mutasi(['jenis' => 'musnah', 'jumlah' => 5, 'catatan' => 'Kemasan rusak'])->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(90.0, $this->gudang->stok($this->anfo->id), 0.001);
    }

    public function test_hitung_fisik_berselisih_membuat_tindak_lanjut(): void
    {
        $this->mutasi(['jenis' => 'masuk', 'jumlah' => 100]);

        $this->actingAs($this->petugas)->post(route('peledakan.opname.simpan'), [
            'ledak_gudang_id' => $this->gudang->id, 'ledak_barang_id' => $this->anfo->id,
            'tanggal' => '2026-08-15', 'stok_fisik' => 96, 'petugas' => 'Petugas Uji',
        ])->assertSessionHasNoErrors();

        $o = LedakOpname::firstOrFail();
        $this->assertEqualsWithDelta(-4.0, $o->selisih, 0.001);
        $this->assertSame(100.0, $this->gudang->stok($this->anfo->id));
        $this->assertTrue(TindakLanjut::where('kode_pemicu', 'opname-handak-'.$o->id)->exists());
    }

    public function test_halaman_gudang_dan_rekonsiliasi(): void
    {
        $this->mutasi(['jenis' => 'masuk', 'jumlah' => 900]);
        $this->mutasi(['jenis' => 'masuk', 'jumlah' => 20, 'ledak_barang_id' => $this->det->id]);
        $r = $this->rencana();
        $this->setujui($r);
        $this->mutasi(['jenis' => 'keluar', 'jumlah' => 700, 'ledak_rencana_id' => $r->id]);
        $this->mutasi(['jenis' => 'keluar', 'jumlah' => 10, 'ledak_rencana_id' => $r->id, 'ledak_barang_id' => $this->det->id]);

        $this->actingAs($this->petugas)->get(route('peledakan.gudang'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Peledakan/Gudang')
                ->where('rekonsiliasi.0.rencana', 'BL-01')
                ->where('rekonsiliasi.0.terpakaiKg', fn ($v) => (float) $v === 700.0)
                ->where('rekonsiliasi.0.selisihPersen', fn ($v) => (float) $v === 40.0)
                ->where('rekonsiliasi.0.lewatAmbang', true)
                ->where('rekonsiliasi.0.detonator', 10)
                ->where('gudang.0.isiKg', fn ($v) => (float) $v === 200.0));
    }

    public function test_gudang_perusahaan_lain_tidak_dapat_dipakai(): void
    {
        $lain = Company::create(['name' => 'Tambang Lain']);
        $g = LedakGudang::withoutGlobalScopes()->create(['company_id' => $lain->id, 'kode' => 'GX', 'nama' => 'Gudang X', 'jenis' => 'utama', 'aktif' => true]);

        $this->mutasi(['jenis' => 'masuk', 'jumlah' => 10, 'ledak_gudang_id' => $g->id])->assertSessionHasErrors('ledak_gudang_id');
    }
}
