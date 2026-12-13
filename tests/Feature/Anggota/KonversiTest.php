<?php

namespace Tests\Feature\Anggota;

use App\Mail\SurelLangganan;
use App\Models\Anggota\{Kupon, Langganan};
use App\Models\Iklan\Kampanye;
use App\Models\Pembelian\Pesanan;
use App\Models\User;
use App\Support\Anggota\{Hak, Konversi, Siklus, Workspace};
use App\Support\Iklan\Pembuka;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Mesin konversi Bronze → berbayar (PASANG Update 33).
 *
 * Yang dijaga: penawaran lanjut hanya lahir dari uji coba yang berakhir
 * TANPA pembayaran, hanya untuk workspace itu, terpasang sendiri di
 * checkout, dan hilang sesudah dipakai; pop-up pembuka tidak pernah
 * menjanjikan uji coba kepada yang tidak dapat memulainya.
 */
class KonversiTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        Mail::fake();
    }

    /** Pemilik workspace yang uji coba Gold-nya baru saja berakhir tanpa pembayaran. */
    private function ujiCobaHabis(): User
    {
        $u = $this->bronze();
        Workspace::buat($u, ['nama' => 'PT Uji Lalu', 'izin' => 'IUP']);
        $this->travel(15)->days();
        Siklus::jalankan();
        Hak::lupakan();

        return $u->refresh();
    }

    #[Test]
    public function uji_coba_habis_tanpa_bayar_menerbitkan_penawaran_lanjut_personal(): void
    {
        $u = $this->ujiCobaHabis();

        $k = Kupon::query()->where('company_id', $u->company_id)->sole();
        $this->assertSame([Kupon::ASAL_LANJUT, Kupon::PERSEN, 25, 1], [$k->asal, $k->jenis, $k->nilai, $k->maks_pakai]);
        $this->assertSame(today()->addDays(6)->toDateString(), $k->berakhir->toDateString());
        $this->assertMatchesRegularExpression('/^LANJUT-[A-Z0-9]{6}$/', $k->kode);

        // Surel "uji coba berakhir" memuat kodenya, dan tombolnya membuka checkout berkupon.
        Mail::assertSent(SurelLangganan::class, fn (SurelLangganan $m) => str_contains($m->judul, 'hemat 25%')
            && str_contains(implode(' ', $m->paragraf), $k->kode) && str_contains((string) ($m->tombol['url'] ?? ''), 'kupon='.$k->kode));

        // Muncul di bilah atas (prop hak), halaman harga, dan langganan.
        $tawar = Hak::ringkas($u)['penawaran'];
        $this->assertSame($k->kode, $tawar['kode']);
        $this->assertSame(7, $tawar['sisaHari']);
        $this->actingAs($u)->get('/harga')->assertInertia(fn ($p) => $p->where('ringkas.penawaran.kode', $k->kode));

        // Uji coba berikutnya tidak menerbitkan penawaran kedua.
        Konversi::tawarkanLanjut(Langganan::query()->where('company_id', $u->company_id)->sole());
        $this->assertSame(1, Kupon::query()->where('company_id', $u->company_id)->count());
    }

    #[Test]
    public function penawaran_terpasang_di_checkout_dan_habis_sesudah_dipakai(): void
    {
        $u = $this->ujiCobaHabis();
        $kode = Kupon::query()->where('company_id', $u->company_id)->value('kode');

        $this->actingAs($u)->get('/harga/checkout/gold')->assertOk()
            ->assertInertia(fn ($p) => $p->where('kuponAwal', $kode));
        $this->actingAs($u)->get('/harga/checkout/silver?kupon='.strtolower($kode))->assertOk()
            ->assertInertia(fn ($p) => $p->where('kuponAwal', $kode));

        $this->actingAs($u)->post('/harga/checkout', ['paket' => 'gold', 'siklus' => 'bulanan', 'modul' => ['audit.smkp'], 'kupon' => $kode])
            ->assertRedirect();

        $p = Pesanan::query()->latest('id')->firstOrFail();
        $this->assertSame((int) round(399000 * 0.25), (int) $p->diskon, 'Potongan 25% dari harga Gold.');

        Hak::lupakan();
        $this->assertNull(Konversi::penawaran($u->refresh()), 'Penawaran yang sudah dipakai tidak ditawarkan lagi.');
    }

    #[Test]
    public function kode_penawaran_tidak_berlaku_bagi_workspace_lain(): void
    {
        $u = $this->ujiCobaHabis();
        $kode = Kupon::query()->where('company_id', $u->company_id)->value('kode');

        $lain = $this->pelanggan('SILVER', Langganan::BERHENTI);
        $this->actingAs($lain)->postJson('/harga/kupon', ['paket' => 'gold', 'siklus' => 'bulanan', 'kupon' => $kode])
            ->assertStatus(422)->assertJsonPath('errors.kupon.0', "Kupon {$kode} tidak dikenal atau sudah dinonaktifkan.");
    }

    #[Test]
    public function yang_membayar_sebelum_uji_coba_habis_tidak_mendapat_diskon(): void
    {
        $u = $this->bronze();
        Workspace::buat($u, ['nama' => 'PT Langsung Bayar', 'izin' => 'IUP']);
        $l = Langganan::query()->where('company_id', $u->refresh()->company_id)->sole();
        $l->update(['status' => Langganan::AKTIF, 'berakhir' => today()->addMonth()]);   // sudah lunas sebelum habis

        $this->travel(15)->days();
        Siklus::jalankan();

        $this->assertSame(0, Kupon::query()->whereNotNull('company_id')->count());
        $this->assertNull(Konversi::penawaran($u->refresh()));
    }

    #[Test]
    public function penawaran_dapat_dimatikan(): void
    {
        config(['anggota.lanjut_persen' => 0]);
        $this->ujiCobaHabis();

        $this->assertSame(0, Kupon::query()->count());
        Mail::assertSent(SurelLangganan::class, fn (SurelLangganan $m) => str_contains($m->judul, 'sudah berakhir')
            && ! str_contains($m->judul, 'hemat'));
    }

    #[Test]
    public function pop_up_pembuka_menurut_keadaan_akun(): void
    {
        // Belum pernah uji coba dan belum ber-workspace: ajakan uji coba.
        $baru = $this->bukaDenganIklan($this->bronze());
        $iklan = $this->actingAs($baru)->get('/smkp')->inertiaProps('iklanPembuka');
        $this->assertNotNull($iklan['ajakan']['ujiCoba']);
        $this->assertNull($iklan['ajakan']['penawaran']);

        // Uji coba habis tanpa bayar: penawaran lanjut, tanpa janji uji coba lagi.
        $this->flushSession();
        $lalu = $this->bukaDenganIklan($this->ujiCobaHabis());
        $iklan = $this->actingAs($lalu)->get('/smkp')->inertiaProps('iklanPembuka');
        $this->assertNull($iklan['ajakan']['ujiCoba']);
        $this->assertSame(Kupon::query()->where('company_id', $lalu->company_id)->value('kode'), $iklan['ajakan']['penawaran']['kode']);

        // Promosi uji coba Gold tidak pernah dipilih untuk yang tidak dapat memulai uji coba.
        $this->artisan('anggota:paket')->assertSuccessful();
        $this->assertNotNull(Kampanye::query()->where('kode', 'PROMO-GOLD')->first());
        for ($i = 0; $i < 25; $i++) {
            $this->assertNotSame('PROMO-GOLD', Pembuka::pilih('smkp', $lalu)?->kode);
        }
    }

    #[Test]
    public function anggota_workspace_orang_tidak_ditawari_uji_coba(): void
    {
        $pemilik = $this->pelanggan('GOLD', Langganan::BERHENTI);
        $anggota = User::factory()->create(['company_id' => $pemilik->company_id, 'email_verified_at' => now()]);
        $anggota->forceFill(['tur_selesai_pada' => now()])->save();

        $this->assertFalse(Konversi::bisaUjiCoba($anggota));
        $this->assertTrue(Konversi::bisaUjiCoba($this->bronze()));
        $this->assertNull(Konversi::penawaran($anggota), 'Penawaran hanya untuk pemilik workspace.');
    }
}
