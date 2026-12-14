<?php

namespace Tests\Feature;

use App\Models\{Company, IzinAudit, IzinGas, IzinJeda, IzinKerja, IzinPekerja, IzinPerpanjangan, IzinSerahTerima, TindakLanjut, User};
use App\Support\Izin;
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Izin Kerja tahap B (Update 68): penghentian dan kelanjutan,
 * perpanjangan, serah terima shift, dan audit lapangan.
 */
class IzinLanjutTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;
    private User $pemohon;
    private User $penerbit;
    private User $penerbit2;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-08-15 10:00:00', Waktu::zona()));

        $this->company = Company::create(['name' => 'Tambang Uji', 'doc_no_prefix' => 'TU']);
        $this->pemohon = User::factory()->create(['company_id' => $this->company->id]);
        $this->penerbit = User::factory()->create(['company_id' => $this->company->id, 'lms_role' => 'ktt']);
        $this->penerbit2 = User::factory()->create(['company_id' => $this->company->id, 'lms_role' => 'ktt']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function izinTerbit(array $ganti = []): IzinKerja
    {
        $this->actingAs($this->pemohon)->post(route('izin.simpan'), array_merge([
            'nomor' => 'IK-300', 'jenis' => 'ketinggian', 'lokasi' => 'Workshop B',
            'uraian' => 'Ganti atap', 'mulai' => '2026-08-15 08:00', 'selesai' => '2026-08-15 17:00',
        ], $ganti))->assertSessionHasNoErrors();

        $i = IzinKerja::where('nomor', $ganti['nomor'] ?? 'IK-300')->firstOrFail();

        if (Izin::perluUjiGas($i->jenis)) $this->gas($i, '2026-08-15 09:50');

        $this->post(route('izin.ajukan', $i));
        $this->actingAs($this->penerbit)->post(route('izin.terbitkan', $i))->assertSessionHasNoErrors();

        return $i->fresh();
    }

    private function gas(IzinKerja $i, string $waktu): void
    {
        IzinGas::create([
            'company_id' => $this->company->id, 'izin_kerja_id' => $i->id, 'waktu_uji' => $waktu,
            'o2' => 20.9, 'lel' => 0, 'co' => 1, 'h2s' => 0,
        ]);
    }

    /* ---------- penghentian ---------- */

    public function test_siapa_pun_dapat_menghentikan_dan_orang_dikeluarkan(): void
    {
        $i = $this->izinTerbit();
        $this->actingAs($this->pemohon)->post(route('izin.pekerja.masuk', $i), ['nama' => 'Andi', 'peran' => 'pelaksana']);

        $this->post(route('izin.hentikan', $i), ['alasan' => 'cuaca', 'keterangan' => 'Petir'])->assertSessionHasNoErrors();

        $i = $i->fresh();
        $this->assertTrue($i->ditangguhkan());
        $this->assertFalse($i->sedangBerlaku());
        $this->assertSame(0, IzinPekerja::whereNull('keluar_pada')->count());
        $this->assertSame(1, IzinJeda::firstOrFail()->orang_dikeluarkan);

        // Selama dihentikan, tidak ada yang dapat masuk.
        $this->post(route('izin.pekerja.masuk', $i), ['nama' => 'Budi', 'peran' => 'pelaksana'])
            ->assertSessionHasErrors('pekerja');
    }

    public function test_hanya_penerbit_yang_dapat_melanjutkan(): void
    {
        $i = $this->izinTerbit();
        $this->actingAs($this->pemohon)->post(route('izin.hentikan', $i), ['alasan' => 'perubahan-kondisi']);
        $j = IzinJeda::firstOrFail();

        $this->post(route('izin.lanjutkan', $j), ['catatan_lanjut' => 'Sudah aman kembali.'])->assertSessionHasErrors('jeda');
        $this->assertTrue($j->fresh()->berjalan());

        $this->actingAs($this->penerbit)->post(route('izin.lanjutkan', $j), ['catatan_lanjut' => 'Sudah aman kembali.'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($i->fresh()->sedangBerlaku());
    }

    public function test_izin_gas_dilanjutkan_hanya_dengan_uji_gas_sesudah_penghentian(): void
    {
        $i = $this->izinTerbit(['nomor' => 'IK-301', 'jenis' => 'panas']);
        $this->actingAs($this->pemohon)->post(route('izin.hentikan', $i), ['alasan' => 'alarm-gas']);
        $j = IzinJeda::firstOrFail();

        $this->actingAs($this->penerbit)->post(route('izin.lanjutkan', $j), ['catatan_lanjut' => 'Ventilasi berjalan lagi.'])
            ->assertSessionHasErrors('jeda');

        Carbon::setTestNow(Carbon::parse('2026-08-15 10:20:00', Waktu::zona()));
        $this->gas($i, '2026-08-15 10:15');

        $this->post(route('izin.lanjutkan', $j), ['catatan_lanjut' => 'Ventilasi berjalan lagi.'])->assertSessionHasNoErrors();
    }

    /* ---------- perpanjangan ---------- */

    public function test_perpanjangan_disetujui_penerbit_lain_menggeser_jam_selesai(): void
    {
        $i = $this->izinTerbit();

        $this->actingAs($this->penerbit)->post(route('izin.perpanjangan.ajukan', $i), [
            'selesai_baru' => '2026-08-15 20:00', 'alasan' => 'Hujan menunda pekerjaan.',
        ])->assertSessionHasNoErrors();
        $x = IzinPerpanjangan::firstOrFail();

        // Pengaju tidak dapat menyetujui permohonannya sendiri.
        $this->post(route('izin.perpanjangan.tinjau', $x), ['keputusan' => 'setuju'])->assertSessionHasErrors('perpanjangan');

        $this->actingAs($this->penerbit2)->post(route('izin.perpanjangan.tinjau', $x), ['keputusan' => 'setuju'])
            ->assertSessionHasNoErrors();

        $i = $i->fresh();
        $this->assertSame('2026-08-15 20:00', $i->selesai->format('Y-m-d H:i'));
        $this->assertSame('2026-08-15 17:00', $x->fresh()->selesai_lama->format('Y-m-d H:i'));
    }

    public function test_perpanjangan_dibatasi_jam_dan_jumlah(): void
    {
        $i = $this->izinTerbit();

        $this->actingAs($this->pemohon)->post(route('izin.perpanjangan.ajukan', $i), [
            'selesai_baru' => '2026-08-16 07:00', 'alasan' => 'Terlalu panjang.',
        ])->assertSessionHasErrors('selesai_baru');

        foreach (['2026-08-15 19:00', '2026-08-15 21:00'] as $jam) {
            $this->actingAs($this->pemohon)->post(route('izin.perpanjangan.ajukan', $i->fresh()), [
                'selesai_baru' => $jam, 'alasan' => 'Pekerjaan belum selesai.',
            ])->assertSessionHasNoErrors();
            $this->actingAs($this->penerbit)->post(route('izin.perpanjangan.tinjau', IzinPerpanjangan::latest('id')->first()), ['keputusan' => 'setuju'])
                ->assertSessionHasNoErrors();
        }

        $this->actingAs($this->pemohon)->post(route('izin.perpanjangan.ajukan', $i->fresh()), [
            'selesai_baru' => '2026-08-15 22:00', 'alasan' => 'Sekali lagi.',
        ])->assertSessionHasErrors('perpanjangan');
    }

    /* ---------- serah terima ---------- */

    public function test_serah_terima_mengganti_pengawas_dan_menuntut_pemeriksaan_isolasi(): void
    {
        $i = $this->izinTerbit();

        $this->actingAs($this->pemohon)->post(route('izin.serah-terima', $i), [
            'dari_pengawas' => 'Budi', 'ke_pengawas' => 'budi', 'keadaan_pekerjaan' => 'Separuh atap terpasang.',
        ])->assertSessionHasErrors('serah');

        $this->post(route('izin.serah-terima', $i), [
            'dari_pengawas' => 'Budi', 'ke_pengawas' => 'Citra', 'keadaan_pekerjaan' => 'Separuh atap terpasang.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Citra', $i->fresh()->pengawas_lapangan);
        $this->assertSame(1, IzinSerahTerima::count());
    }

    /* ---------- audit lapangan ---------- */

    public function test_audit_di_bawah_ambang_membuat_tindak_lanjut_dan_dapat_menghentikan(): void
    {
        $i = $this->izinTerbit();
        $jawaban = array_fill_keys(array_keys(Izin::BUTIR_AUDIT), 'ya');
        $jawaban['orang-tercatat'] = 'tidak';
        $jawaban['barikade'] = 'tidak';
        $jawaban['apd-sesuai'] = 'tidak';
        $jawaban['gas-segar'] = 'na';

        $this->actingAs($this->pemohon)->post(route('izin.audit.simpan', $i), [
            'auditor' => 'Dewi', 'jawaban' => $jawaban, 'temuan' => 'Barikade roboh.', 'hentikan' => true,
        ])->assertSessionHasNoErrors();

        $a = IzinAudit::firstOrFail();
        $this->assertSame(67, $a->skor);
        $this->assertTrue($i->fresh()->ditangguhkan());
        $this->assertSame(1, TindakLanjut::where('kode_pemicu', 'audit-izin-'.$a->id)->count());

        $this->get(route('izin.audit'))
            ->assertInertia(fn (Assert $p) => $p->component('Izin/Audit')
                ->where('ringkas.jumlah', 1)->where('ringkas.hentikan', 1));
    }

    public function test_audit_menuntut_semua_butir_dijawab(): void
    {
        $i = $this->izinTerbit();

        $this->actingAs($this->pemohon)->post(route('izin.audit.simpan', $i), [
            'auditor' => 'Dewi', 'jawaban' => ['izin-terpasang' => 'ya'],
        ])->assertSessionHasErrors();

        $this->assertSame(0, IzinAudit::count());
    }

    public function test_berkas_izin_memuat_bagian_tahap_b(): void
    {
        $i = $this->izinTerbit();

        $this->actingAs($this->pemohon)->get(route('izin.detail', $i))
            ->assertInertia(fn (Assert $p) => $p->component('Izin/Detail')
                ->has('jeda')->has('perpanjangan')->has('serahTerima')->has('audit')
                ->where('bolehLanjut', false));
    }
}
