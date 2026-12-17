<?php

namespace App\Support;

/**
 * Metode & sampel Rencana Audit per kriteria — bagian pembaca (port
 * App\Services\Smkp\MetodeSampel DBEST, Desember 2026).
 *
 * Isian bebas auditor dipecah agar tiap metode berdiri sendiri dan sampelnya
 * sejajar: "Tinjauan dokumen & rekaman, wawancara, observasi" menjadi tiga
 * metode; sampel "dokumen …; KTT, HSE Manager; area tambang" menjadi tiga
 * kelompok — kelompok ke-n milik metode ke-n. Isi dalam kurung tidak ikut
 * dipecah. Dipakai kalimat PLOR (SmkpPlor) dan indeks Rencana Audit untuk
 * temuan (SmkpRencanaTemuan).
 */
final class SmkpMetode
{
    /** Kata awal yang menandai metode audit tersendiri setelah "&" atau "dan". */
    public const KATA_METODE = '/^(tinjauan|peninjauan|wawancara|observasi|pengamatan|inspeksi|verifikasi|pemeriksaan|pengujian|uji|survei|kunjungan|simulasi|demonstrasi)\b/iu';

    /** Daftar metode baku (Formulir Metode dan Sampel Audit). */
    public const METODE_AUDIT = ['Tinjauan Dokumen', 'Tinjauan Rekaman', 'Wawancara', 'Observasi', 'Empiris', 'Pengukuran'];

    /** Baris metode per kriteria. */
    public const MAKS_BARIS = 12;

    /** Pecah teks pada pemisah yang berada di luar tanda kurung. */
    private static function pecah(string $teks, string $pemisah): array
    {
        $hasil = [];
        $kini = '';
        $dalam = 0;
        foreach (preg_split('//u', $teks, -1, PREG_SPLIT_NO_EMPTY) as $c) {
            if ($c === '(' || $c === '[') {
                $dalam++;
            } elseif (($c === ')' || $c === ']') && $dalam > 0) {
                $dalam--;
            }
            if ($dalam === 0 && mb_strpos($pemisah, $c) !== false) {
                $hasil[] = $kini;
                $kini = '';
            } else {
                $kini .= $c;
            }
        }
        $hasil[] = $kini;

        return $hasil;
    }

    /** Rapikan satu butir: penanda daftar ketikan, spasi ganda, tanda baca di ujung, huruf awal kapital. */
    private static function rapi(string $x): string
    {
        $t = preg_replace('/^\s*(?:[-•*·]|\d+[.)])\s+/u', '', $x);
        $t = trim((string) preg_replace('/\s+/u', ' ', (string) $t));
        $t = (string) preg_replace('/[\s.,;:]+$/u', '', $t);

        return $t !== '' ? mb_strtoupper(mb_substr($t, 0, 1)).mb_substr($t, 1) : '';
    }

