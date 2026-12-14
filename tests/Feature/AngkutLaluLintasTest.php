<?php

namespace Tests\Feature;

use App\Models\{AngkutAlat, AngkutJalan, AngkutPapan, AngkutPelanggaran, AngkutSurvei, AngkutSurveiUkur, Company, User};
use App\Models\Miners\{Pekerja, Pelanggaran};
use App\Support\{LaluLintas, PeringatanLaluLintas, Waktu};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Angkutan tahap C (Update 78): survei kecepatan, pelanggaran lalu
 * lintas dengan tangga saran tindakan, pengajuan ke Riwayat Karyawan,
 * peringatan, dan papan status jalan publik.
 */
class AngkutLaluLintasTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;
    private User $pengawas;
    private AngkutJalan $hr;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-08-31 08:00:00', Waktu::zona()));

        $this->company = Company::create(['name' => 'Tambang Uji']);
        $this->pengawas = User::factory()->create(['company_id' => $this->company->id]);
        $this->hr = $this->jalan('HR-01', 40);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function jalan(string $kode, ?int $batas, string $status = 'buka', ?int $company = null): AngkutJalan
    {
        return AngkutJalan::withoutGlobalScopes()->create([
            'company_id' => $company ?? $this->company->id, 'kode' => $kode, 'nama' => "Ruas {$kode}", 'jenis' => 'angkut', 'arah' => 'dua',
            'batas_kecepatan_kmh' => $batas, 'status' => $status, 'status_alasan' => $status === 'buka' ? null : "Ruas {$kode} {$status}.",
        ]);
    }

    private function pekerja(string $nama): Pekerja
    {
        return Pekerja::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'nama' => $nama, 'nik' => 'NIK-'.uniqid(), 'status' => 'aktif',
        ]);
    }

    /** @param list<float|int|array{0:float|int,1:string}> $ukur kecepatan, atau [kecepatan, nama] */
    private function survei(AngkutJalan $j, array $ukur, array $ubah = [], ?User $u = null)
    {
        $baris = array_map(fn ($b) => is_array($b) ? ['kecepatan_kmh' => $b[0], 'nama' => $b[1]] : ['kecepatan_kmh' => $b], $ukur);

        return $this->actingAs($u ?? $this->pengawas)->post(route('angkutan.kecepatan.simpan'), array_merge([
            'angkut_jalan_id' => $j->id, 'waktu' => '2026-08-31 06:00', 'petugas' => 'Pengawas Uji', 'alat' => 'speed-gun',
            'lokasi' => 'KM 2', 'ukur' => $baris,
        ], $ubah));
    }

    private function catat(array $ubah = [], ?User $u = null)
    {
        return $this->actingAs($u ?? $this->pengawas)->post(route('angkutan.pelanggaran.simpan'), array_merge([
            'waktu' => '2026-08-30 10:00', 'nama' => 'Sudarmin', 'jenis' => 'jarak-iring', 'sumber' => 'pengawas',
            'tindakan' => 'sp1', 'pencatat' => 'Pengawas Uji', 'angkut_jalan_id' => $this->hr->id,
        ], $ubah));
    }

    /* ═══════════ hitungan ═══════════ */

    public function test_v85_dan_ringkasan_survei(): void
    {
        $this->assertSame(47.0, LaluLintas::v85(range(30, 50, 2)));
        $this->assertSame(40.0, LaluLintas::v85([40]));
        $this->assertSame(41.4, LaluLintas::v85([42, 38]));
        $this->assertNull(LaluLintas::v85([]));

        $s = LaluLintas::statistik([30, 35, 40, 46, 52], 40);
        $this->assertSame(5, $s['jumlah']);
        $this->assertSame(40.6, $s['rata']);
        $this->assertSame(48.4, $s['v85']);
        $this->assertSame(52.0, $s['maks']);
        // 46 dan 52 melampaui batas lebih dari toleransi 5 km/jam; 40 tidak.
        $this->assertSame(2, $s['lebih']);
        $this->assertSame(40, $s['persenLebih']);
    }

    public function test_tingkat_kecepatan_dan_tangga_saran(): void
    {
        $this->assertNull(LaluLintas::tingkatKecepatan(45, 40));
        $this->assertSame('ringan', LaluLintas::tingkatKecepatan(45.1, 40));
        $this->assertSame('ringan', LaluLintas::tingkatKecepatan(50, 40));
        $this->assertSame('sedang', LaluLintas::tingkatKecepatan(50.5, 40));
        $this->assertSame('sedang', LaluLintas::tingkatKecepatan(60, 40));
        $this->assertSame('berat', LaluLintas::tingkatKecepatan(61, 40));

        $this->assertSame('teguran', LaluLintas::saran('ringan', 0));
        $this->assertSame('sp1', LaluLintas::saran('ringan', 1));
        $this->assertSame('sp1', LaluLintas::saran('sedang', 0));
        $this->assertSame('sp2', LaluLintas::saran('berat', 0));
        $this->assertSame('sp3', LaluLintas::saran('berat', 5));
        $this->assertSame('sp3', LaluLintas::saran('ringan', 9));

        // Tindakan memakai kunci sanksi Riwayat Karyawan supaya dapat diajukan apa adanya.
        foreach (LaluLintas::TINDAKAN as $t) $this->assertArrayHasKey($t, Pelanggaran::SANKSI);
    }

    /* ═══════════ survei ═══════════ */

    public function test_survei_menyimpan_ringkasan_dan_mencatat_pelanggaran_bernama(): void
    {
        $bambang = $this->pekerja('Bambang Irawan');

        $this->survei($this->hr, [38, 44, [47, 'bambang  irawan'], [52, 'Orang Luar'], 60])->assertSessionHasNoErrors();

        $s = AngkutSurvei::withoutGlobalScopes()->firstOrFail();
        $this->assertEquals($this->company->id, $s->company_id);
        $this->assertSame('2026-08-31 06:00', $s->waktu->format('Y-m-d H:i'));
        $this->assertSame(40, $s->batas_kmh);
        $this->assertSame(5, $s->jumlah);
        $this->assertSame(48.2, $s->rata_kmh);
        $this->assertSame(55.2, $s->v85_kmh);
        $this->assertSame(60.0, $s->maks_kmh);
        $this->assertSame(3, $s->jumlah_lebih);
        $this->assertSame(5, AngkutSurveiUkur::withoutGlobalScopes()->count());
        $this->assertSame($bambang->id, AngkutSurveiUkur::withoutGlobalScopes()->where('kecepatan_kmh', 47)->value('mnr_pekerja_id'));

        // Hanya pembacaan bernama yang melanggar dicatat; 60 km/jam tanpa nama tidak.
        $this->assertSame(2, AngkutPelanggaran::withoutGlobalScopes()->count());
        $b = AngkutPelanggaran::withoutGlobalScopes()->where('kunci', 'bambang irawan')->firstOrFail();
        $this->assertSame('Bambang Irawan', $b->nama);
        $this->assertSame($bambang->id, $b->mnr_pekerja_id);
        $this->assertSame(['kecepatan', 'ringan', 'teguran', 'survei', 40], [$b->jenis, $b->tingkat, $b->tindakan, $b->sumber, $b->batas_kmh]);
        $this->assertNotNull($b->angkut_survei_ukur_id);

        $luar = AngkutPelanggaran::withoutGlobalScopes()->where('kunci', 'orang luar')->firstOrFail();
        $this->assertNull($luar->mnr_pekerja_id);
        $this->assertSame(['sedang', 'sp1'], [$luar->tingkat, $luar->tindakan_saran]);
    }

    public function test_survei_tanpa_batas_ditolak_dan_pencatatan_dapat_dimatikan(): void
    {
        $ak = $this->jalan('AK-01', null);

        $this->survei($ak, [30, 35])->assertSessionHasErrors('batas_kmh');
        $this->assertSame(0, AngkutSurvei::withoutGlobalScopes()->count());

        $this->survei($ak, [30, [52, 'Sudarmin']], ['batas_kmh' => 30, 'catat_pelanggaran' => false])->assertSessionHasNoErrors();
        $this->assertSame(30, AngkutSurvei::withoutGlobalScopes()->value('batas_kmh'));
        $this->assertSame(0, AngkutPelanggaran::withoutGlobalScopes()->count());

        $this->survei($this->hr, [])->assertSessionHasErrors('ukur');
        $this->survei($this->hr, [40], ['waktu' => '2026-08-31 09:00'])->assertSessionHasErrors('waktu');
    }

    /* ═══════════ pelanggaran ═══════════ */

    public function test_saran_naik_untuk_pelanggar_berulang_dan_tindakan_ringan_perlu_alasan(): void
    {
        $this->pekerja('Sudarmin');
        // Di luar jendela 90 hari: tidak ikut dihitung.
        AngkutPelanggaran::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'waktu' => '2026-05-01 10:00', 'nama' => 'Sudarmin', 'kunci' => 'sudarmin',
            'jenis' => 'rambu', 'tingkat' => 'ringan', 'tindakan' => 'teguran', 'tindakan_saran' => 'teguran',
            'sumber' => 'pengawas', 'pencatat' => 'Lama',
        ]);

        $this->catat(['waktu' => '2026-08-20 10:00'])->assertSessionHasNoErrors();
        $x = AngkutPelanggaran::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame(['sedang', 'sp1', 0], [$x->tingkat, $x->tindakan_saran, $x->sebelumnya]);
        $this->assertNotNull($x->mnr_pekerja_id);

        // Ringan, tetapi pelanggaran kedua: saran naik ke SP 1. Teguran perlu alasan.
        $this->catat(['waktu' => '2026-08-25 10:00', 'jenis' => 'rambu', 'tindakan' => 'teguran'])->assertSessionHasErrors('catatan');
        $this->catat(['waktu' => '2026-08-25 10:00', 'jenis' => 'rambu', 'tindakan' => 'teguran', 'catatan' => 'Rambu tertutup debu.'])
            ->assertSessionHasNoErrors();
        $x = AngkutPelanggaran::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame(['ringan', 'teguran', 'sp1', 1], [$x->tingkat, $x->tindakan, $x->tindakan_saran, $x->sebelumnya]);

        // Berat ditambah dua pelanggaran sebelumnya: SP 3, puncak tangga.
        $this->catat(['jenis' => 'mendahului', 'tindakan' => 'sp3'])->assertSessionHasNoErrors();
        $x = AngkutPelanggaran::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame(['berat', 'sp3', 2], [$x->tingkat, $x->tindakan_saran, $x->sebelumnya]);

        // Tingkat tidak boleh di bawah tingkat paling ringan jenisnya.
        $this->catat(['jenis' => 'mendahului', 'tingkat' => 'ringan', 'tindakan' => 'sp3'])->assertSessionHasErrors('tingkat');
    }

    public function test_pelanggaran_kecepatan_dinilai_dari_lebihannya(): void
    {
        $this->catat(['jenis' => 'kecepatan', 'kecepatan_kmh' => 44, 'tindakan' => 'teguran'])->assertSessionHasErrors('kecepatan_kmh');
        $this->catat(['jenis' => 'kecepatan', 'angkut_jalan_id' => null, 'kecepatan_kmh' => 70, 'tindakan' => 'teguran'])->assertSessionHasErrors('batas_kmh');
        $this->catat(['jenis' => 'kecepatan', 'tindakan' => 'teguran'])->assertSessionHasErrors('kecepatan_kmh');

        // 62 pada batas 40: lebih 22 km/jam, berat, saran SP 2.
        $this->catat(['jenis' => 'kecepatan', 'kecepatan_kmh' => 62, 'tindakan' => 'sp2', 'tingkat' => 'ringan'])->assertSessionHasNoErrors();
        $x = AngkutPelanggaran::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(['berat', 'sp2', 40, 62.0], [$x->tingkat, $x->tindakan_saran, $x->batas_kmh, $x->kecepatan_kmh]);
    }

    public function test_ajukan_ke_riwayat_karyawan(): void
    {
        $yulianto = $this->pekerja('Yulianto');
        $this->catat(['nama' => 'Yulianto', 'jenis' => 'mendahului', 'tindakan' => 'sp2'])->assertSessionHasNoErrors();
        $x = AngkutPelanggaran::withoutGlobalScopes()->firstOrFail();

        // Pengawas biasa bukan pemilik data pekerja.
        $this->actingAs($this->pengawas)->post(route('angkutan.pelanggaran.miners', $x))->assertSessionHasErrors('miners');
        $this->assertSame(0, Pelanggaran::count());

        $ohse = User::factory()->create(['company_id' => $this->company->id, 'ohse_role' => 'ohse']);
        $this->actingAs($ohse)->post(route('angkutan.pelanggaran.miners', $x))->assertSessionHasNoErrors();

        $c = Pelanggaran::firstOrFail();
        $this->assertSame([$yulianto->id, 'lalu_lintas', 'berat', 'sp2', 'ANGKUT-PL-'.$x->id],
            [$c->pekerja_id, $c->kategori, $c->tingkat, $c->sanksi, $c->no_dokumen]);
        $this->assertSame(Pelanggaran::DIVERIFIKASI, $c->status);
        $this->assertSame('2026-08-30', $c->tanggal->format('Y-m-d'));
        $this->assertStringContainsString('Mendahului di tempat terlarang di HR-01', $c->uraian);
        $this->assertSame($c->id, $x->fresh()->mnr_pelanggaran_id);

        // Tidak diajukan dua kali.
        $this->actingAs($ohse)->post(route('angkutan.pelanggaran.miners', $x))->assertSessionHasErrors('miners');
        $this->assertSame(1, Pelanggaran::count());

        // Nama yang tidak cocok dengan satu pekerja tidak dapat diajukan.
        $this->catat(['nama' => 'Orang Luar', 'jenis' => 'mendahului', 'tindakan' => 'sp2'])->assertSessionHasNoErrors();
        $luar = AngkutPelanggaran::withoutGlobalScopes()->where('kunci', 'orang luar')->firstOrFail();
        $this->actingAs($ohse)->post(route('angkutan.pelanggaran.miners', $luar))->assertSessionHasErrors('miners');

        $this->actingAs($ohse)->get(route('angkutan.pelanggaran'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Angkutan/Pelanggaran')
            ->has('pelanggaran', 2)
            ->where('pelanggaran.1.miners', Pelanggaran::STATUS[Pelanggaran::DIVERIFIKASI])
            ->where('pelanggaran.0.bolehAjukan', false)
            ->where('ringkas.keMiners', 1));
    }

    /* ═══════════ peringatan ═══════════ */

    public function test_peringatan_lalu_lintas(): void
    {
        $rp = $this->jalan('RP-01', 40);
        $ak = $this->jalan('AK-01', 30);
        $lama = $this->jalan('AK-02', 30);
        $this->jalan('TT-01', 30, 'tutup');
        $this->jalan('HR-02', null);

        // V85 48,2 di atas batas 40.
        $this->survei($this->hr, [38, 40, 42, 44, 46, 48, 50], ['waktu' => '2026-08-30 10:00'])->assertSessionHasNoErrors();
        // V85 39,7 di bawah batas, tetapi 2 dari 10 pembacaan melanggar.
        $this->survei($rp, [20, 21, 22, 23, 24, 25, 26, 28, 46, 47], ['waktu' => '2026-08-29 10:00'])->assertSessionHasNoErrors();
        // Survei 40 hari lalu tidak lagi berlaku.
        $this->survei($lama, [50, 55, 60], ['waktu' => '2026-07-22 10:00'])->assertSessionHasNoErrors();

        $this->pekerja('Bambang Irawan');
        foreach (['2026-07-01 10:00' => 'rambu', '2026-08-01 10:00' => 'rambu'] as $w => $j) {
            $this->catat(['waktu' => $w, 'nama' => 'Bambang Irawan', 'jenis' => $j, 'tindakan' => 'sp3'])->assertSessionHasNoErrors();
        }
        $this->catat(['waktu' => '2026-08-30 07:00', 'nama' => 'Bambang Irawan', 'jenis' => 'mendahului', 'tindakan' => 'sp3'])->assertSessionHasNoErrors();
        $berat = AngkutPelanggaran::withoutGlobalScopes()->where('jenis', 'mendahului')->firstOrFail();

        $s = AngkutSurvei::withoutGlobalScopes()->where('angkut_jalan_id', $this->hr->id)->firstOrFail();
        $p = collect(PeringatanLaluLintas::susun())->pluck('level', 'kode');

        $this->assertSame('tinggi', $p["lalin-v85-{$this->hr->id}-{$s->id}"] ?? null);
        $this->assertTrue($p->keys()->contains(fn ($k) => str_starts_with($k, "lalin-lebih-{$rp->id}-")));
        $this->assertSame('sedang', $p["lalin-survei-{$ak->id}"] ?? null);
        $this->assertSame('sedang', $p["lalin-survei-{$lama->id}"] ?? null);
        $this->assertSame('tinggi', $p->first(fn ($v, $k) => str_starts_with($k, 'lalin-ulang-')));
        $this->assertSame('sedang', $p["lalin-miners-{$berat->id}"] ?? null);

        // Ruas yang ditutup dan ruas tanpa batas tidak ditagih survei.
        $this->assertCount(2, $p->keys()->filter(fn ($k) => str_starts_with($k, 'lalin-survei-')));

        $this->actingAs($this->pengawas)->get(route('angkutan.index'))->assertOk()->assertInertia(fn (Assert $x) => $x
            ->where('alerts', fn ($a) => collect($a)->contains(fn ($b) => str_starts_with($b['kode'], 'lalin-v85-'))));
    }

    /* ═══════════ halaman ═══════════ */

    public function test_halaman_survei_kecepatan(): void
    {
        $this->survei($this->hr, [38, 40, 42, 44, 46, 48, 50], ['waktu' => '2026-08-30 10:00']);
        $this->jalan('AK-01', 30);

        $this->actingAs($this->pengawas)->get(route('angkutan.kecepatan'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Angkutan/Kecepatan')
            ->has('ruas', 2)
            ->where('ruas.1.kode', 'HR-01')
            ->where('ruas.1.survei.v85', 48.2)
            ->where('ruas.0.survei', null)
            ->where('ringkas.survei', 1)
            ->where('ringkas.v85Lebih', 1)
            ->where('ringkas.belum', 1)
            ->has('survei', 1)
            ->has('survei.0.ukur', 7)
            ->has('tren', 12)
            ->where('tautan.kecepatan', route('angkutan.kecepatan')));
    }

    public function test_papan_status_jalan_publik(): void
    {
        $this->actingAs($this->pengawas)->post(route('angkutan.papan.simpan'), ['nama' => 'Pos dispatch'])->assertForbidden();
        $admin = User::factory()->create(['company_id' => $this->company->id, 'is_admin' => true]);
        $this->actingAs($admin)->post(route('angkutan.papan.simpan'), ['nama' => 'Pos dispatch'])->assertSessionHasNoErrors();
        $papan = AngkutPapan::withoutGlobalScopes()->firstOrFail();
        $this->assertMatchesRegularExpression('/^[a-z0-9]{32}$/', $papan->token);

        $this->jalan('RP-01', 20, 'terbatas');
        $this->jalan('AK-01', 30, 'tutup');
        $lain = Company::create(['name' => 'Tambang Lain']);
        $this->jalan('XX-01', 30, 'tutup', $lain->id);
        auth()->logout();

        $this->get(route('jalan-publik.papan', $papan->token))->assertOk()->assertInertia(fn (Assert $x) => $x
            ->component('Angkutan/PapanPublik')
            ->has('baris', 3)
            ->where('baris.0.kode', 'AK-01')->where('baris.0.status', 'tutup')->where('baris.0.alasan', 'Ruas AK-01 tutup.')
            ->where('baris.1.kode', 'RP-01')
            ->where('baris.2.kode', 'HR-01')->where('baris.2.alasan', null));

        $papan->update(['aktif' => false]);
        $this->get(route('jalan-publik.papan', $papan->token))->assertNotFound();
        $this->get('/papan-jalan/'.str_repeat('d', 32))->assertNotFound();
    }

    /* ═══════════ hak hapus dan batas perusahaan ═══════════ */

    public function test_hapus_hanya_administrator_dan_pelanggaran_tetap_ada(): void
    {
        $this->survei($this->hr, [40, [60, 'Sudarmin']]);
        $s = AngkutSurvei::withoutGlobalScopes()->firstOrFail();
        $x = AngkutPelanggaran::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($this->pengawas)->delete(route('angkutan.kecepatan.hapus', $s))->assertForbidden();
        $this->actingAs($this->pengawas)->delete(route('angkutan.pelanggaran.hapus', $x))->assertForbidden();

        $admin = User::factory()->create(['company_id' => $this->company->id, 'is_admin' => true]);
        $this->actingAs($admin)->delete(route('angkutan.kecepatan.hapus', $s))->assertRedirect();
        $this->assertSame(0, AngkutSurvei::withoutGlobalScopes()->count());
        $this->assertSame(0, AngkutSurveiUkur::withoutGlobalScopes()->count());
        $this->assertNull($x->fresh()->angkut_survei_ukur_id);

        $this->actingAs($admin)->delete(route('angkutan.pelanggaran.hapus', $x))->assertRedirect();
        $this->assertSame(0, AngkutPelanggaran::withoutGlobalScopes()->count());
    }

    public function test_data_perusahaan_lain_tidak_tersentuh(): void
    {
        $lain = Company::create(['name' => 'Tambang Lain']);
        $j = $this->jalan('HR-01', 40, 'buka', $lain->id);
        $x = AngkutPelanggaran::withoutGlobalScopes()->create([
            'company_id' => $lain->id, 'waktu' => '2026-08-30 10:00', 'nama' => 'Orang Lain', 'kunci' => 'orang lain',
            'jenis' => 'rambu', 'tingkat' => 'ringan', 'tindakan' => 'teguran', 'tindakan_saran' => 'teguran',
            'sumber' => 'pengawas', 'pencatat' => 'Lain',
        ]);

        $admin = User::factory()->create(['company_id' => $this->company->id, 'is_admin' => false, 'ohse_role' => 'ohse']);
        $this->actingAs($admin)->post(route('angkutan.pelanggaran.miners', $x))->assertNotFound();
        $this->survei($j, [40], [], $admin)->assertSessionHasErrors('angkut_jalan_id');

        $this->actingAs($admin)->get(route('angkutan.pelanggaran'))->assertInertia(fn (Assert $p) => $p->has('pelanggaran', 0));
        $this->actingAs($admin)->get(route('angkutan.kecepatan'))->assertInertia(fn (Assert $p) => $p->has('ruas', 1));
    }
}
