<?php

namespace Tests\Unit;

use App\Support\Terbilang;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Bilangan dalam kata untuk kwitansi dan surat penawaran.
 *
 * Kata-kata di kwitansi gunanya satu: mencocokkan angka. Kata yang salah
 * satu huruf tidak membuat galat apa pun, hanya membuat kwitansi yang
 * dibaca bagian keuangan pelanggan bertentangan dengan dirinya sendiri.
 */
class TerbilangTest extends TestCase
{
    public static function bilangan(): array
    {
        return [
            'nol'                  => [0, 'nol'],
            'satu'                 => [1, 'satu'],
            'sepuluh'              => [10, 'sepuluh'],
            'sebelas'              => [11, 'sebelas'],
            'dua belas'            => [12, 'dua belas'],
            'sembilan belas'       => [19, 'sembilan belas'],
            'dua puluh'            => [20, 'dua puluh'],
            'dua puluh satu'       => [21, 'dua puluh satu'],
            'seratus'              => [100, 'seratus'],
            'seratus sebelas'      => [111, 'seratus sebelas'],
            'dua ratus'            => [200, 'dua ratus'],
            'seribu'               => [1_000, 'seribu'],
            'seribu lima ratus'    => [1_500, 'seribu lima ratus'],
            'dua ribu'             => [2_000, 'dua ribu'],
            'sebelas ribu'         => [11_000, 'sebelas ribu'],
            'seratus ribu'         => [100_000, 'seratus ribu'],
            'seratus sebelas ribu' => [111_000, 'seratus sebelas ribu'],
            'satu juta'            => [1_000_000, 'satu juta'],
            'satu juta seribu'     => [1_001_000, 'satu juta seribu'],
            'tiga juta'            => [3_000_000, 'tiga juta'],
            'enam juta'            => [6_000_000, 'enam juta'],
            'dua juta lima ratus ribu' => [2_500_000, 'dua juta lima ratus ribu'],
            'sebelas juta'         => [11_000_000, 'sebelas juta'],
            'satu miliar'          => [1_000_000_000, 'satu miliar'],
            'campuran'             => [12_345_678, 'dua belas juta tiga ratus empat puluh lima ribu enam ratus tujuh puluh delapan'],
            'satu triliun'         => [1_000_000_000_000, 'satu triliun'],
            'negatif'              => [-1_500, 'minus seribu lima ratus'],
        ];
    }

    #[Test]
    #[DataProvider('bilangan')]
    public function angka_ditulis_dengan_ejaan_kwitansi(int $n, string $kata): void
    {
        $this->assertSame($kata, Terbilang::angka($n));
    }

    #[Test]
    public function rupiah_diawali_huruf_besar_dan_ditutup_kata_rupiah(): void
    {
        $this->assertSame('Enam juta rupiah', Terbilang::rupiah(6_000_000));
        $this->assertSame('Nol rupiah', Terbilang::rupiah(0));
        $this->assertSame('Seratus ribu rupiah', Terbilang::rupiah(100_000));
    }

    #[Test]
    public function tidak_ada_spasi_ganda_atau_tersisa(): void
    {
        foreach ([20, 100, 1_000, 1_000_000, 20_000_000, 100_000_000, 1_000_500, 10_000_000_000] as $n) {
            $kata = Terbilang::angka($n);
            $this->assertSame(trim($kata), $kata, "Spasi tersisa pada {$n}.");
            $this->assertStringNotContainsString('  ', $kata, "Spasi ganda pada {$n}.");
        }
    }
}
