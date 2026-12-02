<?php

namespace Tests\Feature;

use App\Models\{ActivityLog, Company, User};
use App\Models\Propertia as P;
use App\Support\Propertia\{Katalog, Peta};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

/**
 * PROPERTIA — iklan & media (Update 37).
 *
 * Yang dijaga: placemark KMZ tersambung ke kavling lewat kodenya walau
 * ditulis berbeda, luas dihitung dari poligonnya, ekspor KMZ dapat
 * diunggah ulang tanpa menggandakan marka labelnya, geometri tidak
 * pernah terhapus lewat formulir, foto kegiatan tertutup per perusahaan,
 * dan foto tanpa izin publikasi tidak sampai ke Studio Iklan.
 */
class PropertiaIklanTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 09:00:00');
        $this->c = Company::create(['name' => 'PT Griya Hijau Lestari']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pengguna(?string $peran = 'staf', ?Company $c = null): User
    {
        return User::factory()->create(['company_id' => ($c ?? $this->c)->id, 'propertia_role' => $peran]);
    }

    private function kavling(string $kode, int $luas = 72, string $status = 'Tersedia', ?Company $c = null): P\Kavling
    {
        return P\Kavling::create(['company_id' => ($c ?? $this->c)->id, 'kode' => $kode, 'proyek' => 'Green Hills', 'blok' => 'Blok A',
            'nomor' => 1, 'tipe' => 'Type 36/72', 'luas_tanah' => $luas, 'harga' => 465_000_000, 'status' => $status, 'progres' => 0]);
    }

    /** Geometri kavling dari site plan contoh (6 × 12 m dan seterusnya). */
    private function geometri(string $kode): array
    {
        foreach (Peta::contoh() as $f) {
            if ($f['kavling'] === $kode) return $f['geometri'];
        }
        $this->fail("Kavling contoh $kode tidak ada.");
    }

    private function kmlPoligon(array $g): string
    {
        return '<Polygon><outerBoundaryIs><LinearRing><coordinates>'
            .implode(' ', array_map(fn ($t) => $t[0].','.$t[1].',0', $g['coordinates'][0]))
            .'</coordinates></LinearRing></outerBoundaryIs></Polygon>';
    }

    private function kmz(string $kml, string $nama = 'site-plan.kmz'): UploadedFile
    {
        $jalur = tempnam(sys_get_temp_dir(), 'uji').'.kmz';
        $zip = new ZipArchive();
        $zip->open($jalur, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('doc.kml', $kml);
        $zip->close();

        return new UploadedFile($jalur, $nama, 'application/vnd.google-earth.kmz', null, true);
    }

    private function kml(string $isi): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><kml xmlns="http://www.opengis.net/kml/2.2"><Document>'.$isi.'</Document></kml>';
    }

    /** PNG sah tanpa ekstensi GD: IHDR + IDAT (zlib) + IEND. */
    private function png(int $w = 240, int $h = 200): string
    {
        $baris = str_repeat("\x00".str_repeat("\xC8\x5A\x7A", $w), $h);
        $potong = fn (string $t, string $d) => pack('N', strlen($d)).$t.$d.pack('N', crc32($t.$d));

        return "\x89PNG\r\n\x1a\n".$potong('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)).$potong('IDAT', gzcompress($baris)).$potong('IEND', '');
    }

    public function test_halaman_iklan_media_terbuka(): void
    {
        $this->actingAs($this->pengguna('pengelola'));
        $this->get('/propertia/peta-satelit')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Propertia/PetaSatelit')
            ->has('fitur', 0)->where('ringkas.kavling', 0)->has('warnaStatus', count(Katalog::STATUS_KAVLING)));
        $this->get('/propertia/galeri')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Propertia/Galeri')->has('foto', 0));
        $this->get('/propertia/studio-iklan')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Propertia/Studio')->has('tipe', 0)->has('peta', 0));
        foreach (['peta-kavling' => 'peta', 'foto-kegiatan' => 'foto', 'konten-iklan' => 'iklan'] as $slug => $kunci) {
            $this->get('/propertia/'.$slug)->assertOk()->assertInertia(fn (Assert $p) => $p->component('Aplikasi/Modul')->where('modul.kunci', $kunci));
        }
    }

    public function test_unggah_kmz_menyambungkan_kavling_dan_menghitung_luas(): void
    {
        $this->kavling('A-01');
        $this->kavling('A-02');
        $u = $this->pengguna();

        $kml = $this->kml(
            '<Placemark><name>A-01</name>'.$this->kmlPoligon($this->geometri('A-01')).'</Placemark>'
            .'<Placemark><name>Kav A2</name>'.$this->kmlPoligon($this->geometri('A-02')).'</Placemark>'
            .'<Placemark><name>A-99</name>'.$this->kmlPoligon($this->geometri('A-03')).'</Placemark>'
            .'<Placemark><name>Batas kawasan tahap 1</name>'.$this->kmlPoligon($this->geometri('B-01')).'</Placemark>'
            .'<Placemark><name>Jalan Cempaka</name>'.$this->kmlPoligon($this->geometri('B-02')).'</Placemark>'
            .'<Placemark><name>Taman</name><ExtendedData><Data name="kategori"><value>Fasum</value></Data></ExtendedData>'.$this->kmlPoligon($this->geometri('B-03')).'</Placemark>'
            .'<Placemark><name>A-01 · 72 m²</name><ExtendedData><Data name="eqohsee"><value>label-luas</value></Data></ExtendedData><Point><coordinates>116.8486,-1.1882,0</coordinates></Point></Placemark>'
        );

        $this->actingAs($u)->post('/propertia/peta-satelit', ['berkas' => $this->kmz($kml), 'proyek' => 'Green Hills', 'ganti' => 1])
            ->assertSessionHasNoErrors()->assertSessionHas('ok');

        $f = P\Peta::orderBy('id')->get()->keyBy('nama');
        $this->assertCount(6, $f, 'Placemark label buatan ekspor tidak ikut tersimpan.');
        $this->assertSame('A-01', $f['A-01']->kavling);
        $this->assertSame('Kavling', $f['A-01']->kategori);
        $this->assertEqualsWithDelta(90, $f['A-01']->luas, 1, 'A-01 contoh adalah hook 7,5 × 12 m.');
        $this->assertSame('A-02', $f['Kav A2']->kavling, '"Kav A2" menunjuk kavling A-02.');
        $this->assertEqualsWithDelta(72, $f['Kav A2']->luas, 1);
        $this->assertNull($f['A-99']->kavling);
        $this->assertSame('Kavling', $f['A-99']->kategori, 'Bentuk kode kavling tetap kavling walau belum tersambung.');
        $this->assertSame('Batas Kawasan', $f['Batas kawasan tahap 1']->kategori);
        $this->assertSame('Jalan', $f['Jalan Cempaka']->kategori);
        $this->assertSame('Fasum', $f['Taman']->kategori, 'Kategori tertulis di ExtendedData mengalahkan tebakan nama.');
        $this->assertSame('Green Hills', $f['A-01']->proyek);
        $this->assertTrue(ActivityLog::where('module', 'propertia')->where('detail', 'like', 'Peta Kavling%2 kavling tersambung%')->exists());

        $this->get('/propertia/peta-satelit?proyek=Green+Hills')->assertInertia(fn (Assert $p) => $p
            ->where('ringkas.tersambung', 2)->where('ringkas.kavling', 3)->where('belumTerpeta', [])
            ->where('fitur.0.status', 'Tersedia')->where('fitur.0.tersambung', true));
    }

    public function test_selisih_luas_terhadap_data_ditandai(): void
    {
        $this->kavling('A-01', 72);   // poligon contoh A-01 berukuran 90 m²
        $this->actingAs($this->pengguna())->post('/propertia/peta-satelit', [
            'berkas' => $this->kmz($this->kml('<Placemark><name>A-01</name>'.$this->kmlPoligon($this->geometri('A-01')).'</Placemark>')), 'proyek' => 'Green Hills',
        ])->assertSessionHasNoErrors();

        $this->get('/propertia/peta-satelit?proyek=Green+Hills')->assertInertia(fn (Assert $p) => $p
            ->where('ringkas.selisih', 1)->where('fitur.0.selisih', fn ($v) => (float) $v === 25.0)->where('fitur.0.luas_tanah', 72));
    }

    public function test_unggahan_berbahaya_atau_salah_format_ditolak(): void
    {
        $u = $this->pengguna();
        $doctype = '<?xml version="1.0"?><!DOCTYPE kml [<!ENTITY a "aaaa">]><kml xmlns="http://www.opengis.net/kml/2.2"><Document><Placemark><name>&a;</name><Point><coordinates>1,1</coordinates></Point></Placemark></Document></kml>';
        $this->actingAs($u)->post('/propertia/peta-satelit', ['berkas' => $this->kmz($doctype)])->assertSessionHasErrors('berkas');
        $this->post('/propertia/peta-satelit', ['berkas' => UploadedFile::fake()->createWithContent('catatan.txt', 'bukan peta')])->assertSessionHasErrors('berkas');
        $this->post('/propertia/peta-satelit', ['berkas' => $this->kmz($this->kml('<Placemark><name>Kosong</name></Placemark>'))])->assertSessionHasErrors('berkas');
        $this->assertSame(0, P\Peta::count());
    }

    public function test_ekspor_kmz_untuk_google_earth_dan_unggah_ulang(): void
    {
        $this->kavling('A-01', 90, 'Booking');
        $this->kavling('A-02');
        $u = $this->pengguna();
        $this->actingAs($u)->post('/propertia/peta-satelit', ['proyek' => 'Green Hills', 'berkas' => $this->kmz($this->kml(
            '<Placemark><name>A-01</name>'.$this->kmlPoligon($this->geometri('A-01')).'</Placemark>'
            .'<Placemark><name>A-02</name>'.$this->kmlPoligon($this->geometri('A-02')).'</Placemark>'
            .'<Placemark><name>Taman Tengah</name>'.$this->kmlPoligon($this->geometri('B-01')).'</Placemark>'))])->assertSessionHasNoErrors();

        $r = $this->get('/propertia/peta-satelit/kmz?proyek=Green+Hills')->assertOk();
        $this->assertSame('application/vnd.google-earth.kmz', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('.kmz', (string) $r->headers->get('Content-Disposition'));

        $jalur = tempnam(sys_get_temp_dir(), 'ekspor');
        file_put_contents($jalur, $r->getContent());
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($jalur) === true);
        $kml = (string) $zip->getFromName('doc.kml');
        $zip->close();

        $this->assertStringContainsString('<name>A-01</name>', $kml);
        $this->assertStringContainsString('#st-booking', $kml, 'A-01 berwarna status Booking.');
        $this->assertStringContainsString('#st-tersedia', $kml);
        $this->assertStringContainsString('<name>A-01 · 90 m²</name>', $kml, 'Marka kode dan luas tertulis sebagai placemark titik.');
        $this->assertStringContainsString(Peta::warnaKml(Katalog::WARNA_KAVLING['Booking'], 0.62), $kml);
        $this->assertStringContainsString('<Folder><name>Taman</name>', $kml);

        // Unggah ulang hasil ekspor: marka dilewati, kategori terbaca kembali.
        $this->post('/propertia/peta-satelit', ['proyek' => 'Green Hills', 'ganti' => 1, 'berkas' => new UploadedFile($jalur, 'ekspor.kmz', null, null, true)])->assertSessionHasNoErrors();
        $this->assertSame(3, P\Peta::count());
        $this->assertSame('Taman', P\Peta::where('nama', 'Taman Tengah')->value('kategori'));
        $this->assertSame('A-01', P\Peta::where('nama', 'A-01')->value('kavling'));

        $gj = $this->get('/propertia/peta-satelit/geojson?proyek=Green+Hills')->assertOk()->json();
        $this->assertSame('FeatureCollection', $gj['type']);
        $this->assertCount(3, $gj['features']);
    }

    public function test_ganti_peta_hanya_menghapus_fitur_proyek_itu(): void
    {
        $u = $this->pengguna();
        $berkas = fn () => $this->kmz($this->kml('<Placemark><name>A-01</name>'.$this->kmlPoligon($this->geometri('A-01')).'</Placemark>'));
        $this->actingAs($u)->post('/propertia/peta-satelit', ['berkas' => $berkas(), 'proyek' => 'Bukit Asri'])->assertSessionHasNoErrors();
        $this->post('/propertia/peta-satelit', ['berkas' => $berkas(), 'proyek' => 'Green Hills'])->assertSessionHasNoErrors();
        $this->post('/propertia/peta-satelit', ['berkas' => $berkas(), 'proyek' => 'Green Hills', 'ganti' => 1])->assertSessionHasNoErrors();

        $this->assertSame(1, P\Peta::where('proyek', 'Green Hills')->count());
        $this->assertSame(1, P\Peta::where('proyek', 'Bukit Asri')->count());
    }

    public function test_fitur_peta_dirapikan_lewat_formulir_tanpa_kehilangan_geometri(): void
    {
        $u = $this->pengguna('pengelola');
        $this->actingAs($u)->post('/propertia/data/peta', ['nama' => 'Manual', 'kategori' => 'Kavling'])->assertSessionHasErrors('modul');
        $this->post('/propertia/peta-satelit', ['berkas' => $this->kmz($this->kml('<Placemark><name>Blok X</name>'.$this->kmlPoligon($this->geometri('A-01')).'</Placemark>'))])
            ->assertSessionHasNoErrors();
        $f = P\Peta::firstOrFail();
        $geo = $f->geojson;

        $this->kavling('A-01');
        $this->put("/propertia/data/peta/{$f->id}", ['nama' => 'A-01', 'kategori' => 'Kavling', 'kavling' => 'a-01'])->assertSessionHasNoErrors();
        $f->refresh();
        $this->assertSame($geo, $f->geojson, 'Geometri tidak ada di formulir, jadi tidak pernah ikut tersimpan kosong.');
        $this->assertSame('A-01', $f->kavling);

        $this->get('/propertia/peta-kavling')->assertInertia(fn (Assert $p) => $p
            ->where('modul.tambahDi.slug', 'peta-satelit')
            ->where('modul.kolom', fn ($k) => !collect($k)->contains('k', 'geojson'))
            ->where('baris.0', fn ($b) => !collect($b)->has('geojson')));
    }

    public function test_foto_kegiatan_tertutup_per_perusahaan_dan_terhapus_bersama_barisnya(): void
    {
        Storage::fake('local');
        $u = $this->pengguna();
        $this->actingAs($u)->post('/propertia/galeri', [
            'foto' => [UploadedFile::fake()->createWithContent('cor-1.png', $this->png()), UploadedFile::fake()->createWithContent('cor-2.png', $this->png(300, 220))],
            'tanggal' => '2026-12-01', 'judul' => 'Pengecoran pondasi Blok C', 'kategori' => 'Progres Konstruksi', 'jenis' => 'Foto Lapangan',
            'publikasi' => 'Boleh', 'proyek' => 'Green Hills', 'kavling' => 'c-04',
        ])->assertSessionHasNoErrors()->assertSessionHas('ok');

        $foto = P\Foto::orderBy('id')->get();
        $this->assertCount(2, $foto);
        $this->assertSame('C-04', $foto[0]->kavling);
        $this->assertSame([240, 200], [$foto[0]->lebar, $foto[0]->tinggi]);
        Storage::disk('local')->assertExists($foto[0]->foto);

        $url = '/berkas/ppf/'.$foto[0]->id;
        $this->get('/propertia/galeri')->assertInertia(fn (Assert $p) => $p->has('foto', 2)->where('foto.1.url', fn ($v) => str_ends_with((string) $v, $url)));
        $this->get($url)->assertOk();

        $lain = Company::create(['name' => 'PT Pesaing']);
        $this->actingAs($this->pengguna('pengelola', $lain))->get($url)->assertNotFound();

        $this->actingAs($this->pengguna('pengelola'))->delete('/propertia/data/foto/'.$foto[0]->id)->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($foto[0]->foto);
        $this->assertSame(1, P\Foto::count());
    }

    public function test_unggah_foto_menolak_svg_dan_formulir_tambah_biasa(): void
    {
        Storage::fake('local');
        $u = $this->pengguna();
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="400"><script>alert(1)</script></svg>');
        $this->actingAs($u)->post('/propertia/galeri', ['foto' => [$svg], 'tanggal' => '2026-12-01', 'judul' => 'X', 'kategori' => 'Event & Komunitas',
            'jenis' => 'Foto Lapangan', 'publikasi' => 'Boleh'])->assertSessionHasErrors('foto.0');
        $this->post('/propertia/data/foto', ['tanggal' => '2026-12-01', 'judul' => 'Tanpa berkas', 'kategori' => 'Lainnya', 'jenis' => 'Foto Lapangan', 'publikasi' => 'Boleh'])
            ->assertSessionHasErrors('modul');
        $this->assertSame(0, P\Foto::count());
    }

    public function test_studio_hanya_menawarkan_foto_berizin_publikasi(): void
    {
        $data = ['company_id' => $this->c->id, 'tanggal' => '2026-11-30', 'kategori' => 'Serah Terima Kunci', 'jenis' => 'Foto Lapangan', 'foto' => 'contoh/propertia/fasad-rumah.jpg'];
        P\Foto::create($data + ['judul' => 'Serah terima A-03', 'publikasi' => 'Internal']);
        P\Foto::create($data + ['judul' => 'Open house', 'publikasi' => 'Boleh']);
        $this->kavling('A-01');
        P\TipeRumah::create(['company_id' => $this->c->id, 'nama' => 'Type 36/72', 'proyek' => 'Green Hills', 'luas_tanah' => 72, 'luas_bangunan' => 36,
            'kamar_tidur' => 2, 'kamar_mandi' => 1, 'harga_dasar' => 465_000_000, 'status' => 'Aktif']);
        P\Proyek::create(['company_id' => $this->c->id, 'nama' => 'Green Hills', 'kota' => 'Balikpapan']);
        P\Bank::create(['company_id' => $this->c->id, 'nama' => 'Bank BTN', 'bunga' => 7.25, 'status' => 'Aktif']);

        $this->actingAs($this->pengguna())->get('/propertia/studio-iklan')->assertInertia(fn (Assert $p) => $p
            ->has('foto', 1)->where('foto.0.judul', 'Open house')->where('foto.0.url', fn ($v) => str_ends_with((string) $v, '/contoh/propertia/fasad-rumah.jpg'))
            ->where('tipe.0.nama', 'Type 36/72')->where('tipe.0.tersedia', 1)->where('tipe.0.harga', 465_000_000)
            ->where('tipe.0.angsuran', \App\Support\Propertia\Hitung::angsuran(465_000_000 * 0.9, 7.25, 240))
            ->where('infoProyek.kota', 'Balikpapan')->where('bunga', 7.25));
    }

    public function test_konten_iklan_menghitung_ctr(): void
    {
        $this->actingAs($this->pengguna())->post('/propertia/data/iklan', [
            'tanggal' => '2026-12-02', 'judul' => 'Site plan Green Hills', 'saluran' => 'LinkedIn', 'templat' => 'Site Plan', 'status' => 'Tayang',
            'tayangan' => 4820, 'klik' => 131, 'lead' => 6, 'caption' => "19 dari 42 kavling masih tersedia.\n\n#GreenHills",
        ])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(2.72, P\Iklan::firstOrFail()->ctr, 0.001);

        $this->post('/propertia/data/iklan', ['tanggal' => '2026-12-02', 'judul' => 'Draf', 'saluran' => 'LinkedIn', 'templat' => 'Bukan Templat', 'status' => 'Draft'])
            ->assertSessionHasErrors('templat');
    }

    public function test_admin_tanpa_perusahaan_terpilih_tidak_mengganti_peta_siapa_pun(): void
    {
        $lain = Company::create(['name' => 'PT Lain']);
        P\Peta::create(['company_id' => $lain->id, 'nama' => 'A-01', 'kategori' => 'Kavling', 'proyek' => 'Green Hills',
            'geojson' => json_encode($this->geometri('A-01'))]);
        $admin = User::factory()->create(['company_id' => null, 'is_admin' => true]);

        $this->actingAs($admin)->post('/propertia/peta-satelit', ['proyek' => 'Green Hills', 'ganti' => 1,
            'berkas' => $this->kmz($this->kml('<Placemark><name>A-02</name>'.$this->kmlPoligon($this->geometri('A-02')).'</Placemark>'))])
            ->assertSessionHasErrors('berkas');
        $this->assertSame(1, P\Peta::withoutGlobalScopes()->count(), 'Peta perusahaan lain tidak tersentuh.');
    }

    public function test_pemantau_tidak_dapat_mengunggah(): void
    {
        Storage::fake('local');
        $this->actingAs($this->pengguna('pemantau'));
        $this->post('/propertia/peta-satelit', ['berkas' => $this->kmz($this->kml('<Placemark><name>A-01</name>'.$this->kmlPoligon($this->geometri('A-01')).'</Placemark>'))])->assertForbidden();
        $this->post('/propertia/galeri', ['foto' => [UploadedFile::fake()->createWithContent('a.png', $this->png())], 'tanggal' => '2026-12-01', 'judul' => 'X',
            'kategori' => 'Lainnya', 'jenis' => 'Foto Lapangan', 'publikasi' => 'Boleh'])->assertForbidden();
        $this->get('/propertia/peta-satelit')->assertOk()->assertInertia(fn (Assert $p) => $p->where('izin.tambah', false));
    }

    public function test_site_plan_contoh_mengikuti_luas_tanah_data_contoh(): void
    {
        $lebar = ['A' => 72, 'B' => 90, 'C' => 105, 'D' => 120];
        $jumlah = ['A' => 12, 'B' => 12, 'C' => 10, 'D' => 8];
        $kav = collect(Peta::contoh())->where('kategori', 'Kavling');
        $this->assertCount(42, $kav);

        $selisih = [];
        foreach ($kav as $f) {
            [$blok, $nomor] = explode('-', $f['kavling']);
            $data = $lebar[$blok] + ((int) $nomor === 1 || (int) $nomor === $jumlah[$blok] ? 18 : 0);
            if (abs((float) Peta::selisih(Peta::luasM2($f['geometri']), $data)) > Peta::AMBANG_SELISIH) $selisih[] = $f['kavling'];
        }
        $this->assertSame(['B-12'], $selisih, 'Hanya B-12 yang sengaja terukur berbeda dari datanya.');

        $batas = collect(Peta::contoh())->firstWhere('kategori', 'Batas Kawasan');
        $this->assertEqualsWithDelta(42_000, Peta::luasM2($batas['geometri']), 150, 'Batas kawasan sesuai luas lahan proyek contoh.');
    }
}
