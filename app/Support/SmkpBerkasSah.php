<?php

namespace App\Support;

use App\Models\SmkpAudit;

/**
 * Berkas sah audit SMKP (port DBEST App\Services\Smkp\BerkasSah): pindaian
 * Laporan Audit dan lampirannya yang sudah ditandatangani dan dicap, sebagai
 * bukti formulir keluaran EQOHSEE telah disahkan. Tanda tangan digital boleh
 * dipakai; bila tidak, berkas dicetak untuk tanda tangan basah lalu
 * pindaiannya diunggah di halaman Isian Laporan.
 *
 * Satu berkas per dokumen, tersimpan di smkp_audits.ttd_formulir (disk local):
 *   {"sah": {"laporan": {"nama": "Laporan bertanda tangan.pdf",
 *            "jalur": "smkp-sah/7/acak.pdf", "mime": "application/pdf",
 *            "ukuran": 123456, "waktu": "2026-12-06 15:20", "oleh": "…"}}}
 * Laporan Audit wajib diunggah sebelum audit dinyatakan selesai (tahap Pelaporan).
 */
final class SmkpBerkasSah
{
    /** Dokumen yang dapat diunggah, urut lampiran Laporan KaIT 2025. */
    public const DOKUMEN = [
        'laporan'         => 'Laporan Audit Internal SMKP',
        'penilaian'       => 'Lampiran 1 – Formulir Kriteria Audit',
        'tindak-lanjut'   => 'Lampiran 2 – Rencana Tindak Lanjut Audit',
        'hadir-pembukaan' => 'Lampiran 3 – Daftar Hadir Pertemuan Pembukaan',
        'hadir-penutupan' => 'Lampiran 4 – Daftar Hadir Pertemuan Penutupan',
        'respon'          => 'Lampiran 5 – Respon Manajemen',
        'berita-acara'    => 'Lampiran 6 – Berita Acara Tahap I',
        'rencana-audit'   => 'Lampiran 7 – Rencana Audit Tahap II',
    ];

    /** Wajib diunggah sebelum audit selesai. */
    public const WAJIB = ['laporan'];

    /** Pindaian: PDF atau gambar. */
    public const JENIS = ['pdf', 'jpg', 'jpeg', 'png'];

    public const MIME = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    /** Batas ukuran satu pindaian (KB). */
    public const MAKS_KB = 20480;

    public static function folder(int $id): string
    {
        return 'smkp-sah/'.$id;
    }

    /** Jalur milik folder berkas sah audit ini (bukan isian lain). */
    public static function milik(SmkpAudit $a, mixed $jalur): bool
    {
        return is_string($jalur) && str_starts_with($jalur, self::folder((int) $a->id).'/') && !str_contains($jalur, '..');
    }

    /**
     * Berkas sah yang tersimpan, per kunci dokumen, urut DOKUMEN.
     *
     * @return array<string, array{nama: string, jalur: string, mime: string, ukuran: int, waktu: string, oleh: string}>
     */
    public static function daftar(SmkpAudit $a): array
    {
        $t = (array) ($a->ttd_formulir ?? []);
        $out = [];
        foreach (array_keys(self::DOKUMEN) as $k) {
            $b = $t['sah'][$k] ?? null;
            if (is_array($b) && self::milik($a, $b['jalur'] ?? null)) $out[$k] = $b;
        }

        return $out;
    }

    /** Label dokumen wajib yang belum diunggah. @return string[] */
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
            ? 'Unggah dulu '.implode(', ', $kurang).' yang sudah ditandatangani dan dicap (halaman Isian Laporan, bagian Berkas Sah) sebelum audit dinyatakan selesai.'
            : null;
    }

    /** Daftar untuk halaman: semua dokumen, berkas yang sudah ada beserta tautannya. */
    public static function untukHalaman(SmkpAudit $a): array
    {
        $ada = self::daftar($a);
        $out = [];
        foreach (self::DOKUMEN as $k => $label) {
            $b = $ada[$k] ?? null;
            $out[] = [
                'kunci' => $k,
                'label' => $label,
                'wajib' => in_array($k, self::WAJIB, true),
                'berkas' => $b ? [
                    'nama'   => (string) ($b['nama'] ?? ''),
                    'ukuran' => (int) ($b['ukuran'] ?? 0),
                    'waktu'  => (string) ($b['waktu'] ?? ''),
                    'oleh'   => (string) ($b['oleh'] ?? ''),
                    'pdf'    => ($b['mime'] ?? '') === self::MIME['pdf'],
                    'url'    => route('smkp.sah.lihat', [$a->id, $k]),
                ] : null,
            ];
        }

        return $out;
    }
}
