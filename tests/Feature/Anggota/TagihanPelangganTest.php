<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\Langganan;
use App\Models\Pembelian\{Pesanan, Produk};
use App\Models\User;
use App\Support\{Dasbor, Pembelian};
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tagihan di EQOHSEE Cloud (PASANG Update 34).
 *
 * Yang dijaga: /pembelian/* — alat penjual berisi SELURUH tagihan, arus
 * kas, dan rincian bertautan bayar — tidak pernah terbuka bagi pelanggan
 * Cloud; pelanggan membaca tagihannya sendiri di Dashboard → Akun &
 * langganan → Tagihan, tidak pernah tagihan akun lain di perusahaan demo
 * yang dipakai bersama; dan pilar Pembelian dilebur ke Dashboard.
 */
class TagihanPelangganTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    private Produk $produk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        $this->produk = Produk::create([
            'kode' => 'APL-UJI', 'nama' => 'Aplikasi Uji', 'jenis' => Produk::APLIKASI,
            'harga' => 6_000_000, 'masa_bulan' => 12, 'aktif' => true,
        ]);
    }

    /** Tagihan yang dipesan $oleh (seperti dari etalase saat masuk) atas nama $nama. */
    private function tagihan(?User $oleh, string $nama, ?int $companyId = null): Pesanan
    {
        return Pembelian::buat([
            'pembeli_nama' => $nama, 'pembeli_email' => 'pembeli@contoh.test', 'pembeli_telepon' => '0812000',
            'company_id' => $companyId ?? $oleh?->company_id,
        ], [$this->produk->id => 1], $oleh);
    }

    /** @return list<string> nomor tagihan di Dashboard → Tagihan milik $u */
    private function nomorMilik(User $u): array
    {
        return collect($this->actingAs($u)->get('/langganan/tagihan')->assertOk()->inertiaProps('tagihan'))
            ->pluck('nomor')->sort()->values()->all();
    }

    /** @return list<string> label butir bilah samping di $url */
    private function butir(User $u, string $url): array
    {
        return collect($this->actingAs($u)->get($url)->assertOk()->inertiaProps('menu.grup'))
            ->flatMap(fn ($g) => array_column($g['butir'], 'label'))->values()->all();
    }

    #[Test]
    public function pelanggan_cloud_tidak_dapat_membuka_alat_penjual(): void
    {
        $orangLain = $this->bronze();
        $p = $this->tagihan($orangLain, 'Pembeli Lain');

        foreach ([$this->bronze(), $this->pelanggan('GOLD')] as $u) {
            $this->actingAs($u)->get('/pembelian/tagihan')->assertRedirect('/langganan/tagihan');
            $this->actingAs($u)->get('/pembelian/tagihan/'.$p->id)->assertRedirect('/langganan/tagihan');
            $this->actingAs($u)->get('/pembelian')->assertRedirect('/harga');
            $this->actingAs($u)->get('/pembelian/produk')->assertForbidden();
            $this->actingAs($u)->post('/pembelian/pesan', [
                'pembeli_nama' => 'Siapa Saja', 'produk' => [$this->produk->id => 1],
            ])->assertForbidden();
            $this->actingAs($u)->post('/pembelian/tagihan/'.$p->id.'/batal')->assertForbidden();
        }
        $this->assertSame(1, Pesanan::query()->count(), 'Pelanggan Cloud berhasil menerbitkan tagihan lewat alat penjual.');

        // Admin tetap memegang alat penjualnya, berikut seluruh tagihan.
        $admin = $this->admin();
        $this->actingAs($admin)->get('/pembelian/tagihan')->assertOk()
            ->assertInertia(fn ($pg) => $pg->component('Pembelian/Daftar')->where('baris.0.nomor', $p->no_pesanan));
        $this->actingAs($admin)->get('/pembelian/tagihan/'.$p->id)->assertOk();
        $this->actingAs($admin)->get('/pembelian')->assertOk();
    }

    #[Test]
    public function tagihan_di_dashboard_hanya_milik_sendiri(): void
    {
        // Dua pendaftar di perusahaan demo yang SAMA — tidak boleh saling melihat.
        $a = $this->bronze();
        $b = $this->bronze();
        $milikA = $this->tagihan($a, 'Pendaftar A');
        $milikB = $this->tagihan($b, 'Pendaftar B');

        // Workspace W: tagihan langganan (dari sistem) dan pesanan pemiliknya.
        $w = $this->pelanggan('GOLD');
        $anggotaW = User::factory()->create(['company_id' => $w->company_id, 'email_verified_at' => now()]);
        $langgananW = $this->tagihan(null, 'PT W', $w->company_id);
        $langgananW->forceFill([
            'jenis_tagihan' => Pesanan::PERPANJANGAN, 'status' => Pesanan::MENUNGGU_BAYAR,
            'kedaluwarsa_pada' => now()->addDays(2),
        ])->save();
        $pesananW = $this->tagihan($w, 'Pemilik W');

        // Workspace lain.
        $v = $this->pelanggan('SILVER');
        $milikV = $this->tagihan($v, 'Pemilik V');

        $this->assertSame([$milikA->no_pesanan], $this->nomorMilik($a));
        $this->assertSame([$milikB->no_pesanan], $this->nomorMilik($b));

        $nomorW = collect([$langgananW->no_pesanan, $pesananW->no_pesanan])->sort()->values()->all();
        $this->assertSame($nomorW, $this->nomorMilik($w));
        $this->assertSame($nomorW, $this->nomorMilik($anggotaW), 'Anggota workspace membaca tagihan workspace-nya.');
        $this->assertSame([$milikV->no_pesanan], $this->nomorMilik($v));

        // Baris membawa tautan bayar & faktur bertoken, jenisnya terbaca.
        $baris = collect($this->actingAs($w)->get('/langganan/tagihan')->inertiaProps('tagihan'))
            ->firstWhere('nomor', $langgananW->no_pesanan);
        $this->assertSame('Perpanjangan', $baris['jenis']);
        $this->assertStringContainsString($langgananW->token, (string) $baris['bayar']);
        $this->assertStringContainsString($langgananW->token, $baris['faktur']);
    }

    #[Test]
    public function pilar_pembelian_dilebur_ke_administrasi(): void
    {
        $bronze = $this->bronze();
        $admin = $this->admin();

        foreach ([$bronze, $admin] as $u) {
            $kunci = array_column($this->actingAs($u)->get('/dashboard')->inertiaProps('menu.modul'), 'kunci');
            $this->assertNotContains('pembelian', $kunci, 'Pilar Pembelian masih digambar di Cloud.');
        }

        // Pelanggan: Tagihan miliknya di grup Akun & langganan, tanpa alat penjual.
        $label = $this->butir($bronze, '/langganan/tagihan');
        $this->assertContains('Tagihan', $label);
        $this->assertNotContains('Tagihan masuk', $label);
        $this->assertSame('dasbor', $this->actingAs($bronze)->get('/langganan/tagihan')->inertiaProps('menu.kunci'));

        // Admin: alamat /pembelian bersampul Administrasi (Update 53; dulu
        // Dashboard) dengan grup Penjualan, tanpa grup Akun & langganan.
        $menu = $this->actingAs($admin)->get('/pembelian/tagihan')->inertiaProps('menu');
        $this->assertSame('admin', $menu['kunci']);
        $grup = array_column($menu['grup'], 'nama');
        $this->assertContains('Penjualan', $grup);
        $this->assertNotContains('Akun & langganan', $grup);
        $this->assertSame(['Tagihan masuk', 'Buat tagihan', 'Penawaran harga', 'Daftar harga'],
            array_column(collect($menu['grup'])->firstWhere('nama', 'Penjualan')['butir'], 'label'));

        // Dashboard admin tidak lagi membawa alat penjual.
        $dasbor = array_column($this->actingAs($admin)->get('/dashboard')->inertiaProps('menu.grup'), 'nama');
        $this->assertNotContains('Penjualan', $dasbor);
    }

    #[Test]
    public function ubin_uang_masuk_hanya_di_dasbor_admin(): void
    {
        $this->tagihan($this->bronze(), 'Pembeli');

        $modul = fn (User $u) => array_unique(array_column(Dasbor::modul($u), 'modul'));
        $this->assertContains('pembelian', $modul($this->admin()));
        $this->assertNotContains('pembelian', $modul($this->bronze()));
        $this->assertNotContains('pembelian', $modul($this->pelanggan('GOLD', Langganan::AKTIF)));
    }

    #[Test]
    public function server_dedicated_tidak_berubah(): void
    {
        config(['anggota.mode' => 'dedicated']);
        $u = User::factory()->create(['company_id' => $this->demo->id, 'email_verified_at' => now()]);

        $this->actingAs($u)->get('/pembelian/tagihan')->assertOk();
        $this->actingAs($u)->get('/langganan/tagihan')->assertRedirect('/pembelian/tagihan');
        $kunci = array_column($this->actingAs($u)->get('/pembelian')->inertiaProps('menu.modul'), 'kunci');
        $this->assertContains('pembelian', $kunci);
        $this->assertSame('pembelian', $this->actingAs($u)->get('/pembelian')->inertiaProps('menu.kunci'));
    }
}
