<?php

namespace App\Support\Propertia;

use App\Support\Meranti\Geo;
use RuntimeException;
use ZipArchive;

/**
 * Peta kavling PROPERTIA — batas kavling di atas citra satelit.
 *
 * Unggahan KMZ, KML, dan GeoJSON dibaca pembaca MERANTI (Geo::bacaBerkas):
 * KML tanpa DOCTYPE dan tanpa jaringan, KMZ dengan batas ukuran sesudah
 * dibuka. Yang khas PROPERTIA dikerjakan di sini: setiap placemark
 * dicocokkan dengan kode kavling ("A-01", "A01", "Kav A-1" menunjuk unit
 * yang sama), kategorinya ditebak dari namanya, dan luas poligonnya
 * dihitung dalam meter persegi — lalu dibandingkan dengan luas tanah di
 * data penjualan, karena selisih keduanya adalah sengketa yang menunggu
 * saat AJB.
 *
 * Ekspornya KMZ untuk Google Earth: poligon berwarna status, folder per
 * kategori, dan placemark titik berlabel "A-01 · 90 m²" — Google Earth
 * tidak menuliskan nama poligon di peta, hanya di daftar sampingnya.
 */
final class Peta
{
    /** Kata pada nama placemark yang menandai kategorinya. */
    private const KATA = [
        'Batas Kawasan' => ['batas', 'kawasan', 'boundary', 'delineasi', 'deliniasi', 'site plan', 'siteplan', 'lahan'],
        'Gerbang' => ['gerbang', 'gate', 'portal'],
        'Taman' => ['taman', 'rth', 'park', 'ruang hijau'],
        'Fasum' => ['fasum', 'fasos', 'masjid', 'mushola', 'musala', 'musholla', 'clubhouse', 'kolam', 'sekolah', 'playground', 'pos jaga', 'pos satpam'],
        'Jalan' => ['jalan', 'jln', 'jl ', 'jl.', 'road', 'street', 'boulevard', 'akses'],
    ];

    /** Selisih luas terukur terhadap luas tanah di data yang ditandai (%). */
    public const AMBANG_SELISIH = 3;

    /** Penanda placemark label buatan ekspor ini — dilewati saat diunggah ulang. */
    private const PENANDA_LABEL = 'label-luas';

    /**
     * Indeks pencocokan kode kavling: kunci normal => kode asli.
     *
     * @param iterable<string> $kode
     * @return array<string, string>
     */
    public static function indeksKode(iterable $kode): array
    {
        $indeks = [];
        foreach ($kode as $k) {
            $n = self::normal((string) $k);
            if ($n !== '' && !isset($indeks[$n])) $indeks[$n] = (string) $k;
        }

        return $indeks;
    }

    /**
     * "Kav. A-01", "a01", "A 1" → "A1". Kata kavling/kav/unit/no dibuang,
     * angka nol di depan dibuang, tanda baca dibuang.
     */
    public static function normal(string $nama): string
    {
        $s = mb_strtoupper(trim($nama));
        $s = (string) preg_replace('/\b(KAVLING|KAVELING|KAV|UNIT|NO|NOMOR|RUMAH)\b\.?/u', ' ', $s);
        $s = (string) preg_replace('/[^A-Z0-9]+/u', '', $s);

        return (string) preg_replace_callback('/\d+/', fn ($m) => (string) (int) $m[0], $s);
    }

    /** Kode kavling yang ditunjuk nama ini, atau null. @param array<string, string> $indeks */
    public static function cocokkan(?string $nama, array $indeks): ?string
    {
        if ($nama === null || trim($nama) === '') return null;

        return $indeks[self::normal($nama)] ?? null;
    }

