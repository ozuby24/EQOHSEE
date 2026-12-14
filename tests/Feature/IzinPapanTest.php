<?php

namespace Tests\Feature;

use App\Models\{Company, IzinGas, IzinKerja, IzinPapan, User};
use App\Support\Izin;
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Izin Kerja tahap C (Update 69): lembar izin ber-QR, halaman cek publik,
 * dan papan izin aktif.
 */
class IzinPapanTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;
    private User $pemohon;
    private User $penerbit;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-08-15 10:00:00', Waktu::zona()));

        $this->company = Company::create(['name' => 'Tambang Uji', 'doc_no_prefix' => 'TU']);
        $this->pemohon = User::factory()->create(['company_id' => $this->company->id]);
        $this->penerbit = User::factory()->create(['company_id' => $this->company->id, 'lms_role' => 'ktt']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function izin(array $ganti = [], bool $terbit = true): IzinKerja
    {
        $this->actingAs($this->pemohon)->post(route('izin.simpan'), array_merge([
            'nomor' => 'IK-500', 'jenis' => 'ketinggian', 'lokasi' => 'Workshop B',
            'uraian' => 'Ganti atap', 'mulai' => '2026-08-15 08:00', 'selesai' => '2026-08-15 17:00',
        ], $ganti))->assertSessionHasNoErrors();

        $i = IzinKerja::where('nomor', $ganti['nomor'] ?? 'IK-500')->firstOrFail();

        if ($terbit) {
            if (Izin::perluUjiGas($i->jenis)) {
                IzinGas::create([
                    'company_id' => $this->company->id, 'izin_kerja_id' => $i->id, 'waktu_uji' => '2026-08-15 09:50',
                    'o2' => 20.9, 'lel' => 0, 'co' => 1, 'h2s' => 0,
                ]);
            }
            $this->post(route('izin.ajukan', $i));
            $this->actingAs($this->penerbit)->post(route('izin.terbitkan', $i))->assertSessionHasNoErrors();
        }

        return $i->fresh();
    }

    public function test_izin_baru_mendapat_token_acak(): void
    {
        $i = $this->izin(terbit: false);

        $this->assertMatchesRegularExpression('/^[a-z0-9]{32}$/', $i->token);
    }

    public function test_cek_publik_izin_berlaku_tanpa_masuk(): void
    {
        $i = $this->izin();
        $this->actingAs($this->pemohon)->post(route('izin.pekerja.masuk', $i), ['nama' => 'Pekerja Rahasia', 'peran' => 'pelaksana']);
        auth()->logout();
        // Pesan sukses dari langkah di atas memuat nama pekerja; buang dulu
        // supaya yang diperiksa hanya isi halaman cek publik.
        $this->flushSession();

        $this->get(route('izin-publik.cek', $i->token))->assertOk()
            ->assertDontSee('Pekerja Rahasia')
            ->assertInertia(fn (Assert $p) => $p->component('Izin/Cek')
                ->where('cek.kode', 'berlaku')->where('cek.berlaku', true)
                ->where('izin.nomor', 'IK-500')->where('izin.orang', 1));
    }

    public function test_cek_publik_menunjukkan_belum_terbit_dihentikan_dan_lewat(): void
    {
        $draf = $this->izin(['nomor' => 'IK-501'], terbit: false);
        $this->get(route('izin-publik.cek', $draf->token))
            ->assertInertia(fn (Assert $p) => $p->where('cek.kode', 'belum-terbit')->where('cek.berlaku', false));

        $i = $this->izin();
        $this->actingAs($this->pemohon)->post(route('izin.hentikan', $i), ['alasan' => 'cuaca', 'keterangan' => 'Petir']);
        $this->get(route('izin-publik.cek', $i->token))
            ->assertInertia(fn (Assert $p) => $p->where('cek.kode', 'dihentikan'));

        $lain = $this->izin(['nomor' => 'IK-502']);
        Carbon::setTestNow(Carbon::parse('2026-08-15 18:00:00', Waktu::zona()));
        $this->get(route('izin-publik.cek', $lain->token))
            ->assertInertia(fn (Assert $p) => $p->where('cek.kode', 'lewat'));
    }

    public function test_cek_uji_gas_basi(): void
    {
        $i = $this->izin(['nomor' => 'IK-503', 'jenis' => 'panas']);
        Carbon::setTestNow(Carbon::parse('2026-08-15 16:00:00', Waktu::zona()));

        $this->get(route('izin-publik.cek', $i->token))
            ->assertInertia(fn (Assert $p) => $p->where('cek.kode', 'gas-basi'));
    }

    public function test_token_salah_404(): void
    {
        $this->get('/cek-izin/'.str_repeat('a', 32))->assertNotFound();
        $this->get('/papan-izin/'.str_repeat('b', 32))->assertNotFound();
    }

    public function test_papan_dikelola_peninjau_saja(): void
    {
        $this->actingAs($this->pemohon)->post(route('izin.papan.simpan'), ['nama' => 'Ruang kendali'])->assertForbidden();

        $this->actingAs($this->penerbit)->post(route('izin.papan.simpan'), ['nama' => 'Ruang kendali', 'lokasi' => 'Workshop'])
            ->assertSessionHasNoErrors();
        $p = IzinPapan::firstOrFail();
        $this->assertMatchesRegularExpression('/^[a-z0-9]{32}$/', $p->token);

        $this->actingAs($this->pemohon)->get(route('izin.papan'))->assertOk()
            ->assertInertia(fn (Assert $x) => $x->component('Izin/Papan')->where('bolehKelola', false)->has('papan', 1));
        $this->actingAs($this->pemohon)->delete(route('izin.papan.hapus', $p))->assertForbidden();
    }

    public function test_papan_publik_menyaring_lokasi_dan_mati_bila_nonaktif(): void
    {
        $this->izin();
        $this->izin(['nomor' => 'IK-510', 'lokasi' => 'Pit Utara']);
        $p = IzinPapan::create(['company_id' => $this->company->id, 'nama' => 'Pos workshop', 'lokasi' => 'Workshop', 'aktif' => true]);
        auth()->logout();

        $this->get(route('izin-publik.papan', $p->token))->assertOk()
            ->assertInertia(fn (Assert $x) => $x->component('Izin/PapanPublik')
                ->has('baris', 1)->where('baris.0.nomor', 'IK-500')->where('ringkas.berlaku', 1));

        $p->update(['aktif' => false]);
        $this->get(route('izin-publik.papan', $p->token))->assertNotFound();
    }

    public function test_papan_publik_tidak_menampilkan_izin_perusahaan_lain(): void
    {
        $this->izin();
        $lain = Company::create(['name' => 'Tambang Lain', 'doc_no_prefix' => 'TL']);
        $p = IzinPapan::withoutGlobalScopes()->create(['company_id' => $lain->id, 'nama' => 'Papan lain', 'aktif' => true]);

        $this->get(route('izin-publik.papan', $p->token))
            ->assertInertia(fn (Assert $x) => $x->has('baris', 0));
    }

    public function test_lembar_izin_tercetak_dengan_tautan_cek(): void
    {
        $i = $this->izin();

        $this->actingAs($this->pemohon)->get(route('izin.lembar', $i))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Print/IzinLembar')
                ->where('izin.nomor', 'IK-500')
                ->where('cek', route('izin-publik.cek', $i->token)));
    }

    public function test_lembar_izin_perusahaan_lain_tidak_terbuka(): void
    {
        $i = $this->izin();
        $lain = Company::create(['name' => 'Tambang Lain', 'doc_no_prefix' => 'TL']);
        $orang = User::factory()->create(['company_id' => $lain->id]);

        $this->actingAs($orang)->get(route('izin.lembar', $i))->assertNotFound();
    }

    public function test_dasbor_membawa_grafik(): void
    {
        $this->izin();

        $this->actingAs($this->pemohon)->get(route('izin.index'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('grafik.tren', 12)->where('grafik.audit.ambang', Izin::AMBANG_AUDIT));
    }
}
