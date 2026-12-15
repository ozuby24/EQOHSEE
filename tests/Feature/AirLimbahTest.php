<?php

namespace Tests\Feature;

use App\Models\AirLaporan;
use App\Models\AirPapan;
use App\Models\AirPelampauan;
use App\Models\AirPenaatan;
use App\Models\AirPenaatanBaku;
use App\Models\Company;
use App\Models\LingkunganPantau;
use App\Models\LingkunganParameter;
use App\Models\LingkunganTitik;
use App\Models\User;
use App\Models\WaterLog;
use App\Models\WaterSump;
use App\Support\AirLimbah;
use App\Support\Alur;
use App\Support\DataContoh;
use App\Support\LimbahB3;
use App\Support\PeringatanAir;
use App\Support\PeringatanAirLimbah;
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Penaatan air limbah (Update 84): status persetujuan teknis dan SLO,
 * pH dan debit harian dari catatan penirisan, uji laboratorium bulanan,
 * beban pencemaran, pelampauan dan laporan triwulan (Kepmen LH 113/2003
 * Pasal 3, 8, dan 10; Permen LHK 5/2021 Pasal 18 ayat (2)), peringatan,
 * papan status penirisan, batas perusahaan, dan data contohnya.
 */
class AirLimbahTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-08-20 09:00:00', Waktu::zona()));
        $this->c = Company::create(['name' => 'PT Uji Air Limbah']);
        $this->admin = User::factory()->create(['company_id' => $this->c->id, 'is_admin' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /* ═══════════ bahan uji ═══════════ */

    private function pengguna(array $isi = [], ?Company $c = null): User
    {
        return User::factory()->create($isi + ['company_id' => ($c ?? $this->c)->id]);
    }

    private function parameter(string $kode, string $satuan = 'mg/L', string $media = 'air'): LingkunganParameter
    {
        return LingkunganParameter::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'kode' => $kode, 'nama' => 'Parameter '.$kode, 'media' => $media,
            'satuan' => $satuan, 'acuan' => 'Baku mutu uji', 'aktif' => true,
        ]);
    }

    private function titik(string $kode, string $media = 'air'): LingkunganTitik
    {
        return LingkunganTitik::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'kode' => $kode, 'nama' => 'Titik '.$kode,
            'media' => $media, 'jenis' => 'penaatan', 'aktif' => true,
        ]);
    }

    private function kolam(string $kode = 'KP-01', array $isi = [], ?int $perusahaan = null): WaterSump
    {
        return WaterSump::withoutGlobalScopes()->create($isi + [
            'company_id' => $perusahaan ?? $this->c->id, 'kode' => $kode, 'nama' => 'Kolam '.$kode, 'jenis' => 'settling_pond',
            'kapasitas_m3' => 10_000, 'luas_tangkapan_ha' => 20, 'koefisien_limpasan' => 0.8, 'status' => 'aktif',
        ]);
    }

    /** Persetujuan teknis 10-01-2026 dengan SLO 15-06-2026 dan debit maksimum 6.000 m3/hari, kecuali diganti. */
    private function penaatan(LingkunganTitik $t, ?WaterSump $k = null, array $isi = []): AirPenaatan
    {
        return AirPenaatan::withoutGlobalScopes()->create($isi + [
            'company_id' => $t->company_id, 'titik_id' => $t->id, 'water_sump_id' => $k?->id, 'kegiatan' => 'penambangan',
            'jenis_izin' => 'pertek', 'izin_nomor' => 'PERTEK/UJI/1', 'izin_tanggal' => '2026-01-10',
            'uji_coba_sampai' => '2026-07-10', 'slo_nomor' => 'SLO/UJI/1', 'slo_tanggal' => '2026-06-15',
            'debit_maks_m3_hari' => 6000, 'aktif' => true,
        ]);
    }

    private function baku(AirPenaatan $p, LingkunganParameter $par, ?float $min, ?float $maks, ?float $beban = null): AirPenaatanBaku
    {
        return AirPenaatanBaku::withoutGlobalScopes()->create([
            'company_id' => $p->company_id, 'penaatan_id' => $p->id, 'parameter_id' => $par->id,
            'kadar_min' => $min, 'kadar_maks' => $maks, 'beban_maks_kg_hari' => $beban, 'acuan' => AirLimbah::ACUAN_KEPMEN['penambangan'],
        ]);
    }

    private function catat(WaterSump $k, string $tanggal, float $keluar, ?float $ph, string $status = Alur::DISETUJUI, array $isi = []): WaterLog
    {
        $l = WaterLog::withoutGlobalScopes()->create($isi + [
            'company_id' => $k->company_id, 'water_sump_id' => $k->id, 'tanggal' => $tanggal,
            'curah_hujan_mm' => 12, 'volume_m3' => 4000, 'debit_masuk_m3' => $keluar, 'debit_keluar_m3' => $keluar,
            'jam_pompa' => 0, 'energi_kwh' => 0, 'ph' => $ph,
        ]);
        if ($status !== Alur::DRAF) $l->forceFill(['status' => $status])->save();

        return $l;
    }

    private function uji(LingkunganTitik $t, LingkunganParameter $par, string $tanggal, float $nilai, string $status = Alur::DISETUJUI): LingkunganPantau
    {
        $x = LingkunganPantau::withoutGlobalScopes()->create([
            'company_id' => $t->company_id, 'lingkungan_parameter_id' => $par->id, 'titik_id' => $t->id,
            'titik' => $t->label(), 'tanggal' => $tanggal, 'nilai' => $nilai,
        ]);
        if ($status !== Alur::DRAF) $x->forceFill(['status' => $status])->save();

        return $x;
    }

    /**
     * Titik OUT-01 di saluran keluar kolam KP-01 dengan baku pH 6 sampai 9
     * dan TSS maks 400 mg/L (beban maks 2.400 kg/hari).
     *
     * @return array{0:AirPenaatan,1:LingkunganTitik,2:WaterSump,3:LingkunganParameter,4:LingkunganParameter}
     */
    private function siapkan(): array
    {
        $ph = $this->parameter('PH', '-');
        $tss = $this->parameter('TSS');
        $t = $this->titik('OUT-01');
        $k = $this->kolam();
        $p = $this->penaatan($t, $k);
        $this->baku($p, $ph, 6.0, 9.0);
        $this->baku($p, $tss, null, 400.0, 2400.0);

        return [$p, $t, $k, $ph, $tss];
    }

    private function susun(string $awal, string $akhir): array
    {
        return AirLimbah::susun(AirLimbah::titik($this->c->id), $awal, $akhir, '2026-08-20', $this->c->id);
    }

    private function peringatan(?int $perusahaan = null): Collection
    {
        return collect(PeringatanAirLimbah::susun($perusahaan ?? $this->c->id))->keyBy('kode');
    }

    /* ═══════════ aturan ═══════════ */

    public function test_status_persetujuan_pembuangan(): void
    {
        $s = fn (array $isi) => AirLimbah::statusIzin(new AirPenaatan($isi + ['kegiatan' => 'penambangan']), '2026-08-20');
        $pertek = ['jenis_izin' => 'pertek', 'izin_nomor' => 'PERTEK/1', 'izin_tanggal' => '2026-01-10'];
        $lama = ['jenis_izin' => 'izin_lama', 'izin_nomor' => 'IPLC/1', 'izin_tanggal' => '2021-01-04'];

        $x = $s(['jenis_izin' => 'pertek']);
        $this->assertSame(['tanpa_izin', false], [$x['kode'], $x['boleh']]);

        $x = $s($lama + ['izin_berlaku_sampai' => '2026-08-01']);
        $this->assertSame(['kedaluwarsa', false, -19, '2026-08-02'], [$x['kode'], $x['boleh'], $x['sisa'], $x['sejak']]);

        $x = $s($lama + ['izin_berlaku_sampai' => '2026-09-10']);
        $this->assertSame(['berlaku', true, 21], [$x['kode'], $x['boleh'], $x['sisa']]);

        $x = $s($pertek + ['uji_coba_sampai' => '2026-07-10', 'slo_nomor' => 'SLO/1', 'slo_tanggal' => '2026-07-01']);
        $this->assertSame(['slo', true], [$x['kode'], $x['boleh']]);

        // SLO yang bertanggal sesudah hari ini belum terbit; masa uji coba masih berjalan.
        $x = $s($pertek + ['uji_coba_sampai' => '2026-08-30', 'slo_nomor' => 'SLO/1', 'slo_tanggal' => '2026-08-25']);
        $this->assertSame(['uji_coba', true, 10], [$x['kode'], $x['boleh'], $x['sisa']]);

        $x = $s($pertek + ['uji_coba_sampai' => '2026-08-20']);
        $this->assertSame(['uji_coba', true, 0], [$x['kode'], $x['boleh'], $x['sisa']]);

        // Uji coba berakhir tanpa SLO: pembuangan dihentikan sejak hari berikutnya.
        $x = $s($pertek + ['uji_coba_sampai' => '2026-08-19']);
        $this->assertSame(['tertahan', false, -1, '2026-08-20'], [$x['kode'], $x['boleh'], $x['sisa'], $x['sejak']]);
        $this->assertStringContainsString('Pasal 18 ayat (2)', $x['ket']);

        $x = $s($pertek);
        $this->assertSame(['belum_slo', false], [$x['kode'], $x['boleh']]);
    }

    public function test_aturan_baku_beban_dan_triwulan(): void
    {
        $this->assertTrue(AirLimbah::lampau(6.0, 9.0, 5.9));
        $this->assertFalse(AirLimbah::lampau(6.0, 9.0, 9.0));
        $this->assertTrue(AirLimbah::lampau(null, 400.0, 400.5));
        $this->assertFalse(AirLimbah::lampau(null, 400.0, null));

        $this->assertSame('6 sampai 9', AirLimbah::batasLabel(6.0, 9.0, '-'));
        $this->assertSame('maks 400 mg/L', AirLimbah::batasLabel(null, 400.0, 'mg/L'));
        $this->assertSame('min 0,5 mg/L', AirLimbah::batasLabel(0.5, null, 'mg/L'));

        // Beban = kadar (mg/L) x debit (m3/hari) / 1000, dalam kg/hari.
        $this->assertSame(2400.0, AirLimbah::beban(400.0, 6000.0));
        $this->assertNull(AirLimbah::beban(400.0, null));
        $this->assertSame(69.44, AirLimbah::literPerDetik(6000.0));
        $this->assertTrue(AirLimbah::bermassa('mg/L'));
        $this->assertTrue(AirLimbah::bermassa('mg / l'));
        $this->assertFalse(AirLimbah::bermassa('-'));
        $this->assertFalse(AirLimbah::bermassa('NTU'));

        $this->assertSame(['2026-07-01', '2026-09-30'], array_map(fn (Carbon $t) => $t->toDateString(), AirLimbah::triwulan(2026, 3)));
        $this->assertSame(['2026-01-01', '2026-03-31'], array_map(fn (Carbon $t) => $t->toDateString(), AirLimbah::triwulan(2026, 1)));
        $this->assertSame([2025, 4], AirLimbah::triwulanLalu(Carbon::parse('2026-02-10', Waktu::zona())));
        $this->assertSame([2026, 2], AirLimbah::triwulanLalu(Carbon::parse('2026-08-20', Waktu::zona())));
        $this->assertSame('Triwulan III (Juli sampai September) 2026', AirLimbah::namaTriwulan(2026, 3));

        // Triwulan yang belum dimulai jatuh ke triwulan berjalan.
        $hari = LimbahB3::hari(Waktu::kini());
        $this->assertSame([2026, 3], AirLimbah::periode(2026, 4, $hari));
        $this->assertSame([2026, 2], AirLimbah::periode('2026', '2', $hari));
        $this->assertSame([2025, 4], AirLimbah::periode(2025, null, $hari));
        $this->assertCount(8, AirLimbah::triwulanOpsi($hari));

        // Lampiran Kepmen LH 113/2003: TSS pengolahan lebih ketat daripada penambangan.
        $this->assertSame(400.0, AirLimbah::BAKU_KEPMEN['penambangan']['TSS'][3]);
        $this->assertSame(200.0, AirLimbah::BAKU_KEPMEN['pengolahan']['TSS'][3]);
    }

    /* ═══════════ penaatan satu triwulan ═══════════ */

    public function test_penaatan_harian_lab_beban_dan_temuan(): void
    {
        [$p, $t, $k, $ph, $tss] = $this->siapkan();

        $this->catat($k, '2026-07-01', 5000, 7.0);
        $l2 = $this->catat($k, '2026-07-02', 6500, 7.2);      // debit melampaui 6.000 m3/hari
        $l3 = $this->catat($k, '2026-07-03', 4000, 5.5);      // pH di bawah 6
        $this->catat($k, '2026-07-04', 3000, null);           // membuang tanpa pH
        $this->catat($k, '2026-07-05', 0, null);              // tidak membuang
        $this->catat($k, '2026-07-06', 5000, 7.0, Alur::DIAJUKAN);
        $this->catat($k, '2026-07-07', 9000, 4.0, Alur::DITOLAK);

        $a = $this->uji($t, $tss, '2026-07-01', 450.0);       // kadar melampaui
        $b = $this->uji($t, $tss, '2026-07-02', 380.0);       // kadar memenuhi, beban 2.470 kg/hari melampaui
        $this->uji($t, $ph, '2026-07-01', 7.5);
        $this->uji($t, $tss, '2026-07-03', 900.0, Alur::DITOLAK);

        $data = $this->susun('2026-07-01', '2026-09-30');
        $x = $data['titik'][0];
        $h = $x['harian'];

        $this->assertSame('slo', $x['izin']['kode']);
        $this->assertSame([51, 5, 1, 45], [$h['hari'], $h['tercatat'], $h['menunggu'], $h['kosong']],
            'Hari tanpa catatan dihitung sampai hari ini; catatan yang ditolak tidak mengisi hari.');
        $this->assertSame([4, 1, 1, 1, 1], [$h['membuang'], $h['tanpaPh'], $h['phLampau'], $h['debitLampau'], $h['hariTaat']]);
        $this->assertSame([25.0, 18500.0, 6500.0, 4625.0], [$h['ketaatan'], $h['volume'], $h['debitMaks'], $h['debitRata']]);
        $this->assertSame([5.5, 7.2], [$h['phMin'], $h['phMaks']]);

        $lab = collect($x['lab'])->keyBy('kode');
        $this->assertSame([2, 1, 1, 2470.0, 415.0], [
            $lab['TSS']['uji'], $lab['TSS']['lampau'], $lab['TSS']['bebanLampau'], $lab['TSS']['bebanTertinggi'], $lab['TSS']['rata'],
        ], 'Hasil uji yang ditolak tidak ikut dihitung.');
        $this->assertSame(7677.5, $lab['TSS']['bebanBulan']['total'], 'Beban Juli = rata-rata kadar 415 mg/L x 18.500 m3 / 1000.');
        $this->assertTrue($lab['TSS']['bebanBulan']['lengkap']);
        $this->assertFalse($lab['PH']['bermassa']);
        $this->assertNull($lab['PH']['bebanBulan']);
        $this->assertSame([2, 2], [$x['cakupan']['wajib'], $x['cakupan']['terpenuhi']]);
        $this->assertSame(66.7, $x['ketaatanLab']);

        // Temuan terbaru lebih dulu; pada tanggal yang sama urut menurut kuncinya.
        $this->assertSame(
            ['harian:'.$l3->id.':PH', 'beban:'.$b->id, 'debit:'.$l2->id, 'lab:'.$a->id],
            array_column($x['temuan'], 'kunci'),
        );
        $beban = collect($x['temuan'])->firstWhere('jenis', 'beban');
        $this->assertSame([2470.0, 'maks 2.400 kg/hari', 'kg/hari'], [$beban['nilai'], $beban['batas'], $beban['satuan']]);
        $harian = collect($x['temuan'])->firstWhere('jenis', 'harian');
        $this->assertSame([5.5, '6 sampai 9', 12.0], [$harian['nilai'], $harian['batas'], $harian['curahHujan']]);

        $r = $data['ringkas'];
        $this->assertSame([1, 0, 4, 1, 25.0, 3, 1, 66.7, 4, 0, 0], [
            $r['titik'], $r['izinBermasalah'], $r['membuang'], $r['tanpaPh'], $r['ketaatanHarian'],
            $r['ujiSah'], $r['ujiLampau'], $r['ketaatanLab'], $r['temuan'], $r['dicatat'], $r['dilaporkan'],
        ]);

        // Pelampauan yang sudah dicatat dan dilaporkan ikut terhitung.
        AirPelampauan::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'penaatan_id' => $p->id, 'kunci' => 'debit:'.$l2->id, 'jenis' => 'debit',
            'tanggal' => '2026-07-02', 'nilai' => 6500, 'batas' => 'maks 6.000 m³/hari', 'satuan' => 'm³/hari',
            'penyebab' => 'cuaca', 'uraian' => 'Hujan lebat semalam.', 'tindakan' => 'Pemompaan pit ditahan.',
            'dilaporkan_pada' => '2026-07-03', 'nomor_surat' => 'S/AL/07/1',
        ]);
        $r = $this->susun('2026-07-01', '2026-09-30')['ringkas'];
        $this->assertSame([4, 1, 1], [$r['temuan'], $r['dicatat'], $r['dilaporkan']]);
    }

    /* ═══════════ titik dan baku mutu lewat formulir ═══════════ */

    public function test_daftarkan_titik_isi_baku_kepmen_dan_kelola_baku(): void
    {
        $ph = $this->parameter('PH', '-');
        $k = $this->kolam();
        $lama = LingkunganPantau::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'lingkungan_parameter_id' => $ph->id, 'titik' => 'out-01 ',
            'tanggal' => '2026-06-10', 'nilai' => 7.1,
        ]);
        $isian = [
            'kode' => 'OUT-01', 'nama' => 'Outlet KP-01', 'water_sump_id' => $k->id, 'kegiatan' => 'penambangan',
            'badan_air' => 'Sungai Uji', 'jenis_izin' => 'pertek', 'izin_nomor' => 'PERTEK/UJI/1', 'izin_tanggal' => '2026-01-10',
            'uji_coba_sampai' => '2026-07-10', 'slo_nomor' => 'SLO/UJI/1', 'slo_tanggal' => '2026-06-15',
            'debit_maks_m3_hari' => 6000, 'isi_kepmen' => true,
        ];

        $this->actingAs($this->pengguna())->post(route('air.limbah.simpan'), $isian)->assertForbidden();

        // SLO tidak dapat terbit sebelum persetujuan teknisnya.
        $this->actingAs($this->admin)->post(route('air.limbah.simpan'), ['slo_tanggal' => '2026-01-01'] + $isian)
            ->assertSessionHasErrors('slo_tanggal');

        $this->actingAs($this->admin)->post(route('air.limbah.simpan'), $isian)->assertSessionHasNoErrors()
            ->assertSessionHas('ok', fn ($v) => is_string($v) && str_contains($v, '4 baku mutu') && str_contains($v, '1 hasil uji lama'));

        $p = AirPenaatan::withoutGlobalScopes()->sole();
        $t = LingkunganTitik::withoutGlobalScopes()->where('kode', 'OUT-01')->sole();
        $this->assertSame([$t->id, $k->id, $this->c->id], [$p->titik_id, $p->water_sump_id, $p->company_id]);
        $this->assertSame(['air', 'penaatan', $this->c->id], [$t->media, $t->jenis, $t->company_id]);
        $this->assertSame($t->id, $lama->fresh()->titik_id, 'Hasil uji lama dengan teks titik yang sama ikut ditautkan.');

        $baku = AirPenaatanBaku::withoutGlobalScopes()->with('parameter')->get()->keyBy(fn (AirPenaatanBaku $b) => $b->parameter->kode);
        $this->assertEqualsCanonicalizing(['FE', 'MN', 'PH', 'TSS'], $baku->keys()->all());
        $this->assertSame($ph->id, $baku['PH']->parameter_id, 'Parameter pH perusahaan dipakai, tidak dibuat ulang.');
        $this->assertSame([6.0, 9.0], [$baku['PH']->kadar_min, $baku['PH']->kadar_maks]);
        $this->assertSame([400.0, 'mg/L', $this->c->id], [$baku['TSS']->kadar_maks, $baku['TSS']->parameter->satuan, $baku['TSS']->parameter->company_id]);

        // Titik yang sama tidak dapat didaftarkan dua kali, kodenya tidak boleh bentrok, dan medianya harus air.
        $this->actingAs($this->admin)->post(route('air.limbah.simpan'), ['titik_id' => $t->id] + $isian)->assertSessionHasErrors('titik_id');
        $this->actingAs($this->admin)->post(route('air.limbah.simpan'), $isian)->assertSessionHasErrors('kode');
        $udara = $this->titik('UD-01', 'udara');
        $this->actingAs($this->admin)->post(route('air.limbah.simpan'), ['titik_id' => $udara->id] + $isian)->assertSessionHasErrors('titik_id');
        $this->assertSame(1, AirPenaatan::withoutGlobalScopes()->count());

        // Mengisi ulang dari Lampiran tidak menimpa baris yang sudah ada.
        $this->actingAs($this->admin)->post(route('air.limbah.baku.kepmen', $p))
            ->assertSessionHas('ok', fn ($v) => is_string($v) && str_contains($v, 'tidak ada yang diubah'));
        $this->assertSame(4, AirPenaatanBaku::withoutGlobalScopes()->count());

        $tss = $baku['TSS']->parameter;
        $simpan = fn (array $isi) => $this->actingAs($this->admin)->post(route('air.limbah.baku.simpan', $p), $isi);
        $simpan(['parameter_id' => $ph->id, 'kadar_min' => 6, 'kadar_maks' => 9, 'beban_maks_kg_hari' => 10])->assertSessionHasErrors('beban_maks_kg_hari');
        $simpan(['parameter_id' => $tss->id, 'kadar_min' => 500, 'kadar_maks' => 300])->assertSessionHasErrors('kadar_min');
        $simpan(['parameter_id' => $tss->id])->assertSessionHasErrors('kadar_maks');
        $simpan(['parameter_id' => $this->parameter('DEBU', 'ug/Nm3', 'udara')->id, 'kadar_maks' => 230])->assertSessionHasErrors('parameter_id');

        // Persetujuan teknis boleh lebih ketat daripada Lampiran.
        $simpan(['parameter_id' => $tss->id, 'kadar_maks' => 300, 'beban_maks_kg_hari' => 1800, 'acuan' => 'Persetujuan teknis PERTEK/UJI/1'])
            ->assertSessionHasNoErrors();
        $b = $baku['TSS']->fresh();
        $this->assertSame([300.0, 1800.0, 'Persetujuan teknis PERTEK/UJI/1'], [$b->kadar_maks, $b->beban_maks_kg_hari, $b->acuan]);
        $this->assertSame(4, AirPenaatanBaku::withoutGlobalScopes()->count());

        $this->actingAs($this->admin)->delete(route('air.limbah.baku.hapus', $baku['MN']))->assertRedirect();
        $this->assertSame(3, AirPenaatanBaku::withoutGlobalScopes()->count());

        // Izin pembuangan lama tidak mengenal uji coba dan SLO.
        $this->actingAs($this->admin)->put(route('air.limbah.ubah', $p), [
            'kegiatan' => 'penambangan', 'jenis_izin' => 'izin_lama', 'izin_nomor' => 'IPLC/UJI/7', 'izin_tanggal' => '2022-03-01',
            'izin_berlaku_sampai' => '2027-03-01', 'uji_coba_sampai' => '2026-07-10', 'slo_nomor' => 'SLO/UJI/1', 'slo_tanggal' => '2026-06-15',
            'water_sump_id' => $k->id, 'debit_maks_m3_hari' => 6000,
        ])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame(['izin_lama', null, null], [$p->jenis_izin, $p->uji_coba_sampai, $p->slo_nomor]);
        $this->assertSame('berlaku', AirLimbah::statusIzin($p, '2026-08-20')['kode']);

        // Titik penaatan tetap bermedia air walau diubah dari halaman titik pemantauan.
        $this->actingAs($this->admin)->put(route('lingkungan.titik.ubah', $t), [
            'kode' => 'OUT-01', 'nama' => 'Outlet KP-01', 'media' => 'udara', 'jenis' => 'penaatan',
        ])->assertSessionHasErrors('media');
        $this->assertSame('air', $t->fresh()->media);
    }

    /* ═══════════ pelampauan dan laporan triwulan ═══════════ */

    public function test_pelampauan_dicatat_lalu_laporan_triwulan(): void
    {
        [$p, $t, $k] = $this->siapkan();
        $l = $this->catat($k, '2026-05-10', 4000, 5.5);
        $kunci = 'harian:'.$l->id.':PH';
        $isi = [
            'penaatan_id' => $p->id, 'kunci' => $kunci, 'penyebab' => 'operasional',
            'uraian' => 'Pompa dosing kapur tersumbat sejak malam sebelumnya.',
            'tindakan' => 'Pompa dibersihkan dan kapur ditambahkan manual sampai pH pulih.',
        ];
        $laporan = ['tahun' => 2026, 'triwulan' => 2, 'tanggal_kirim' => '2026-07-08', 'nomor' => 'AL/2026/TW2', 'penerima' => 'Bupati Uji'];

        // Laporan triwulan menunggu seluruh pelampauannya dicatat.
        $this->actingAs($this->admin)->post(route('air.limbah.laporan.simpan'), $laporan)->assertSessionHasErrors('triwulan');

        $this->actingAs($this->pengguna())->post(route('air.limbah.pelampauan.simpan'), $isi)->assertForbidden();
        $this->actingAs($this->admin)->post(route('air.limbah.pelampauan.simpan'), ['dilaporkan_pada' => '2026-05-09', 'nomor_surat' => 'S/1'] + $isi)
            ->assertSessionHasErrors('dilaporkan_pada');
        $this->actingAs($this->admin)->post(route('air.limbah.pelampauan.simpan'), ['kunci' => 'harian:999999:PH'] + $isi)
            ->assertSessionHasErrors('kunci');
        $this->actingAs($this->admin)->post(route('air.limbah.pelampauan.simpan'), $isi)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('air.limbah.pelampauan.simpan'), $isi)->assertSessionHasErrors('kunci');

        // Nilai, batas, tanggal, dan curah hujan diambil dari datanya, bukan dari isian.
        $c = AirPelampauan::withoutGlobalScopes()->sole();
        $this->assertSame(['harian', '2026-05-10', 5.5, '6 sampai 9', 12.0, null],
            [$c->jenis, $c->tanggal->toDateString(), $c->nilai, $c->batas, $c->curah_hujan_mm, $c->dilaporkan_pada]);

        $this->actingAs($this->admin)->put(route('air.limbah.pelampauan.ubah', $c), [
            'penyebab' => 'keadaan', 'curah_hujan_mm' => 30, 'uraian' => $isi['uraian'], 'tindakan' => $isi['tindakan'],
            'dilaporkan_pada' => '2026-05-12', 'nomor_surat' => 'S/AL/05/1',
        ])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame(['keadaan', 30.0, '2026-05-12', 'S/AL/05/1'],
            [$c->penyebab, $c->curah_hujan_mm, $c->dilaporkan_pada->toDateString(), $c->nomor_surat]);

        $this->actingAs($this->admin)->post(route('air.limbah.laporan.simpan'), ['triwulan' => 3] + $laporan)->assertSessionHasErrors('triwulan');
        $this->actingAs($this->admin)->post(route('air.limbah.laporan.simpan'), ['tanggal_kirim' => '2026-06-29'] + $laporan)
            ->assertSessionHasErrors('tanggal_kirim');
        $this->actingAs($this->admin)->post(route('air.limbah.laporan.simpan'), $laporan)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('air.limbah.laporan.simpan'), $laporan)->assertSessionHasErrors('triwulan');

        $lap = AirLaporan::withoutGlobalScopes()->sole();
        $this->assertSame([$this->c->id, 2026, 2, '2026-07-08'], [$lap->company_id, $lap->tahun, $lap->triwulan, $lap->tanggal_kirim->toDateString()]);
        $r = $lap->ringkasan['ringkas'];
        $this->assertSame([1, 1, 1], [$r['temuan'], $r['dicatat'], $r['dilaporkan']]);
        $this->assertSame('keadaan', $lap->ringkasan['titik'][0]['temuan'][0]['penyebab']);

        $this->actingAs($this->pengguna())->get(route('air.limbah.laporan', ['tahun' => 2026, 'triwulan' => 2]))->assertOk()
            ->assertInertia(fn (Assert $x) => $x->component('Air/LaporanLimbah')
                ->where('periode.triwulan', 2)->where('periode.berakhir', true)
                ->has('temuan', 1)->where('temuan.0.kunci', $kunci)->where('temuan.0.catatan.penyebab', 'keadaan')
                ->where('laporan.nomor', 'AL/2026/TW2')->has('riwayat', 1)->where('bolehKelola', false));

        $this->actingAs($this->admin)->get(route('air.limbah.cetak', ['tahun' => 2026, 'triwulan' => 2]))->assertOk()
            ->assertInertia(fn (Assert $x) => $x->component('Print/LaporanAirLimbah')
                ->has('dok')->has('titik', 1)->where('ringkas.temuan', 1)->where('laporan.nomor', 'AL/2026/TW2'));
    }

    /* ═══════════ peringatan ═══════════ */

    public function test_peringatan_titik_persetujuan_kolam_dan_baku(): void
    {
        $this->kolam('SP-01');
        $this->assertTrue($this->peringatan()->has('airlimbah-tanpa-titik'));

        $t = $this->titik('OUT-01');
        $p = $this->penaatan($t, null, ['izin_nomor' => null, 'izin_tanggal' => null, 'uji_coba_sampai' => null, 'slo_nomor' => null, 'slo_tanggal' => null]);
        $a = $this->peringatan();
        $this->assertFalse($a->has('airlimbah-tanpa-titik'));
        $this->assertSame(PeringatanAir::TINGGI, $a['airlimbah-izin-'.$p->id]['level']);
        $this->assertTrue($a->has('airlimbah-kolam-'.$p->id));
        $this->assertTrue($a->has('airlimbah-baku-'.$p->id));
        $this->assertFalse($a->has('airlimbah-laporan'), 'Titik yang baru didaftarkan belum berkewajiban melapor triwulan lalu.');
        $a->each(fn (array $x) => $this->assertNotEmpty($x['saran']));

        // Uji coba yang segera berakhir diingatkan lebih awal.
        $p->update(['izin_nomor' => 'PERTEK/UJI/2', 'izin_tanggal' => '2026-08-01', 'uji_coba_sampai' => '2026-09-05']);
        $a = $this->peringatan();
        $this->assertSame(PeringatanAir::SEDANG, $a['airlimbah-izin-'.$p->id]['level']);
        $this->assertStringContainsString('16 hari', $a['airlimbah-izin-'.$p->id]['judul']);
    }

    public function test_peringatan_ph_uji_bulanan_pelampauan_dan_laporan(): void
    {
        [$p, $t, $k, $ph, $tss] = $this->siapkan();
        $l = $this->catat($k, '2026-05-10', 4000, 5.5);       // pelampauan triwulan lalu
        $this->catat($k, '2026-08-18', 5000, null);           // membuang tanpa pH

        $a = $this->peringatan();
        $this->assertFalse($a->has('airlimbah-izin-'.$p->id));
        $this->assertSame(PeringatanAir::SEDANG, $a['airlimbah-ph-'.$p->id]['level']);
        $this->assertSame(PeringatanAir::TINGGI, $a['airlimbah-lab-'.$p->id]['level']);
        $this->assertStringContainsString('TSS Jul 2026', $a['airlimbah-lab-'.$p->id]['ket']);
        $this->assertSame(PeringatanAir::TINGGI, $a['airlimbah-temuan-'.$p->id]['level']);
        $this->assertStringContainsString('PH 10-05-2026', $a['airlimbah-temuan-'.$p->id]['ket']);
        $this->assertSame(PeringatanAir::TINGGI, $a['airlimbah-laporan']['level'], 'Triwulan II berakhir 51 hari lalu.');
        $this->assertStringContainsString('Triwulan II', $a['airlimbah-laporan']['judul']);

        // Pelampauan dicatat tanpa surat, uji Juli masuk tetapi belum ditinjau, laporan triwulan II tercatat.
        AirPelampauan::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'penaatan_id' => $p->id, 'parameter_id' => $ph->id, 'kunci' => 'harian:'.$l->id.':PH',
            'jenis' => 'harian', 'tanggal' => '2026-05-10', 'nilai' => 5.5, 'batas' => '6 sampai 9', 'satuan' => '-',
            'penyebab' => 'operasional', 'uraian' => 'Pompa kapur tersumbat.', 'tindakan' => 'Pompa dibersihkan.',
        ]);
        $this->uji($t, $ph, '2026-07-15', 7.2, Alur::DIAJUKAN);
        $this->uji($t, $tss, '2026-07-15', 140.0, Alur::DIAJUKAN);
        AirLaporan::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'tahun' => 2026, 'triwulan' => 2, 'tanggal_kirim' => '2026-07-08', 'nomor' => 'AL/2026/TW2',
        ]);

        $a = $this->peringatan();
        $this->assertFalse($a->has('airlimbah-temuan-'.$p->id));
        $this->assertSame(PeringatanAir::SEDANG, $a['airlimbah-lapor-'.$p->id]['level']);
        $this->assertFalse($a->has('airlimbah-lab-'.$p->id));
        $this->assertStringStartsWith('2 hasil uji', $a['airlimbah-lab-tinjau-'.$p->id]['judul']);
        $this->assertFalse($a->has('airlimbah-laporan'));

        // Dasbor penirisan ikut memuat peringatan yang sama.
        $kode = collect($this->actingAs($this->admin)->get(route('air.index'))->assertOk()->viewData('page')['props']['alerts'])->pluck('kode');
        $this->assertTrue($kode->contains('airlimbah-lapor-'.$p->id));
        $this->assertTrue($kode->contains('airlimbah-ph-'.$p->id));
    }

    /* ═══════════ halaman dan papan status penirisan ═══════════ */

    public function test_status_kolam_untuk_papan(): void
    {
        $hari = LimbahB3::hari(Waktu::kini());
        $status = function (string $kode, float $volume, array $pompa, ?string $tanggal = '2026-08-19') use ($hari) {
            $k = $this->kolam($kode);
            foreach ($pompa as $i => $s) $k->pumps()->create(['nama' => 'P'.$i, 'kapasitas_m3_jam' => 500, 'status' => $s]);
            if ($tanggal) $this->catat($k, $tanggal, 500, 7.0, Alur::DISETUJUI, ['volume_m3' => $volume]);

            return PeringatanAir::statusKolam($k->fresh(), $hari);
        };

        $s = $status('K-1', 9000, ['siap']);
        $this->assertSame('siaga', $s['status']);
        $this->assertContains('Terisi 90 %', $s['alasan']);

        $s = $status('K-2', 4000, ['rusak']);
        $this->assertSame('siaga', $s['status'], 'Tanpa pompa siap jalan, kolam tidak dapat dikuras.');
        $this->assertContains('Tidak ada pompa siap jalan', $s['alasan']);

        $this->assertSame(['waspada', ['1 pompa rusak']], array_values(array_intersect_key($status('K-3', 4000, ['siap', 'rusak']), ['status' => 1, 'alasan' => 1])));
        $this->assertSame(['waspada', ['Catatan terakhir 16-08-2026']], array_values(array_intersect_key($status('K-4', 4000, ['siap'], '2026-08-16'), ['status' => 1, 'alasan' => 1])));
        $this->assertSame(['waspada', ['Belum ada catatan harian']], array_values(array_intersect_key($status('K-5', 4000, ['siap'], null), ['status' => 1, 'alasan' => 1])));
        $this->assertSame(['normal', 'NORMAL', []], array_values($status('K-6', 4000, ['siap'])));
    }

    public function test_halaman_dan_papan_status_penirisan_publik(): void
    {
        [$p, $t, $k, $ph, $tss] = $this->siapkan();
        $k->pumps()->create(['nama' => 'Pompa outlet', 'kapasitas_m3_jam' => 350, 'status' => 'siap']);
        $this->catat($k, '2026-08-19', 5200, 7.1);
        $this->uji($t, $tss, '2026-07-10', 120.0);

        // Catatan terakhir yang ditolak peninjau tidak menggambarkan keadaan kolam.
        $penuh = $this->kolam('KP-02', ['jenis' => 'sump']);
        $penuh->pumps()->create(['nama' => 'Pompa sump', 'kapasitas_m3_jam' => 500, 'status' => 'siap']);
        $this->catat($penuh, '2026-08-19', 800, null, Alur::DISETUJUI, ['volume_m3' => 9000]);
        $this->catat($penuh, '2026-08-20', 800, null, Alur::DITOLAK, ['volume_m3' => 1000]);

        $this->actingAs($this->pengguna())->get(route('air.limbah'))->assertOk()
            ->assertInertia(fn (Assert $x) => $x->component('Air/Penaatan')
                ->has('titik', 1)->where('titik.0.kode', 'OUT-01')->where('titik.0.izin.kode', 'slo')
                ->where('titik.0.debitMaksLdet', 69.44)->where('titik.0.penaatan.harian.membuang', 1)
                ->has('titik.0.baku', 2)->where('bolehKelola', false));

        $this->actingAs($this->pengguna())->post(route('air.papan.simpan'), ['nama' => 'Ruang kendali'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('air.papan.simpan'), ['nama' => 'Ruang kendali'])->assertSessionHasNoErrors();
        $papan = AirPapan::withoutGlobalScopes()->sole();
        $this->assertMatchesRegularExpression('/^[a-z0-9]{32}$/', $papan->token);
        $this->assertSame($this->c->id, $papan->company_id);

        $this->actingAs($this->admin)->get(route('air.papan'))->assertOk()
            ->assertInertia(fn (Assert $x) => $x->component('Air/Papan')
                ->has('papan', 1)->where('papan.0.url', route('air-publik.papan', $papan->token)));

        auth()->logout();
        $this->get(route('air-publik.papan', $papan->token))->assertOk()->assertInertia(fn (Assert $x) => $x
            ->component('Air/PapanPublik')
            ->where('papan.perusahaan', 'PT Uji Air Limbah')
            ->has('baris', 2)
            ->where('baris.0.kode', 'KP-02')->where('baris.0.status', 'siaga')->where('baris.0.terisi', 90)
            ->where('baris.1.kode', 'KP-01')->where('baris.1.status', 'normal')
            ->has('penaatan', 1)->where('penaatan.0.izin.boleh', true)->where('penaatan.0.ph.nilai', 7.1)
            ->where('penaatan.0.debit.lampau', false)
            ->where('penaatan.0.uji.1.kode', 'TSS')->where('penaatan.0.uji.1.nilai', 120));

        $papan->update(['aktif' => false]);
        $this->get(route('air-publik.papan', $papan->token))->assertNotFound();
        $this->get('/papan-air/'.str_repeat('a', 32))->assertNotFound();
    }

    /* ═══════════ batas perusahaan ═══════════ */

    public function test_perusahaan_lain_tidak_menjangkau_titik_penaatan(): void
    {
        [$p, $t, $k] = $this->siapkan();
        $l = $this->catat($k, '2026-05-10', 4000, 5.5);
        $lain = Company::create(['name' => 'PT Tambang Lain']);
        $ktt = $this->pengguna(['lms_role' => 'ktt'], $lain);

        $this->actingAs($ktt)->put(route('air.limbah.ubah', $p), ['kegiatan' => 'penambangan', 'jenis_izin' => 'pertek'])->assertNotFound();
        $this->actingAs($ktt)->post(route('air.limbah.baku.kepmen', $p))->assertNotFound();
        $this->actingAs($ktt)->post(route('air.limbah.pelampauan.simpan'), [
            'penaatan_id' => $p->id, 'kunci' => 'harian:'.$l->id.':PH', 'penyebab' => 'lain',
            'uraian' => 'Mencoba mencatat milik perusahaan lain.', 'tindakan' => 'Seharusnya ditolak validasi.',
        ])->assertSessionHasErrors('penaatan_id');
        $this->assertSame(0, AirPelampauan::withoutGlobalScopes()->count());

        $this->actingAs($ktt)->get(route('air.limbah'))->assertOk()
            ->assertInertia(fn (Assert $x) => $x->has('titik', 0)->has('kolam', 0)->where('bolehKelola', true));
        $this->actingAs($ktt)->post(route('air.limbah.simpan'), [
            'kode' => 'LN-01', 'nama' => 'Outlet lain', 'kegiatan' => 'penambangan', 'jenis_izin' => 'pertek', 'water_sump_id' => $k->id,
        ])->assertSessionHasErrors('water_sump_id');
        $this->assertSame(1, AirPenaatan::withoutGlobalScopes()->count());

        // Papan publik perusahaan lain hanya memuat kolam miliknya sendiri.
        $this->kolam('LN-KP', [], $lain->id);
        $papan = AirPapan::withoutGlobalScopes()->create(['company_id' => $lain->id, 'nama' => 'Pos lain', 'aktif' => true]);
        auth()->logout();
        $this->get(route('air-publik.papan', $papan->token))->assertOk()
            ->assertInertia(fn (Assert $x) => $x->has('baris', 1)->where('baris.0.kode', 'LN-KP')->has('penaatan', 0));
    }

    /* ═══════════ data contoh ═══════════ */

    public function test_data_contoh_air_limbah(): void
    {
        $contoh = Company::create(['name' => 'PT Contoh Air Limbah', 'demo' => true]);
        User::factory()->create(['company_id' => $contoh->id]);
        $hasil = DataContoh::muat($contoh, User::factory()->create(['is_admin' => true]));
        $this->assertGreaterThan(0, $hasil['dibuat']['Air limbah']);

        $q = fn (string $kelas) => $kelas::withoutGlobalScopes()->where('company_id', $contoh->id);
        $sp = $q(AirPenaatan::class)->whereNotNull('water_sump_id')->sole();
        $ot = $q(AirPenaatan::class)->whereNull('water_sump_id')->sole();
        $this->assertSame(2, $q(AirPelampauan::class)->whereNotNull('dilaporkan_pada')->count());
        $this->assertSame(1, $q(AirPapan::class)->count());

        // Laporan triwulan II tersimpan bersama salinan ringkasnya: 89 dari 91 hari pembuangan taat.
        $lap = $q(AirLaporan::class)->sole();
        $this->assertSame([2026, 2], [$lap->tahun, $lap->triwulan]);
        $r = $lap->ringkasan['ringkas'];
        $this->assertSame([1, 91, 2, 2, 2], [$r['titik'], $r['membuang'], $r['temuan'], $r['dicatat'], $r['dilaporkan']]);
        $this->assertSame(97.8, $r['ketaatanHarian']);

        // Triwulan berjalan: satu hari debit melampaui yang belum dicatat dan dua hari terakhir tanpa pH.
        $data = AirLimbah::susun(AirLimbah::titik($contoh->id), '2026-07-01', '2026-09-30', '2026-08-20', $contoh->id);
        $per = collect($data['titik'])->keyBy('kode');
        $this->assertSame('slo', $per['SP-01']['izin']['kode']);
        $this->assertSame(2, $per['SP-01']['harian']['tanpaPh']);
        $this->assertSame(['debit'], array_column($per['SP-01']['temuan'], 'jenis'));
        $this->assertNull($per['SP-01']['temuan'][0]['catatan']);
        $this->assertSame(0, $per['SP-01']['ujiLampau']);
        $this->assertSame(['uji_coba', 20], [$per['OT-02']['izin']['kode'], $per['OT-02']['izin']['sisa']]);

        $a = $this->peringatan($contoh->id);
        $this->assertTrue($a->has('airlimbah-temuan-'.$sp->id));
        $this->assertTrue($a->has('airlimbah-ph-'.$sp->id));
        $this->assertFalse($a->has('airlimbah-lapor-'.$sp->id));
        $this->assertSame(PeringatanAir::SEDANG, $a['airlimbah-izin-'.$ot->id]['level']);
        $this->assertTrue($a->has('airlimbah-kolam-'.$ot->id));
        $this->assertFalse($a->has('airlimbah-laporan'));
    }
}
