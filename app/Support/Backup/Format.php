<?php

namespace App\Support\Backup;

final class Format
{
    public static function ukuran(?int $byte): ?string
    {
        if ($byte === null) return null;
        if ($byte < 1024) return $byte.' B';

        $satuan = ['KB', 'MB', 'GB', 'TB'];
        $n = $byte / 1024;
        $i = 0;
        while ($n >= 1024 && $i < count($satuan) - 1) { $n /= 1024; $i++; }

        return number_format($n, $n >= 100 ? 0 : 1, ',', '.').' '.$satuan[$i];
    }

    /** @param array{terpakai:int,batas:?int} $k */
    public static function ukuranSisa(array $k): string
    {
        return $k['batas'] ? (string) self::ukuran(max(0, $k['batas'] - $k['terpakai'])) : 'tidak dibatasi';
    }

    public static function durasi(?int $detik): ?string
    {
        if ($detik === null) return null;
        if ($detik < 60) return $detik.' dtk';
        $m = intdiv($detik, 60);
        if ($m < 60) return $m.' mnt '.($detik % 60).' dtk';

        return intdiv($m, 60).' jam '.($m % 60).' mnt';
    }
}
