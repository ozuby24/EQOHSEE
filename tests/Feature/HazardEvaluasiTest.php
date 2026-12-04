<?php

namespace Tests\Feature;

use App\Models\{Company, HazardReport, Inspection, InspectionItem, User};
use App\Support\EvaluasiBahaya;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Evaluasi Temuan — penilaian menyeluruh pengendalian bahaya.
 *
 * Yang paling mahal bila salah di sini bukan tampilannya melainkan
 * angka yang tampak meyakinkan tetapi keliru:
 *
 *   · Tepat tenggat yang dibandingkan sebagai SAAT, bukan tanggal WITA —
 *     laporan yang ditutup malam hari pada hari tenggatnya terbaca
 *     terlambat, atau sebaliknya.
 *   · Laporan yang masih dalam tenggat dihitung "belum selesai" —
 *     menghukum laporan kemarin yang memang belum jatuh tempo.
 *   · Komponen tanpa data dinilai nol (atau seratus) dalam indeks.
 *   · Sisa terbuka (backlog) yang lupa laporan lama yang belum ditutup.
 */
class HazardEvaluasiTest extends TestCase
{
    use RefreshDatabase;

    private static int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        /* 02.00 UTC = 10.00 WITA, Jumat 4 Desember 2026. */
        Carbon::setTestNow('2026-12-04 02:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function perusahaan(?string $nama = null): Company
    {
        $i = ++self::$n;

        return Company::create(['name' => $nama ?? "PT Evaluasi {$i}", 'code' => "EV{$i}"]);
    }

    private function masuk(array $x = []): User
    {
        $u = User::factory()->create(array_merge(['is_admin' => true], $x));
        $this->actingAs($u);

        return $u;
    }

    /** Laporan yang isiannya lengkap; setiap kolom dapat ditimpa. */
    private function laporan(Company $c, array $x = []): HazardReport
    {
        return HazardReport::create(array_merge([
            'kode'               => 'HR-2026-'.str_pad((string) ++self::$n, 4, '0', STR_PAD_LEFT),
            'company_id'         => $c->id,
            'pelapor_nama'       => 'Pelapor Uji',
            'pelapor_nrp'        => 'EMP-0001',
            'pelapor_departemen' => 'Produksi',
            'pelapor_jabatan'    => 'Supervisor',
            'tanggal'            => '2026-12-01',
            'waktu'              => '07:45',
            'lokasi'             => 'Area uji',
            'risiko'             => 'Sedang',
            'kategori'           => 'Unsafe Condition',
            'unsafe_condition'   => json_encode(['Peralatan Atau Material Rusak']),
            'deskripsi'          => 'Temuan uji coba.',
            'hirarki'            => 'Rekayasa',
            'rekomendasi'        => 'Perbaiki segera.',
            'foto'               => ['hazard/temuan.jpg'],
            'status'             => 'Open',
        ], $x));
    }

    private function inspeksi(Company $c, array $kondisi, array $x = []): Inspection
    {
        $ins = Inspection::withoutGlobalScopes()->create(array_merge([
            'kode' => 'INS-'.(++self::$n), 'company_id' => $c->id, 'judul' => 'Inspeksi uji',
            'jenis' => 'Harian', 'lokasi' => 'Workshop', 'tanggal' => '2026-11-10', 'status' => 'Selesai',
        ], $x));

        foreach ($kondisi as $i => $k) {
            [$nilai, $risiko, $naik] = $k + [1 => null, 2 => null];
            InspectionItem::create([
                'inspection_id' => $ins->id, 'uraian' => 'Parameter '.($i + 1), 'kondisi' => $nilai,
                'risiko' => $risiko, 'hazard_report_id' => $naik, 'order_index' => $i + 1,
            ]);
        }

        return $ins;
    }

    private function mesin(): EvaluasiBahaya
    {
        return new EvaluasiBahaya(HazardReport::with('company')->get(), hariIni: '2026-12-04');
    }

    /* ═══════════════ periode ═══════════════ */

    public function test_periode_bergulir_bulanan_dan_pembandingnya(): void
    {
        $kini = Carbon::parse('2026-12-04 10:00', 'Asia/Makassar');

        $p = EvaluasiBahaya::periode('12b', $kini);
        $this->assertSame(['2026-01-01', '2026-12-04'], [$p['awal'], $p['akhir']]);
        $this->assertSame(['2025-01-01', '2025-12-31'], [$p['lalu']['awal'], $p['lalu']['akhir']]);

        $p = EvaluasiBahaya::periode('3b', $kini);
        $this->assertSame('2026-10-01', $p['awal']);
        $this->assertSame(['2026-07-01', '2026-09-30'], [$p['lalu']['awal'], $p['lalu']['akhir']]);

        $p = EvaluasiBahaya::periode('2026-02', $kini);
        $this->assertSame(['2026-02-01', '2026-02-28'], [$p['awal'], $p['akhir']]);
        $this->assertSame(['2026-01-01', '2026-01-31'], [$p['lalu']['awal'], $p['lalu']['akhir']]);

        $p = EvaluasiBahaya::periode('ytd', $kini);
        $this->assertSame(['2026-01-01', '2026-12-04'], [$p['awal'], $p['akhir']]);
        $this->assertSame(['2025-01-01', '2025-12-04'], [$p['lalu']['awal'], $p['lalu']['akhir']]);

        $this->assertNull(EvaluasiBahaya::periode('semua', $kini)['lalu']);
        $this->assertNull(EvaluasiBahaya::periode('semua', $kini)['awal']);

        /* Isian yang tidak dikenal jatuh ke bawaan, bukan galat. */
        $this->assertSame('12b', EvaluasiBahaya::periode('<script>', $kini)['nilai']);
        $this->assertSame('12b', EvaluasiBahaya::periode('2026-13', $kini)['nilai']);
        $this->assertSame('12b', EvaluasiBahaya::periode(null, $kini)['nilai']);
    }

    /* ═══════════════ tenggat ═══════════════ */

    public function test_tepat_tenggat_dibandingkan_sebagai_tanggal_wita(): void
    {
        $c = $this->perusahaan();

        // Ditutup 23.30 WITA pada hari tenggatnya → tepat.
        $this->laporan($c, ['risiko' => 'Tinggi', 'tanggal' => '2026-12-01', 'batas_akhir' => '2026-12-02',
            'status' => 'Closed', 'closed_at' => '2026-12-02 15:30:00']);
        // Ditutup 00.30 WITA sehari sesudahnya → terlambat, walau masih "2 Desember" menurut UTC.
        $this->laporan($c, ['risiko' => 'Tinggi', 'tanggal' => '2026-12-01', 'batas_akhir' => '2026-12-02',
            'status' => 'Closed', 'closed_at' => '2026-12-02 16:30:00']);
        // Terbuka, tenggatnya belum tiba → belum dapat dinilai, dan bukan "belum selesai".
        $this->laporan($c, ['risiko' => 'Rendah', 'tanggal' => '2026-12-03', 'batas_akhir' => '2026-12-10']);
        // Terbuka, tenggatnya lewat dua hari.
        $this->laporan($c, ['risiko' => 'Sedang', 'tanggal' => '2026-11-28', 'batas_akhir' => '2026-12-02',
            'status' => 'In Progress']);

        $k = $this->mesin()->ringkas();

        $this->assertSame(4, $k['hazard']);
        $this->assertSame(3, $k['dinilai']);
        $this->assertSame(2, $k['terlambat']);
        $this->assertSame(33.3, $k['tepat']);
        $this->assertSame(50.0, $k['tepatTinggi']);
        $this->assertSame(1, $k['lewat']);
        $this->assertSame(66.7, $k['penyelesaian'], 'Laporan yang belum jatuh tempo ikut menurunkan penyelesaian.');
        $this->assertSame(50.0, $k['penutupan']);
        $this->assertSame(1.5, $k['rerataHari']);
        $this->assertSame(1.5, $k['medianHari']);

        $sla = collect($this->mesin()->sla())->keyBy('risiko');
        $this->assertSame('AAA', $sla['Tinggi']['level']);
        $this->assertSame(1, $sla['Tinggi']['tepat']);
        $this->assertSame(1, $sla['Tinggi']['terlambat']);
        $this->assertSame(1, $sla['Sedang']['lewat']);
        $this->assertSame(0, $sla['Rendah']['dinilai']);
        $this->assertNull($sla['Rendah']['tepatPct']);
        $this->assertSame(4, $sla['Semua']['total']);
    }

    public function test_prioritas_mendahulukan_yang_paling_lama_lewat_tenggat(): void
    {
        $c = $this->perusahaan();

        $rendahLama = $this->laporan($c, ['risiko' => 'Rendah', 'tanggal' => '2026-11-01', 'batas_akhir' => '2026-11-08']);
        $tinggi     = $this->laporan($c, ['risiko' => 'Tinggi', 'tanggal' => '2026-12-01', 'batas_akhir' => '2026-12-02']);
        $belum      = $this->laporan($c, ['risiko' => 'Tinggi', 'tanggal' => '2026-12-03', 'batas_akhir' => '2026-12-04']);
        $this->laporan($c, ['risiko' => 'Tinggi', 'tanggal' => '2026-10-01', 'batas_akhir' => '2026-10-02',
            'status' => 'Closed', 'closed_at' => '2026-10-05 01:00:00']);

        $p = $this->mesin()->prioritas();

        $this->assertSame([$rendahLama->kode, $tinggi->kode, $belum->kode], array_column($p, 'kode'),
            'Yang sudah Closed tidak boleh masuk daftar kejar, dan yang lewat paling lama di atas.');
        $this->assertSame(26, $p[0]['lewatHari']);
        $this->assertSame(0, $p[2]['lewatHari'], 'Tenggat HARI INI belum lewat.');
        $this->assertSame(route('hazard.show', $rendahLama), $p[0]['url']);
    }

    /* ═══════════════ indeks ═══════════════ */

    public function test_indeks_membagi_ulang_bobot_komponen_tanpa_data(): void
    {
        $c = $this->perusahaan();
        $this->laporan($c, ['risiko' => 'Sedang', 'tanggal' => '2026-12-01', 'batas_akhir' => '2026-12-04',
            'status' => 'Closed', 'closed_at' => '2026-12-02 01:00:00',
            'foto_tindaklanjut' => ['hazard/tindak.jpg'], 'catatan_penutupan' => 'Tanggul dibangun ulang.']);

        $ix = $this->mesin()->indeks();
        $tinggi = collect($ix['komponen'])->firstWhere('kunci', 'tinggi');

        $this->assertNull($tinggi['nilai'], 'Tanpa temuan risiko tinggi, komponennya tidak dapat dinilai.');
        $this->assertSame(85, $ix['bobotTerpakai']);
        $this->assertSame(100.0, $ix['skor']);
        $this->assertSame('A', $ix['grade']);

        $kosong = (new EvaluasiBahaya(collect(), hariIni: '2026-12-04'))->indeks();
        $this->assertNull($kosong['skor']);
        $this->assertNull($kosong['grade']);
        $this->assertSame('Belum dapat dinilai', $kosong['predikat']);
        $this->assertSame('netral', $kosong['nada']);
    }

    public function test_grade_mengikuti_pita_capaian(): void
    {
        $this->assertSame('A', EvaluasiBahaya::grade(90.0)['grade']);
        $this->assertSame('B', EvaluasiBahaya::grade(89.9)['grade']);
        $this->assertSame('C', EvaluasiBahaya::grade(50.0)['grade']);
        $this->assertSame('D', EvaluasiBahaya::grade(49.9)['grade']);
        $this->assertSame('bahaya', EvaluasiBahaya::grade(10.0)['nada']);
    }

    public function test_kartu_membandingkan_dengan_arah_yang_benar(): void
    {
        $dasar = (new EvaluasiBahaya(collect(), hariIni: '2026-12-04'))->ringkas();

        $kartu = collect(EvaluasiBahaya::kartu(
            ['lewat' => 1, 'total' => 10, 'tepat' => 80.0] + $dasar,
            ['lewat' => 3, 'total' => 6, 'tepat' => 70.0] + $dasar,
        ))->keyBy('kunci');

        $this->assertCount(8, $kartu);
        $this->assertSame('−2', $kartu['lewat']['delta']['teks']);
        $this->assertSame('baik', $kartu['lewat']['delta']['nada'], 'Lewat tenggat yang turun adalah kabar baik.');
        $this->assertSame('netral', $kartu['total']['delta']['nada'], 'Jumlah temuan tidak boleh dinilai baik/buruk.');
        $this->assertSame('+10 poin', $kartu['tepat']['delta']['teks']);
        $this->assertSame('baik', $kartu['tepat']['delta']['nada']);
        $this->assertSame('70%', $kartu['tepat']['delta']['lalu']);

        $this->assertNull(EvaluasiBahaya::kartu($dasar, null)[0]['delta']);
        $this->assertSame('—', collect(EvaluasiBahaya::kartu($dasar, null))->firstWhere('kunci', 'tepat')['nilai']);
    }

    /* ═══════════════ pola ═══════════════ */

    public function test_pareto_penyebab_menandai_penentu_sampai_delapan_puluh_persen(): void
    {
        $c = $this->perusahaan();
        foreach (range(1, 3) as $_) {
            $this->laporan($c, ['unsafe_condition' => json_encode(['Tanggul Tidak Memadai'])]);
        }
        $this->laporan($c, ['unsafe_condition' => json_encode(['Tanggul Tidak Memadai', 'Penerangan Kurang'])]);
        $this->laporan($c, ['kategori' => 'Unsafe Action', 'unsafe_condition' => null,
            'unsafe_action' => json_encode(['Tidak Memakai APD'])]);

        $p = $this->mesin()->pareto();

        $this->assertSame(6, $p['total']);
        $this->assertSame(1, $p['ta']);
        $this->assertSame(5, $p['kta']);
        $this->assertSame('Tanggul Tidak Memadai', $p['baris'][0]['label']);
        $this->assertSame('KTA', $p['baris'][0]['jenis']);
        $this->assertSame(66.7, $p['baris'][0]['kumulatif']);
        $this->assertSame(2, $p['penentu'], 'Penyebab yang melampaui 80% ikut menjadi penentu; sesudahnya tidak.');
        $this->assertFalse($p['baris'][2]['penentu']);
    }

    public function test_kualitas_data_menilai_isian_terhadap_laporan_yang_relevan(): void
    {
        $c = $this->perusahaan();
        // Unsafe Condition tanpa uraian kondisi → penyebab kosong.
        $this->laporan($c, ['unsafe_condition' => null, 'waktu' => null]);
        // Near Miss tidak menuntut uraian TA/KTA.
        $this->laporan($c, ['kategori' => 'Near Miss', 'unsafe_condition' => null]);
        // Closed tanpa foto tindak lanjut.
        $this->laporan($c, ['status' => 'Closed', 'closed_at' => '2026-12-02 01:00:00', 'catatan_penutupan' => 'Selesai.']);

        $q = collect($this->mesin()->kualitas()['baris'])->keyBy('kunci');

        $this->assertSame(2, $q['sebab']['dasar'], 'Near Miss tidak boleh dihitung kurang uraian penyebab.');
        $this->assertSame(1, $q['sebab']['terisi']);
        $this->assertSame(1, $q['fotoTutup']['dasar'], 'Foto tindak lanjut hanya dinilai pada yang sudah ditutup.');
        $this->assertSame(0, $q['fotoTutup']['terisi']);
        $this->assertSame(100.0, $q['catatan']['pct']);
        $this->assertSame(66.7, $q['waktu']['pct']);

        $kesimpulan = collect($this->mesin()->kesimpulan());
        $this->assertTrue($kesimpulan->contains(fn ($s) => str_contains($s['judul'], 'ditutup tanpa foto bukti')));
    }

    public function test_pengendalian_menandai_risiko_tinggi_yang_hanya_administratif(): void
    {
        $c = $this->perusahaan();
        $this->laporan($c, ['risiko' => 'Tinggi', 'hirarki' => 'APD']);
        $this->laporan($c, ['risiko' => 'Tinggi', 'hirarki' => 'Eliminasi']);
        $this->laporan($c, ['risiko' => 'Rendah', 'hirarki' => 'Administratif']);
        $this->laporan($c, ['risiko' => 'Rendah', 'hirarki' => null]);

        $pg = $this->mesin()->pengendalian();

        $this->assertSame(3, $pg['total']);
        $this->assertSame(1, $pg['kosong']);
        $this->assertSame(33.3, $pg['kuatPct']);
        $this->assertSame(50.0, $pg['kuatTinggiPct']);
        $this->assertSame(1, $pg['lemahTinggi']);
        $this->assertSame(['Eliminasi', 'Substitusi', 'Rekayasa', 'Administratif', 'APD'], array_column($pg['potong'], 'label'));
    }

    public function test_pola_waktu_dan_lokasi_berbobot_risiko(): void
    {
        $c = $this->perusahaan();
        // 1 Desember 2026 hari Selasa.
        $this->laporan($c, ['tanggal' => '2026-12-01', 'waktu' => '07:45', 'lokasi' => 'Hauling KM 12', 'risiko' => 'Tinggi']);
        $this->laporan($c, ['tanggal' => '2026-12-01', 'waktu' => '22:10', 'lokasi' => 'Workshop', 'risiko' => 'Rendah']);
        $this->laporan($c, ['tanggal' => '2026-12-01', 'waktu' => '23:00', 'lokasi' => 'Workshop', 'risiko' => 'Rendah']);
        $this->laporan($c, ['tanggal' => '2026-11-29', 'waktu' => null, 'lokasi' => 'Workshop', 'risiko' => 'Rendah']);

        $w = $this->mesin()->waktu();
        $selasa = collect($w['matriks'])->firstWhere('hari', 'Selasa')['sel'];

        $this->assertSame([0, 1, 0, 2], $selasa, 'Urutan blok: Dini hari, Pagi, Siang, Malam.');
        $this->assertSame(1, $w['tanpaJam']);
        $this->assertSame(['hari' => 'Selasa', 'blok' => 'Malam'], $w['puncak']);

        $lok = $this->mesin()->lokasi();
        $this->assertSame('Hauling KM 12', $lok['baris'][0]['lokasi'],
            'Satu temuan tinggi (bobot 5) harus di atas tiga temuan rendah (bobot 3).');
    }

    public function test_inspeksi_kepatuhan_mengabaikan_na_dan_menandai_tinggi_yang_belum_dinaikkan(): void
    {
        $c = $this->perusahaan();
        $h = $this->laporan($c);
        $this->inspeksi($c, [['Sesuai'], ['Sesuai'], ['Sesuai'], ['Tidak Sesuai', 'Tinggi'],
            ['Tidak Sesuai', 'Tinggi', $h->id], ['N/A']]);

        $ins  = Inspection::withoutGlobalScopes()->get();
        $butir = InspectionItem::with('inspection')->get();
        $ri = (new EvaluasiBahaya(collect(), $ins, $butir, '2026-12-04'))->inspeksiRingkas();

        $this->assertSame(60.0, $ri['kepatuhan']);
        $this->assertSame(1, $ri['na']);
        $this->assertSame(2, $ri['tidakSesuai']);
        $this->assertSame(1, $ri['tinggiBelumNaik']);
        $this->assertSame(50.0, $ri['dinaikkanPct']);
        $this->assertSame('Harian', $ri['perJenis'][0]['jenis']);
    }

    public function test_rapor_perusahaan_diurut_dari_indeks_terbaik(): void
    {
        $baik = $this->perusahaan('PT Contoh Tertib');
        $buruk = $this->perusahaan('PT Contoh Lambat');

        $this->laporan($baik, ['tanggal' => '2026-11-20', 'batas_akhir' => '2026-11-23', 'status' => 'Closed',
            'closed_at' => '2026-11-21 01:00:00', 'foto_tindaklanjut' => ['x.jpg'], 'catatan_penutupan' => 'Beres.']);
        $this->laporan($buruk, ['tanggal' => '2026-11-01', 'batas_akhir' => '2026-11-04', 'hirarki' => 'APD']);

        $rapor = $this->mesin()->rapor();

        $this->assertSame(['PT Contoh Tertib', 'PT Contoh Lambat'], array_column($rapor, 'nama'));
        $this->assertSame([1, 2], array_column($rapor, 'peringkat'));
        $this->assertSame(1, $rapor[1]['lewat']);
    }

    /* ═══════════════ arus 12 bulan ═══════════════ */

    public function test_arus_menghitung_sisa_terbuka_termasuk_laporan_lama(): void
    {
        $c = $this->perusahaan();
        // Sebelum jendela dan masih terbuka → sisa di setiap bulan jendela.
        $this->laporan($c, ['tanggal' => '2025-06-10']);
        // Sebelum jendela dan sudah ditutup sebelum jendela → tidak ikut.
        $this->laporan($c, ['tanggal' => '2025-06-10', 'status' => 'Closed', 'closed_at' => '2025-06-20 03:00:00']);
        // Masuk November, ditutup 01.00 WITA 1 Desember.
        $this->laporan($c, ['tanggal' => '2026-11-20', 'status' => 'Closed', 'closed_at' => '2026-11-30 17:00:00']);
        // Closed lama tanpa waktu tutup → selesai pada tanggal temuannya.
        $this->laporan($c, ['tanggal' => '2026-10-05', 'status' => 'Closed', 'closed_at' => null]);

        $this->masuk();
        $tren = $this->get(route('hazard.evaluasi'))->assertOk()->viewData('page')['props']['tren'];

        $this->assertCount(12, $tren);
        $b = collect($tren)->keyBy('kunci');

        $this->assertSame('2026-01', $tren[0]['kunci']);
        $this->assertSame('2026-12', $tren[11]['kunci']);
        $this->assertSame(1, $b['2026-01']['sisa']);
        $this->assertSame(1, $b['2026-10']['hazard']);
        $this->assertSame(1, $b['2026-10']['sisa'], 'Closed lama tanpa waktu tutup terhitung terbuka selamanya.');
        $this->assertSame(1, $b['2026-11']['hazard']);
        $this->assertSame(2, $b['2026-11']['sisa']);
        $this->assertSame(0, $b['2026-11']['ditutup']);
        $this->assertSame(1, $b['2026-12']['ditutup'], 'Waktu tutup dibaca menurut WITA.');
        $this->assertSame(1, $b['2026-12']['sisa']);
    }

    /* ═══════════════ halaman ═══════════════ */

    public function test_halaman_evaluasi_memuat_seluruh_bagian_dan_saringan_perusahaan(): void
    {
        $a = $this->perusahaan();
        $b = $this->perusahaan();

        $this->laporan($a, ['tanggal' => '2026-11-02', 'risiko' => 'Tinggi', 'batas_akhir' => '2026-11-03']);
        $this->laporan($a, ['tanggal' => '2026-11-03', 'lokasi' => 'Area uji']);
        $this->laporan($b, ['tanggal' => '2026-11-05']);
        $this->inspeksi($a, [['Sesuai'], ['Tidak Sesuai', 'Tinggi'], ['N/A']]);

        $this->masuk();

        $this->get(route('hazard.evaluasi', ['perusahaan' => $a->id]))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('Hazard/Evaluasi')
                ->where('saring.periode', '12b')
                ->where('saring.perusahaan', $a->id)
                ->has('kartu', 8)
                ->has('tren', 12)
                ->has('sla', 4)
                ->has('umur.baris', 5)
                ->has('indeks.komponen', 6)
                ->has('waktu.matriks', 7)
                ->has('kesimpulan')
                ->has('rapor', 1)
                ->where('berulang.kelompok', 1)
                ->where('berulang.terlibat', 2)
                ->where('tautan.cetak', route('hazard.evaluasi.cetak', ['periode' => '12b', 'perusahaan' => $a->id])));

        $props = $this->get(route('hazard.evaluasi', ['perusahaan' => $a->id]))->viewData('page')['props'];
        $kartu = collect($props['kartu'])->keyBy('kunci');

        $this->assertSame('3', $kartu['total']['nilai'], 'Perusahaan lain ikut terhitung.');
        $this->assertSame('2', $kartu['tinggi']['nilai']);
        $this->assertEquals(50, $props['inspeksi']['kepatuhan']);
        $this->assertArrayHasKey('lalu', $props['indeks'], 'Indeks periode sebelumnya harus ikut dikirim.');
        $this->assertSame('Seluruh data', EvaluasiBahaya::rentang(null, null));
    }

