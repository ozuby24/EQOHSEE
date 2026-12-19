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

/**
 * Gambar Laporan Audit SMKP (port DBEST): bisnis proses, struktur
 * organisasi, struktur KKP — unggah, ubah keterangan & letak, geser urutan,
 * hapus, tampil di halaman isian dan cetakan Laporan Audit.
 */
class SmkpGambarLaporanTest extends TestCase
{
    use RefreshDatabase, DataGrup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanGrup();
        Storage::fake('local');
    }

    private function audit(): SmkpAudit
    {
        $this->actingAs($this->auditor($this->induk))->post('/smkp', [
            'company_id' => $this->pjp->id, 'tahun' => 2026, 'status' => 'berjalan', 'ketua_auditor' => 'Ketua Uji',
        ])->assertRedirect();

        return SmkpAudit::withoutGlobalScopes()->firstOrFail();
    }

    /** PNG sah selebar $w × $h piksel (tanpa GD: data gambar dikompres zlib). */
    private static function png(int $w = 1, int $h = 1): string
    {
        $potong = static fn (string $jenis, string $data) => pack('N', strlen($data)).$jenis.$data.pack('N', crc32($jenis.$data));
        $baris = "\0".str_repeat("\xff\xff\xff\xff", $w);

        return "\x89PNG\r\n\x1a\n".$potong('IHDR', pack('NNCCCCC', $w, $h, 8, 6, 0, 0, 0))
            .$potong('IDAT', (string) gzcompress(str_repeat($baris, $h))).$potong('IEND', '');
    }

    private function berkas(string $nama = 'struktur.png', int $w = 1, int $h = 1): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nama, self::png($w, $h));
    }

    /** @return list<array<string, mixed>> */
    private function tersimpan(SmkpAudit $a): array
    {
        return $a->fresh()->ttd_formulir[SmkpGambarLaporan::KUNCI] ?? [];
    }

    public function test_unggah_lihat_ubah_geser_dan_hapus_gambar(): void
    {
        $a = $this->audit();

        $this->post("/smkp/{$a->id}/gambar-laporan", [
            'berkas' => $this->berkas('Struktur Organisasi.png', 1600, 900),
            'judul' => 'Struktur Organisasi PT Jasa Uji', 'pengantar' => 'Gambaran organisasi sebagai berikut :', 'letak' => 'kegiatan',
        ])->assertSessionHasNoErrors()->assertSessionHas('ok');
        $g = $this->tersimpan($a)[0];
        $this->assertSame(['Struktur Organisasi.png', 'image/png', 1600, 900, 'kegiatan'], [$g['nama'], $g['mime'], $g['lebar'], $g['tinggi'], $g['letak']]);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{16}$/', $g['kunci']);
        $this->assertStringStartsWith(SmkpGambarLaporan::folder($a->id).'/', $g['jalur']);
        Storage::disk('local')->assertExists($g['jalur']);
        $this->get("/smkp/{$a->id}/gambar-laporan/{$g['kunci']}")->assertOk()->assertHeader('Content-Type', 'image/png');

        // Gambar kedua di 2.1 (bernomor 1 karena letaknya lebih dulu), ketiga di 2.2 sesudah yang pertama.
        $this->post("/smkp/{$a->id}/gambar-laporan", ['berkas' => $this->berkas('peta.png'), 'letak' => 'domisili'])->assertSessionHasNoErrors();
        $this->post("/smkp/{$a->id}/gambar-laporan", ['berkas' => $this->berkas('kkp.png', 900, 700), 'judul' => 'Struktur KKP', 'letak' => 'kegiatan'])->assertSessionHasNoErrors();
        [$a1, $b1, $c1] = array_column($this->tersimpan($a), 'kunci');

        $this->get("/smkp/{$a->id}/laporan/isian")->assertOk()->assertInertia(fn (Inertia $p) => $p
            ->has('gambar.daftar', 3)
            ->where('gambar.daftar.0.kunci', $b1)->where('gambar.daftar.0.nomor', 1)->where('gambar.daftar.0.buram', true)
            ->where('gambar.daftar.1.kunci', $a1)->where('gambar.daftar.1.nomor', 2)->where('gambar.daftar.1.buram', false)
            ->where('gambar.daftar.2.kunci', $c1)->where('gambar.daftar.2.judul', 'Struktur KKP')
            ->where('gambar.letak', SmkpGambarLaporan::LETAK)->where('gambar.maks', SmkpGambarLaporan::MAKS)->where('gambar.bawaan', 'kegiatan')
            ->where('gambar.contoh.organisasi.judul', 'Struktur Organisasi '.$a->company->name));

        // Geser: hanya di antara gambar pada letak yang sama.
        $this->post("/smkp/{$a->id}/gambar-laporan/{$c1}/geser", ['arah' => 'naik'])->assertRedirect();
        $this->assertSame([$c1, $b1, $a1], array_column($this->tersimpan($a), 'kunci'));
        $this->post("/smkp/{$a->id}/gambar-laporan/{$b1}/geser", ['arah' => 'turun'])->assertRedirect();
        $this->assertSame([$c1, $b1, $a1], array_column($this->tersimpan($a), 'kunci'));
        $this->post("/smkp/{$a->id}/gambar-laporan/{$a1}/geser", ['arah' => 'kiri'])->assertSessionHasErrors('arah');

        // Ubah keterangan; pindah letak menjadikannya gambar terakhir di letak barunya. Karakter kendali dibuang.
        $this->patch("/smkp/{$a->id}/gambar-laporan/{$a1}", ['judul' => "Struktur\nOrganisasi\u{202E} Baru", 'pengantar' => '', 'letak' => 'pelaksanaan'])
            ->assertSessionHasNoErrors()->assertSessionHas('ok');
        $g = collect($this->tersimpan($a))->firstWhere('kunci', $a1);
        $this->assertSame(['Struktur Organisasi Baru', '', 'pelaksanaan'], [$g['judul'], $g['pengantar'], $g['letak']]);
        $this->assertSame(1600, $g['lebar']);
        $this->patch("/smkp/{$a->id}/gambar-laporan/{$c1}", ['judul' => str_repeat('a', 201)])->assertSessionHasErrors('judul');
        $this->patch("/smkp/{$a->id}/gambar-laporan/{$c1}", ['letak' => 'lampiran'])->assertSessionHasErrors('letak');

        // Cetakan: per letak, alamat tampil & ukuran asli.
        $this->get("/smkp/{$a->id}/laporan")->assertOk()->assertInertia(fn (Inertia $p) => $p
            ->component('Print/Smkp/LaporanAudit')
            ->has('gambar.domisili', 1)->has('gambar.kegiatan', 1)->has('gambar.lingkup', 0)->has('gambar.pelaksanaan', 1)
            ->where('gambar.kegiatan.0.judul', 'Struktur KKP')->where('gambar.kegiatan.0.lebar', 900)->where('gambar.kegiatan.0.tinggi', 700)
            ->where('gambar.pelaksanaan.0.src', route('smkp.gambar.lihat', [$a, $a1]))
            ->where('gambar.domisili.0.judul', ''));

        // Kunci yang tidak ada.
        $this->patch("/smkp/{$a->id}/gambar-laporan/0123456789abcdef", ['judul' => 'x'])->assertNotFound();
        $this->delete("/smkp/{$a->id}/gambar-laporan/0123456789abcdef")->assertNotFound();
        $this->get("/smkp/{$a->id}/gambar-laporan/0123456789abcdef")->assertNotFound();
        $this->get("/smkp/{$a->id}/gambar-laporan/bukan-kunci")->assertNotFound();

        // Hapus: berkas ikut terhapus; tanda tangan formulir lain tidak tersentuh.
        $a->fresh()->forceFill(['ttd_formulir' => array_merge($a->fresh()->ttd_formulir, ['tanggal' => ['berita-acara' => ['ketua' => '2026-10-23']]])])->save();
        $jalur = array_column($this->tersimpan($a), 'jalur', 'kunci');
        $this->delete("/smkp/{$a->id}/gambar-laporan/{$a1}")->assertSessionHas('ok');
        Storage::disk('local')->assertMissing($jalur[$a1]);
        $this->delete("/smkp/{$a->id}/gambar-laporan/{$b1}")->assertSessionHas('ok');
        $this->delete("/smkp/{$a->id}/gambar-laporan/{$c1}")->assertSessionHas('ok');
        $this->assertSame(['tanggal' => ['berita-acara' => ['ketua' => '2026-10-23']]], $a->fresh()->ttd_formulir);
        $this->assertEmpty(Storage::disk('local')->allFiles(SmkpGambarLaporan::folder($a->id)));
    }

    public function test_hanya_gambar_jpg_png_asli_yang_diterima(): void
    {
        $a = $this->audit();
        $url = "/smkp/{$a->id}/gambar-laporan";

        $this->post($url, [])->assertSessionHasErrors(['berkas' => 'Pilih berkas gambar (JPG atau PNG).']);
        $this->post($url, ['berkas' => UploadedFile::fake()->createWithContent('struktur.pdf', "%PDF-1.4\n%%EOF\n")])->assertSessionHasErrors('berkas');
        $this->post($url, ['berkas' => UploadedFile::fake()->create('besar.png', SmkpGambarLaporan::MAKS_KB + 1, 'image/png')])->assertSessionHasErrors('berkas');
        // Ekstensi PNG tetapi isinya skrip (berkas sungguhan: MIME dibaca dari isinya).
        $tmp = tempnam(sys_get_temp_dir(), 'gbr');
        file_put_contents($tmp, "<?php echo 1;\n");
        $this->post($url, ['berkas' => new UploadedFile($tmp, 'palsu.png', 'image/png', null, true)])->assertSessionHasErrors('berkas');
        @unlink($tmp);
        // Lolos pemeriksaan nama tetapi bukan gambar yang terbaca: ditolak dan tidak tersisa di disk.
        $this->post($url, ['berkas' => UploadedFile::fake()->createWithContent('rusak.png', 'bukan gambar')])
            ->assertSessionHasErrors(['berkas' => '"rusak.png" tidak dapat dibaca sebagai gambar JPG/PNG.']);
        $this->post($url, ['berkas' => $this->berkas(), 'judul' => str_repeat('a', 201)])->assertSessionHasErrors('judul');
        $this->post($url, ['berkas' => $this->berkas(), 'pengantar' => str_repeat('a', 601)])->assertSessionHasErrors('pengantar');
        $this->post($url, ['berkas' => $this->berkas(), 'letak' => 'lampiran'])->assertSessionHasErrors('letak');
        $this->assertNull($a->fresh()->ttd_formulir);
        $this->assertEmpty(Storage::disk('local')->allFiles(SmkpGambarLaporan::folder($a->id)));

        // Paling banyak MAKS gambar per laporan.
        $penuh = [];
        for ($i = 0; $i < SmkpGambarLaporan::MAKS; $i++) {
            $jalur = SmkpGambarLaporan::folder($a->id)."/g{$i}.png";
            Storage::disk('local')->put($jalur, self::png());
            $penuh[] = ['kunci' => sprintf('%016x', $i + 1), 'jalur' => $jalur, 'nama' => "g{$i}.png", 'mime' => 'image/png', 'lebar' => 1, 'tinggi' => 1, 'letak' => 'kegiatan'];
        }
        $a->fresh()->forceFill(['ttd_formulir' => [SmkpGambarLaporan::KUNCI => $penuh]])->save();
        $this->post($url, ['berkas' => $this->berkas()])->assertSessionHas('galat');
        $this->assertCount(SmkpGambarLaporan::MAKS, $this->tersimpan($a));
        $this->assertCount(SmkpGambarLaporan::MAKS, Storage::disk('local')->allFiles(SmkpGambarLaporan::folder($a->id)));
    }

    public function test_gambar_besar_diperkecil_bila_gd_tersedia(): void
    {
        $a = $this->audit();
        $this->post("/smkp/{$a->id}/gambar-laporan", ['berkas' => $this->berkas('bagan.png', 3000, 1000)])->assertSessionHasNoErrors();
        $g = $this->tersimpan($a)[0];
        $info = getimagesize(Storage::disk('local')->path($g['jalur']));
        // Tanpa GD berkas disimpan apa adanya; ukuran tercatat selalu ukuran berkas tersimpan.
        $lebar = function_exists('imagecreatefrompng') ? SmkpGambarLaporan::SISI_MAKS : 3000;
        $this->assertSame([$lebar, (int) round(1000 * $lebar / 3000)], [$g['lebar'], $g['tinggi']]);
        $this->assertSame([$g['lebar'], $g['tinggi']], [$info[0], $info[1]]);
        $this->assertSame(filesize(Storage::disk('local')->path($g['jalur'])), $g['ukuran']);
    }

    public function test_auditi_dan_penyewa_lain_tidak_dapat_mengubah_gambar(): void
    {
        $a = $this->audit();
        $this->post("/smkp/{$a->id}/gambar-laporan", ['berkas' => $this->berkas()])->assertSessionHasNoErrors();
        $k = $this->tersimpan($a)[0]['kunci'];

        $auditi = $this->auditi($this->pjp);
        $this->actingAs($auditi)->post("/smkp/{$a->id}/gambar-laporan", ['berkas' => $this->berkas()])->assertForbidden();
        $this->actingAs($auditi)->patch("/smkp/{$a->id}/gambar-laporan/{$k}", ['judul' => 'x'])->assertForbidden();
        $this->actingAs($auditi)->post("/smkp/{$a->id}/gambar-laporan/{$k}/geser", ['arah' => 'naik'])->assertForbidden();
        $this->actingAs($auditi)->delete("/smkp/{$a->id}/gambar-laporan/{$k}")->assertForbidden();

        // Penyewa lain: audit tidak terlihat sama sekali.
        $luar = $this->auditor($this->sister);
        $this->actingAs($luar)->post("/smkp/{$a->id}/gambar-laporan", ['berkas' => $this->berkas()])->assertNotFound();
        $this->actingAs($luar)->patch("/smkp/{$a->id}/gambar-laporan/{$k}", ['judul' => 'x'])->assertNotFound();
        $this->actingAs($luar)->delete("/smkp/{$a->id}/gambar-laporan/{$k}")->assertNotFound();
        $this->actingAs($luar)->get("/smkp/{$a->id}/gambar-laporan/{$k}")->assertNotFound();

        $this->assertCount(1, $this->tersimpan($a));
        $this->assertSame('', $this->tersimpan($a)[0]['judul']);
    }

    public function test_hapus_audit_membersihkan_folder_gambar(): void
    {
        $a = $this->audit();
        $this->post("/smkp/{$a->id}/gambar-laporan", ['berkas' => $this->berkas()])->assertSessionHasNoErrors();
        $folder = SmkpGambarLaporan::folder($a->id);
        $this->assertNotEmpty(Storage::disk('local')->allFiles($folder));

        $this->actingAs($this->admin())->delete("/smkp/{$a->id}")->assertRedirect('/smkp');
        $this->assertEmpty(Storage::disk('local')->allFiles($folder));
    }

    public function test_bantu_gambar_laporan(): void
    {
        $r = SmkpGambarLaporan::rapikan(['judul' => "  Struktur\t\nKKP\u{2066} ", 'pengantar' => str_repeat('b', 700), 'letak' => 'entah']);
        $this->assertSame('Struktur KKP', $r['judul']);
        $this->assertSame(600, mb_strlen($r['pengantar']));
        $this->assertSame(SmkpGambarLaporan::LETAK_BAWAAN, $r['letak']);
        $this->assertSame('lingkup', SmkpGambarLaporan::letak('lingkup'));
        $this->assertSame(SmkpGambarLaporan::LETAK_BAWAAN, SmkpGambarLaporan::letak(['lingkup']));

        $this->assertTrue(SmkpGambarLaporan::kunciSah('0123456789abcdef'));
        $this->assertFalse(SmkpGambarLaporan::kunciSah('0123456789ABCDEF'));
        $this->assertFalse(SmkpGambarLaporan::kunciSah('../../etc/passwd'));

        $c = SmkpGambarLaporan::contoh('PT Uji');
        $this->assertSame(['bisnis', 'organisasi', 'kkp'], array_keys($c));
        $this->assertSame('Struktur Organisasi PT Uji', $c['organisasi']['judul']);
        $this->assertStringStartsWith('PT Uji memiliki struktur organisasi Komite Keselamatan Pertambangan', $c['kkp']['pengantar']);
    }
}
