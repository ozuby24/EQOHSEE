<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Pusat "Panduan": tulisan praktik keselamatan, kesehatan kerja, dan
 * lingkungan tambang yang dapat dibaca siapa pun, tanpa akun dan tanpa
 * JavaScript.
 *
 * ── MENGAPA ADA ──
 *
 * Seluruh nilai aplikasi ini ada di balik login, dan halaman depannya
 * baru terbaca setelah bundel Vue dijalankan. Bagi perayap, situs ini
 * hampir tidak punya isi: satu halaman pemasaran, satu halaman harga,
 * dan dua halaman masuk. Itulah yang dinilai AdSense sebagai "konten
 * tanpa manfaat" (low value content). Tulisan di sini memberi situs isi
 * yang benar-benar dibaca: server menggambar HTML-nya utuh, dan setiap
 * tulisan dapat dipakai pembaca tanpa membeli apa pun.
 *
 * ── BENTUK ──
 *
 * Satu tulisan = satu berkas Markdown di resources/panduan/<slug>.md
 * dengan front matter sederhana (lihat urai()). Berkas, bukan tabel:
 * tulisan ikut ditinjau dan dirilis bersama kode, dan tidak ada layar
 * admin tambahan yang harus dijaga. Menambah tulisan berarti menambah
 * satu berkas; sitemap, indeks, dan tulisan terkait mengikutinya sendiri.
 *
 * Berkas yang rusak TIDAK menjatuhkan seluruh pusat: ia dilewati dan
 * dicatat di galat(). Tes PanduanTest memastikan daftar itu kosong,
 * jadi berkas rusak tertangkap sebelum rilis, bukan oleh pembaca.
 */
final class Panduan
{
    /**
     * Kategori, berurutan seperti tampil di indeks.
     *
     * @var array<string, array{0: string, 1: string}> kunci => [nama, uraian]
     */
    public const KATEGORI = [
        'keselamatan-kerja' => [
            'Keselamatan kerja',
            'Mengendalikan bahaya di lapangan: urutan pengendalian risiko, analisis pekerjaan, izin kerja, isolasi energi, pekerjaan di ketinggian, pengangkatan, dan lalu lintas tambang.',
        ],
        'kesehatan-kerja' => [
            'Kesehatan kerja',
            'Kelelahan, kebisingan, dan debu. Bahaya yang merusak tubuh perlahan dan sering baru terlihat bertahun-tahun kemudian.',
        ],
        'investigasi-dan-kinerja' => [
            'Investigasi, pelaporan, dan angka kinerja',
            'Mencari akar masalah, membuat laporan bahaya yang ditindaklanjuti, dan membaca frequency rate serta severity rate tanpa tertipu angkanya.',
        ],
        'sistem-manajemen' => [
            'Sistem manajemen',
            'SMKP Minerba dan tanggap darurat: cara membuat sistem tertulis benar-benar dipakai di lapangan.',
        ],
        'lingkungan-dan-energi' => [
            'Lingkungan dan energi',
            'Reklamasi dan pascatambang, inventarisasi emisi gas rumah kaca, dan manajemen energi berbasis ISO 50001.',
        ],
    ];

    /** Batas bawah yang dijaga tes: tulisan lebih tipis dari ini bukan tulisan. */
    public const KATA_MINIMUM = 800;

    private static ?array $memo = null;

    /** @var array<string, string> slug => sebab berkas dilewati */
    private static array $galat = [];

    public static function folder(): string
    {
        return resource_path('panduan');
    }

