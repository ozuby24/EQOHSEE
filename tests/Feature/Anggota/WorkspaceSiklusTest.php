<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\{Langganan, Paket, Riwayat};
use App\Models\Company;
use App\Models\Pembelian\Pesanan;
use App\Support\Anggota\{Hak, Siklus};
use App\Support\Pembelian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Workspace + uji coba Gold sekali per akun (FSD §5.1) dan siklus harian (FSD §6). */
class WorkspaceSiklusTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function membuat_workspace_memindahkan_pengguna_dan_memulai_uji_coba_silver(): void
    {
        $u = $this->bronze();

        $this->actingAs($u)->post('/workspace/baru', ['nama' => 'PT Batu Bara Maju', 'izin' => 'IUP', 'komoditas' => 'Batubara'])
            ->assertRedirect('/langganan')->assertSessionHas('sukses');

        $u->refresh();
        $c = $u->company;
        $this->assertFalse($c->demo);
        $this->assertSame('induk', $c->kategori);
        $this->assertSame($u->id, (int) $c->pemilik_user_id);

        $l = Langganan::hidupUntuk($c->id);
        $this->assertSame(Langganan::UJI_COBA, $l->status);
        // Update 35: uji coba Silver 7 hari (bukan lagi Gold 14 hari).
        $this->assertSame('SILVER', $l->paket->kode);
        $this->assertSame(today()->addDays(7)->toDateString(), $l->berakhir->toDateString());
        $this->assertSame(1, Hak::kuota($u, 'kuota.iujp'), 'Uji coba Silver: satu IUJP.');
        $this->assertTrue(Hak::boleh($u, 'audit.smkp'));
        $this->assertFalse(Hak::boleh($u, 'iklan.pembuka_modul'));

        // Akun yang sudah punya workspace tidak dapat membuat yang kedua.
        $this->actingAs($u)->post('/workspace/baru', ['nama' => 'PT Kedua', 'izin' => 'IUJP'])
            ->assertRedirect('/langganan')->assertSessionHas('galat');
        $this->assertSame(1, Company::query()->where('demo', false)->count());
    }

    #[Test]
    public function uji_coba_hanya_sekali_per_akun(): void
    {
        $u = $this->bronze();
        Riwayat::create(['user_id' => $u->id, 'peristiwa' => 'uji_coba', 'oleh' => 'user']);

        $this->actingAs($u)->post('/workspace/baru', ['nama' => 'PT Ulang', 'izin' => 'IUJP'])->assertRedirect('/langganan');

        $this->assertNull(Langganan::hidupUntuk($u->refresh()->company_id));
        $this->assertSame('pjp', $u->company->kategori);
    }

    #[Test]
    public function rute_cloud_tidak_ada_di_mode_dedicated(): void
    {
        config(['anggota.mode' => 'dedicated']);
        $u = $this->bronze();

        $this->actingAs($u)->get('/workspace/baru')->assertRedirect('/dashboard');
        $this->actingAs($u)->get('/langganan')->assertRedirect(route('pembelian.katalog'));
        $this->actingAs($u)->post('/workspace/baru', ['nama' => 'PT X', 'izin' => 'IUP'])->assertNotFound();
        $this->assertSame(0, Company::query()->where('demo', false)->count());
        $this->get('/harga')->assertRedirect(route('katalog.publik'));
    }

    #[Test]
    public function siklus_aktif_tenggang_terbatas_berhenti(): void
    {
        $u = $this->pelanggan('SILVER');
        $l = Langganan::hidupUntuk($u->company_id);
        $berakhir = $l->berakhir->copy();

        Carbon::setTestNow($berakhir->copy()->addDay()->setTime(0, 10));
        Siklus::jalankan();
        $this->assertSame(Langganan::TENGGANG, $l->refresh()->status);
        $this->assertSame($berakhir->copy()->addDays(7)->toDateString(), $l->tenggang_sampai->toDateString());

        Carbon::setTestNow($berakhir->copy()->addDays(8)->setTime(0, 10));
        Siklus::jalankan();
        $this->assertSame(Langganan::TERBATAS, $l->refresh()->status);
        Hak::lupakan();
        $this->assertTrue(Hak::hanyaBaca($u, 'audit.smkp'));

        Carbon::setTestNow($berakhir->copy()->addDays(38)->setTime(0, 10));
        Siklus::jalankan();
        $this->assertSame(Langganan::BERHENTI, $l->refresh()->status);
        Hak::lupakan();
        $this->assertSame('BRONZE', Hak::ringkas($u)['paket']);
        $this->assertTrue(Hak::boleh($u, 'iklan.pembuka_modul'));
    }

    #[Test]
    public function uji_coba_yang_lewat_kembali_bronze(): void
    {
        $u = $this->pelanggan('GOLD', Langganan::UJI_COBA);
        $l = Langganan::hidupUntuk($u->company_id);

        Carbon::setTestNow($l->berakhir->copy()->addDay()->setTime(1, 0));
        Siklus::jalankan();

        $this->assertSame(Langganan::BERHENTI, $l->refresh()->status);
    }

    #[Test]
    public function tagihan_perpanjangan_terbit_sekali_dan_lunasnya_menyambung_periode(): void
    {
        $u = $this->pelanggan('GOLD');
        $l = Langganan::hidupUntuk($u->company_id);
        $berakhir = $l->berakhir->copy();

        Siklus::jalankan();
        Siklus::jalankan();   // idempoten

        $tagihan = Pesanan::query()->where('langganan_id', $l->id)->where('jenis_tagihan', Pesanan::PERPANJANGAN)->get();
        $this->assertCount(1, $tagihan);
        $this->assertSame(399000, (int) $tagihan[0]->total);
        $this->assertSame(Pesanan::MENUNGGU_BAYAR, $tagihan[0]->status);

        Pembelian::tandaiLunas($tagihan[0], $this->admin());

        $l->refresh();
        $this->assertSame(Langganan::AKTIF, $l->status);
        $this->assertSame($berakhir->copy()->addMonthsNoOverflow(1)->toDateString(), $l->berakhir->toDateString());
        $this->assertSame(0, $tagihan[0]->lisensi()->count(), 'Membership tidak menerbitkan lisensi dedicated.');
    }

    #[Test]
    public function membayar_saat_terbatas_memulai_periode_dari_hari_bayar(): void
    {
        $u = $this->pelanggan('SILVER', Langganan::TERBATAS);
        $l = Langganan::hidupUntuk($u->company_id);
        $p = \App\Support\Anggota\Tagihan::perpanjangan($l);

        Pembelian::tandaiLunas($p, null);

        $l->refresh();
        $this->assertSame(Langganan::AKTIF, $l->status);
        $this->assertSame(today()->addMonthsNoOverflow(1)->toDateString(), $l->berakhir->toDateString());
    }

    #[Test]
    public function berikan_paket_oleh_admin_dicatat_di_riwayat(): void
    {
        $c = Company::create(['name' => 'PT Kontrak', 'code' => 'KTR', 'demo' => false]);

        $this->artisan('anggota:berikan', ['paket' => 'VVIP', 'perusahaan' => 'KTR', '--sampai' => today()->addYear()->toDateString(), '--alasan' => 'Kontrak uji'])
            ->assertSuccessful();

        $l = Langganan::hidupUntuk($c->id);
        $this->assertSame('VVIP', $l->paket->kode);
        $this->assertSame('kontrak', $l->siklus);
        $this->assertTrue(Riwayat::query()->where('langganan_id', $l->id)->where('peristiwa', 'ubah_admin')->exists());

        // Perusahaan demo tidak dapat berlangganan.
        $this->artisan('anggota:berikan', ['paket' => 'GOLD', 'perusahaan' => 'DEMO', '--alasan' => 'x'])->assertFailed();
    }
}
