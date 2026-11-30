<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\{Kupon, Langganan};
use App\Models\Pembelian\Pesanan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Kupon promo checkout (PASANG Update 30). */
class KuponTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
    }

    private function kupon(array $ubah = []): Kupon
    {
        return Kupon::create($ubah + ['kode' => 'HSE2026', 'jenis' => 'persen', 'nilai' => 20, 'maks_per_workspace' => 1, 'aktif' => true]);
    }

    private function checkout($u, array $isi = [])
    {
        return $this->actingAs($u)->post('/harga/checkout', $isi + [
            'paket' => 'silver', 'siklus' => 'bulanan', 'modul' => ['audit.smkp'],
        ]);
    }

    #[Test]
    public function kupon_persen_memotong_subtotal_sebelum_ppn(): void
    {
        config(['anggota.ppn_aktif' => true, 'anggota.ppn_persen' => 11]);
        $this->kupon();
        $u = $this->pelanggan('SILVER', Langganan::BERHENTI);

        $this->checkout($u, ['kupon' => 'hse2026'])->assertSessionHasNoErrors();

        $p = Pesanan::query()->where('company_id', $u->company_id)->latest('id')->first();
        $this->assertSame(149000, (int) $p->subtotal);
        $this->assertSame(29800, (int) $p->diskon);
        $this->assertSame(119200, (int) $p->dpp);
        $this->assertSame((int) round(119200 * 0.11), (int) $p->ppn);
        $this->assertSame((int) $p->dpp + (int) $p->ppn, (int) $p->total);
        $this->assertSame('HSE2026', $p->rencana['kupon']);
        $this->assertSame(1, DB::table('anggota_kupon_pakai')->where('pesanan_id', $p->id)->count());
    }

    #[Test]
    public function kupon_nominal_tidak_pernah_melebihi_subtotal(): void
    {
        $k = $this->kupon(['kode' => 'GRATIS', 'jenis' => 'nominal', 'nilai' => 5000000]);

        $this->assertSame(149000, $k->potongan(149000));
        $this->assertSame(0, $k->potongan(0));
        $persen = $this->kupon(['kode' => 'SETENGAH', 'nilai' => 50, 'maks_potongan' => 50000]);
        $this->assertSame(50000, $persen->potongan(399000));
    }

    #[Test]
    public function pratinjau_menolak_kupon_yang_tidak_berlaku(): void
    {
        $u = $this->pelanggan('SILVER', Langganan::BERHENTI);
        $cek = fn (string $kode, array $lain = []) => $this->actingAs($u)->postJson('/harga/kupon', $lain + ['paket' => 'silver', 'siklus' => 'bulanan', 'kupon' => $kode]);

        $this->kupon(['kode' => 'LAMA', 'berakhir' => today()->subDay()]);
        $this->kupon(['kode' => 'NANTI', 'mulai' => today()->addDay()]);
        $this->kupon(['kode' => 'MATI', 'aktif' => false]);
        $this->kupon(['kode' => 'GOLDSAJA', 'paket' => ['GOLD']]);
        $this->kupon(['kode' => 'TAHUNAN', 'siklus' => 'tahunan']);
        $this->kupon(['kode' => 'OKE']);

        $cek('TIDAKADA')->assertStatus(422);
        $cek('LAMA')->assertStatus(422)->assertJsonPath('errors.kupon.0', 'Kupon LAMA sudah berakhir.');
        $cek('NANTI')->assertStatus(422);
        $cek('MATI')->assertStatus(422);
        $cek('GOLDSAJA')->assertStatus(422);
        $cek('TAHUNAN')->assertStatus(422);
        $cek('TAHUNAN', ['siklus' => 'tahunan'])->assertOk();
        $cek('oke')->assertOk()->assertJsonPath('kupon.kode', 'OKE')->assertJsonPath('kupon.jenis', 'persen');
    }

    #[Test]
    public function kuota_per_workspace_dan_total_dihormati_dan_tagihan_batal_mengembalikannya(): void
    {
        $this->kupon(['kode' => 'SEKALI', 'maks_pakai' => 1]);
        $a = $this->pelanggan('SILVER', Langganan::BERHENTI);
        $b = $this->pelanggan('SILVER', Langganan::BERHENTI);

        $this->checkout($a, ['kupon' => 'SEKALI'])->assertSessionHasNoErrors();
        $this->checkout($b, ['kupon' => 'SEKALI'])->assertSessionHasErrors('kupon');

        // Tagihan pertama dibatalkan → kuotanya kembali.
        Pesanan::query()->where('company_id', $a->company_id)->update(['status' => Pesanan::BATAL]);
        $this->checkout($b, ['kupon' => 'SEKALI'])->assertSessionHasNoErrors();
        $this->assertSame(1, (int) Pesanan::query()->where('company_id', $b->company_id)->where('diskon', '>', 0)->count());
    }

    #[Test]
    public function kupon_tidak_berlaku_untuk_perpanjangan(): void
    {
        $this->kupon(['kode' => 'PERPANJANG']);
        $u = $this->pelanggan('SILVER');
        $l = Langganan::hidupUntuk($u->company_id);
        $l->update(['berakhir' => today()->addDays(5)]);

        \App\Support\Anggota\Siklus::jalankan();

        $p = Pesanan::query()->where('jenis_tagihan', Pesanan::PERPANJANGAN)->first();
        $this->assertNotNull($p);
        $this->assertSame(0, (int) $p->diskon);
        $this->assertSame(0, DB::table('anggota_kupon_pakai')->count());
    }

    #[Test]
    public function admin_membuat_dan_menonaktifkan_kupon(): void
    {
        $a = $this->admin();

        $this->actingAs($this->bronze())->get('/admin/kupon')->assertForbidden();

        $this->actingAs($a)->post('/admin/kupon', [
            'kode' => 'webinar-k3', 'jenis' => 'persen', 'nilai' => 25, 'paket' => ['SILVER', 'GOLD'],
            'maks_per_workspace' => 1, 'maks_pakai' => 50,
        ])->assertSessionHasNoErrors();

        $k = Kupon::query()->where('kode', 'WEBINAR-K3')->firstOrFail();
        $this->assertSame(['SILVER', 'GOLD'], $k->paket);

        $this->actingAs($a)->post('/admin/kupon', ['kode' => 'WEBINAR-K3', 'jenis' => 'persen', 'nilai' => 10, 'maks_per_workspace' => 1])
            ->assertSessionHasErrors('kode');
        $this->actingAs($a)->post('/admin/kupon', ['kode' => 'BESAR', 'jenis' => 'persen', 'nilai' => 150, 'maks_per_workspace' => 1])
            ->assertSessionHasErrors('nilai');

        $this->actingAs($a)->post("/admin/kupon/{$k->id}/aktif")->assertRedirect();
        $this->assertFalse($k->refresh()->aktif);

        $this->actingAs($a)->get('/admin/kupon')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/Kupon')->where('kupon.0.kode', 'WEBINAR-K3'));
    }

    #[Test]
    public function faktur_menyebut_kupon(): void
    {
        $this->kupon();
        $u = $this->pelanggan('SILVER', Langganan::BERHENTI);
        $this->checkout($u, ['kupon' => 'HSE2026']);
        $p = Pesanan::query()->where('company_id', $u->company_id)->latest('id')->first();

        $this->get('/bayar/'.$p->token.'/faktur')->assertInertia(fn ($h) => $h->where('f.kupon', 'HSE2026')->where('f.diskon', 29800));
    }
}
