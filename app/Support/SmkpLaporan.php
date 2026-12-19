<?php

namespace App\Support;

/**
 * Bantu Laporan Audit SMKP tata laporan yang dikirim ke KaIT 2025 (port
 * DBEST App\Services\Smkp\Laporan): sebutan singkat auditi, jumlah pekerja
 * bagian 2.1, dan Ruang Lingkup Rencana Audit per area (bab 3). Sistematika
 * dan kalimat bakunya disusun di Pages/Print/Smkp/LaporanAudit.vue.
 */
final class SmkpLaporan
{
    /**
     * Sebutan singkat auditi di laporan: "PT Cemerlang Asa Mandiri" → "PT CAM"
     * (inisial bila namanya dua kata atau lebih); nama satu kata tetap utuh.
     */
    public static function singkatan(string $pt): string
    {
        $pt = trim($pt);
        $kata = preg_split('/[^\pL\pN]+/u', (string) preg_replace('/\b(PT|CV|Tbk|Persero)\b\.?/i', ' ', $pt), -1, PREG_SPLIT_NO_EMPTY);
        if (count($kata) < 2) return $pt;

        $kode = mb_strtoupper(mb_substr(implode('', array_map(fn ($w) => mb_substr($w, 0, 1), $kata)), 0, 6));

        return (preg_match('/^CV\b/i', $pt) ? 'CV ' : 'PT ').$kode;
    }

    /** Jumlah pekerja di 2.1: isian laporan, atau jumlah Tahap I ("1820" → "1.820"). */
    public static function jumlahPekerja(?string $isian, ?string $tahap1): string
    {
        $isian = trim((string) $isian);
        if ($isian !== '') return $isian;
        $t = trim((string) $tahap1);

        return preg_match('/^\d+$/', $t) ? number_format((int) $t, 0, ',', '.') : $t;
    }

    /**
     * Ruang Lingkup Rencana Audit berkategori: baris yang diakhiri titik dua
     * menjadi judul area ("Area Kantor IUP :"), baris berikutnya lokasinya.
     * Penanda butir di awal baris (-, •, 1.) dibuang.
     *
     * @return array<int, array{judul: string, butir: string[]}>
     */
    public static function lingkup(?string $teks): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $teks) as $b) {
            $t = trim((string) preg_replace('/^\s*(?:[-•*·]|\d+[.)])\s+/u', '', $b));
            if ($t === '') continue;
            if (preg_match('/^(.*?)\s*:\s*$/u', $t, $m)) {
                $out[] = ['judul' => trim($m[1]), 'butir' => []];
                continue;
            }
            if (!$out) $out[] = ['judul' => '', 'butir' => []];
            $out[count($out) - 1]['butir'][] = $t;
        }

        return $out;
    }
}
