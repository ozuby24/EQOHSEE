<?php

namespace App\Support\Mohis;

/**
 * Bentuk baku satu hasil skor — yang disimpan ke mohis_skor dan yang
 * digambar Explain Mode.
 *
 * Status:
 *  - dihitung        nilai dan kategori sah;
 *  - tidak_dihitung  input wajib hilang atau di luar kebijakan — daftar
 *                    `hilang` dan `peringatan` menjelaskan sebabnya, dan
 *                    nilainya NULL, tidak pernah nol (ST-01, ST-02);
 *  - di_luar_rentang instrumen tidak berlaku untuk pekerja ini (FIB-4 di
 *                    bawah 35 tahun) — nilai boleh tampil, kategorinya tidak;
 *  - mutu_rendah     uji tidak memenuhi mutu (spirometri D–F, audiometer
 *                    tanpa kalibrasi) — dikecualikan dari pemicu otomatis;
 *  - baseline        audiogram pertama yang sah, menjadi pembanding.
 */
final class Hasil
{
    public const DIHITUNG = 'dihitung';
    public const TIDAK_DIHITUNG = 'tidak_dihitung';
    public const DI_LUAR_RENTANG = 'di_luar_rentang';
    public const MUTU_RENDAH = 'mutu_rendah';
    public const BASELINE = 'baseline';

    public const LABEL_STATUS = [
        self::DIHITUNG => 'Dihitung',
        self::TIDAK_DIHITUNG => 'Tidak dihitung',
        self::DI_LUAR_RENTANG => 'Di luar rentang instrumen',
        self::MUTU_RENDAH => 'Mutu uji rendah',
        self::BASELINE => 'Baseline',
    ];

    /**
     * @param array<string, mixed> $rincian komponen, catatan, peringatan, masukan
     * @return array<string, mixed>
     */
    public static function dihitung(string $kode, float|int|null $nilai, ?string $kategori, ?int $tingkat, ?string $prioritas, array $rincian = [], ?int $x = null, ?int $y = null, string $status = self::DIHITUNG): array
    {
        return [
            'kode' => $kode, 'versi' => Registri::versi($kode), 'status' => $status,
            'nilai' => $nilai, 'kategori' => $kategori, 'tingkat' => $tingkat,
            'sumbu_x' => $x, 'sumbu_y' => $y, 'prioritas' => $prioritas,
            'rincian' => $rincian + ['hilang' => [], 'peringatan' => []],
        ];
    }

    /**
     * @param list<string> $hilang kode observasi yang wajib tetapi kosong
     * @param list<string> $peringatan
     * @return array<string, mixed>
     */
    public static function tidakDihitung(string $kode, array $hilang, array $peringatan = [], array $rincian = [], string $status = self::TIDAK_DIHITUNG): array
    {
        return [
            'kode' => $kode, 'versi' => Registri::versi($kode), 'status' => $status,
            'nilai' => null, 'kategori' => null, 'tingkat' => null,
            'sumbu_x' => null, 'sumbu_y' => null, 'prioritas' => null,
            'rincian' => ['hilang' => array_values(array_unique($hilang)), 'peringatan' => array_values(array_unique($peringatan))] + $rincian,
        ];
    }

    /** Hasil yang boleh memicu tindak lanjut otomatis. */
    public static function memicu(array $h): bool
    {
        return in_array($h['status'], [self::DIHITUNG, self::BASELINE], true) && Prioritas::perluTugas($h['prioritas'] ?? null);
    }
}
