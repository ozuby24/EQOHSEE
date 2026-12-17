<?php

namespace App\Support;

use App\Models\SmkpAudit;

/**
 * Kalimat PLOR: Problem, Location, Objective evidence, Reference (port
 * App\Services\Smkp\Plor DBEST, Desember 2026).
 *
 *  - P  parameter penilaian (deskripsi tingkat nilai Kepdirjen 185) bersubjek nama perusahaan;
 *  - L  area dari Susunan Kegiatan / Observasi Rencana Audit (tanpa area: departemen auditi);
 *  - O  metode Rencana Audit (dokumen & rekaman yang diminta menyusul bersama bukti per dokumen);
 *  - R  acuan seperti Rekapitulasi: "Sub Elemen I.4 Komunikasi Kebijakan".
 *
 * Nilai penuh : "P, berdasarkan hasil O di L. Hal ini sesuai dengan R."
 * Di bawahnya : "P, berdasarkan hasil O di L. Hal ini tidak sesuai dengan R." (Smkp::deskripsiTemuan)
 *
 * Dipakai rekomendasi catatan auditor (Penilaian), keterangan bawaan Formulir
 * Kesesuaian, serta bukti & lokasi bawaan deskripsi temuan — satu sumber.
 */
final class SmkpPlor
{
    /** Banyak nama yang disebut per kelompok; sisanya dihitung ("dan 3 area lainnya"). */
    public const SEBUT_BUKTI = 2;
    public const SEBUT_AREA = 3;

    /** Batas catatan auditor (rekomendasi PLOR terpanjang ±1.800 karakter). */
    public const MAKS_CATATAN = 3000;

    /** @var array<string, array> kunci audit+isi Rencana => konteks (satu permintaan) */
    private static array $memo = [];

    /** Bahan bersama satu audit: indeks Rencana Audit, metode per kriteria, nama perusahaan. */
    public static function konteks(SmkpAudit $a): array
    {
        $r = (array) ($a->rencana ?? []);
        $pt = SmkpKesesuaian::namaPerusahaan($a);
        $jasa = SmkpKesesuaian::jasa($a);
        $kunci = (int) $a->id.':'.md5(serialize([$r, $pt, $jasa]));
        if (!isset(self::$memo[$kunci])) {
            if (count(self::$memo) >= 8) self::$memo = [];
            self::$memo[$kunci] = [
                'indeks' => SmkpRencanaTemuan::indeks($r),
                'metode' => SmkpMetode::ringkas($r),
                'pt'     => $pt,
                'jasa'   => $jasa,
            ];
        }

        return self::$memo[$kunci];
    }

    /**
     * O untuk kalimat kesesuaian: "hasil tinjauan dokumen A dan B, rekaman C serta observasi".
     * Tanpa dokumen & rekaman di Rencana Audit: dari metodenya; '' bila keduanya kosong.
     */
    public static function frasaBukti(array $ks, string $kode): string
    {
        $grup = [];
        foreach (SmkpRencanaTemuan::dokumen($ks['indeks'], $kode) as $d) {
            $nama = self::namaRingkas((string) $d['nama']);
            if ($nama !== '' && !in_array($nama, $grup[$d['jenis']] ?? [], true)) $grup[$d['jenis']][] = $nama;
        }
        $bagian = [];
        foreach (['Dokumen' => 'dokumen', 'Rekaman' => 'rekaman'] as $jenis => $kata) {
            if (!empty($grup[$jenis])) $bagian[] = $kata.' '.self::sebut($grup[$jenis], self::SEBUT_BUKTI, $kata);
        }
        $ada = (bool) $bagian;
        if ($ada) $bagian[0] = 'tinjauan '.$bagian[0];
        // Metode Rencana Audit (wawancara, observasi, ...); tinjauan dokumen/rekaman sudah disebut namanya.
        foreach (SmkpMetode::pisahMetode(self::metode($ks, $kode)) as $m) {
            if ($ada && preg_match('/^(?:tinjauan|peninjauan)(?![\p{L}\p{N}])/iu', $m)) continue;
            $m = self::metodeKalimat($m);
            if ($m !== '' && !in_array($m, $bagian, true)) $bagian[] = $m;
        }

        return $bagian ? 'hasil '.self::gabung($bagian, ' serta ') : '';
    }

    /** "Tinjauan Dokumen & Rekaman" → "tinjauan dokumen dan rekaman"; nama diri (KTT, PT X) tetap. */
    private static function metodeKalimat(string $m): string
    {
        $m = str_replace(' & ', ' dan ', self::rapi($m));

        return (string) preg_replace_callback(
            '/(?<![\p{L}\p{N}])(Tinjauan|Peninjauan|Wawancara|Observasi|Pengamatan|Inspeksi|Verifikasi|Pemeriksaan|Pengujian|Pengukuran|Dokumen|Rekaman|Lapangan|Dengan|Dan|Serta)(?![\p{L}\p{N}])/u',
            fn ($x) => mb_strtolower($x[1]),
            $m
        );
    }

