<?php

namespace App\Support;

/**
 * Bilangan dalam kata, untuk kwitansi dan surat penawaran.
 *
 * Kwitansi Indonesia selalu memuat "terbilang": nilainya ditulis dua
 * kali, satu kali dengan angka dan satu kali dengan kata, supaya angka
 * yang diubah tangan sesudah dicetak tidak lolos tanpa terlihat. Karena
 * itu kata-katanya lahir dari angka yang SAMA yang tertulis di dokumen,
 * di peladen, dan tidak pernah diketik ulang di layar.
 *
 * Mengikuti ejaan yang dipakai pada kwitansi resmi: "seratus", "seribu",
 * tetapi "satu juta" dan "satu miliar"; belasan memakai "belas"; 11
 * ditulis "sebelas".
 */
final class Terbilang
{
    private const SATUAN = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

    /** 6.000.000 → "enam juta" */
    public static function angka(int $n): string
    {
        if ($n === 0) return 'nol';
        if ($n < 0) return 'minus '.self::angka(-$n);

        return self::bagian($n);
    }

    /** 6.000.000 → "Enam juta rupiah" */
    public static function rupiah(int $n): string
    {
        return ucfirst(self::angka($n)).' rupiah';
    }

    private static function bagian(int $n): string
    {
        if ($n === 0) return '';
        if ($n < 12) return self::SATUAN[$n];
        if ($n < 20) return self::SATUAN[$n - 10].' belas';
        if ($n < 100) return trim(self::SATUAN[intdiv($n, 10)].' puluh '.self::bagian($n % 10));
        if ($n < 200) return trim('seratus '.self::bagian($n - 100));
        if ($n < 1_000) return trim(self::SATUAN[intdiv($n, 100)].' ratus '.self::bagian($n % 100));
        if ($n < 2_000) return trim('seribu '.self::bagian($n - 1_000));
        if ($n < 1_000_000) return trim(self::bagian(intdiv($n, 1_000)).' ribu '.self::bagian($n % 1_000));
        if ($n < 1_000_000_000) return trim(self::bagian(intdiv($n, 1_000_000)).' juta '.self::bagian($n % 1_000_000));
        if ($n < 1_000_000_000_000) return trim(self::bagian(intdiv($n, 1_000_000_000)).' miliar '.self::bagian($n % 1_000_000_000));

        return trim(self::bagian(intdiv($n, 1_000_000_000_000)).' triliun '.self::bagian($n % 1_000_000_000_000));
    }
}