    public function test_parameter_lama_bulan_dan_perusahaan_yang_tidak_sah(): void
    {
        $a = $this->perusahaan();
        $this->laporan($a, ['tanggal' => '2026-11-02']);
        $this->laporan($a, ['tanggal' => '2026-10-02']);

        $this->masuk();

        $props = $this->get(route('hazard.evaluasi', ['bulan' => '2026-11', 'perusahaan' => '1 OR 1=1']))
            ->assertOk()->viewData('page')['props'];

        $this->assertSame('2026-11', $props['saring']['periode']);
        $this->assertNull($props['saring']['perusahaan']);
        $this->assertSame('November 2026', $props['periode']['label']);
        $this->assertSame('Oktober 2026', $props['periode']['lalu']);
        $total = collect($props['kartu'])->firstWhere('kunci', 'total');
        $this->assertSame('1', $total['nilai']);
        $this->assertSame('sama', $total['delta']['teks'], 'Oktober (pembanding) juga berisi satu laporan.');
    }

    public function test_periode_kosong_memberi_kesimpulan_netral(): void
    {
        $this->masuk();

        $props = $this->get(route('hazard.evaluasi', ['periode' => '3b']))->assertOk()->viewData('page')['props'];

        $this->assertCount(1, $props['kesimpulan']);
        $this->assertSame('netral', $props['kesimpulan'][0]['nada']);
        $this->assertNull($props['indeks']['skor']);
        $this->assertCount(12, $props['tren']);
    }

