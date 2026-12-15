<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\LingkunganDokumen;
use App\Models\LingkunganJadwal;
use App\Models\LingkunganKomitmen;
use App\Models\LingkunganLaporan;
use App\Models\LingkunganPantau;
use App\Models\LingkunganParameter;
use App\Models\LingkunganRealisasi;
use App\Models\LingkunganTitik;
use App\Models\User;
use App\Support\Alur;
use App\Support\DataContoh;
use App\Support\LimbahB3;
use App\Support\PeringatanRkl;
use App\Support\RklRpl;
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * RKL-RPL (Update 83): slot jadwal pemantauan dan cakupannya, dokumen
 * dan matriks, titik dan jadwal, realisasi yang diperiksa terhadap hasil
 * uji, laporan semester (PP 22/2021 Pasal 49 dan 63) yang mengunci
 * realisasinya, peringatan, halaman dan cetakannya, serta data contohnya.
 */
class RklRplTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-08-20 09:00:00', Waktu::zona()));
        $this->c = Company::create(['name' => 'PT Uji RKL']);
        $this->admin = User::factory()->create(['company_id' => $this->c->id, 'is_admin' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /* ═══════════ bahan uji ═══════════ */

    private function pengguna(array $isi = []): User
    {
        return User::factory()->create($isi + ['company_id' => $this->c->id]);
    }

    private function dokumen(array $isi = []): LingkunganDokumen
    {
        return LingkunganDokumen::withoutGlobalScopes()->create($isi + [
            'company_id' => $this->c->id, 'jenis' => 'amdal', 'judul' => 'ANDAL dan RKL-RPL uji',
            'nomor_persetujuan' => 'SK-UJI/'.uniqid(), 'tanggal_persetujuan' => '2024-03-01', 'aktif' => true,
        ]);
    }

    private function komitmen(LingkunganDokumen $d, string $jenis, string $kode, array $isi = []): LingkunganKomitmen
    {
        return LingkunganKomitmen::withoutGlobalScopes()->create($isi + [
            'company_id' => $d->company_id, 'dokumen_id' => $d->id, 'jenis' => $jenis, 'kode' => $kode,
            'dampak' => 'Dampak '.$kode, 'uraian' => 'Bentuk pengelolaan '.$kode, 'aktif' => true,
        ]);
    }

    private function parameter(string $kode, string $media = 'air', ?float $maks = 200.0, array $isi = []): LingkunganParameter
    {
        return LingkunganParameter::withoutGlobalScopes()->create($isi + [
            'company_id' => $this->c->id, 'kode' => $kode, 'nama' => 'Parameter '.$kode, 'media' => $media,
            'satuan' => 'mg/L', 'batas_maks' => $maks, 'acuan' => 'Baku mutu uji', 'aktif' => true,
        ]);
    }

    private function titik(string $kode, string $media = 'air', ?LingkunganDokumen $d = null, array $isi = []): LingkunganTitik
    {
        return LingkunganTitik::withoutGlobalScopes()->create($isi + [
            'company_id' => $d?->company_id ?? $this->c->id, 'dokumen_id' => $d?->id, 'kode' => $kode,
            'nama' => 'Titik '.$kode, 'media' => $media, 'jenis' => 'ambien', 'aktif' => true,
        ]);
    }

    private function jadwal(LingkunganTitik $t, LingkunganParameter $p, string $frekuensi = 'bulanan', ?LingkunganKomitmen $k = null, string $mulai = '2026-01-01'): LingkunganJadwal
    {
        return LingkunganJadwal::withoutGlobalScopes()->create([
            'company_id' => $t->company_id, 'titik_id' => $t->id, 'parameter_id' => $p->id, 'komitmen_id' => $k?->id,
            'frekuensi' => $frekuensi, 'mulai' => $mulai, 'aktif' => true,
        ]);
    }

    private function uji(LingkunganTitik $t, LingkunganParameter $p, string $tanggal, float $nilai = 40.0, string $status = Alur::DISETUJUI): LingkunganPantau
    {
        $x = LingkunganPantau::withoutGlobalScopes()->create([
            'company_id' => $t->company_id, 'lingkungan_parameter_id' => $p->id, 'titik_id' => $t->id,
            'titik' => $t->label(), 'tanggal' => $tanggal, 'nilai' => $nilai,
        ]);
        $x->forceFill(['status' => $status])->save();

        return $x;
    }

    /* ═══════════ slot dan cakupan ═══════════ */

    public function test_slot_jadwal_per_frekuensi(): void
    {
        $this->assertSame(['awal' => '2026-05-01', 'akhir' => '2026-05-31'], RklRpl::slot('bulanan', '2026-05-17'));
        $this->assertSame(['awal' => '2026-02-01', 'akhir' => '2026-02-28'], RklRpl::slot('bulanan', '2026-02-10'));
        $this->assertSame(['awal' => '2026-04-01', 'akhir' => '2026-06-30'], RklRpl::slot('triwulan', '2026-05-17'));
        $this->assertSame(['awal' => '2026-07-01', 'akhir' => '2026-12-31'], RklRpl::slot('semester', '2026-08-20'));
        $this->assertSame(['awal' => '2026-01-01', 'akhir' => '2026-12-31'], RklRpl::slot('tahunan', '2026-08-20'));

        $this->assertCount(6, RklRpl::slotDalam('bulanan', '2026-01-01', '2026-06-30'));
        $this->assertCount(2, RklRpl::slotDalam('triwulan', '2026-01-01', '2026-06-30'));
        $this->assertSame([['awal' => '2026-01-01', 'akhir' => '2026-12-31']], RklRpl::slotDalam('tahunan', '2026-01-01', '2026-06-30'));

        $this->assertSame('Mei 2026', RklRpl::labelSlot('bulanan', '2026-05-01'));
        $this->assertSame('Triwulan II 2026', RklRpl::labelSlot('triwulan', '2026-04-01'));
        $this->assertSame('Semester II 2026', RklRpl::labelSlot('semester', '2026-07-01'));
        $this->assertSame('Tahun 2026', RklRpl::labelSlot('tahunan', '2026-01-01'));
        $this->assertSame('TW IV', RklRpl::labelPendek('triwulan', '2026-10-01'));

        // Semester yang belum dimulai jatuh ke semester berjalan.
        $hari = LimbahB3::hari(Waktu::kini());
        $this->assertSame([2026, 2], RklRpl::periode(2027, 1, $hari));
        $this->assertSame([2026, 1], RklRpl::periode('2026', '1', $hari));
        $this->assertSame([2025, 2], RklRpl::periode(2025, null, $hari));
        $this->assertCount(6, RklRpl::semesterOpsi($hari));
    }

    public function test_cakupan_dihitung_per_slot_dari_hasil_uji_yang_disetujui(): void
    {
        $tss = $this->parameter('TSS');
        $debu = $this->parameter('DEBU', 'udara', 230.0);
        $bising = $this->parameter('BISING', 'kebisingan', 55.0);
        $air = $this->titik('AP-01');
        $udara = $this->titik('UD-01', 'udara');
        $kb = $this->titik('KB-01', 'kebisingan');

        $j = $this->jadwal($air, $tss, 'bulanan', null, '2026-02-15');
        $this->uji($air, $tss, '2026-02-10');                        // sebelum tanggal mulai, tetapi di dalam slot Februari
        $this->uji($air, $tss, '2026-03-03');
        $this->uji($air, $tss, '2026-03-25');                        // dua contoh Maret tidak menggantikan April
        $this->uji($air, $tss, '2026-05-12', 60, Alur::DRAF);
        $this->uji($air, $tss, '2026-06-08', 60, Alur::DITOLAK);     // yang ditolak tidak dihitung sama sekali
        $this->uji($air, $tss, '2026-08-05');

        $tahunan = $this->jadwal($udara, $debu, 'tahunan');
        $this->uji($udara, $debu, '2026-03-10');
        $kosong = $this->jadwal($kb, $bising, 'tahunan');

        $semua = collect([$j, $tahunan, $kosong]);
        $s1 = RklRpl::cakupanSemester($semua, 2026, 1, '2026-08-20');
        $c = $s1[$j->id];
        $this->assertSame(['terpenuhi', 'terpenuhi', 'terlewat', 'menunggu', 'terlewat'], array_column($c['slot'], 'status'),
            'Januari tidak dihitung karena jadwalnya mulai 15 Februari.');
        $this->assertSame(['Feb', 'Mar', 'Apr', 'Mei', 'Jun'], array_column($c['slot'], 'pendek'));
        $this->assertSame(2, $c['slot'][1]['uji']);
        $this->assertSame(5, $c['wajib']);
        $this->assertSame(2, $c['terpenuhi']);
        $this->assertSame(40.0, $c['persen']);
        $this->assertFalse($c['lengkap']);

        $this->assertSame('terpenuhi', $s1[$tahunan->id]['slot'][0]['status']);
        $this->assertSame('luar', $s1[$kosong->id]['slot'][0]['status'], 'Jadwal tahunan tanpa contoh di semester I baru jatuh tempo di semester II.');
        $this->assertSame(0, $s1[$kosong->id]['jumlah']);
        $this->assertNull($s1[$kosong->id]['persen']);
        $this->assertTrue($s1[$kosong->id]['lengkap']);

        $g = RklRpl::gabung($s1->values());
        $this->assertSame(3, $g['jadwal']);
        $this->assertSame(6, $g['wajib']);
        $this->assertSame(3, $g['terpenuhi']);
        $this->assertSame(50.0, $g['persen']);
        $this->assertFalse($g['lengkap']);

        // Semester berjalan: Juli terlewat, Agustus sudah berisi, sisanya belum dimulai.
        $s2 = RklRpl::cakupanSemester($semua, 2026, 2, '2026-08-20');
        $this->assertSame(['terlewat', 'terpenuhi', 'belum', 'belum', 'belum', 'belum'], array_column($s2[$j->id]['slot'], 'status'));
        $this->assertSame(50.0, $s2[$j->id]['persen']);
        $this->assertSame('terpenuhi', $s2[$tahunan->id]['slot'][0]['status'], 'Contoh bulan Maret memenuhi slot tahunannya.');
        $this->assertSame('berjalan', $s2[$kosong->id]['slot'][0]['status']);
    }

    /* ═══════════ dokumen, matriks, titik, jadwal ═══════════ */

    public function test_dokumen_dan_matriks_rkl_rpl(): void
    {
        $isi = ['jenis' => 'amdal', 'judul' => 'ANDAL uji', 'nomor_persetujuan' => 'SK-UJI/001', 'tanggal_persetujuan' => '2024-05-02',
                'penerbit' => 'Instansi uji', 'penerima_laporan' => 'Instansi uji', 'aktif' => true];

        $this->actingAs($this->pengguna());
        $this->post(route('lingkungan.rkl.dokumen.simpan'), $isi)->assertForbidden();

        $this->actingAs($this->pengguna(['ohse_role' => 'ohse']));
        $this->post(route('lingkungan.rkl.dokumen.simpan'), ['tanggal_persetujuan' => '2026-09-01'] + $isi)->assertSessionHasErrors('tanggal_persetujuan');
        $r = $this->post(route('lingkungan.rkl.dokumen.simpan'), $isi)->assertSessionHasNoErrors();
        $d = LingkunganDokumen::withoutGlobalScopes()->sole();
        $r->assertRedirect(route('lingkungan.rkl', ['dokumen' => $d->id]));
        $this->assertSame($this->c->id, (int) $d->company_id);
        $this->assertSame('AMDAL SK-UJI/001', $d->label());
        $this->post(route('lingkungan.rkl.dokumen.simpan'), $isi)->assertSessionHasErrors('nomor_persetujuan');

        $this->put(route('lingkungan.rkl.dokumen.ubah', $d), ['judul' => 'ANDAL uji revisi'] + $isi)->assertSessionHasNoErrors();
        $this->assertSame('ANDAL uji revisi', $d->fresh()->judul);

        $baris = ['dokumen_id' => $d->id, 'jenis' => 'rpl', 'kode' => 'RPL-01', 'dampak' => 'Kualitas air sungai', 'uraian' => 'Contoh air setiap bulan'];
        $this->post(route('lingkungan.rkl.komitmen.simpan'), $baris)->assertSessionHasNoErrors();
        $this->post(route('lingkungan.rkl.komitmen.simpan'), $baris)->assertSessionHasErrors('kode');
        $k = LingkunganKomitmen::withoutGlobalScopes()->sole();
        $this->assertSame($this->c->id, (int) $k->company_id);

        // Baris RPL yang menjadi acuan jadwal tidak dapat diubah menjadi RKL.
        $this->jadwal($this->titik('AP-01', 'air', $d), $this->parameter('TSS'), 'bulanan', $k);
        $this->put(route('lingkungan.rkl.komitmen.ubah', $k), ['jenis' => 'rkl'] + $baris)->assertSessionHasErrors('jenis');
        $this->put(route('lingkungan.rkl.komitmen.ubah', $k), ['dampak' => 'Mutu air sungai'] + $baris)->assertSessionHasNoErrors();
        $this->assertSame('Mutu air sungai', $k->fresh()->dampak);

        // Dokumen perusahaan lain tidak terjangkau.
        $lain = Company::create(['name' => 'PT Lain']);
        $dLain = $this->dokumen(['company_id' => $lain->id]);
        $this->put(route('lingkungan.rkl.dokumen.ubah', $dLain), $isi)->assertNotFound();
        $this->post(route('lingkungan.rkl.komitmen.simpan'), ['dokumen_id' => $dLain->id, 'kode' => 'RKL-09'] + $baris)->assertSessionHasErrors('dokumen_id');
    }

    public function test_titik_jadwal_dan_hasil_uji_pada_titik(): void
    {
        $d = $this->dokumen();
        $tss = $this->parameter('TSS');
        $debu = $this->parameter('DEBU', 'udara', 230.0);
        $rkl = $this->komitmen($d, 'rkl', 'RKL-01');
        $rpl = $this->komitmen($d, 'rpl', 'RPL-01');

        // Hasil uji lama yang titiknya masih teks bebas.
        $lama = fn (string $teks, LingkunganParameter $p) => LingkunganPantau::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'lingkungan_parameter_id' => $p->id, 'titik' => $teks, 'tanggal' => '2026-05-10', 'nilai' => 40,
        ]);
        $a = $lama('AP-01', $tss);
        $b = $lama(' sungai hulu ', $tss);
        $c = $lama('AP-01 Sungai Hulu', $tss);
        $u = $lama('AP-01', $debu);
        $z = $lama('Outlet lain', $tss);

        $isiTitik = ['kode' => 'AP-01', 'nama' => 'Sungai hulu', 'media' => 'air', 'jenis' => 'ambien'];
        $this->actingAs($this->pengguna());
        $this->post(route('lingkungan.titik.simpan'), $isiTitik)->assertForbidden();

        $this->actingAs($this->pengguna(['lms_role' => 'ktt']));
        $this->post(route('lingkungan.titik.simpan'), ['lintang' => -1.5] + $isiTitik)->assertSessionHasErrors('bujur');
        $this->post(route('lingkungan.titik.simpan'), ['dokumen_id' => $d->id, 'lintang' => -1.5, 'bujur' => 116.25] + $isiTitik)
            ->assertSessionHasNoErrors();
        $t = LingkunganTitik::withoutGlobalScopes()->sole();
        $this->assertSame($d->id, (int) $t->dokumen_id);
        $this->assertSame('-1.500000, 116.250000', $t->koordinat());
        foreach ([$a, $b, $c] as $x) {
            $this->assertSame($t->id, (int) $x->fresh()->titik_id, "Hasil uji '{$x->titik}' ikut ditautkan.");
        }
        $this->assertNull($u->fresh()->titik_id, 'Parameter bermedia lain tidak ditautkan meski teks titiknya sama.');
        $this->assertNull($z->fresh()->titik_id);
        $this->post(route('lingkungan.titik.simpan'), ['nama' => 'Ganda'] + $isiTitik)->assertSessionHasErrors('kode');

        // Jadwal: medianya harus cocok dan hanya ditautkan ke baris RPL.
        $url = route('lingkungan.titik.jadwal.simpan', $t);
        $this->post($url, ['parameter_id' => $debu->id, 'frekuensi' => 'bulanan', 'mulai' => '2026-01-01'])->assertSessionHasErrors('parameter_id');
        $this->post($url, ['parameter_id' => $tss->id, 'frekuensi' => 'bulanan', 'mulai' => '2026-01-01', 'komitmen_id' => $rkl->id])->assertSessionHasErrors('komitmen_id');
        $this->post($url, ['parameter_id' => $tss->id, 'frekuensi' => 'bulanan', 'mulai' => '2026-01-01', 'komitmen_id' => $rpl->id])->assertSessionHasNoErrors();
        $this->post($url, ['parameter_id' => $tss->id, 'frekuensi' => 'triwulan', 'mulai' => '2026-01-01', 'komitmen_id' => $rpl->id])->assertSessionHasNoErrors();
        $j = LingkunganJadwal::withoutGlobalScopes()->sole();
        $this->assertSame('triwulan', $j->frekuensi, 'Titik dan parameter yang sama memperbarui jadwalnya, bukan menggandakan.');
        $this->assertSame($rpl->id, (int) $j->komitmen_id);

        $ubah = ['kode' => 'AP-01', 'nama' => 'Sungai hulu', 'media' => 'udara', 'jenis' => 'ambien'];
        $this->put(route('lingkungan.titik.ubah', $t), $ubah)->assertSessionHasErrors('media');
        $this->put(route('lingkungan.titik.ubah', $t), ['media' => 'air', 'lokasi' => 'Hulu jembatan'] + $ubah)->assertSessionHasNoErrors();
        $this->assertSame('Hulu jembatan', $t->fresh()->lokasi);

        // Hasil uji pada titik terdaftar: nama titik dan pemiliknya mengikuti titik.
        $isi = ['lingkungan_parameter_id' => $tss->id, 'titik_id' => $t->id, 'tanggal' => '2026-08-12', 'nilai' => 35];
        $this->post(route('lingkungan.pantau.simpan'), $isi)->assertSessionHasNoErrors();
        $x = LingkunganPantau::withoutGlobalScopes()->orderByDesc('id')->first();
        $this->assertSame($t->id, (int) $x->titik_id);
        $this->assertSame('AP-01 Sungai hulu', $x->titik);
        $this->assertSame($this->c->id, (int) $x->company_id);
        $this->post(route('lingkungan.pantau.simpan'), ['lingkungan_parameter_id' => $debu->id] + $isi)->assertSessionHasErrors('titik_id');
        $this->post(route('lingkungan.pantau.simpan'), ['titik_id' => null] + $isi)->assertSessionHasErrors('titik');
        $t->update(['aktif' => false]);
        $this->post(route('lingkungan.pantau.simpan'), $isi)->assertSessionHasErrors('titik_id');
    }

    /* ═══════════ realisasi dan laporan ═══════════ */

    public function test_realisasi_rpl_berjadwal_terlaksana_hanya_bila_seluruh_slotnya_terpenuhi(): void
    {
        $d = $this->dokumen();
        $rkl = $this->komitmen($d, 'rkl', 'RKL-01');
        $rpl = $this->komitmen($d, 'rpl', 'RPL-01');
        $tss = $this->parameter('TSS');
        $t = $this->titik('AP-01', 'air', $d);
        $this->jadwal($t, $tss, 'bulanan', $rpl);
        foreach (['01', '02', '03', '04', '05'] as $bln) $this->uji($t, $tss, "2026-{$bln}-10");
        $juni = $this->uji($t, $tss, '2026-06-10', 50, Alur::DIAJUKAN);

        $url = route('lingkungan.rkl.realisasi.simpan', $rpl);
        $isi = ['tahun' => 2026, 'semester' => 1, 'status' => 'terlaksana', 'uraian' => 'Contoh air diambil setiap bulan.'];

        $this->actingAs($this->pengguna());
        $this->post($url, $isi)->assertForbidden();

        $this->actingAs($this->pengguna(['ohse_role' => 'ohse']));
        $this->post($url, $isi)->assertSessionHasErrors('status');
        $this->assertStringContainsString('5 dari 6 slot', session('errors')->first('status'));
        $this->post($url, ['status' => 'sebagian'] + $isi)->assertSessionHasErrors('kendala');
        $this->post($url, ['status' => 'sebagian', 'kendala' => 'Hasil Juni belum ditinjau.'] + $isi)->assertSessionHasNoErrors();

        $juni->forceFill(['status' => Alur::DISETUJUI])->save();
        $this->post($url, $isi)->assertSessionHasNoErrors();
        $r = LingkunganRealisasi::withoutGlobalScopes()->sole();
        $this->assertSame('terlaksana', $r->status, 'Realisasi semester yang sama diperbarui.');
        $this->assertTrue($r->cakupan['lengkap']);
        $this->assertEquals(100, $r->cakupan['persen']);
        $this->assertNull($r->bukti, 'Bukti baris RPL berjadwal adalah hasil ujinya sendiri.');
        $this->assertSame($this->c->id, (int) $r->company_id);

        // Baris RKL: klaim terlaksana perlu bukti.
        $urlRkl = route('lingkungan.rkl.realisasi.simpan', $rkl);
        $this->post($urlRkl, $isi)->assertSessionHasErrors('bukti');
        $this->post($urlRkl, ['bukti' => 'Logbook pengapuran'] + $isi)->assertSessionHasNoErrors();
        $this->post($urlRkl, ['tahun' => 2027, 'bukti' => 'X'] + $isi)->assertSessionHasErrors('semester');

        $rkl->update(['aktif' => false]);
        $this->post($urlRkl, ['bukti' => 'X'] + $isi)->assertSessionHasErrors('status');
    }

    public function test_laporan_semester_menyimpan_salinan_dan_mengunci_realisasi(): void
    {
        $d = $this->dokumen();
        $rkl = $this->komitmen($d, 'rkl', 'RKL-01');
        $rpl = $this->komitmen($d, 'rpl', 'RPL-01');
        $tss = $this->parameter('TSS');
        $t = $this->titik('AP-01', 'air', $d);
        $this->jadwal($t, $tss, 'bulanan', $rpl);
        foreach (['01', '02', '03', '04', '05', '06'] as $bln) $this->uji($t, $tss, "2026-{$bln}-10", $bln === '03' ? 260 : 45);

        $this->actingAs($this->pengguna(['ohse_role' => 'ohse']));
        $p = collect(PeringatanRkl::susun())->keyBy('kode');
        $this->assertSame('tinggi', $p['rkl-laporan-'.$d->id]['level'], 'Semester I berakhir 51 hari lalu.');
        $this->assertStringContainsString('RKL-01, RPL-01', $p['rkl-laporan-'.$d->id]['ket']);

        $real = route('lingkungan.rkl.realisasi.simpan', $rkl);
        $this->post($real, ['tahun' => 2026, 'semester' => 1, 'status' => 'tidak', 'uraian' => 'Pengapuran tidak dilakukan.', 'kendala' => 'Kapur habis.'])
            ->assertSessionHasNoErrors();

        $url = route('lingkungan.rkl.laporan.simpan');
        $lap = ['dokumen_id' => $d->id, 'tahun' => 2026, 'semester' => 1, 'tanggal_kirim' => '2026-07-15', 'nomor_tanda_terima' => 'TT-RKL-1'];
        $this->post($url, $lap)->assertSessionHasErrors('semester');
        $this->assertStringContainsString('RPL-01', session('errors')->first('semester'));

        $this->post(route('lingkungan.rkl.realisasi.simpan', $rpl), ['tahun' => 2026, 'semester' => 1, 'status' => 'terlaksana', 'uraian' => 'Contoh diambil setiap bulan.'])
            ->assertSessionHasNoErrors();
        $this->post($url, ['tanggal_kirim' => '2025-12-31'] + $lap)->assertSessionHasErrors('tanggal_kirim');
        $this->post($url, ['tanggal_kirim' => '2026-08-21'] + $lap)->assertSessionHasErrors('tanggal_kirim');
        $this->post($url, ['tahun' => 2027] + $lap)->assertSessionHasErrors('semester');
        $this->post($url, $lap)->assertSessionHasNoErrors();
        $this->post($url, ['tanggal_kirim' => '2026-07-16', 'nomor_tanda_terima' => 'TT-RKL-2'] + $lap)->assertSessionHasNoErrors();

        $l = LingkunganLaporan::withoutGlobalScopes()->sole();
        $this->assertSame('TT-RKL-2', $l->nomor_tanda_terima, 'Laporan semester yang sama diperbarui, bukan digandakan.');
        $this->assertSame('2026-07-16', $l->tanggal_kirim->toDateString());
        $this->assertSame($this->c->id, (int) $l->company_id);
        $ring = $l->ringkasan;
        $this->assertSame(1, $ring['periode']['semester']);
        $this->assertSame(2, $ring['ringkas']['semua']['jumlah']);
        $this->assertSame(1, $ring['ringkas']['semua']['tidak']);
        $this->assertEquals(50, $ring['ringkas']['semua']['persen']);
        $this->assertEquals(100, $ring['ringkas']['pemantauan']['persen']);
        $this->assertSame(1, $ring['ringkas']['melampaui']);
        $this->assertCount(2, $ring['komitmen']);
        $this->assertSame(1, $ring['hasil'][0]['melampaui']);

        // Sesudah laporan tercatat: realisasinya terkunci, peringatan laporannya hilang, kekurangannya tetap diingatkan.
        $this->post($real, ['tahun' => 2026, 'semester' => 1, 'status' => 'terlaksana', 'uraian' => 'Diubah sesudah dilaporkan.', 'bukti' => 'X'])
            ->assertSessionHasErrors('status');
        $p = collect(PeringatanRkl::susun())->keyBy('kode');
        $this->assertFalse($p->has('rkl-laporan-'.$d->id));
        $this->assertSame('tinggi', $p['rkl-kurang-'.$d->id]['level']);
        $this->assertStringContainsString('RKL-01', $p['rkl-kurang-'.$d->id]['ket']);

        // Dokumen tanpa baris aktif tidak dapat dilaporkan.
        $kosong = $this->dokumen();
        $this->post($url, ['dokumen_id' => $kosong->id] + $lap)->assertSessionHasErrors('dokumen_id');

        $this->actingAs($this->pengguna());
        $this->post($url, $lap)->assertForbidden();
    }

    /* ═══════════ peringatan ═══════════ */

    public function test_peringatan_rkl_rpl(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-26 09:00:00', Waktu::zona()));
        $this->actingAs($this->admin);
        $this->assertContains('rkl-dokumen', array_column(PeringatanRkl::susun(), 'kode'));

        $d = $this->dokumen();
        $rpl = $this->komitmen($d, 'rpl', 'RPL-01');
        $this->komitmen($d, 'rpl', 'RPL-02');
        $rkl = $this->komitmen($d, 'rkl', 'RKL-01');
        $tss = $this->parameter('TSS');
        $ph = $this->parameter('PH', 'air', 9.0, ['batas_min' => 6.0, 'satuan' => '-']);
        $t = $this->titik('AP-01', 'air', $d);
        $this->jadwal($t, $tss, 'bulanan', $rpl);
        foreach (['01', '02', '04', '05', '06'] as $bln) $this->uji($t, $tss, "2026-{$bln}-10");   // Maret dan Juli terlewat
        $this->jadwal($t, $ph, 'bulanan', $rpl, '2026-07-01');
        $this->uji($t, $ph, '2026-07-14', 7.1, Alur::DRAF);                                          // Juli menunggu tinjauan
        LingkunganRealisasi::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'komitmen_id' => $rkl->id, 'tahun' => 2026, 'semester' => 2,
            'status' => 'sebagian', 'uraian' => 'Sebagian jalan disiram.', 'kendala' => 'Water truck rusak.',
        ]);

        $p = collect(PeringatanRkl::susun())->keyBy('kode');
        $this->assertFalse($p->has('rkl-dokumen'));
        $kunci = 'rkl-terlewat-'.$t->id;
        $this->assertSame('tinggi', $p[$kunci]['level']);
        $this->assertStringContainsString('TSS (Mar 2026)', $p[$kunci]['ket']);
        $this->assertStringContainsString('TSS (Jul 2026)', $p[$kunci]['ket']);
        $this->assertStringContainsString('TSS', $p['rkl-segera-'.$t->id]['ket'], 'Slot Agustus berakhir 31 Agustus, dalam tujuh hari.');
        $this->assertStringContainsString('PH', $p['rkl-segera-'.$t->id]['ket']);
        $this->assertStringContainsString('1 slot', $p['rkl-tinjau']['judul']);
        $this->assertStringContainsString('RPL-02', $p['rkl-rpl-jadwal']['ket']);
        $this->assertSame('tinggi', $p['rkl-laporan-'.$d->id]['level']);
        $this->assertSame('sedang', $p['rkl-kurang-'.$d->id]['level']);

        // Sesudah laporan semester I tercatat, slot Maret yang terlewat tidak diingatkan lagi.
        LingkunganLaporan::withoutGlobalScopes()->create([
            'company_id' => $this->c->id, 'dokumen_id' => $d->id, 'tahun' => 2026, 'semester' => 1, 'tanggal_kirim' => '2026-07-20',
        ]);
        $p = collect(PeringatanRkl::susun())->keyBy('kode');
        $this->assertStringNotContainsString('Mar 2026', $p[$kunci]['ket']);
        $this->assertStringContainsString('Jul 2026', $p[$kunci]['ket']);
        $this->assertFalse($p->has('rkl-laporan-'.$d->id));

        // Dokumen yang disetujui sesudah semester I berakhir belum wajib melaporkannya.
        $baru = $this->dokumen(['tanggal_persetujuan' => '2026-07-15']);
        $this->komitmen($baru, 'rkl', 'RKL-01');
        $this->assertNotContains('rkl-laporan-'.$baru->id, array_column(PeringatanRkl::susun(), 'kode'));
    }

    /* ═══════════ halaman ═══════════ */

    public function test_halaman_rkl_titik_dan_cetakannya(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('lingkungan.rkl'))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Lingkungan/RklRpl')
            ->where('pilihan', null)->where('ringkas', null)->has('alerts'));
        $this->get(route('lingkungan.rkl.cetak'))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Print/LaporanRklRpl')
            ->where('dokumen', null)->has('dok'));

        $d = $this->dokumen();
        $this->komitmen($d, 'rkl', 'RKL-01');
        $rpl = $this->komitmen($d, 'rpl', 'RPL-01');
        $tss = $this->parameter('TSS');
        $t = $this->titik('AP-01', 'air', $d);
        $this->jadwal($t, $tss, 'bulanan', $rpl);
        foreach (['01', '02', '03', '04', '05', '06'] as $bln) $this->uji($t, $tss, "2026-{$bln}-10", $bln === '02' ? 250 : 40);

        // Angka bulat tiba sebagai bilangan bulat: pecahan nol hilang saat props dikirim sebagai JSON.
        $this->get(route('lingkungan.rkl', ['tahun' => 2026, 'semester' => 1]))->assertOk()
            ->assertInertia(fn (Assert $h) => $h->component('Lingkungan/RklRpl')
                ->where('pilihan.id', $d->id)->has('dokumen', 1)->where('dokumen.0.rkl', 1)->where('dokumen.0.rpl', 1)->where('dokumen.0.titik', 1)
                ->where('periode.semester', 1)->where('periode.berakhir', true)
                ->has('komitmen', 2)->where('komitmen.0.kode', 'RKL-01')->where('komitmen.1.cakupan.terpenuhi', 6)
                ->where('ringkas.pemantauan.persen', 100)->where('ringkas.melampaui', 1)
                ->has('hasil', 1)->where('hasil.0.jumlah', 6)->where('hasil.0.melampaui', 1)
                ->has('semesterOpsi', 6)->where('laporan', null)->where('bolehKelola', true));
        $this->get(route('lingkungan.rkl'))->assertOk()->assertInertia(fn (Assert $h) => $h
            ->where('periode.semester', 2)->where('periode.berakhir', false));

        $this->get(route('lingkungan.rkl.cetak', ['dokumen' => $d->id, 'tahun' => 2026, 'semester' => 1]))->assertOk()
            ->assertInertia(fn (Assert $h) => $h->component('Print/LaporanRklRpl')
                ->has('dok')->where('dokumen.id', $d->id)->has('komitmen', 2)->has('jadwal', 1)->has('jadwal.0.cakupan.slot', 6)
                ->has('hasil', 1)->where('laporan', null));

        $this->get(route('lingkungan.titik'))->assertOk()->assertInertia(fn (Assert $h) => $h->component('Lingkungan/TitikPantau')
            ->has('titik', 1)->has('titik.0.jadwal', 1)->where('titik.0.jadwal.0.terakhir.tanggal', '10-06-2026')
            ->where('titik.0.jadwal.0.berikut.label', 'Agu 2026')->has('parameter', 1)->has('komitmenRpl', 1)->where('bolehKelola', true));

        // Peringatan RKL-RPL ikut tampil di dasbor lingkungan, dan titik terdaftar ditawarkan di formulir hasil uji.
        $this->get(route('lingkungan.index'))->assertOk()->assertInertia(fn (Assert $h) => $h
            ->where('alerts', fn ($a) => collect($a)->contains(fn ($x) => str_starts_with((string) $x['kode'], 'rkl-')))
            ->has('titikTerdaftar', 1));

        // Pengguna biasa melihat tanpa formulir pengelolaan.
        $this->actingAs($this->pengguna());
        $this->get(route('lingkungan.rkl'))->assertOk()->assertInertia(fn (Assert $h) => $h->where('bolehKelola', false));

        // Data perusahaan lain tidak terjangkau.
        $lain = Company::create(['name' => 'PT Lain']);
        $dLain = $this->dokumen(['company_id' => $lain->id]);
        $kLain = $this->komitmen($dLain, 'rkl', 'RKL-09');
        $tLain = $this->titik('AP-09', 'air', $dLain);
        $this->actingAs($this->pengguna(['lms_role' => 'ktt']));
        $this->get(route('lingkungan.rkl.cetak', ['dokumen' => $dLain->id]))->assertNotFound();
        $this->post(route('lingkungan.rkl.realisasi.simpan', $kLain), ['tahun' => 2026, 'semester' => 1, 'status' => 'terlaksana', 'uraian' => 'Uraian uji', 'bukti' => 'X'])
            ->assertNotFound();
        $this->post(route('lingkungan.titik.jadwal.simpan', $tLain), ['parameter_id' => $tss->id, 'frekuensi' => 'bulanan', 'mulai' => '2026-01-01'])
            ->assertNotFound();
        $this->get(route('lingkungan.rkl', ['dokumen' => $dLain->id]))->assertOk()
            ->assertInertia(fn (Assert $h) => $h->where('pilihan.id', $d->id)->has('dokumen', 1));
    }

    /* ═══════════ data contoh ═══════════ */

    public function test_data_contoh_rkl_rpl(): void
    {
        $contoh = Company::create(['name' => 'PT Contoh RKL', 'demo' => true]);
        User::factory()->create(['company_id' => $contoh->id]);
        $hasil = DataContoh::muat($contoh, User::factory()->create(['is_admin' => true]));
        $this->assertGreaterThan(0, $hasil['dibuat']['RKL-RPL']);

        $q = fn (string $kelas) => $kelas::withoutGlobalScopes()->where('company_id', $contoh->id);
        $d = $q(LingkunganDokumen::class)->sole();
        $lap = $q(LingkunganLaporan::class)->sole();
        $this->assertSame([2026, 1], [(int) $lap->tahun, (int) $lap->semester]);
        $this->assertSame(8, $lap->ringkasan['ringkas']['semua']['jumlah']);
        $this->assertSame(1, $lap->ringkasan['ringkas']['rpl']['sebagian']);

        // Semester I: 24 slot bulanan dan 4 slot triwulan, satu terlewat (TSS hilir bulan Mei).
        $data = RklRpl::susun($d, 2026, 1, '2026-08-20', $contoh->id);
        $this->assertSame(28, $data['ringkas']['pemantauan']['wajib']);
        $this->assertSame(27, $data['ringkas']['pemantauan']['terpenuhi']);
        $this->assertSame(1, $data['ringkas']['pemantauan']['terlewat']);
        $this->assertSame(1, $data['ringkas']['melampaui']);

        $baris = $q(LingkunganKomitmen::class)->get()->keyBy('kode');
        $real = $q(LingkunganRealisasi::class)->where('tahun', 2026)->where('semester', 1)->get()->keyBy('komitmen_id');
        $this->assertCount(8, $real);
        $this->assertSame('sebagian', $real[$baris['RPL-01']->id]->status);
        $this->assertNotEmpty($real[$baris['RPL-01']->id]->kendala);
        $this->assertTrue($real[$baris['RPL-02']->id]->cakupan['lengkap']);
        $this->assertSame(2, $q(LingkunganRealisasi::class)->where('tahun', 2026)->where('semester', 2)->count());

        // Hasil uji lama di outlet ditautkan ke titik SP-01, dan satu hasil uji hari ini masih draf.
        $sp = $q(LingkunganTitik::class)->where('kode', 'SP-01')->sole();
        $this->assertSame(0, $q(LingkunganPantau::class)->where('titik', 'Outlet Settling Pond SP-01')->whereNull('titik_id')->count());
        $this->assertGreaterThan(0, $q(LingkunganPantau::class)->where('titik_id', $sp->id)->count());
        $this->assertSame(1, $q(LingkunganPantau::class)->where('status', Alur::DRAF)->whereNotNull('titik_id')->count());
    }
}
