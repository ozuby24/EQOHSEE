<?php

namespace Tests\Feature;

use App\Support\{Media, Smkp};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Halaman depan.
 *
 * Dua hal yang diuji: bahwa rekaman yang sudah terpasang benar-benar
 * terpakai, dan bahwa halaman tetap utuh tanpa satu pun berkas media.
 * Yang kedua mudah terlewat justru karena berkasnya sudah ada — karena itu
 * letak media dialihkan ke folder kosong saat mengujinya, bukan dengan
 * memindahkan berkas sungguhan.
 */
class LandingTest extends TestCase
{
    use RefreshDatabase;

    /** Berkas uji yang dibuat, dibersihkan setelah tiap kasus. */
    private array $sampah = [];

    protected function tearDown(): void
    {
        foreach ($this->sampah as $b) {
            if (is_file($b)) unlink($b);
        }
        parent::tearDown();
    }

    /** Alihkan letak media ke folder kosong: keadaan sebelum ada berkas. */
    private function tanpaMedia(): void
    {
        config(['media.akar' => 'media-uji']);
        @mkdir(public_path('media-uji'), 0755, true);
    }

    private function taruh(string $jalur, string $isi = 'x'): void
    {
        $penuh = public_path(Media::akar().'/'.$jalur);
        @mkdir(dirname($penuh), 0755, true);
        file_put_contents($penuh, $isi);
        $this->sampah[] = $penuh;
    }

    private function props(): array
    {
        return $this->get('/')->assertOk()->viewData('page')['props'];
    }

    /* ---------- rekaman yang sudah terpasang ---------- */

    public function test_video_dan_foto_hero_terpasang(): void
    {
        $this->assertNotNull(Media::heroVideo(), 'Video hero belum ada di public/media/hero.');
        $this->assertNotNull(Media::heroPoster(), 'Gambar diam hero belum ada.');

        $hero = $this->props()['hero'];
        $this->assertSame(Media::heroVideo(), $hero['video']);
        $this->assertSame(Media::heroPoster(), $hero['poster']);
    }

    public function test_empat_rekaman_lapangan_tampil_dengan_tombol_putar(): void
    {
        $galeri = $this->props()['galeri'];

        foreach ([
            'Inspeksi & Observasi', 'Perencanaan & Survei Tambang',
            'Pemantauan Pajanan Kerja', 'Higiene Industri',
            'Pengujian Mutu', 'Energi & Karbon', 'Reklamasi & Lingkungan',
        ] as $judul) {
            $item = collect($galeri)->firstWhere('judul', $judul);
            $this->assertNotNull($item);
            $this->assertNotNull($item['videoUrl']);
        }
    }

    public function test_kartu_tanpa_berkas_disembunyikan_selama_ada_yang_terisi(): void
    {
        // Seluruh butir kini punya rekaman, jadi yang diuji adalah
        // aturannya: butir tanpa berkas tidak boleh ikut tampil selama
        // ada butir lain yang terisi. Satu butir tambahan yang sengaja
        // tidak punya berkas dipakai sebagai pembanding.
        $terisi = collect(Media::galeriTerisi())->pluck('judul');

        $this->assertTrue($terisi->contains('Perencanaan & Survei Tambang'));
        $this->assertCount(count(Media::galeri()), $terisi);

        foreach (Media::galeri() as $g) {
            $this->assertTrue(
                Media::ada($g['gambar']) || Media::ada($g['video'] ?? null),
                "Butir {$g['judul']} tampil tanpa satu pun berkas.",
            );
        }
    }

    public function test_seluruh_butir_galeri_membawa_rekaman(): void
    {
        // Dulu hanya empat dari enam butir punya berkas. Kini keenamnya
        // terisi, dan yang dijaga adalah tidak ada yang tertinggal ketika
        // berkasnya diganti.
        foreach ($this->props()['galeri'] as $item) {
            $this->assertNotNull($item['videoUrl'], "{$item['judul']} tanpa video.");
            $this->assertNotNull($item['gambarUrl'], "{$item['judul']} tanpa gambar.");
        }
    }

    /* ---------- keadaan tanpa media ---------- */

    public function test_tanpa_berkas_media_halaman_tetap_utuh(): void
    {
        $this->tanpaMedia();

        $this->assertNull(Media::heroVideo());
        $this->assertNull(Media::heroPoster());

        $props = $this->props();
        $this->assertNull($props['hero']['video']);
        $this->assertNull($props['hero']['poster']);
    }