    public function test_kesimpulan_mendahulukan_yang_paling_mendesak(): void
    {
        $c = $this->perusahaan();
        $this->laporan($c, ['risiko' => 'Tinggi', 'tanggal' => '2026-11-01', 'batas_akhir' => '2026-11-02', 'hirarki' => 'APD']);
        $this->laporan($c, ['tanggal' => '2026-11-03', 'status' => 'Closed', 'closed_at' => '2026-11-04 01:00:00',
            'batas_akhir' => '2026-11-06', 'foto_tindaklanjut' => ['x.jpg'], 'catatan_penutupan' => 'Beres.']);

        $k = $this->mesin()->kesimpulan();

        $this->assertSame('bahaya', $k[0]['nada']);
        $this->assertStringContainsString('melewati tenggat', $k[0]['judul']);
        $this->assertStringContainsString('lewat 32 hari', $k[0]['teks']);
        $this->assertTrue(collect($k)->contains(fn ($s) => str_contains($s['judul'], 'hanya dikendalikan administratif/APD')));

        $urut = array_map(fn ($s) => ['bahaya' => 0, 'perhatian' => 1, 'netral' => 2, 'baik' => 3][$s['nada']], $k);
        $tersusun = $urut;
        sort($tersusun);
        $this->assertSame($tersusun, $urut);
    }

    /* ═══════════════ lembar cetak ═══════════════ */

    public function test_lembar_cetak_evaluasi_berkop_dan_mengikuti_saringan(): void
    {
        $c = $this->perusahaan('PT Contoh Cetak');
        $this->laporan($c, ['tanggal' => '2026-11-02']);
        $this->masuk();

        $this->get(route('hazard.evaluasi.cetak', ['periode' => '3b', 'perusahaan' => $c->id]))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('Print/HazardEvaluasi')
                ->where('dok.judul', 'LAPORAN EVALUASI TEMUAN BAHAYA DAN INSPEKSI')
                ->where('dok.jenis', 'LAPORAN')
                ->where('dok.perusahaan', 'PT Contoh Cetak')
                ->where('lingkup', 'PT Contoh Cetak')
                ->where('saring.periode', '3b')
                ->has('kartu', 8)
                ->where('kembali', route('hazard.evaluasi', ['periode' => '3b', 'perusahaan' => $c->id])));

        $this->get(route('hazard.evaluasi.cetak'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('lingkup', 'Seluruh perusahaan'));
    }
}
