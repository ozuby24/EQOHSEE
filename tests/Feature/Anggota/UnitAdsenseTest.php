<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\Langganan;
use App\Models\{News, Pengaturan};
use App\Support\Iklan\Jaringan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Empat unit iklan AdSense eqohsee.id (PASANG Update 32): display di bawah
 * halaman modul, multipleks penutup bacaan & dasbor, in-feed di sela
 * daftar, in-article di tengah isi pengumuman.
 *
 * Yang dijaga: nomor unit bawaan langsung berlaku tanpa admin mengisi
 * apa pun — termasuk di server yang pernah menyimpan form Update 29
 * dengan nomor unit kosong — tiap jenis dapat dimatikan sendiri, dan
 * akun berbayar tetap tidak menerima unit apa pun.
 */
class UnitAdsenseTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        config(['anggota.iklan.adsense.domain' => 'localhost']);
    }

    private function unit(string $url = '/dashboard'): ?array
    {
        return $this->actingAs($this->bukaDenganIklan($this->bronze()))->get($url)->assertOk()->inertiaProps('iklanJaringan')['adsense']['unit'] ?? null;
    }

    #[Test]
    public function empat_unit_bawaan_berlaku_tanpa_diisi_admin(): void
    {
        $unit = $this->unit();

        $this->assertSame([
            'tampilan'   => ['slot' => '8453523209'],
            'multipleks' => ['slot' => '4259127321'],
            'infeed'     => ['slot' => '1023744849', 'layout' => '-hu+d-3-4b+7w'],
            'artikel'    => ['slot' => '5827359862'],
        ], $unit);

        $prop = $this->actingAs($this->bukaDenganIklan($this->bronze()))->get('/smkp')->inertiaProps('iklanJaringan');
        $this->assertSame('8453523209', $prop['adsense']['slot'], 'Kunci lama Update 29 tetap berisi unit display.');
    }

    #[Test]
    public function nomor_unit_kosong_dari_form_lama_memakai_bawaan(): void
    {
        // Server yang pernah menyimpan Monetisasi → Pengaturan versi Update 29.
        Pengaturan::simpan(['iklan.adsense.slot' => '', 'iklan.adsense.aktif' => '1']);
        Jaringan::lupakan();

        $this->assertSame('8453523209', $this->unit()['tampilan']['slot']);
    }

    #[Test]
    public function admin_mengganti_nomor_dan_mematikan_jenis_tertentu(): void
    {
        $a = $this->admin();

        $this->actingAs($a)->post('/admin/monetisasi/pengaturan/iklan', [
            'adsense_aktif' => true, 'adsense_client' => 'ca-pub-6858235159169781', 'adsense_domain' => 'localhost',
            'adsense_slot' => '', 'adsense_slot_multipleks' => '1112223334', 'adsense_slot_infeed' => '',
            'adsense_infeed_layout' => '-fb+5w+4e-db+86', 'adsense_slot_artikel' => '',
            'adsense_unit' => ['tampilan', 'multipleks', 'infeed'],
        ])->assertSessionHasNoErrors();

        $unit = $this->unit();
        $this->assertSame('8453523209', $unit['tampilan']['slot']);
        $this->assertSame('1112223334', $unit['multipleks']['slot']);
        $this->assertSame('-fb+5w+4e-db+86', $unit['infeed']['layout']);
        $this->assertNull($unit['artikel'], 'In-article dimatikan admin.');

        // Layar admin: isian kosong untuk unit bawaan, isian terisi untuk yang diganti.
        $this->actingAs($a)->get('/admin/monetisasi/pengaturan')->assertOk()
            ->assertInertia(fn ($p) => $p->where('adsense.unit.0.slot', '')->where('adsense.unit.0.bawaan', '8453523209')
                ->where('adsense.unit.1.slot', '1112223334')->where('adsense.unit.3.aktif', false)
                ->where('adsense.infeedLayout', '-fb+5w+4e-db+86'));

        // Form tanpa daftar sakelar (klien lama) tidak mematikan apa pun.
        $this->actingAs($a)->post('/admin/monetisasi/pengaturan/iklan', [
            'adsense_aktif' => true, 'adsense_client' => 'ca-pub-6858235159169781', 'adsense_domain' => 'localhost',
        ])->assertSessionHasNoErrors();
        $this->assertSame('0', Pengaturan::ambil('iklan.adsense.unit.artikel'));
        $this->assertSame('1', Pengaturan::ambil('iklan.adsense.unit.tampilan'));
    }

    #[Test]
    public function isian_unit_divalidasi(): void
    {
        $a = $this->admin();

        foreach (['adsense_slot_multipleks' => 'abc', 'adsense_slot_infeed' => '12', 'adsense_slot_artikel' => '12a3456789',
                  'adsense_infeed_layout' => '<script>'] as $isian => $nilai) {
            $this->actingAs($a)->post('/admin/monetisasi/pengaturan/iklan', [$isian => $nilai])->assertSessionHasErrors($isian);
        }
        $this->actingAs($a)->post('/admin/monetisasi/pengaturan/iklan', ['adsense_unit' => ['popunder']])
            ->assertSessionHasErrors('adsense_unit.0');
    }

    #[Test]
    public function halaman_berunit_terbuka_dan_berbayar_tanpa_unit(): void
    {
        $n = News::query()->create([
            'title' => 'Inspeksi tambang bawah tanah', 'excerpt' => 'Ringkasan',
            'content' => "Paragraf satu.\n\nParagraf dua.\n\nParagraf tiga.\n\nParagraf empat.",
            'published_at' => now(), 'company_id' => null,
        ]);

        $u = $this->bukaDenganIklan($this->bronze());
        foreach (['/dashboard', '/news', "/news/{$n->id}", '/courses'] as $url) {
            $prop = $this->actingAs($u)->get($url)->assertOk()->inertiaProps('iklanJaringan');
            $this->assertNotNull($prop['adsense']['unit']['multipleks'] ?? null, "Unit tidak dikirim di $url.");
        }

        $silver = $this->pelanggan('SILVER', Langganan::AKTIF);
        $this->assertNull($this->actingAs($silver)->get('/news')->assertOk()->inertiaProps('iklanJaringan'));
    }
}