    /**
     * Seluruh tulisan, urut menurut kategori lalu urutan lalu judul.
     *
     * @return list<array<string, mixed>>
     */
    public static function semua(): array
    {
        if (self::$memo !== null) return self::$memo;

        self::$galat = [];
        $hasil = [];

        foreach (glob(self::folder().'/*.md') ?: [] as $berkas) {
            $slug = basename($berkas, '.md');

            try {
                $hasil[$slug] = self::muat($berkas, $slug);
            } catch (\Throwable $e) {
                self::$galat[$slug] = $e->getMessage();
                logger()->warning("Panduan: {$slug}.md dilewati: ".$e->getMessage());
            }
        }

        $kategori = array_flip(array_keys(self::KATEGORI));
        uasort($hasil, fn (array $a, array $b) => [$kategori[$a['kategori']], $a['urutan'], $a['judul']]
            <=> [$kategori[$b['kategori']], $b['urutan'], $b['judul']]);

        return self::$memo = array_values($hasil);
    }

    /** Berkas yang dilewati beserta sebabnya; harus kosong. */
    public static function galat(): array
    {
        self::semua();

        return self::$galat;
    }

    /** Lupakan hasil baca (dipakai tes yang mengganti isi folder). */
    public static function lupakan(): void
    {
        self::$memo = null;
        self::$galat = [];
    }

    /** @return array<string, mixed>|null */
    public static function cari(string $slug): ?array
    {
        foreach (self::semua() as $a) {
            if ($a['slug'] === $slug) return $a;
        }

        return null;
    }

    /**
     * Tulisan dikelompokkan per kategori, urut seperti KATEGORI.
     *
     * @return list<array{kunci:string, nama:string, uraian:string, tulisan:list<array<string,mixed>>}>
     */
    public static function perKategori(): array
    {
        $kelompok = [];
        foreach (self::KATEGORI as $kunci => [$nama, $uraian]) {
            $tulisan = array_values(array_filter(self::semua(), fn ($a) => $a['kategori'] === $kunci));
            if ($tulisan === []) continue;
            $kelompok[] = compact('kunci', 'nama', 'uraian', 'tulisan');
        }

        return $kelompok;
    }

    /**
     * Tulisan terkait: sekategori lebih dulu, lalu yang lain.
     *
     * @return list<array<string, mixed>>
     */
    public static function terkait(array $a, int $jumlah = 3): array
    {
        $lain = array_values(array_filter(self::semua(), fn ($x) => $x['slug'] !== $a['slug']));
        usort($lain, fn ($x, $y) => ($y['kategori'] === $a['kategori']) <=> ($x['kategori'] === $a['kategori']));

        return array_slice($lain, 0, $jumlah);
    }

    /** Tanggal pembaruan terakhir di antara seluruh tulisan (untuk sitemap). */
    public static function pembaruanTerakhir(): ?CarbonImmutable
    {
        $tanggal = array_map(fn ($a) => $a['diperbarui'], self::semua());

        return $tanggal === [] ? null : max($tanggal);
    }

    public static function alamat(array $a): string
    {
        return route('panduan.artikel', ['slug' => $a['slug']]);
    }

    public static function tanggal(CarbonImmutable $t): string
    {
        return $t->locale('id')->translatedFormat('j F Y');
    }

