<?php

namespace App\Support\Mohis;

/**
 * Supresi sel kecil untuk angka agregat.
 *
 * Dua lapis:
 *  1. KELOMPOK — departemen, SEG, atau kuartal yang anggotanya di bawah
 *     ambang tidak ditampilkan sama sekali, untuk siapa pun. Bila tepat
 *     satu kelompok tersupresi, kelompok terkecil berikutnya ikut
 *     disupresi: tanpa itu, isi kelompok tersembunyi dapat dihitung dari
 *     total dikurangi kelompok lain (supresi sekunder).
 *  2. SEL — hitungan 1 sampai ambang−1 di dalam tabulasi silang (peta
 *     RAHMA, KDIGO, aliran kohort) disamarkan menjadi "<n" bagi peran
 *     tanpa akses klinis. Tenaga kesehatan melihat angkanya, sebab rekam
 *     individunya memang terbuka bagi mereka. Sel yang disamarkan
 *     sendirian di dalam satu total ditemani sel terkecil berikutnya
 *     (partisi/berjenjang): satu-satunya sel tertutup selalu dapat
 *     dihitung ulang dari totalnya.
 */
final class Privasi
{
    public const MINIMUM = 5;

    public static function ambang(\App\Models\Mohis\Setelan|int|null $s): int
    {
        $n = is_int($s) ? $s : (int) ($s?->ambang_supresi ?? self::MINIMUM);

        return max(self::MINIMUM, $n);
    }

    /**
     * @param array<string|int, int> $n kelompok => jumlah anggota
     * @return array<string|int, bool> kelompok => disupresi
     */
    public static function kelompok(array $n, int $ambang): array
    {
        $ambang = max(self::MINIMUM, $ambang);
        $s = [];
        foreach ($n as $k => $v) $s[$k] = $v > 0 && $v < $ambang;

        if (count(array_filter($s)) === 1) {
            $calon = [];
            foreach ($n as $k => $v) {
                if (!$s[$k] && $v > 0) $calon[$k] = $v;
            }
            if ($calon !== []) {
                asort($calon);
                $s[array_key_first($calon)] = true;
            }
        }

        return $s;
    }

    /** Sel tabulasi silang: null berarti tampil "<ambang". */
    public static function sel(int $v, int $ambang, bool $klinis): ?int
    {
        return !$klinis && $v > 0 && $v < max(self::MINIMUM, $ambang) ? null : $v;
    }

    /**
     * Supresi sekunder satu partisi — sel-sel yang jumlahnya tampil (atau
     * dapat dihitung) sebagai total. Bila tepat satu sel tertutup,
     * nilainya sama dengan total dikurangi sel lain; karena itu sel
     * positif terkecil berikutnya ikut ditutup. Bila tidak ada calon,
     * total-lah yang harus disembunyikan (unsur kedua = false).
     *
     * @param array<array-key, ?int> $tampil sesudah supresi primer (null = tertutup)
     * @param array<array-key, int> $asli nilai sebenarnya
     * @return array{0: array<array-key, ?int>, 1: bool}
     */
    public static function partisi(array $tampil, array $asli): array
    {
        $tutup = array_keys(array_filter($tampil, fn ($v) => $v === null));
        if (count($tutup) !== 1) return [$tampil, true];

        $calon = [];
        foreach ($tampil as $k => $v) {
            if ($v !== null && ($asli[$k] ?? 0) > 0) $calon[$k] = $asli[$k];
        }
        if ($calon === []) return [$tampil, false];

        asort($calon);
        $tampil[array_key_first($calon)] = null;

        return [$tampil, true];
    }

    /**
     * Tabulasi dua tingkat: kelompok membagi total, sel membagi
     * kelompoknya (mis. kategori RAHMA → sel peta 3×3). Kelompok yang
     * tertutup ikut menutup seluruh sel positifnya — tanpa itu nilai
     * kelompok dapat dijumlahkan kembali dari selnya.
     *
     * @param array<array-key, array<array-key, int>> $kelompok kelompok => [sel => n]
     * @return array{kelompok: array<array-key, ?int>, sel: array<array-key, array<array-key, ?int>>, total: bool}
     */
    public static function berjenjang(array $kelompok, int $ambang, bool $klinis): array
    {
        $asli = array_map('array_sum', $kelompok);
        [$tampil, $total] = self::partisi(array_map(fn ($v) => self::sel($v, $ambang, $klinis), $asli), $asli);
        $tutupSemua = fn (array $isi) => array_map(fn ($v) => $v > 0 ? null : 0, $isi);

        $sel = [];
        foreach ($kelompok as $k => $isi) {
            if ($tampil[$k] === null) {
                $sel[$k] = $tutupSemua($isi);
                continue;
            }
            [$t, $ok] = self::partisi(array_map(fn ($v) => self::sel($v, $ambang, $klinis), $isi), $isi);
            $sel[$k] = $ok ? $t : $tutupSemua($isi);
        }

        return ['kelompok' => $tampil, 'sel' => $sel, 'total' => $total];
    }
}
