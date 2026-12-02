<?php

namespace Tests\Feature;

use App\Models\{Company, User};
use App\Models\Crocolie as C;
use App\Support\Crocolie\{Hitung, Katalog};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Crocolie Garage — toko thrift preloved satu-penjual.
 *
 * Yang dijaga: barang satu-satunya (satu SKU tidak dapat masuk dua
 * pesanan berjalan), syarat tayang AC-08, drop yang terkunci sampai jam
 * rilis (AC-05), jendela komplain 2×24 jam (AC-07), voucher, antrean
 * kemas yang hanya maju satu langkah, dan peran tim kemas yang tidak
 * dapat mengubah data lain.
 */
class CrocolieTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 09:00:00');
        $this->c = Company::create(['name' => 'Crocolie Garage']);
        $this->admin = $this->pengguna('admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pengguna(?string $peran, ?Company $c = null): User
    {
        return User::factory()->create(['company_id' => ($c ?? $this->c)->id, 'crocolie_role' => $peran]);
    }

    /** Barang yang lengkap syarat tayangnya. */
    private function barang(string $sku, int $harga = 150_000, array $lain = []): C\Produk
    {
        $this->actingAs($this->admin)->post('/crocolie/data/produk', $lain + [
            'sku' => $sku, 'nama' => "Barang $sku", 'kategori' => 'Atasan', 'grade' => 'A', 'ukuran_label' => 'M',
            'ukuran_cm' => 'lebar dada 50', 'foto_depan' => 'https://contoh.example/'.$sku.'.webp', 'harga' => $harga, 'status' => 'Tersedia',
        ])->assertSessionHasNoErrors();

        return C\Produk::where('sku', strtoupper($sku))->firstOrFail();
    }

    private function pesan(array $data): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin)->post('/crocolie/data/pesanan', $data + [
            'kode' => 'CRG-001', 'tanggal' => '2026-12-02 08:00', 'pelanggan' => 'Nadia', 'ongkir' => 18_000, 'kurir' => 'JNE', 'status' => 'Menunggu Bayar',
        ]);
    }

    public function test_semua_halaman_terbuka(): void
    {
        $this->actingAs($this->pengguna('pemilik'));
        foreach (Katalog::semua() as $kunci => $m) {
            $this->get('/crocolie/'.$m['slug'])->assertOk()->assertInertia(fn (Assert $p) => $p->component('Aplikasi/Modul')
                ->where('modul.kunci', $kunci)->where('aplikasi.kunci', 'crocolie')->has('baris', 0));
        }
        $this->get('/crocolie')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Crocolie/Dasbor')->where('dasbor.kartu.tersedia', 0));
        $this->get('/crocolie/antrean')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Crocolie/Antrean'));
        $this->get('/crocolie/log')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Aplikasi/Log'));
        $this->get('/crocolie/pengguna')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Aplikasi/Pengguna'));
    }

    public function test_barang_baru_tayang_bila_syaratnya_lengkap(): void
    {
        $dasar = ['sku' => 'CRG-0001', 'nama' => 'Jaket Windbreaker', 'harga' => 249_000, 'status' => 'Tersedia'];

        $this->actingAs($this->admin)->post('/crocolie/data/produk', $dasar)
            ->assertSessionHasErrors(['grade', 'ukuran_label', 'ukuran_cm', 'foto_depan']);
        $this->post('/crocolie/data/produk', $dasar + ['grade' => 'C', 'ukuran_label' => 'M', 'ukuran_cm' => 'lebar dada 60', 'foto_depan' => 'https://contoh.example/a.webp'])
            ->assertSessionHasErrors(['catatan_cacat', 'foto_cacat']);
        $this->assertSame(0, C\Produk::count());

        // Draf boleh belum lengkap.
        $this->post('/crocolie/data/produk', ['status' => 'Draf'] + $dasar)->assertSessionHasNoErrors();
        $p = C\Produk::firstOrFail();
        $this->assertNull($p->terbit);

        $this->put("/crocolie/data/produk/{$p->id}", $dasar + ['grade' => 'A', 'ukuran_label' => 'M', 'ukuran_cm' => 'lebar dada 60', 'foto_depan' => 'https://contoh.example/a.webp'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2026-12-02 09:00', $p->fresh()->terbit->format('Y-m-d H:i'));

        // Status Dipesan hanya diatur pesanan.
        $this->put("/crocolie/data/produk/{$p->id}", ['status' => 'Dipesan'] + $dasar)->assertSessionHasErrors('status');
    }

    public function test_satu_barang_hanya_untuk_satu_pesanan_berjalan(): void
    {
        $a = $this->barang('CRG-0001', 150_000);
        $b = $this->barang('CRG-0002', 120_000);

        $this->pesan(['barang' => 'crg-0001, CRG-0002', 'subtotal' => 1, 'total' => 1])->assertSessionHasNoErrors();
        $o = C\Pesanan::firstOrFail();
        $this->assertSame([270_000, 288_000], [$o->subtotal, $o->total], 'Subtotal dan total dihitung server.');
        $this->assertSame(['Dipesan', 'CRG-001'], [$a->fresh()->status, $a->fresh()->pesanan]);

        // SKU yang sudah ada di pesanan berjalan ditolak.
        $this->pesan(['kode' => 'CRG-002', 'barang' => 'CRG-0001'])->assertSessionHasErrors('barang');
        $this->pesan(['kode' => 'CRG-003', 'barang' => 'CRG-9999'])->assertSessionHasErrors('barang');

        // Barang yang ditahan pesanan tidak dapat dikembalikan ke etalase lewat formulirnya.
        $this->put("/crocolie/data/produk/{$a->id}", ['sku' => 'CRG-0001', 'nama' => 'X', 'harga' => 1, 'status' => 'Tersedia'])->assertSessionHasErrors('status');

        // Dibayar: terjual. Barang yang dikeluarkan dari pesanan kembali tersedia.
        $ubah = ['kode' => 'CRG-001', 'tanggal' => '2026-12-02 08:00', 'pelanggan' => 'Nadia', 'barang' => 'CRG-0001', 'ongkir' => 18_000, 'kurir' => 'JNE', 'status' => 'Dibayar'];
        $this->put("/crocolie/data/pesanan/{$o->id}", $ubah)->assertSessionHasNoErrors();
        $this->assertSame(['Terjual', 'Tersedia'], [$a->fresh()->status, $b->fresh()->status]);
        $this->assertNull($b->fresh()->pesanan);
        $this->assertNotNull($o->fresh()->dibayar);

        // Dibatalkan sebelum dikirim: kembali ke etalase.
        $this->put("/crocolie/data/pesanan/{$o->id}", ['status' => 'Dibatalkan'] + $ubah)->assertSessionHasNoErrors();
        $this->assertSame(['Tersedia', null, null], [$a->fresh()->status, $a->fresh()->pesanan, $a->fresh()->terjual]);
    }

    public function test_drop_belum_rilis_tidak_dapat_dipesan(): void
    {
        $this->actingAs($this->pengguna('pemilik'))->post('/crocolie/data/drop', ['nama' => 'Sweater Weather', 'nomor' => 8, 'rilis' => '2026-12-05T19:00', 'tayang' => 'Ya'])
            ->assertSessionHasNoErrors();
        $this->barang('CRG-0001', 165_000, ['drop' => 'Sweater Weather']);

        $this->pesan(['barang' => 'CRG-0001'])->assertSessionHasErrors('barang');

        Carbon::setTestNow('2026-12-05 19:01:00');
        $this->pesan(['barang' => 'CRG-0001', 'tanggal' => '2026-12-05 19:01'])->assertSessionHasNoErrors();
    }

    public function test_voucher_menghitung_diskon_dan_menjaga_kuota(): void
    {
        $pemilik = $this->pengguna('pemilik');
        $this->actingAs($pemilik)->post('/crocolie/data/voucher', ['kode' => 'drop07', 'jenis' => 'Persen', 'nilai' => 10, 'maks_diskon' => 30_000, 'min_belanja' => 150_000,
            'kuota' => 1, 'batas_pelanggan' => 1, 'status' => 'Aktif'])->assertSessionHasNoErrors();
        $this->post('/crocolie/data/voucher', ['kode' => 'HEMAT', 'jenis' => 'Persen', 'nilai' => 150, 'status' => 'Aktif'])->assertSessionHasErrors('nilai');
        $this->post('/crocolie/data/voucher', ['kode' => 'A B', 'jenis' => 'Nominal', 'nilai' => 5_000])->assertSessionHasErrors('kode');
        $this->actingAs($this->admin)->post('/crocolie/data/voucher', ['kode' => 'X1Y', 'jenis' => 'Nominal', 'nilai' => 5_000])->assertForbidden();

        $this->barang('CRG-0001', 100_000);
        $this->barang('CRG-0002', 400_000);
        $this->barang('CRG-0003', 400_000);

        $this->pesan(['barang' => 'CRG-0001', 'voucher' => 'DROP07'])->assertSessionHasErrors('voucher');   // di bawah minimal belanja
        $this->pesan(['barang' => 'CRG-0002', 'voucher' => 'drop07'])->assertSessionHasNoErrors();
        $this->assertSame([30_000, 388_000], [C\Pesanan::firstOrFail()->diskon, C\Pesanan::firstOrFail()->total], '10% dibatasi diskon maksimal Rp30.000.');
        $this->pesan(['kode' => 'CRG-002', 'pelanggan' => 'Raka', 'barang' => 'CRG-0003', 'voucher' => 'DROP07'])->assertSessionHasErrors('voucher');   // kuota habis

        $this->assertSame(20_000, Hitung::diskonVoucher('Nominal', 25_000, null, 20_000));
        $this->assertSame(12_000, Hitung::diskonVoucher('Persen', 10, null, 120_000));
    }

    public function test_pelanggan_diblokir_tidak_dapat_dipesankan(): void
    {
        $this->actingAs($this->admin)->post('/crocolie/data/pelanggan', ['nama' => 'Tasya', 'status' => 'Diblokir'])->assertSessionHasNoErrors();
        $this->barang('CRG-0001');
        $this->pesan(['barang' => 'CRG-0001', 'pelanggan' => 'Tasya'])->assertSessionHasErrors('pelanggan');
    }

    public function test_komplain_dua_kali_dua_puluh_empat_jam(): void
    {
        $p = $this->barang('CRG-0001', 115_000);
        $this->pesan(['barang' => 'CRG-0001', 'status' => 'Dibayar'])->assertSessionHasNoErrors();
        $o = C\Pesanan::firstOrFail();
        $data = ['kode' => 'KMP-001', 'tanggal' => '2026-12-02 09:00', 'pesanan' => 'CRG-001', 'alasan' => 'Cacat tidak tercatat', 'uraian' => 'Ada noda.', 'status' => 'Diajukan'];

        // Belum diterima.
        $this->post('/crocolie/data/komplain', $data)->assertSessionHasErrors('pesanan');

        $o->forceFill(['status' => 'Diterima', 'resi' => 'JNE123', 'dikirim' => '2026-11-28 10:00', 'diterima' => '2026-11-30 08:00'])->save();
        // Lewat 48 jam sejak diterima.
        $this->post('/crocolie/data/komplain', $data)->assertSessionHasErrors('tanggal');
        $this->post('/crocolie/data/komplain', ['tanggal' => '2026-12-01 20:00'] + $data)->assertSessionHasNoErrors();
        $this->post('/crocolie/data/komplain', ['kode' => 'KMP-002', 'tanggal' => '2026-12-01 21:00'] + $data)->assertSessionHasErrors('pesanan');

        $k = C\Komplain::firstOrFail();
        $this->put("/crocolie/data/komplain/{$k->id}", ['tanggal' => '2026-12-01 20:00', 'status' => 'Ditolak'] + $data)->assertSessionHasErrors('keputusan');
        $this->put("/crocolie/data/komplain/{$k->id}", ['tanggal' => '2026-12-01 20:00', 'status' => 'Disetujui'] + $data)->assertSessionHasErrors('penyelesaian');
        $this->put("/crocolie/data/komplain/{$k->id}", ['tanggal' => '2026-12-01 20:00', 'status' => 'Disetujui', 'penyelesaian' => 'Refund'] + $data)->assertSessionHasNoErrors();

        // Refund sesudah dikirim: pesanan Refund, barang retur masuk Arsip.
        $this->assertSame('Refund', $o->fresh()->status);
        $this->assertSame((int) $o->total, $k->fresh()->nominal);
        $this->assertSame(['Arsip', null], [$p->fresh()->status, $p->fresh()->pesanan]);
    }

    public function test_antrean_maju_satu_langkah_oleh_tim_kemas(): void
    {
        $this->barang('CRG-0001');
        $this->pesan(['barang' => 'CRG-0001', 'status' => 'Dibayar'])->assertSessionHasNoErrors();
        $o = C\Pesanan::firstOrFail();

        $kemas = $this->pengguna('kemas');
        $this->actingAs($kemas)->get('/crocolie/antrean')->assertOk()->assertInertia(fn (Assert $p) => $p->where('izin.kemas', true)->where('izin.ubah', false)
            ->where('pesanan.0.barang.0.sku', 'CRG-0001'));
        $this->put("/crocolie/data/pesanan/{$o->id}", ['kode' => 'CRG-001', 'tanggal' => '2026-12-02 08:00', 'pelanggan' => 'Nadia', 'barang' => 'CRG-0001', 'status' => 'Dikemas'])
            ->assertForbidden();

        $this->put("/crocolie/antrean/{$o->id}", ['status' => 'Dikirim'])->assertSessionHasErrors('status');   // melompati Dikemas
        $this->put("/crocolie/antrean/{$o->id}", ['status' => 'Dikemas'])->assertSessionHasNoErrors();
        $this->put("/crocolie/antrean/{$o->id}", ['status' => 'Dikirim'])->assertSessionHasErrors('resi');
        $this->put("/crocolie/antrean/{$o->id}", ['status' => 'Dikirim', 'resi' => 'JNE0012345'])->assertSessionHasNoErrors();
        $this->assertSame(['Dikirim', 'JNE0012345'], [$o->fresh()->status, $o->fresh()->resi]);
        $this->assertNotNull($o->fresh()->dikirim);

        $this->get("/crocolie/pesanan/{$o->id}/label")->assertOk()->assertInertia(fn (Assert $p) => $p->component('Crocolie/Label')
            ->where('pesanan.resi', 'JNE0012345')->has('barang', 1));

        $this->actingAs($this->pengguna('pemantau'))->put("/crocolie/antrean/{$o->id}", ['status' => 'Diterima'])->assertForbidden();
    }

    public function test_batas_perusahaan(): void
    {
        $p = $this->barang('CRG-0001');
        $lain = $this->pengguna('pemilik', Company::create(['name' => 'Toko Lain']));

        $this->actingAs($lain)->get('/crocolie/barang')->assertOk()->assertInertia(fn (Assert $x) => $x->has('baris', 0));
        $this->delete("/crocolie/data/produk/{$p->id}")->assertNotFound();
        $this->get('/crocolie/pesanan/'.$p->id.'/label')->assertNotFound();
        $this->assertNotNull($p->fresh());
    }

    public function test_dasbor_membaca_data_contoh(): void
    {
        $this->c->forceFill(['demo' => true])->save();
        \App\Support\DataContoh::muat($this->c, $this->pengguna('pemilik'));

        $this->actingAs($this->pengguna('pemilik'))->get('/crocolie')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('dasbor.kartu.antreanKemas', 1)->where('dasbor.kartu.komplainTerbuka', 1)->where('dasbor.kartu.mengendap', 3)
            ->where('dasbor.dropBerikutnya.nama', 'Sweater Weather')
            ->where('dasbor.drop', fn ($d) => collect($d)->firstWhere('nama', 'Coquette Vintage')['sellThrough'] == 50.0));
        $this->get('/crocolie/antrean')->assertOk()->assertInertia(fn (Assert $p) => $p->has('pesanan', 6));

        // Tidak ada SKU yang ditahan dua pesanan berjalan, dan setiap barang yang ditahan memang ada di pesanannya.
        foreach (C\Produk::whereNotNull('pesanan')->get() as $b) {
            $o = C\Pesanan::where('kode', $b->pesanan)->firstOrFail();
            $this->assertContains($b->sku, Hitung::daftarSku($o->barang));
            $this->assertNotContains($o->status, Katalog::PESANAN_BERHENTI);
        }
    }
}
