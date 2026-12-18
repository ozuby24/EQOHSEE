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
        // "Tinjauan dokumen & rekaman" satu metode gabungan; "Rekaman" saja (dipisah koma
        // dari "Tinjauan dokumen, rekaman") adalah tinjauan rekaman.
        if (preg_match('/^(?:tinjauan\s+)?(dokumen|rekaman)\s*(?:&|\/|dan|serta)\s*(?:tinjauan\s+)?(dokumen|rekaman)$/u', $kecil, $g) && $g[1] !== $g[2]) {
            return 'Tinjauan Dokumen dan Rekaman';
        }
        if ($kecil === 'dokumen' || $kecil === 'rekaman') return 'Tinjauan '.ucfirst($kecil);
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

    /* ============ dokumen & rekaman diminta (bukti per dokumen, port DBEST #38–#40) ============ */

    /** Metode yang sampelnya menjadi dokumen/rekaman diminta → label kelompoknya. */
    public const METODE_BUKTI = [
        'Tinjauan Dokumen'             => 'Dokumen',
        'Tinjauan Rekaman'             => 'Rekaman',
        'Tinjauan Dokumen dan Rekaman' => 'Dokumen & Rekaman',
    ];

    /** Panjang kunci kaitan berkas bukti ke dokumen (kolom smkp_bukti.dokumen). */
    public const MAKS_KUNCI_DOKUMEN = 500;

    /** Panjang isian bukti objektif per butir penilaian. */
    public const MAKS_BUKTI = 3000;

    /**
     * Dokumen & rekaman yang diminta Rencana Audit per butir — satu slot unggah
     * bukti per item: kode => [['jenis', 'nama', 'kunci' => 'Dokumen: …', 'pic' => [..]], ..],
     * Dokumen lebih dulu. Sub-sub elemen tanpa isian sendiri memakai isian sub-elemennya.
     */
    public static function dokumenDiminta(mixed $rencana): array
    {
        $out = [];
        foreach (self::daftar($rencana) as $kode => $rows) {
            $d = self::dokumenDariBaris($rows);
            if ($d) $out[$kode] = $d;
        }

        return $out;
    }

    /**
     * Baris metode-sampel satu butir → item dokumen & rekaman, tanpa teknik
     * sampling, jumlah sampel, kode bukti lama, dan PIC (PIC disimpan di 'pic').
     * Kelompok sampel yang dibentangkan ke beberapa metode (isian tanpa ";")
     * dibaca tanpa butir wawancara dan kelompok Key Area/Key Informan; bila
     * dibentangkan ke tinjauan dokumen sekaligus rekaman, labelnya gabungan.
     */
    public static function dokumenDariBaris(array $rows): array
    {
        $label = fn (array $r) => self::METODE_BUKTI[self::normalMetode((string) ($r['metode'] ?? ''))] ?? null;
        $milik = [];
        $lain = [];
        foreach ($rows as $r) {
            $s = trim((string) ($r['sampel'] ?? ''));
            if ($s === '') continue;
            if (($l = $label($r)) === null) $lain[$s] = true; else $milik[$s][$l] = true;
        }

        $grup = [];
        $pic = [];
        $sudah = [];
        foreach ($rows as $r) {
            $s = trim((string) ($r['sampel'] ?? ''));
            if (($l = $label($r)) === null || $s === '' || isset($sudah[$s])) continue;
            $sudah[$s] = true;
            if (count($milik[$s]) > 1) $l = 'Dokumen & Rekaman';
            foreach (self::butirDokumen($s, isset($lain[$s])) as [$nama, $p]) {
                if (!in_array($nama, $grup[$l] ?? [], true)) {
                    $grup[$l][] = $nama;
                    $pic[$l."\0".$nama] = $p;
                }
            }
        }

        $out = [];
        foreach (array_unique(array_values(self::METODE_BUKTI)) as $l) {
            foreach ($grup[$l] ?? [] as $nama) {
                $out[] = ['jenis' => $l, 'nama' => $nama, 'kunci' => mb_substr($l.': '.$nama, 0, self::MAKS_KUNCI_DOKUMEN), 'pic' => $pic[$l."\0".$nama] ?? []];
            }
        }

        return $out;
    }

    /**
     * Butir dokumen satu kelompok sampel: [[nama, pic[]], ..]. Rincian bertanda
     * di bawah judul ("IBPR:" lalu "- Dept. Produksi") ikut dalam kurung.
     */
    private static function butirDokumen(string $sampel, bool $bersama): array
    {
        $penanda = '/^(?:[-•*·–]|\d{1,2}[.)]|[a-z][.)])\s+/u';
        $out = [];
        $teknik = null;
        $judul = null;
        $lewati = false;
        foreach (preg_split('/\r\n|\r|\n/', $sampel) ?: [] as $baris) {
            $l = trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $baris));
            if ($l === '') continue;
            if (SmkpSampel::bacaJumlah($l) !== null || preg_match('/^jumlah\s+sampel\b/iu', $l)) {
                $judul = null;
                $lewati = false;
                continue;
            }
            $bertanda = (bool) preg_match($penanda, $l);
            $isi = trim((string) preg_replace($penanda, '', $l));
            if ($bertanda && ($judul !== null || $lewati)) {
                if (!$lewati && ($nama = self::namaBukti($isi)) !== '') $out[$judul]['rinci'][] = $nama;
                continue;
            }
            $judul = null;
            $lewati = false;
            if (preg_match('/^([^:]{1,40}):\s*(.*)$/u', $isi, $m) && ($t = self::teknikBaku($m[1])) !== null) {
                $teknik = $t;
                $isi = trim($m[2]);
                if ($isi === '') continue;
            } elseif (($t = self::teknikBaku($isi)) !== null) {
                $teknik = $t;
                continue;
            }
            if ($bersama && in_array($teknik, ['Key Area', 'Key Informan'], true)) continue;
            // Kelompok bersama: judul wawancara ("Wawancara 3 orang:") dan rinciannya bukan dokumen.
            if ($bersama && (preg_match('/^(?:wawancara|interview|responden)\b/iu', $isi) || preg_match('/^\d{1,3}\s*orang\b/iu', $isi))) {
                $lewati = true;
                continue;
            }
            $nama = self::namaBukti($isi);
            if ($nama === '') continue;
            $out[] = ['nama' => $nama, 'pic' => self::picBukti($isi), 'rinci' => []];
            if (str_ends_with(rtrim($isi), ':')) $judul = array_key_last($out);
        }

        return array_map(fn ($b) => [
            $b['rinci'] ? $b['nama'].' ('.implode(', ', array_unique($b['rinci'])).')' : $b['nama'],
            $b['pic'],
        ], $out);
    }

    /** Nama dokumen satu butir sampel: tanpa kode bukti lama (I.1-D01), PIC, dan tanda baca penutup. */
    public static function namaBukti(string $teks): string
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', $teks));
        if (preg_match('/^jumlah\s+sampel\b/iu', $t)) return '';
        $t = (string) preg_replace('/^[IVX]+\.\d{1,2}(?:\.\d{1,2})?\s*-\s*[DR]\s*\d{1,3}\s+/u', '', $t);
        $t = (string) preg_replace('/\s*\(\s*PIC\s*:(?:[^()]|\([^()]*\))*\)\s*$/iu', '', $t);
        $t = trim($t, " \t:;,.");

        return $t !== '' ? mb_strtoupper(mb_substr($t, 0, 1)).mb_substr($t, 1) : '';
    }

    /** PIC satu butir sampel "… (PIC: OHSEC, HRGA)" → ['OHSEC', 'HRGA']. */
    private static function picBukti(string $teks): array
    {
        if (!preg_match('/\(\s*PIC\s*:((?:[^()]|\([^()]*\))*)\)\s*:?\s*$/iu', trim($teks), $m)) return [];
        $out = [];
        foreach (preg_split('/\s*[,;\/]\s*(?![^()]*\))/u', trim($m[1])) ?: [] as $p) {
            $p = trim((string) $p);
            if ($p !== '' && mb_strtoupper($p) !== 'N/A' && !in_array($p, $out, true)) $out[] = $p;
        }

        return $out;
    }

    /**
     * Item dokumen & rekaman → teks bukti objektif bernomor per kelompok,
     * urutannya sama dengan slot unggah bukti:
     *   Dokumen:
     *   1. SOP Komunikasi KP
     *   Rekaman:
     *   1. Daftar hadir sosialisasi
     */
    public static function teksDokumen(array $dokumen): string
    {
        $grup = [];
        foreach ($dokumen as $d) $grup[(string) $d['jenis']][] = (string) $d['nama'];
        $baris = [];
        foreach ($grup as $l => $nama) {
            $baris[] = $l.':';
            foreach ($nama as $i => $x) $baris[] = ($i + 1).'. '.$x;
        }

        return implode("\n", $baris);
    }

    /** Bukti objektif bawaan per butir (kode => teks) dari dokumen & rekaman Rencana Audit. */
    public static function buktiObjektif(mixed $rencana): array
    {
        $out = [];
        foreach (self::dokumenDiminta($rencana) as $kode => $d) {
            $t = self::teksDokumen($d);
            if ($t !== '') $out[$kode] = $t;
        }

        return $out;
    }
}
