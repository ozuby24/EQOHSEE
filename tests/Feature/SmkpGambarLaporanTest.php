<?php

namespace Tests\Feature;

use App\Models\SmkpAudit;
use App\Support\SmkpGambarLaporan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Inertia;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/** Gambar Laporan Audit: struktur organisasi, KKP, bisnis proses (port DBEST #55). */
class SmkpGambarLaporanTest extends TestCase
{
    use DataGrup, RefreshDatabase;

    private function audit(): SmkpAudit
    {
        return SmkpAudit::withoutGlobalScopes()->create(['company_id' => $this->induk->id, 'tahun' => 2026, 'status' => 'berjalan', 'tahap' => 1]);
    }

    public function test_unggah_ubah_geser_hapus_dan_cetak(): void
    {
        Storage::fake('local');
        $this->siapkanGrup();
        $a = $this->audit();
        $this->actingAs($this->admin());

        // Gambar besar diperkecil ke sisi terpanjang 2400 px.
        $this->post("/smkp/{$a->id}/laporan/gambar", [
            'berkas' => UploadedFile::fake()->image('struktur.jpg', 3000, 1500),
            'judul' => "Struktur Organisasi\nPT Contoh", 'pengantar' => 'Gambaran organisasi sebagai berikut:', 'letak' => 'kegiatan',
        ])->assertSessionHasNoErrors();
        $this->post("/smkp/{$a->id}/laporan/gambar", [
            'berkas' => UploadedFile::fake()->image('kkp.png', 800, 600), 'judul' => 'Struktur KKP', 'letak' => 'kegiatan',
        ])->assertSessionHasNoErrors();
        $this->post("/smkp/{$a->id}/laporan/gambar", [
            'berkas' => UploadedFile::fake()->image('peta.png', 400, 400), 'judul' => 'Peta Area', 'letak' => 'lingkup',
        ])->assertSessionHasNoErrors();

        $d = SmkpGambarLaporan::daftar($a->fresh());
        $this->assertCount(3, $d);
        $this->assertSame('Struktur Organisasi PT Contoh', $d[0]['judul']);
        $this->assertSame([2400, 1200], [$d[0]['lebar'], $d[0]['tinggi']]);
        $this->assertSame([2400, 1200], array_slice(getimagesize(Storage::disk('local')->path($d[0]['jalur'])), 0, 2));
        $this->assertStringStartsWith(SmkpGambarLaporan::folder($a->id).'/', $d[0]['jalur']);
        [$org, $kkp, $peta] = array_column($d, 'kunci');

        $this->get("/smkp/{$a->id}/laporan/isian")->assertInertia(fn (Inertia $p) => $p
            ->has('gambar.daftar', 3)->missing('gambar.daftar.0.jalur')->where('gambar.daftar.1.judul', 'Struktur KKP')->where('gambar.maks', 12));
        $this->get("/smkp/{$a->id}/laporan/gambar/{$org}")->assertOk();

        // Geser KKP naik, lalu pindahkan peta ke 2.1.
        $this->post("/smkp/{$a->id}/laporan/gambar/{$kkp}/geser", ['arah' => 'naik'])->assertSessionHasNoErrors();
        $this->put("/smkp/{$a->id}/laporan/gambar/{$peta}", ['judul' => 'Peta Wilayah', 'pengantar' => '', 'letak' => 'domisili'])->assertSessionHasNoErrors();
        $this->assertSame([$kkp, $org, $peta], array_column(SmkpGambarLaporan::daftar($a->fresh()), 'kunci'));

        $this->get("/smkp/{$a->id}/laporan")->assertInertia(fn (Inertia $p) => $p
            ->has('gambar.domisili', 1)->where('gambar.domisili.0.judul', 'Peta Wilayah')
            ->has('gambar.kegiatan', 2)->where('gambar.kegiatan.0.judul', 'Struktur KKP')->where('gambar.kegiatan.1.lebar', 2400)
            ->has('gambar.lingkup', 0));

        $jalur = SmkpGambarLaporan::cari($a->fresh(), $org)['jalur'];
        $this->delete("/smkp/{$a->id}/laporan/gambar/{$org}")->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($jalur);
        $this->assertCount(2, SmkpGambarLaporan::daftar($a->fresh()));
        $this->get("/smkp/{$a->id}/laporan/gambar/{$org}")->assertNotFound();
    }

    public function test_hanya_gambar_dan_batas_jumlah(): void
    {
        Storage::fake('local');
        $this->siapkanGrup();
        $a = $this->audit();
        $this->actingAs($this->admin());

        $this->post("/smkp/{$a->id}/laporan/gambar", ['berkas' => UploadedFile::fake()->create('x.pdf', 10)])->assertSessionHasErrors('berkas');
        $this->post("/smkp/{$a->id}/laporan/gambar", ['berkas' => UploadedFile::fake()->image('a.png', 10, 10), 'letak' => 'sembarang'])->assertSessionHasErrors('letak');

        for ($i = 0; $i < SmkpGambarLaporan::MAKS; $i++) {
            $this->post("/smkp/{$a->id}/laporan/gambar", ['berkas' => UploadedFile::fake()->image("g{$i}.png", 20, 20)])->assertSessionHasNoErrors();
        }
        $this->post("/smkp/{$a->id}/laporan/gambar", ['berkas' => UploadedFile::fake()->image('lebih.png', 20, 20)])->assertSessionHasErrors('berkas');
        $this->assertCount(SmkpGambarLaporan::MAKS, SmkpGambarLaporan::daftar($a->fresh()));
        $this->assertCount(SmkpGambarLaporan::MAKS, Storage::disk('local')->files(SmkpGambarLaporan::folder($a->id)));
    }

    public function test_hanya_auditor_yang_mengubah_dan_jalur_titipan_diabaikan(): void
    {
        Storage::fake('local');
        $this->siapkanGrup();
        $a = $this->audit();

        $this->actingAs($this->auditi($this->induk))
            ->post("/smkp/{$a->id}/laporan/gambar", ['berkas' => UploadedFile::fake()->image('a.png', 20, 20)])->assertForbidden();

        $a->forceFill(['ttd_formulir' => [SmkpGambarLaporan::KUNCI => [
            ['kunci' => 'aaaaaaaaaaaaaaaa', 'jalur' => 'lain/1/x.png', 'nama' => 'x.png'],
            ['kunci' => 'bukan-kunci', 'jalur' => SmkpGambarLaporan::folder($a->id).'/y.png'],
        ]]])->save();
        $this->assertSame([], SmkpGambarLaporan::daftar($a->fresh()));
        $this->actingAs($this->admin())->get("/smkp/{$a->id}/laporan/gambar/aaaaaaaaaaaaaaaa")->assertNotFound();
    }
}
