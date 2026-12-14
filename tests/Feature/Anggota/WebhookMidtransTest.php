<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\{Langganan, Paket};
use App\Models\Pembelian\{Pembayaran, Pesanan, Webhook};
use App\Support\Anggota\Tagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Webhook Midtrans (FSD §8): tanda tangan, kecocokan nominal, idempotensi.
 * Redirect peramban tidak pernah mengubah status — hanya notifikasi sah.
 */
class WebhookMidtransTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    private const KUNCI = 'SB-Mid-server-UJI';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        config(['anggota.gerbang' => 'midtrans', 'anggota.midtrans.server_key' => self::KUNCI]);
    }

    private function tagihan(): Pesanan
    {
        $u = $this->pelanggan('SILVER', Langganan::BERHENTI);
        $p = Tagihan::langgananBaru($u->company, $u, Paket::kode('SILVER'), 'bulanan', ['audit.smkp']);
        $p->forceFill(['gerbang' => 'midtrans', 'ref_gerbang' => $p->no_pesanan.'-abc'])->save();

        return $p->refresh();
    }

    private function notifikasi(Pesanan $p, array $ubah = [], ?string $tanda = null): array
    {
        $d = $ubah + [
            'order_id' => $p->ref_gerbang, 'status_code' => '200', 'gross_amount' => number_format((int) $p->total, 2, '.', ''),
            'transaction_status' => 'settlement', 'transaction_id' => 'trx-1', 'payment_type' => 'qris', 'fraud_status' => 'accept',
        ];
        $d['signature_key'] = $tanda ?? hash('sha512', $d['order_id'].$d['status_code'].$d['gross_amount'].self::KUNCI);

        return $d;
    }

    #[Test]
    public function notifikasi_sah_melunasi_dan_mengaktifkan_langganan(): void
    {
        $p = $this->tagihan();

        $this->postJson('/bayar/webhook/midtrans', $this->notifikasi($p))->assertOk()->assertJsonPath('status', 'diproses');

        $p->refresh();
        $this->assertSame(Pesanan::LUNAS, $p->status);
        $this->assertNull($p->diverifikasi_oleh);
        $this->assertSame(Langganan::AKTIF, Langganan::hidupUntuk($p->company_id)->status);
        $this->assertSame(1, Pembayaran::query()->where('pesanan_id', $p->id)->where('gerbang', 'midtrans')->count());
    }

    #[Test]
    public function tanda_tangan_palsu_ditolak(): void
    {
        $p = $this->tagihan();

        $this->postJson('/bayar/webhook/midtrans', $this->notifikasi($p, [], str_repeat('a', 128)))->assertStatus(403);

        $this->assertSame(Pesanan::MENUNGGU_BAYAR, $p->refresh()->status);
        $this->assertSame('galat', Webhook::query()->latest('id')->value('status_proses'));
    }

    #[Test]
    public function nominal_berbeda_tidak_melunasi(): void
    {
        $p = $this->tagihan();

        $this->postJson('/bayar/webhook/midtrans', $this->notifikasi($p, ['gross_amount' => '1000.00']))
            ->assertOk()->assertJsonPath('status', 'galat');

        $this->assertSame(Pesanan::MENUNGGU_BAYAR, $p->refresh()->status);
        $this->assertSame(0, Pembayaran::query()->count());
    }

    #[Test]
    public function notifikasi_kembar_diproses_sekali(): void
    {
        $p = $this->tagihan();
        $isi = $this->notifikasi($p);

        $this->postJson('/bayar/webhook/midtrans', $isi)->assertOk();
        $this->postJson('/bayar/webhook/midtrans', $isi)->assertOk()->assertJsonPath('status', 'diabaikan');
        // Peristiwa lain (capture) untuk tagihan yang sudah lunas juga diabaikan.
        $this->postJson('/bayar/webhook/midtrans', $this->notifikasi($p, ['transaction_status' => 'capture']))
            ->assertOk()->assertJsonPath('status', 'diabaikan');

        $this->assertSame(1, Pembayaran::query()->count());
    }

    #[Test]
    public function status_menunggu_tidak_mengubah_tagihan(): void
    {
        $p = $this->tagihan();

        $this->postJson('/bayar/webhook/midtrans', $this->notifikasi($p, ['transaction_status' => 'pending', 'status_code' => '201']))
            ->assertOk()->assertJsonPath('status', 'diabaikan');

        $this->assertSame(Pesanan::MENUNGGU_BAYAR, $p->refresh()->status);
    }

    #[Test]
    public function membuat_transaksi_snap_memakai_total_server(): void
    {
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['token' => 't', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/t'])]);
        $p = $this->tagihan();
        $p->forceFill(['ref_gerbang' => null, 'url_bayar' => null])->save();

        $this->post('/bayar/'.$p->token.'/gerbang')->assertRedirect('https://app.sandbox.midtrans.com/snap/v4/redirection/t');

        Http::assertSent(fn ($r) => $r['transaction_details']['gross_amount'] === (int) $p->total);
        $this->assertNotNull($p->refresh()->ref_gerbang);
    }

    /** Update 60: alamat webhook yang dibuka di peramban tidak lagi 405. */
    public function test_alamat_webhook_dibuka_di_peramban_menjawab_aktif(): void
    {
        $this->get('/bayar/webhook/midtrans')
            ->assertOk()
            ->assertSee('Webhook Midtrans siap menerima notifikasi')
            ->assertSee('AKTIF')
            ->assertSee('/bayar/webhook/midtrans', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->get('/bayar/webhook/xendit')->assertOk()->assertSee('Webhook Xendit siap menerima notifikasi');
        $this->get('/bayar/webhook/simulasi')->assertNotFound();
        $this->get('/bayar/webhook/asing')->assertNotFound();

        $this->assertDatabaseCount('beli_webhook', 0);
    }
}
