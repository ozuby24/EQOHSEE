<?php

namespace App\Support;

use App\Models\SmkpBukti;

/**
 * Bukti bersama antar butir (port App\Services\Smkp\BuktiBersama DBEST #41).
 *
 * Satu unggahan (berkas atau tautan Google Drive) cukup untuk semua slot
 * dokumen/rekaman Rencana Audit yang sama atau sesuai:
 *  - asal  : slot tempat bukti diunggah (kode butir + kunci dokumen);
 *  - sama  : slot di butir lain yang dokumennya bernama sama (otomatis);
 *  - pakai : slot lain yang dipilih "Pakai juga untuk" (kolom pakai), beserta
 *            slot bernama sama dengannya.
 * Status slot memperhitungkan seluruh bukti yang memenuhinya, sehingga dokumen
 * yang sudah diunggah di satu butir tidak perlu diunggah lagi di butir lain.
 */
final class SmkpBuktiBersama
{
    /** Kata umum yang diabaikan saat mencari dokumen yang sesuai. */
    private const KATA_UMUM = [
        'dan', 'yang', 'di', 'ke', 'dari', 'untuk', 'atau', 'serta', 'dengan', 'pada', 'dalam', 'oleh', 'terkait', 'tentang',
        'pt', 'dokumen', 'rekaman', 'the', 'of', 'and',
        // Kata yang ada di hampir semua nama dokumen SMKP — tidak membedakan dokumen.
        'keselamatan', 'pertambangan', 'kp', 'k3', 'ko',
    ];

    /** Ambang kemiripan nama untuk saran "Pakai juga untuk". */
    public const AMBANG_SESUAI = 0.6;

