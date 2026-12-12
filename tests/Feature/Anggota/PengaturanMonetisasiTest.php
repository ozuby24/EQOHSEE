<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\{Langganan, Paket};
use App\Models\Pembelian\Pesanan;
use App\Models\Pengaturan;
use App\Support\Anggota\Tagihan;
use App\Support\PengaturanPenawaran;
use App\Support\Gerbang\Gerbang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Monetisasi → Pengaturan dan faktur/kwitansi (PASANG Update 29). */
class PengaturanMonetisasiTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
    }

    #[Test]
    public function hanya_admin_yang_membuka_dan_menyimpan(): void
    {
        $b = $this->bronze();

        $this->actingAs($b)->get('/admin/monetisasi/pengaturan')->assertForbidden();
        $this->actingAs($b)->post('/admin/monetisasi/pengaturan/bayar', ['gerbang' => 'xendit'])->assertForbidden();
        $this->actingAs($b)->post('/admin/monetisasi/pengaturan/iklan', ['adsense_aktif' => false])->assertForbidden();

        $this->actingAs($this->admin())->get('/admin/monetisasi/pengaturan')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/MonetisasiPengaturan')
                ->where('adsense.client', 'ca-pub-6858235159169781')
                ->where('bayar.gerbang', 'manual'));
    }

    #[Test]
    public function kunci_gateway_terenkripsi_dan_tidak_pernah_kembali_ke_peramban(): void
    {
        $a = $this->admin();

        $this->actingAs($a)->post('/admin/monetisasi/pengaturan/bayar', [
            'gerbang' => 'xendit',
            'xendit_secret_key' => 'xnd_development_RAHASIA_SEKALI_1234',
            'xendit_callback_token' => 'token-callback-uji-5678',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $mentah = DB::table('app_settings')->where('key', 'bayar.xendit.secret_key')->value('value');
        $this->assertNotNull($mentah);
        $this->assertStringNotContainsString('RAHASIA', $mentah, 'Kunci tersimpan tanpa enkripsi.');
        $this->assertSame('xnd_development_RAHASIA_SEKALI_1234', Pengaturan::rahasia('bayar.xendit.secret_key'));
        $this->assertSame(Gerbang::XENDIT, Gerbang::aktif()?->kode());

        $halaman = $this->actingAs($a)->get('/admin/monetisasi/pengaturan');
        $this->assertStringNotContainsString('RAHASIA_SEKALI', $halaman->getContent());
        $halaman->assertInertia(fn ($p) => $p->where('bayar.kunci.xendit_secret_key.ekor', '1234')
            ->where('bayar.aktif', 'xendit'));

        // Kosong = pertahankan.
        $this->actingAs($a)->post('/admin/monetisasi/pengaturan/bayar', ['gerbang' => 'xendit'])->assertSessionHasNoErrors();
        $this->assertSame('xnd_development_RAHASIA_SEKALI_1234', Pengaturan::rahasia('bayar.xendit.secret_key'));

        // Hapus eksplisit → gateway tidak lagi siap, checkout jatuh ke manual.
        $this->actingAs($a)->post('/admin/monetisasi/pengaturan/bayar', ['gerbang' => 'xendit', 'hapus' => ['xendit_secret_key']])
            ->assertSessionHas('ok', fn ($pesan) => str_contains($pesan, 'manual'));
        $this->assertNull(Pengaturan::rahasia('bayar.xendit.secret_key'));
        $this->assertNull(Gerbang::aktif());
    }

    #[Test]
    public function kunci_berspasi_ditolak(): void
    {
        $this->actingAs($this->admin())->post('/admin/monetisasi/pengaturan/bayar', [
            'gerbang' => 'midtrans', 'midtrans_server_key' => 'SB-Mid-server abc def',
        ])->assertSessionHasErrors('midtrans_server_key');
    }

    #[Test]
    public function pengaturan_iklan_tersimpan_dan_divalidasi(): void
    {
        $a = $this->admin();

        $this->actingAs($a)->post('/admin/monetisasi/pengaturan/iklan', [
            'adsense_aktif' => true, 'adsense_client' => 'ca-pub-6858235159169781', 'adsense_slot' => '9876543210',
            'adsense_domain' => 'https://eqohsee.id/, app.contoh.id', 'adsense_publik' => false, 'adsense_npa' => true,
            'adsense_ads_txt' => "# baris tambahan\ncontoh.com, 123, DIRECT, abc123",
            'monetag_aktif' => true, 'monetag_tautan' => 'https://monetag.contoh/dl/1',
            'monetag_tempat' => ['dasbor'], 'monetag_judul' => 'Promo mitra', 'monetag_uraian' => 'Penawaran pilihan.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('eqohsee.id, app.contoh.id', Pengaturan::ambil('iklan.adsense.domain'));
        $this->assertSame('9876543210', Pengaturan::ambil('iklan.adsense.slot'));
        $this->assertSame('1', Pengaturan::ambil('iklan.adsense.npa'));
        $this->assertSame('dasbor', Pengaturan::ambil('iklan.monetag.tempat'));

        $this->actingAs($a)->post('/admin/monetisasi/pengaturan/iklan', ['adsense_client' => 'pub-123'])
            ->assertSessionHasErrors('adsense_client');
        $this->actingAs($a)->post('/admin/monetisasi/pengaturan/iklan', ['adsense_slot' => 'abc'])
            ->assertSessionHasErrors('adsense_slot');
        $this->actingAs($a)->post('/admin/monetisasi/pengaturan/iklan', ['monetag_tautan' => 'http://tidak-aman.contoh'])
            ->assertSessionHasErrors('monetag_tautan');
        $this->actingAs($a)->post('/admin/monetisasi/pengaturan/iklan', ['adsense_ads_txt' => '<script>alert(1)</script>'])
            ->assertSessionHasErrors('adsense_ads_txt');
    }

    #[Test]
    public function npa_memasang_permintaan_iklan_non_personalisasi(): void
    {
        config(['anggota.iklan.adsense.domain' => 'localhost']);
        Pengaturan::simpan(['iklan.adsense.npa' => '1']);

        $this->actingAs($this->bronze())->get('/dashboard')
            ->assertSee('requestNonPersonalizedAds = 1', false);
    }

    #[Test]
    public function mematikan_adsense_dari_layar_menghentikan_skripnya(): void
    {
        config(['anggota.iklan.adsense.domain' => 'localhost']);
        $b = $this->bronze();
        $this->actingAs($b)->get('/dashboard')->assertSee('adsbygoogle.js', false);

        Pengaturan::simpan(['iklan.adsense.aktif' => '0']);
        $this->actingAs($b)->get('/dashboard')->assertDontSee('adsbygoogle.js', false);
    }

    /** Gambar tanda tangan uji di folder sementara; berkas asli di storage tidak disentuh. */
    private function berkasTtdUji(): string
    {
        $berkas = sys_get_temp_dir().'/ttd-uji-'.bin2hex(random_bytes(4)).'.png';
        file_put_contents($berkas, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        config(['pembelian.berkas_ttd' => $berkas]);

        return $berkas;
    }

    private function tagihan(): Pesanan
    {
        $u = $this->pelanggan('SILVER', Langganan::BERHENTI);

        return Tagihan::langgananBaru($u->company, $u, Paket::kode('SILVER'), 'bulanan', ['audit.smkp'])->refresh();
    }

    #[Test]
    public function faktur_sebelum_lunas_dan_kwitansi_sesudahnya(): void
    {
        $p = $this->tagihan();

        $this->get('/bayar/'.$p->token.'/faktur')->assertOk()
            ->assertInertia(fn ($h) => $h->component('Print/Faktur')
                ->where('f.judul', 'Faktur')
                ->where('f.nomor', $p->no_pesanan)
                ->where('f.total', (int) $p->total)
                ->where('f.terbilang', \App\Support\Terbilang::rupiah((int) $p->total))
                ->where('f.lunas', false)
                ->where('f.pembayaran', null)
                ->where('f.jenis', 'Langganan baru'));

        // Lunas lewat webhook gateway (QRIS) → kwitansi menyebut cara bayarnya.
        config(['anggota.gerbang' => 'midtrans', 'anggota.midtrans.server_key' => 'SB-Mid-server-UJI']);
        $p->forceFill(['gerbang' => 'midtrans', 'ref_gerbang' => $p->no_pesanan.'-abc'])->save();
        $d = ['order_id' => $p->ref_gerbang, 'status_code' => '200', 'gross_amount' => number_format((int) $p->total, 2, '.', ''),
            'transaction_status' => 'settlement', 'transaction_id' => 'trx-9', 'payment_type' => 'qris', 'fraud_status' => 'accept'];
        $d['signature_key'] = hash('sha512', $d['order_id'].$d['status_code'].$d['gross_amount'].'SB-Mid-server-UJI');
        $this->postJson('/bayar/webhook/midtrans', $d)->assertOk();

        $this->get('/bayar/'.$p->token.'/faktur')->assertOk()
            ->assertInertia(fn ($h) => $h->where('f.judul', 'Kwitansi')
                ->where('f.lunas', true)
                ->where('f.pembayaran.cara', 'QRIS')
                ->where('f.pembayaran.jumlah', (int) $p->total));
    }

    #[Test]
    public function faktur_membawa_penandatangan_yang_sama_dengan_surat_penawaran(): void
    {
        $p = $this->tagihan();

        $this->get('/bayar/'.$p->token.'/faktur')->assertOk()
            ->assertInertia(fn ($h) => $h
                ->where('f.penandatangan.nama', 'Eqohsee')
                ->where('f.penandatangan.jabatan', 'Developer')
                ->where('f.penandatangan.otomatis', true));

        PengaturanPenawaran::simpan(['ttd_otomatis' => '0', 'penandatangan_nama' => 'Dewi Lestari']);

        $this->get('/bayar/'.$p->token.'/faktur')->assertOk()
            ->assertInertia(fn ($h) => $h
                ->where('f.penandatangan.nama', 'Dewi Lestari')
                ->where('f.penandatangan.otomatis', false));
    }

    #[Test]
    public function gambar_tanda_tangan_faktur_hanya_keluar_bagi_pemegang_token(): void
    {
        $this->berkasTtdUji();
        $p = $this->tagihan();

        $this->get('/bayar/'.$p->token.'/faktur')->assertOk()
            ->assertInertia(fn ($h) => $h->where('f.penandatangan.gambar', route('bayar.faktur.ttd', $p->token)));

        $r = $this->get(route('bayar.faktur.ttd', $p->token))->assertOk();
        $this->assertSame('image/png', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));
        $this->assertStringContainsString('noindex', (string) $r->headers->get('X-Robots-Tag'));

        $this->get('/bayar/token-karangan/faktur/ttd')->assertNotFound();
        $this->assertFileDoesNotExist(public_path('brand/ttd-eqohsee.png'),
            'Tanda tangan tidak boleh dapat diunduh dari alamat tetap di public/.');

        // Tanda tangan otomatis dimatikan: gambar tidak dikirim dan rutenya tertutup.
        PengaturanPenawaran::simpan(['ttd_otomatis' => '0']);
        $this->get('/bayar/'.$p->token.'/faktur')->assertOk()
            ->assertInertia(fn ($h) => $h->where('f.penandatangan.gambar', null));
        $this->get(route('bayar.faktur.ttd', $p->token))->assertNotFound();
    }

    #[Test]
    public function faktur_tanpa_berkas_tanda_tangan_di_server_tetap_tercetak_tanpa_gambar(): void
    {
        config(['pembelian.berkas_ttd' => sys_get_temp_dir().'/tidak-ada-'.bin2hex(random_bytes(4)).'.png']);
        $p = $this->tagihan();

        $this->get('/bayar/'.$p->token.'/faktur')->assertOk()
            ->assertInertia(fn ($h) => $h->where('f.penandatangan.otomatis', true)->where('f.penandatangan.gambar', null));
        $this->get(route('bayar.faktur.ttd', $p->token))->assertNotFound();
    }

    #[Test]
    public function faktur_token_salah_tidak_ditemukan(): void
    {
        $this->get('/bayar/token-karangan/faktur')->assertNotFound();
    }

    #[Test]
    public function halaman_langganan_menautkan_faktur(): void
    {
        $p = $this->tagihan();
        $pemilik = \App\Models\User::find($p->user_id) ?? \App\Models\User::query()->where('company_id', $p->company_id)->first();

        $tagihan = $this->actingAs($pemilik)->get('/langganan')->inertiaProps('tagihan');
        $this->assertSame(route('bayar.faktur', $p->token), collect($tagihan)->firstWhere('nomor', $p->no_pesanan)['faktur'] ?? null);
    }
}