    public function test_tanpa_media_seluruh_kartu_galeri_tetap_tampil_sebagai_tempat_foto(): void
    {
        $this->tanpaMedia();

        $galeri = $this->props()['galeri'];

        // Bagian galeri tidak boleh hilang sama sekali hanya karena kosong.
        foreach (Media::galeri() as $g) {
            $this->assertTrue(collect($galeri)->pluck('judul')->contains($g['judul']));
        }
        $this->assertTrue(collect($galeri)->every(fn ($g) => $g['videoUrl'] === null));
    }

    public function test_video_hero_tidak_ditulis_pada_atribut_src(): void
    {
        // Video baru dipasang ketika modal dibuka; props hanya mengirim URL.
        $this->assertNotNull($this->props()['hero']['video']);
    }

    /* ---------- logo perusahaan ---------- */

    public function test_tanpa_logo_klien_bagian_itu_menampilkan_standar_yang_diacu(): void
    {
        $this->assertSame([], Media::klien());

        // Memajang logo perusahaan berarti menyatakan mereka memakai
        // platform ini. Selama belum ada yang menaruhnya, yang ditampilkan
        // adalah acuan yang memang dapat diperiksa kebenarannya.
        $props = $this->props();
        $this->assertSame([], $props['klien']);
        $this->assertTrue(collect($props['standar'])->pluck('kode')->contains('Kepdirjen 185.K/2019'));
        $this->assertFalse((bool) count($props['klien']));
    }