    /** L: "Area kantor, Area port dan 2 area lainnya"; tanpa area: "Departemen OHSEC dan HRGA". */
    public static function frasaLokasi(array $ks, string $kode): string
    {
        $l = SmkpRencanaTemuan::lokasi($ks['indeks'], $kode);
        if ($l['area']) return self::sebut($l['area'], self::SEBUT_AREA, 'area');
        if ($l['departemen']) {
            $dep = [];
            foreach ($l['departemen'] as $d) {
                $d = trim((string) preg_replace('/^(?:departemen|dept\.?)\s+/iu', '', (string) $d)) ?: (string) $d;
                if (!in_array($d, $dep, true)) $dep[] = $d;
            }

            return 'Departemen '.self::sebut($dep, self::SEBUT_AREA, 'departemen');
        }

        return '';
    }

    /**
     * Area Rencana Audit untuk deskripsi temuan yang lokasinya kosong — kecuali
     * auditor sudah menuliskan dasar & lokasinya sendiri: uraian memuat
     * "berdasarkan …", atau bukti yang diketik (bukan bawaan) memuat "di …".
     * Sama dengan lokasiCadangan() di Smkp/Temuan.vue.
     */
    public static function lokasiCadangan(?string $lokasiRencana, ?string $uraian, ?string $bukti, ?string $buktiBawaan = null): string
    {
        $l = trim((string) $lokasiRencana);
        if ($l === '' || preg_match('/(?<![\p{L}\p{N}])berdasarkan(?![\p{L}\p{N}])/iu', (string) $uraian)) return '';
        $b = self::rapi((string) $bukti);
        if ($b !== '' && ($buktiBawaan === null || $b !== self::rapi($buktiBawaan)) && preg_match('/(?<![\p{L}\p{N}])di\s/iu', $b)) return '';

        return $l;
    }

    /**
     * Rekomendasi catatan auditor PLOR satu butir pada $nilai (0..maks); '' untuk
     * N/A, belum dinilai, atau bila parameter penilaian nilai itu tidak ada.
     *
     * @param array $butir ['kode', 'nama', 'maks'] (Smkp::butirSub)
     */
    public static function catatan(array $ks, array $butir, mixed $nilai, ?string $o = null, ?string $l = null, ?string $om = null): string
    {
        if (!is_numeric($nilai)) return '';
        $kode = (string) $butir['kode'];
        $l ??= self::frasaLokasi($ks, $kode);
        if ((float) $nilai >= (float) $butir['maks']) return self::kesesuaian($ks, $butir, $o ?? self::frasaBukti($ks, $kode), $l);
        $p = trim((string) Smkp::uraianPenerapan($kode, (float) $nilai, $ks['pt'], $ks['jasa']));
        // Temuan: bukti cukup yang menjadi temuan — bawaannya metode Rencana Audit.
        $om ??= self::frasaMetode($ks, $kode);

        return $p === '' ? '' : Smkp::deskripsiTemuan($kode, $p, $om, '', $l);
    }

    /** Rekomendasi untuk setiap nilai 0..maks satu butir: [nilai => kalimat]. */
    public static function semuaNilai(array $ks, array $butir): array
    {
        $kode = (string) $butir['kode'];
        $o = self::frasaBukti($ks, $kode);
        $om = self::frasaMetode($ks, $kode);
        $l = self::frasaLokasi($ks, $kode);
        $out = [];
        for ($n = 0; $n <= (int) $butir['maks']; $n++) $out[$n] = self::catatan($ks, $butir, $n, $o, $l, $om);

        return $out;
    }

    /**
     * Bukti temuan bawaan: metode Rencana Audit saja, tanpa daftar nama dokumen —
     * seperti contoh Laporan Audit SMKP "berdasarkan hasil tinjauan dokumen,
     * rekaman dan wawancara". Sub-elemen berincian: metode seluruh rinciannya.
     * '' bila Rencana Audit tidak menetapkan metode maupun dokumen.
     */
    public static function frasaMetode(array $ks, string $kode): string
    {
        $daftar = [$kode];
        if (Smkp::punyaRincian($kode)) {
            foreach (Smkp::elemen() as $e) {
                foreach ($e['sub'] as $s) {
                    if ($s['kode'] === $kode) $daftar = array_merge($daftar, array_column(Smkp::butirSub($s), 'kode'));
                }
            }
        }
        $tinjau = [];
        $lain = [];
        foreach ($daftar as $k) {
            foreach (SmkpMetode::pisahMetode(self::metode($ks, (string) $k)) as $m) {
                $m = self::metodeKalimat($m);
                if (preg_match('/^(?:tinjauan|peninjauan)(?![\p{L}\p{N}])\s*(.*)$/u', $m, $x)) {
                    foreach (preg_split('/\s*(?:,|&|(?<![\p{L}\p{N}])(?:dan|serta)(?![\p{L}\p{N}]))\s*/u', $x[1]) ?: [] as $j) {
                        $j = trim((string) $j);
                        if ($j !== '' && !in_array($j, $tinjau, true)) $tinjau[] = $j;
                    }
                    continue;
                }
                if ($m !== '' && !in_array($m, $lain, true)) $lain[] = $m;
            }
        }
        // Dokumen/rekaman diminta tanpa baris metode tinjauan tersendiri: jenisnya saja.
        if (!$tinjau) {
            foreach (SmkpRencanaTemuan::dokumen($ks['indeks'], $kode) as $d) {
                $j = mb_strtolower((string) $d['jenis']);
                if ($j !== '' && !in_array($j, $tinjau, true)) $tinjau[] = $j;
            }
        }
        $bagian = $tinjau ? array_merge(['tinjauan '.$tinjau[0]], array_slice($tinjau, 1), $lain) : $lain;

        return $bagian ? 'hasil '.self::gabung($bagian, ' dan ') : '';
    }

