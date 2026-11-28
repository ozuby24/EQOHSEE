<?php

namespace App\Support\Anggota;

use Illuminate\Support\Carbon;

/**
 * Prorata upgrade (FSD §7.2). Semua bilangan bulat rupiah: tagihan
 * dibulatkan ke ATAS, kredit ke BAWAH, dan tidak pernah negatif.
 *
 *   tagihan = ceil((harga_baru − harga_lama) × hari_sisa / hari_total)
 *   kredit  = floor(harga_lama × hari_sisa / hari_total)
 */
final class Prorata
{
    /** @return array{sisa:int, total:int} hari kalender */
    public static function hari(Carbon $mulai, Carbon $berakhir, ?Carbon $kini = null): array
    {
        $kini = ($kini ?? today())->copy()->startOfDay();
        $total = max(1, (int) $mulai->copy()->startOfDay()->diffInDays($berakhir->copy()->startOfDay()));
        $sisa = max(0, min($total, (int) $kini->diffInDays($berakhir->copy()->startOfDay(), false)));

        return ['sisa' => $sisa, 'total' => $total];
    }

    public static function tagihan(int $hargaLama, int $hargaBaru, int $sisa, int $total): int
    {
        $selisih = max(0, $hargaBaru - $hargaLama);

        return (int) ceil($selisih * $sisa / max(1, $total));
    }

    public static function kredit(int $hargaLama, int $sisa, int $total): int
    {
        return max(0, intdiv(max(0, $hargaLama) * $sisa, max(1, $total)));
    }
}