    /**
     * Isi tulisan sebagai HTML, dipecah per bagian "##".
     *
     * Markdown mentah dari berkas kita sendiri, tetapi tetap disaring
     * (`html_input: strip`, tautan berbahaya ditolak): tulisan kelak dapat
     * ditulis orang lain, dan penyaringan yang baru dipasang sesudah ada
     * masalah tidak pernah terpasang tepat waktu.
     *
     * @return array{html:string, bagian:list<string>, daftarIsi:list<array{id:string,teks:string}>}
     */
    public static function render(array $a): array
    {
        $konverter = new GithubFlavoredMarkdownConverter([
            'html_input'         => 'strip',
            'allow_unsafe_links' => false,
        ]);

        $html = (string) $konverter->convert($a['isi']);

        $daftar = [];
        $dipakai = [];
        $html = preg_replace_callback('~<h([23])>(.*?)</h\1>~su', function (array $m) use (&$daftar, &$dipakai): string {
            $teks = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $dasar = Str::limit(Str::slug($teks, '-', 'id'), 60, '') ?: 'bagian';
            $id = $dasar;
            for ($i = 2; isset($dipakai[$id]); $i++) $id = $dasar.'-'.$i;
            $dipakai[$id] = true;

            if ($m[1] === '2') $daftar[] = ['id' => $id, 'teks' => $teks];

            return '<h'.$m[1].' id="'.$id.'">'.$m[2].'</h'.$m[1].'>';
        }, $html) ?? $html;

        /* Tabel digulir di dalam wadahnya sendiri, dapat difokuskan dengan
           papan ketik, supaya tabel lebar tidak menggeser seluruh halaman. */
        $html = preg_replace(
            '~<table>(.*?)</table>~su',
            '<div class="pb-tabel" role="region" aria-label="Tabel" tabindex="0"><table>$1</table></div>',
            $html,
        ) ?? $html;

        $bagian = preg_split('~(?=<h2 )~u', $html, -1, PREG_SPLIT_NO_EMPTY) ?: [$html];

        return ['html' => $html, 'bagian' => $bagian, 'daftarIsi' => $daftar];
    }

    /**
     * Data terstruktur satu tulisan: Article dan BreadcrumbList.
     *
     * Hanya yang benar dan terlihat di halaman: judul, uraian, tanggal,
     * penerbit. Tanpa penulis perorangan karangan, tanpa peringkat.
     *
     * @return list<array<string, mixed>>
     */
    public static function dataTerstruktur(array $a): array
    {
        $dasar = rtrim((string) config('app.url'), '/');
        $url = self::alamat($a);

        $penerbit = [
            '@type' => 'Organization',
            'name'  => Seo::NAMA,
            'url'   => $dasar,
            'logo'  => ['@type' => 'ImageObject', 'url' => $dasar.'/brand/eqohsee-icon-512.png'],
        ];

        return [
            [
                '@context'         => 'https://schema.org',
                '@type'            => 'Article',
                'headline'         => Str::limit($a['judul'], 110, ''),
                'description'      => $a['ringkas'],
                'datePublished'    => $a['terbit']->toDateString(),
                'dateModified'     => $a['diperbarui']->toDateString(),
                'inLanguage'       => 'id-ID',
                'articleSection'   => $a['kategoriNama'],
                'wordCount'        => $a['kata'],
                'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $url],
                'author'           => ['@type' => 'Organization', 'name' => 'Redaksi '.Seo::NAMA, 'url' => $dasar],
                'publisher'        => $penerbit,
                'image'            => [$dasar.'/brand/og-eqohsee.jpg'],
            ],
            self::remahRoti([
                ['Beranda', $dasar.'/'],
                ['Panduan', route('panduan.indeks')],
                [$a['judul'], $url],
            ]),
        ];
    }

