<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\Langganan;
use App\Models\Pembelian\{Pembayaran, Pesanan, Webhook};
use App\Models\{Pengaturan, User};
use App\Support\Anggota\{Hak, Metrik};
use App\Support\Gerbang\{EventBayar, Gerbang, ProsesBayar, Simulasi};
use App\Support\Pembelian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Gerbang pembayaran SIMULASI — QRIS otomatis tanpa uang (PASANG Update 35).
 *
 * Yang dijaga: notifikasi simulasi melewati ProsesBayar yang sama dengan
 * webhook sungguhan (tanda tangan, nominal, sekali proses) dan langsung
 * mengaktifkan langganan; hanya admin dan akun penguji — penguji hanya
 * atas tagihannya sendiri — yang dapat menekannya; jalur webhook dari luar
 * tidak mengenalnya; pelunasannya tidak dihitung sebagai pendapatan.
 */
class SimulasiBayarTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        Mail::fake();
    }

    /** Pemilik uji coba yang memesan Gold; tagihannya menunggu pembayaran. */
    private function tagihanGold(?User &$pemilik = null): Pesanan
    {
        $pemilik = $this->bronze();
        $this->actingAs($pemilik)->post('/workspace/baru', ['nama' => 'PT Uji Bayar', 'izin' => 'IUJP'])->assertSessionHasNoErrors();
        $this->actingAs($pemilik->refresh())->post('/harga/checkout', ['paket' => 'gold', 'siklus' => 'bulanan', 'modul' => ['audit.smkp']])
            ->assertRedirect();

        return Pesanan::query()->latest('id')->firstOrFail();
    }

    #[Test]
    public function admin_mensimulasikan_qris_lunas_dan_langganan_aktif_seketika(): void
    {
        $p = $this->tagihanGold($pemilik);
        $this->assertSame(Pesanan::MENUNGGU_BAYAR, $p->status);

        $this->actingAs($this->admin())->post("/bayar/{$p->token}/simulasi", ['status' => 'lunas'])->assertSessionHas('sukses');

        $p->refresh();
        $this->assertSame([Pesanan::LUNAS, Gerbang::SIMULASI], [$p->status, $p->gerbang]);
        $bayar = Pembayaran::query()->where('pesanan_id', $p->id)->sole();
        $this->assertSame([Gerbang::SIMULASI, 'qris', (int) $p->total], [$bayar->gerbang, $bayar->kanal, (int) $bayar->jumlah]);

        Hak::lupakan();
        $l = Langganan::hidupUntuk($pemilik->company_id);
        $this->assertSame(['GOLD', Langganan::AKTIF], [$l->paket->kode, $l->status]);
        $this->assertSame('diproses', Webhook::query()->where('gerbang', Gerbang::SIMULASI)->sole()->status_proses);

        // Halaman menunggu & halaman gerbang simulasi melaporkan lunas dan membuka aplikasi.
        $this->get("/bayar/{$p->token}/menunggu")->assertInertia(fn ($pg) => $pg->where('status', 'lunas')
            ->where('tautan.aplikasi', route('dashboard')));

        // Ditekan lagi: tagihan sudah lunas, tidak ada pembayaran kedua.
        $this->actingAs($this->admin())->post("/bayar/{$p->token}/simulasi", ['status' => 'lunas']);
        $this->assertSame(1, Pembayaran::query()->where('pesanan_id', $p->id)->count());
    }

    #[Test]
    public function pelanggan_tidak_dapat_menekan_simulator_penguji_hanya_tagihannya(): void
    {
        $p = $this->tagihanGold($pemilik);

        // Pelanggan biasa: tidak ada tombol, dan rutenya menolak.
        $this->actingAs($pemilik)->get("/bayar/{$p->token}")->assertInertia(fn ($pg) => $pg->where('simulasi', null));
        $this->actingAs($pemilik)->post("/bayar/{$p->token}/simulasi/mulai")->assertForbidden();
        $this->actingAs($pemilik)->post("/bayar/{$p->token}/simulasi", ['status' => 'lunas'])->assertForbidden();
        $this->assertSame(Pesanan::MENUNGGU_BAYAR, $p->fresh()->status);

        // Didaftarkan sebagai penguji: boleh atas tagihannya sendiri.
        // Tanpa kode QRIS merchant, halaman uji memakai QRIS contoh bermuatan ref & nominal.
        config(['pembelian.qris_statis' => '']);
        Pengaturan::simpan(['bayar.simulasi.penguji' => 'orang-lain@contoh.test, '.strtoupper($pemilik->email)]);
        $this->actingAs($pemilik)->get("/bayar/{$p->token}")
            ->assertInertia(fn ($pg) => $pg->where('simulasi', route('bayar.simulasi.mulai', $p->token)));
        $this->actingAs($pemilik)->post("/bayar/{$p->token}/simulasi/mulai")->assertRedirect(route('bayar.simulasi', $p->token));
        $this->actingAs($pemilik)->get("/bayar/{$p->token}/simulasi")->assertOk()
            ->assertInertia(fn ($pg) => $pg->component('Pembelian/Simulasi')->where('simulator', route('bayar.simulasi.kirim', $p->token))
                ->where('qris.contoh', true)->where('total', (int) $p->total));

        // Penguji tidak dapat melunasi tagihan workspace lain.
        $lain = $this->tagihanGold();
        $this->actingAs($pemilik)->post("/bayar/{$lain->token}/simulasi", ['status' => 'lunas'])->assertForbidden();
        $this->assertSame(Pesanan::MENUNGGU_BAYAR, $lain->fresh()->status);

        $this->actingAs($pemilik)->post("/bayar/{$p->token}/simulasi", ['status' => 'lunas'])->assertSessionHas('sukses');
        $this->assertSame(Pesanan::LUNAS, $p->fresh()->status);

        // Halaman gerbang simulasi dibuka pembeli lain: tanpa simulator.
        $this->actingAs($this->bronze())->get("/bayar/{$lain->token}/simulasi")->assertNotFound();
    }

    #[Test]
    public function notifikasi_palsu_dan_webhook_luar_ditolak(): void
    {
        $p = $this->tagihanGold();
        (new Simulasi())->buat($p);

        $isi = Simulasi::notifikasi($p->refresh());
        $this->assertNotNull(Simulasi::dariIsi($isi));

        $palsu = ['jumlah' => 1] + $isi;
        $this->assertNull(Simulasi::dariIsi($palsu), 'Nominal diubah tanpa tanda tangan baru diterima.');
        $this->assertNull(Simulasi::dariIsi(['tanda_tangan' => 'x'] + $isi));

        // Gerbang simulasi tidak dikenal rute webhook publik.
        $this->postJson('/bayar/webhook/simulasi', $isi)->assertNotFound();
        $this->assertNull(Gerbang::untuk(Gerbang::SIMULASI));
        $this->assertSame(Pesanan::MENUNGGU_BAYAR, $p->fresh()->status);

        // ...dan tidak dapat dipilih sebagai gateway aktif: tidak ditawarkan, ditolak bila dikirim.
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/monetisasi/pengaturan')->assertOk()
            ->assertInertia(fn ($pg) => $pg->where('bayar.pilihan', fn ($pilihan) => collect($pilihan)->pluck('nilai')->all() === Gerbang::PILIHAN));
        $this->actingAs($admin)->post('/admin/monetisasi/pengaturan/bayar', ['gerbang' => Gerbang::SIMULASI])->assertSessionHasErrors('gerbang');
        $this->assertNotSame(Gerbang::SIMULASI, Gerbang::kode());

        // Notifikasi sah dengan nominal yang tidak cocok tetap ditolak ProsesBayar.
        $kurang = Simulasi::notifikasi($p);
        $p->forceFill(['total' => (int) $p->total + 1000])->save();
        $this->assertSame('galat', ProsesBayar::terima(Gerbang::SIMULASI, Simulasi::dariIsi($kurang), $kurang, 'simulasi'));
        $this->assertSame(Pesanan::MENUNGGU_BAYAR, $p->fresh()->status);
    }

    #[Test]
    public function gagal_dan_kedaluwarsa_tidak_mengubah_tagihan(): void
    {
        $p = $this->tagihanGold();
        $admin = $this->admin();

        foreach ([EventBayar::GAGAL, EventBayar::KEDALUWARSA] as $status) {
            $this->actingAs($admin)->post("/bayar/{$p->token}/simulasi", ['status' => $status])->assertSessionHas('sukses');
            $this->assertSame(Pesanan::MENUNGGU_BAYAR, $p->fresh()->status);
        }
        $this->actingAs($admin)->post("/bayar/{$p->token}/simulasi", ['status' => 'diklik'])->assertSessionHasErrors('status');
    }

    #[Test]
    public function pelunasan_simulasi_tidak_dihitung_pendapatan(): void
    {
        $p = $this->tagihanGold();
        $this->actingAs($this->admin())->post("/bayar/{$p->token}/simulasi", ['status' => 'lunas']);

        $this->assertSame(0, Pembelian::arusKas()['masuk']['nilai']);
        $this->assertSame(0, Pembelian::arusKas()['bulanIni']['nilai']);
        $this->assertSame(0, Metrik::ringkasan()['masukBulanIni']);

        // Admin menguji dari halaman tagihannya: tombol simulasi tersedia selama menunggu bayar.
        $q = $this->tagihanGold();
        $this->actingAs($this->admin())->get("/pembelian/tagihan/{$q->id}")->assertOk()
            ->assertInertia(fn ($pg) => $pg->where('simulasi', route('bayar.simulasi.kirim', $q->token)));
    }
}
