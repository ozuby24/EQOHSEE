<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\{Langganan, Paket};
use App\Models\Pembelian\Pesanan;
use App\Models\{SmkpAudit, User};
use App\Support\Anggota\{BatasUjiCoba, Hak};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Uji coba Silver 7 hari (PASANG Update 35).
 *
 * Yang dijaga: workspace baru mendapat uji coba SILVER 7 hari (bukan lagi
 * Gold 14 hari) dengan satu IUJP; selama uji coba hanya SATU audit, hanya
 * Tahap I yang dapat diisi, dan satu-satunya cetakan adalah Berita Acara
 * Tahap I; begitu tagihan lunas seluruhnya terbuka dan data uji coba utuh.
 */
class UjiCobaSilverTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        Mail::fake();
    }

    private function pemilikUjiCoba(): User
    {
        $u = $this->bronze();
        $this->actingAs($u)->post('/workspace/baru', ['nama' => 'PT Kontraktor Uji', 'izin' => 'IUJP'])->assertSessionHasNoErrors();
        Hak::lupakan();

        return $u->refresh();
    }

    private function auditPertama(User $u): SmkpAudit
    {
        $this->actingAs($u)->post('/smkp', ['company_id' => $u->company_id, 'tahun' => 2026, 'status' => 'draft'])
            ->assertSessionHasNoErrors();

        return SmkpAudit::withoutGlobalScopes()->where('company_id', $u->company_id)->sole();
    }

    #[Test]
    public function workspace_baru_mendapat_uji_coba_silver_tujuh_hari(): void
    {
        $u = $this->pemilikUjiCoba();

        $l = Langganan::hidupUntuk($u->company_id);
        $this->assertSame([Paket::SILVER, Langganan::UJI_COBA], [$l->paket->kode, $l->status]);
        $this->assertSame(today()->addDays(7)->toDateString(), $l->berakhir->toDateString());
        $this->assertSame(1, Hak::kuota($u, 'kuota.iujp'));
        $this->assertTrue(Hak::boleh($u, 'audit.smkp'));
        $this->assertSame(['paket' => 'SILVER', 'nama' => 'Silver', 'hari' => 7], Hak::ringkas($u)['ujiCoba']);

        // Katalog & DB ikut: hanya paket uji coba yang punya hari uji coba.
        $this->artisan('anggota:paket')->expectsOutputToContain('Uji coba workspace baru: Silver 7 hari.')->assertSuccessful();
        $this->assertSame(7, Paket::kode(Paket::SILVER)->uji_coba_hari);
        $this->assertSame(0, Paket::kode(Paket::GOLD)->uji_coba_hari);
    }

    #[Test]
    public function uji_coba_sampai_berita_acara_tahap_satu(): void
    {
        $u = $this->pemilikUjiCoba();
        $a = $this->auditPertama($u);

        // Tahap I: diisi, dilihat, dan Berita Acara Tahap I dicetak.
        foreach (["/smkp/{$a->id}", "/smkp/{$a->id}/tahap-1", "/smkp/{$a->id}/rencana", "/smkp/{$a->id}/berita-acara"] as $url) {
            $this->actingAs($u)->get($url)->assertOk();
        }

        // Tahap II ke atas: layar Terkunci versi uji coba dengan tombol bayar.
        foreach (['temuan', 'evaluasi', 'laporan', 'rapat', 'formulir', 'bukti', 'elemen/1'] as $bagian) {
            $this->actingAs($u)->get("/smkp/{$a->id}/{$bagian}")->assertStatus(402)
                ->assertInertia(fn ($p) => $p->component('Hak/Terkunci')->where('ujiCoba.alasan', BatasUjiCoba::LANJUT)
                    ->where('ujiCoba.paket.0.kode', 'SILVER')->where('ujiCoba.paket.1.kode', 'GOLD'));
        }

        // Cetakan & ekspor lain terkunci.
        foreach (["/smkp/{$a->id}/rencana/cetak", "/smkp/{$a->id}/formulir/penilaian/cetak", '/smkp/dasbor/ekspor'] as $url) {
            $this->actingAs($u)->get($url)->assertStatus(402)
                ->assertInertia(fn ($p) => $p->where('ujiCoba.alasan', BatasUjiCoba::CETAK));
        }

        // Pindah ke Tahap II ditolak dengan pesan; tahap tidak berubah.
        $this->actingAs($u)->from("/smkp/{$a->id}")->post("/smkp/{$a->id}/tahap", ['tahap' => 2])
            ->assertRedirect("/smkp/{$a->id}")->assertSessionHas('galat');
        $this->assertSame(1, (int) $a->fresh()->tahap);

        // Satu audit selama uji coba.
        $this->actingAs($u)->get('/smkp/buat')->assertStatus(402)
            ->assertInertia(fn ($p) => $p->where('ujiCoba.alasan', BatasUjiCoba::KUOTA));
        $this->actingAs($u)->from('/smkp')->post('/smkp', ['company_id' => $u->company_id, 'tahun' => 2025, 'status' => 'draft'])
            ->assertSessionHas('galat');
        $this->assertSame(1, SmkpAudit::withoutGlobalScopes()->where('company_id', $u->company_id)->count());
    }

    #[Test]
    public function sesudah_lunas_semua_terbuka_dan_data_uji_coba_tetap(): void
    {
        $u = $this->pemilikUjiCoba();
        $a = $this->auditPertama($u);

        // Bayar Silver: checkout → QRIS (simulasi) dilunasi notifikasi gateway.
        $this->actingAs($u)->post('/harga/checkout', ['paket' => 'silver', 'siklus' => 'bulanan', 'modul' => ['audit.smkp']])
            ->assertRedirect();
        $p = Pesanan::query()->latest('id')->firstOrFail();
        $this->actingAs($this->admin())->post("/bayar/{$p->token}/simulasi", ['status' => 'lunas'])->assertSessionHas('sukses');
        Hak::lupakan();

        $this->assertSame(Langganan::AKTIF, Langganan::hidupUntuk($u->company_id)->status);
        $this->assertNotNull($a->fresh(), 'Audit uji coba tetap ada sesudah membayar.');

        foreach (["/smkp/{$a->id}/temuan", "/smkp/{$a->id}/evaluasi", "/smkp/{$a->id}/laporan"] as $url) {
            $this->assertNotSame(402, $this->actingAs($u)->get($url)->getStatusCode(), "{$url} masih terkunci sesudah lunas.");
        }
        $this->assertNotSame(402, $this->actingAs($u)->get("/smkp/{$a->id}/rencana/cetak")->getStatusCode());
        $this->assertNotSame(402, $this->actingAs($u)->get('/smkp/buat')->getStatusCode());
    }

    #[Test]
    public function uji_coba_gold_yang_berjalan_menjadi_silver_paling_lama_tujuh_hari(): void
    {
        $gold = $this->pelanggan('GOLD', Langganan::UJI_COBA);       // berakhir hari ini + 12
        $pendek = $this->pelanggan('GOLD', Langganan::UJI_COBA);
        Langganan::hidupUntuk($pendek->company_id)->update(['berakhir' => today()->addDays(2)]);
        $bayar = $this->pelanggan('GOLD');                            // Gold berbayar

        // .env dari templat lama (14 hari) tidak membuat uji coba yang dipindah lebih panjang dari 7 hari.
        config(['anggota.uji_coba_hari' => 14]);
        (require database_path('migrations/2026_12_02_100003_uji_coba_gold_menjadi_silver.php'))->up();
        config(['anggota.uji_coba_hari' => 7]);
        Hak::lupakan();

        $l = Langganan::hidupUntuk($gold->company_id);
        $this->assertSame([Paket::SILVER, Langganan::UJI_COBA], [$l->paket->kode, $l->status]);
        $this->assertSame(today()->addDays(7)->toDateString(), $l->berakhir->toDateString(), 'Sisa paling lama 7 hari.');
        $this->assertSame(1, Hak::kuota($gold, 'kuota.iujp'));
        $this->assertSame(['paket' => 'SILVER', 'nama' => 'Silver', 'hari' => 7], Hak::ringkas($gold)['ujiCoba']);
        $this->assertDatabaseHas('anggota_riwayat', ['langganan_id' => $l->id, 'peristiwa' => 'downgrade', 'oleh' => 'sistem']);

        $this->assertSame(today()->addDays(2)->toDateString(),
            Langganan::hidupUntuk($pendek->company_id)->berakhir->toDateString(), 'Uji coba tidak diperpanjang.');
        $this->assertSame([Paket::GOLD, Langganan::AKTIF],
            [Langganan::hidupUntuk($bayar->company_id)->paket->kode, Langganan::hidupUntuk($bayar->company_id)->status],
            'Langganan berbayar tidak disentuh.');
    }

    #[Test]
    public function berbayar_bronze_dan_modul_terbuka_tidak_terkena_batas(): void
    {
        // Silver berbayar: Tahap II terbuka.
        $silver = $this->pelanggan('SILVER');
        $a = SmkpAudit::withoutGlobalScopes()->create(['company_id' => $silver->company_id, 'tahun' => 2026, 'status' => 'draft', 'tahap' => 1, 'hasil' => []]);
        $this->assertNotSame(402, $this->actingAs($silver)->get("/smkp/{$a->id}/temuan")->getStatusCode());

        // Pemilik uji coba tetap dapat membuka tagihan & faktur, Learning Center, dan Langganan.
        $u = $this->pemilikUjiCoba();
        foreach (['/langganan', '/langganan/tagihan', '/harga', '/courses', '/dashboard'] as $url) {
            $this->assertNotSame(402, $this->actingAs($u)->get($url)->getStatusCode(), "{$url} terkunci selama uji coba.");
        }

        $this->assertFalse(BatasUjiCoba::berlaku($this->bronze()));
        $this->assertFalse(BatasUjiCoba::berlaku($this->admin()));
    }
}
