<?php

namespace Tests\Feature;

use App\Models\{Company, IzinIsolasi, IzinKerja, IzinPekerja, IzinPenerbit, User};
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Izin Kerja tahap A (Update 67): isolasi energi (LOTO), pekerja di
 * bawah izin, ruang terbatas, dan penerbit berwenang.
 */
class IzinLotoTest extends TestCase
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

    private function izin(array $ganti = []): IzinKerja
    {
        $this->actingAs($this->pemohon)->post(route('izin.simpan'), array_merge([
            'nomor' => 'IK-200', 'jenis' => 'listrik', 'lokasi' => 'Substation SS-1',
            'uraian' => 'Ganti kontaktor', 'jumlah_pekerja' => 2,
            'mulai' => '2026-08-15 08:00', 'selesai' => '2026-08-15 17:00',
        ], $ganti))->assertSessionHasNoErrors();

        return IzinKerja::where('nomor', $ganti['nomor'] ?? 'IK-200')->firstOrFail();
    }

    private function titik(IzinKerja $i, string $peralatan = 'Motor CV-04'): IzinIsolasi
    {
        $this->actingAs($this->pemohon)->post(route('izin.isolasi.simpan', $i), [
            'peralatan' => $peralatan, 'titik' => 'MCC-2 Q12', 'jenis_energi' => 'listrik',
            'metode' => 'gembok-tag', 'nomor_gembok' => 'G-1',
        ])->assertSessionHasNoErrors();

        return IzinIsolasi::where('izin_kerja_id', $i->id)->where('peralatan', $peralatan)->firstOrFail();
    }

    private function terbitkan(IzinKerja $i)
    {
        $this->actingAs($this->pemohon)->post(route('izin.ajukan', $i));

        return $this->actingAs($this->penerbit)->post(route('izin.terbitkan', $i));
    }

    /* ---------- isolasi menghalangi penerbitan ---------- */

    public function test_izin_listrik_tidak_terbit_tanpa_titik_isolasi(): void
    {
        $i = $this->izin();

        $this->terbitkan($i)->assertSessionHasErrors('alur');
        $this->assertSame('diajukan', $i->fresh()->status);
    }

    public function test_izin_listrik_tidak_terbit_sebelum_nol_energi_terverifikasi(): void
    {
        $i = $this->izin();
        $t = $this->titik($i);
        $this->post(route('izin.isolasi.pasang', $t), ['oleh' => 'Teknisi A'])->assertSessionHasNoErrors();

        $this->terbitkan($i)->assertSessionHasErrors('alur');

        $this->actingAs($this->pemohon)->post(route('izin.isolasi.verifikasi', $t), ['oleh' => 'Pengawas B'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->penerbit)->post(route('izin.terbitkan', $i))->assertSessionHasNoErrors();

        $this->assertSame('disetujui', $i->fresh()->status);
    }

    public function test_verifikasi_nol_energi_harus_orang_lain_dari_pemasang(): void
    {
        $i = $this->izin();
        $t = $this->titik($i);
        $this->post(route('izin.isolasi.pasang', $t), ['oleh' => 'Teknisi A']);

        $this->post(route('izin.isolasi.verifikasi', $t), ['oleh' => '  teknisi   a '])
            ->assertSessionHasErrors('isolasi');

        $this->assertNull($t->fresh()->diverifikasi_pada);
    }

    public function test_jenis_lain_menuntut_isolasi_bila_ditandai(): void
    {
        $i = $this->izin(['nomor' => 'IK-201', 'jenis' => 'ketinggian', 'perlu_isolasi' => true]);

        $this->terbitkan($i)->assertSessionHasErrors('alur');
    }

    /* ---------- pekerja dan penutupan ---------- */

    private function izinTerbit(): IzinKerja
    {
        $i = $this->izin();
        $t = $this->titik($i);
        $this->post(route('izin.isolasi.pasang', $t), ['oleh' => 'Teknisi A']);
        $this->post(route('izin.isolasi.verifikasi', $t), ['oleh' => 'Pengawas B']);
        $this->terbitkan($i)->assertSessionHasNoErrors();

        return $i->fresh();
    }

    public function test_orang_hanya_dapat_masuk_izin_yang_sedang_berlaku(): void
    {
        $i = $this->izin();

        $this->actingAs($this->pemohon)->post(route('izin.pekerja.masuk', $i), ['nama' => 'Andi', 'peran' => 'pelaksana'])
            ->assertSessionHasErrors('pekerja');

        $this->assertSame(0, IzinPekerja::count());
    }

    public function test_izin_tidak_dapat_ditutup_selama_orang_di_dalam_dan_gembok_terpasang(): void
    {
        $i = $this->izinTerbit();
        $t = IzinIsolasi::where('izin_kerja_id', $i->id)->firstOrFail();

        $this->actingAs($this->pemohon)->post(route('izin.pekerja.masuk', $i), ['nama' => 'Andi', 'peran' => 'pelaksana'])
            ->assertSessionHasNoErrors();
        $p = IzinPekerja::firstOrFail();

        // Orang di dalam: tidak dapat ditutup, gembok tidak dapat dilepas.
        $this->actingAs($this->penerbit)->post(route('izin.tutup', $i), ['catatan_penutupan' => 'Pekerjaan selesai.'])
            ->assertSessionHasErrors('alur');
        $this->post(route('izin.isolasi.lepas', $t), ['oleh' => 'Teknisi A'])->assertSessionHasErrors('isolasi');

        $this->post(route('izin.pekerja.keluar', $p))->assertSessionHasNoErrors();

        // Gembok masih terpasang: tetap tidak dapat ditutup.
        $this->post(route('izin.tutup', $i), ['catatan_penutupan' => 'Pekerjaan selesai.'])
            ->assertSessionHasErrors('alur');

        $this->post(route('izin.isolasi.lepas', $t), ['oleh' => 'Teknisi A'])->assertSessionHasNoErrors();
        $this->post(route('izin.tutup', $i), ['catatan_penutupan' => 'Pekerjaan selesai.'])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($i->fresh()->ditutup_pada);
    }

    public function test_orang_yang_sama_tidak_tercatat_masuk_dua_kali(): void
    {
        $i = $this->izinTerbit();

        $this->actingAs($this->pemohon)->post(route('izin.pekerja.masuk', $i), ['nama' => 'Andi', 'peran' => 'pelaksana']);
        $this->post(route('izin.pekerja.masuk', $i), ['nama' => 'andi', 'peran' => 'operator'])
            ->assertSessionHasErrors('pekerja');

        $this->assertSame(1, IzinPekerja::count());
    }

    /* ---------- ruang terbatas ---------- */

    public function test_ruang_terbatas_menuntut_petugas_jaga_dan_rencana_penyelamatan(): void
    {
        $i = $this->izin(['nomor' => 'IK-210', 'jenis' => 'ruang-terbatas']);
        \App\Models\IzinGas::create([
            'company_id' => $this->company->id, 'izin_kerja_id' => $i->id, 'waktu_uji' => '2026-08-15 09:45',
            'o2' => 20.9, 'lel' => 0, 'co' => 1, 'h2s' => 0,
        ]);

        $this->terbitkan($i)->assertSessionHasErrors('alur');

        // Ditarik kembali ke draf tidak tersedia lewat rute; isi lewat izin baru.
        $j = $this->izin([
            'nomor' => 'IK-211', 'jenis' => 'ruang-terbatas',
            'penjaga_siaga' => 'Budi', 'rencana_penyelamatan' => 'Tripod, winch, dan tim siaga di lubang masuk.',
        ]);
        \App\Models\IzinGas::create([
            'company_id' => $this->company->id, 'izin_kerja_id' => $j->id, 'waktu_uji' => '2026-08-15 09:45',
            'o2' => 20.9, 'lel' => 0, 'co' => 1, 'h2s' => 0,
        ]);
        $this->terbitkan($j)->assertSessionHasNoErrors();

        // Tidak ada yang masuk tanpa petugas jaga di pos.
        $this->actingAs($this->pemohon)->post(route('izin.pekerja.masuk', $j), ['nama' => 'Andi', 'peran' => 'entrant'])
            ->assertSessionHasErrors('pekerja');

        $this->post(route('izin.pekerja.masuk', $j), ['nama' => 'Budi', 'peran' => 'penjaga-siaga'])->assertSessionHasNoErrors();
        $this->post(route('izin.pekerja.masuk', $j), ['nama' => 'Andi', 'peran' => 'entrant'])->assertSessionHasNoErrors();

        // Petugas jaga tidak boleh meninggalkan pos selama orang masih di dalam.
        $jaga = IzinPekerja::where('nama', 'Budi')->firstOrFail();
        $this->post(route('izin.pekerja.keluar', $jaga))->assertSessionHasErrors('pekerja');

        $this->post(route('izin.pekerja.keluar', IzinPekerja::where('nama', 'Andi')->firstOrFail()))->assertSessionHasNoErrors();
        $this->post(route('izin.pekerja.keluar', $jaga))->assertSessionHasNoErrors();
    }

    /* ---------- penerbit berwenang ---------- */

    public function test_tanpa_penerbit_terdaftar_peninjau_biasa_dapat_menerbitkan(): void
    {
        $this->assertFalse(IzinPenerbit::modeKetat());

        $i = $this->izin(['nomor' => 'IK-220', 'jenis' => 'ketinggian']);
        $this->terbitkan($i)->assertSessionHasNoErrors();
    }

    public function test_mode_ketat_hanya_penerbit_terdaftar_yang_menerbitkan(): void
    {
        $lain = User::factory()->create(['company_id' => $this->company->id, 'lms_role' => 'ktt']);
        $this->actingAs($this->penerbit)->post(route('izin.penerbit.simpan'), [
            'user_id' => $lain->id, 'jenis' => ['ketinggian'], 'berlaku_sampai' => '2026-12-31',
        ])->assertSessionHasNoErrors();

        $i = $this->izin(['nomor' => 'IK-221', 'jenis' => 'ketinggian']);
        $this->terbitkan($i)->assertSessionHasErrors('alur');

        $this->actingAs($lain)->post(route('izin.terbitkan', $i))->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $i->fresh()->status);
    }

    public function test_wewenang_penerbit_dibatasi_jenis_dan_masa_berlaku(): void
    {
        IzinPenerbit::create([
            'company_id' => $this->company->id, 'user_id' => $this->penerbit->id,
            'jenis' => ['panas'], 'berlaku_sampai' => '2026-12-31', 'aktif' => true,
        ]);

        $i = $this->izin(['nomor' => 'IK-222', 'jenis' => 'ketinggian']);
        $this->terbitkan($i)->assertSessionHasErrors('alur');

        IzinPenerbit::query()->update(['jenis' => json_encode([]), 'berlaku_sampai' => '2026-08-01']);
        $this->actingAs($this->penerbit)->post(route('izin.terbitkan', $i))->assertSessionHasErrors('alur');

        IzinPenerbit::query()->update(['berlaku_sampai' => '2026-09-01']);
        $this->actingAs($this->penerbit)->post(route('izin.terbitkan', $i))->assertSessionHasNoErrors();
    }

    public function test_pengguna_biasa_tidak_dapat_menetapkan_penerbit(): void
    {
        $this->actingAs($this->pemohon)->post(route('izin.penerbit.simpan'), ['user_id' => $this->pemohon->id])
            ->assertForbidden();

        $this->assertSame(0, IzinPenerbit::count());
    }

    /* ---------- halaman ---------- */

    public function test_halaman_berkas_register_dan_penerbit_terbuka(): void
    {
        $i = $this->izinTerbit();

        $this->actingAs($this->pemohon)->get(route('izin.detail', $i))
            ->assertInertia(fn (Assert $p) => $p->component('Izin/Detail')
                ->where('izin.nomor', 'IK-200')->has('isolasi', 1));

        $this->get(route('izin.isolasi'))
            ->assertInertia(fn (Assert $p) => $p->component('Izin/Isolasi')->where('ringkas.terpasang', 1));

        $this->get(route('izin.penerbit'))
            ->assertInertia(fn (Assert $p) => $p->component('Izin/Penerbit')->where('modeKetat', false));
    }

    public function test_gembok_tertinggal_diperingatkan(): void
    {
        $i = $this->izinTerbit();

        Carbon::setTestNow(Carbon::parse('2026-08-15 19:00:00', Waktu::zona()));

        $this->actingAs($this->pemohon)->get(route('izin.index', ['dari' => '2026-08-01', 'sampai' => '2026-08-31']))
            ->assertInertia(fn (Assert $p) => $p->where('alerts', fn ($x) => collect($x)->contains(
                fn ($q) => $q['kode'] === 'gembok-tertinggal-'.$i->id && $q['level'] === 'tinggi'
            )));

        $this->get(route('izin.isolasi'))
            ->assertInertia(fn (Assert $p) => $p->where('ringkas.tertinggal', 1));
    }

    public function test_isolasi_perusahaan_lain_tidak_dapat_disentuh(): void
    {
        $i = $this->izinTerbit();
        $t = IzinIsolasi::firstOrFail();

        $lain = Company::create(['name' => 'Tambang Lain', 'doc_no_prefix' => 'TL']);
        $orang = User::factory()->create(['company_id' => $lain->id]);

        $this->actingAs($orang)->post(route('izin.isolasi.lepas', $t), ['oleh' => 'Penyusup'])->assertNotFound();
        $this->actingAs($orang)->get(route('izin.detail', $i))->assertNotFound();

        $this->assertNull($t->fresh()->dilepas_pada);
    }
}