    /** Daftar metode: dipisah koma/titik koma/baris, serta "&"/"dan" bila diikuti kata metode. */
    public static function pisahMetode(mixed $v): array
    {
        $out = [];
        foreach (self::pecah((string) $v, ",;\n") as $bagian) {
            $potong = preg_split('/\s+(&|dan)\s+/iu', trim($bagian), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
            $kini = $potong[0] ?? '';
            for ($i = 1; $i < count($potong); $i += 2) {
                $kata = $potong[$i + 1] ?? '';
                if (preg_match(self::KATA_METODE, $kata)) {
                    $out[] = $kini;
                    $kini = $kata;
                } else {
                    $kini .= ' '.$potong[$i].' '.$kata;
                }
            }
            $out[] = $kini;
        }

        return array_values(array_filter(array_map([self::class, 'rapi'], $out), 'strlen'));
    }

    /** Kelompok sampel (pemisah ";"), tiap kelompok berisi butir (pemisah koma atau baris baru). */
    public static function pisahSampel(mixed $v): array
    {
        $out = [];
        foreach (self::pecah((string) $v, ';') as $g) {
            $butir = array_values(array_filter(array_map([self::class, 'rapi'], self::pecah($g, ",\n")), 'strlen'));
            if ($butir) $out[] = $butir;
        }

        return $out;
    }

    /**
     * Baris metode-sampel yang sejajar: ['metode', 'sampel' => butir[], 'rentang'].
     * Satu kelompok sampel untuk beberapa metode dibentangkan ke semua metode;
     * kelompok yang lebih banyak daripada metode ikut ke metode terakhir.
     */
    public static function susun(mixed $metode, mixed $sampel): array
    {
        $m = self::pisahMetode($metode);
        $g = self::pisahSampel($sampel);
        if (!$m) return [['metode' => '', 'sampel' => $g ? array_merge(...$g) : [], 'rentang' => 1]];

        // "Wawancara KTT, HSE Manager" di baris metode Wawancara cukup "KTT, HSE Manager".
        $tanpaUlang = function (string $metodeIni, array $butir) {
            $kata = mb_strtolower(explode(' ', $metodeIni)[0]);
            if (!$butir || mb_strlen($kata) < 4) return $butir;
            $kecil = mb_strtolower($butir[0]);
            if (mb_strpos($kecil, $kata.' ') === 0 || mb_strpos($kecil, $kata.':') === 0) {
                $butir[0] = self::rapi((string) preg_replace('/^\s*:?/u', '', mb_substr($butir[0], mb_strlen($kata))));
            }

            return array_values(array_filter($butir, 'strlen'));
        };

        $n = count($m);
        $out = [];
        if (count($g) <= 1) {
            foreach ($m as $i => $x) {
                $out[] = ['metode' => $x, 'sampel' => $i ? [] : ($g[0] ?? []), 'rentang' => $i ? 0 : $n];
            }
            return $out;
        }
        foreach ($m as $i => $x) {
            $milik = $i === $n - 1 ? array_merge(...array_slice($g, $i)) : ($g[$i] ?? []);
            $out[] = ['metode' => $x, 'sampel' => $tanpaUlang($x, $milik), 'rentang' => 1];
        }

        return $out;
    }

    /**
     * Nama metode diseragamkan dengan daftar baku: huruf besar-kecil dan salah
     * ketik ringan ("Tinjauan rekaman", "Obeservasi") menjadi bentuk bakunya;
     * "Peninjauan …" dibaca "Tinjauan …"; metode lain dibiarkan.
     */
    public static function normalMetode(mixed $m): string
    {
        $m = trim((string) preg_replace('/\s+/u', ' ', (string) $m));
        if ($m === '') return '';
        $kecil = mb_strtolower((string) preg_replace('/^peninjauan(?![\p{L}\p{N}])/iu', 'tinjauan', $m));
        if (in_array($kecil, ['n/a', 'na', 'n.a', 'n.a.', 'tidak berlaku'], true)) return 'N/A';
        foreach (self::METODE_AUDIT as $baku) {
            $b = mb_strtolower($baku);
            if ($kecil === $b || (mb_strlen($b) >= 6 && abs(mb_strlen($kecil) - mb_strlen($b)) <= 2 && levenshtein($kecil, $b) <= 2)) {
                return $baku;
            }
        }
        if (in_array($kecil, ['observasi lapangan', 'pengamatan', 'pengamatan lapangan'], true)) return 'Observasi';

        return $m;
    }

    /** Isian satu kriteria → daftar baris ['metode', 'sampel'] (bentuk {metode, sampel} dipecah per metode). */
    public static function barisDari(mixed $v): array
    {
        if (!is_array($v)) return [];
        if (array_key_exists('metode', $v) || array_key_exists('sampel', $v)) {
            return self::jadiBaris((string) ($v['metode'] ?? ''), (string) ($v['sampel'] ?? ''));
        }
        $out = [];
        foreach ($v as $r) {
            if (!is_array($r)) continue;
            $m = self::normalMetode((string) ($r['metode'] ?? ''));
            $sp = trim((string) ($r['sampel'] ?? ''));
            if ($m !== '' || $sp !== '') $out[] = ['metode' => $m, 'sampel' => $sp];
            if (count($out) >= self::MAKS_BARIS) break;
        }

        return $out;
    }

    /** Isian satu sub-elemen ("Tinjauan dokumen & wawancara" + "dokumen IBPR; KTT") → satu baris per metode. */
    public static function jadiBaris(string $metode, string $sampel): array
    {
        if (trim($metode) === '' && trim($sampel) === '') return [];
        $out = [];
        $bersama = null;
        foreach (self::susun($metode, $sampel) as $r) {
            if ($r['rentang'] > 1) $bersama = $r['sampel'];
            $isi = $r['rentang'] === 0 && $bersama !== null ? $bersama : $r['sampel'];
            $m = self::normalMetode($r['metode']);
            $sp = implode("\n", $isi);
            if ($m !== '' || $sp !== '') $out[] = ['metode' => $m, 'sampel' => $sp];
        }

        return array_slice($out, 0, self::MAKS_BARIS);
    }

    /** Kode yang diisi metode & sampelnya, urut Lampiran II: sub-elemen tanpa rincian dan sub-sub elemen. */
    public static function kodeIsi(): array
    {
        $out = [];
        foreach (Smkp::elemen() as $e) {
            foreach ($e['sub'] as $s) {
                if (!empty($s['subsub'])) {
                    foreach ($s['subsub'] as $x) $out[] = (string) $x['kode'];
                } else {
                    $out[] = (string) $s['kode'];
                }
            }
        }

        return $out;
    }

    /** Sub-elemen berincian → kode sub-sub elemennya. */
    public static function anak(): array
    {
        $out = [];
        foreach (Smkp::elemen() as $e) {
            foreach ($e['sub'] as $s) {
                if (!empty($s['subsub'])) $out[(string) $s['kode']] = array_map(fn ($x) => (string) $x['kode'], $s['subsub']);
            }
        }

        return $out;
    }

    /**
     * Metode & sampel tersimpan per kode, urut Lampiran II: kode => baris[].
     * Menerima isian Rencana Audit utuh atau langsung isi 'metode_sampel'.
     * Isian per sub-elemen yang berincian berlaku untuk tiap sub-sub elemennya
     * (kecuali sub-sub elemen yang punya isian sendiri) — Rencana Audit
     * EQOHSEE mengisi metode & sampel per sub-elemen.
     */
    public static function daftar(mixed $rencana): array
    {
        $r = is_array($rencana) ? $rencana : [];
        $ms = array_key_exists('metode_sampel', $r) ? (array) $r['metode_sampel'] : $r;
        $isi = array_flip(self::kodeIsi());
        $anak = self::anak();
        $pasti = [];
        $turun = [];
        foreach ($ms as $kode => $v) {
            $kode = str_replace('_', '.', (string) $kode);
            $rows = self::barisDari($v);
            if (!$rows) continue;
            if (isset($isi[$kode])) {
                $pasti[$kode] = $rows;
            } elseif (isset($anak[$kode])) {
                foreach ($anak[$kode] as $k) $turun[$k] = $rows;
            }
        }
        $out = [];
        foreach (array_keys($isi) as $kode) {
            if (isset($pasti[$kode])) {
                $out[$kode] = $pasti[$kode];
            } elseif (isset($turun[$kode])) {
                $out[$kode] = $turun[$kode];
            }
        }

        return $out;
    }

    /**
     * Ringkasan per kode: metode digabung "; ", sampel per metode digabung "; ".
     * Sub-elemen berincian ikut mendapat gabungan seluruh sub-sub elemennya.
     *
     * @return array<string, array{metode:string, sampel:string}>
     */
    public static function ringkas(mixed $rencana): array
    {
        $daftar = self::daftar($rencana);
        $out = [];
        foreach ($daftar as $kode => $rows) $out[$kode] = self::gabungTeks($rows);
        foreach (self::anak() as $sub => $kode) {
            $rows = [];
            foreach ($kode as $k) $rows = array_merge($rows, $daftar[$k] ?? []);
            if ($rows) $out[$sub] = self::gabungTeks($rows);
        }

        return $out;
    }

    /** Baris-baris satu kriteria sebagai dua teks: metode "A; B", sampel per metode dipisah "; ". */
    public static function gabungTeks(array $rows): array
    {
        $m = [];
        $sp = [];
        foreach ($rows as $r) {
            $metode = trim((string) ($r['metode'] ?? ''));
            if ($metode !== '' && !in_array($metode, $m, true)) $m[] = $metode;
            $t = trim((string) preg_replace('/\s*\n+\s*/u', ', ', (string) ($r['sampel'] ?? '')));
            if ($t !== '') $sp[] = $t;
        }

        return ['metode' => implode('; ', $m), 'sampel' => implode('; ', $sp)];
    }

    /** Teknik sampling baku (port DBEST MetodeSampel::TEKNIK_SAMPEL). */
    public const TEKNIK_SAMPEL = [
        'Purposive Sampling', 'Simple Random Sampling', 'Stratified Random Sampling',
        'Cluster Random Sampling', 'Systematic Random Sampling', 'Random Sampling',
        'Total Sampling', 'Key Informan', 'Key Area', 'Risk Based',
    ];

    /**
     * Nama teknik sampling baku untuk satu baris, atau null bila baris itu bukan
     * nama teknik. Salah ketik ringan ("Key Infroman", "Puposive sampel") ikut terbaca.
     */
    public static function teknikBaku(string $baris): ?string
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', $baris), " \t:;,.-");
        if ($t === '' || mb_strlen($t) > 40) return null;
        $k = (string) preg_replace('/\b(sampl(e|ing)?|sampel|sampeling)\b/u', 'sampling', mb_strtolower($t));
        foreach (self::TEKNIK_SAMPEL as $baku) {
            $b = mb_strtolower($baku);
            $n = mb_strlen($b);
            $batas = $n >= 12 ? 3 : ($n >= 8 ? 2 : 1);
            if ($k === $b || (abs(mb_strlen($k) - $n) <= $batas && levenshtein($k, $b) <= $batas)) return $baku;
        }

        return null;
    }

