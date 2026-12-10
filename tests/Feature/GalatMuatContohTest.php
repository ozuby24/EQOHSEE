<?php

namespace Tests\Feature;

use App\Models\{Company, MineOperationalRecord, User};
use App\Support\RingkasGalat;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Tests\TestCase;

/**
 * Pemuatan data contoh yang gagal harus mengatakan DI MANA ia gagal.
 *
 * Pesan bawaan Laravel untuk galat basis data memuat SQL lengkap beserta isi
 * kolom yang dikirim. Di layar Pusat Kendali itu panjang, berisi data, dan
 * tidak menjawab pertanyaan satu-satunya orang yang membacanya: modul mana
 * yang gagal. Yang ditampilkan kini tahap, tabel, dan alasan dari mesin basis
 * data. Rincian lengkapnya ke log, dan datanya kembali seperti sebelum tombol
 * ditekan.
 */
class GalatMuatContohTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        // Uji batas waktu menyentuh pengaturan proses; kembalikan supaya tidak mengikat uji sesudahnya.
        ini_set('max_execution_time', '0');
        @set_time_limit(0);

        parent::tearDown();
    }

    private function galatBasisData(string $sql, array $isi, string $pesanMesin, string $sqlstate, int $kode): QueryException
    {
        $pdo = new \PDOException('SQLSTATE['.$sqlstate.']: '.$pesanMesin);
        $pdo->errorInfo = [$sqlstate, $kode, $pesanMesin];

        return new QueryException('mysql', $sql, $isi, $pdo);
    }

    /* ═══════════ ringkasan galat ═══════════ */

    public function test_galat_basis_data_diringkas_tanpa_sql_dan_isi_kolom(): void
    {
        $e = $this->galatBasisData(
            'insert into `energi_laporan` (`judul`, `snapshot`) values (?, ?)',
            ['RAHASIA-ISI-KOLOM', '{"x":1}'],
            "Data too long for column 'judul' at row 1", '22001', 1406,
        );

        $ringkas = RingkasGalat::dari($e);

        $this->assertStringContainsString('kesalahan basis data pada tabel energi_laporan', $ringkas);
        $this->assertStringContainsString('SQLSTATE 22001', $ringkas);
        $this->assertStringContainsString('kode 1406', $ringkas);
        $this->assertStringContainsString("Data too long for column 'judul' at row 1", $ringkas);
        $this->assertStringNotContainsString('RAHASIA-ISI-KOLOM', $ringkas, 'Isi kolom tidak boleh ikut tampil.');
        $this->assertStringNotContainsString('insert into', $ringkas, 'SQL lengkap tidak boleh ikut tampil.');
    }

    public function test_tabel_dikenali_dari_berbagai_jenis_pernyataan(): void
    {
        foreach ([
            'delete from `mine_operational_records` where `company_id` = ?' => 'mine_operational_records',
            'update "energi_periode" set "status" = ? where "id" = ?'       => 'energi_periode',
            'select * from energi_jejak where id = ?'                       => 'energi_jejak',
        ] as $sql => $tabel) {
            $this->assertStringContainsString(
                'pada tabel '.$tabel,
                RingkasGalat::dari($this->galatBasisData($sql, [], 'x', 'HY000', 1)),
            );
        }
    }

    public function test_tanpa_errorinfo_pesan_pdo_dipakai_tanpa_awalan_sqlstate(): void
    {
        $pdo = new \PDOException('SQLSTATE[HY000]: General error: 1 no such table: energi_laporan');
        $e = new QueryException('sqlite', 'select * from energi_laporan', [], $pdo);

        $ringkas = RingkasGalat::dari($e);

        $this->assertStringContainsString('General error: 1 no such table: energi_laporan', $ringkas);
        $this->assertStringNotContainsString('SQLSTATE[HY000]', $ringkas);
    }

    public function test_galat_biasa_menyebut_jenis_pesan_dan_lokasi_relatif(): void
    {
        $ringkas = RingkasGalat::dari(new \TypeError('nilai bukan angka'));

        $this->assertStringStartsWith('TypeError: nilai bukan angka (tests/Feature/GalatMuatContohTest.php:', $ringkas);
        $this->assertStringNotContainsString(base_path(), $ringkas, 'Jalur server tidak ikut tampil.');
    }

    public function test_pesan_yang_sangat_panjang_dipangkas(): void
    {
        $ringkas = RingkasGalat::dari(new \TypeError(str_repeat('abc ', 500)));

        $this->assertLessThan(450, mb_strlen($ringkas));
        $this->assertStringContainsString('…', $ringkas);
    }

    /* ═══════════ jalur rute ═══════════ */

    private function pasangPemicu(string $nama, string $kapan, string $tabel): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Pemicu SQLite dipakai untuk memaksa galat; mesin lain tidak ikut ujinya.');
        }

        DB::unprepared("CREATE TRIGGER {$nama} {$kapan} ON {$tabel} BEGIN SELECT RAISE(ABORT, 'uji: ditolak'); END");
    }

    /** @return array{0:Company,1:User,2:MineOperationalRecord} */
    private function perusahaanContoh(): array
    {
        $c = Company::create(['name' => 'PT Contoh', 'demo' => true]);
        User::factory()->create(['company_id' => $c->id]);
        $admin = User::factory()->create(['is_admin' => true]);

        $baris = MineOperationalRecord::withoutGlobalScopes()->create([
            'company_id' => $c->id, 'tanggal' => '2026-01-05', 'shift' => 'siang', 'produksi_ton' => 1000,
        ]);

        return [$c, $admin, $baris];
    }

    public function test_muat_yang_gagal_saat_mengisi_menyebut_modulnya_dan_membatalkan_semuanya(): void
    {
        $this->pasangPemicu('uji_tolak_laporan', 'BEFORE INSERT', 'energi_laporan');
        [$c, $admin, $baris] = $this->perusahaanContoh();
        Exceptions::fake();

        $this->actingAs($admin)
            ->post(route('admin.system.demo.muat', $c))
            ->assertRedirect()
            ->assertSessionHasErrors('demo');

        $pesan = session('errors')->first('demo');
        $this->assertStringContainsString('Muat ulang data contoh PT Contoh gagal', $pesan);
        $this->assertStringContainsString('saat mengisi modul energi tata kelola', $pesan);
        $this->assertStringContainsString('tabel energi_laporan', $pesan);
        $this->assertStringContainsString('uji: ditolak', $pesan);
        $this->assertStringContainsString('storage/logs/laravel.log', $pesan);
        $this->assertStringNotContainsString('insert into', $pesan, 'SQL lengkap tidak boleh tampil di layar.');

        // Transaksinya dibatalkan: baris lama yang sempat dibuang kembali, dan tidak ada yang separuh jadi.
        $this->assertNotNull(MineOperationalRecord::withoutGlobalScopes()->find($baris->id), 'Data lama harus utuh.');
        $this->assertSame(0, DB::table('energi_laporan')->where('company_id', $c->id)->count());

        Exceptions::assertReported(QueryException::class);
    }

    public function test_buang_yang_gagal_menyebut_tahap_membuang_data_lama(): void
    {
        $this->pasangPemicu('uji_tolak_hapus', 'BEFORE DELETE', 'mine_operational_records');
        [$c, $admin, $baris] = $this->perusahaanContoh();
        Exceptions::fake();

        $this->actingAs($admin)
            ->delete(route('admin.system.demo.hapus', $c))
            ->assertRedirect()
            ->assertSessionHasErrors('demo');

        $pesan = session('errors')->first('demo');
        $this->assertStringContainsString('Pembuangan data contoh PT Contoh gagal saat membuang data lama', $pesan);
        $this->assertStringContainsString('tabel mine_operational_records', $pesan);

        $this->assertNotNull(MineOperationalRecord::withoutGlobalScopes()->find($baris->id));
        Exceptions::assertReported(QueryException::class);
    }

    public function test_penolakan_yang_ditulis_pemuatnya_tampil_apa_adanya_dan_tidak_dilaporkan_sebagai_galat(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $sungguhan = Company::create(['name' => 'PT Sungguhan']);
        Exceptions::fake();

        $this->actingAs($admin)
            ->post(route('admin.system.demo.muat', $sungguhan))
            ->assertSessionHasErrors('demo');

        $pesan = session('errors')->first('demo');
        $this->assertStringContainsString('bukan perusahaan contoh', $pesan);
        $this->assertStringNotContainsString('gagal', $pesan);

        Exceptions::assertNothingReported();
    }

    /* ═══════════ batas waktu ═══════════ */

    public function test_batas_waktu_dinaikkan_bila_lebih_rendah_dari_selaan_nginx(): void
    {
        [$c, $admin] = $this->perusahaanContoh();

        ini_set('max_execution_time', '30');
        $this->actingAs($admin)->delete(route('admin.system.demo.hapus', $c));

        $this->assertSame(115, (int) ini_get('max_execution_time'), 'Batas 30 detik terlalu dekat untuk pemuatan penuh.');
    }

    public function test_tanpa_batas_dibiarkan_tanpa_batas(): void
    {
        [$c, $admin] = $this->perusahaanContoh();

        ini_set('max_execution_time', '0');
        $this->actingAs($admin)->delete(route('admin.system.demo.hapus', $c));

        $this->assertSame(0, (int) ini_get('max_execution_time'), 'Nol berarti tanpa batas; jangan dipasangi batas baru.');
    }

    public function test_batas_yang_sudah_lebih_longgar_tidak_diturunkan(): void
    {
        [$c, $admin] = $this->perusahaanContoh();

        ini_set('max_execution_time', '300');
        $this->actingAs($admin)->delete(route('admin.system.demo.hapus', $c));

        $this->assertSame(300, (int) ini_get('max_execution_time'));
    }
}