    /** Kunci dokumen untuk dibandingkan: huruf kecil, spasi tunggal. */
    public static function normal(string $kunci): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $kunci)));
    }

    /**
     * Peta slot audit: ['slot' => kode => item[], 'kembar' => normal(kunci) => [[kode, kunci], ..],
     * 'isi' => "kode\0kunci" => [['b' => SmkpBukti, 'jenis' => asal|sama|pakai], ..]].
     *
     * @param iterable<SmkpBukti> $semua seluruh bukti audit
     */
    public static function peta(array $slot, iterable $semua): array
    {
        $kembar = [];
        foreach ($slot as $k => $items) {
            foreach ($items as $d) $kembar[self::normal((string) $d['kunci'])][] = [(string) $k, (string) $d['kunci']];
        }
        $isi = [];
        foreach ($semua as $b) {
            foreach (self::tujuan($kembar, $b) as $key => $jenis) $isi[$key][] = ['b' => $b, 'jenis' => $jenis];
        }
        $urut = ['asal' => 0, 'sama' => 1, 'pakai' => 2];
        foreach ($isi as $key => $daftar) {
            usort($daftar, fn ($x, $y) => [$urut[$x['jenis']], -(int) $x['b']->id] <=> [$urut[$y['jenis']], -(int) $y['b']->id]);
            $isi[$key] = $daftar;
        }

        return ['slot' => $slot, 'kembar' => $kembar, 'isi' => $isi];
    }

    /** Slot yang dipenuhi satu bukti: "kode\0kunci" => asal|sama|pakai. */
    public static function tujuan(array $kembar, SmkpBukti $b): array
    {
        $out = [];
        $dok = (string) $b->dokumen;
        if ($dok !== '') {
            foreach ($kembar[self::normal($dok)] ?? [] as $x) {
                $out[$x[0]."\0".$x[1]] = ($x[0] === (string) $b->kode && $x[1] === $dok) ? 'asal' : 'sama';
            }
        }
        foreach ((array) $b->pakai as $p) {
            foreach ($kembar[self::normal((string) ($p['dokumen'] ?? ''))] ?? [] as $x) {
                $out[$x[0]."\0".$x[1]] ??= 'pakai';
            }
        }

        return $out;
    }

    /** Bukti yang memenuhi satu slot (asal, sama, pakai). */
    public static function isi(array $peta, string $kode, string $kunci): array
    {
        return $peta['isi'][$kode."\0".$kunci] ?? [];
    }

    /**
     * Bukti satu slot untuk ditampilkan: salinan berkas yang sama persis
     * (SmkpBukti::kunciSama — sidik isi, tautan, atau nama & ukuran) dari butir
     * lain cukup tampil sekali. Unggahan asal slot ini selalu tampil; bila tidak
     * ada, wakilnya salinan dengan status terbaik lalu terbaru. Wakil membawa
     * 'salinan' => kode butir salinan lain yang disembunyikan.
     */
    public static function tampil(array $isi): array
    {
        $peringkat = [SmkpBukti::DITERIMA => 0, SmkpBukti::MENUNGGU => 1, SmkpBukti::DITOLAK => 2];
        $wakil = [];
        foreach ($isi as $i => $e) {
            $k = $e['b']->kunciSama();
            if ($k === null) continue;
            $nilai = [$e['jenis'] === 'asal' ? 0 : 1, $peringkat[$e['b']->status] ?? 3, -(int) $e['b']->id];
            if (!isset($wakil[$k]) || $nilai < $wakil[$k][1]) $wakil[$k] = [$i, $nilai];
        }
        $out = [];
        $letak = [];
        $kumpul = [];
        foreach ($isi as $i => $e) {
            $k = $e['b']->kunciSama();
            if ($k !== null && $wakil[$k][0] !== $i && $e['jenis'] !== 'asal') {
                $kumpul[$k][] = (string) $e['b']->kode;
                continue;
            }
            $out[] = $e + ['salinan' => []];
            if ($k !== null && $wakil[$k][0] === $i) $letak[$k] = count($out) - 1;
        }
        foreach ($kumpul as $k => $kode) {
            if (!isset($letak[$k])) continue;
            $kode = array_values(array_unique(array_diff($kode, [(string) $out[$letak[$k]]['b']->kode])));
            sort($kode, SORT_NATURAL);
            $out[$letak[$k]]['salinan'] = $kode;
        }

        return $out;
    }

    /** Kode butir lain yang meminta dokumen bernama sama. */
    public static function kembarLain(array $peta, string $kode, string $kunci): array
    {
        $out = [];
        foreach ($peta['kembar'][self::normal($kunci)] ?? [] as $x) {
            if ($x[0] !== $kode && !in_array($x[0], $out, true)) $out[] = $x[0];
        }

        return $out;
    }

    /** Status slot: diterima > menunggu > ditolak > kosong. */
    public static function status(array $isi): string
    {
        $s = array_map(fn ($x) => $x['b']->status, $isi);
        if (!$s) return 'kosong';
        foreach ([SmkpBukti::DITERIMA, SmkpBukti::MENUNGGU] as $st) {
            if (in_array($st, $s, true)) return $st;
        }

        return SmkpBukti::DITOLAK;
    }

    /**
     * Saran "Pakai juga untuk": slot lain yang namanya mirip (bukan kembar —
     * kembar otomatis), urut kemiripan: [['kode', 'kunci', 'nama', 'jenis', 'skor'], ..].
     */
    public static function sesuai(array $peta, string $kode, string $kunci, int $batas = 6): array
    {
        $a = self::token($kunci);
        if (count($a) < 2) return [];
        $n = self::normal($kunci);
        $dasar = self::dasar($kunci);
        $out = [];
        foreach ($peta['slot'] as $k => $items) {
            foreach ($items as $d) {
                if (self::normal((string) $d['kunci']) === $n) continue;
                // Nama sama selain keterangan dalam kurung ("Struktur Organisasi" ~ "Struktur Organisasi (kewenangan)").
                $skor = $dasar !== '' && self::dasar((string) $d['kunci']) === $dasar ? 0.95 : self::skor($a, self::token((string) $d['kunci']));
                if ($skor >= self::AMBANG_SESUAI) {
                    $out[] = ['kode' => (string) $k, 'kunci' => (string) $d['kunci'], 'nama' => (string) $d['nama'], 'jenis' => (string) $d['jenis'], 'skor' => $skor];
                }
            }
        }
        usort($out, fn ($x, $y) => $y['skor'] <=> $x['skor']);

        return array_slice($out, 0, $batas);
    }

    /**
     * Kemiripan dua himpunan kata (minimal 2 kata sama): Jaccard; bila nama
     * terpendek paling sedikit 3 kata dan ≥ 80% katanya termuat di nama lain,
     * juga 0,85 × koefisien tumpang-tindih. Nama yang hanya sama jenisnya
     * ("Daftar Hadir Sosialisasi …" vs "Daftar Hadir Rapat …") tidak sesuai.
     */
    public static function skor(array $a, array $b): float
    {
        $sama = count(array_intersect_key($a, $b));
        if ($sama < 2) return 0.0;
        $j = $sama / count($a + $b);
        $min = min(count($a), count($b));
        $o = $sama / $min;

        return $min >= 3 && $o >= 0.8 ? max($j, 0.85 * $o) : $j;
    }

    /** Nama dokumen tanpa awalan jenis, keterangan dalam kurung, dan tanda baca. */
    public static function dasar(string $kunci): string
    {
        $t = (string) preg_replace('/^(?:dokumen(?:\s*&\s*rekaman)?|rekaman)\s*:\s*/iu', '', $kunci);
        $t = (string) preg_replace('/\([^()]*\)/u', ' ', $t);
        $t = mb_strtolower(trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $t)));

        return mb_strlen($t) >= 6 ? $t : '';
    }

    /** Kata bermakna dalam nama dokumen, sebagai kunci array. */
    public static function token(string $kunci): array
    {
        static $simpan = [];
        if (!isset($simpan[$kunci])) {
            $t = mb_strtolower((string) preg_replace(['/^(?:dokumen(?:\s*&\s*rekaman)?|rekaman)\s*:\s*/iu', '/\([^()]*\)/u'], ['', ' '], $kunci));
            $out = [];
            foreach (preg_split('/[^\p{L}\p{N}]+/u', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) {
                if (mb_strlen($w) >= 2 && !in_array($w, self::KATA_UMUM, true)) $out[$w] = true;
            }
            $simpan[$kunci] = $out;
        }

        return $simpan[$kunci];
    }
}
