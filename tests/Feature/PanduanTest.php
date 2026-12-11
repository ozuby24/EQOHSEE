<?php

namespace Tests\Feature;

use App\Models\Pengaturan;
use App\Support\Panduan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Anggota\BantuAnggota;
use Tests\TestCase;

/**
 * Panduan, halaman kepercayaan, dan iklan di halaman bacaan
 * (PASANG Update 46).
 *
 * Latar: AdSense menolak eqohsee.id dengan alasan "konten tanpa manfaat".
 * Penyebabnya ada di kode, bukan di akun: seluruh nilai situs berada di
 * balik login, halaman depannya baru terbaca setelah bundel Vue berjalan,
 * dan satu-satunya halaman yang dapat dibaca perayap hanya halaman
 * pemasaran, harga, dan dua formulir. Yang dijaga di sini adalah perbaikannya,
 * supaya tidak surut diam-diam:
 *
 *   - ada cukup tulisan, cukup panjang, dan setiap berkasnya terbaca;
 *   - tulisan dan halaman kepercayaan tiba utuh dari SATU permintaan HTTP,
 *     tanpa JavaScript;
 *   - iklan hanya di tulisan, bertanda "Iklan", jauh di bawah layar pertama,
 *     dan tidak pernah di halaman pemasaran, kepercayaan, atau formulir;
 *   - tidak ada tautan mati dan tidak ada alamat publik yang tertutup robots;
 *   - berkas verifikasi Monetag (/sw.js) ada di akar situs.
 *
 * Seluruh uji membaca HTML MENTAH dari tanggapan, seperti perayap.
 */
class PanduanTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    private const SKRIP = 'pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-6858235159169781';

    /** Halaman bacaan terbuka selain tulisan. */
    private const HALAMAN = ['/panduan', '/tentang', '/hubungi-kami', '/kebijakan-redaksi', '/syarat-layanan'];

    /** Halaman hukum yang bertata letak sendiri (hukum/tata). */
    private const HUKUM = ['/kebijakan-privasi', '/privacy-policy'];

    /* ───────────────────────── pembantu ───────────────────────── */

    private function html(string $alamat): string
    {
        return $this->get($alamat)->assertOk()->getContent();
    }

    /** @return list<string> */
    private function alamatTulisan(): array
    {
        return array_map(fn (array $a) => '/panduan/'.$a['slug'], Panduan::semua());
    }

    /** Cloud + domain yang diizinkan + satu nomor unit, seperti JaringanIklanTest. */
    private function siapkanIklan(): void
    {
        $this->siapkanCloud();
        config([
            'anggota.iklan.adsense.domain' => 'localhost',
            'anggota.iklan.adsense.slot'   => '1234567890',
        ]);
    }

    private function csp($res): string
    {
        return (string) $res->headers->get('Content-Security-Policy');
    }

    /** @return list<array<string, mixed>> */
    private function dataTerstruktur(string $html): array
    {
        preg_match_all('~<script type="application/ld\+json"[^>]*>(.*?)</script>~s', $html, $m);

        $hasil = [];
        foreach ($m[1] as $json) {
            $blok = json_decode($json, true);
            $this->assertIsArray($blok, 'JSON-LD tidak dapat dibaca: '.substr($json, 0, 120));
            $hasil[] = $blok;
        }

        return $hasil;
    }

    private function blokJenis(array $blok, string $jenis): ?array
    {
        foreach ($blok as $b) {
            if (($b['@type'] ?? null) === $jenis) return $b;
        }

        return null;
    }

    /** Memanggil Panduan::muat() (privat) pada berkas sementara. */
    private function muat(string $isi, string $slug = 'contoh-tulisan'): array
    {
        $berkas = tempnam(sys_get_temp_dir(), 'pnd');
        file_put_contents($berkas, $isi);

        try {
            return (new \ReflectionMethod(Panduan::class, 'muat'))->invoke(null, $berkas, $slug);
        } finally {
            @unlink($berkas);
        }
    }

    private function assertDitolak(string $isi, string $sebab, string $slug = 'contoh-tulisan'): void
    {
        try {
            $this->muat($isi, $slug);
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString($sebab, $e->getMessage());

            return;
        }

        $this->fail("Berkas yang salah diterima (seharusnya ditolak karena: $sebab).");
    }

    /* ───────────────────────── berkas tulisan ───────────────────────── */

    public function test_tidak_ada_berkas_tulisan_yang_rusak(): void
    {
        $this->assertSame([], Panduan::galat(),
            'Ada berkas di resources/panduan yang dilewati; pembaca tidak akan pernah melihatnya.');
    }

    public function test_cukup_tulisan_dan_setiap_kategori_terisi(): void
    {
        $this->assertGreaterThanOrEqual(14, count(Panduan::semua()),
            'Situs penerbit yang hanya punya segelintir tulisan adalah persis yang dinilai kurang isi.');

        $kunci = array_column(Panduan::perKategori(), 'kunci');
        $this->assertSame(array_keys(Panduan::KATEGORI), $kunci, 'Ada kategori tanpa satu pun tulisan.');

        $jumlah = array_sum(array_map(fn ($k) => count($k['tulisan']), Panduan::perKategori()));
        $this->assertSame(count(Panduan::semua()), $jumlah, 'Ada tulisan yang tidak muncul di kategori mana pun.');
    }

    public function test_setiap_tulisan_cukup_panjang_dan_rapi(): void
    {
        $slug = $judul = $ringkas = [];

        foreach (Panduan::semua() as $a) {
            $s = $a['slug'];

            $this->assertGreaterThanOrEqual(Panduan::KATA_MINIMUM, $a['kata'], "$s terlalu pendek untuk disebut tulisan.");
            $this->assertLessThanOrEqual(70, mb_strlen($a['judul']), "Judul $s terpotong di hasil pencarian.");
            $this->assertGreaterThanOrEqual(80, mb_strlen($a['ringkas']), "Ringkasan $s terlalu pendek untuk cuplikan.");
            $this->assertLessThanOrEqual(170, mb_strlen($a['ringkas']), "Ringkasan $s terpotong di hasil pencarian.");
            $this->assertGreaterThanOrEqual(3, count(Panduan::render($a)['daftarIsi']), "$s kurang bagian (h2).");
            $this->assertNotEmpty($a['rujukan'], "$s tidak menyebut rujukan.");
            $this->assertTrue($a['diperbarui']->gte($a['terbit']), "$s: tanggal pembaruan lebih awal dari tanggal terbit.");
            $this->assertTrue($a['terbit']->lte(now()), "$s: tanggal terbit di masa depan, dan sudah masuk sitemap.");

            $this->assertArrayNotHasKey($s, $slug);
            $this->assertNotContains($a['judul'], $judul, "Judul $s kembar dengan tulisan lain.");
            $this->assertNotContains($a['ringkas'], $ringkas, "Ringkasan $s kembar dengan tulisan lain.");

            $slug[$s] = true;
            $judul[] = $a['judul'];
            $ringkas[] = $a['ringkas'];
        }
    }

    public function test_tulisan_tidak_memakai_tanda_pisah_panjang(): void
    {
        $berkas = glob(Panduan::folder().'/*.md') ?: [];
        $this->assertNotEmpty($berkas);

        foreach ($berkas as $b) {
            $this->assertStringNotContainsString("\u{2014}", (string) file_get_contents($b),
                basename($b).' memuat tanda pisah panjang; pakai koma, titik dua, titik, atau kurung.');
        }
    }

    public function test_tautan_antartulisan_menunjuk_ke_tulisan_yang_ada(): void
    {
        foreach (Panduan::semua() as $a) {
            preg_match_all('~\]\(/panduan/([^)#\s]+)(?:#[^)]*)?\)~', $a['isi'], $m);

            foreach ($m[1] as $tujuan) {
                $this->assertNotNull(Panduan::cari($tujuan), "{$a['slug']} menautkan /panduan/$tujuan yang tidak ada.");
                $this->assertNotSame($a['slug'], $tujuan, "{$a['slug']} menautkan dirinya sendiri.");
            }
        }
    }

    public function test_berkas_yang_benar_terbaca_utuh(): void
    {
        $a = $this->muat("---\njudul: Contoh tulisan\nringkas: Ringkasan contoh.\nkategori: keselamatan-kerja\nterbit: 2026-01-05\n"
            ."modul:\n  - Hazard Report & Inspeksi | Pelaporan bahaya lapangan.\nrujukan:\n  - \"Peraturan contoh, Pasal 1.\"\n---\n\nSatu dua tiga empat lima.\n");

        $this->assertSame('contoh-tulisan', $a['slug']);
        $this->assertSame(5, $a['kata']);
        $this->assertSame(1, $a['waktuBaca']);
        $this->assertSame(100, $a['urutan'], 'Urutan bawaan berubah.');
        $this->assertSame('2026-01-05', $a['diperbarui']->toDateString(), 'Tanpa "diperbarui", tanggalnya mengikuti tanggal terbit.');
        $this->assertSame([['nama' => 'Hazard Report & Inspeksi', 'ket' => 'Pelaporan bahaya lapangan.']], $a['modul']);
        $this->assertSame(['Peraturan contoh, Pasal 1.'], $a['rujukan'], 'Tanda kutip di sekitar butir tidak dibuang.');
    }

    /**
     * Berkas yang salah harus ditolak dengan sebab yang menyebut isiannya,
     * supaya penulis tahu apa yang harus dibetulkan. Penolakan itu pula yang
     * membuat Panduan::semua() melewati berkas rusak tanpa menjatuhkan
     * seluruh pusat.
     */
    public function test_berkas_yang_salah_ditolak_dengan_sebab_yang_jelas(): void
    {
        $dasar = "judul: Contoh\nringkas: Ringkasan.\nkategori: keselamatan-kerja\nterbit: 2026-01-05\n";

        $this->assertDitolak("Tanpa pagar front matter.\n", 'front matter');
        $this->assertDitolak("---\n".str_replace('judul: Contoh', 'judul: ', $dasar)."---\nIsi.", "'judul' kosong");
        $this->assertDitolak("---\n".str_replace('keselamatan-kerja', 'tidak-ada', $dasar)."---\nIsi.", 'tidak dikenal');
        $this->assertDitolak("---\n".str_replace('2026-01-05', '5-1-2026', $dasar)."---\nIsi.", 'TTTT-BB-HH');
        $this->assertDitolak("---\n".str_replace('2026-01-05', '2026-02-30', $dasar)."---\nIsi.", 'tidak ada di kalender');
        $this->assertDitolak("---\n{$dasar}modul:\n  - Tanpa pemisah\n---\nIsi.", "'Nama | keterangan'");
        $this->assertDitolak("---\n{$dasar}---\nIsi.", 'huruf kecil', 'Contoh_Tulisan');
    }

    /* ───────────────────────── indeks dan tulisan ───────────────────────── */

    public function test_indeks_memuat_semua_tulisan_dalam_html_mentah(): void
    {
        $html = $this->html('/panduan');

        foreach (Panduan::semua() as $a) {
            $this->assertStringContainsString('href="'.Panduan::alamat($a).'"', $html, "{$a['slug']} tidak ditautkan dari indeks.");
            $this->assertStringContainsString(e($a['judul']), $html, "Judul {$a['slug']} tidak tercetak di indeks.");
        }

        foreach (Panduan::perKategori() as $k) {
            $this->assertStringContainsString('id="'.$k['kunci'].'"', $html, "Kategori {$k['kunci']} tanpa jangkar.");
            $this->assertStringContainsString(e($k['nama']), $html);
        }

        $blok = $this->dataTerstruktur($html);
        $this->assertNotNull($this->blokJenis($blok, 'BreadcrumbList'));
        $daftar = $this->blokJenis($blok, 'ItemList');
        $this->assertNotNull($daftar);
        $this->assertCount(count(Panduan::semua()), $daftar['itemListElement']);
    }

    public function test_setiap_tulisan_tiba_utuh_dari_satu_permintaan(): void
    {
        $dasar = rtrim((string) config('app.url'), '/');

        foreach (Panduan::semua() as $a) {
            $s = $a['slug'];
            $html = $this->html('/panduan/'.$s);

            $this->assertSame(1, substr_count($html, '<h1'), "$s: jumlah h1 bukan satu.");
            $this->assertStringContainsString('<h1>'.e($a['judul']).'</h1>', $html, "$s: judul tidak tercetak.");
            $this->assertStringContainsString('<title>'.e($a['judul']).' | EQOHSEE</title>', $html, "$s: <title> salah.");
            $this->assertStringContainsString('<meta name="description" content="'.e($a['ringkas']).'">', $html, "$s: meta description salah.");
            $this->assertStringContainsString('<link rel="canonical" href="'.$dasar.'/panduan/'.$s.'">', $html, "$s: canonical salah.");
            $this->assertStringContainsString('<meta property="og:type" content="article">', $html);
            $this->assertStringContainsString('<time datetime="'.$a['terbit']->toDateString().'">', $html, "$s: tanggal terbit tidak tampak.");
            $this->assertStringContainsString('Redaksi EQOHSEE', $html, "$s: tanpa nama penerbit tulisan.");
            $this->assertStringNotContainsString('{{', $html, "$s: sintaks Blade bocor ke keluaran.");

            /* Teks tulisan benar-benar ada di HTML, bukan hanya dijanjikan. */
            preg_match('~<article class="pb-baca">(.*?)</article>~s', $html, $isi);
            $this->assertNotEmpty($isi[1] ?? '', "$s: tubuh tulisan kosong.");
            $kata = preg_match_all('/[\p{L}\p{N}]+/u', strip_tags($isi[1]));
            $this->assertGreaterThanOrEqual(Panduan::KATA_MINIMUM, $kata, "$s: teks yang terlihat kurang dari batas minimum.");

            /* Daftar isi: setiap tautannya punya sasaran. */
            foreach (Panduan::render($a)['daftarIsi'] as $d) {
                $this->assertStringContainsString('href="#'.$d['id'].'"', $html, "$s: daftar isi kehilangan {$d['id']}.");
                $this->assertStringContainsString('id="'.$d['id'].'"', $html, "$s: bagian {$d['id']} tanpa jangkar.");
            }

            /* Data terstruktur hanya memuat yang tampak di halaman. */
            $blok = $this->dataTerstruktur($html);
            $artikel = $this->blokJenis($blok, 'Article');
            $this->assertNotNull($artikel, "$s: tanpa data terstruktur Article.");
            $this->assertSame($a['judul'], $artikel['headline']);
            $this->assertSame($a['terbit']->toDateString(), $artikel['datePublished']);
            $this->assertSame($a['kata'], $artikel['wordCount']);
            $this->assertSame('Organization', $artikel['author']['@type'], "$s: penulis perorangan yang tidak nyata.");
            $this->assertArrayNotHasKey('aggregateRating', $artikel);
            $this->assertArrayNotHasKey('review', $artikel);

            $remah = $this->blokJenis($blok, 'BreadcrumbList');
            $this->assertNotNull($remah, "$s: tanpa BreadcrumbList.");
            $this->assertCount(3, $remah['itemListElement']);
            $this->assertSame($a['judul'], end($remah['itemListElement'])['name']);

            /* Jalur ke tulisan lain dan ke etalase. */
            $this->assertStringContainsString('Tulisan lain', $html, "$s: tanpa tulisan terkait.");
            if (! empty($a['modul'])) {
                $this->assertStringContainsString('href="'.route('katalog.publik').'"', $html, "$s: kotak modul tanpa tautan ke harga.");
            }
        }
    }

    public function test_slug_tak_dikenal_dan_jalur_berbahaya_menghasilkan_404(): void
    {
        foreach (['/panduan/tidak-ada', '/panduan/HIERARKI-PENGENDALIAN-RISIKO', '/panduan/..%2F..%2F.env',
                  '/panduan/'.str_repeat('a', 300)] as $alamat) {
            $this->get($alamat)->assertNotFound();
        }
    }

    /* ───────────────────────── halaman kepercayaan ───────────────────────── */

    public function test_halaman_kepercayaan_ada_dan_berisi(): void
    {
        /* Batas bawah kata yang terlihat per halaman. Halaman kontak memang
           pendek; yang dijaga adalah isinya tidak merosot menjadi sepotong
           kalimat dan satu alamat surel. */
        foreach (['/tentang' => 250, '/hubungi-kami' => 120, '/kebijakan-redaksi' => 250, '/syarat-layanan' => 400] as $alamat => $minimum) {
            $html = $this->html($alamat);

            $teks = preg_match_all('/[\p{L}\p{N}]+/u', strip_tags((string) preg_replace('~<(script|style|nav|header|footer)\b.*?</\1>~s', '', $html)));
            $this->assertGreaterThanOrEqual($minimum, $teks, "$alamat terlalu tipis untuk halaman kepercayaan.");
        }

        $kontak = $this->html('/hubungi-kami');
        $this->assertStringContainsString((string) config('hukum.surel'), $kontak, 'Alamat surel privasi tidak tercetak.');
        $this->assertStringContainsString('id="koreksi"', $kontak, 'Tautan "Kirim koreksi" di setiap tulisan tidak punya sasaran.');

        $blok = $this->dataTerstruktur($kontak);
        $this->assertNotNull($this->blokJenis($blok, 'ContactPage'));
        $this->assertNotNull($this->blokJenis($this->dataTerstruktur($this->html('/tentang')), 'AboutPage'));
    }

    public function test_penyelenggara_dan_alamat_dicetak_hanya_bila_diisi(): void
    {
        foreach (['/tentang', '/hubungi-kami', '/syarat-layanan'] as $alamat) {
            $this->assertStringNotContainsString('PT Contoh Fiktif', $this->html($alamat));
        }

        config(['hukum.penyelenggara' => 'PT Contoh Fiktif Nusantara', 'hukum.alamat' => 'Jl. Contoh No. 1, Kota Fiktif']);

        $this->assertStringContainsString('PT Contoh Fiktif Nusantara', $this->html('/tentang'));

        $kontak = $this->html('/hubungi-kami');
        $this->assertStringContainsString('PT Contoh Fiktif Nusantara', $kontak);
        $this->assertStringContainsString('Jl. Contoh No. 1, Kota Fiktif', $kontak);
    }

    /* ───────────────────────── struktur, aksesibilitas, tautan ───────────────────────── */

    /**
     * Setiap halaman bacaan memenuhi dasar halaman utuh: bahasa, judul unik,
     * landmark, satu h1, urutan judul tanpa lompatan, ukuran gambar, nama
     * pada setiap navigasi, dan tanpa tanda pisah panjang.
     */
    public function test_setiap_halaman_bacaan_berstruktur_benar(): void
    {
        $judul = [];

        foreach (array_merge(self::HALAMAN, self::HUKUM, $this->alamatTulisan()) as $alamat) {
            $html = $this->html($alamat);

            $this->assertStringContainsString('<html lang="', $html, "$alamat: tanpa atribut lang.");
            $this->assertSame(1, substr_count($html, '<main'), "$alamat: jumlah <main> bukan satu.");
            $this->assertStringContainsString('id="isi"', $html, "$alamat: sasaran tautan lewati hilang.");
            $this->assertStringNotContainsString("\u{2014}", $html, "$alamat memuat tanda pisah panjang.");
            $this->assertDoesNotMatchRegularExpression('~user-scalable\s*=\s*no|maximum-scale~i', $html, "$alamat mengunci zoom.");

            preg_match('~<title>(.*?)</title>~s', $html, $t);
            $this->assertNotEmpty(trim($t[1] ?? ''), "$alamat: tanpa judul.");
            $kembar = $judul[$t[1]] ?? null;
            $this->assertNull($kembar, "$alamat: judul kembar dengan $kembar.");
            $judul[$t[1]] = $alamat;

            preg_match('~<meta name="description" content="([^"]*)"~', $html, $d);
            $this->assertGreaterThanOrEqual(70, strlen($d[1] ?? ''), "$alamat: uraian terlalu pendek.");
            $this->assertLessThanOrEqual(200, strlen($d[1] ?? ''), "$alamat: uraian terpotong di hasil pencarian.");

            preg_match_all('~<h([1-6])\b~', $html, $h);
            $tingkat = array_map('intval', $h[1]);
            $this->assertSame(1, $tingkat[0] ?? null, "$alamat: judul pertama bukan h1.");
            $this->assertSame(1, count(array_filter($tingkat, fn ($x) => $x === 1)), "$alamat: jumlah h1 bukan satu.");
            for ($i = 1; $i < count($tingkat); $i++) {
                $this->assertLessThanOrEqual($tingkat[$i - 1] + 1, $tingkat[$i],
                    "$alamat: tingkat judul melompat dari h{$tingkat[$i - 1]} ke h{$tingkat[$i]}.");
            }

            preg_match_all('~<img\b[^>]*>~', $html, $gambar);
            foreach ($gambar[0] as $g) {
                $this->assertMatchesRegularExpression('~\bwidth="\d+"~', $g, "$alamat: gambar tanpa lebar: $g");
                $this->assertMatchesRegularExpression('~\bheight="\d+"~', $g, "$alamat: gambar tanpa tinggi: $g");
                $this->assertStringContainsString(' alt=', $g, "$alamat: gambar tanpa alt: $g");
            }

            preg_match_all('~<nav\b[^>]*>~', $html, $nav);
            foreach ($nav[0] as $n) {
                $this->assertStringContainsString('aria-label=', $n, "$alamat: navigasi tanpa nama: $n");
            }
        }
    }

    /**
     * Tidak ada tautan mati di halaman bacaan: setiap tautan internal
     * menghasilkan 200, dan setiap jangkar (#bagian) ada di halaman sasarannya.
     * Tautan keluar hanya ke host yang memang dibutuhkan, dan selalu https:
     * wa.me (kontak penjualan) dan tiga alamat pengelolaan iklan yang wajib
     * disebut kebijakan privasi (setelan iklan Google, daftar mitra, pilihan
     * iklan berbasis minat).
     */
    public function test_tautan_di_halaman_bacaan_tidak_ada_yang_mati(): void
    {
        $dasar = rtrim((string) config('app.url'), '/');
        $hostKeluar = ['wa.me', 'adssettings.google.com', 'policies.google.com', 'www.aboutads.info', 'eqohsee.id'];
        $halaman = array_merge(self::HALAMAN, self::HUKUM, $this->alamatTulisan(), ['/', '/katalog']);

        /** @var array<string, string> $isi jalur => html */
        $isi = [];
        foreach ($halaman as $jalur) {
            $isi[$jalur] = $this->html($jalur);
        }

        foreach ($halaman as $asal) {
            preg_match_all('~<a\b[^>]*\bhref="([^"]*)"~', $isi[$asal], $m);

            foreach ($m[1] as $href) {
                $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5);

                if (str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:')) continue;

                if (str_starts_with($href, $dasar)) $href = substr($href, strlen($dasar)) ?: '/';
                $this->assertStringStartsNotWith('javascript:', $href);

                if (preg_match('~^https?://~', $href)) {
                    $this->assertStringStartsWith('https://', $href, "$asal menautkan alamat tanpa enkripsi: $href");
                    $this->assertContains(parse_url($href, PHP_URL_HOST), $hostKeluar, "$asal menautkan keluar ke host yang tidak dikenal: $href");

                    continue;
                }

                [$jalur, $jangkar] = array_pad(explode('#', $href, 2), 2, null);
                $jalur = $jalur === '' ? $asal : $jalur;

                if (! isset($isi[$jalur])) {
                    $isi[$jalur] = $this->get($jalur)->assertOk()->getContent();
                }

                if ($jangkar !== null && $jangkar !== '') {
                    $this->assertStringContainsString('id="'.$jangkar.'"', $isi[$jalur], "$asal menautkan #$jangkar yang tidak ada di $jalur.");
                }
            }
        }
    }

    public function test_halaman_hukum_memuat_tautan_ke_halaman_kepercayaan(): void
    {
        foreach (array_merge(self::HUKUM, ['/hapus-akun', '/delete-account']) as $alamat) {
            $html = $this->html($alamat);

            foreach (['/panduan', '/tentang', '/hubungi-kami', '/kebijakan-redaksi', '/syarat-layanan'] as $tujuan) {
                $this->assertMatchesRegularExpression('~href="[^"]*'.preg_quote($tujuan, '~').'"~', $html, "$alamat tanpa tautan ke $tujuan.");
            }
        }
    }

    /**
     * Halaman pemasaran digambar Vue, jadi tanpa JavaScript badannya kosong.
     * Ringkasan di dalam <noscript> memberi perayap dan pembaca tanpa
     * JavaScript sesuatu untuk dibaca; halaman masuk tidak memerlukannya.
     */
    public function test_ringkasan_tanpa_javascript_ada_di_halaman_pemasaran_saja(): void
    {
        foreach (['/', '/katalog'] as $alamat) {
            $html = $this->html($alamat);

            $this->assertSame(1, preg_match('~<noscript>(.*?)</noscript>~s', $html, $n), "$alamat tanpa ringkasan <noscript>.");
            $this->assertSame(1, substr_count($n[1], '<h1'), "$alamat: ringkasan tanpa satu h1.");
            foreach (['/panduan', '/tentang', '/hubungi-kami', '/kebijakan-privasi'] as $tujuan) {
                $this->assertStringContainsString('href="'.$tujuan.'"', $n[1], "$alamat: ringkasan tanpa tautan ke $tujuan.");
            }
        }

        foreach (['/login', '/register', '/forgot-password'] as $alamat) {
            $this->assertStringNotContainsString('memerlukan JavaScript', $this->html($alamat), "$alamat tidak perlu ringkasan <noscript>.");
        }
    }

    /* ───────────────────────── sitemap ───────────────────────── */

    public function test_sitemap_memuat_semua_halaman_bacaan_dan_tidak_memuat_formulir(): void
    {
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $dasar = rtrim((string) config('app.url'), '/');

        preg_match_all('~<loc>(.*?)</loc>~', $xml, $loc);
        $this->assertCount(8 + count(Panduan::semua()), $loc[1], 'Jumlah alamat di sitemap tidak sesuai: beranda, harga, indeks, tulisan, empat halaman kepercayaan, privasi.');
        $this->assertSame(count($loc[1]), count(array_unique($loc[1])), 'Ada alamat kembar di sitemap.');

        foreach (array_merge(['', '/katalog', '/panduan', '/tentang', '/hubungi-kami', '/kebijakan-redaksi', '/syarat-layanan', '/kebijakan-privasi'],
            $this->alamatTulisan()) as $jalur) {
            $this->assertContains($dasar.$jalur, $loc[1], "Sitemap tanpa $jalur.");
        }

        foreach (['/login', '/register', '/forgot-password'] as $jalur) {
            $this->assertNotContains($dasar.$jalur, $loc[1], "Sitemap memuat formulir $jalur.");
        }

        foreach (Panduan::semua() as $a) {
            $this->assertMatchesRegularExpression('~<loc>'.preg_quote(Panduan::alamat($a), '~').'</loc>\s*<lastmod>'.$a['diperbarui']->toDateString().'</lastmod>~',
                $xml, "{$a['slug']}: lastmod di sitemap bukan tanggal pembaruannya.");
        }
    }

    /* ───────────────────────── iklan di halaman bacaan ───────────────────────── */

    public function test_pengunjung_melihat_iklan_hanya_di_tulisan_bertanda_dan_jauh_di_bawah(): void
    {
        $this->siapkanIklan();

        foreach ($this->alamatTulisan() as $alamat) {
            $res = $this->get($alamat)->assertOk();
            $html = $res->getContent();

            $this->assertStringContainsString(self::SKRIP, $html, "$alamat: skrip AdSense tidak dimuat.");

            $unit = preg_match_all('~<ins class="adsbygoogle"~', $html);
            $kotak = preg_match_all('~<aside class="pb-iklan[^"]*" aria-label="Iklan">~', $html);
            $this->assertGreaterThanOrEqual(1, $unit, "$alamat: tanpa unit iklan.");
            $this->assertLessThanOrEqual(2, $unit, "$alamat: lebih dari dua unit per tulisan.");
            $this->assertSame($unit, $kotak, "$alamat: ada unit tanpa label \"Iklan\", atau label tanpa unit.");

            /* Iklan pertama tidak pernah di antara judul dan paragraf pertama:
               sudah ada bacaan yang berarti di atasnya. */
            $sebelum = substr($html, strpos($html, '<article class="pb-baca">'), strpos($html, '<aside class="pb-iklan') - strpos($html, '<article class="pb-baca">'));
            $this->assertGreaterThanOrEqual(2, substr_count($sebelum, '<h2'), "$alamat: iklan terlalu dekat dengan awal tulisan.");
            $this->assertGreaterThanOrEqual(200, preg_match_all('/[\p{L}\p{N}]+/u', strip_tags($sebelum)), "$alamat: kurang dari 200 kata di atas iklan pertama.");

            /* Skrip memakai nonce yang sama dengan CSP dokumen ini. */
            $csp = $this->csp($res);
            $this->assertStringContainsString("'strict-dynamic'", $csp);
            preg_match("/'nonce-([A-Za-z0-9+\/=_-]+)'/", $csp, $n);
            $this->assertStringContainsString('<script async nonce="'.$n[1].'" src="https://'.self::SKRIP, $html);
        }
    }

    public function test_halaman_selain_tulisan_tidak_pernah_memuat_iklan(): void
    {
        $this->siapkanIklan();

        foreach (array_merge(['/', '/katalog', '/login', '/register', '/forgot-password'], self::HALAMAN, self::HUKUM) as $alamat) {
            $res = $this->get($alamat)->assertOk();

            $this->assertStringNotContainsString(self::SKRIP, $res->getContent(), "$alamat memuat skrip AdSense.");
            $this->assertStringNotContainsString('class="adsbygoogle"', $res->getContent(), "$alamat memuat unit iklan.");
            $this->assertStringNotContainsString("'strict-dynamic'", $this->csp($res), "$alamat memakai CSP iklan yang longgar.");
        }
    }

    public function test_pembaca_berbayar_dan_admin_tidak_melihat_iklan_tetapi_akun_gratis_melihat(): void
    {
        $this->siapkanIklan();
        $alamat = $this->alamatTulisan()[0];

        foreach ([$this->pelanggan('SILVER'), $this->admin()] as $u) {
            $res = $this->actingAs($u)->get($alamat)->assertOk();

            $this->assertStringNotContainsString(self::SKRIP, $res->getContent());
            $this->assertStringNotContainsString('class="adsbygoogle"', $res->getContent());
            $this->assertStringNotContainsString("'strict-dynamic'", $this->csp($res));
        }

        $this->assertStringContainsString(self::SKRIP, $this->actingAs($this->bronze())->get($alamat)->getContent(),
            'Akun paket gratis sudah diberi tahu akan melihat iklan; di halaman terbuka pun berlaku sama.');
    }

    public function test_pengaturan_publik_dimatikan_menghapus_iklan_tetapi_bukti_kepemilikan_tetap(): void
    {
        $this->siapkanIklan();
        $alamat = $this->alamatTulisan()[0];
        $meta = '<meta name="google-adsense-account" content="ca-pub-6858235159169781">';

        $this->assertStringContainsString(self::SKRIP, $this->html($alamat));

        Pengaturan::simpan(['iklan.adsense.publik' => '0']);

        foreach ([$alamat, '/', '/panduan', '/tentang'] as $a) {
            $html = $this->html($a);
            $this->assertStringNotContainsString(self::SKRIP, $html, "$a masih memuat skrip setelah dimatikan.");
            $this->assertStringContainsString($meta, $html, "$a kehilangan meta kepemilikan situs.");
        }

        $this->get('/ads.txt')->assertOk()->assertSee('pub-6858235159169781', false);
    }

    public function test_kueri_pencarian_dan_host_lain_tidak_beriklan(): void
    {
        $this->siapkanIklan();
        $alamat = $this->alamatTulisan()[0];

        $this->assertStringNotContainsString(self::SKRIP, $this->html($alamat.'?cari=Budi'));

        config(['anggota.iklan.adsense.domain' => 'eqohsee.id']);
        $html = $this->html($alamat);
        $this->assertStringNotContainsString(self::SKRIP, $html);
        $this->assertStringNotContainsString('google-adsense-account', $html);
    }

    /**
     * Unit iklan memesan tingginya sebelum terisi supaya halaman tidak
     * bergeser saat iklan tiba (R-40), dan kotaknya disembunyikan bila
     * tidak terisi supaya tidak ada ruang kosong berlabel "Iklan".
     */
    public function test_ruang_iklan_dipesan_dan_kotak_kosong_disembunyikan(): void
    {
        $css = (string) file_get_contents(resource_path('css/publik.css'));

        $this->assertMatchesRegularExpression('~\.pb-iklan\s+ins\.adsbygoogle\s*\{[^}]*min-height:\s*\d+px~', $css);
        $this->assertMatchesRegularExpression('~\.pb-iklan:has\(ins\.adsbygoogle\[data-ad-status="unfilled"\]\)\s*\{[^}]*display:\s*none~', $css);
    }

    /* ───────────────────────── verifikasi Monetag ───────────────────────── */

    /**
     * Monetag meminta berkas /sw.js di akar situs sebagai bukti kepemilikan.
     * Berkasnya statis (dilayani server web, bukan Laravel), jadi yang dijaga
     * adalah bentuknya: ia harus tetap berkas dari Monetag, bukan skrip lain
     * yang kebetulan bernama sama dan akan berjalan di seluruh situs.
     */
    public function test_berkas_verifikasi_monetag_ada_di_akar_situs_dan_apa_adanya(): void
    {
        $berkas = public_path('sw.js');
        $this->assertFileExists($berkas, 'public/sw.js hilang; verifikasi Monetag gagal.');

        $isi = (string) file_get_contents($berkas);
        $this->assertLessThan(1024, strlen($isi), 'sw.js lebih besar dari berkas verifikasi; periksa isinya.');

        $this->assertSame(1, preg_match('~self\.options\s*=\s*(\{.*?\})\s*(?=self\.|importScripts)~s', $isi, $o), 'self.options tidak ditemukan.');
        $opsi = json_decode($o[1], true);
        $this->assertIsArray($opsi);
        $this->assertNotEmpty($opsi['domain'] ?? null);
        $this->assertIsInt($opsi['zoneId'] ?? null);

        $this->assertSame(1, preg_match("~importScripts\('https://([a-z0-9.-]+)/[^']*'\)~", $isi, $i), 'importScripts ke Monetag tidak ditemukan.');
        $this->assertSame($opsi['domain'], $i[1], 'importScripts menunjuk ke domain yang berbeda dari self.options.domain.');

        foreach (['eval(', 'fetch(', 'XMLHttpRequest', 'document.', 'localStorage'] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $isi, "sw.js memuat $terlarang; bukan berkas verifikasi apa adanya.");
        }
    }
}
