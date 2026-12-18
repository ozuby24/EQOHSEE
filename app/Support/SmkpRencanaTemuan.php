<?php

namespace App\Support;

use App\Models\{SmkpAudit, SmkpFinding};

/**
 * Bahan temuan yang diambil dari Rencana Audit (port App\Services\Smkp\RencanaTemuan
 * DBEST, Desember 2026).
 *
 *  - Area / Lokasi & Departemen: area dan fungsi/departemen auditi pada baris
 *    Susunan Kegiatan yang mengaudit kriteria itu (kriteria sama, induknya,
 *    atau rinciannya); bila tidak terjadwal, area dari metode Observasi.
 *  - Bukti (Objective Evidence): dokumen & rekaman yang diminta Metode & Sampel
 *    untuk kriteria temuan, bernomor per kelompok (SmkpMetode::dokumenDiminta).
 *
 * Dipakai kalimat PLOR (SmkpPlor): L = lokasi, O = metode Rencana Audit.
 */
final class SmkpRencanaTemuan
{
    /** Bahan dari isian Rencana Audit (sekali per audit). */
    public static function indeks(mixed $rencana): array
    {
        $r = is_array($rencana) ? $rencana : [];
        $susunan = [];
        foreach ((array) ($r['susunan'] ?? []) as $b) {
            if (!is_array($b)) continue;
            $kode = SmkpSusunan::kode((string) ($b['kriteria'] ?? ''));
            if (!$kode) continue;
            $susunan[] = [
                'kode'       => $kode,
                'area'       => self::pecah((string) ($b['area'] ?? '')),
                'departemen' => self::pecah((string) ($b['auditi'] ?? '')),
            ];
        }

        // Area observasi per kriteria (metode Observasi pada Metode & Sampel): cadangan lokasi.
        $observasi = [];
        foreach (SmkpMetode::daftar($r) as $kode => $rows) {
            foreach ($rows as $i => $row) {
                if (SmkpMetode::normalMetode((string) ($row['metode'] ?? '')) !== 'Observasi') continue;
                // Satu kelompok sampel dipakai bersama beberapa metode (isian tanpa pemisah ";"):
                // dokumen dan area tercampur, jadi hanya butir kelompok "Key Area" yang dibaca area.
                $sampel = (string) ($row['sampel'] ?? '');
                $bersama = false;
                foreach ($rows as $j => $lain) {
                    if ($j !== $i && trim((string) ($lain['sampel'] ?? '')) === trim($sampel) && trim($sampel) !== '') $bersama = true;
                }
                foreach (SmkpMetode::areaObservasi($sampel, $bersama) as $x) $observasi[$kode][] = $x;
            }
        }

        return ['dokumen' => SmkpMetode::dokumenDiminta($r), 'susunan' => $susunan, 'observasi' => $observasi];
    }

    /** Kode yang sama, induk, atau rinciannya ("II.2" ~ "II.2.1", "I" ~ "I.4"). */
    public static function berkaitan(string $a, string $b): bool
    {
        return $a === $b || str_starts_with($a, $b.'.') || str_starts_with($b, $a.'.');
    }

    /** Dokumen & rekaman yang diminta untuk kode temuan; sub-elemen berincian = gabungan rinciannya. */
    public static function dokumen(array $indeks, string $kode): array
    {
        $semua = (array) ($indeks['dokumen'] ?? []);
        if (isset($semua[$kode])) return $semua[$kode];
        $out = [];
        $ada = [];
        foreach ($semua as $k => $item) {
            if (!str_starts_with((string) $k, $kode.'.')) continue;
            foreach ($item as $d) {
                if (!isset($ada[$d['kunci']])) {
                    $ada[$d['kunci']] = true;
                    $out[] = $d;
                }
            }
        }

        return $out;
    }

