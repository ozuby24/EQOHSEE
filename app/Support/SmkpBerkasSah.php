<?php

namespace App\Support;

use App\Models\SmkpAudit;

/**
 * Berkas sah audit SMKP (port DBEST #34): pindaian berkas audit yang sudah
 * ditandatangani basah dan dicap, sebagai bukti bahwa berkas keluaran
 * aplikasi telah disahkan. Tanda tangan digital tetap boleh dipakai; bila
 * tidak, berkas dicetak untuk tanda tangan basah lalu pindaiannya diunggah
 * di pusat berkas (halaman Formulir).
 *
 * Satu berkas per dokumen, di smkp_audits.ttd_formulir:
 *   {"sah": {"laporan": {"nama": "Laporan bertanda tangan.pdf",
 *            "jalur": "berkas-sah/7/laporan-acak.pdf", "mime": "application/pdf",
 *            "ukuran": 123456, "waktu": "2026-12-18 15:20", "oleh": "..."}}}
 * Laporan Audit wajib diunggah sebelum audit masuk tahap Pelaporan (selesai).
 */
class SmkpBerkasSah
{
    /** Dokumen yang dapat diunggah, kunci sama dengan daftar di halaman Formulir. */
    public const DOKUMEN = [
        'berita-acara'    => 'Berita Acara Tahap I',
        'rencana'         => 'Rencana Audit',
        'hadir-pembukaan' => 'Daftar Hadir Rapat Pembukaan',
        'penilaian'       => 'Formulir Kriteria Audit',
        'kesesuaian'      => 'Formulir Kesesuaian',
        'ketidaksesuaian' => 'Formulir Ketidaksesuaian & Tindak Lanjut',
        'rekapitulasi'    => 'Rekapitulasi Ketidaksesuaian',
        'rekomendasi'     => 'Rekomendasi & Peluang untuk Perbaikan',
        'hadir-penutupan' => 'Daftar Hadir Rapat Penutupan',
        'tindak-lanjut'   => 'Rencana Tindak Lanjut Ketidaksesuaian',
        'respon'          => 'Respon Manajemen',
        'laporan'         => 'Laporan Audit',
    ];

    /** Wajib diunggah sebelum audit selesai. */
    public const WAJIB = ['laporan'];

    /** Pindaian: PDF atau gambar. */
    public const EKSTENSI = ['pdf', 'jpg', 'jpeg', 'png'];

    public const MIME = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    /** Batas ukuran satu pindaian, KB. */
    public const MAKS_KB = 20480;

    public const FOLDER = 'berkas-sah';

    public static function folder(int $id): string
    {
        return self::FOLDER.'/'.$id;
    }

    /** Jalur di dalam folder berkas sah audit ini (bukan jalur titipan). */
    public static function milik(SmkpAudit $a, mixed $jalur): bool
    {
        return is_string($jalur) && str_starts_with($jalur, self::folder($a->id).'/') && !str_contains($jalur, '..');
    }

    /** Berkas sah tersimpan per kunci dokumen, urut DOKUMEN. */
    public static function daftar(SmkpAudit $a): array
    {
        $sah = (array) (((array) ($a->ttd_formulir ?? []))['sah'] ?? []);
        $out = [];
        foreach (array_keys(self::DOKUMEN) as $k) {
            $b = $sah[$k] ?? null;
            if (is_array($b) && self::milik($a, $b['jalur'] ?? null)) $out[$k] = $b;
        }

        return $out;
    }

    /** Ringkasan untuk halaman: tanpa jalur penyimpanan. */
    public static function ringkas(SmkpAudit $a): array
    {
        return array_map(fn (array $b) => [
            'nama'   => (string) ($b['nama'] ?? ''),
            'ukuran' => (int) ($b['ukuran'] ?? 0),
            'waktu'  => (string) ($b['waktu'] ?? ''),
            'oleh'   => (string) ($b['oleh'] ?? ''),
        ], self::daftar($a));
    }

    /** Label dokumen wajib yang belum diunggah. */
    public static function kurang(SmkpAudit $a): array
    {
        $ada = self::daftar($a);

        return array_values(array_map(fn ($k) => self::DOKUMEN[$k], array_filter(self::WAJIB, fn ($k) => !isset($ada[$k]))));
    }

    /** Pesan penolakan penyelesaian audit; null bila berkas wajib lengkap. */
    public static function pesanSelesai(SmkpAudit $a): ?string
    {
        $kurang = self::kurang($a);

        return $kurang
            ? 'Unggah dulu pindaian '.implode(', ', $kurang).' yang sudah ditandatangani dan dicap (halaman Formulir, tombol Unggah berkas sah) sebelum audit masuk tahap Pelaporan.'
            : null;
    }
}
