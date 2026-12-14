<?php

namespace Tests\Feature;

use App\Models\{Company, User};
use App\Models\Darurat\{Anggota, Bab, Kompetensi, Papan, Sesi, Soal, Tim, Ujian};
use App\Support\Darurat\BankSoal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Tanggap Darurat tahap C (Update 66): bank soal, ujian ERT, papan siaga.
 *
 * Yang paling dijaga: impor CSV membuat bab dan soal lalu memperbarui
 * soal yang sama saat diimpor ulang, baris tak lengkap dilewati, kunci
 * jawaban tidak terkirim sebelum sesi dikumpulkan, nilai dan kelulusan
 * mengikuti ambang paket, kelulusan menerbitkan kompetensi anggota,
 * paket yang sudah dikerjakan tidak dapat dihapus, papan publik hanya
 * terbuka dengan token aktif dan tidak membocorkan data perusahaan
 * lain, dan dasbor memuat tren dua belas bulan.
 */
class DaruratUjianTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private User $u;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = Company::create(['name' => 'Tambang Ujian']);
        $this->u = User::factory()->create(['company_id' => $this->c->id]);
        $this->actingAs($this->u);
    }

    private function csv(array $baris): UploadedFile
    {
        $isi = implode(',', BankSoal::KOLOM)."\n";
        foreach ($baris as $b) {
            $isi .= implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $b))."\n";
        }

        return UploadedFile::fake()->createWithContent('soal.csv', $isi);
    }

    private function isiBank(int $jumlah = 6, string $kode = 'A'): void
    {
        $baris = [];
        for ($i = 1; $i <= $jumlah; $i++) {
            $baris[] = [$kode, 'Bab '.$kode, $i, 'Pertanyaan '.$i, '', 'Satu', 'Dua', 'Tiga', 'Empat', 'b', ''];
        }
        $this->post(route('darurat.bank.impor'), ['berkas' => $this->csv($baris)])->assertRedirect();
    }

    private function paket(array $isi = []): Ujian
    {
        $this->post(route('darurat.ujian.simpan'), $isi + ['judul' => 'Uji dasar', 'jumlah_soal' => 4, 'ambang_lulus' => 75, 'durasi_menit' => 10])
            ->assertRedirect()->assertSessionHasNoErrors();

        return Ujian::query()->latest('id')->firstOrFail();
    }

    public function test_halaman_terbuka(): void
    {
        $this->isiBank();
        $this->paket();
        $this->post(route('darurat.papan.simpan'), ['nama' => 'Pos uji'])->assertRedirect();

        $this->get(route('darurat.bank'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Darurat/BankSoal')->has('bab', 1)->has('soal', 6));
        $this->get(route('darurat.ujian'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Darurat/Ujian')->has('ujian', 1));
        $this->get(route('darurat.papan'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Darurat/Papan')->has('papan', 1));
        $this->get(route('darurat.bank.contoh'))->assertOk();
        $this->get(route('darurat.index'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Darurat/Dasbor')->has('tren.label', 12)->where('tren.ujian.soal', 6));
    }

    public function test_impor_ulang_memperbarui_dan_baris_tak_lengkap_dilewati(): void
    {
        $this->isiBank(3);
        $this->assertSame(3, Soal::query()->count());
        $this->assertSame(1, Bab::query()->count());

        $this->post(route('darurat.bank.impor'), ['berkas' => $this->csv([
            ['A', 'Bab A', 1, 'Pertanyaan satu diperbaiki', '', 'Satu', 'Dua', 'Tiga', 'Empat', 'c', ''],
            ['A', 'Bab A', 4, 'Tanpa pilihan d', '', 'Satu', 'Dua', 'Tiga', '', 'a', ''],
            ['A', 'Bab A', 5, 'Kunci tidak sah', '', 'Satu', 'Dua', 'Tiga', 'Empat', 'e', ''],
        ])])->assertRedirect();

        $this->assertSame(3, Soal::query()->count());
        $s = Soal::query()->where('nomor', 1)->firstOrFail();
        $this->assertSame('Pertanyaan satu diperbaiki', $s->pertanyaan);
        $this->assertSame('c', $s->jawaban);
    }

    public function test_kunci_disembunyikan_sampai_dikumpulkan_dan_nilai_mengikuti_ambang(): void
    {
        $this->isiBank();
        $u = $this->paket();

        $this->post(route('darurat.ujian.mulai', $u->id), ['nama' => 'Peserta Uji'])->assertRedirect();
        $s = Sesi::query()->latest('id')->firstOrFail();
        $this->assertCount(4, $s->soal);

        $this->get(route('darurat.sesi', $s->id))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Darurat/UjianSesi')->has('soal', 4)->where('soal.0.kunci', null)->where('sesi.selesai', false));

        // Tiga dari empat benar = 75, tepat di ambang.
        $jawaban = [];
        foreach ($s->soal as $i => $id) $jawaban[$id] = $i < 3 ? 'b' : 'a';
        $this->post(route('darurat.sesi.kumpul', $s->id), ['jawaban' => $jawaban])->assertRedirect();

        $s->refresh();
        $this->assertSame(3, $s->benar);
        $this->assertEquals(75.0, $s->skor);
        $this->assertTrue($s->lulus);
        $this->get(route('darurat.sesi', $s->id))
            ->assertInertia(fn (Assert $p) => $p->where('soal.0.kunci', 'b')->where('sesi.selesai', true));

        // Tidak dapat dikumpulkan dua kali.
        $this->post(route('darurat.sesi.kumpul', $s->id), ['jawaban' => []])->assertSessionHasErrors('jawaban');
    }

    public function test_lulus_menerbitkan_kompetensi_anggota(): void
    {
        $this->isiBank();
        $u = $this->paket(['kompetensi' => 'first_aid', 'masa_berlaku_bulan' => 24]);
        $tim = Tim::create(['company_id' => $this->c->id, 'nama' => 'Regu', 'peran' => 'rescue']);
        $a = Anggota::create(['company_id' => $this->c->id, 'tim_id' => $tim->id, 'nama' => 'Anggota Uji']);

        $this->post(route('darurat.ujian.mulai', $u->id), ['anggota_id' => $a->id])->assertRedirect();
        $s = Sesi::query()->latest('id')->firstOrFail();
        $this->post(route('darurat.sesi.kumpul', $s->id), ['jawaban' => array_fill_keys($s->soal, 'b')]);

        $k = Kompetensi::query()->where('anggota_id', $a->id)->firstOrFail();
        $this->assertSame('first_aid', $k->kompetensi);
        $this->assertSame($k->id, $s->fresh()->kompetensi_id);
        $this->assertNotNull($k->berlaku_sampai);
    }

    public function test_paket_yang_dikerjakan_tidak_dapat_dihapus_dan_soal_kurang_ditolak(): void
    {
        $this->isiBank(3);
        $this->post(route('darurat.ujian.simpan'), ['judul' => 'Terlalu banyak', 'jumlah_soal' => 10, 'ambang_lulus' => 70])
            ->assertSessionHasErrors('jumlah_soal');

        $u = $this->paket(['jumlah_soal' => 3]);
        $this->post(route('darurat.ujian.mulai', $u->id), ['nama' => 'Peserta'])->assertRedirect();
        $this->delete(route('darurat.ujian.hapus', $u->id))->assertStatus(409);
        $this->assertNotNull($u->fresh());
    }

    public function test_papan_publik_memakai_token_aktif_dan_hanya_data_perusahaannya(): void
    {
        $this->isiBank(4);
        Soal::query()->update(['publik' => true]);
        $this->post(route('darurat.papan.simpan'), ['nama' => 'Pos uji'])->assertRedirect();
        $p = Papan::query()->firstOrFail();

        $lain = Company::create(['name' => 'Perusahaan Lain']);
        $bLain = Bab::create(['company_id' => $lain->id, 'kode' => 'X', 'nama' => 'Lain']);
        Soal::create(['company_id' => $lain->id, 'bab_id' => $bLain->id, 'pertanyaan' => 'Soal rahasia lain', 'opsi' => ['a' => '1', 'b' => '2', 'c' => '3', 'd' => '4'], 'jawaban' => 'a', 'aktif' => true, 'publik' => true]);

        auth()->logout();
        $this->get(route('darurat.siaga', $p->token))->assertOk()
            ->assertInertia(fn (Assert $q) => $q->component('Darurat/Siaga')->where('papan.nama', 'Pos uji')->has('kuis', 4))
            ->assertDontSee('Soal rahasia lain');
        $this->get(route('darurat.siaga', [$p->token, 'mode' => 'pajangan']))->assertInertia(fn (Assert $q) => $q->where('mode', 'pajangan'));

        $p->update(['aktif' => false]);
        $this->get(route('darurat.siaga', $p->token))->assertNotFound();
        $this->get('/siaga/'.str_repeat('a', 32))->assertNotFound();
    }

    public function test_data_perusahaan_lain_tidak_dapat_dibuka(): void
    {
        $lain = Company::create(['name' => 'Perusahaan Lain']);
        $b = Bab::create(['company_id' => $lain->id, 'kode' => 'X', 'nama' => 'Lain']);
        $q = Soal::create(['company_id' => $lain->id, 'bab_id' => $b->id, 'pertanyaan' => 'Lain', 'opsi' => ['a' => '1', 'b' => '2', 'c' => '3', 'd' => '4'], 'jawaban' => 'a', 'aktif' => true]);
        $u = Ujian::create(['company_id' => $lain->id, 'kode' => 'UJI/X/001', 'judul' => 'Lain', 'jumlah_soal' => 1, 'ambang_lulus' => 50, 'buka' => true]);

        $this->put(route('darurat.soal.ubah', $q->id), ['hanya' => 'aktif', 'nilai' => false])->assertNotFound();
        $this->delete(route('darurat.bab.hapus', $b->id))->assertNotFound();
        $this->post(route('darurat.ujian.mulai', $u->id), ['nama' => 'Penyusup'])->assertNotFound();
        $this->assertTrue($q->fresh()->aktif);
    }
}
