<?php

namespace Tests\Feature;

use App\Http\Controllers\GeoInspeksiController;
use App\Models\{Company, GeoInspeksi, GeoLereng, IzinGas, IzinKerja, IzinPekerja, LedakJuru, User};
use App\Support\Tarp;
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Jam isian formulir dibaca sebagai jam setempat (Update 75).
 *
 * Sebelumnya jam dari `datetime-local` tersimpan apa adanya tetapi
 * dibaca sebagai UTC, lalu dibandingkan dengan jam server yang UTC. Di
 * WITA selisihnya delapan jam: izin yang habis pukul 17.00 masih
 * "berlaku" sampai pukul 01.00, uji gas yang baru diambil ditolak
 * sebagai masa depan, dan jam pekerja masuk tampil 03.45 untuk 11.45.
 *
 * Uji-uji lain membekukan jam pada pukul yang sama di UTC dan di data
 * isiannya, sehingga selisih itu tidak pernah terlihat. Uji ini sengaja
 * memakai jam yang jatuh tepat di dalam selisihnya.
 */
class ZonaIsianTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;
    private User $pemohon;
    private User $penerbit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::create(['name' => 'Tambang Zona', 'doc_no_prefix' => 'TZ']);
        $this->pemohon = User::factory()->create(['company_id' => $this->company->id]);
        $this->penerbit = User::factory()->create(['company_id' => $this->company->id, 'lms_role' => 'ktt']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Bekukan jam menurut jam dinding setempat. */
    private function jam(string $setempat): void
    {
        Carbon::setTestNow(Carbon::parse($setempat, Waktu::zona()));
    }

    private function izin(string $nomor = 'IK-Z01', string $jenis = 'ketinggian'): IzinKerja
    {
        $this->actingAs($this->pemohon)->post(route('izin.simpan'), [
            'nomor' => $nomor, 'jenis' => $jenis, 'lokasi' => 'Workshop Zona',
            'uraian' => 'Ganti talang', 'mulai' => '2026-08-15T08:00', 'selesai' => '2026-08-15T17:00',
        ])->assertSessionHasNoErrors();

        return IzinKerja::where('nomor', $nomor)->firstOrFail();
    }

    private function izinTerbit(): IzinKerja
    {
        $i = $this->izin();
        $this->post(route('izin.ajukan', $i));
        $this->actingAs($this->penerbit)->post(route('izin.terbitkan', $i))->assertSessionHasNoErrors();

        return $i->fresh();
    }

    public function test_jam_izin_tersimpan_seperti_diisi_dan_dibaca_sebagai_jam_setempat(): void
    {
        $this->jam('2026-08-15 07:00:00');
        $i = $this->izin();

        $this->assertSame('2026-08-15 17:00:00', $i->getRawOriginal('selesai'));
        $this->assertSame('17:00', $i->selesai->format('H:i'));
        // Pukul 17.00 WITA adalah pukul 09.00 UTC.
        $this->assertTrue($i->selesai->equalTo(Carbon::parse('2026-08-15 09:00:00', 'UTC')));
    }

    public function test_objek_waktu_dari_kode_dipindah_ke_jam_setempat(): void
    {
        $this->jam('2026-08-15 07:00:00');
        $i = $this->izin();

        $i->forceFill(['selesai' => Carbon::parse('2026-08-15 12:00:00', 'UTC')])->save();
        $this->assertSame('2026-08-15 20:00:00', $i->fresh()->getRawOriginal('selesai'));

        $i->forceFill(['selesai' => '2026-08-15T18:30'])->save();
        $this->assertSame('2026-08-15 18:30:00', $i->fresh()->getRawOriginal('selesai'));
    }

    public function test_izin_lewat_waktu_tepat_sesudah_jam_selesai_setempat(): void
    {
        $this->jam('2026-08-15 07:00:00');
        $i = $this->izinTerbit();

        $this->jam('2026-08-15 16:30:00');
        $this->assertTrue($i->fresh()->sedangBerlaku());

        // 17.30 WITA = 09.30 UTC. Dibaca sebagai UTC, jam selesai 17.00
        // masih tujuh setengah jam lagi, dan QR di lapangan menjawab
        // "berlaku".
        $this->jam('2026-08-15 17:30:00');
        $this->get(route('izin-publik.cek', $i->token))
            ->assertInertia(fn (Assert $p) => $p->where('cek.kode', 'lewat')->where('cek.berlaku', false));
    }

    public function test_uji_gas_yang_baru_diambil_diterima_yang_akan_datang_ditolak(): void
    {
        $this->jam('2026-08-15 07:00:00');
        $i = $this->izin('IK-Z02', 'panas');

        // 10.00 WITA = 02.00 UTC. Pengukuran pukul 09.55 setempat dulu
        // terbaca pukul 09.55 UTC, hampir delapan jam di depan.
        $this->jam('2026-08-15 10:00:00');
        $bacaan = ['o2' => 20.9, 'lel' => 0, 'co' => 1, 'h2s' => 0];
        $this->post(route('izin.gas.simpan', $i), ['waktu_uji' => '2026-08-15T09:55'] + $bacaan)->assertSessionHasNoErrors();
        $this->post(route('izin.gas.simpan', $i), ['waktu_uji' => '2026-08-15T10:30'] + $bacaan)->assertSessionHasErrors('waktu_uji');

        $this->assertSame(1, IzinGas::count());
        $this->assertSame('2026-08-15 09:55:00', IzinGas::firstOrFail()->getRawOriginal('waktu_uji'));
        $this->assertTrue($i->fresh()->ujiMasihSegar());
    }

    public function test_jam_pekerja_masuk_tersimpan_utc_dan_tampil_setempat(): void
    {
        $this->jam('2026-08-15 07:00:00');
        $i = $this->izinTerbit();

        $this->jam('2026-08-15 11:45:00');
        $this->actingAs($this->pemohon)->post(route('izin.pekerja.masuk', $i), ['nama' => 'Pekerja Zona', 'peran' => 'pelaksana'])
            ->assertSessionHasNoErrors();

        $p = IzinPekerja::firstOrFail();
        $this->assertSame('2026-08-15 03:45:00', $p->getRawOriginal('masuk_pada'));
        $this->assertSame('11:45', $p->masuk_pada->format('H:i'));
    }

    public function test_inspeksi_lereng_yang_baru_dilakukan_diterima(): void
    {
        // 08.00 WITA = 00.00 UTC. Aturan before_or_equal:now menolak
        // pukul 07.50 setempat sebagai masa depan.
        $this->jam('2026-08-31 08:00:00');
        $l = GeoLereng::create([
            'company_id' => $this->company->id, 'kode' => 'HW-Z', 'nama' => 'Highwall Zona', 'jenis' => 'highwall', 'status' => 'aktif',
        ]);
        $jawaban = array_fill_keys(array_keys(Tarp::BUTIR_INSPEKSI), 'baik');
        $kirim = fn (string $waktu) => $this->actingAs($this->pemohon)->post(route('geoteknik.inspeksi.simpan'), [
            'geo_lereng_id' => $l->id, 'waktu' => $waktu, 'pemeriksa' => 'Pengawas Zona', 'jawaban' => $jawaban,
        ]);

        $kirim('2026-08-31T07:50')->assertSessionHasNoErrors();
        $kirim('2026-08-31T09:00')->assertSessionHasErrors('waktu');
        $this->assertSame(1, GeoInspeksi::count());
    }

    public function test_peringatan_inspeksi_terlambat_dihitung_dengan_jam_setempat(): void
    {
        $this->jam('2026-08-31 08:00:00');
        $l = GeoLereng::create([
            'company_id' => $this->company->id, 'kode' => 'HW-Z', 'nama' => 'Highwall Zona', 'jenis' => 'highwall', 'status' => 'aktif',
        ]);

        // Empat puluh jam lalu menurut jam setempat, lewat batas 36 jam.
        // Dengan batas yang dihitung UTC, inspeksi ini masih terhitung.
        GeoInspeksi::create([
            'company_id' => $this->company->id, 'geo_lereng_id' => $l->id, 'waktu' => '2026-08-29 16:00',
            'pemeriksa' => 'Pengawas Zona', 'jawaban' => [], 'skor' => 100,
        ]);
        $this->assertNotSame([], GeoInspeksiController::peringatan());

        GeoInspeksi::create([
            'company_id' => $this->company->id, 'geo_lereng_id' => $l->id, 'waktu' => '2026-08-30 20:00',
            'pemeriksa' => 'Pengawas Zona', 'jawaban' => [], 'skor' => 100,
        ]);
        $this->assertSame([], GeoInspeksiController::peringatan());
    }

    public function test_kim_yang_habis_kemarin_tidak_berlaku_pagi_ini(): void
    {
        // 06.00 WITA = 22.00 UTC kemarin: ujung hari UTC "kemarin" belum
        // lewat, jadi pembandingan saat menyebut KIM-nya masih berlaku.
        $this->jam('2026-08-15 06:00:00');
        $j = LedakJuru::create([
            'company_id' => $this->company->id, 'nama' => 'Juru Zona', 'nomor_kim' => 'KIM-Z', 'kelas' => 'kelas-1',
            'berlaku_sampai' => '2026-08-14', 'aktif' => true,
        ]);
        $this->assertFalse($j->berlakuPada());

        $j->update(['berlaku_sampai' => '2026-08-15']);
        $this->assertTrue($j->fresh()->berlakuPada());
    }
}
