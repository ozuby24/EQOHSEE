<?php

namespace Tests\Feature\Anggota;

use App\Mail\SurelLangganan;
use App\Models\Anggota\{Langganan, Paket};
use App\Models\Pembelian\Pesanan;
use App\Support\Anggota\{Siklus, Surel, Tagihan};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Mail};
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Surel otomatis membership (PASANG Update 30): tagihan perpanjangan, lunas,
 * pengingat, tenggang, terbatas, berhenti, peringatan webhook — masing-masing
 * SEKALI, dan tidak pernah menggagalkan pemicunya.
 */
class SurelLanggananTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        Mail::fake();
    }

    private function langganan($u): Langganan
    {
        return Langganan::hidupUntuk($u->company_id);
    }

    private function terkirim(string $potongJudul, ?string $ke = null): int
    {
        return Mail::sent(SurelLangganan::class, fn (SurelLangganan $m) => str_contains($m->judul, $potongJudul)
            && ($ke === null || $m->hasTo($ke)))->count();
    }

    #[Test]
    public function tagihan_perpanjangan_dikirim_sekali_ke_pemilik(): void
    {
        $u = $this->pelanggan('SILVER');
        $this->langganan($u)->update(['berakhir' => today()->addDays(10)]);

        Siklus::jalankan();
        Siklus::jalankan();

        $this->assertSame(1, $this->terkirim('Tagihan perpanjangan', $u->email));
        $m = Mail::sent(SurelLangganan::class)->first(fn ($m) => str_contains($m->judul, 'Tagihan perpanjangan'));
        $p = Pesanan::query()->where('jenis_tagihan', Pesanan::PERPANJANGAN)->first();
        $this->assertSame(route('pembelian.bayar', $p->token), $m->tombol['url']);
        $this->assertSame(1, DB::table('anggota_surel')->where('jenis', Surel::TAGIHAN)->whereNotNull('terkirim_pada')->count());
    }

    #[Test]
    public function lunas_lewat_webhook_mengirim_kwitansi_sekali(): void
    {
        config(['anggota.gerbang' => 'midtrans', 'anggota.midtrans.server_key' => 'SB-Mid-server-UJI']);
        $u = $this->pelanggan('SILVER', Langganan::BERHENTI);
        $p = Tagihan::langgananBaru($u->company, $u, Paket::kode('SILVER'), 'bulanan', ['audit.smkp']);
        $p->forceFill(['gerbang' => 'midtrans', 'ref_gerbang' => $p->no_pesanan.'-abc', 'pembeli_email' => 'keuangan@pelanggan.test'])->save();

        $d = ['order_id' => $p->ref_gerbang, 'status_code' => '200', 'gross_amount' => number_format((int) $p->total, 2, '.', ''),
            'transaction_status' => 'settlement', 'transaction_id' => 'trx-1', 'payment_type' => 'qris', 'fraud_status' => 'accept'];
        $d['signature_key'] = hash('sha512', $d['order_id'].$d['status_code'].$d['gross_amount'].'SB-Mid-server-UJI');

        $this->postJson('/bayar/webhook/midtrans', $d)->assertOk();
        $this->postJson('/bayar/webhook/midtrans', $d)->assertOk();

        $this->assertSame(1, $this->terkirim('Pembayaran diterima'));
        $m = Mail::sent(SurelLangganan::class)->first(fn ($m) => str_contains($m->judul, 'Pembayaran diterima'));
        $this->assertTrue($m->hasTo($u->email));
        $this->assertTrue($m->hasTo('keuangan@pelanggan.test'), 'Alamat penagihan pada tagihan ikut menerima kwitansi.');
        $this->assertSame(route('bayar.faktur', $p->token), $m->tombol['url']);
    }

    #[Test]
    public function verifikasi_manual_admin_juga_mengirim_kwitansi(): void
    {
        $u = $this->pelanggan('SILVER', Langganan::BERHENTI);
        $p = Tagihan::langgananBaru($u->company, $u, Paket::kode('SILVER'), 'bulanan', ['audit.smkp']);

        \App\Support\Pembelian::tandaiLunas($p->refresh(), $this->admin());

        $this->assertSame(1, $this->terkirim('Pembayaran diterima', $u->email));
    }

    #[Test]
    public function pengingat_uji_coba_dan_uji_coba_habis(): void
    {
        $u = $this->pelanggan('GOLD', Langganan::UJI_COBA);
        $l = $this->langganan($u);
        $l->update(['berakhir' => today()->addDays(2)]);

        Siklus::jalankan();
        Siklus::jalankan();
        $this->assertSame(1, $this->terkirim('Uji coba', $u->email));

        Siklus::jalankan(today()->addDays(3));
        $this->assertSame(1, $this->terkirim('sudah berakhir', $u->email));
        $this->assertSame(Langganan::BERHENTI, $l->refresh()->status);
    }

    #[Test]
    public function pengingat_perpanjangan_h7_dan_h1_masing_masing_sekali(): void
    {
        $u = $this->pelanggan('SILVER');
        $l = $this->langganan($u);
        $l->update(['berakhir' => today()->addDays(6), 'perpanjang_otomatis' => false]);

        Siklus::jalankan();
        Siklus::jalankan(today()->addDay());
        $this->assertSame(1, Mail::sent(SurelLangganan::class)->filter(fn ($m) => str_contains($m->judul, 'berakhir') && ! str_contains($m->judul, 'besok'))->count());
        $m = Mail::sent(SurelLangganan::class)->first(fn ($m) => str_contains($m->judul, 'berakhir'));
        $this->assertSame(route('langganan'), $m->tombol['url'], 'Tanpa tagihan, pengingat menunjuk halaman Langganan.');

        Siklus::jalankan(today()->addDays(5));
        Siklus::jalankan(today()->addDays(5));
        $this->assertSame(1, $this->terkirim('berakhir besok', $u->email));
    }

    #[Test]
    public function tenggang_terbatas_dan_berhenti_dikabarkan(): void
    {
        config(['anggota.tenggang_hari' => 7, 'anggota.terbatas_hari' => 30]);
        $u = $this->pelanggan('SILVER');
        $l = $this->langganan($u);
        $l->update(['berakhir' => today()->subDay(), 'perpanjang_otomatis' => false]);

        Siklus::jalankan();
        $this->assertSame(1, $this->terkirim('Masa tenggang', $u->email));

        Siklus::jalankan(today()->addDays(8));
        $this->assertSame(1, $this->terkirim('Akses terbatas', $u->email));

        Siklus::jalankan(today()->addDays(40));
        $this->assertSame(1, $this->terkirim('berhenti', $u->email));
        $this->assertSame(Langganan::BERHENTI, $l->refresh()->status);
    }

    #[Test]
    public function webhook_galat_memperingatkan_admin_paling_banyak_sekali_per_enam_jam(): void
    {
        $admin = $this->admin();
        config(['anggota.gerbang' => 'midtrans', 'anggota.midtrans.server_key' => 'SB-Mid-server-UJI']);

        $palsu = ['order_id' => 'INV-1-x', 'status_code' => '200', 'gross_amount' => '1000.00',
            'transaction_status' => 'settlement', 'signature_key' => str_repeat('a', 128)];
        $this->postJson('/bayar/webhook/midtrans', $palsu)->assertStatus(403);
        $this->postJson('/bayar/webhook/midtrans', $palsu + ['transaction_id' => 'lain'])->assertStatus(403);

        $this->assertSame(1, $this->terkirim('Notifikasi midtrans gagal diproses', $admin->email));
    }

    #[Test]
    public function surel_gagal_tidak_menggagalkan_pembayaran_dan_diulang_esoknya(): void
    {
        $u = $this->pelanggan('SILVER', Langganan::BERHENTI);
        $p = Tagihan::langgananBaru($u->company, $u, Paket::kode('SILVER'), 'bulanan', ['audit.smkp']);

        /* Pengirim sungguhan dengan transport yang selalu gagal — server surel
           yang sedang turun, bukan tiruan yang tidak pernah mencoba mengirim. */
        $nyata = new \Illuminate\Mail\MailManager($this->app);
        $nyata->extend('gagal', fn () => new class extends \Symfony\Component\Mailer\Transport\AbstractTransport {
            protected function doSend(\Symfony\Component\Mailer\SentMessage $message): void
            {
                throw new \RuntimeException('SMTP turun');
            }

            public function __toString(): string
            {
                return 'gagal://';
            }
        });
        config(['mail.mailers.gagal' => ['transport' => 'gagal'], 'mail.default' => 'gagal']);
        Mail::swap($nyata);

        \App\Support\Pembelian::tandaiLunas($p->refresh(), $this->admin());

        $this->assertSame(Pesanan::LUNAS, $p->refresh()->status);
        $baris = DB::table('anggota_surel')->where('jenis', Surel::LUNAS)->first();
        $this->assertNull($baris->terkirim_pada);
        $this->assertStringContainsString('SMTP turun', $baris->galat);

        Mail::fake();
        $this->assertSame(1, Surel::ulangi());
        $this->assertSame(1, $this->terkirim('Pembayaran diterima', $u->email));
        $this->assertSame(0, Surel::ulangi(), 'Yang sudah terkirim tidak dikirim lagi.');
    }
}
