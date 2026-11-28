<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\{Langganan, Paket};
use App\Models\Pembelian\{Pesanan, Produk};
use App\Support\Anggota\{Hak, Prorata, Tagihan};
use App\Support\Pembelian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Checkout, total dari basis data, prorata, PPN, dan aktivasi saat lunas (FSD §7, §8.4). */
class TagihanMembershipTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
    }

    #[Test]
    public function contoh_prorata_fsd_gold_ke_diamond_160_ribu(): void
    {
        $this->assertSame(160000, Prorata::tagihan(399000, 799000, 12, 30));
        $this->assertSame(0, Prorata::tagihan(799000, 399000, 12, 30));
        $this->assertSame(159600, Prorata::kredit(399000, 12, 30));
    }

    #[Test]
    public function anggota_paket_menerbitkan_butir_jual_dan_aman_diulang(): void
    {
        $this->assertSame(5, Paket::query()->count());
        $this->assertSame(399000, (int) Produk::query()->where('kode', 'ANG-GOLD-BULANAN')->value('harga'));
        $this->assertSame(3990000, (int) Produk::query()->where('kode', 'ANG-GOLD-TAHUNAN')->value('harga'));
        $this->assertTrue(Produk::query()->where('kode', 'ADD-PAKET_ESG')->exists());

        Produk::query()->where('kode', 'ANG-GOLD-BULANAN')->update(['harga' => 449000]);
        $this->artisan('anggota:paket')->assertSuccessful();
        $this->assertSame(449000, (int) Produk::query()->where('kode', 'ANG-GOLD-BULANAN')->value('harga'), 'Harga pemilik tidak ditimpa.');

        // pembelian:katalog tidak menganggap butir membership usang.
        $this->artisan('pembelian:katalog')->assertSuccessful();
        $this->assertTrue(Produk::query()->where('kode', 'ANG-GOLD-BULANAN')->where('aktif', true)->exists());
    }

    #[Test]
    public function checkout_menghitung_total_dari_basis_data_bukan_dari_layar(): void
    {
        $u = $this->pelanggan('GOLD', Langganan::UJI_COBA);

        $this->actingAs($u)->post('/harga/checkout', [
            'paket' => 'gold', 'siklus' => 'tahunan', 'modul' => ['audit.pjp'], 'tambahan' => ['PAKET_ESG'],
            'total' => 1, 'harga' => 0,
        ])->assertRedirect();

        $p = Pesanan::query()->where('jenis_tagihan', Pesanan::LANGGANAN_BARU)->latest('id')->first();
        $this->assertSame(3990000 + 999000 * 10, (int) $p->total);
        $this->assertSame(['audit.pjp'], $p->rencana['modul']);
        $this->assertSame(0, (int) $p->ppn);

        Pembelian::tandaiLunas($p, $this->admin());
        Hak::lupakan();

        $l = Langganan::hidupUntuk($u->company_id);
        $this->assertSame(Langganan::AKTIF, $l->status);
        $this->assertSame('tahunan', $l->siklus);
        $this->assertTrue(Hak::boleh($u, 'audit.pjp'));
        $this->assertFalse(Hak::boleh($u, 'audit.smkp'), 'Modul pilihan mengikuti tagihan, bukan uji coba.');
        $this->assertTrue(Hak::boleh($u, 'modul.lingkungan'), 'Add-on ESG aktif.');
    }

    #[Test]
    public function ppn_dihitung_bila_pkp(): void
    {
        config(['anggota.ppn_aktif' => true, 'anggota.ppn_persen' => 11]);
        $u = $this->pelanggan('SILVER', Langganan::BERHENTI);

        $p = Tagihan::langgananBaru($u->company, $u, Paket::kode('SILVER'), 'bulanan', ['audit.smkp']);

        $this->assertSame(149000, (int) $p->dpp);
        $this->assertSame(16390, (int) $p->ppn);
        $this->assertSame(165390, (int) $p->total);
    }

    #[Test]
    public function upgrade_di_tengah_periode_ditagih_prorata_dan_aktif_saat_lunas(): void
    {
        $u = $this->pelanggan('GOLD');   // mulai −18 hari, berakhir +12 hari (30 hari)
        $l = Langganan::hidupUntuk($u->company_id);

        $this->actingAs($u)->post('/harga/checkout', ['paket' => 'diamond', 'siklus' => 'bulanan'])->assertRedirect();

        $p = Pesanan::query()->where('jenis_tagihan', Pesanan::UPGRADE)->latest('id')->first();
        $this->assertSame(160000, (int) $p->total);

        Pembelian::tandaiLunas($p, null);
        Hak::lupakan();
        $this->assertSame('DIAMOND', $l->refresh()->paket->kode);
        $this->assertSame(today()->addDays(12)->toDateString(), $l->berakhir->toDateString(), 'Tanggal berakhir tetap.');
        $this->assertTrue(Hak::boleh($u, 'audit.ko'));
    }

    #[Test]
    public function turun_paket_dijadwalkan_tanpa_tagihan(): void
    {
        $u = $this->pelanggan('DIAMOND', modul: []);

        $this->actingAs($u)->post('/harga/checkout', ['paket' => 'silver', 'siklus' => 'bulanan', 'modul' => ['audit.smkp']])
            ->assertRedirect('/langganan')->assertSessionHas('sukses');

        $l = Langganan::hidupUntuk($u->company_id);
        $this->assertSame('SILVER', Paket::find($l->paket_berikutnya_id)->kode);
        $this->assertSame(0, Pesanan::query()->where('company_id', $u->company_id)->count());

        // Tagihan perpanjangan memakai paket berikutnya.
        $p = Tagihan::perpanjangan($l);
        $this->assertSame(149000, (int) $p->total);
    }

    #[Test]
    public function pengguna_demo_dan_bukan_pemilik_tidak_dapat_membeli(): void
    {
        $this->actingAs($this->bronze())->get('/harga/checkout/gold')->assertRedirect('/workspace/baru');

        $pemilik = $this->pelanggan('SILVER');
        $anggota = \App\Models\User::factory()->create(['company_id' => $pemilik->company_id, 'email_verified_at' => now()]);
        $this->actingAs($anggota)->post('/harga/checkout', ['paket' => 'gold', 'siklus' => 'bulanan', 'modul' => ['audit.smkp']])
            ->assertRedirect('/langganan')->assertSessionHas('galat');
        $this->assertSame(0, Pesanan::query()->count());
    }

    #[Test]
    public function halaman_harga_checkout_dan_langganan_tergambar(): void
    {
        $this->get('/harga')->assertOk()->assertInertia(fn ($p) => $p->component('Harga/Index')->has('paket', 5));

        $u = $this->pelanggan('GOLD');
        $this->actingAs($u)->get('/harga/checkout/diamond')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Harga/Checkout')->where('rencana.bulanan.jenis', 'upgrade')
                ->where('rencana.bulanan.jumlah', 160000));
        $this->actingAs($u)->get('/langganan')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Langganan/Index')->where('langganan.paket', 'GOLD'));
        $this->actingAs($this->bronze())->get('/workspace/baru')->assertOk()->assertInertia(fn ($p) => $p->component('Workspace/Baru'));
    }

    #[Test]
    public function tambahan_di_tengah_periode_ditagih_prorata(): void
    {
        $u = $this->pelanggan('GOLD');

        $this->actingAs($u)->post('/langganan/tambahan', ['kode' => 'PAKET_SAFETY'])->assertRedirect();

        $p = Pesanan::query()->where('jenis_tagihan', Pesanan::TAMBAHAN)->first();
        $this->assertSame((int) ceil(999000 * 12 / 30), (int) $p->total);

        Pembelian::tandaiLunas($p, null);
        Hak::lupakan();
        $this->assertTrue(Hak::boleh($u, 'modul.perancah'));
    }
}
