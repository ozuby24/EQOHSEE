<?php

namespace App\Support\Mohis;

/**
 * Prioritas kerja klinis lintas domain (Layer E blueprint).
 *
 * Prioritas mengatur URUTAN antrean dokter, bukan kelayakan kerja: tidak
 * satu pun skor, setinggi apa pun, mengubah status fit/unfit. Status itu
 * hanya lahir dari keputusan bertanda tangan dokter.
 */
final class Prioritas
{
    public const RENDAH = 'LOWER_PRIORITY';
    public const TINJAU = 'REVIEW_REQUIRED';
    public const TINGGI = 'HIGH_PRIORITY';
    public const URGENT = 'URGENT_CLINICAL_REVIEW';

    public const PERINGKAT = [self::RENDAH => 1, self::TINJAU => 2, self::TINGGI => 3, self::URGENT => 4];

    public const LABEL = [
        self::RENDAH => 'Prioritas rendah',
        self::TINJAU => 'Perlu ditinjau',
        self::TINGGI => 'Prioritas tinggi',
        self::URGENT => 'Review klinis segera',
    ];

    /** Jenis tugas tindak lanjut yang lahir dari prioritas sebuah pemeriksaan. */
    public const TUGAS = [
        self::TINJAU => 'Tinjau hasil & konseling',
        self::TINGGI => 'Review dokter perusahaan',
        self::URGENT => 'Review klinis segera',
    ];

    public static function peringkat(?string $p): int
    {
        // PHP 8.5: null sebagai kunci larik usang; prioritas kosong = peringkat 0.
        return $p === null ? 0 : (self::PERINGKAT[$p] ?? 0);
    }

    /** Prioritas tertinggi dari sebuah daftar; null bila kosong. */
    public static function tertinggi(iterable $daftar): ?string
    {
        $puncak = null;
        foreach ($daftar as $p) {
            if ($p !== null && self::peringkat($p) > self::peringkat($puncak)) $puncak = $p;
        }

        return $puncak;
    }

    /** Prioritas yang melahirkan tugas tindak lanjut. */
    public static function perluTugas(?string $p): bool
    {
        return self::peringkat($p) >= self::PERINGKAT[self::TINJAU];
    }
}
