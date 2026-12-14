<?php

namespace Tests\Feature;

use App\Http\Controllers\AngkutKelelahanController;
use App\Models\{AngkutKesiapan, AngkutLelah, Company, TindakLanjut, User};
use App\Models\Miners\{Pekerja, Permit, Simper};
use App\Support\Kelelahan;
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Angkutan tahap A (Update 76): kesiapan kerja operator dan kejadian
 * kelelahan.
 */
class AngkutKelelahanTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;
    private User $pengawas;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-08-31 08:00:00', Waktu::zona()));

        $this->company = Company::create(['name' => 'Tambang Uji']);
        $this->pengawas = User::factory()->create(['company_id' => $this->company->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function periksa(array $ubah = [])
    {
        return $this->actingAs($this->pengawas)->post(route('angkutan.kesiapan.simpan'), array_merge([
            'nama' => 'Operator Uji', 'shift' => '1', 'waktu' => '2026-08-31 05:30', 'bangun_pada' => '2026-08-31 04:00',
            'tidur_24' => 7, 'tidur_48' => 14, 'lama_shift_jam' => 12, 'kss' => 3, 'alkohol' => 'negatif',
            'pemeriksa' => 'Pengawas Uji',
        ], $ubah));
    }

    private function lelah(array $ubah = [])
    {
        return $this->actingAs($this->pengawas)->post(route('angkutan.lelah.simpan'), array_merge([
            'nama' => 'Operator Uji', 'waktu' => '2026-08-31 07:00', 'jenis' => 'menguap', 'sumber' => 'pengawas',
            'tindakan' => 'dihubungi', 'pencatat' => 'Pengawas Uji',
        ], $ubah));
    }

    /* ═══════════ penilaian ═══════════ */

    public function test_skor_mengikuti_model_tidur_dan_terjaga(): void
    {
        $periksa = Carbon::parse('2026-08-31 05:30', Waktu::zona());
        $nilai = fn (float $t24, float $t48, float $bangunJamLalu, int $kss = 3, array $lain = []) => Kelelahan::nilai(array_merge([
            'tidur_24' => $t24, 'tidur_48' => $t48, 'bangun_pada' => $periksa->copy()->subMinutes((int) ($bangunJamLalu * 60)),
            'lama_shift_jam' => 12, 'kss' => $kss,
        ], $lain), $periksa);

        $layak = $nilai(7, 14, 1.5);
        $this->assertSame(0, $layak['skor']);
        $this->assertSame('layak', $layak['hasil']);
        $this->assertEqualsWithDelta(13.5, $layak['terjaga'], 0.01);

        // Terjaga 13 jam pada akhir shift, tidur 48 jam hanya 12: satu poin.
        $this->assertSame(['skor' => 1, 'hasil' => 'pantau'], array_intersect_key($nilai(5, 12, 1), ['skor' => 0, 'hasil' => 0]));

        // (5−3)×4 + (12−9)×2 + (13−9)×1 = 18.
        $kurang = $nilai(3, 9, 1);
        $this->assertSame(18, $kurang['skor']);
        $this->assertSame('tidak-layak', $kurang['hasil']);
        $this->assertCount(3, $kurang['alasan']);

        $this->assertSame('tidak-layak', $nilai(8, 16, 1, 8)['hasil']);
        $this->assertSame('pantau', $nilai(8, 16, 1, 7)['hasil']);
        $this->assertSame('pantau', $nilai(8, 16, 1, 3, ['obat' => true])['hasil']);
        $this->assertSame('pantau', $nilai(8, 16, 1, 3, ['keluhan' => 'Pusing'])['hasil']);
        $this->assertSame('tidak-layak', $nilai(8, 16, 1, 3, ['alkohol' => 'positif'])['hasil']);
    }

    public function test_tindakan_minimum_naik_bila_berulang_atau_berat(): void
    {
        $this->assertSame(1, Kelelahan::tingkatMinimum(0, 'menguap'));
        $this->assertSame(2, Kelelahan::tingkatMinimum(0, 'microsleep'));
        $this->assertSame(2, Kelelahan::tingkatMinimum(1, 'menguap'));
        $this->assertSame(3, Kelelahan::tingkatMinimum(2, 'keluar-jalur'));
        $this->assertSame(3, Kelelahan::tingkatMinimum(0, 'menguap', true));
        $this->assertSame('istirahat', Kelelahan::tindakanUntuk(2));
    }

    public function test_tanggal_shift_malam_ikut_tanggal_mulainya(): void
    {
        $this->assertSame('2026-08-30', Kelelahan::tanggalShift(Carbon::parse('2026-08-31 02:30', Waktu::zona())));
        $this->assertSame('2026-08-31', Kelelahan::tanggalShift(Carbon::parse('2026-08-31 05:10', Waktu::zona())));
        $this->assertSame('1', Kelelahan::shiftPada(Carbon::parse('2026-08-31 05:10', Waktu::zona())));
        $this->assertSame('2', Kelelahan::shiftPada(Carbon::parse('2026-08-31 17:20', Waktu::zona())));
    }

    /* ═══════════ pemeriksaan kesiapan ═══════════ */

    public function test_pemeriksaan_layak_tersimpan_dengan_jam_setempat(): void
    {
        $this->periksa()->assertSessionHasNoErrors();

        $k = AngkutKesiapan::firstOrFail();
        $this->assertSame('layak', $k->hasil);
        $this->assertTrue($k->boleh_operasi);
        $this->assertNull($k->simper_ok);
        $this->assertSame('2026-08-31', $k->tanggal->toDateString());
        $this->assertSame('2026-08-31 05:30:00', $k->getRawOriginal('waktu'));
        $this->assertSame('operator uji', $k->kunci);
    }

    public function test_hasil_pantau_wajib_pengendalian(): void
    {
        $isi = ['tidur_24' => 5, 'tidur_48' => 12, 'bangun_pada' => '2026-08-31 04:30'];
        $this->periksa($isi)->assertSessionHasErrors('pengendalian');
        $this->assertSame(0, AngkutKesiapan::count());

        $this->periksa($isi + ['pengendalian' => ['kontak-radio']])->assertSessionHasNoErrors();
        $k = AngkutKesiapan::firstOrFail();
        $this->assertSame('pantau', $k->hasil);
        $this->assertSame(1, $k->skor);
        $this->assertSame(['kontak-radio'], $k->pengendalian);
    }

    public function test_tidak_layak_wajib_keputusan(): void
    {
        $isi = ['tidur_24' => 3, 'tidur_48' => 9, 'bangun_pada' => '2026-08-31 04:30'];
        $this->periksa($isi)->assertSessionHasErrors('keputusan');

        $this->periksa($isi + ['keputusan' => 'tugas-lain'])->assertSessionHasNoErrors();
        $k = AngkutKesiapan::firstOrFail();
        $this->assertSame('tidak-layak', $k->hasil);
        $this->assertFalse($k->boleh_operasi);
        $this->assertSame('tugas-lain', $k->keputusan);
    }

    public function test_isian_yang_mustahil_ditolak(): void
    {
        $this->periksa(['tidur_24' => 8, 'tidur_48' => 6])->assertSessionHasErrors('tidur_48');
        $this->periksa(['bangun_pada' => '2026-08-31 06:00'])->assertSessionHasErrors('bangun_pada');
        $this->periksa(['bangun_pada' => '2026-08-28 06:00'])->assertSessionHasErrors('bangun_pada');
        $this->periksa(['waktu' => '2026-08-31 09:30'])->assertSessionHasErrors('waktu');
        $this->assertSame(0, AngkutKesiapan::count());
    }

    public function test_alkohol_positif_membuat_tindak_lanjut(): void
    {
        $this->periksa(['alkohol' => 'positif', 'keputusan' => 'pulang'])->assertSessionHasNoErrors();

        $k = AngkutKesiapan::firstOrFail();
        $this->assertSame('tidak-layak', $k->hasil);
        $this->assertTrue(TindakLanjut::where('kode_pemicu', 'alkohol-positif-'.$k->id)->where('prioritas', 'tinggi')->exists());
    }

    public function test_mode_ketat_simper(): void
    {
        $bersimper = $this->pekerja('Operator Bersimper');
        $permit = Permit::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'pekerja_id' => $bersimper->id, 'no_registrasi' => 'MP-UJI-1',
            'tanggal' => now()->startOfDay(), 'status' => 'terbit',
        ]);
        Simper::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'pekerja_id' => $bersimper->id, 'permit_id' => $permit->id,
            'no_simper' => 'SP-UJI-1', 'tanggal' => now()->startOfDay(), 'kelas' => array_key_first(Simper::KELAS),
            'status' => 'terbit', 'simpol_berlaku_sampai' => now()->addYear()->startOfDay(),
        ]);
        $tanpa = $this->pekerja('Operator Tanpa Simper');

        $this->actingAs($this->pengawas);
        $this->assertTrue(AngkutKelelahanController::modeKetat());

        // Nama ketikan tidak lagi diterima.
        $this->periksa()->assertSessionHasErrors('mnr_pekerja_id');

        // Tidur cukup tetapi tanpa SIMPER: tidak boleh mengoperasikan unit.
        $this->periksa(['mnr_pekerja_id' => $tanpa->id])->assertSessionHasErrors('keputusan');
        $this->periksa(['mnr_pekerja_id' => $tanpa->id, 'keputusan' => 'tugas-lain'])->assertSessionHasNoErrors();
        $k = AngkutKesiapan::where('mnr_pekerja_id', $tanpa->id)->firstOrFail();
        $this->assertSame('layak', $k->hasil);
        $this->assertFalse($k->simper_ok);
        $this->assertFalse($k->boleh_operasi);
        $this->assertSame('Operator Tanpa Simper', $k->nama);

        $this->periksa(['mnr_pekerja_id' => $bersimper->id])->assertSessionHasNoErrors();
        $k = AngkutKesiapan::where('mnr_pekerja_id', $bersimper->id)->firstOrFail();
        $this->assertTrue($k->simper_ok);
        $this->assertTrue($k->boleh_operasi);

        $this->get(route('angkutan.kesiapan'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('opsi.ketat', true)->has('pekerja', 1)->where('pekerja.0.berlaku', true));
    }

    /* ═══════════ kejadian kelelahan ═══════════ */

    public function test_tindakan_kejadian_naik_bila_berulang(): void
    {
        $this->lelah(['waktu' => '2026-08-31 03:00'])->assertSessionHasNoErrors();

        // Kejadian kedua dalam 12 jam: teguran radio tidak cukup lagi.
        $this->lelah()->assertSessionHasErrors('tindakan');
        $this->lelah(['tindakan' => 'istirahat'])->assertSessionHasNoErrors();
        $this->assertSame(2, AngkutLelah::latest('id')->first()->tingkat_minimum);

        // Microsleep pada operator lain pun tidak cukup ditegur.
        $this->lelah(['nama' => 'Operator Lain', 'jenis' => 'microsleep'])->assertSessionHasErrors('tindakan');
        $this->assertSame(2, AngkutLelah::count());
    }

    public function test_operator_tidak_layak_yang_tetap_bekerja_dihentikan_dan_diperingatkan(): void
    {
        $this->periksa(['tidur_24' => 3, 'tidur_48' => 9, 'keputusan' => 'tugas-lain'])->assertSessionHasNoErrors();
        $k = AngkutKesiapan::firstOrFail();

        $this->lelah(['jenis' => 'menguap', 'tindakan' => 'istirahat'])->assertSessionHasErrors('tindakan');
        $this->lelah(['nama' => '  operator   UJI ', 'jenis' => 'menguap', 'tindakan' => 'berhenti'])->assertSessionHasNoErrors();

        $l = AngkutLelah::firstOrFail();
        $this->assertSame($k->id, $l->angkut_kesiapan_id);
        $this->assertSame(3, $l->tingkat_minimum);
        $this->assertTrue(TindakLanjut::where('kode_pemicu', 'lelah-berhenti-'.$l->id)->exists());

        $this->get(route('angkutan.index'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('alerts', fn ($a) => collect($a)->contains(fn ($x) => $x['kode'] === 'lelah-tak-layak-'.$l->id && $x['level'] === 'tinggi')));
    }

    public function test_kejadian_berulang_30_hari_diperingatkan(): void
    {
        foreach ([2, 9, 20] as $hari) {
            AngkutLelah::create([
                'company_id' => $this->company->id, 'nama' => 'Operator Lelah', 'kunci' => 'operator lelah',
                'waktu' => Waktu::kini()->subDays($hari)->setTime(3, 15), 'jenis' => 'menguap', 'sumber' => 'sistem',
                'tindakan' => 'dihubungi', 'tingkat' => 1, 'tingkat_minimum' => 1, 'pencatat' => 'Uji',
            ]);
        }

        $this->actingAs($this->pengawas)->get(route('angkutan.kesiapan'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Angkutan/Kesiapan')
            ->where('alerts', fn ($a) => collect($a)->contains(fn ($x) => str_starts_with($x['kode'], 'lelah-berulang-')))
            ->where('grafik.berulang.0.nama', 'Operator Lelah')
            ->where('grafik.berulang.0.n', 3)
            ->where('grafik.perJam.3', 3)
            ->has('grafik.tren', 30));
    }

    /* ═══════════ halaman ═══════════ */

    public function test_halaman_meringkas_pemeriksaan_terkini_per_operator(): void
    {
        // Diperiksa ulang sesudah istirahat: yang dihitung pemeriksaan terakhir.
        $this->periksa(['tidur_24' => 3, 'tidur_48' => 9, 'keputusan' => 'istirahat', 'waktu' => '2026-08-31 05:00', 'bangun_pada' => '2026-08-31 04:00'])->assertSessionHasNoErrors();
        $this->periksa(['nama' => 'Operator Uji', 'waktu' => '2026-08-31 07:30', 'bangun_pada' => '2026-08-31 04:00', 'tidur_24' => 6, 'tidur_48' => 17])->assertSessionHasNoErrors();
        $this->periksa(['nama' => 'Operator Kedua'])->assertSessionHasNoErrors();

        $this->get(route('angkutan.kesiapan', ['tanggal' => '2026-08-31']))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Angkutan/Kesiapan')
            ->where('tanggal', '2026-08-31')
            ->where('ringkas.diperiksa', 2)
            ->where('ringkas.tidakLayak', 0)
            ->where('ringkas.unit', null)
            ->has('periksa', 3)
            ->where('periksa.2.diganti', true)
            ->has('grafik.perJam', 24)
            ->where('opsi.ketat', false));
    }

    public function test_hapus_hanya_administrator(): void
    {
        $this->periksa()->assertSessionHasNoErrors();
        $k = AngkutKesiapan::firstOrFail();

        $this->actingAs($this->pengawas)->delete(route('angkutan.kesiapan.hapus', $k))->assertForbidden();

        $admin = User::factory()->create(['company_id' => $this->company->id, 'is_admin' => true]);
        $this->actingAs($admin)->delete(route('angkutan.kesiapan.hapus', $k))->assertRedirect();
        $this->assertSame(0, AngkutKesiapan::count());
    }

    private function pekerja(string $nama): Pekerja
    {
        return Pekerja::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'nama' => $nama, 'nik' => 'NIK-'.uniqid(), 'status' => 'aktif',
        ]);
    }
}
