<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\LimbahAlokasi;
use App\Models\LimbahInspeksi;
use App\Models\LimbahJenis;
use App\Models\LimbahKeluar;
use App\Models\LimbahLaporan;
use App\Models\LimbahMasuk;
use App\Models\LimbahPihak;
use App\Models\LimbahTps;
use App\Models\TindakLanjut;
use App\Models\User;
use App\Support\LimbahB3;
use App\Support\PeringatanLimbah;
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Limbah B3 (Update 82): masa simpan menurut Permen LHK 6/2021 Pasal 79,
 * logbook masuk dan penyerahan FIFO kepada pihak berizin, pembatalan,
 * inspeksi TPS beserta tindak lanjutnya, neraca dan laporan semester
 * (Pasal 80), peringatan, data induk, dan halaman-halamannya.
 */
class LimbahB3Test extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-08-20 09:00:00', Waktu::zona()));
        $this->c = Company::create(['name' => 'PT Uji Limbah']);
        $this->admin = User::factory()->create(['company_id' => $this->c->id, 'is_admin' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /* ═══════════ bahan uji ═══════════ */

    private function pengguna(array $isi = []): User
    {
        return User::factory()->create($isi + ['company_id' => $this->c->id]);
    }

    private function jenis(array $isi = []): LimbahJenis
    {
        return LimbahJenis::withoutGlobalScopes()->create($isi + [
            'company_id' => $this->c->id, 'kode' => 'A102d-'.uniqid(), 'nama' => 'Aki bekas uji', 'kategori' => 1,
            'sumber' => 'tidak_spesifik', 'karakteristik' => ['korosif'], 'wujud' => 'padat', 'satuan' => 'kg',
            'kg_per_satuan' => 1, 'aktif' => true,
        ]);
    }

    private function oli(array $isi = []): LimbahJenis
    {
        return $this->jenis($isi + [
            'kode' => 'B105d-'.uniqid(), 'nama' => 'Oli bekas uji', 'kategori' => 2, 'wujud' => 'cair',
            'satuan' => 'liter', 'kg_per_satuan' => 0.9,
        ]);
    }

    private function tps(array $isi = []): LimbahTps
    {
        return LimbahTps::withoutGlobalScopes()->create($isi + [
            'company_id' => $this->c->id, 'kode' => 'TPS-'.uniqid(), 'nama' => 'TPS uji', 'fasilitas' => 'bangunan',
            'nomor_persetujuan' => 'RT-UJI/001', 'tanggal_persetujuan' => '2025-01-10', 'aktif' => true,
        ]);
    }

    private function pihak(string $peran, ?string $sampai = '2027-12-31', array $isi = []): LimbahPihak
    {
        return LimbahPihak::withoutGlobalScopes()->create($isi + [
            'company_id' => $this->c->id, 'nama' => 'PT '.ucfirst($peran).' Uji', 'peran' => $peran,
            'nomor_izin' => 'IZIN-'.strtoupper($peran), 'izin_berlaku_sampai' => $sampai, 'aktif' => true,
        ]);
    }

    /** Kelompok masuk langsung ke basis data, masa simpannya dari laju yang dinyatakan. */
    private function masuk(LimbahTps $t, LimbahJenis $j, string $dihasilkan, float $jumlah, array $isi = []): LimbahMasuk
    {
        $masa = LimbahB3::masaSimpan($j, (float) ($j->laju_kg_hari ?? 0));

        return LimbahMasuk::withoutGlobalScopes()->create($isi + [
            'company_id' => $t->company_id, 'tps_id' => $t->id, 'jenis_id' => $j->id, 'nomor' => 'LB3-M/UJI/'.uniqid(),
            'tanggal_dihasilkan' => $dihasilkan, 'tanggal_masuk' => $dihasilkan, 'jumlah' => $jumlah, 'kemasan' => 'drum',
            'berlabel' => true, 'masa_simpan_hari' => $masa['hari'], 'dasar_masa' => 'uji',
            'batas_simpan' => LimbahB3::batasSimpan($dihasilkan, $masa['hari'])->toDateString(),
        ]);
    }

    /** Penyerahan langsung beserta alokasinya pada satu kelompok. */
    private function keluar(LimbahMasuk $m, string $tanggal, float $jumlah, string $tujuan, LimbahPihak $penerima, ?LimbahPihak $angkut = null, array $isi = []): LimbahKeluar
    {
        $k = LimbahKeluar::withoutGlobalScopes()->create($isi + [
            'company_id' => $m->company_id, 'tps_id' => $m->tps_id, 'jenis_id' => $m->jenis_id,
            'pengangkut_id' => $angkut?->id, 'penerima_id' => $penerima->id, 'nomor' => 'LB3-K/UJI/'.uniqid(),
            'tanggal' => $tanggal, 'jumlah' => $jumlah, 'tujuan' => $tujuan, 'nomor_manifes' => 'MNF-'.uniqid(),
        ]);
        LimbahAlokasi::query()->create(['keluar_id' => $k->id, 'masuk_id' => $m->id, 'jumlah' => $jumlah]);

        return $k;
    }

    /** @return array<string,string> */
    private function semuaBaik(): array
    {
        return array_fill_keys(array_keys(LimbahB3::BUTIR), 'baik');
    }

    /* ═══════════ masa simpan ═══════════ */

    public function test_masa_simpan_menurut_pasal_79(): void
    {
        $k1 = $this->jenis(['kategori' => 1]);
        $k2 = $this->jenis(['kategori' => 2]);
        $khusus = $this->jenis(['kategori' => 2, 'sumber' => 'spesifik_khusus']);

        $this->assertSame(180, LimbahB3::masaSimpan($k1, 10)['hari']);
        $this->assertSame(365, LimbahB3::masaSimpan($k2, 49.99)['hari']);
        $this->assertSame(90, LimbahB3::masaSimpan($k2, 50)['hari'], '50 kg per hari termasuk huruf a.');
        $this->assertSame(90, LimbahB3::masaSimpan($k1, 120)['hari']);
        $this->assertSame(365, LimbahB3::masaSimpan($khusus, 500)['hari'], 'Kategori 2 sumber spesifik khusus tanpa syarat laju.');
        $this->assertStringContainsString('Pasal 79', LimbahB3::masaSimpan($k1, 10)['dasar']);

        $k2->masa_simpan_hari = 60;
        $ketat = LimbahB3::masaSimpan($k2, 10);
        $this->assertSame(60, $ketat['hari'], 'Ketetapan perusahaan yang lebih ketat dipakai.');
        $this->assertStringContainsString('lebih ketat', $ketat['dasar']);
        $k1->masa_simpan_hari = 200;
        $this->assertSame(180, LimbahB3::masaSimpan($k1, 10)['hari'], 'Ketetapan perusahaan yang lebih longgar diabaikan.');

        $this->assertSame('2026-04-01', LimbahB3::batasSimpan('2026-01-01', 90)->toDateString());
    }

    public function test_laju_dari_logbook_90_hari_menentukan_masa_simpan_saat_mencatat(): void
    {
        $oli = $this->oli();
        $t = $this->tps();
        $this->masuk($t, $oli, '2026-07-01', 3000);   // dalam 90 hari terakhir
        $this->masuk($t, $oli, '2026-05-01', 9000);   // di luar rentang laju

        $this->assertEqualsWithDelta(30.0, LimbahB3::lajuTeramati($oli, Carbon::parse('2026-08-20', Waktu::zona())), 0.01);

        // Siapa pun boleh mencatat limbah masuk. Isian baru ikut dihitung: (2.700 + 2.250) kg ÷ 90 = 55 kg per hari.
        $this->actingAs($this->pengguna());
        $isi = [
            'tps_id' => $t->id, 'jenis_id' => $oli->id, 'tanggal_dihasilkan' => '2026-08-18', 'tanggal_masuk' => '2026-08-19',
            'jumlah' => 2500, 'kemasan' => 'drum', 'jumlah_kemasan' => 12, 'berlabel' => true, 'sumber_kegiatan' => 'Ganti oli unit uji',
        ];
        $this->post(route('lingkungan.limbah.masuk.simpan'), $isi)->assertSessionHasNoErrors()->assertRedirect();

        $m = LimbahMasuk::withoutGlobalScopes()->where('tanggal_dihasilkan', '>=', '2026-08-18')->sole();
        $this->assertSame('LB3-M/2026/08/0001', $m->nomor);
        $this->assertSame(90, (int) $m->masa_simpan_hari);
        $this->assertSame('2026-11-16', $m->batas_simpan->toDateString());
        $this->assertStringContainsString('Pasal 79', $m->dasar_masa);
        $this->assertSame($this->c->id, (int) $m->company_id);

        // Kategori 2 yang lajunya kecil: 365 hari. Nomornya berurut dalam bulan yang sama.
        $majun = $this->jenis(['kategori' => 2]);
        $this->post(route('lingkungan.limbah.masuk.simpan'), ['jenis_id' => $majun->id, 'jumlah' => 40] + $isi)->assertSessionHasNoErrors();
        $m2 = LimbahMasuk::withoutGlobalScopes()->where('jenis_id', $majun->id)->sole();
        $this->assertSame('LB3-M/2026/08/0002', $m2->nomor);
        $this->assertSame(365, (int) $m2->masa_simpan_hari);
    }

    public function test_isian_masuk_yang_tidak_sah_ditolak(): void
    {
        $t = $this->tps();
        $j = $this->jenis();
        $isi = ['tps_id' => $t->id, 'jenis_id' => $j->id, 'tanggal_dihasilkan' => '2026-08-15', 'tanggal_masuk' => '2026-08-16', 'jumlah' => 10, 'kemasan' => 'drum'];
        $this->actingAs($this->pengguna(['lms_role' => 'ktt']));
        $url = route('lingkungan.limbah.masuk.simpan');

        $this->post($url, ['tanggal_masuk' => '2026-08-14'] + $isi)->assertSessionHasErrors('tanggal_masuk');
        $this->post($url, ['tanggal_dihasilkan' => '2026-08-22', 'tanggal_masuk' => '2026-08-22'] + $isi)->assertSessionHasErrors('tanggal_dihasilkan');
        $this->post($url, ['jumlah' => 0] + $isi)->assertSessionHasErrors('jumlah');
        $this->post($url, ['kemasan' => 'karung'] + $isi)->assertSessionHasErrors('kemasan');

        $tutup = $this->tps(['aktif' => false]);
        $this->post($url, ['tps_id' => $tutup->id] + $isi)->assertSessionHasErrors('tps_id');

        $lain = Company::create(['name' => 'PT Lain']);
        $jenisLain = $this->jenis(['company_id' => $lain->id]);
        $this->post($url, ['jenis_id' => $jenisLain->id] + $isi)->assertSessionHasErrors('jenis_id');

        $this->assertSame(0, LimbahMasuk::withoutGlobalScopes()->count());
    }

    /* ═══════════ penyerahan ═══════════ */

    public function test_penyerahan_fifo_kepada_pihak_berizin(): void
    {
        $t = $this->tps();
        $aki = $this->jenis();
        $lama = $this->masuk($t, $aki, '2026-06-01', 100);
        $baru = $this->masuk($t, $aki, '2026-08-01', 80);
        $angkut = $this->pihak('pengangkut');
        $olah = $this->pihak('pengolah');
        $manfaatHabis = $this->pihak('pemanfaat', '2026-08-01');
        $isi = [
            'tps_id' => $t->id, 'jenis_id' => $aki->id, 'tanggal' => '2026-08-20', 'jumlah' => 130, 'tujuan' => 'pengolahan',
            'pengangkut_id' => $angkut->id, 'penerima_id' => $olah->id, 'kendaraan' => 'KT 9 UJI',
        ];
        $url = route('lingkungan.limbah.keluar.simpan');

        $this->actingAs($this->pengguna());
        $this->post($url, $isi)->assertForbidden();

        $this->actingAs($this->pengguna(['ohse_role' => 'ohse']));
        $this->post($url, ['tujuan' => 'pemanfaatan'] + $isi)->assertSessionHasErrors('penerima_id');
        $this->post($url, ['tujuan' => 'pemanfaatan', 'penerima_id' => $manfaatHabis->id] + $isi)->assertSessionHasErrors('penerima_id');
        $this->post($url, ['pengangkut_id' => $olah->id] + $isi)->assertSessionHasErrors('pengangkut_id');
        $this->post($url, ['jumlah' => 181] + $isi)->assertSessionHasErrors('jumlah');
        // Pada 15 Juli kelompok Agustus belum masuk: yang tersedia hanya 100 kg.
        $this->post($url, ['tanggal' => '2026-07-15'] + $isi)->assertSessionHasErrors('jumlah');
        $this->assertSame(0, LimbahKeluar::withoutGlobalScopes()->count());

        $this->post($url, $isi)->assertSessionHasNoErrors()->assertRedirect();
        $k = LimbahKeluar::withoutGlobalScopes()->sole();
        $this->assertSame('LB3-K/2026/08/0001', $k->nomor);
        $this->assertNull($k->nomor_manifes);
        $this->assertSame([100.0, 30.0], LimbahAlokasi::query()->where('keluar_id', $k->id)->orderBy('id')->pluck('jumlah')->map(fn ($v) => (float) $v)->all());
        $this->assertEqualsWithDelta(0.0, $lama->fresh()->sisa(), 0.001, 'Kelompok tertua habis lebih dulu.');
        $this->assertEqualsWithDelta(50.0, $baru->fresh()->sisa(), 0.001);
        $this->assertEqualsWithDelta(50.0, LimbahB3::sisaDi($t->id, $aki->id), 0.001);

        // Nomor manifes dilengkapi pengelola, bukan pengguna biasa.
        $this->post(route('lingkungan.limbah.keluar.manifes', $k), ['nomor_manifes' => ' MNF-UJI-7 '])->assertSessionHasNoErrors();
        $this->assertSame('MNF-UJI-7', $k->fresh()->nomor_manifes);
        $this->actingAs($this->pengguna());
        $this->post(route('lingkungan.limbah.keluar.manifes', $k), ['nomor_manifes' => 'X'])->assertForbidden();

        // Pembatalan pada hari yang sama mengembalikan limbahnya ke TPS; keesokan harinya tertutup.
        $ohse = $this->pengguna(['ohse_role' => 'ohse']);
        $this->actingAs($ohse);
        $this->post(route('lingkungan.limbah.keluar.batal', $k))->assertRedirect();
        $this->assertSame(0, LimbahKeluar::withoutGlobalScopes()->count());
        $this->assertSame(0, LimbahAlokasi::query()->count());
        $this->assertEqualsWithDelta(100.0, $lama->fresh()->sisa(), 0.001);

        $this->post($url, $isi)->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse('2026-08-21 09:00:00', Waktu::zona()));
        $this->post(route('lingkungan.limbah.keluar.batal', LimbahKeluar::withoutGlobalScopes()->sole()))->assertForbidden();
    }

    public function test_batal_dan_label_baris_masuk(): void
    {
        $t = $this->tps();
        $j = $this->jenis();
        $pencatat = $this->pengguna();
        $isi = ['tps_id' => $t->id, 'jenis_id' => $j->id, 'tanggal_dihasilkan' => '2026-08-19', 'tanggal_masuk' => '2026-08-20', 'jumlah' => 25, 'kemasan' => 'kotak', 'berlabel' => false];

        $this->actingAs($pencatat);
        $this->post(route('lingkungan.limbah.masuk.simpan'), $isi)->assertSessionHasNoErrors();
        $m = LimbahMasuk::withoutGlobalScopes()->sole();
        $this->assertFalse($m->berlabel);

        // Orang lain yang bukan pengelola tidak dapat menandai atau membatalkan.
        $this->actingAs($this->pengguna());
        $this->post(route('lingkungan.limbah.masuk.label', $m))->assertForbidden();
        $this->post(route('lingkungan.limbah.masuk.batal', $m))->assertForbidden();

        $this->actingAs($pencatat);
        $this->post(route('lingkungan.limbah.masuk.label', $m))->assertRedirect();
        $this->assertTrue($m->fresh()->berlabel);
        $this->post(route('lingkungan.limbah.masuk.batal', $m))->assertRedirect();
        $this->assertSame(0, LimbahMasuk::withoutGlobalScopes()->count());

        // Yang sudah sebagian diserahkan tidak dapat dibatalkan, juga oleh pengelola.
        $this->post(route('lingkungan.limbah.masuk.simpan'), $isi)->assertSessionHasNoErrors();
        $m = LimbahMasuk::withoutGlobalScopes()->sole();
        $this->keluar($m, '2026-08-20', 5, 'pengolahan', $this->pihak('pengolah'));
        $this->actingAs($this->admin);
        $this->post(route('lingkungan.limbah.masuk.batal', $m))->assertForbidden();

        // Keesokan harinya baris yang utuh pun tertutup.
        $utuh = $this->masuk($t, $j, '2026-08-20', 10, ['user_id' => $pencatat->id]);
        Carbon::setTestNow(Carbon::parse('2026-08-21 09:00:00', Waktu::zona()));
        $this->actingAs($pencatat);
        $this->post(route('lingkungan.limbah.masuk.batal', $utuh))->assertForbidden();
    }

    /* ═══════════ inspeksi TPS ═══════════ */

    public function test_inspeksi_tps_dan_tindak_lanjut_temuannya(): void
    {
        $t = $this->tps(['kode' => 'TPS-UJI']);
        $url = route('lingkungan.limbah.tps.inspeksi', $t);
        $dasar = ['waktu' => '2026-08-20T08:00', 'pemeriksa' => 'Pemeriksa Uji'];

        // Siapa pun boleh menginspeksi.
        $this->actingAs($this->pengguna());
        $kurang = $this->semuaBaik();
        unset($kurang['kebersihan']);
        $this->post($url, $dasar + ['hasil' => $kurang])->assertSessionHasErrors('hasil');
        $this->post($url, $dasar + ['hasil' => ['kemasan_baik' => 'temuan'] + $this->semuaBaik()])->assertSessionHasErrors('temuan');
        $this->post($url, ['waktu' => '2026-08-21T08:00'] + $dasar + ['hasil' => $this->semuaBaik()])->assertSessionHasErrors('waktu');

        $this->post($url, $dasar + ['hasil' => $this->semuaBaik()])->assertSessionHasNoErrors();
        $this->assertSame(100.0, (float) LimbahInspeksi::withoutGlobalScopes()->sole()->skor);
        $this->assertSame(0, TindakLanjut::withoutGlobalScopes()->count(), 'Inspeksi tanpa temuan tidak membuat tindak lanjut.');

        $this->post($url, $dasar + [
            'hasil'  => ['kemasan_baik' => 'temuan', 'tumpukan' => 'na'] + $this->semuaBaik(),
            'temuan' => 'Dua drum oli berkarat dan merembes ke palet.',
        ])->assertSessionHasNoErrors();
        $i = LimbahInspeksi::withoutGlobalScopes()->orderByDesc('id')->first();
        $this->assertEqualsWithDelta(90.9, (float) $i->skor, 0.05, 'Butir yang tidak berlaku tidak ikut dihitung.');
        $this->assertSame('2026-08-20 08:00', $i->waktu->format('Y-m-d H:i'));

        $tl = TindakLanjut::withoutGlobalScopes()->where('kode_pemicu', 'limbah-inspeksi-'.$i->id)->sole();
        $this->assertSame('tinggi', $tl->prioritas, 'Kemasan bocor adalah butir kritis.');
        $this->assertSame('lingkungan', $tl->modul);
        $this->assertSame('Limbah B3', $tl->kategori);
        $this->assertSame('2026-08-23', $tl->target_selesai->toDateString());
        $this->assertSame($this->c->id, (int) $tl->company_id);
        $this->assertStringContainsString('TPS-UJI', $tl->judul);

        $this->post($url, $dasar + ['hasil' => ['papan_nama' => 'temuan'] + $this->semuaBaik(), 'temuan' => 'Papan nama pudar.'])->assertSessionHasNoErrors();
        $biasa = TindakLanjut::withoutGlobalScopes()->orderByDesc('id')->first();
        $this->assertSame('sedang', $biasa->prioritas);
        $this->assertSame('2026-08-27', $biasa->target_selesai->toDateString());
    }

    /* ═══════════ neraca dan laporan ═══════════ */

    public function test_neraca_semester_dan_laporannya(): void
    {
        $t = $this->tps();
        $oli = $this->oli(['laju_kg_hari' => 60]);      // 90 hari
        $aki = $this->jenis();                           // kategori 1: 180 hari
        $manfaat = $this->pihak('pemanfaat');
        $olah = $this->pihak('pengolah');

        $a = $this->masuk($t, $oli, '2026-03-01', 1000);  // batas 30 Mei
        $this->assertSame('2026-05-30', $a->batas_simpan->toDateString());
        $this->keluar($a, '2026-05-15', 600, 'pemanfaatan', $manfaat);
        $this->keluar($a, '2026-07-10', 400, 'pemanfaatan', $manfaat);
        $this->masuk($t, $oli, '2026-07-20', 500);
        $akiMasuk = $this->masuk($t, $aki, '2026-04-01', 200);
        $this->keluar($akiMasuk, '2026-08-01', 50, 'pengolahan', $olah);

        // Semester I: 400 liter oli masih tersimpan melewati batasnya pada 30 Juni.
        [$awal, $akhir] = LimbahB3::semester(2026, 1);
        $n1 = LimbahB3::neraca($awal, $akhir, $this->c->id);
        $b = collect($n1['baris'])->keyBy('jenisId');
        $this->assertEquals(0.0, $b[$oli->id]['awal']);
        $this->assertEquals(1000.0, $b[$oli->id]['masuk']);
        $this->assertEquals(600.0, $b[$oli->id]['perTujuan']['pemanfaatan']);
        $this->assertEquals(400.0, $b[$oli->id]['akhir']);
        $this->assertEquals(400.0, $b[$oli->id]['lewat']);
        $this->assertEquals(60.0, $b[$oli->id]['kinerja']);
        $this->assertEquals(200.0, $b[$aki->id]['akhir']);
        $this->assertEquals(67.3, $n1['total']['kinerja'], '(900 + 200 − 360) kg ÷ 1.100 kg.');

        // Semester II sampai hari ini.
        [$awal2] = LimbahB3::semester(2026, 2);
        $n2 = LimbahB3::neraca($awal2, Carbon::parse('2026-08-20', Waktu::zona()), $this->c->id);
        $b2 = collect($n2['baris'])->keyBy('jenisId');
        $this->assertEquals(400.0, $b2[$oli->id]['awal']);
        $this->assertEquals(500.0, $b2[$oli->id]['masuk']);
        $this->assertEquals(400.0, $b2[$oli->id]['keluar']);
        $this->assertEquals(500.0, $b2[$oli->id]['akhir']);
        $this->assertEquals(0.0, $b2[$oli->id]['lewat'], 'Sisa yang lewat sudah diserahkan 10 Juli.');
        $this->assertEquals(50.0, $b2[$aki->id]['perTujuan']['pengolahan']);
        $this->assertEquals(0.56, $n2['total']['awalTon']);
        $this->assertEquals(0.45, $n2['total']['masukTon']);
        $this->assertEquals(0.41, $n2['total']['keluarTon']);
        $this->assertEquals(0.6, $n2['total']['akhirTon']);
        $this->assertEquals(100.0, $n2['total']['kinerja']);

        // Neraca dibatasi pada perusahaannya.
        $lain = Company::create(['name' => 'PT Lain']);
        $tLain = $this->tps(['company_id' => $lain->id]);
        $this->masuk($tLain, $this->jenis(['company_id' => $lain->id]), '2026-07-02', 999);
        $this->assertCount(2, LimbahB3::neraca($awal2, Carbon::parse('2026-08-20', Waktu::zona()), $this->c->id)['baris']);

        // Laporan semester I belum dicatat: diingatkan, tinggi karena lewat 30 hari.
        $this->actingAs($this->pengguna(['ohse_role' => 'ohse']));
        $p = collect(PeringatanLimbah::susun())->keyBy('kode');
        $this->assertTrue($p->has('limbah-laporan'));
        $this->assertSame('tinggi', $p['limbah-laporan']['level']);

        $url = route('lingkungan.limbah.neraca.laporan');
        $this->post($url, ['tahun' => 2027, 'semester' => 1, 'tanggal_lapor' => '2026-08-20'])->assertSessionHasErrors('semester');
        $this->post($url, ['tahun' => 2026, 'semester' => 1, 'tanggal_lapor' => '2025-12-31'])->assertSessionHasErrors('tanggal_lapor');
        $this->post($url, ['tahun' => 2026, 'semester' => 1, 'tanggal_lapor' => '2026-07-10', 'nomor_tanda_terima' => 'TT-UJI-1'])->assertSessionHasNoErrors();
        $this->post($url, ['tahun' => 2026, 'semester' => 1, 'tanggal_lapor' => '2026-07-11', 'nomor_tanda_terima' => 'TT-UJI-2'])->assertSessionHasNoErrors();

        $lap = LimbahLaporan::withoutGlobalScopes()->sole();
        $this->assertSame('TT-UJI-2', $lap->nomor_tanda_terima, 'Laporan yang sama diperbarui, bukan digandakan.');
        $this->assertSame('2026-07-11', $lap->tanggal_lapor->toDateString());
        $this->assertEquals(67.3, $lap->neraca['total']['kinerja'], 'Salinan neraca disimpan bersama laporannya.');
        $this->assertSame($this->c->id, (int) $lap->company_id);
        $this->assertNotContains('limbah-laporan', array_column(PeringatanLimbah::susun(), 'kode'));

        $this->get(route('lingkungan.limbah.neraca', ['tahun' => 2026, 'semester' => 1]))->assertOk()
            ->assertInertia(fn (Assert $h) => $h->component('Lingkungan/LimbahNeraca')
                ->where('periode.semester', 1)->where('periode.berjalan', false)
                ->where('laporan.nomor', 'TT-UJI-2')->has('riwayatLaporan', 1)->has('neraca.baris', 2));

        $this->actingAs($this->pengguna());
        $this->post($url, ['tahun' => 2026, 'semester' => 1, 'tanggal_lapor' => '2026-07-10'])->assertForbidden();
    }

    /* ═══════════ peringatan ═══════════ */

    public function test_peringatan_limbah(): void
    {
        $a = $this->tps(['kode' => 'TPS-A', 'kapasitas_kg' => 1000, 'nomor_persetujuan' => null]);
        $b = $this->tps(['kode' => 'TPS-B']);
        $aki = $this->jenis();                                                 // 180 hari
        $this->masuk($a, $aki, '2026-01-01', 300);                             // batas 30 Juni: lewat
        $this->masuk($a, $aki, '2026-02-25', 300, ['berlabel' => false]);      // batas 24 Agustus: segera
        $this->masuk($a, $aki, '2026-08-10', 350);                             // TPS-A 950 kg dari 1.000

        // Oli yang lajunya kini di atas 50 kg per hari, sementara kelompok lamanya bermasa 365 hari.
        $oli = $this->jenis(['kategori' => 2, 'kode' => 'B105d-UJI']);
        $lama = $this->masuk($b, $oli, '2026-03-01', 100);
        $this->assertSame(365, (int) $lama->masa_simpan_hari);
        $this->masuk($b, $oli, '2026-08-15', 5000, ['masa_simpan_hari' => 90, 'batas_simpan' => '2026-11-13']);

        $majun = $this->jenis(['kategori' => 2]);
        $m = $this->masuk($b, $majun, '2026-07-01', 100);
        $angkutHabis = $this->pihak('pengangkut', '2026-08-01');
        $olah = $this->pihak('pengolah', '2026-09-10');
        $lamaTanpa = $this->keluar($m, '2026-08-10', 10, 'pengolahan', $olah, null, ['nomor_manifes' => null]);
        $baruTanpa = $this->keluar($m, '2026-08-19', 10, 'pengolahan', $olah, null, ['nomor_manifes' => null]);

        LimbahInspeksi::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'tps_id' => $a->id, 'waktu' => Carbon::parse('2026-08-10 09:00', Waktu::zona()),
            'pemeriksa' => 'Uji', 'hasil' => $this->semuaBaik(), 'skor' => 100,
        ]);

        $this->actingAs($this->admin);
        $p = collect(PeringatanLimbah::susun())->keyBy('kode');
        foreach (['limbah-lewat', 'limbah-segera', 'limbah-tps-'.$a->id, 'limbah-tps-persetujuan', 'limbah-label', 'limbah-manifes',
                  'limbah-izin', 'limbah-izin-segera', 'limbah-inspeksi', 'limbah-laporan', 'limbah-laju-'.$oli->id] as $k) {
            $this->assertTrue($p->has($k), "Peringatan {$k} tidak muncul. Yang ada: ".$p->keys()->implode(', '));
        }
        $this->assertFalse($p->has('limbah-tps-'.$b->id), 'TPS tanpa kapasitas tidak dinilai isinya.');
        $this->assertSame('tinggi', $p['limbah-lewat']['level']);
        $this->assertSame('tinggi', $p['limbah-tps-'.$a->id]['level'], '95% dari kapasitas.');
        $this->assertStringContainsString('TPS-A', $p['limbah-tps-persetujuan']['ket']);
        $this->assertStringContainsString($lamaTanpa->nomor, $p['limbah-manifes']['ket']);
        $this->assertStringNotContainsString($baruTanpa->nomor, $p['limbah-manifes']['ket'], 'Penyerahan kemarin masih dalam tenggat manifes.');
        $this->assertStringContainsString($angkutHabis->nama, $p['limbah-izin']['ket']);
        $this->assertStringContainsString('TPS-A', $p['limbah-inspeksi']['ket']);
        $this->assertStringContainsString('TPS-B', $p['limbah-inspeksi']['ket']);

        // Inspeksi hari ini menghapus peringatan inspeksi.
        foreach ([$a, $b] as $t) {
            $this->post(route('lingkungan.limbah.tps.inspeksi', $t), ['waktu' => '2026-08-20T08:00', 'pemeriksa' => 'Uji', 'hasil' => $this->semuaBaik()])->assertSessionHasNoErrors();
        }
        $this->assertNotContains('limbah-inspeksi', array_column(PeringatanLimbah::susun(), 'kode'));
    }

    /* ═══════════ data induk ═══════════ */

    public function test_data_jenis_tps_dan_pihak(): void
    {
        $this->actingAs($this->pengguna());
        $this->post(route('lingkungan.limbah.jenis.simpan'), ['kode' => 'A102d', 'nama' => 'Aki', 'kategori' => 1, 'sumber' => 'tidak_spesifik', 'wujud' => 'padat', 'satuan' => 'kg', 'kg_per_satuan' => 1])
            ->assertForbidden();

        $this->actingAs($this->pengguna(['lms_role' => 'ktt']));
        $isi = ['kode' => 'B105d', 'nama' => 'Oli bekas', 'kategori' => 2, 'sumber' => 'tidak_spesifik', 'karakteristik' => ['mudah_menyala'],
                'wujud' => 'cair', 'satuan' => 'kg', 'kg_per_satuan' => 5, 'aktif' => true];
        $this->post(route('lingkungan.limbah.jenis.simpan'), $isi)->assertSessionHasNoErrors();
        $j = LimbahJenis::withoutGlobalScopes()->sole();
        $this->assertSame(1.0, (float) $j->kg_per_satuan, 'Satuan kg selalu 1 kg per satuan.');
        $this->assertSame($this->c->id, (int) $j->company_id);

        $this->post(route('lingkungan.limbah.jenis.simpan'), $isi)->assertSessionHasErrors('kode');
        $this->post(route('lingkungan.limbah.jenis.simpan'), ['kode' => 'B105d-2', 'masa_simpan_hari' => 400] + $isi)->assertSessionHasErrors('masa_simpan_hari');

        $this->post(route('lingkungan.limbah.tps.simpan'), ['kode' => 'TPS-01', 'nama' => 'TPS workshop', 'fasilitas' => 'bangunan', 'kapasitas_kg' => 5000, 'aktif' => true])->assertSessionHasNoErrors();
        $t = LimbahTps::withoutGlobalScopes()->sole();
        $this->post(route('lingkungan.limbah.tps.simpan'), ['kode' => 'TPS-01', 'nama' => 'Ganda', 'fasilitas' => 'bangunan'])->assertSessionHasErrors('kode');

        // Setelah dipakai di logbook: satuan terkunci, TPS berisi tidak dapat dinonaktifkan.
        $this->masuk($t, $j, '2026-08-10', 20);
        $this->put(route('lingkungan.limbah.jenis.ubah', $j), ['satuan' => 'liter', 'kg_per_satuan' => 0.9] + $isi)->assertSessionHasErrors('satuan');
        $this->put(route('lingkungan.limbah.jenis.ubah', $j), ['nama' => 'Oli bekas mesin'] + $isi)->assertSessionHasNoErrors();
        $this->assertSame('Oli bekas mesin', $j->fresh()->nama);
        $this->put(route('lingkungan.limbah.tps.ubah', $t), ['kode' => 'TPS-01', 'nama' => 'TPS workshop', 'fasilitas' => 'bangunan', 'aktif' => false])->assertSessionHasErrors('aktif');

        $this->post(route('lingkungan.limbah.pihak.simpan'), ['nama' => 'PT Angkut Uji', 'peran' => 'pengangkut'])->assertSessionHasErrors('nomor_izin');
        $this->post(route('lingkungan.limbah.pihak.simpan'), ['nama' => 'PT Angkut Uji', 'peran' => 'pengangkut', 'nomor_izin' => 'IZ-1', 'izin_berlaku_sampai' => '2027-01-31'])->assertSessionHasNoErrors();
        $p = LimbahPihak::withoutGlobalScopes()->sole();
        $this->assertSame('2027-01-31', $p->izin_berlaku_sampai->toDateString());
        $this->put(route('lingkungan.limbah.pihak.ubah', $p), ['nama' => 'PT Angkut Uji', 'peran' => 'pengangkut', 'nomor_izin' => 'IZ-2', 'aktif' => false])->assertSessionHasNoErrors();
        $this->assertFalse($p->fresh()->aktif);
    }

    /* ═══════════ halaman ═══════════ */

    public function test_halaman_limbah_dan_cetakannya(): void
    {
        $t = $this->tps(['kode' => 'TPS-H', 'kapasitas_kg' => 2000]);
        $j = $this->jenis();
        $m = $this->masuk($t, $j, '2026-08-01', 120);
        $k = $this->keluar($m, '2026-08-10', 20, 'pengolahan', $this->pihak('pengolah'), $this->pihak('pengangkut'));
        $this->actingAs($this->admin);

        $this->get(route('lingkungan.limbah'))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Lingkungan/Limbah')
            // Pecahan nol hilang saat props dikirim sebagai JSON: 100.0 tiba sebagai 100.
            ->where('ringkas.kelompok', 1)->where('ringkas.tersimpanKg', 100)->has('tren.label', 12)->has('tps', 1)
            ->where('tps.0.persen', 5)->has('alerts')->where('bolehKelola', true));
        $this->get(route('lingkungan.limbah.logbook'))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Lingkungan/LimbahLogbook')
            ->has('bersisa', 1)->has('masuk', 1)->has('keluar', 1)->where('bolehKelola', true));
        $this->get(route('lingkungan.limbah.logbook.cetak', ['tps' => $t->id]))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Print/LimbahLogbook')
            ->has('dok')->has('masuk', 1)->has('keluar', 1)->where('keluar.0.nomor', $k->nomor));
        $this->get(route('lingkungan.limbah.tps'))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Lingkungan/LimbahTps')
            ->has('butir', count(LimbahB3::BUTIR))->has('tps', 1)->where('tps.0.perluInspeksi', true));
        $this->get(route('lingkungan.limbah.neraca'))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Lingkungan/LimbahNeraca')
            ->where('periode.berjalan', true)->has('neraca.baris', 1));
        $this->get(route('lingkungan.limbah.neraca.cetak'))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Print/LimbahNeraca')
            ->has('dok')->has('neraca.baris', 1));
        $this->get(route('lingkungan.limbah.daftar'))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Lingkungan/LimbahDaftar')
            ->has('jenis', 1)->where('jenis.0.masaKini', 180)->has('opsi.umum', count(LimbahB3::DAFTAR_UMUM))->where('bolehKelola', true));

        // Pengguna biasa boleh melihat tanpa formulir pengelolaan.
        $this->actingAs($this->pengguna());
        $this->get(route('lingkungan.limbah.daftar'))->assertOk()->assertInertia(fn (Assert $h) => $h->where('bolehKelola', false));

        // Data perusahaan lain tidak terjangkau.
        $lain = Company::create(['name' => 'PT Lain']);
        $tLain = $this->tps(['company_id' => $lain->id]);
        $jLain = $this->jenis(['company_id' => $lain->id]);
        $mLain = $this->masuk($tLain, $jLain, '2026-08-01', 10);
        $this->actingAs($this->pengguna(['lms_role' => 'ktt']));
        $this->put(route('lingkungan.limbah.jenis.ubah', $jLain), ['kode' => 'X', 'nama' => 'X', 'kategori' => 1, 'sumber' => 'tidak_spesifik', 'wujud' => 'padat', 'satuan' => 'kg', 'kg_per_satuan' => 1])
            ->assertNotFound();
        $this->post(route('lingkungan.limbah.tps.inspeksi', $tLain), ['waktu' => '2026-08-20T08:00', 'pemeriksa' => 'X', 'hasil' => $this->semuaBaik()])->assertNotFound();
        $this->post(route('lingkungan.limbah.masuk.batal', $mLain))->assertNotFound();
        $this->get(route('lingkungan.limbah.logbook'))->assertOk()->assertInertia(fn (Assert $h) => $h->has('bersisa', 1));
    }
}
