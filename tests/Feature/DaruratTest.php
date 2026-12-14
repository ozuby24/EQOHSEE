<?php

namespace Tests\Feature;

use App\Models\{Company, TindakLanjut, User};
use App\Models\Darurat\{Anggota, Cek, Kontak, Latihan, Sarana, Skenario, Temuan, Tim};
use App\Support\Darurat\{Katalog, Kesiapan};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Tanggap Darurat (Update 62).
 *
 * Yang paling dijaga: status sarana yang tampil adalah status efektif
 * (lewat jadwal dan kedaluwarsa dihitung tidak siap), butir cek yang
 * gagal menjadi tindak lanjut, penyusun tidak dapat menyetujui rencana
 * atau mengesahkan laporannya sendiri, evakuasi yang melebihi target
 * melahirkan temuan otomatis, dan data perusahaan lain tidak terlihat.
 */
class DaruratTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private User $penyusun;
    private User $atasan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = Company::create(['name' => 'Tambang Darurat']);
        $this->penyusun = User::factory()->create(['company_id' => $this->c->id]);
        $this->atasan   = User::factory()->create(['company_id' => $this->c->id]);
    }

    private function skenario(int $target = 5): Skenario
    {
        $this->actingAs($this->penyusun)->post(route('darurat.skenario.simpan'), [
            'nama' => 'Kebakaran workshop', 'jenis' => 'kebakaran', 'tingkat' => 2,
            'lokasi' => 'Workshop', 'target_evakuasi_menit' => $target, 'frekuensi_latihan_bulan' => 12, 'aktif' => true,
        ])->assertRedirect();

        return Skenario::query()->latest('id')->firstOrFail();
    }

    private function latihanDisetujui(Skenario $s): Latihan
    {
        $this->actingAs($this->penyusun)->post(route('darurat.latihan.simpan'), [
            'skenario_id' => $s->id, 'jenis' => 'penuh', 'rencana_tanggal' => now()->toDateString(),
        ])->assertRedirect();
        $l = Latihan::query()->latest('id')->firstOrFail();
        $this->actingAs($this->atasan)->post(route('darurat.latihan.setujui', $l->id))->assertRedirect();

        return $l->fresh();
    }

    public function test_halaman_utama_modul_terbuka(): void
    {
        $this->actingAs($this->penyusun);

        foreach (['darurat.index' => 'Darurat/Dasbor', 'darurat.skenario' => 'Darurat/Skenario', 'darurat.tim' => 'Darurat/Tim',
                  'darurat.sarana' => 'Darurat/Sarana', 'darurat.latihan' => 'Darurat/Latihan', 'darurat.kontak' => 'Darurat/Kontak',
                  'darurat.ert.cetak' => 'Print/DaruratErt', 'darurat.sarana.cetak' => 'Print/DaruratSarana'] as $rute => $komponen) {
            $this->get(route($rute))->assertOk()->assertInertia(fn (Assert $p) => $p->component($komponen));
        }
    }

    public function test_kode_berurut_per_perusahaan(): void
    {
        $a = $this->skenario();
        $b = $this->skenario();

        $this->assertSame('SKN-001', $a->kode);
        $this->assertSame('SKN-002', $b->kode);
        $this->assertSame($this->c->id, $a->company_id);
    }

    public function test_status_sarana_efektif(): void
    {
        $this->actingAs($this->penyusun)->post(route('darurat.sarana.simpan'), [
            'jenis' => 'apar', 'nama' => 'APAR 6 kg', 'jadwal_cek_hari' => 30,
        ])->assertRedirect();
        $s = Sarana::query()->firstOrFail();

        $this->assertSame('APAR-001', $s->kode);
        $this->assertSame(Sarana::TIDAK_SIAP, Kesiapan::sarana($s)['status'], 'Sarana yang belum pernah dicek tidak boleh dihitung siap.');

        $s->update(['cek_terakhir' => now()->subDays(5)->toDateString()]);
        $this->assertSame(Sarana::SIAP, Kesiapan::sarana($s->fresh())['status']);

        $s->update(['cek_terakhir' => now()->subDays(40)->toDateString()]);
        $this->assertSame(Sarana::TIDAK_SIAP, Kesiapan::sarana($s->fresh())['status'], 'Sarana yang lewat jadwal cek harus tidak siap.');

        $s->update(['cek_terakhir' => now()->toDateString(), 'kedaluwarsa' => now()->subDay()->toDateString()]);
        $this->assertSame(Sarana::TIDAK_SIAP, Kesiapan::sarana($s->fresh())['status'], 'Sarana yang kedaluwarsa harus tidak siap.');
    }

    public function test_butir_cek_yang_gagal_menjadi_tindak_lanjut(): void
    {
        $this->actingAs($this->penyusun)->post(route('darurat.sarana.simpan'), [
            'jenis' => 'apar', 'nama' => 'APAR 6 kg', 'jadwal_cek_hari' => 30,
        ]);
        $s = Sarana::query()->firstOrFail();
        $hasil = array_map(fn () => ['sesuai' => true, 'catatan' => null], Katalog::butir('apar'));
        $hasil[1] = ['sesuai' => false, 'catatan' => 'Segel putus'];

        $this->post(route('darurat.sarana.cek.simpan', $s->id), ['hasil' => $hasil])->assertRedirect(route('darurat.sarana'));

        $s->refresh();
        $this->assertSame(Sarana::PERLU_PERBAIKAN, $s->status);
        $this->assertSame(now()->toDateString(), $s->cek_terakhir->toDateString());
        $this->assertSame(1, Cek::query()->count());
        $this->assertSame(1, TindakLanjut::query()->where('modul', 'darurat')->count());
    }

    public function test_cek_menolak_jumlah_butir_yang_tidak_cocok(): void
    {
        $this->actingAs($this->penyusun)->post(route('darurat.sarana.simpan'), ['jenis' => 'apar', 'nama' => 'APAR', 'jadwal_cek_hari' => 30]);
        $s = Sarana::query()->firstOrFail();

        $this->post(route('darurat.sarana.cek.simpan', $s->id), ['hasil' => [['sesuai' => true]]])->assertSessionHasErrors('hasil');
        $this->assertSame(0, Cek::query()->count());
    }

    public function test_penyusun_tidak_dapat_menyetujui_rencananya_sendiri(): void
    {
        $s = $this->skenario();
        $this->actingAs($this->penyusun)->post(route('darurat.latihan.simpan'), [
            'skenario_id' => $s->id, 'jenis' => 'tabletop', 'rencana_tanggal' => now()->addWeek()->toDateString(),
        ]);
        $l = Latihan::query()->firstOrFail();

        $this->assertSame('LAT/'.now()->addWeek()->year.'/001', $l->kode);
        $this->post(route('darurat.latihan.setujui', $l->id))->assertForbidden();
        $this->post(route('darurat.latihan.waktu', ['latihan' => $l->id, 'titik' => 'alarm']))->assertStatus(409);

        $this->actingAs($this->atasan)->post(route('darurat.latihan.setujui', $l->id))->assertRedirect();
        $this->assertSame(Latihan::DISETUJUI, $l->fresh()->status);
    }

    public function test_evakuasi_lewat_target_melahirkan_temuan_otomatis(): void
    {
        $l = $this->latihanDisetujui($this->skenario(5));
        $mulai = now()->startOfMinute();

        $this->actingAs($this->penyusun)->patch(route('darurat.latihan.laporan.simpan', $l->id), [
            'alarm_pada' => $mulai->toDateTimeString(), 'kumpul_pada' => $mulai->copy()->addSeconds(400)->toDateTimeString(),
            'jumlah_peserta' => 20, 'jumlah_hadir' => 20,
        ])->assertRedirect();

        $l->refresh();
        $this->assertSame(Latihan::DILAKSANAKAN, $l->status);
        $temuan = Temuan::query()->where('latihan_id', $l->id)->where('otomatis', true)->first();
        $this->assertNotNull($temuan);
        $this->assertNotNull($temuan->tindak_lanjut_id);

        /* Cap waktu dibetulkan ke dalam target: temuan otomatis yang belum dikerjakan ikut hilang. */
        $this->patch(route('darurat.latihan.laporan.simpan', $l->id), [
            'alarm_pada' => $mulai->toDateTimeString(), 'kumpul_pada' => $mulai->copy()->addSeconds(200)->toDateTimeString(),
            'jumlah_peserta' => 20, 'jumlah_hadir' => 20,
        ]);
        $this->assertSame(0, Temuan::query()->where('latihan_id', $l->id)->where('otomatis', true)->count());
        $this->assertSame(0, TindakLanjut::query()->where('modul', 'darurat')->count());
    }

    public function test_alur_ajukan_dan_sahkan(): void
    {
        $l = $this->latihanDisetujui($this->skenario(10));

        $this->actingAs($this->penyusun)->post(route('darurat.latihan.waktu', ['latihan' => $l->id, 'titik' => 'alarm']))->assertRedirect();
        $this->assertSame(Latihan::DILAKSANAKAN, $l->fresh()->status);

        $this->post(route('darurat.latihan.ajukan', $l->id))->assertSessionHas('galat');
        $this->assertSame(Latihan::DILAKSANAKAN, $l->fresh()->status, 'Laporan tanpa waktu kumpul tidak boleh diajukan.');

        $this->post(route('darurat.latihan.waktu', ['latihan' => $l->id, 'titik' => 'kumpul']))->assertRedirect();
        $this->patch(route('darurat.latihan.laporan.simpan', $l->id), ['jumlah_hadir' => 12, 'jumlah_peserta' => 12])->assertRedirect();
        $this->post(route('darurat.latihan.ajukan', $l->id))->assertSessionHas('ok');
        $this->assertSame(Latihan::DIAJUKAN, $l->fresh()->status);

        $this->patch(route('darurat.latihan.laporan.simpan', $l->id), ['ringkasan' => 'ubah'])->assertStatus(423);
        $this->post(route('darurat.latihan.sahkan', $l->id))->assertForbidden();

        $this->actingAs($this->atasan)->post(route('darurat.latihan.sahkan', $l->id))->assertRedirect();
        $l->refresh();
        $this->assertSame(Latihan::DISAHKAN, $l->status);
        $this->assertSame($this->atasan->id, $l->disahkan_oleh);

        $this->get(route('darurat.latihan.cetak', $l->id))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Print/DaruratLatihan')->where('draf', false));
    }

    public function test_revisi_mengembalikan_ke_penyusun(): void
    {
        $l = $this->latihanDisetujui($this->skenario(10));
        $mulai = now()->startOfMinute();
        $this->actingAs($this->penyusun)->patch(route('darurat.latihan.laporan.simpan', $l->id), [
            'alarm_pada' => $mulai->toDateTimeString(), 'kumpul_pada' => $mulai->copy()->addMinutes(3)->toDateTimeString(), 'jumlah_hadir' => 5,
        ]);
        $this->post(route('darurat.latihan.ajukan', $l->id));

        $this->actingAs($this->atasan)->post(route('darurat.latihan.revisi', $l->id), ['catatan' => 'Lengkapi pengamat.'])->assertRedirect();
        $l->refresh();
        $this->assertSame(Latihan::DILAKSANAKAN, $l->status);
        $this->assertSame('Lengkapi pengamat.', $l->catatan_revisi);
    }

    public function test_temuan_manual_menjadi_tindak_lanjut(): void
    {
        $l = $this->latihanDisetujui($this->skenario(10));

        $this->actingAs($this->penyusun)->post(route('darurat.latihan.temuan', $l->id), [
            'uraian' => 'Alarm tidak terdengar di bay 3', 'tingkat' => 'tinggi',
        ])->assertRedirect();

        $t = Temuan::query()->firstOrFail();
        $this->assertFalse($t->otomatis);
        $this->assertSame('tinggi', $t->tindakLanjut->prioritas);
    }

    public function test_anggota_dari_data_manual_dan_sertifikat(): void
    {
        $this->actingAs($this->penyusun)->post(route('darurat.tim.simpan'), ['nama' => 'Regu Pemadam A', 'peran' => 'pemadam'])->assertRedirect();
        $tim = Tim::query()->firstOrFail();

        $this->post(route('darurat.anggota.simpan', $tim->id), ['nama' => '', 'pimpinan_regu' => false])->assertSessionHasErrors('nama');

        $this->post(route('darurat.anggota.simpan', $tim->id), [
            'nama' => 'Budi', 'sertifikat' => 'Damkar kelas D', 'berlaku_sampai' => now()->addYear()->toDateString(), 'pimpinan_regu' => true,
        ])->assertRedirect();
        $this->post(route('darurat.anggota.simpan', $tim->id), ['nama' => 'Andi', 'pimpinan_regu' => false])->assertRedirect();

        $this->assertSame(['anggota' => ['siap' => 1, 'total' => 2]], ['anggota' => Kesiapan::ringkas()['anggota']]);
        $this->assertTrue(Anggota::query()->where('nama', 'Budi')->firstOrFail()->pimpinan_regu);
    }

    public function test_data_perusahaan_lain_tidak_terlihat(): void
    {
        $lain = Company::create(['name' => 'Tambang Lain']);
        $orangLain = User::factory()->create(['company_id' => $lain->id]);
        $s = $this->skenario();
        $this->actingAs($this->penyusun)->post(route('darurat.kontak.simpan'), ['nama' => 'IGD', 'jenis' => 'rumah_sakit', 'telepon' => '119']);

        $this->actingAs($orangLain)->get(route('darurat.skenario'))
            ->assertInertia(fn (Assert $p) => $p->has('skenario', 0));
        $this->get(route('darurat.kontak'))->assertInertia(fn (Assert $p) => $p->has('kontak', 0));
        $this->put(route('darurat.skenario.ubah', $s->id), [
            'nama' => 'Ganti', 'jenis' => 'kebakaran', 'tingkat' => 1,
        ])->assertNotFound();
        $this->assertSame(1, Kontak::withoutGlobalScopes()->count());
    }
}
