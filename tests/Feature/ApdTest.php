<?php

namespace Tests\Feature;

use App\Models\ApdDistribusi;
use App\Models\ApdKebutuhan;
use App\Models\ApdObservasi;
use App\Models\ApdPemusnahan;
use App\Models\Company;
use App\Models\GudangBarang;
use App\Models\GudangMutasi;
use App\Models\Miners\Jabatan;
use App\Models\Miners\Pekerja;
use App\Models\User;
use App\Support\Apd;
use App\Support\Gudang;
use App\Support\PeringatanApd;
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * APD pekerja (Update 81): matriks per jabatan, keadaan tiap pekerja,
 * penyerahan dari stok gudang beserta penggantian dan pembatalannya,
 * observasi kepatuhan, pemusnahan dengan berita acara, peringatan, dan
 * halaman-halamannya.
 */
class ApdTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-08-20 09:00:00', Waktu::zona()));
        $this->c = Company::create(['name' => 'PT Uji APD']);
        $this->admin = User::factory()->create(['company_id' => $this->c->id, 'is_admin' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /* ═══════════ bahan uji ═══════════ */

    private function jabatan(string $nama = 'Operator Uji'): Jabatan
    {
        return Jabatan::withoutGlobalScopes()->create(['nama' => $nama]);
    }

    private function pekerja(array $isi = []): Pekerja
    {
        return Pekerja::withoutGlobalScopes()->create($isi + [
            'company_id'    => $this->c->id,
            'nama'          => 'Pekerja Uji',
            'no_registrasi' => 'REG-'.uniqid(),
            'no_induk'      => 'NI-'.random_int(1000, 9999),
            'status'        => 'aktif',
            'tanggal_masuk' => '2025-01-01',
        ]);
    }

    private function barang(string $jenis = 'kepala', float $stok = 10, ?int $masa = 24, array $isi = []): GudangBarang
    {
        $b = GudangBarang::withoutGlobalScopes()->create($isi + [
            'company_id' => $this->c->id, 'kode' => 'APD-'.uniqid(), 'nama' => 'Barang '.$jenis, 'kategori' => 'apd',
            'satuan' => 'unit', 'jenis_apd' => $jenis, 'masa_pakai_bulan' => $masa, 'aktif' => true,
        ]);
        if ($stok > 0) {
            GudangMutasi::withoutGlobalScopes()->create([
                'company_id' => $b->company_id, 'barang_id' => $b->id, 'jenis' => 'masuk', 'tanggal' => '2026-01-05',
                'jumlah' => $stok, 'nomor' => 'MSK-'.$b->id,
            ]);
        }

        return $b;
    }

    /** Baris matriks; company null = bawaan bersama (ditulis langsung supaya tidak diisi perusahaan pengguna). */
    private function matriks(Jabatan $j, array $isi, ?int $company = null, bool $bersama = false): void
    {
        foreach ($isi as $jenis => $nilai) {
            DB::table('apd_kebutuhans')->insert([
                'company_id' => $bersama ? null : ($company ?? $this->c->id), 'jabatan_id' => $j->id, 'jenis' => $jenis,
                'sifat' => is_int($nilai) ? 'wajib' : 'kondisional', 'jumlah' => is_int($nilai) ? $nilai : 1,
                'keterangan' => is_int($nilai) ? null : $nilai, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function serahLangsung(Pekerja $p, GudangBarang $b, string $tanggal, array $isi = []): ApdDistribusi
    {
        return ApdDistribusi::withoutGlobalScopes()->create($isi + [
            'company_id' => $p->company_id, 'pekerja_id' => $p->id, 'barang_id' => $b->id, 'jenis' => $b->jenis_apd,
            'tanggal' => $tanggal, 'jumlah' => 1, 'alasan' => 'baru', 'status' => 'dipakai',
            'jatuh_tempo' => Apd::jatuhTempo($tanggal, $b->masa_pakai_bulan)?->toDateString(),
        ]);
    }

    private function pengguna(array $isi = []): User
    {
        return User::factory()->create($isi + ['company_id' => $this->c->id]);
    }

    /* ═══════════ matriks ═══════════ */

    public function test_matriks_perusahaan_menggantikan_bawaan_bersama_hanya_bagi_perusahaan_itu(): void
    {
        $j = $this->jabatan();
        $this->matriks($j, ['kepala' => 1], bersama: true);
        $lain = Company::create(['name' => 'PT Lain']);

        $this->assertSame(['kepala'], Apd::matriks($this->c->id)->get($j->id)->pluck('jenis')->all());

        $this->actingAs($this->admin);
        $this->post(route('gudang.apd.matriks.simpan', $j), ['sel' => [
            'kepala' => ['sifat' => 'wajib', 'jumlah' => 1],
            'kaki'   => ['sifat' => 'wajib', 'jumlah' => 1],
            'jatuh'  => ['sifat' => 'kondisional'],
        ]])->assertSessionHasErrors('sel.jatuh.keterangan');

        $this->post(route('gudang.apd.matriks.simpan', $j), ['sel' => [
            'kepala' => ['sifat' => 'wajib', 'jumlah' => 1],
            'kaki'   => ['sifat' => 'wajib', 'jumlah' => 2],
            'jatuh'  => ['sifat' => 'kondisional', 'keterangan' => 'Bekerja di ketinggian'],
            'mata'   => ['sifat' => ''],
        ]])->assertSessionHasNoErrors();

        $this->assertSame(3, ApdKebutuhan::withoutGlobalScopes()->where('company_id', $this->c->id)->count());
        $this->assertSame(1, ApdKebutuhan::withoutGlobalScopes()->whereNull('company_id')->count(), 'Bawaan bersama tidak ikut berubah.');
        $this->assertSame(['kepala', 'kaki', 'jatuh'], Apd::matriks($this->c->id)->get($j->id)->pluck('jenis')->all());
        $this->assertSame(['kepala'], Apd::matriks($lain->id)->get($j->id)->pluck('jenis')->all());

        // Pekerja dua perusahaan pada jabatan yang sama dinilai dengan matriks perusahaannya masing-masing.
        $sini = $this->pekerja(['jabatan_id' => $j->id, 'nama' => 'Orang Sini']);
        $sana = $this->pekerja(['jabatan_id' => $j->id, 'nama' => 'Orang Sana', 'company_id' => $lain->id]);
        $semua = Apd::keadaanSemua();
        $this->assertSame(['kepala', 'kaki', 'jatuh'], array_column($semua[$sini->id]['keadaan']['baris'], 'jenis'));
        $this->assertSame(['kepala'], array_column($semua[$sana->id]['keadaan']['baris'], 'jenis'));

        // Simpan ulang mengganti seluruh baris jabatan itu.
        $this->post(route('gudang.apd.matriks.simpan', $j), ['sel' => ['kepala' => ['sifat' => 'wajib', 'jumlah' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame(1, ApdKebutuhan::withoutGlobalScopes()->where('company_id', $this->c->id)->count());

        $this->actingAs($this->pengguna());
        $this->post(route('gudang.apd.matriks.simpan', $j), ['sel' => []])->assertForbidden();
    }

    /* ═══════════ keadaan pekerja ═══════════ */

    public function test_keadaan_pekerja_menurut_matriks_dan_masa_pakai(): void
    {
        $j = $this->jabatan();
        $this->matriks($j, ['kepala' => 1, 'kaki' => 1, 'jatuh' => 'Di ketinggian']);
        $helm = $this->barang('kepala', 10, 24);
        $sepatu = $this->barang('kaki', 10, 12);
        $p = $this->pekerja(['jabatan_id' => $j->id]);
        $this->actingAs($this->admin);

        // Helm sudah lewat masa pakai, sepatu belum ada.
        $this->serahLangsung($p, $helm, '2024-08-01');
        $k = Apd::keadaanSemua()[$p->id]['keadaan'];
        $this->assertSame('kurang', $k['keadaan']);
        $this->assertSame(1, $k['kurang']);
        $this->assertSame(1, $k['tempo']);
        $this->assertTrue($k['bermatriks']);
        $baris = collect($k['baris'])->keyBy('jenis');
        $this->assertSame('opsional', $baris['jatuh']['status'], 'Yang dipakai bila bahayanya ada tidak dihitung kurang.');

        // Sepatu datang: tinggal helm yang lewat masa pakai.
        $this->serahLangsung($p, $sepatu, '2026-08-01');
        $this->assertSame('tempo', Apd::keadaanSemua()[$p->id]['keadaan']['keadaan']);

        // Helm diganti; yang baru habis dalam 10 hari.
        ApdDistribusi::withoutGlobalScopes()->where('jenis', 'kepala')->update(['status' => 'kembali', 'kembali_pada' => '2026-08-01', 'kondisi' => 'aus']);
        $this->serahLangsung($p, $helm, '2024-08-30');
        $k = Apd::keadaanSemua()[$p->id]['keadaan'];
        $this->assertSame('segera', $k['keadaan']);
        $this->assertSame(10, collect($k['baris'])->firstWhere('jenis', 'kepala')['sisa']);

        ApdDistribusi::withoutGlobalScopes()->where('jenis', 'kepala')->where('status', 'dipakai')->update(['jatuh_tempo' => '2028-08-20']);
        $this->assertSame('lengkap', Apd::keadaanSemua()[$p->id]['keadaan']['keadaan']);

        // Tanpa jabatan dan jabatan tanpa matriks.
        $tanpaJabatan = $this->pekerja(['nama' => 'Tanpa Jabatan']);
        $tanpaMatriks = $this->pekerja(['nama' => 'Tanpa Matriks', 'jabatan_id' => $this->jabatan('Juru Masak')->id]);
        $semua = Apd::keadaanSemua();
        $this->assertSame('tanpa_jabatan', $semua[$tanpaJabatan->id]['keadaan']['keadaan']);
        $this->assertSame('tanpa_matriks', $semua[$tanpaMatriks->id]['keadaan']['keadaan']);
        $this->assertFalse($semua[$tanpaMatriks->id]['keadaan']['bermatriks']);

        // Pekerja nonaktif tidak dinilai.
        $p->update(['status' => 'nonaktif']);
        $this->assertFalse(Apd::keadaanSemua()->has($p->id));
    }

    /* ═══════════ penyerahan ═══════════ */

    public function test_penyerahan_mencatat_mutasi_keluar_dan_mengurangi_stok(): void
    {
        $helm = $this->barang('kepala', 10, 24);
        $p = $this->pekerja(['nama' => 'Penerima Uji']);
        $this->actingAs($this->admin);
        $simpan = fn (array $isi) => $this->post(route('gudang.apd.distribusi.simpan', $p), $isi + [
            'barang_id' => $helm->id, 'tanggal' => '2026-08-20', 'jumlah' => 1, 'alasan' => 'baru',
        ]);

        $simpan([])->assertSessionHasNoErrors()->assertRedirect();

        $d = ApdDistribusi::withoutGlobalScopes()->sole();
        $this->assertSame('kepala', $d->jenis);
        $this->assertSame('2028-08-20', $d->jatuh_tempo->toDateString());
        $this->assertSame('dipakai', $d->status);
        $m = GudangMutasi::withoutGlobalScopes()->find($d->gudang_mutasi_id);
        $this->assertSame('keluar', $m->jenis);
        $this->assertSame('GDK/2026-08/0001', $m->nomor);
        $this->assertStringContainsString('Penerima Uji', $m->pihak);
        $this->assertEquals(9.0, Gudang::stok($helm->fresh()));

        $simpan([])->assertSessionHasErrors('alasan');                       // sudah memegang helm
        $simpan(['alasan' => 'tambahan', 'jumlah' => 20])->assertSessionHasErrors('jumlah');
        $simpan(['alasan' => 'tambahan', 'tanggal' => '2026-08-21'])->assertSessionHasErrors('tanggal');
        $simpan(['alasan' => 'tambahan', 'tanggal' => '2024-12-31'])->assertSessionHasErrors('tanggal');   // sebelum masuk kerja

        $material = GudangBarang::withoutGlobalScopes()->create(['company_id' => $this->c->id, 'kode' => 'MTR-UJI', 'nama' => 'Ban', 'kategori' => 'material', 'satuan' => 'unit', 'aktif' => true]);
        $simpan(['barang_id' => $material->id, 'alasan' => 'tambahan'])->assertSessionHasErrors('barang_id');
        $tanpaJenis = $this->barang('kepala', 5, 24, ['jenis_apd' => null]);
        $simpan(['barang_id' => $tanpaJenis->id, 'alasan' => 'tambahan'])->assertSessionHasErrors('barang_id');

        $simpan(['alasan' => 'tambahan', 'jumlah' => 2])->assertSessionHasNoErrors();
        $this->assertEquals(7.0, Gudang::stok($helm->fresh()));

        $p->update(['status' => 'resign']);
        $simpan(['alasan' => 'tambahan'])->assertSessionHasErrors('barang_id');
        $this->assertSame(2, ApdDistribusi::withoutGlobalScopes()->count());

        // Pengguna tanpa peran pengelola tidak dapat menyerahkan.
        $p->update(['status' => 'aktif']);
        $this->actingAs($this->pengguna());
        $simpan(['alasan' => 'tambahan'])->assertForbidden();
        $this->actingAs($this->pengguna(['ohse_role' => 'ohse']));
        $simpan(['alasan' => 'tambahan'])->assertSessionHasNoErrors();

        // Pencatatan awal: APD yang sudah dipegang dan sudah tercatat keluar tidak memotong stok lagi.
        $sepatu = $this->barang('kaki', 0, 12);
        $simpan(['barang_id' => $sepatu->id])->assertSessionHasErrors('jumlah');
        $simpan(['alasan' => 'ganti_masa', 'awal' => true])->assertSessionHasErrors('awal');
        $simpan(['barang_id' => $sepatu->id, 'tanggal' => '2026-03-01', 'awal' => true])->assertSessionHasNoErrors();
        $awal = ApdDistribusi::withoutGlobalScopes()->where('barang_id', $sepatu->id)->sole();
        $this->assertNull($awal->gudang_mutasi_id);
        $this->assertSame('2027-03-01', $awal->jatuh_tempo->toDateString());
        $this->assertSame(0, GudangMutasi::withoutGlobalScopes()->where('barang_id', $sepatu->id)->count());
        $this->assertEquals(0.0, Gudang::stok($sepatu->fresh()));
    }

    public function test_penggantian_menandai_apd_lama_dan_pembatalan_memulihkannya(): void
    {
        $helm = $this->barang('kepala', 10, 24);
        $sepatu = $this->barang('kaki', 10, 12);
        $p = $this->pekerja();
        $lama = $this->serahLangsung($p, $helm, '2026-08-01');
        $this->actingAs($this->admin);
        $ganti = fn (array $isi) => $this->post(route('gudang.apd.distribusi.simpan', $p), $isi + [
            'barang_id' => $helm->id, 'tanggal' => '2026-08-20', 'jumlah' => 1, 'alasan' => 'ganti_rusak', 'menggantikan_id' => $lama->id,
        ]);

        $ganti(['menggantikan_id' => null])->assertSessionHasErrors('menggantikan_id');
        $ganti([])->assertSessionHasErrors('kondisi');
        $ganti(['kondisi' => 'baik'])->assertSessionHasErrors('kondisi');
        $ganti(['barang_id' => $sepatu->id, 'kondisi' => 'rusak'])->assertSessionHasErrors('menggantikan_id');
        $ganti(['kondisi' => 'rusak', 'tanggal' => '2026-07-31'])->assertSessionHasErrors('tanggal');

        $ganti(['kondisi' => 'rusak'])->assertSessionHasNoErrors();
        $lama->refresh();
        $this->assertSame('kembali', $lama->status);
        $this->assertSame('2026-08-20', $lama->kembali_pada->toDateString());
        $this->assertSame('rusak', $lama->kondisi);
        $baru = ApdDistribusi::withoutGlobalScopes()->where('menggantikan_id', $lama->id)->sole();
        $this->assertEquals(9.0, Gudang::stok($helm->fresh()));

        // Dibatalkan pada hari yang sama: stok dan APD lamanya pulih.
        $this->post(route('gudang.apd.distribusi.batal', $baru))->assertRedirect();
        $this->assertNull(ApdDistribusi::withoutGlobalScopes()->find($baru->id));
        $this->assertSame(0, GudangMutasi::withoutGlobalScopes()->where('jenis', 'keluar')->count());
        $this->assertEquals(10.0, Gudang::stok($helm->fresh()));
        $lama->refresh();
        $this->assertSame('dipakai', $lama->status);
        $this->assertNull($lama->kembali_pada);
        $this->assertNull($lama->kondisi);

        // Hilang: APD lama tercatat hilang tanpa kondisi.
        $ganti(['alasan' => 'ganti_hilang'])->assertSessionHasNoErrors();
        $lama->refresh();
        $this->assertSame('hilang', $lama->status);
        $this->assertNull($lama->kondisi);
        $baru = ApdDistribusi::withoutGlobalScopes()->where('menggantikan_id', $lama->id)->sole();

        // Esok harinya pembatalan tidak lagi dibolehkan.
        Carbon::setTestNow(Carbon::parse('2026-08-21 09:00:00', Waktu::zona()));
        $this->post(route('gudang.apd.distribusi.batal', $baru))->assertForbidden();
        $this->assertNotNull(ApdDistribusi::withoutGlobalScopes()->find($baru->id));
    }

    public function test_pengembalian_dan_kehilangan(): void
    {
        $helm = $this->barang('kepala', 10, 24);
        $p = $this->pekerja();
        $d = $this->serahLangsung($p, $helm, '2026-08-10');
        $this->actingAs($this->admin);
        $kembali = fn (ApdDistribusi $x, array $isi) => $this->post(route('gudang.apd.distribusi.kembali', $x), $isi + ['status' => 'kembali', 'tanggal' => '2026-08-20']);

        $kembali($d, [])->assertSessionHasErrors('kondisi');
        $kembali($d, ['kondisi' => 'aus', 'tanggal' => '2026-08-05'])->assertSessionHasErrors('tanggal');
        $kembali($d, ['kondisi' => 'terkontaminasi'])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame('kembali', $d->status);
        $this->assertSame('terkontaminasi', $d->kondisi);
        $kembali($d, ['kondisi' => 'aus'])->assertSessionHasErrors('status');

        $e = $this->serahLangsung($p, $helm, '2026-08-10');
        $kembali($e, ['status' => 'hilang', 'kondisi' => 'rusak'])->assertSessionHasNoErrors();
        $e->refresh();
        $this->assertSame('hilang', $e->status);
        $this->assertNull($e->kondisi);
    }

    /* ═══════════ kepatuhan ═══════════ */

    public function test_observasi_kepatuhan_dicatat_siapa_pun_dan_persennya_dihitung(): void
    {
        $this->actingAs($this->pengguna());
        $simpan = fn (array $isi) => $this->post(route('gudang.apd.kepatuhan.simpan'), $isi + [
            'waktu' => '2026-08-20T08:15', 'lokasi' => 'Front Uji', 'pengamat' => 'Pengamat Uji', 'jumlah_pekerja' => 10,
            'hasil' => ['kepala' => ['diamati' => 10, 'patuh' => 9], 'mata' => ['diamati' => 10, 'patuh' => 10]],
        ]);

        $simpan([])->assertSessionHasErrors('tindakan');
        $simpan(['hasil' => ['kepala' => ['diamati' => 5, 'patuh' => 6]], 'tindakan' => 'x'])->assertSessionHasErrors('hasil.kepala.patuh');
        $simpan(['hasil' => ['kepala' => ['diamati' => 11, 'patuh' => 5]], 'tindakan' => 'x'])->assertSessionHasErrors('hasil.kepala.diamati');
        $simpan(['hasil' => ['kepala' => ['diamati' => 0, 'patuh' => 0]]])->assertSessionHasErrors('hasil');
        $simpan(['waktu' => '2026-08-20T12:00', 'tindakan' => 'x'])->assertSessionHasErrors('waktu');
        $this->assertSame(0, ApdObservasi::withoutGlobalScopes()->count());

        $simpan(['tindakan' => 'Diberi pengarahan di tempat'])->assertSessionHasNoErrors();
        $o = ApdObservasi::withoutGlobalScopes()->sole();
        $this->assertSame('2026-08-20 08:15', $o->waktu->format('Y-m-d H:i'), 'Jam isian tersimpan sebagai jam setempat.');
        $this->assertSame($this->c->id, (int) $o->company_id);
        $this->assertSame(['kepala' => ['diamati' => 10, 'patuh' => 9], 'mata' => ['diamati' => 10, 'patuh' => 10]], $o->hasil);
        $r = Apd::rekapKepatuhan([$o]);
        $this->assertSame(95.0, $r['persen']);
        $this->assertSame(20, $r['diamati']);
    }

    /* ═══════════ pemusnahan ═══════════ */

    public function test_pemusnahan_b3_memerlukan_berita_acara_lengkap(): void
    {
        $helm = $this->barang('kepala', 10, 24);
        $sarung = $this->barang('tangan', 10, 3);
        $p = $this->pekerja();
        $a = $this->serahLangsung($p, $helm, '2026-07-01', ['status' => 'kembali', 'kembali_pada' => '2026-08-10', 'kondisi' => 'rusak']);
        $b = $this->serahLangsung($p, $sarung, '2026-07-01', ['status' => 'kembali', 'kembali_pada' => '2026-08-12', 'kondisi' => 'terkontaminasi']);
        $this->actingAs($this->admin);
        $dasar = ['tanggal' => '2026-08-20', 'lokasi' => 'TPS uji', 'pelaksana' => 'Pelaksana Uji', 'saksi_1' => 'Saksi Satu'];
        $simpan = fn (array $isi) => $this->post(route('gudang.apd.pemusnahan.simpan'), $isi + $dasar);

        $simpan(['metode' => 'dirusak', 'distribusi' => [$a->id, $b->id]])->assertSessionHasErrors(['metode', 'penerima', 'saksi_2']);
        $simpan(['metode' => 'limbah_b3', 'penerima' => 'PT Pengolah Uji', 'saksi_2' => 'Saksi Dua', 'distribusi' => [$a->id, $b->id], 'tanggal' => '2026-08-11'])
            ->assertSessionHasErrors('tanggal');
        $simpan(['metode' => 'dirusak'])->assertSessionHasErrors('distribusi');
        $simpan(['metode' => 'dirusak', 'distribusi' => [$a->id], 'saksi_1' => ''])->assertSessionHasErrors('saksi_1');

        $simpan(['metode' => 'limbah_b3', 'penerima' => 'PT Pengolah Uji', 'saksi_2' => 'Saksi Dua', 'distribusi' => [$a->id, $b->id]])
            ->assertSessionHasNoErrors()->assertRedirect(route('gudang.apd.pemusnahan'));
        $ba = ApdPemusnahan::withoutGlobalScopes()->sole();
        $this->assertSame('BA-APD/2026/08/001', $ba->nomor);
        $this->assertTrue($ba->b3);
        $this->assertSame(2, $ba->jumlahSatuan());
        $this->assertSame(2, ApdDistribusi::withoutGlobalScopes()->where('pemusnahan_id', $ba->id)->count());

        // Yang sudah dimusnahkan tidak dapat dipilih lagi.
        $simpan(['metode' => 'dirusak', 'distribusi' => [$a->id]])->assertSessionHasErrors('distribusi');

        // Barang rusak dari stok: mutasi rusak, nomor berikutnya.
        $simpan(['metode' => 'dirusak', 'stok' => [['barang_id' => $helm->id, 'jumlah' => 50]]])->assertSessionHasErrors('stok');
        $simpan(['metode' => 'dirusak', 'stok' => [['barang_id' => $helm->id, 'jumlah' => 2]]])->assertSessionHasNoErrors();
        $kedua = ApdPemusnahan::withoutGlobalScopes()->where('id', '!=', $ba->id)->sole();
        $this->assertSame('BA-APD/2026/08/002', $kedua->nomor);
        $this->assertFalse($kedua->b3);
        $this->assertSame(1, GudangMutasi::withoutGlobalScopes()->where('jenis', 'rusak')->count());
        $this->assertEquals(8.0, Gudang::stok($helm->fresh()));
        $this->assertSame(2, $kedua->jumlahSatuan());

        // Nomor manifes menyusul; peringatannya hilang sesudah diisi.
        $kode = fn () => array_column(PeringatanApd::susun(), 'kode');
        $this->assertContains('apd-manifes-'.$ba->id, $kode());
        $this->post(route('gudang.apd.pemusnahan.manifes', $ba), ['manifes' => 'MNF-UJI-01'])->assertSessionHasNoErrors();
        $this->assertSame('MNF-UJI-01', $ba->fresh()->manifes);
        $this->assertNotContains('apd-manifes-'.$ba->id, $kode());

        $this->actingAs($this->pengguna());
        $simpan(['metode' => 'dirusak', 'stok' => [['barang_id' => $helm->id, 'jumlah' => 1]]])->assertForbidden();
    }

    /* ═══════════ peringatan ═══════════ */

    public function test_peringatan_apd(): void
    {
        $j = $this->jabatan('Operator Uji');
        $this->matriks($j, ['kepala' => 1]);
        $tanpa = $this->jabatan('Jabatan Tanpa Matriks');
        $sarung = $this->barang('tangan', 10, 3);
        $this->barang('kepala', 0, 24);                                        // helm habis
        $this->barang('mata', 5, 6, ['jenis_apd' => null, 'nama' => 'Kacamata tanpa jenis']);

        $this->pekerja(['jabatan_id' => $j->id, 'nama' => 'Kurang Helm']);
        $lewat = $this->pekerja(['jabatan_id' => $tanpa->id, 'nama' => 'Sarung Lewat']);
        $this->serahLangsung($lewat, $sarung, '2026-01-01');                 // masa pakai 3 bulan: lewat
        $keluar = $this->pekerja(['nama' => 'Sudah Keluar', 'status' => 'resign']);
        $this->serahLangsung($keluar, $sarung, '2026-08-01');
        $this->serahLangsung($lewat, $sarung, '2026-06-01', ['status' => 'kembali', 'kembali_pada' => '2026-07-10', 'kondisi' => 'terkontaminasi']);
        $this->serahLangsung($lewat, $sarung, '2026-06-01', ['status' => 'kembali', 'kembali_pada' => '2026-07-10', 'kondisi' => 'baik']);

        ApdObservasi::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'waktu' => Carbon::parse('2026-07-31 10:00', Waktu::zona()), 'lokasi' => 'Front Uji',
            'pengamat' => 'Pengamat', 'jumlah_pekerja' => 10, 'hasil' => ['kepala' => ['diamati' => 10, 'patuh' => 7]], 'tindakan' => 'x',
        ]);
        $ba = ApdPemusnahan::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'nomor' => 'BA-APD/2026/08/001', 'tanggal' => '2026-08-05', 'metode' => 'limbah_b3', 'b3' => true,
            'penerima' => 'PT Pengolah Uji', 'pelaksana' => 'Pelaksana', 'saksi_1' => 'A', 'saksi_2' => 'B',
        ]);

        $this->actingAs($this->admin);
        $p = collect(PeringatanApd::susun())->keyBy('kode');

        foreach (['apd-kurang', 'apd-tempo', 'apd-stok-kepala', 'apd-matriks', 'apd-tanpa-jenis', 'apd-kepatuhan', 'apd-musnah', 'apd-manifes-'.$ba->id, 'apd-keluar'] as $k) {
            $this->assertTrue($p->has($k), "Peringatan {$k} tidak muncul. Yang ada: ".$p->keys()->implode(', '));
        }
        $this->assertFalse($p->has('apd-observasi'), 'Ada observasi dalam 30 hari terakhir.');
        $this->assertSame('tinggi', $p['apd-kepatuhan']['level'], 'Kepatuhan 70% di bawah batas gawat.');
        $this->assertSame('tinggi', $p['apd-musnah']['level'], 'Ada yang terkontaminasi B3.');
        $this->assertStringStartsWith('1 APD', $p['apd-musnah']['judul'], 'Yang kembali masih layak tidak diingatkan.');
        $this->assertStringContainsString('Jabatan Tanpa Matriks', $p['apd-matriks']['ket']);
        $this->assertSame('tinggi', PeringatanApd::susun()[0]['level'], 'Yang tinggi di atas.');

        // Tanpa observasi 30 hari terakhir: diingatkan.
        ApdObservasi::withoutGlobalScopes()->delete();
        $this->assertContains('apd-observasi', array_column(PeringatanApd::susun(), 'kode'));
    }

    /* ═══════════ halaman ═══════════ */

    public function test_halaman_apd_dan_cetakannya(): void
    {
        $j = $this->jabatan();
        $this->matriks($j, ['kepala' => 1, 'kaki' => 1]);
        $helm = $this->barang('kepala', 10, 24);
        $p = $this->pekerja(['jabatan_id' => $j->id, 'nama' => 'Pekerja Halaman']);
        $d = $this->serahLangsung($p, $helm, '2026-08-01');
        $ba = ApdPemusnahan::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'nomor' => 'BA-APD/2026/08/001', 'tanggal' => '2026-08-05', 'metode' => 'dirusak',
            'pelaksana' => 'Pelaksana', 'saksi_1' => 'A',
        ]);
        $this->actingAs($this->admin);

        $this->get(route('gudang.apd'))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Gudang/Apd')
            ->where('ringkas.pekerja', 1)->where('ringkas.kurang', 1)->has('perkiraan', count(Apd::JENIS))->has('tren.label', 12)->has('alerts'));
        $this->get(route('gudang.apd.matriks'))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Gudang/ApdMatriks')
            ->has('jenis', count(Apd::JENIS))->where('bolehUbah', true));
        $this->get(route('gudang.apd.pekerja', ['keadaan' => 'kurang']))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Gudang/ApdPekerja')
            ->has('pekerja', 1)->where('pekerja.0.nama', 'Pekerja Halaman')->where('hitung.kurang', 1));
        $this->get(route('gudang.apd.kartu', $p))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Gudang/ApdKartu')
            ->where('keadaan.keadaan', 'kurang')->has('dipakai', 1)->where('dipakai.0.bolehBatal', true)->has('barang', 1)->where('bolehSerah', true));
        $this->get(route('gudang.apd.kepatuhan'))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Gudang/ApdKepatuhan'));
        $this->get(route('gudang.apd.pemusnahan'))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Gudang/ApdPemusnahan')
            ->has('ba', 1)->where('bolehKelola', true));
        $this->get(route('gudang.apd.kartu.cetak', $p))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Print/ApdKartu')
            ->has('dok')->has('riwayat', 1)->where('pekerja.nama', 'Pekerja Halaman'));
        $this->get(route('gudang.apd.pemusnahan.cetak', $ba))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Print/ApdPemusnahan')
            ->has('dok')->where('ba.nomor', 'BA-APD/2026/08/001'));

        // Pengguna biasa boleh melihat, tetapi tidak mendapat formulir pengelolaan.
        $this->actingAs($this->pengguna());
        $this->get(route('gudang.apd.kartu', $p))->assertOk()->assertInertia(fn (Assert $h) => $h->where('bolehSerah', false)->where('dipakai.0.bolehBatal', false));
        $this->post(route('gudang.apd.distribusi.batal', $d))->assertForbidden();

        // Data perusahaan lain tidak terjangkau.
        $lain = Company::create(['name' => 'PT Lain']);
        $orangLain = $this->pekerja(['company_id' => $lain->id, 'nama' => 'Orang Lain']);
        $baLain = ApdPemusnahan::withoutGlobalScopes()->create([
            'company_id' => $lain->id, 'nomor' => 'BA-APD/2026/08/001', 'tanggal' => '2026-08-05', 'metode' => 'dirusak', 'pelaksana' => 'P', 'saksi_1' => 'A',
        ]);
        $this->actingAs($this->pengguna(['lms_role' => 'ktt']));
        $this->get(route('gudang.apd.kartu', $orangLain))->assertNotFound();
        $this->get(route('gudang.apd.pemusnahan.cetak', $baLain))->assertNotFound();
        $this->post(route('gudang.apd.distribusi.simpan', $orangLain), ['barang_id' => $helm->id, 'tanggal' => '2026-08-20', 'jumlah' => 1, 'alasan' => 'baru'])->assertNotFound();
    }

    public function test_jenis_apd_pada_barang_gudang(): void
    {
        $this->actingAs($this->admin);
        $isi = ['kode' => 'APD-UJI-1', 'nama' => 'Helm uji', 'kategori' => 'apd', 'satuan' => 'unit', 'masa_pakai_bulan' => 24, 'jenis_apd' => 'kepala'];

        $this->post(route('gudang.barang.simpan'), ['jenis_apd' => 'sembarang'] + $isi)->assertSessionHasErrors('jenis_apd');
        $this->post(route('gudang.barang.simpan'), $isi)->assertSessionHasNoErrors();
        $this->assertSame('kepala', GudangBarang::withoutGlobalScopes()->where('kode', 'APD-UJI-1')->value('jenis_apd'));

        $this->post(route('gudang.barang.simpan'), ['kode' => 'MTR-UJI-1', 'kategori' => 'material'] + $isi)->assertSessionHasNoErrors();
        $this->assertNull(GudangBarang::withoutGlobalScopes()->where('kode', 'MTR-UJI-1')->value('jenis_apd'), 'Jenis APD hanya untuk kategori APD.');
    }
}
