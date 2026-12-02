<?php

namespace Tests\Feature;

use App\Models\{Company, User};
use App\Models\Crocolie as C;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Crocolie Garage — galeri produk dan studio iklan (Update 37).
 *
 * Yang dijaga: foto hanya untuk SKU milik perusahaan sendiri, urutannya
 * bertambah per SKU, foto sisi Depan yang diunggah memenuhi syarat tayang
 * AC-08 (tanpa tautan foto), dan Studio Iklan hanya menawarkan barang
 * berfoto yang masih dapat dibeli.
 */
class CrocolieIklanTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 09:00:00');
        $this->c = Company::create(['name' => 'Crocolie Garage']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pengguna(?string $peran = 'admin', ?Company $c = null): User
    {
        return User::factory()->create(['company_id' => ($c ?? $this->c)->id, 'crocolie_role' => $peran]);
    }

    private function barang(string $sku, string $status = 'Draf', array $lain = [], ?Company $c = null): C\Produk
    {
        return C\Produk::create($lain + ['company_id' => ($c ?? $this->c)->id, 'sku' => $sku, 'nama' => "Barang $sku", 'kategori' => 'Atasan',
            'grade' => 'A', 'ukuran_label' => 'M', 'ukuran_cm' => 'lebar dada 50', 'harga' => 150_000, 'status' => $status]);
    }

    private function png(int $w = 240, int $h = 300): string
    {
        $baris = str_repeat("\x00".str_repeat("\xF2\xB8\xCB", $w), $h);
        $potong = fn (string $t, string $d) => pack('N', strlen($d)).$t.$d.pack('N', crc32($t.$d));

        return "\x89PNG\r\n\x1a\n".$potong('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)).$potong('IDAT', gzcompress($baris)).$potong('IEND', '');
    }

    private function unggah(string $sku, string $sisi, int $n = 1): \Illuminate\Testing\TestResponse
    {
        $foto = [];
        for ($i = 0; $i < $n; $i++) $foto[] = UploadedFile::fake()->createWithContent("foto-$i.png", $this->png());

        return $this->post('/crocolie/galeri', ['produk' => $sku, 'jenis' => $sisi, 'foto' => $foto]);
    }

    public function test_halaman_galeri_dan_studio_terbuka(): void
    {
        $this->actingAs($this->pengguna('pemilik'));
        $this->get('/crocolie/galeri')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Crocolie/Galeri')->has('produk', 0));
        $this->get('/crocolie/studio-iklan')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Crocolie/Studio')->has('produk', 0)->has('grade', 4));
        foreach (['foto-produk' => 'foto', 'konten-iklan' => 'iklan'] as $slug => $kunci) {
            $this->get('/crocolie/'.$slug)->assertOk()->assertInertia(fn (Assert $p) => $p->component('Aplikasi/Modul')->where('modul.kunci', $kunci));
        }
    }

    public function test_foto_hanya_untuk_sku_sendiri_dan_urutannya_bertambah(): void
    {
        Storage::fake('local');
        $this->barang('CRG-0001');
        $lain = Company::create(['name' => 'Toko Sebelah']);
        $this->barang('CRG-0999', 'Draf', [], $lain);

        $this->actingAs($this->pengguna());
        $this->unggah('crg-0001', 'Depan', 2)->assertSessionHasNoErrors()->assertSessionHas('ok');
        $this->unggah('CRG-0001', 'Cacat')->assertSessionHasNoErrors();
        $this->unggah('CRG-0999', 'Depan')->assertSessionHasErrors('produk');

        $foto = C\Foto::orderBy('id')->get();
        $this->assertSame([1, 2, 3], $foto->pluck('urutan')->all());
        $this->assertSame(['CRG-0001'], $foto->pluck('produk')->unique()->values()->all());
        $this->assertSame([240, 300], [$foto[0]->lebar, $foto[0]->tinggi]);

        $this->get('/crocolie/galeri')->assertInertia(fn (Assert $p) => $p->has('produk', 1)->has('produk.0.foto', 3)
            ->where('produk.0.foto.0.jenis', 'Depan')->where('produk.0.foto.2.jenis', 'Cacat'));
        $this->get('/berkas/crf/'.$foto[0]->id)->assertOk();
        $this->actingAs($this->pengguna('pemilik', $lain))->get('/berkas/crf/'.$foto[0]->id)->assertNotFound();
    }

    public function test_foto_depan_unggahan_memenuhi_syarat_tayang(): void
    {
        Storage::fake('local');
        $p = $this->barang('CRG-0002', 'Draf', ['grade' => 'B', 'catatan_cacat' => 'Pudar ringan di bahu.']);
        $u = $this->pengguna();
        $isi = ['sku' => 'CRG-0002', 'nama' => 'Kemeja Flanel', 'grade' => 'B', 'catatan_cacat' => 'Pudar ringan di bahu.', 'ukuran_label' => 'L',
            'ukuran_cm' => 'lebar dada 55', 'harga' => 135_000, 'status' => 'Tersedia'];

        $this->actingAs($u)->put("/crocolie/data/produk/{$p->id}", $isi)->assertSessionHasErrors(['foto_depan', 'foto_cacat']);
        $this->unggah('CRG-0002', 'Depan')->assertSessionHasNoErrors();
        $this->put("/crocolie/data/produk/{$p->id}", $isi)->assertSessionHasErrors('foto_cacat')->assertSessionDoesntHaveErrors('foto_depan');
        $this->unggah('CRG-0002', 'Tekstur')->assertSessionHasNoErrors();
        $this->put("/crocolie/data/produk/{$p->id}", $isi)->assertSessionHasNoErrors();
        $this->assertSame('Tersedia', $p->refresh()->status);
    }

    public function test_studio_menawarkan_barang_berfoto_yang_masih_dijual(): void
    {
        $foto = fn (string $sku, string $sisi, string $berkas) => C\Foto::create(['company_id' => $this->c->id, 'produk' => $sku, 'jenis' => $sisi, 'urutan' => 1,
            'foto' => "contoh/crocolie/$berkas.webp", 'lebar' => 800, 'tinggi' => 1000]);
        $this->barang('CRG-0010', 'Tersedia');
        $this->barang('CRG-0011', 'Terjual');
        $this->barang('CRG-0012', 'Tersedia');
        $foto('CRG-0010', 'Belakang', 'baby-tee-pink');
        $foto('CRG-0010', 'Depan', 'blus-gingham-pita');
        $foto('CRG-0011', 'Depan', 'windbreaker-navy');
        C\Drop::create(['company_id' => $this->c->id, 'nama' => 'Sweater Weather', 'nomor' => 8, 'rilis' => '2026-12-05 19:00:00', 'tayang' => 'Ya']);

        $this->actingAs($this->pengguna())->get('/crocolie/studio-iklan')->assertInertia(fn (Assert $p) => $p
            ->has('produk', 1)->where('produk.0.sku', 'CRG-0010')->where('produk.0.jumlahFoto', 2)
            ->where('produk.0.foto', fn ($v) => str_ends_with((string) $v, '/contoh/crocolie/blus-gingham-pita.webp'))
            ->where('drop.0.nama', 'Sweater Weather')->where('drop.0.akanDatang', true));
    }

    public function test_konten_iklan_crocolie_dan_hapus_foto(): void
    {
        Storage::fake('local');
        $this->barang('CRG-0020');
        $u = $this->pengguna();
        $this->actingAs($u)->post('/crocolie/data/iklan', ['tanggal' => '2026-12-02', 'judul' => 'Drop #8', 'saluran' => 'LinkedIn', 'templat' => 'Drop Baru',
            'status' => 'Tayang', 'tayangan' => 2210, 'klik' => 96, 'pesanan' => 5])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(4.34, C\Iklan::firstOrFail()->ctr, 0.001);

        $this->unggah('CRG-0020', 'Depan')->assertSessionHasNoErrors();
        $f = C\Foto::firstOrFail();
        $this->post('/crocolie/data/foto', ['produk' => 'CRG-0020', 'jenis' => 'Depan'])->assertSessionHasErrors('modul');
        $this->delete("/crocolie/data/foto/{$f->id}")->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($f->foto);

        $this->actingAs($this->pengguna('pemantau'));
        $this->unggah('CRG-0020', 'Depan')->assertForbidden();
    }
}