    /**
     * Fitur berkas → baris propertia_peta (tanpa company_id dan user_id).
     *
     * @param list<array{props: array<string, mixed>, geometry: array<string, mixed>}> $fitur
     * @param array<string, string> $indeks indeksKode()
     * @return list<array<string, mixed>>
     */
    public static function keBaris(array $fitur, array $indeks, string $sumber, ?string $proyek): array
    {
        $keluar = [];
        $urut = 0;

        foreach ($fitur as $f) {
            $p = $f['props'];
            if (($p['eqohsee'] ?? null) === self::PENANDA_LABEL) continue;
            $g = $f['geometry'];
            $urut++;

            $nama = self::ambil($p, ['name', 'nama', 'kode', 'kode_kavling', 'kavling', 'label', 'blok']) ?? 'Fitur '.$urut;
            $kavling = self::cocokkan($nama, $indeks) ?? self::cocokkan(self::ambil($p, ['kode', 'kode_kavling', 'kavling', 'unit']), $indeks);

            $keluar[] = [
                'nama' => mb_substr($nama, 0, 150),
                'kategori' => self::kategori($nama, (string) $g['type'], $p, $kavling !== null),
                'kavling' => $kavling,
                'proyek' => $proyek !== null && $proyek !== '' ? mb_substr($proyek, 0, 150) : null,
                'luas' => self::luasM2($g),
                'sumber' => mb_substr($sumber, 0, 190),
                'keterangan' => ($d = self::ambil($p, ['description', 'keterangan', 'deskripsi'])) !== null ? mb_substr(strip_tags($d), 0, 1000) : null,
                'geojson' => json_encode($g, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
            ];
        }

        return $keluar;
    }

    /** @param array<string, mixed> $p */
    private static function kategori(string $nama, string $tipe, array $p, bool $tersambung): string
    {
        $tertulis = self::ambil($p, ['kategori', 'category', 'jenis']);
        if ($tertulis !== null) {
            foreach (Katalog::KATEGORI_PETA as $k) {
                if (mb_strtolower($k) === mb_strtolower($tertulis)) return $k;
            }
        }
        if ($tersambung) return 'Kavling';

        $kecil = ' '.mb_strtolower($nama).' ';
        foreach (self::KATA as $kategori => $kata) {
            foreach ($kata as $k) {
                if (str_contains($kecil, $k)) return $kategori;
            }
        }

        // "A-13", "C 07", "BLOK D-2": bentuk kode kavling yang belum ada di data — tetap kavling, belum tersambung.
        if ($tipe === 'Polygon' && preg_match('/^(BLOK\s*)?[A-Z]{1,3}\s*[-\/.]?\s*\d{1,3}[A-Z]?$/iu', trim($nama))) return 'Kavling';

        return 'Lainnya';
    }

    /** @param array<string, mixed> $p */
    private static function ambil(array $p, array $kunci): ?string
    {
        foreach ($kunci as $k) {
            foreach ($p as $pk => $v) {
                if (mb_strtolower((string) $pk) === $k && is_scalar($v) && trim((string) $v) !== '') return trim((string) $v);
            }
        }

        return null;
    }

    /** Luas poligon (cincin luar dikurangi lubang) dalam m²; null bagi garis dan titik. */
    public static function luasM2(array $g): ?int
    {
        if (($g['type'] ?? null) !== 'Polygon' || empty($g['coordinates'][0])) return null;

        $luas = Geo::luasHa($g['coordinates'][0]);
        foreach (array_slice($g['coordinates'], 1) as $lubang) $luas -= Geo::luasHa($lubang);

        return (int) round(max(0, $luas) * 10000);
    }

    /** Titik tengah sederhana (rerata simpul cincin luar) — tempat label. @return array{0: float, 1: float}|null */
    public static function pusat(array $g): ?array
    {
        $titik = match ($g['type'] ?? null) {
            'Polygon' => array_slice($g['coordinates'][0] ?? [], 0, -1) ?: ($g['coordinates'][0] ?? []),
            'LineString' => $g['coordinates'] ?? [],
            'Point' => [$g['coordinates'] ?? []],
            default => [],
        };
        $titik = array_filter($titik, fn ($t) => is_array($t) && count($t) >= 2);
        if (!$titik) return null;

        return [array_sum(array_column($titik, 0)) / count($titik), array_sum(array_column($titik, 1)) / count($titik)];
    }

    /** Selisih luas terukur terhadap data (%), null bila salah satunya kosong. */
    public static function selisih(?int $terukur, ?int $data): ?float
    {
        if (!$terukur || !$data) return null;

        return round(($terukur - $data) / $data * 100, 1);
    }

    /* ═══════════ ekspor KMZ ═══════════ */

    /**
     * Dokumen KML Google Earth.
     *
     * @param list<array{nama: string, kategori: string, kavling: ?string, luas: ?int, geometri: array, status?: ?string, tipe?: ?string, luas_tanah?: ?int, harga?: ?int}> $fitur
     */
    public static function kml(string $judul, array $fitur, string $catatan = ''): string
    {
        $x = fn (?string $s) => htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $h = fn (?string $s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

        $gaya = '';
        foreach (Katalog::WARNA_KAVLING as $status => $warna) {
            $gaya .= self::gaya('st-'.self::slug($status), $warna, 0.62, 'ffffffff', 1.6);
        }
        foreach (Katalog::WARNA_PETA as $kategori => $warna) {
            $isi = match ($kategori) { 'Batas Kawasan' => 0.0, 'Jalan' => 0.55, default => 0.5 };
            $garis = $kategori === 'Batas Kawasan' ? 'ffffffff' : self::warnaKml($warna, 1);
            $gaya .= self::gaya('kt-'.self::slug($kategori), $warna, $isi, $garis, $kategori === 'Batas Kawasan' ? 3 : 1.4);
        }
        $gaya .= self::gaya('kv-lain', '#94A3B8', 0.45, 'ffffffff', 1.4);
        $gaya .= '<Style id="label"><IconStyle><scale>0</scale></IconStyle><LabelStyle><color>ffffffff</color><scale>0.8</scale></LabelStyle></Style>';

        $folder = [];
        $label = '';
        foreach ($fitur as $f) {
            $g = $f['geometri'];
            $kategori = $f['kategori'] ?: 'Lainnya';
            $gayaId = $kategori === 'Kavling'
                ? (isset($f['status']) && isset(Katalog::WARNA_KAVLING[$f['status']]) ? 'st-'.self::slug($f['status']) : 'kv-lain')
                : 'kt-'.self::slug(isset(Katalog::WARNA_PETA[$kategori]) ? $kategori : 'Lainnya');

            $baris = array_filter([
                'Kategori' => $kategori,
                'Kavling' => $f['kavling'] ?? null,
                'Status' => $f['status'] ?? null,
                'Tipe' => $f['tipe'] ?? null,
                'Luas terukur' => $f['luas'] ? number_format($f['luas'], 0, ',', '.').' m²' : null,
                'Luas tanah (data)' => !empty($f['luas_tanah']) ? number_format($f['luas_tanah'], 0, ',', '.').' m²' : null,
                'Harga' => !empty($f['harga']) ? 'Rp '.number_format($f['harga'], 0, ',', '.') : null,
            ], fn ($v) => $v !== null && $v !== '');
            $html = implode('<br>', array_map(fn ($k, $v) => '<b>'.$h($k).'</b>: '.$h((string) $v), array_keys($baris), $baris));

            $data = '<ExtendedData>'
                .'<Data name="kategori"><value>'.$x($kategori).'</value></Data>'
                .(!empty($f['kavling']) ? '<Data name="kode"><value>'.$x($f['kavling']).'</value></Data>' : '')
                .(!empty($f['status']) ? '<Data name="status"><value>'.$x($f['status']).'</value></Data>' : '')
                .($f['luas'] ? '<Data name="luas_m2"><value>'.$f['luas'].'</value></Data>' : '')
                .'</ExtendedData>';

            $folder[$kategori] = ($folder[$kategori] ?? '').'<Placemark><name>'.$x($f['nama']).'</name><styleUrl>#'.$gayaId.'</styleUrl>'
                .'<description>'.$x($html).'</description>'.$data.self::geometriKml($g).'</Placemark>';

            if ($kategori !== 'Batas Kawasan' && $kategori !== 'Jalan' && ($p = self::pusat($g)) && $g['type'] !== 'Point') {
                $teks = ($f['kavling'] ?: $f['nama']).($f['luas'] ? ' · '.number_format($f['luas'], 0, ',', '.').' m²' : '');
                $label .= '<Placemark><name>'.$x($teks).'</name><styleUrl>#label</styleUrl>'
                    .'<ExtendedData><Data name="eqohsee"><value>'.self::PENANDA_LABEL.'</value></Data></ExtendedData>'
                    .'<Point><coordinates>'.self::xy($p).',0</coordinates></Point></Placemark>';
            }
        }

        $urutan = array_merge(['Batas Kawasan', 'Jalan', 'Taman', 'Fasum', 'Kavling', 'Gerbang', 'Lainnya'], array_keys($folder));
        $isiFolder = '';
        foreach (array_unique($urutan) as $k) {
            if (isset($folder[$k])) $isiFolder .= '<Folder><name>'.$x($k).'</name>'.$folder[$k].'</Folder>';
        }
        if ($label !== '') $isiFolder .= '<Folder><name>Label kode &amp; luas</name>'.$label.'</Folder>';

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<kml xmlns="http://www.opengis.net/kml/2.2"><Document>'
            .'<name>'.$x($judul).'</name>'
            .($catatan !== '' ? '<description>'.$x($catatan).'</description>' : '')
            .$gaya.$isiFolder
            .'</Document></kml>';
    }

    /** KML dibungkus KMZ (zip berisi doc.kml). */
    public static function kmz(string $kml): string
    {
        $jalur = tempnam(sys_get_temp_dir(), 'kmz');
        $zip = new ZipArchive();
        if ($jalur === false || $zip->open($jalur, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('KMZ tidak dapat dibuat.');
        $zip->addFromString('doc.kml', $kml);
        $zip->close();
        $isi = (string) file_get_contents($jalur);
        @unlink($jalur);

        return $isi;
    }

    private static function gaya(string $id, string $warna, float $isi, string $garis, float $tebal): string
    {
        return '<Style id="'.$id.'"><LineStyle><color>'.$garis.'</color><width>'.$tebal.'</width></LineStyle>'
            .'<PolyStyle><color>'.self::warnaKml($warna, $isi).'</color>'.($isi <= 0 ? '<fill>0</fill>' : '').'</PolyStyle></Style>';
    }

    /** "#16A34A" + kepekatan → "9e4aa316" (aabbggrr, urutan warna KML). */
    public static function warnaKml(string $hex, float $kepekatan): string
    {
        $h = ltrim($hex, '#');
        if (strlen($h) !== 6) $h = '94A3B8';

        return strtolower(sprintf('%02x', (int) round(max(0, min(1, $kepekatan)) * 255)).substr($h, 4, 2).substr($h, 2, 2).substr($h, 0, 2));
    }

    private static function slug(string $s): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($s)), '-');
    }

    private static function xy(array $t): string
    {
        return round((float) $t[0], 7).','.round((float) $t[1], 7);
    }

    private static function geometriKml(array $g): string
    {
        $cincin = fn (array $titik) => '<LinearRing><coordinates>'.implode(' ', array_map(fn ($t) => self::xy($t).',0', $titik)).'</coordinates></LinearRing>';

        return match ($g['type'] ?? null) {
            'Polygon' => '<Polygon><tessellate>1</tessellate><outerBoundaryIs>'.$cincin($g['coordinates'][0] ?? []).'</outerBoundaryIs>'
                .implode('', array_map(fn ($r) => '<innerBoundaryIs>'.$cincin($r).'</innerBoundaryIs>', array_slice($g['coordinates'], 1))).'</Polygon>',
            'LineString' => '<LineString><tessellate>1</tessellate><coordinates>'.implode(' ', array_map(fn ($t) => self::xy($t).',0', $g['coordinates'] ?? [])).'</coordinates></LineString>',
            'Point' => '<Point><coordinates>'.self::xy($g['coordinates']).',0</coordinates></Point>',
            default => '',
        };
    }

    /* ═══════════ geometri contoh ═══════════ */

    /** Pusat kawasan contoh — lahan yang sedang dimatangkan di Balikpapan Utara. */
    private const PUSAT_CONTOH = [116.848633, -1.188230];

    /** Arah sumbu u (deret kavling) dari utara, derajat; sumbu v tegak lurus ke kanannya. */
    private const ARAH_CONTOH = 59.5;

    /**
     * Site plan Green Hills Residence untuk data contoh: 42 kavling di
     * empat blok dua deret, boulevard, jalan lingkungan, taman tengah,
     * clubhouse, mushola, gerbang, dan batas kawasan 4,2 ha. Ukuran
     * kavlingnya mengikuti luas tanah data contoh (6 × 12 = 72 m², hook
     * 7,5 × 12 = 90 m², dst.) — kecuali B-12, yang sengaja terukur 114 m²
     * terhadap 108 m² di data supaya pemeriksaan selisih luas ikut tampil.
     *
     * @return list<array{nama: string, kategori: string, kavling: ?string, keterangan: ?string, geometri: array}>
     */
    public static function contoh(): array
    {
        $f = [];
        $kotak = fn (float $u1, float $v1, float $u2, float $v2) => ['type' => 'Polygon', 'coordinates' => [[
            self::titikContoh($u1, $v1), self::titikContoh($u2, $v1), self::titikContoh($u2, $v2), self::titikContoh($u1, $v2), self::titikContoh($u1, $v1),
        ]]];

        $f[] = ['nama' => 'Batas Kawasan Green Hills', 'kategori' => 'Batas Kawasan', 'kavling' => null, 'keterangan' => 'Lahan 4,2 ha sesuai data proyek.',
            'geometri' => ['type' => 'Polygon', 'coordinates' => [[
                [116.847539, -1.187662], [116.849051, -1.187109], [116.849947, -1.188943], [116.848651, -1.189711], [116.847539, -1.187662],
            ]]]];

        foreach ([
            ['Boulevard Green Hills', 46, -12, 58, 116], ['Jalan Cempaka', 0, 0, 112, 10], ['Jalan Dahlia', 0, 34, 112, 42],
            ['Jalan Kenanga', 0, 70, 112, 78], ['Jalan Melati', 0, 108, 112, 116], ['Jalan Lingkar Barat', 0, 0, 6, 116], ['Jalan Lingkar Timur', 106, 0, 112, 116],
        ] as [$nama, $u1, $v1, $u2, $v2]) {
            $f[] = ['nama' => $nama, 'kategori' => 'Jalan', 'kavling' => null, 'keterangan' => null, 'geometri' => $kotak($u1, $v1, $u2, $v2)];
        }
        $f[] = ['nama' => 'Taman Tengah', 'kategori' => 'Taman', 'kavling' => null, 'keterangan' => 'Jogging track dan area bermain anak.', 'geometri' => $kotak(8, 44, 46, 68)];
        $f[] = ['nama' => 'Clubhouse & Kolam Renang', 'kategori' => 'Fasum', 'kavling' => null, 'keterangan' => null, 'geometri' => $kotak(58, 44, 104, 68)];
        $f[] = ['nama' => 'Mushola', 'kategori' => 'Fasum', 'kavling' => null, 'keterangan' => null, 'geometri' => $kotak(93, 80, 104, 106)];

        /* [blok, u awal, v utara, v tengah, v selatan, deret utara [nomor, lebar]…, deret selatan …] */
        $blok = [
            ['A', 8.5, 10, 22, 34, [[1, 7.5], [3, 6], [5, 6], [7, 6], [9, 6], [11, 6]], [[2, 6], [4, 6], [6, 6], [8, 6], [10, 6], [12, 7.5]]],
            ['B', 58, 10, 22, 34, [[1, 9], [3, 7.5], [5, 7.5], [7, 7.5], [9, 7.5], [11, 7.5]], [[2, 7.5], [4, 7.5], [6, 7.5], [8, 7.5], [10, 7.5], [12, 9.5]]],
            ['C', 7.2, 78, 92, 106, [[1, 8.8], [3, 7.5], [5, 7.5], [7, 7.5], [9, 7.5]], [[2, 7.5], [4, 7.5], [6, 7.5], [8, 7.5], [10, 8.8]]],
            ['D', 58, 78, 93, 108, [[1, 9.2], [3, 8], [5, 8], [7, 8]], [[2, 8], [4, 8], [6, 8], [8, 9.2]]],
        ];
        foreach ($blok as [$b, $u0, $vU, $vT, $vS, $utara, $selatan]) {
            foreach ([[$utara, $vU, $vT], [$selatan, $vT, $vS]] as [$deret, $v1, $v2]) {
                $u = $u0;
                foreach ($deret as [$nomor, $lebar]) {
                    $kode = sprintf('%s-%02d', $b, $nomor);
                    $f[] = ['nama' => $kode, 'kategori' => 'Kavling', 'kavling' => $kode, 'keterangan' => null, 'geometri' => $kotak($u, $v1, $u + $lebar, $v2)];
                    $u += $lebar;
                }
            }
        }

        $f[] = ['nama' => 'Gerbang Utama', 'kategori' => 'Gerbang', 'kavling' => null, 'keterangan' => 'Pos satpam 24 jam.',
            'geometri' => ['type' => 'Point', 'coordinates' => self::titikContoh(52, -12)]];

        return $f;
    }

    /** Titik site plan contoh (meter, sumbu u/v) → [bujur, lintang]. Proyeksinya sama dengan Geo::luasHa. */
    private static function titikContoh(float $u, float $v): array
    {
        [$bujur0, $lintang0] = self::PUSAT_CONTOH;
        $a = deg2rad(self::ARAH_CONTOH);
        $du = $u - 56;
        $dv = $v - 52;
        $timur = $du * sin($a) + $dv * cos($a);
        $utara = $du * cos($a) - $dv * sin($a);
        $R = 6378137.0;

        return [
            round($bujur0 + rad2deg($timur / ($R * cos(deg2rad($lintang0)))), 7),
            round($lintang0 + rad2deg($utara / $R), 7),
        ];
    }
}