    /** Keterangan Formulir Kesesuaian: "PT X telah …, berdasarkan hasil O di L. Hal ini sesuai dengan R." */
    public static function kesesuaian(array $ks, array $butir, ?string $o = null, ?string $l = null): string
    {
        $kode = (string) $butir['kode'];

        return self::kalimatSesuai(
            SmkpKesesuaian::bawaan($butir, $ks['pt'], $ks['jasa']),
            $o ?? self::frasaBukti($ks, $kode),
            $l ?? self::frasaLokasi($ks, $kode),
            Smkp::acuanReferensi($kode)
        );
    }

    /**
     * Kalimat kesesuaian PLOR: "P, berdasarkan hasil O di L. Hal ini sesuai dengan R.";
     * uraian berbutir: "Berdasarkan hasil O di L, P:" lalu butir per baris.
     */
    public static function kalimatSesuai(?string $p, ?string $o, ?string $l, ?string $r): string
    {
        $p = rtrim(trim((string) $p), " \t.;,");
        $o = self::rapi((string) $o);
        $l = self::rapi((string) $l);
        $r = trim((string) $r);
        $dasar = $o !== '' ? 'berdasarkan '.(preg_match(Smkp::KATA_METODE_BUKTI, $o) ? 'hasil ' : '').$o : '';
        if ($l !== '') $dasar .= ($dasar !== '' ? ' di ' : 'di ').$l;
        $tutup = $r !== '' ? ' Hal ini sesuai dengan '.$r.'.' : '';

        $baris = Smkp::butirUraian($p);
        if ($baris) {
            $awal = $baris[0];
            if ($dasar !== '') {
                // Subjek nama diri ("PT X …") tetap berhuruf kapital setelah "Berdasarkan …, ".
                $awal = mb_strtoupper(mb_substr($dasar, 0, 1)).mb_substr($dasar, 1).', '
                    .(preg_match('/^\p{Lu}\p{Ll}+(?![\p{L}\p{N}])/u', $awal) && !preg_match('/^PT\b/u', $awal)
                        ? mb_strtolower(mb_substr($awal, 0, 1)).mb_substr($awal, 1) : $awal);
            }
            if (!preg_match('/[.:]$/u', $awal)) $awal .= ':';

            return $awal."\n".implode("\n", array_slice($baris, 1)).'.'.$tutup;
        }

        return $p.($dasar !== '' ? Smkp::sambungDasar($dasar) : '').'.'.$tutup;
    }

    /** Metode Rencana Audit kriteria itu (atau sub-elemennya). */
    private static function metode(array $ks, string $kode): string
    {
        $sub = implode('.', array_slice(explode('.', $kode), 0, 2));

        return (string) (($ks['metode'][$kode] ?? $ks['metode'][$sub] ?? [])['metode'] ?? '');
    }

    /** Nama untuk kalimat: tanpa keterangan dalam kurung dan tanpa kata jenis di depannya. */
    private static function namaRingkas(string $nama): string
    {
        $n = self::rapi($nama);
        $r = $n;
        for ($i = 0; $i < 2; $i++) $r = (string) preg_replace('/\s*\([^()]*\)/u', '', $r);
        $r = trim((string) preg_replace('/^(?:dokumen|rekaman)\s+(?=\S)/iu', '', trim($r)), " \t,;:.");

        return $r !== '' ? $r : $n;
    }

    private static function rapi(string $x): string
    {
        return trim((string) preg_replace('/[ \t\r\n]+/u', ' ', $x), " \t.;,:");
    }

    /** "A", "A dan B", "A, B dan C", "A, B dan 4 area lainnya". */
    private static function sebut(array $daftar, int $batas, string $kata): string
    {
        $daftar = array_values($daftar);
        $tampil = array_slice($daftar, 0, $batas);
        $sisa = count($daftar) - count($tampil);
        if ($sisa > 0) $tampil[] = $sisa.' '.$kata.' lainnya';

        return self::gabung($tampil, ' dan ');
    }

    /** "A", "A{akhir}B", "A, B{akhir}C". */
    private static function gabung(array $daftar, string $akhir): string
    {
        $daftar = array_values($daftar);
        if (count($daftar) < 2) return (string) ($daftar[0] ?? '');
        $ujung = array_pop($daftar);

        return implode(', ', $daftar).$akhir.$ujung;
    }
}
