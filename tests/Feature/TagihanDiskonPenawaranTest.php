<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Pembelian\{Penawaran, Pesanan, Produk};
use App\Models\User;
use App\Support\PenawaranHarga;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Diskon pada tagihan dan keselarasan tagihan dengan surat penawaran.
 *
 * ── YANG DIJAGA DI SINI ──
 *
 * Diskon hanya boleh datang dari admin, dan angkanya dihitung di peladen.
 * Pesanan publik tidak pernah menerima diskon dari kiriman.
 *
 * Tagihan dari surat penawaran harus sama dengan suratnya sampai rupiah
 * terakhir, dan satu surat tidak boleh ditagih dua kali.
 */
class TagihanDiskonPenawaranTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private Produk $apl;
    private Produk $apl2;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-11 09:00:00');

        $this->c = Company::create(['name' => 'PT Uji Tagihan', 'code' => 'UTG']);
        $this->apl = Produk::create([
            'kode' => 'APP1', 'nama' => 'Aplikasi Satu', 'jenis' => Produk::APLIKASI,
            'harga' => 1_500_000, 'masa_bulan' => 12, 'aktif' => true, 'urutan' => 1,
        ]);
        $this->apl2 = Produk::create([
            'kode' => 'APP2', 'nama' => 'Aplikasi Dua', 'jenis' => Produk::APLIKASI,
            'harga' => 2_000_000, 'masa_bulan' => 12, 'aktif' => true, 'urutan' => 2,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['company_id' => $this->c->id, 'is_admin' => true, 'email_verified_at' => now()]);
    }

    private function biasa(): User
    {
        return User::factory()->create(['company_id' => $this->c->id, 'is_admin' => false, 'email_verified_at' => now()]);
    }

    private function pesan(array $ubah = []): array
    {
        return $ubah + [
            'pembeli_nama' => 'Calon Pembeli',
            'produk' => [$this->apl->id => 2, $this->apl2->id => 1],
        ];
    }

    private function suratTerkirim(array $ubah = []): Penawaran
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('pembelian.penawaran.simpan'), $ubah + [
            'penerima_nama' => 'Budi Santoso', 'perusahaan' => 'PT Tambang Uji',
            'alamat' => 'Jl. Contoh No. 1', 'email' => 'budi@tambang-uji.example',
            'perihal' => 'Penawaran Harga', 'tanggal' => '2026-12-11', 'berlaku_sampai' => '2027-01-10',
            'diskon_jenis' => 'persen', 'diskon_persen' => 10, 'diskon_nominal' => 0, 'diskon_label' => 'Diskon mitra',
            'ppn_persen' => 11, 'sertakan_pemeliharaan' => false,
            'butir' => [
                ['produk_id' => $this->apl->id, 'jumlah' => 2],
                ['produk_id' => $this->apl2->id, 'jumlah' => 1],
            ],
        ])->assertSessionHasNoErrors();

        $surat = Penawaran::query()->orderByDesc('id')->firstOrFail();
        $this->actingAs($admin)->post(route('pembelian.penawaran.status', $surat), ['status' => 'terkirim'])
            ->assertSessionHasNoErrors();

        return $surat->refresh();
    }

    /* ═══════════════════ diskon di tagihan ═══════════════════ */

    #[Test]
    public function admin_memberi_diskon_persen_dan_total_dihitung_peladen(): void
    {
        $this->actingAs($this->admin())->post('/pembelian/pesan', $this->pesan([
            'diskon_jenis' => 'persen', 'diskon_persen' => 10, 'diskon_label' => 'Diskon mitra',
            'total' => 1, 'diskon' => 99,
        ]))->assertSessionHasNoErrors();

        $p = Pesanan::latest('id')->firstOrFail();
        $this->assertSame(5_000_000, (int) $p->subtotal);
        $this->assertSame(500_000, (int) $p->diskon);
        $this->assertSame(4_500_000, (int) $p->total);
        $this->assertSame('Diskon mitra', $p->diskon_label);
    }

    #[Test]
    public function diskon_nominal_tidak_melebihi_subtotal(): void
    {
        $this->actingAs($this->admin())->post('/pembelian/pesan', $this->pesan([
            'diskon_jenis' => 'nominal', 'diskon_nominal' => 99_000_000,
        ]))->assertSessionHasNoErrors();

        $p = Pesanan::latest('id')->firstOrFail();
        $this->assertSame(5_000_000, (int) $p->diskon);
        $this->assertSame(0, (int) $p->total);
    }

    #[Test]
    public function pesanan_publik_dan_non_admin_tidak_menerima_diskon(): void
    {
        $this->post('/katalog/pesan', $this->pesan([
            'diskon_jenis' => 'persen', 'diskon_persen' => 90,
        ]));
        $publik = Pesanan::latest('id')->first();
        if ($publik) {
            $this->assertSame(0, (int) $publik->diskon);
            $this->assertSame(5_000_000, (int) $publik->total);
        }

        Pesanan::query()->delete();
        $this->actingAs($this->biasa())->post('/pembelian/pesan', $this->pesan([
            'diskon_jenis' => 'persen', 'diskon_persen' => 90,
        ]));
        $p = Pesanan::latest('id')->first();
        if ($p) {
            $this->assertSame(0, (int) $p->diskon, 'Pengguna biasa tidak boleh memberi diskon.');
            $this->assertSame(5_000_000, (int) $p->total);
        }
    }

    #[Test]
    public function tagihan_tanpa_diskon_totalnya_sama_dengan_jumlah_baris(): void
    {
        $this->actingAs($this->admin())->post('/pembelian/pesan', $this->pesan())->assertSessionHasNoErrors();

        $p = Pesanan::latest('id')->firstOrFail();
        $this->assertSame(5_000_000, (int) $p->total);
        $this->assertSame(0, (int) $p->diskon);
    }

    /* ═══════════════════ sinkron dengan penawaran ═══════════════════ */

    #[Test]
    public function tagihan_dari_surat_sama_persis_dengan_suratnya(): void
    {
        $surat = $this->suratTerkirim();

        $this->actingAs($this->admin())->post(route('pembelian.penawaran.tagih', $surat))
            ->assertSessionHasNoErrors();

        $p = Pesanan::query()->where('penawaran_id', $surat->id)->firstOrFail();
        $this->assertSame((int) $surat->subtotal, (int) $p->subtotal);
        $this->assertSame((int) $surat->diskon, (int) $p->diskon);
        $this->assertSame((int) $surat->ppn, (int) $p->ppn);
        $this->assertSame((int) $surat->total, (int) $p->total);
        $this->assertSame(2, $p->items()->count());
        $this->assertSame('Diskon mitra', $p->diskon_label);
        $this->assertSame(Penawaran::DISETUJUI, $surat->refresh()->status);
        $this->assertSame('2027-01-10', $p->kedaluwarsa_pada->toDateString(),
            'Tenggat bayar mengikuti tanggal berlaku di surat, bukan 48 jam.');
    }

    #[Test]
    public function satu_surat_tidak_ditagih_dua_kali(): void
    {
        $surat = $this->suratTerkirim();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('pembelian.penawaran.tagih', $surat))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('pembelian.penawaran.tagih', $surat))->assertSessionHasErrors('penawaran');

        $this->assertSame(1, Pesanan::query()->where('penawaran_id', $surat->id)->count());
    }

    #[Test]
    public function surat_draf_tidak_dapat_ditagih(): void
    {
        $admin = $this->admin();
        $surat = $this->suratTerkirim();
        $surat->forceFill(['status' => Penawaran::DRAF])->save();

        $this->actingAs($admin)->post(route('pembelian.penawaran.tagih', $surat))->assertSessionHasErrors('penawaran');
        $this->assertSame(0, Pesanan::query()->where('penawaran_id', $surat->id)->count());
    }

    #[Test]
    public function status_surat_terkunci_selama_tagihan_berlaku(): void
    {
        $surat = $this->suratTerkirim();
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('pembelian.penawaran.tagih', $surat));

        $this->actingAs($admin)->post(route('pembelian.penawaran.status', $surat), ['status' => 'terkirim'])
            ->assertSessionHasErrors('status');
        $this->assertSame(Penawaran::DISETUJUI, $surat->refresh()->status);
    }

    #[Test]
    public function bukan_admin_tidak_dapat_menagih_dari_surat(): void
    {
        $surat = $this->suratTerkirim();

        $this->actingAs($this->biasa())->post(route('pembelian.penawaran.tagih', $surat))->assertForbidden();
        $this->assertSame(0, Pesanan::query()->count());
    }

    #[Test]
    public function rumus_bersama_dipakai_surat_dan_tagihan(): void
    {
        $a = PenawaranHarga::angka(5_000_000, 'persen', 1000, 0, 1100);

        $this->assertSame(5_000_000, $a['subtotal']);
        $this->assertSame(500_000, $a['diskon']);
        $this->assertSame(4_500_000, $a['dpp']);
        $this->assertSame(495_000, $a['ppn']);
        $this->assertSame(4_995_000, $a['total']);
    }
}