    /**
     * Objek sampel baris Observasi sebagai daftar area: butir per baris/koma,
     * tanpa baris "Jumlah sampel: …" dan tanpa judul kelompok ("Area:").
     */
    public static function areaObservasi(string $sampel, bool $hanyaKeyArea = false): array
    {
        $out = [];
        $teknik = null;
        foreach (preg_split('/\r\n|\r|\n/', $sampel) ?: [] as $baris) {
            // Baris jumlah sampel, nama teknik sampling ("Key Area") dan judul kelompok
            // ("Area:") bukan objek observasi; "Key Area: Pit A, Port" dibaca isinya.
            if (SmkpSampel::bacaJumlah($baris) !== null || preg_match('/^\s*jumlah\s+sampel\b/iu', $baris)) continue;
            if (preg_match('/^\s*([^:]{1,40}):\s*(.*)$/u', $baris, $m) && ($t = self::teknikBaku($m[1])) !== null) {
                $teknik = $t;
                $baris = $m[2];
            } elseif (($t = self::teknikBaku($baris)) !== null) {
                $teknik = $t;
                continue;
            }
            if (str_ends_with(trim($baris), ':')) continue;
            if ($hanyaKeyArea && $teknik !== 'Key Area') continue;
            foreach (self::pecah($baris, ',;') as $x) {
                $x = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/^\s*(?:[-•*·]|\d+[.)])\s+/u', '', $x)), " \t:;,.");
                if ($x !== '' && $x !== '-') $out[] = $x;
            }
        }

        return array_values(array_unique($out));
    }
}