    /**
     * Area & departemen untuk kode temuan: ['area' => [..], 'departemen' => [..]].
     * Utama dari baris Susunan Kegiatan yang mengaudit kode itu; bila tidak
     * terjadwal, area dari metode Observasi dan departemen dari PIC dokumen.
     */
    public static function lokasi(array $indeks, string $kode): array
    {
        $out = ['area' => [], 'departemen' => []];
        $ada = ['area' => [], 'departemen' => []];
        $tambah = function (string $j, array $daftar) use (&$out, &$ada) {
            foreach ($daftar as $x) {
                $kunci = mb_strtolower((string) $x);
                if (!isset($ada[$j][$kunci])) {
                    $ada[$j][$kunci] = true;
                    $out[$j][] = (string) $x;
                }
            }
        };
        foreach ((array) ($indeks['susunan'] ?? []) as $b) {
            foreach ($b['kode'] as $k) {
                if (self::berkaitan((string) $k, $kode)) {
                    $tambah('area', $b['area']);
                    $tambah('departemen', $b['departemen']);
                    break;
                }
            }
        }
        if (!$out['area']) {
            foreach ((array) ($indeks['observasi'] ?? []) as $k => $area) {
                if ((string) $k === $kode || str_starts_with((string) $k, $kode.'.')) $tambah('area', $area);
            }
        }
        if (!$out['departemen']) {
            foreach (self::dokumen($indeks, $kode) as $d) $tambah('departemen', (array) ($d['pic'] ?? []));
        }

        return $out;
    }

    /**
     * Isi sel Bukti (Objective Evidence) Formulir Ketidaksesuaian: dokumen & rekaman
     * yang diminta untuk kode temuan, bernomor per kelompok ('' bila tidak ada).
     */
    public static function teksBukti(array $indeks, string $kode): string
    {
        return SmkpMetode::teksDokumen(self::dokumen($indeks, $kode));
    }

    /**
     * Isi sel Area / Lokasi & Departemen, bernomor per kelompok ('' bila kosong):
     * "Area:\n1. Kantor\nDepartemen:\n1. OHSEC".
     */
    public static function teksLokasi(array $lokasi): string
    {
        $baris = [];
        $dep = array_map(fn ($d) => (string) preg_replace('/^(?:departemen|dept\.?)\s+/iu', '', (string) $d) ?: (string) $d,
            (array) ($lokasi['departemen'] ?? []));
        foreach (['Area' => (array) ($lokasi['area'] ?? []), 'Departemen' => $dep] as $label => $isi) {
            if (!$isi) continue;
            $baris[] = $label.':';
            foreach (array_values($isi) as $i => $x) $baris[] = ($i + 1).'. '.$x;
        }

        return implode("\n", $baris);
    }

    /**
     * Isian Formulir Ketidaksesuaian satu temuan dari Rencana Audit:
     *  'bukti'   - baris Bukti (dokumen & rekaman diminta; bila Rencana Audit tidak
     *              memintanya: bukti bawaan dari metodenya, lalu isian temuan),
     *  'lokasi'  - sel Area / Lokasi & Departemen (area kosong di Rencana Audit
     *              memakai lokasi temuan),
     *  'rencana' - ['bukti' => bool, 'lokasi' => bool] isian berasal dari Rencana Audit.
     */
    public static function isianFormulir(array $indeks, SmkpFinding $t, SmkpAudit $a): array
    {
        $kode = (string) $t->kode_kriteria;
        $bukti = self::teksBukti($indeks, $kode);
        $buktiR = $bukti !== '';
        if (!$buktiR) $bukti = $t->buktiBawaan($a) ?: (string) $t->bukti;
        $lok = self::lokasi($indeks, $kode);
        $lokR = $lok['area'] || $lok['departemen'];
        $manual = trim((string) $t->lokasi);
        if (!$lok['area'] && $manual !== '') $lok['area'] = [$manual];
        $teks = self::teksLokasi($lok);

        return [
            'bukti'   => $bukti,
            'lokasi'  => $teks !== '' ? $teks : $manual,
            'rencana' => ['bukti' => $buktiR, 'lokasi' => $lokR],
        ];
    }

    /** Sel berisi beberapa nilai dipisah titik koma / baris baru. */
    private static function pecah(string $teks): array
    {
        $out = [];
        foreach (preg_split('/\s*(?:;|\r\n|\r|\n)\s*/u', trim($teks)) ?: [] as $x) {
            $x = trim((string) preg_replace('/\s+/u', ' ', $x), " \t,.");
            if ($x !== '' && $x !== '-') $out[] = $x;
        }

        return $out;
    }
}