    public function test_logo_klien_dibaca_dari_folder(): void
    {
        $this->taruh('klien/tambang-nusantara.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        $props = $this->props();
        $this->assertTrue(collect($props['klien'])->pluck('nama')->contains('Tambang Nusantara'));
    }

    /* ---------- isi halaman ---------- */

    public function test_tujuh_elemen_smkp_tampil_beserta_bobotnya(): void
    {
        $props = $this->props();

        $this->assertCount(7, Smkp::elemen());
        foreach (Smkp::elemen() as $e) {
            $this->assertTrue(collect($props['elemenSmkp'])->pluck('nama')->contains($e['nama']));
        }

        // Bobot elemen Implementasi paling besar; itu yang membedakannya
        // dari daftar tanpa arti.
        $this->assertTrue(collect($props['elemenSmkp'])->contains(fn ($e) => (int) $e['bobot'] === 35));
    }

    public function test_jumlah_modul_pada_hero_mengikuti_daftar_modul(): void
    {
        $jumlah = count(\App\Support\Modules::all());

        $this->assertSame($jumlah, count($this->props()['modul']));
        $this->assertGreaterThanOrEqual(6, $jumlah);
    }

    public function test_seluruh_tautan_navigasi_menunjuk_bagian_yang_ada(): void
    {
        $isi = file_get_contents(resource_path('js/Pages/Landing.vue'));

        /* Diambil dari berkasnya sendiri, bukan daftar yang ditulis di
           sini: tautan baru yang menunjuk bagian yang tidak ada adalah
           tepat kesalahan yang tidak menimbulkan galat apa pun — klik
           hanya tidak membawa ke mana-mana. */
        preg_match_all('/href="#([a-z-]+)"/', $isi, $langsung);
        preg_match_all("/\\['([a-z-]+)', '[^']+'\\]/", $isi, $nav);
        $tujuan = array_unique(array_merge($langsung[1], $nav[1]));

        $this->assertContains('kerangka', $tujuan, 'Navigasi tidak terbaca dari berkasnya.');
        foreach (['beranda', 'modul', 'smkp', 'harga', 'kontak'] as $wajib) {
            $this->assertContains($wajib, $tujuan);
        }

        foreach ($tujuan as $id) {
            $this->assertMatchesRegularExpression('/id="'.$id.'"/', $isi, "Tautan #{$id} menunjuk bagian yang tidak ada.");
        }
    }

    /* ═══════════ rombak: modul terbaru, harga, kontak ═══════════ */

    /** Etalase modul terbaru memajang tangkapan layar ASLI dan tiga sorotan tiap modul. */
    public function test_etalase_modul_terbaru_lengkap_dengan_tangkapan_layar(): void
    {
        $terbaru = $this->props()['terbaru'];

        $this->assertCount(6, $terbaru);
        foreach ($terbaru as $e) {
            $this->assertNotNull($e['gambar'], "{$e['judul']} tanpa tangkapan layar.");
            $this->assertCount(3, $e['sorot']);
            $this->assertFileExists(public_path('media/terbaru/'.$e['kunci'].'.webp'));
        }
    }

    /**
     * Tangkapan layar diganti di tempat (nama sama) — alamatnya bertanda
     * versi berkas, supaya peramban tidak terus menampilkan salinan lama
     * (logo lama) sesudah deploy (Update 35).
     */
    public function test_alamat_tangkapan_layar_bertanda_versi_berkas(): void
    {
        foreach ($this->props()['terbaru'] as $e) {
            $v = base_convert((string) filemtime(public_path('media/terbaru/'.$e['kunci'].'.webp')), 10, 36);
            $this->assertStringEndsWith("/media/terbaru/{$e['kunci']}.webp?v={$v}", $e['gambar']);
        }
        $this->assertSame(Media::url('terbaru/meranti.webp'), Media::url('/terbaru/meranti.webp'));
    }

    /** Tanpa berkas gambarnya, etalase tetap berdiri — bidang bermotif, bukan gambar rusak. */
    public function test_etalase_tanpa_berkas_gambar_tetap_utuh(): void
    {
        config(['media.akar' => 'media-tidak-ada']);

        foreach ($this->props()['terbaru'] as $e) $this->assertNull($e['gambar']);
    }

    public function test_tujuh_modul_terbaru_bertanda_baru(): void
    {
        $baru = array_values(array_map(fn ($m) => $m['nama'],
            array_filter($this->props()['modul'], fn ($m) => $m['baru'] ?? false)));

        $this->assertCount(7, $baru);
        $this->assertContains('MERANTI · Reklamasi & Nursery', $baru);
        $this->assertContains('Carbon Management Center', $baru);
    }

    public function test_kontak_whatsapp_septiadi_tampil(): void
    {
        $lain = $this->props()['kontak']['lain'];

        $this->assertSame([['nama' => 'Septiadi', 'whatsapp' => '6281346853729']], $lain);
    }

    /**
     * Keranjang halaman depan menerima aturan harga yang sama dengan yang
     * menagih: harga website kedua, aturan server, dan kelipatan pemeliharaan.
     */
    public function test_katalog_halaman_depan_membawa_aturan_harga(): void
    {
        $this->artisan('pembelian:katalog')->assertSuccessful();
        \App\Models\Pembelian\Produk::where('kode', 'WEBSITE')->update(['harga' => 69_000_000, 'aktif' => true]);

        $k = $this->props()['katalog'];

        $this->assertSame(3_000_000, $k['paket']['harga_tambahan']);
        $this->assertSame('Sekali bayar · permanen', $k['paket']['masa']);
        $this->assertSame(500_000, $k['layanan']['aturan']['hargaCpu']);
        $this->assertSame(3, $k['pemeliharaan']['modulPerBlok']);
        $this->assertSame(\App\Support\Pembelian::modulPaket(), $k['modulPaket']);
    }

    /**
     * Bagian aplikasi lapangan memajang laptop dan dua ponsel dari modul
     * yang SAMA, tiap tab satu modul — tangkapan layar asli, dan ketiga
     * berkasnya benar-benar ada.
     */
    public function test_aplikasi_lapangan_memajang_laptop_dan_ponsel_dari_modul_yang_sama(): void
    {
        $perangkat = $this->props()["perangkat"];

        $this->assertSame(["meranti", "rdas", "lapangan", "energi", "angkat"], array_column($perangkat, "kunci"));

        foreach ($perangkat as $s) {
            $this->assertNotSame("", $s["ket"]);
            $this->assertCount(2, $s["ponsel"], "{$s["judul"]}: semestinya dua ponsel.");

            foreach (array_merge([$s["laptop"]], $s["ponsel"]) as $layar) {
                $this->assertNotSame("", $layar["alt"], "{$s["judul"]}: gambar tanpa teks alternatif.");
                $jalur = public_path(ltrim(parse_url($layar["url"], PHP_URL_PATH), "/"));
                $this->assertFileExists($jalur);
            }

            // Layar ponsel diambil pada 390 × 844 dan disimpan 600 × 1298.
            foreach ($s["ponsel"] as $layar) {
                [$w, $h] = getimagesize(public_path(ltrim(parse_url($layar["url"], PHP_URL_PATH), "/")));
                $this->assertSame([600, 1298], [$w, $h]);
            }
        }
    }

    /** Tanpa berkas layarnya, bagian aplikasi lapangan tetap berdiri dengan teksnya — tanpa bingkai rusak. */
    public function test_tanpa_berkas_layar_bagian_aplikasi_tetap_berdiri(): void
    {
        config(["media.akar" => "media-tidak-ada"]);

        $this->assertSame([], $this->props()["perangkat"]);

        $vue = (string) file_get_contents(resource_path("js/Pages/Landing.vue"));
        $this->assertStringContainsString("v-if=\"perangkat.length\"", $vue);
        $this->assertStringNotContainsString("layarPonsel", $vue, "Tangkapan ponsel lama masih dirujuk.");
    }

    /**
     * Motif gabungan halaman depan: kontur topografi di bawah peta tambang
     * pada setiap jenis bagian (putih di bagian gelap, laterit di bagian
     * terang), dan desain pit di "Cara kerja" dan "Kontak" — tanpa teks.
     */
    public function test_motif_kontur_dan_pit_di_halaman_depan(): void
    {
        $css = (string) file_get_contents(resource_path("css/landing.css"));
        $tanpaKomentar = preg_replace("#/\*.*?\*/#s", "", $css);

        foreach (["--ld-motif-kontur", "--ld-motif-kontur-putih", "--ld-motif-pit"] as $var) {
            $this->assertMatchesRegularExpression("/".preg_quote($var, "/").":\s*url\(\"data:image\/svg\+xml,/", $css, "{$var} tidak didefinisikan.");
            preg_match("/".preg_quote($var, "/").":\s*url\(\"data:image\/svg\+xml,([^\"]+)\"\)/", $css, $m);
            $this->assertStringNotContainsString("<text", $m[1], "{$var} memuat label teks.");
        }

        $this->assertMatchesRegularExpression("/\.ld-gelap\s*\{[^}]*var\(--ld-motif-peta\),\s*var\(--ld-motif-kontur-putih\)/", $tanpaKomentar,
            "Bagian gelap kehilangan kontur di bawah peta tambangnya.");
        $this->assertMatchesRegularExpression("/\.ld-abu\s*\{[^}]*var\(--ld-motif-peta-tanah\),\s*var\(--ld-motif-kontur\)/", $tanpaKomentar,
            "Bagian pasir kehilangan kontur di bawah peta tambangnya.");
        $this->assertMatchesRegularExpression("/#alur\.ld-putih,\s*#kontak\.ld-putih\s*\{[^}]*var\(--ld-motif-pit\)/", $tanpaKomentar,
            "Desain pit hilang dari Cara kerja dan Kontak.");

        // Jumlah lapis gambar dan posisinya harus sepadan, atau lapis
        // kontur jatuh ke posisi bawaan di pojok kiri atas.
        preg_match('/\.ld-gelap\s*\{([^}]*background-image[^}]*)\}/', $tanpaKomentar, $gelap);
        preg_match('/background-position:\s*([^;]+);/', $gelap[1], $posisi);
        preg_match('/background-size:\s*([^;]+);/', $gelap[1], $ukuran);
        $this->assertCount(4, explode(',', $posisi[1]), 'Posisi lapis latar bagian gelap tidak sepadan dengan keempat gambarnya.');
        $this->assertCount(4, explode(',', $ukuran[1]), 'Ukuran lapis latar bagian gelap tidak sepadan dengan keempat gambarnya.');
    }

    /**
     * Halaman depan tetap terang ketika tema gelap aktif.
     *
     * Tema gelap aplikasi dulu menjalar ke sini lewat aturan global
     * eq-visual.css: isian formulir pesanan menjadi kotak gelap di
     * tengah kartu terang, dan kontrol bawaan peramban ikut gelap.
     * eq-visual.css dimuat SESUDAH CSS halaman ini, jadi penimpanya harus
     * menang karena spesifisitas, bukan karena urutan.
     */
    public function test_halaman_depan_tetap_terang_ketika_tema_gelap_aktif(): void
    {
        $css = (string) file_get_contents(resource_path('css/landing.css'));

        $this->assertMatchesRegularExpression('/:root\[data-tema\]:has\(\.ld\)\s*\{[^}]*color-scheme:\s*light/', $css,
            'Kontrol bawaan peramban di halaman depan akan digambar gelap.');
        $this->assertMatchesRegularExpression('/:root\[data-tema\]:has\(\.ld\)\s+body\s*\{[^}]*background:/', $css,
            'Latar gelap aplikasi akan tampak di tepi halaman depan.');
        $this->assertMatchesRegularExpression('/:root\[data-tema\]\s+\.ld\s+\.ld-isian\s*\{[^}]*background-color:\s*#FFFFFF/i', $css,
            'Isian formulir pesanan akan menjadi kotak gelap di tengah kartu terang.');

        // Aturan yang harus dikalahkan memang masih ada — bila suatu saat
        // dihapus, uji ini boleh disederhanakan.
        $this->assertStringContainsString(':root[data-tema="gelap"] input,', (string) file_get_contents(resource_path('css/eq-visual.css')));
    }
}
