<?php

namespace Tests\Feature;

use App\Models\{Company, User};
use App\Models\Darurat\{Anggota, Jarak, Kompetensi, Kontak, Mitra, Pelatihan, Peserta, Posisi, Roster, Sarana, Tim, Zona};
use App\Support\Darurat\{Katalog, Kesiapan};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Tanggap Darurat tahap A (Update 64): organisasi ERT.
 *
 * Yang paling dijaga: struktur komando tidak dapat berputar dan tidak
 * putus saat satu jabatan dihapus, rentang kilometer zona tidak
 * bertumpuk, shift malam yang lewat tengah malam tetap membaca roster
 * kemarin, kesiapan anggota menyebut alasan yang kurang, peserta yang
 * lulus pelatihan mendapat kompetensi dan kehilangannya bila
 * kelulusannya dibatalkan, kalibrasi yang lewat membuat peralatan tidak
 * siap, dan data perusahaan lain tidak dapat dirujuk.
 */
class DaruratErtTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private User $u;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = Company::create(['name' => 'Tambang ERT']);
        $this->u = User::factory()->create(['company_id' => $this->c->id]);
        $this->actingAs($this->u);
    }

    private function tim(string $peran = 'rescue', array $wajib = []): Tim
    {
        return Tim::create(['company_id' => $this->c->id, 'nama' => 'Regu '.$peran, 'peran' => $peran, 'kompetensi_wajib' => $wajib]);
    }

    private function anggota(Tim $t, string $nama = 'Anggota Satu', array $isi = []): Anggota
    {
        return Anggota::create($isi + ['company_id' => $this->c->id, 'tim_id' => $t->id, 'nama' => $nama]);
    }

    public function test_halaman_organisasi_terbuka(): void
    {
        foreach (['darurat.struktur' => 'Darurat/Struktur', 'darurat.roster' => 'Darurat/Roster',
                  'darurat.zona' => 'Darurat/Zona', 'darurat.kompetensi' => 'Darurat/Kompetensi'] as $rute => $komponen) {
            $this->get(route($rute))->assertOk()->assertInertia(fn (Assert $p) => $p->component($komponen));
        }

        $this->get(route('darurat.index'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Darurat/Dasbor')->has('organisasi.kompetensi'));
        $this->get(route('darurat.sarana', ['kelompok' => 'peralatan']))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('f.kelompok', 'peralatan'));
    }

    public function test_kerangka_struktur_hanya_sekali(): void
    {
        $this->post(route('darurat.struktur.baku'))->assertRedirect();
        $this->assertSame(count(Katalog::STRUKTUR_BAKU), Posisi::query()->count());

        $erc = Posisi::query()->where('singkatan', 'ERC')->firstOrFail();
        $this->assertSame('DERMC', $erc->induk->singkatan);
        $this->assertNotEmpty($erc->tugas);

        $this->post(route('darurat.struktur.baku'))->assertStatus(409);
        $this->assertSame(count(Katalog::STRUKTUR_BAKU), Posisi::query()->count());
    }

    public function test_struktur_tidak_dapat_berputar(): void
    {
        $atas = Posisi::create(['company_id' => $this->c->id, 'lapis' => 'komando', 'jabatan' => 'ERMC']);
        $bawah = Posisi::create(['company_id' => $this->c->id, 'lapis' => 'koordinasi', 'jabatan' => 'ERC', 'induk_id' => $atas->id]);

        $this->put(route('darurat.posisi.ubah', $atas->id), ['lapis' => 'komando', 'jabatan' => 'ERMC', 'induk_id' => $bawah->id])
            ->assertSessionHasErrors('induk_id');
        $this->assertNull($atas->fresh()->induk_id);
    }

    public function test_hapus_jabatan_menaikkan_bawahannya(): void
    {
        $a = Posisi::create(['company_id' => $this->c->id, 'lapis' => 'komando', 'jabatan' => 'ERMC']);
        $b = Posisi::create(['company_id' => $this->c->id, 'lapis' => 'koordinasi', 'jabatan' => 'ERC', 'induk_id' => $a->id]);
        $c = Posisi::create(['company_id' => $this->c->id, 'lapis' => 'fungsi', 'jabatan' => 'Rescue', 'induk_id' => $b->id]);

        $this->delete(route('darurat.posisi.hapus', $b->id))->assertRedirect();

        $this->assertSame($a->id, $c->fresh()->induk_id);
    }

    public function test_zona_tidak_boleh_bertumpuk_dan_menunjuk_tepat_satu(): void
    {
        $isi = fn ($kode, $a, $b) => ['kode' => $kode, 'nama' => 'Zona '.$kode, 'km_awal' => $a, 'km_akhir' => $b, 'warna' => 'emerald'];

        $this->post(route('darurat.zona.simpan'), $isi('Z1', 0, 14))->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('darurat.zona.simpan'), $isi('Z2', 15, 30))->assertSessionHasNoErrors();
        $this->post(route('darurat.zona.simpan'), $isi('Z3', 28, 40))->assertSessionHasErrors('km_awal');
        $this->post(route('darurat.zona.simpan'), $isi('z1', 50, 60))->assertSessionHasErrors('kode');

        $this->assertSame('Z2', Kesiapan::zonaUntuk(22)->kode);
        $this->assertSame('Z1', Kesiapan::zonaUntuk(14)->kode);
        $this->assertNull(Kesiapan::zonaUntuk(45));
    }

    public function test_jarak_disimpan_dan_menit_dihitung(): void
    {
        $z = Zona::create(['company_id' => $this->c->id, 'kode' => 'Z1', 'nama' => 'Hilir', 'km_awal' => 0, 'km_akhir' => 10]);
        $rs = Kontak::create(['company_id' => $this->c->id, 'nama' => 'RS Rekaan', 'jenis' => 'rumah_sakit', 'telepon' => '1']);
        $polisi = Kontak::create(['company_id' => $this->c->id, 'nama' => 'Polsek', 'jenis' => 'polisi', 'telepon' => '110']);

        $this->post(route('darurat.jarak.simpan'), ['zona_id' => $z->id, 'kontak_id' => $rs->id, 'jarak_km' => 40])->assertRedirect();
        $this->post(route('darurat.jarak.simpan'), ['zona_id' => $z->id, 'kontak_id' => $rs->id, 'jarak_km' => 42])->assertRedirect();

        $j = Jarak::query()->sole();
        $this->assertSame(42.0, $j->jarak_km);
        $this->assertSame(31.5, $j->menit(80));

        /* Hanya faskes yang masuk matriks. */
        $this->post(route('darurat.jarak.simpan'), ['zona_id' => $z->id, 'kontak_id' => $polisi->id, 'jarak_km' => 5])->assertNotFound();

        $this->post(route('darurat.jarak.simpan'), ['zona_id' => $z->id, 'kontak_id' => $rs->id, 'jarak_km' => null])->assertRedirect();
        $this->assertSame(0, Jarak::query()->count());
    }

    public function test_shift_malam_lewat_tengah_malam_membaca_roster_kemarin(): void
    {
        Roster::create(['company_id' => $this->c->id, 'nama' => 'Jaga Malam', 'posisi' => 'leader', 'shift' => 'malam',
            'mulai' => '2026-12-07', 'selesai' => '2026-12-13']);
        Roster::create(['company_id' => $this->c->id, 'nama' => 'Jaga Siang', 'posisi' => 'leader', 'shift' => 'siang',
            'mulai' => '2026-12-14', 'selesai' => '2026-12-20']);

        /* 14 Des pukul 02.00: masih shift malam milik 13 Des. */
        $dini = Carbon::parse('2026-12-14 02:00:00');
        $this->assertSame('malam', Kesiapan::shiftKini($dini)['shift']);
        $this->assertSame(['Jaga Malam'], Kesiapan::siaga($dini)->pluck('nama')->all());

        $this->assertSame(['Jaga Siang'], Kesiapan::siaga(Carbon::parse('2026-12-14 09:00:00'))->pluck('nama')->all());
        $this->assertSame([], Kesiapan::siaga(Carbon::parse('2026-12-14 20:00:00'))->pluck('nama')->all());
    }

    public function test_salin_roster_tidak_menggandakan(): void
    {
        Roster::create(['company_id' => $this->c->id, 'nama' => 'Jaga A', 'posisi' => 'anggota', 'shift' => 'siang',
            'mulai' => '2026-12-07', 'selesai' => '2026-12-13']);

        $this->post(route('darurat.roster.salin'), ['dari' => '2026-12-07'])->assertRedirect();
        $this->post(route('darurat.roster.salin'), ['dari' => '2026-12-07'])->assertRedirect();

        $baru = Roster::query()->whereDate('mulai', '2026-12-14')->get();
        $this->assertCount(1, $baru);
        $this->assertSame('2026-12-20', $baru[0]->selesai->toDateString());
    }

    public function test_roster_mengambil_nama_dari_anggota(): void
    {
        $a = $this->anggota($this->tim(), 'Rescue Rekaan', ['telepon' => '0800']);

        $this->post(route('darurat.roster.simpan'), [
            'anggota_id' => $a->id, 'posisi' => 'leader', 'shift' => 'siang', 'mulai' => '2026-12-14', 'selesai' => '2026-12-20',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $r = Roster::query()->sole();
        $this->assertSame('Rescue Rekaan', $r->nama);
        $this->assertSame('0800', $r->telepon);

        $this->post(route('darurat.roster.simpan'), ['nama' => 'X', 'posisi' => 'leader', 'shift' => 'siang', 'mulai' => '2026-12-14', 'selesai' => '2026-12-10'])
            ->assertSessionHasErrors('selesai');
        $this->post(route('darurat.roster.simpan'), ['posisi' => 'leader', 'shift' => 'siang', 'mulai' => '2026-12-14', 'selesai' => '2026-12-20'])
            ->assertSessionHasErrors('nama');
    }

    public function test_kesiapan_anggota_menyebut_yang_kurang(): void
    {
        $kini = Carbon::parse('2026-12-14 10:00:00');
        $a = $this->anggota($this->tim('rescue', ['first_aid', 'scba']), 'Rescue Rekaan');

        $k = Kesiapan::anggota($a, ['first_aid', 'scba'], $kini);
        $this->assertSame('belum', $k['status']);
        $this->assertContains('MCU belum tercatat', $k['kurang']);
        $this->assertContains('Fit test belum tercatat', $k['kurang']);

        $a->update(['mcu_hasil' => 'fit', 'mcu_berlaku_sampai' => '2027-06-01', 'fit_test_hasil' => 'lulus']);
        Kompetensi::create(['company_id' => $this->c->id, 'anggota_id' => $a->id, 'kompetensi' => 'first_aid', 'berlaku_sampai' => '2027-12-01']);
        Kompetensi::create(['company_id' => $this->c->id, 'anggota_id' => $a->id, 'kompetensi' => 'scba', 'berlaku_sampai' => '2026-12-01']);

        $k = Kesiapan::anggota($a->fresh(), ['first_aid', 'scba'], $kini);
        $this->assertSame('belum', $k['status']);
        $this->assertSame([Katalog::KOMPETENSI['scba'].' kedaluwarsa'], $k['kurang']);

        Kompetensi::create(['company_id' => $this->c->id, 'anggota_id' => $a->id, 'kompetensi' => 'scba', 'berlaku_sampai' => '2026-12-30']);
        $k = Kesiapan::anggota($a->fresh(), ['first_aid', 'scba'], $kini);
        $this->assertSame('segera', $k['status']);

        $a->update(['mcu_hasil' => 'unfit_sementara']);
        $this->assertSame('belum', Kesiapan::anggota($a->fresh(), ['first_aid'], $kini)['status']);
    }

    public function test_lulus_pelatihan_memberi_kompetensi_dan_batal_mencabutnya(): void
    {
        $a = $this->anggota($this->tim());
        $b = $this->anggota($this->tim('pemadam'), 'Anggota Dua');

        $this->post(route('darurat.pelatihan.simpan'), [
            'judul' => 'Rope rescue dasar', 'kompetensi' => 'rope_rescue', 'tanggal' => '2026-11-01', 'masa_berlaku_bulan' => 24,
            'peserta' => [$a->id, $b->id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $p = Pelatihan::query()->sole();
        $this->assertSame('PLT/2026/001', $p->kode);
        $x = Peserta::query()->where('anggota_id', $a->id)->sole();
        $y = Peserta::query()->where('anggota_id', $b->id)->sole();

        $kirim = fn (bool $lulusA) => $this->post(route('darurat.pelatihan.hasil', $p->id), ['peserta' => [
            ['id' => $x->id, 'hadir' => true, 'lulus' => $lulusA, 'nilai' => 85],
            ['id' => $y->id, 'hadir' => false, 'lulus' => true, 'nilai' => null],
        ]]);

        $kirim(true)->assertRedirect();
        $k = Kompetensi::query()->sole();
        $this->assertSame($a->id, $k->anggota_id);
        $this->assertSame('2028-11-01', $k->berlaku_sampai->toDateString());
        $this->assertFalse($y->fresh()->lulus, 'Yang tidak hadir tidak dapat lulus.');

        /* Disimpan ulang tidak menggandakan. */
        $kirim(true)->assertRedirect();
        $this->assertSame(1, Kompetensi::query()->count());

        $kirim(false)->assertRedirect();
        $this->assertSame(0, Kompetensi::query()->count());
        $this->assertNull($x->fresh()->kompetensi_id);
    }

    public function test_regu_menyimpan_kompetensi_wajib(): void
    {
        $this->post(route('darurat.tim.simpan'), [
            'nama' => 'Regu Rescue', 'peran' => 'rescue', 'kompetensi_wajib' => ['first_aid', 'scba', 'scba'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['first_aid', 'scba'], Tim::query()->sole()->kompetensi_wajib);

        $this->post(route('darurat.tim.simpan'), ['nama' => 'X', 'peran' => 'rescue', 'kompetensi_wajib' => ['karangan']])
            ->assertSessionHasErrors('kompetensi_wajib.0');
    }

    public function test_kalibrasi_lewat_membuat_peralatan_tidak_siap(): void
    {
        $kini = Carbon::parse('2026-12-14');
        $s = Sarana::create(['company_id' => $this->c->id, 'kode' => 'GD-001', 'jenis' => 'gas_detector', 'nama' => 'Gas detector',
            'jadwal_cek_hari' => 7, 'cek_terakhir' => '2026-12-13', 'status' => Sarana::SIAP, 'kalibrasi_sampai' => '2026-12-10']);

        $k = Kesiapan::sarana($s, $kini);
        $this->assertSame(Sarana::TIDAK_SIAP, $k['status']);
        $this->assertStringContainsString('Kalibrasi', $k['alasan']);
        $this->assertSame('peralatan', Katalog::kelompok('gas_detector'));
        $this->assertSame('sarana', Katalog::kelompok('apar'));

        $s->update(['kalibrasi_sampai' => '2027-03-01']);
        $this->assertSame(Sarana::SIAP, Kesiapan::sarana($s->fresh(), $kini)['status']);
    }

    public function test_rujukan_perusahaan_lain_tidak_terbaca(): void
    {
        $lain = Company::create(['name' => 'Tambang Lain']);
        $zLain = Zona::create(['company_id' => $lain->id, 'kode' => 'ZL', 'nama' => 'Lain', 'km_awal' => 0, 'km_akhir' => 5]);
        $mLain = Mitra::create(['company_id' => $lain->id, 'nama' => 'Mitra Lain']);

        $this->post(route('darurat.roster.simpan'), [
            'nama' => 'Jaga', 'posisi' => 'anggota', 'shift' => 'siang', 'mulai' => '2026-12-14', 'selesai' => '2026-12-20',
            'zona_id' => $zLain->id, 'mitra_id' => $mLain->id,
        ])->assertRedirect();

        $r = Roster::query()->sole();
        $this->assertNull($r->zona_id);
        $this->assertNull($r->mitra_id);

        $this->get(route('darurat.zona'))->assertInertia(fn (Assert $p) => $p->has('zona', 0));
        $this->delete(route('darurat.zona.hapus', $zLain->id))->assertNotFound();
    }
}
