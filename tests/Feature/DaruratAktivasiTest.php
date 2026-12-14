<?php

namespace Tests\Feature;

use App\Models\{Company, User};
use App\Models\Darurat\{Aktivasi, Jarak, Kontak, Korban, LogEcc, Pengerahan, Roster, Sarana, Tim, Zona};
use App\Models\Investigasi\{Insiden, InsidenOrang};
use App\Support\Darurat\{Katalog, Respon};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Tanggap Darurat tahap B (Update 65): aktivasi darurat dan ECC.
 *
 * Yang paling dijaga: nomor aktivasi berurut dan simulasi terpisah,
 * zona ditemukan dari kilometer, rekomendasi menyebut faskes terdekat
 * dengan menit tempuhnya, jam dispatch dan tiba pertama mengisi waktu
 * respon, perubahan status korban mengisi jamnya sekali saja, aktivasi
 * tidak dapat ditutup selama korban masih di lokasi, penutupan nyata
 * meneruskan insiden ke Investigasi sedangkan simulasi tidak, aktivasi
 * yang ditutup terkunci, dan data perusahaan lain tidak dapat dirujuk.
 */
class DaruratAktivasiTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private User $u;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = Company::create(['name' => 'Tambang ECC']);
        $this->u = User::factory()->create(['company_id' => $this->c->id]);
        $this->actingAs($this->u);
    }

    private function laporan(array $isi = []): array
    {
        return $isi + [
            'judul' => 'Unit terguling', 'jenis' => 'kecelakaan_unit', 'tingkat' => 2, 'lokasi' => 'Jalan angkut',
            'kanal' => 'radio', 'jumlah_korban' => 1, 'pelapor' => 'Pengawas Uji',
        ];
    }

    private function buka(array $isi = []): Aktivasi
    {
        $this->post(route('darurat.aktivasi.simpan'), $this->laporan($isi))->assertRedirect();

        return Aktivasi::query()->latest('id')->firstOrFail();
    }

    public function test_halaman_terbuka(): void
    {
        $a = $this->buka();

        $this->get(route('darurat.aktivasi'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Darurat/Aktivasi')->has('aktivasi', 1));
        $this->get(route('darurat.aktivasi.ecc', $a->id))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Darurat/Ecc')->where('aktivasi.nomor', $a->nomor)->has('log', 1));
        $this->get(route('darurat.aktivasi.cetak', $a->id))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Print/DaruratAktivasi'));
        $this->get(route('darurat.medis'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Darurat/Medis')->has('kondisi', count(Katalog::KONDISI_MEDIS)));
        $this->get(route('darurat.index'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Darurat/Dasbor')->has('aktivasi.terbuka', 1));
    }

    public function test_nomor_berurut_dan_simulasi_terpisah(): void
    {
        $tahun = now()->year;
        $this->assertSame("ERA/{$tahun}/001", $this->buka()->nomor);
        $this->assertSame("ERA/{$tahun}/002", $this->buka()->nomor);
        $sim = $this->buka(['simulasi' => true]);
        $this->assertSame("SIM/{$tahun}/001", $sim->nomor);
        $this->assertTrue($sim->simulasi);

        $this->assertSame(2, Respon::ringkas()['jumlah'], 'Simulasi tidak dihitung sebagai aktivasi nyata.');
    }

    public function test_zona_dari_kilometer_dan_rekomendasi_faskes(): void
    {
        $z = Zona::create(['company_id' => $this->c->id, 'kode' => 'Z2', 'nama' => 'Tengah', 'km_awal' => 15, 'km_akhir' => 30]);
        $jauh = Kontak::create(['company_id' => $this->c->id, 'nama' => 'RS Jauh', 'jenis' => 'rumah_sakit', 'telepon' => '1', 'rujukan' => 'berat']);
        $dekat = Kontak::create(['company_id' => $this->c->id, 'nama' => 'Klinik Dekat', 'jenis' => 'klinik', 'telepon' => '2', 'rujukan' => 'ringan']);
        Jarak::create(['company_id' => $this->c->id, 'zona_id' => $z->id, 'kontak_id' => $jauh->id, 'jarak_km' => 40]);
        Jarak::create(['company_id' => $this->c->id, 'zona_id' => $z->id, 'kontak_id' => $dekat->id, 'jarak_km' => 12]);

        $a = $this->buka(['km' => 22.5]);
        $this->assertSame($z->id, $a->zona_id);

        $r = Respon::rekomendasi($a, 80);
        $this->assertSame('Z2', $r['zona']['kode']);
        $this->assertSame(['Klinik Dekat', 'RS Jauh'], array_column($r['faskes'], 'nama'));
        $this->assertEquals(9.0, $r['faskes'][0]['menit']);
        $this->assertEquals(30.0, $r['faskes'][1]['menit']);
    }

    public function test_rekomendasi_menyaring_siaga_dan_sarana_menurut_zona(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00'));
        $z1 = Zona::create(['company_id' => $this->c->id, 'kode' => 'Z1', 'nama' => 'Hilir', 'km_awal' => 0, 'km_akhir' => 14]);
        $z2 = Zona::create(['company_id' => $this->c->id, 'kode' => 'Z2', 'nama' => 'Tengah', 'km_awal' => 15, 'km_akhir' => 30]);
        foreach ([['Jaga Z1', $z1->id], ['Jaga Z2', $z2->id], ['Jaga Semua', null]] as [$nama, $zid]) {
            Roster::create(['company_id' => $this->c->id, 'nama' => $nama, 'posisi' => 'anggota', 'shift' => 'siang',
                'mulai' => '2026-12-14', 'selesai' => '2026-12-20', 'zona_id' => $zid]);
        }
        Sarana::create(['company_id' => $this->c->id, 'kode' => 'AMB-1', 'jenis' => 'ambulans', 'nama' => 'Ambulans 1', 'zona_id' => $z1->id, 'jadwal_cek_hari' => 7]);
        Sarana::create(['company_id' => $this->c->id, 'kode' => 'AMB-2', 'jenis' => 'ambulans', 'nama' => 'Ambulans 2', 'zona_id' => $z2->id, 'jadwal_cek_hari' => 7]);

        $a = $this->buka(['km' => 20]);
        $r = Respon::rekomendasi($a);

        $this->assertEqualsCanonicalizing(['Jaga Z2', 'Jaga Semua'], array_column($r['siaga'], 'nama'));
        $this->assertSame(['AMB-2'], array_column($r['sarana'], 'kode'));
        $this->assertFalse($r['sarana'][0]['siap'], 'Sarana yang belum pernah dicek tidak ditawarkan sebagai siap.');
        Carbon::setTestNow();
    }

    public function test_pengerahan_mengisi_jam_dispatch_dan_respon(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 14:00:00'));
        $a = $this->buka();
        $tim = Tim::create(['company_id' => $this->c->id, 'nama' => 'Regu Rescue', 'peran' => 'rescue']);

        Carbon::setTestNow(Carbon::parse('2026-12-14 14:02:00'));
        $this->post(route('darurat.pengerahan.simpan', $a->id), ['jenis' => 'regu', 'tim_id' => $tim->id])->assertRedirect();
        $p = Pengerahan::query()->sole();
        $this->assertSame('Regu Rescue', $p->nama);

        Carbon::setTestNow(Carbon::parse('2026-12-14 14:11:30'));
        $this->post(route('darurat.pengerahan.waktu', [$p->id, 'tiba']))->assertRedirect();
        $this->post(route('darurat.pengerahan.waktu', [$p->id, 'tiba']))->assertSessionHasErrors('tiba');

        $a->refresh();
        $this->assertSame('14:02', $a->waktu_dispatch->format('H:i'));
        $this->assertSame(690, $a->detikRespon());
        $this->assertTrue(LogEcc::query()->where('aktivasi_id', $a->id)->where('isi', 'like', '%tiba di lokasi%')->exists());

        $this->post(route('darurat.pengerahan.simpan', $a->id), ['jenis' => 'luar'])->assertSessionHasErrors('nama');
        Carbon::setTestNow();
    }

    public function test_status_korban_mengisi_jam_sekali_dan_rujukan_wajib_faskes(): void
    {
        $rs = Kontak::create(['company_id' => $this->c->id, 'nama' => 'RS Uji', 'jenis' => 'rumah_sakit', 'telepon' => '1']);
        Carbon::setTestNow(Carbon::parse('2026-12-14 09:00'));
        $a = $this->buka();

        $this->post(route('darurat.korban.simpan', $a->id), ['nama' => 'Korban Uji', 'triase' => 'P1', 'kondisi' => [1, 1, 3]])->assertRedirect();
        $k = Korban::query()->sole();
        $this->assertSame([1, 3], $k->kondisi);
        $this->assertTrue(Respon::mendesak($k));

        $data = ['nama' => 'Korban Uji', 'triase' => 'P1', 'kondisi' => [1]];
        Carbon::setTestNow(Carbon::parse('2026-12-14 09:04'));
        $this->put(route('darurat.korban.ubah', $k->id), $data + ['status' => 'ditangani'])->assertRedirect();
        $this->put(route('darurat.korban.ubah', $k->id), $data + ['status' => 'dirujuk'])->assertSessionHasErrors('kontak_id');

        Carbon::setTestNow(Carbon::parse('2026-12-14 09:20'));
        $this->put(route('darurat.korban.ubah', $k->id), $data + ['status' => 'dirujuk', 'kontak_id' => $rs->id])->assertRedirect();
        $k->refresh();
        $this->assertSame('09:04', $k->ditangani->format('H:i'), 'Jam penanganan pertama tidak ditimpa.');
        $this->assertSame('09:20', $k->berangkat->format('H:i'));
        $this->assertSame(240, Respon::detikTangani($k, $a->fresh()));
        Carbon::setTestNow();
    }

    public function test_tidak_dapat_ditutup_selama_korban_di_lokasi(): void
    {
        $a = $this->buka();
        $this->post(route('darurat.korban.simpan', $a->id), ['nama' => 'Masih Di Sana', 'triase' => 'P3'])->assertRedirect();

        $this->post(route('darurat.aktivasi.tutup', $a->id), ['ringkasan' => 'Selesai'])->assertSessionHasErrors('ringkasan');
        $this->assertSame(Aktivasi::AKTIF, $a->fresh()->status);
    }

    public function test_penutupan_nyata_meneruskan_ke_investigasi(): void
    {
        $a = $this->buka(['judul' => 'Operator terjepit']);
        $this->post(route('darurat.korban.simpan', $a->id), ['nama' => 'Operator Uji', 'triase' => 'P2', 'kondisi' => [13], 'status' => 'pulang'])->assertRedirect();
        $this->post(route('darurat.pengerahan.simpan', $a->id), ['jenis' => 'luar', 'nama' => 'Damkar'])->assertRedirect();

        $this->post(route('darurat.aktivasi.tutup', $a->id), ['ringkasan' => 'Korban dievakuasi.', 'buat_insiden' => true])->assertRedirect();

        $a->refresh();
        $this->assertSame(Aktivasi::DITUTUP, $a->status);
        $this->assertNotNull($a->waktu_terkendali);
        $this->assertNotNull(Pengerahan::query()->sole()->kembali, 'Unit yang belum kembali ditandai kembali saat penutupan.');

        $i = Insiden::query()->findOrFail($a->insiden_id);
        $this->assertSame('Operator terjepit', $i->judul);
        $this->assertSame($this->c->id, $i->company_id);
        $this->assertSame('dilaporkan', $i->status);
        $this->assertStringContainsString($a->nomor, $i->kronologi);
        $orang = InsidenOrang::query()->where('insiden_id', $i->id)->sole();
        $this->assertSame('Operator Uji', $orang->nama);
        $this->assertStringContainsString('Tertimpa atau terjepit', $orang->rincian_cedera);

        $this->post(route('darurat.aktivasi.log', $a->id), ['jenis' => 'catatan', 'isi' => 'Terlambat'])->assertSessionHasErrors('status');
        $this->delete(route('darurat.aktivasi.hapus', $a->id))->assertForbidden();
    }

    public function test_simulasi_tidak_diteruskan_dan_dapat_dihapus(): void
    {
        $a = $this->buka(['simulasi' => true]);
        $this->post(route('darurat.aktivasi.tutup', $a->id), ['ringkasan' => 'Latihan selesai.', 'buat_insiden' => true])->assertRedirect();

        $this->assertNull($a->fresh()->insiden_id);
        $this->assertSame(0, Insiden::query()->count());

        $this->delete(route('darurat.aktivasi.hapus', $a->id))->assertRedirect(route('darurat.aktivasi'));
        $this->assertSame(0, Aktivasi::query()->count());
        $this->assertSame(0, LogEcc::query()->count());
    }

    public function test_eskalasi_tercatat_di_log(): void
    {
        $a = $this->buka(['tingkat' => 1]);
        $this->put(route('darurat.aktivasi.ubah', $a->id), $this->laporan(['tingkat' => 3]))->assertRedirect();

        $this->assertSame(3, $a->fresh()->tingkat);
        $this->assertTrue(LogEcc::query()->where('jenis', 'eskalasi')->where('isi', 'like', 'Eskalasi%')->exists());
    }

    public function test_naskah_radio_memuat_ethane(): void
    {
        $a = $this->buka(['km' => 27.5, 'bahaya' => 'Tumpahan solar', 'kebutuhan' => 'AED']);
        $n = Respon::naskah($a);

        $this->assertStringContainsString('KM 27.5', $n);
        $this->assertStringContainsString('H, bahaya: Tumpahan solar.', $n);
        $this->assertStringContainsString('N, korban: 1 orang.', $n);
        $this->assertStringContainsString('E, kebutuhan: AED.', $n);
    }

    public function test_rujukan_perusahaan_lain_tidak_terbaca(): void
    {
        $lain = Company::create(['name' => 'Tambang Lain']);
        $zLain = Zona::create(['company_id' => $lain->id, 'kode' => 'ZL', 'nama' => 'Lain', 'km_awal' => 0, 'km_akhir' => 5]);
        $tLain = Tim::create(['company_id' => $lain->id, 'nama' => 'Regu Lain', 'peran' => 'rescue']);
        $kLain = Kontak::create(['company_id' => $lain->id, 'nama' => 'RS Lain', 'jenis' => 'rumah_sakit', 'telepon' => '1']);

        $this->post(route('darurat.aktivasi.simpan'), $this->laporan(['zona_id' => $zLain->id]))->assertSessionHasErrors('zona_id');
        $a = $this->buka();
        $this->post(route('darurat.pengerahan.simpan', $a->id), ['jenis' => 'regu', 'tim_id' => $tLain->id])->assertSessionHasErrors('tim_id');
        $this->post(route('darurat.korban.simpan', $a->id), ['nama' => 'X', 'triase' => 'P4', 'kontak_id' => $kLain->id])->assertSessionHasErrors('kontak_id');

        $aLain = Aktivasi::create(['company_id' => $lain->id, 'nomor' => 'ERA/2026/001', 'judul' => 'Lain', 'jenis' => 'medis', 'lokasi' => 'Lain', 'waktu_lapor' => now()]);
        $this->get(route('darurat.aktivasi.ecc', $aLain->id))->assertNotFound();
    }
}