    /**
     * BreadcrumbList schema.org dari pasangan [nama, alamat].
     *
     * @param  list<array{0:string,1:string}>  $jejak
     * @return array<string, mixed>
     */
    public static function remahRoti(array $jejak): array
    {
        $butir = [];
        foreach ($jejak as $i => [$nama, $alamat]) {
            $butir[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $nama, 'item' => $alamat];
        }

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $butir];
    }

    /* ───────────────────────── pembacaan berkas ───────────────────────── */

    /** @return array<string, mixed> */
    private static function muat(string $berkas, string $slug): array
    {
        if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            throw new \RuntimeException('nama berkas harus huruf kecil, angka, dan tanda hubung');
        }

        $mentah = str_replace("\r\n", "\n", (string) file_get_contents($berkas));
        if (! preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $mentah, $m)) {
            throw new \RuntimeException('front matter (--- ... ---) tidak ditemukan');
        }

        $meta = self::urai($m[1]);
        $isi = trim($m[2]);

        foreach (['judul', 'ringkas', 'kategori', 'terbit'] as $wajib) {
            if (! is_string($meta[$wajib] ?? null) || trim($meta[$wajib]) === '') {
                throw new \RuntimeException("isian '{$wajib}' kosong");
            }
        }

        if (! isset(self::KATEGORI[$meta['kategori']])) {
            throw new \RuntimeException("kategori '{$meta['kategori']}' tidak dikenal");
        }

        $terbit = self::tanggalBerkas($meta['terbit'], 'terbit');
        $diperbarui = self::tanggalBerkas($meta['diperbarui'] ?? $meta['terbit'], 'diperbarui');

        $modul = [];
        foreach ((array) ($meta['modul'] ?? []) as $baris) {
            [$nama, $ket] = array_pad(array_map('trim', explode('|', (string) $baris, 2)), 2, '');
            if ($nama === '' || $ket === '') throw new \RuntimeException("isian modul '{$baris}' harus berbentuk 'Nama | keterangan'");
            $modul[] = ['nama' => $nama, 'ket' => $ket];
        }

        $kata = self::hitungKata($isi);

        return [
            'slug'         => $slug,
            'judul'        => trim($meta['judul']),
            'ringkas'      => trim($meta['ringkas']),
            'kategori'     => $meta['kategori'],
            'kategoriNama' => self::KATEGORI[$meta['kategori']][0],
            'terbit'       => $terbit,
            'diperbarui'   => $diperbarui,
            'urutan'       => (int) ($meta['urutan'] ?? 100),
            'modul'        => $modul,
            'rujukan'      => array_values(array_map('strval', (array) ($meta['rujukan'] ?? []))),
            'isi'          => $isi,
            'kata'         => $kata,
            'waktuBaca'    => max(1, (int) ceil($kata / 200)),
        ];
    }

    private static function tanggalBerkas(mixed $nilai, string $kolom): CarbonImmutable
    {
        if (! is_string($nilai) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai)) {
            throw new \RuntimeException("isian '{$kolom}' harus berbentuk TTTT-BB-HH");
        }

        $t = CarbonImmutable::parse($nilai)->startOfDay();
        if ($t->format('Y-m-d') !== $nilai) throw new \RuntimeException("tanggal '{$kolom}' tidak ada di kalender");

        return $t;
    }

    /**
     * Front matter: `kunci: nilai`, dan daftar dengan butir `  - isi`.
     *
     * Sengaja bukan YAML penuh. Hanya dua bentuk itu yang dibutuhkan, dan
     * pengurai penuh berarti satu paket lagi yang harus dijaga demi
     * tujuh kunci.
     *
     * @return array<string, string|list<string>>
     */
    public static function urai(string $teks): array
    {
        $hasil = [];
        $kunci = null;

        foreach (preg_split('/\n/', $teks) ?: [] as $baris) {
            if (trim($baris) === '') continue;

            if ($kunci !== null && preg_match('/^\s+-\s+(.*)$/', $baris, $x)) {
                $hasil[$kunci][] = self::tanpaKutip($x[1]);
                continue;
            }

            if (preg_match('/^([a-z_]+):\s*(.*)$/', $baris, $x)) {
                $kunci = $x[1];
                $hasil[$kunci] = $x[2] === '' ? [] : self::tanpaKutip($x[2]);
            }
        }

        return $hasil;
    }

    private static function tanpaKutip(string $nilai): string
    {
        $nilai = trim($nilai);

        if (strlen($nilai) >= 2 && in_array($nilai[0], ['"', "'"], true) && str_ends_with($nilai, $nilai[0])) {
            return substr($nilai, 1, -1);
        }

        return $nilai;
    }

    /** Hitung kata pada teks Markdown: tanpa tanda baca, tabel, dan sintaks. */
    public static function hitungKata(string $markdown): int
    {
        $polos = strip_tags((string) preg_replace('/[`*_>#|\-\[\]\(\)]/', ' ', $markdown));

        return preg_match_all('/[\p{L}\p{N}]+(?:[\'’][\p{L}]+)?/u', $polos);
    }
}
