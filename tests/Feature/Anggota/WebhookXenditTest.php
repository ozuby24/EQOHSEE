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
 * Webhook Xendit Invoice (PASANG Update 29): token callback, kecocokan
 * nominal, idempotensi — aturan yang sama dengan Midtrans lewat ProsesBayar.
 */
class WebhookXenditTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    private const TOKEN = 'token-callback-xendit-uji';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        config([
            'anggota.gerbang' => 'xendit',
            'anggota.xendit.secret_key' => 'xnd_development_uji',
            'anggota.xendit.callback_token' => self::TOKEN,
        ]);
    }

    private function tagihan(): Pesanan
    {
        $u = $this->pelanggan('SILVER', Langganan::BERHENTI);
        $p = Tagihan::langgananBaru($u->company, $u, Paket::kode('SILVER'), 'bulanan', ['audit.smkp']);
        $p->forceFill(['gerbang' => 'xendit', 'ref_gerbang' => $p->no_pesanan.'-xyz'])->save();

        return $p->refresh();
    }

    private function isiCallback(Pesanan $p, array $ubah = []): array
    {
        return $ubah + [
            'id' => 'inv_123', 'external_id' => $p->ref_gerbang, 'status' => 'PAID',
            'amount' => (int) $p->total, 'paid_amount' => (int) $p->total,
            'payment_method' => 'QR_CODE', 'payment_channel' => 'QRIS',
            'paid_at' => now()->toIso8601String(), 'fees_paid_amount' => 700,
        ];
    }

    private function kirim(array $isi, string $token = self::TOKEN)
    {
        return $this->withHeaders(['x-callback-token' => $token])->postJson('/bayar/webhook/xendit', $isi);
    }

    #[Test]
    public function callback_sah_melunasi_dan_mengaktifkan_langganan(): void
    {
        $p = $this->tagihan();

        $this->kirim($this->isiCallback($p))->assertOk()->assertJsonPath('status', 'diproses');

        $p->refresh();
        $this->assertSame(Pesanan::LUNAS, $p->status);
        $this->assertSame(Langganan::AKTIF, Langganan::hidupUntuk($p->company_id)->status);
        $b = Pembayaran::query()->where('pesanan_id', $p->id)->where('gerbang', 'xendit')->first();
        $this->assertNotNull($b);
        $this->assertSame('QRIS', $b->kanal);
    }

    #[Test]
    public function token_callback_salah_ditolak(): void
    {
        $p = $this->tagihan();

        $this->kirim($this->isiCallback($p), 'token-palsu')->assertStatus(403);
        $this->withHeaders([])->postJson('/bayar/webhook/xendit', $this->isiCallback($p))->assertStatus(403);

        $this->assertSame(Pesanan::MENUNGGU_BAYAR, $p->refresh()->status);
        $this->assertSame('galat', Webhook::query()->latest('id')->value('status_proses'));
    }

    #[Test]
    public function nominal_berbeda_tidak_melunasi(): void
    {
        $p = $this->tagihan();

        $this->kirim($this->isiCallback($p, ['amount' => 1000]))->assertOk()->assertJsonPath('status', 'galat');

        $this->assertSame(Pesanan::MENUNGGU_BAYAR, $p->refresh()->status);
        $this->assertSame(0, Pembayaran::query()->count());
    }

    #[Test]
    public function callback_kembar_diproses_sekali(): void
    {
        $p = $this->tagihan();

        $this->kirim($this->isiCallback($p))->assertOk();
        $this->kirim($this->isiCallback($p))->assertOk()->assertJsonPath('status', 'diabaikan');

        $this->assertSame(1, Pembayaran::query()->count());
    }

    #[Test]
    public function kedaluwarsa_tidak_melunasi(): void
    {
        $p = $this->tagihan();

        $this->kirim($this->isiCallback($p, ['status' => 'EXPIRED']))->assertOk();

        $this->assertNotSame(Pesanan::LUNAS, $p->refresh()->status);
        $this->assertSame(0, Pembayaran::query()->count());
    }

    #[Test]
    public function membuat_invoice_memakai_total_server_dan_kembali_ke_halaman_menunggu(): void
    {
        Http::fake(['api.xendit.co/v2/invoices' => Http::response(['id' => 'inv_1', 'invoice_url' => 'https://checkout-staging.xendit.co/web/inv_1'])]);
        $p = $this->tagihan();
        $p->forceFill(['ref_gerbang' => null, 'url_bayar' => null])->save();

        $this->post('/bayar/'.$p->token.'/gerbang')->assertRedirect('https://checkout-staging.xendit.co/web/inv_1');

        Http::assertSent(fn ($r) => $r['amount'] === (int) $p->total
            && $r['currency'] === 'IDR'
            && $r['success_redirect_url'] === route('bayar.menunggu', $p->token));
        $p->refresh();
        $this->assertSame('xendit', $p->gerbang);
        $this->assertNotNull($p->ref_gerbang);

        // Percobaan kedua dalam 20 jam memakai invoice yang sama, bukan invoice baru.
        $this->post('/bayar/'.$p->token.'/gerbang')->assertRedirect('https://checkout-staging.xendit.co/web/inv_1');
        Http::assertSentCount(1);
    }

    #[Test]
    public function tanpa_token_callback_gateway_tidak_siap_dan_checkout_manual(): void
    {
        config(['anggota.xendit.callback_token' => null]);

        $this->assertNull(\App\Support\Gerbang\Gerbang::aktif());
    }
}
