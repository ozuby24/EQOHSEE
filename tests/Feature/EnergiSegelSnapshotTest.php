<?php

namespace Tests\Feature;

use App\Models\{ActivityLog, Company, User};
use App\Models\Energi\Laporan;
use App\Support\DataContoh;
use App\Support\Energi\{EksporLaporan, PaketFaktor, SegelSnapshot};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Hash keutuhan snapshot laporan energi/GRK terhadap kolom JSON MySQL.
 *
 * Kolom JSON MySQL 8 mengurutkan ulang kunci objek saat menyimpan: menurut
 * panjangnya, lalu menurut isinya. Snapshot yang sama isinya terbaca dengan
 * urutan lain. Hash yang dihitung dari urutan penyusun tidak cocok lagi, dan
 * lembar laporan menampilkan "TIDAK COCOK" pada laporan yang tidak diubah
 * siapa pun, termasuk seluruh laporan terbit pada data contoh.
 *
 * Basis data uji (SQLite) menjaga urutan kunci, jadi kasus itu tidak muncul
 * sendiri. Berkas ini meniru normalisasi MySQL secara terang-terangan,
 * dengan menulis ulang kolom snapshot dalam urutan yang MySQL pakai. Peniruannya
 * sudah dicocokkan dengan MySQL 8.0.46 sungguhan: untuk {"dasar","gwp_set","a"}
 * MySQL mengembalikan "a", "dasar", "gwp_set".
 */
class EnergiSegelSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;

    protected function setUp(): void
    {
        parent::setUp();

        PaketFaktor::pasang();
        $this->c = Company::create(['name' => 'PT Tambang Uji', 'doc_no_prefix' => 'TU']);
    }

    /**
     * Snapshot menyerupai hasil Pelaporan::susun: objek bersarang, daftar baris, pecahan, nol bulat.
     *
     * Dilewatkan json_encode/json_decode dulu seperti yang dilakukan penerbitan
     * laporan dan pemuat data contoh: kolom bercast `array` menulis 100.0 sebagai
     * 100, dan hash harus dihitung dari bentuk yang benar-benar tersimpan.
     */
    private function snapshot(): array
    {
        return json_decode(json_encode([
            'dasar'      => 'Permen ESDM 11/2020',
            'gwp_set'    => 'AR5',
            'perusahaan' => ['nama' => 'PT Tambang Uji', 'npwp' => '01.234.567.8-901.000'],
            'periode'    => ['2025-01-01', '2025-12-31'],
            'ringkas'    => ['gj' => 123456.75, 's1' => 100, 's2_lb' => 0, 'persen_terverifikasi' => 87.5],
            'per_sumber' => [
                ['scope' => 1, 'label' => 'Solar alat berat', 'co2e_t' => 9000.5, 'kurang' => []],
                ['scope' => 2, 'label' => 'Listrik PLN', 'co2e_t' => 1200, 'kurang' => ['ef_grid']],
            ],
            'validasi'   => ['blokir' => [], 'peringatan' => ['Faktor perlu dicocokkan']],
        ]), true);
    }

    /**
     * Urutan kunci MySQL untuk kolom JSON: objek diurutkan menurut panjang
     * kunci, lalu menurut byte; daftar tidak diubah. Berlaku rekursif.
     */
    private function urutanMysql(mixed $nilai): mixed
    {
        if (!is_array($nilai)) {
            return $nilai;
        }

        $isi = array_map(fn ($v) => $this->urutanMysql($v), $nilai);

        if (!array_is_list($isi)) {
            uksort($isi, fn ($a, $b) => strlen((string) $a) <=> strlen((string) $b) ?: strcmp((string) $a, (string) $b));
        }

        return $isi;
    }

    /** Tulis ulang kolom snapshot seperti yang akan disimpan MySQL. */
    private function simpanSepertiMysql(Laporan $l): void
    {
        $l->refresh();

        DB::table('energi_laporan')->where('id', $l->id)->update([
            'snapshot' => json_encode($this->urutanMysql($l->snapshot), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
        ]);
    }

    private function laporan(array $lain = []): Laporan
    {
        $snap = $lain['snapshot'] ?? $this->snapshot();

        return Laporan::withoutGlobalScopes()->create($lain + [
            'company_id' => $this->c->id, 'templat' => 'GRK_PU', 'tahun' => 2025, 'versi' => 1, 'status' => 'terbit',
            'periode_mulai' => '2025-01-01', 'periode_sampai' => '2025-12-31', 'judul' => 'Inventarisasi GRK 2025',
            'snapshot' => $snap, 'hash_snapshot' => Laporan::hash($snap),
        ]);
    }

    private function bacaUlang(Laporan $l): Laporan
    {
        return Laporan::withoutGlobalScopes()->findOrFail($l->id);
    }

    /* ═══════════ hash kanonik ═══════════ */

    public function test_hash_tidak_bergantung_pada_urutan_kunci(): void
    {
        $a = $this->snapshot();

        $this->assertSame(Laporan::hash($a), Laporan::hash($this->urutanMysql($a)));
        $this->assertSame(Laporan::hash($a), Laporan::hash(array_reverse($a, true)));
        $this->assertNotSame(
            json_encode($a), json_encode($this->urutanMysql($a)),
            'Peniruan harus benar-benar mengubah urutan, kalau tidak ujinya tidak menguji apa-apa.',
        );
    }

    public function test_hash_tetap_membedakan_isi_dan_urutan_daftar(): void
    {
        $a = $this->snapshot();

        $angka = $a;
        $angka['ringkas']['s1'] = 100.5;
        $this->assertNotSame(Laporan::hash($a), Laporan::hash($angka), 'Angka berubah, hash harus berubah.');

        $daftar = $a;
        $daftar['per_sumber'] = array_reverse($a['per_sumber']);
        $this->assertNotSame(Laporan::hash($a), Laporan::hash($daftar), 'Urutan baris bermakna, hash harus berubah.');
    }

    /* ═══════════ keutuhan laporan sesudah MySQL mengurutkan ulang ═══════════ */

    public function test_laporan_tetap_utuh_sesudah_mysql_mengurutkan_ulang_kunci(): void
    {
        $l = $this->laporan();
        $this->assertTrue($this->bacaUlang($l)->utuh(), 'Pada mesin yang menjaga urutan, laporan baru utuh.');

        $sebelum = DB::table('energi_laporan')->where('id', $l->id)->value('snapshot');
        $this->simpanSepertiMysql($l);
        $sesudah = DB::table('energi_laporan')->where('id', $l->id)->value('snapshot');

        $this->assertNotSame($sebelum, $sesudah, 'Teks tersimpan harus berubah urutannya.');
        $this->assertTrue($this->bacaUlang($l)->utuh(), 'Isinya sama, jadi laporan harus tetap utuh.');
    }

    public function test_hash_cara_lama_masih_dikenali_bila_urutan_kunci_terjaga(): void
    {
        $snap = $this->snapshot();
        $l = $this->laporan(['snapshot' => $snap, 'hash_snapshot' => SegelSnapshot::hashLama($snap)]);

        $this->assertTrue($this->bacaUlang($l)->utuh(), 'Laporan yang disegel sebelum hash kanonik ada tetap utuh di SQLite/PostgreSQL/MariaDB.');
    }

    public function test_snapshot_yang_diubah_atau_tanpa_hash_tidak_dianggap_utuh(): void
    {
        $l = $this->laporan();

        $diubah = $this->snapshot();
        $diubah['ringkas']['s1'] = 99.0;
        DB::table('energi_laporan')->where('id', $l->id)->update(['snapshot' => json_encode($diubah)]);
        $this->assertFalse($this->bacaUlang($l)->utuh(), 'Angka yang diubah harus terdeteksi.');

        $tanpa = $this->laporan(['hash_snapshot' => null, 'versi' => 2]);
        $this->assertFalse($this->bacaUlang($tanpa)->utuh());
    }

    /* ═══════════ ekspor: auditor dapat menghitung ulang ═══════════ */

    public function test_ekspor_json_menyebut_metode_dan_hashnya_dapat_dihitung_ulang_tanpa_aplikasi(): void
    {
        $l = $this->laporan();
        $this->simpanSepertiMysql($l);

        $data = json_decode(EksporLaporan::unduh($this->bacaUlang($l), 'json')->getContent(), true);

        $this->assertSame(SegelSnapshot::METODE, $data['laporan']['hash_metode']);

        // Hitungan yang diberikan kepada auditor: urutkan kunci objek (daftar dibiarkan), lalu SHA-256
        // atas json_encode dengan JSON_UNESCAPED_UNICODE dan JSON_PRESERVE_ZERO_FRACTION.
        $urutkan = function (mixed $n) use (&$urutkan) {
            if (!is_array($n)) {
                return $n;
            }
            $n = array_map($urutkan, $n);
            if (!array_is_list($n)) {
                ksort($n, SORT_STRING);
            }

            return $n;
        };
        $hitung = hash('sha256', json_encode($urutkan($data['snapshot']), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));

        $this->assertSame($data['laporan']['hash_snapshot'], $hitung, 'Hash di ekspor harus dapat dihitung ulang dari snapshot di ekspor yang sama.');
    }

    /* ═══════════ penyegelan ulang laporan lama di MySQL ═══════════ */

    public function test_segel_ulang_menyegel_laporan_lama_yang_urutan_aslinya_hilang(): void
    {
        $snap = $this->snapshot();
        // Keadaan di server MySQL: hash cara lama dari urutan penyusun, snapshot terbaca dalam urutan MySQL.
        $l = $this->laporan(['snapshot' => $snap, 'hash_snapshot' => SegelSnapshot::hashLama($snap)]);
        $this->simpanSepertiMysql($l);

        $this->assertFalse($this->bacaUlang($l)->utuh(), 'Prasyarat: inilah laporan yang tampil TIDAK COCOK di server.');

        $disegel = SegelSnapshot::segelUlang();

        $this->assertSame([$l->id], $disegel);
        $segar = $this->bacaUlang($l);
        $this->assertTrue($segar->utuh());
        $this->assertSame(Laporan::hash($segar->snapshot), $segar->hash_snapshot);
        $this->assertSame($snap['ringkas'], $segar->snapshot['ringkas'], 'Isi snapshot tidak boleh berubah.');

        $jejak = ActivityLog::where('action', 'Segel ulang hash laporan energi')->get();
        $this->assertCount(1, $jejak, 'Penyegelan ulang harus tercatat.');
        $this->assertSame($this->c->id, (int) $jejak->first()->company_id);
        $this->assertSame('energi', $jejak->first()->module);

        $this->assertSame([], SegelSnapshot::segelUlang(), 'Dijalankan lagi tidak menyegel apa pun.');
        $this->assertCount(1, ActivityLog::where('action', 'Segel ulang hash laporan energi')->get());
    }

    public function test_segel_ulang_tidak_menyentuh_laporan_yang_masih_cocok_atau_belum_terbit(): void
    {
        $kanonik = $this->laporan(['versi' => 1]);

        $snap = $this->snapshot();
        $lama = $this->laporan(['versi' => 2, 'snapshot' => $snap, 'hash_snapshot' => SegelSnapshot::hashLama($snap)]);

        $draf = $this->laporan(['versi' => 3, 'status' => 'draf', 'hash_snapshot' => str_repeat('a', 64)]);
        $diganti = $this->laporan(['versi' => 4, 'status' => 'diganti']);

        $hashSebelum = DB::table('energi_laporan')->pluck('hash_snapshot', 'id')->all();

        $this->assertSame([], SegelSnapshot::segelUlang());

        $this->assertSame($hashSebelum, DB::table('energi_laporan')->pluck('hash_snapshot', 'id')->all());
        $this->assertSame(0, ActivityLog::where('action', 'Segel ulang hash laporan energi')->count());
        $this->assertTrue($this->bacaUlang($kanonik)->utuh());
        $this->assertTrue($this->bacaUlang($lama)->utuh());
        $this->assertSame('draf', $this->bacaUlang($draf)->status);
        $this->assertSame('diganti', $this->bacaUlang($diganti)->status);
    }

    /* ═══════════ yang tidak cocok tetap terlihat ═══════════ */

    private function migrasi(): object
    {
        $migrator = app('migrator');

        return (new \ReflectionMethod($migrator, 'resolvePath'))
            ->invoke($migrator, database_path('migrations/2026_12_09_000001_energi_segel_hash_kanonik.php'));
    }

    public function test_tidak_cocok_menemukan_snapshot_yang_berubah_atau_tidak_terbaca(): void
    {
        $this->laporan(['versi' => 1]);

        $diubah = $this->laporan(['versi' => 2]);
        $s = $this->snapshot();
        $s['ringkas']['s1'] = 1.5;
        DB::table('energi_laporan')->where('id', $diubah->id)->update(['snapshot' => json_encode($s)]);

        $bukanObjek = $this->laporan(['versi' => 3]);
        DB::table('energi_laporan')->where('id', $bukanObjek->id)->update(['snapshot' => json_encode('teks saja')]);

        $this->laporan(['versi' => 4, 'status' => 'draf', 'hash_snapshot' => str_repeat('a', 64)]);

        $this->assertEqualsCanonicalizing(
            [$diubah->id, $bukanObjek->id],
            array_column(SegelSnapshot::tidakCocok(), 'id'),
            'Yang berubah dan yang tidak terbaca terhitung; yang cocok dan draf tidak.',
        );
    }

    public function test_migrasi_tidak_menyegel_ulang_di_mesin_selain_mysql(): void
    {
        if (SegelSnapshot::mesinMenormalkanJson()) {
            $this->markTestSkipped('Di MySQL migrasi memang menyegel ulang; lihat uji khusus MySQL di bawah.');
        }

        $l = $this->laporan();
        $s = $this->snapshot();
        $s['ringkas']['s1'] = 1.5;
        DB::table('energi_laporan')->where('id', $l->id)->update(['snapshot' => json_encode($s)]);
        $hashSebelum = $this->bacaUlang($l)->hash_snapshot;
        $this->assertFalse($this->bacaUlang($l)->utuh(), 'Prasyarat: isi snapshot berubah sesudah terbit.');

        $this->migrasi()->up();

        $this->assertFalse($this->bacaUlang($l)->utuh(), 'Di mesin yang menjaga teksnya, isi yang berubah tidak boleh ditutupi penyegelan ulang.');
        $this->assertSame($hashSebelum, $this->bacaUlang($l)->hash_snapshot);
        $this->assertSame(0, ActivityLog::where('action', 'Segel ulang hash laporan energi')->count());
    }

    /* ═══════════ data contoh ═══════════ */

    public function test_laporan_terbit_pada_data_contoh_tetap_utuh_di_mysql(): void
    {
        $demo = Company::create(['name' => 'PT Contoh', 'demo' => true]);
        User::factory()->create(['company_id' => $demo->id]);
        $admin = User::factory()->create(['is_admin' => true]);

        DataContoh::muat($demo->fresh(), $admin);

        $terbit = Laporan::withoutGlobalScopes()->where('company_id', $demo->id)
            ->whereIn('status', ['terbit', 'perlu_revisi', 'diganti'])->get();
        $this->assertGreaterThanOrEqual(3, $terbit->count(), 'Data contoh memuat laporan tahunan yang sudah terbit.');

        foreach ($terbit as $l) {
            $this->simpanSepertiMysql($l);
        }

        foreach ($terbit as $l) {
            $this->assertTrue(
                $this->bacaUlang($l)->utuh(),
                $l->templat.' v'.$l->versi.' pada data contoh harus utuh sesudah MySQL mengurutkan ulang kuncinya.',
            );
        }
    }

    /* ═══════════ khusus MySQL: tulisan snapshot tersimpan apa adanya ═══════════ */

    /**
     * Tes lain di berkas ini meniru urutan kunci MySQL. Yang satu ini tidak
     * meniru apa pun: ia hanya bermakna di MySQL/MariaDB sungguhan, dan di sanalah
     * ia menangkap bug kedua, yang tidak terlihat dari urutan kunci. Kolom JSON
     * MySQL 8 menulis ulang bilangan desimal panjang (sekitar 15% bilangan
     * berpresisi penuh berubah digit terakhirnya), sehingga hash yang sudah
     * benar pun tidak cocok. Kolom snapshot harus berupa teks, bukan JSON.
     */
    public function test_di_mysql_kolom_snapshot_menyimpan_bilangan_panjang_apa_adanya(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Hanya bermakna di MySQL/MariaDB: mesin lain menyimpan JSON apa adanya.');
        }

        $tipe = DB::selectOne(
            'select data_type as tipe from information_schema.columns '
            ."where table_schema = database() and table_name = 'energi_laporan' and column_name = 'snapshot'"
        )->tipe;
        $this->assertNotSame('json', strtolower((string) $tipe), 'Kolom JSON MySQL menulis ulang kunci dan bilangan desimal.');

        // Bilangan berpresisi penuh, seperti hasil perkalian faktor emisi dan jumlah bahan bakar.
        mt_srand(20261209);
        $baris = [];
        for ($i = 0; $i < 300; $i++) {
            $baris[] = ['label' => 'Sumber '.$i, 'co2e_t' => mt_rand() / mt_getrandmax() * 100000];
        }
        $snap = $this->snapshot();
        $snap['per_sumber'] = json_decode(json_encode($baris), true);

        $l = $this->laporan(['snapshot' => $snap, 'hash_snapshot' => Laporan::hash($snap)]);
        $segar = $this->bacaUlang($l);

        $this->assertSame($snap['per_sumber'], $segar->snapshot['per_sumber'], 'Bilangan harus kembali persis seperti yang ditulis.');
        $this->assertTrue($segar->utuh());
    }

    /**
     * Jalur peningkatan di MySQL sungguhan: kolom JSON asli, laporan yang disegel
     * dengan hash cara lama, lalu migrasi. DDL MySQL menutup transaksi uji, jadi
     * semua yang dibuat di sini dibersihkan sendiri di akhir.
     */
    public function test_migrasi_di_mysql_mengubah_kolom_json_dan_menyegel_ulang_laporan_lama(): void
    {
        if (!SegelSnapshot::mesinMenormalkanJson()) {
            $this->markTestSkipped('Hanya bermakna di MySQL sungguhan: mesin lain tidak menormalkan JSON.');
        }

        $tipeKolom = fn () => strtolower((string) DB::selectOne(
            'select data_type as tipe from information_schema.columns '
            ."where table_schema = database() and table_name = 'energi_laporan' and column_name = 'snapshot'"
        )->tipe);

        DB::statement('alter table energi_laporan modify snapshot json null');
        $this->assertSame('json', $tipeKolom(), 'Prasyarat: keadaan server yang belum diperbaiki.');

        $c = Company::create(['name' => 'PT Peningkatan '.uniqid(), 'doc_no_prefix' => 'PN']);

        try {
            mt_srand(7);
            $baris = [];
            for ($i = 0; $i < 200; $i++) {
                $baris[] = ['zz_label' => 'S'.$i, 'co2e_t' => mt_rand() / mt_getrandmax() * 100000, 'a' => $i];
            }
            $snap = $this->snapshot();
            $snap['per_sumber'] = json_decode(json_encode($baris), true);

            $id = DB::table('energi_laporan')->insertGetId([
                'company_id' => $c->id, 'templat' => 'GRK_PU', 'tahun' => 2025, 'versi' => 1, 'status' => 'terbit',
                'periode_mulai' => '2025-01-01', 'periode_sampai' => '2025-12-31', 'judul' => 'Inventarisasi GRK 2025',
                'snapshot' => json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
                'hash_snapshot' => SegelSnapshot::hashLama($snap),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->assertFalse(
                Laporan::withoutGlobalScopes()->findOrFail($id)->utuh(),
                'Prasyarat: kolom JSON MySQL menulis ulang isinya, jadi laporan tampil TIDAK COCOK.',
            );

            $this->migrasi()->up();

            $this->assertNotSame('json', $tipeKolom(), 'Kolom snapshot harus menjadi teks.');
            $this->assertTrue(Laporan::withoutGlobalScopes()->findOrFail($id)->utuh(), 'Laporan lama harus disegel ulang.');
            $this->assertSame(1, ActivityLog::where('action', 'Segel ulang hash laporan energi')->where('company_id', $c->id)->count());
        } finally {
            ActivityLog::where('company_id', $c->id)->delete();
            DB::table('energi_laporan')->where('company_id', $c->id)->delete();
            Company::withoutGlobalScopes()->whereKey($c->id)->delete();
        }
    }
}
