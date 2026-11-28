<?php

namespace App\Support\Anggota;

use App\Support\Menu;
use Illuminate\Http\Request;

/**
 * Alamat permintaan → kunci hak (FSD §4.4).
 *
 * Diturunkan dari Menu::PETA_ALAMAT lewat Menu::modulAktif() — tabel
 * yang SAMA dengan yang menentukan bilah samping — ditambah pola khusus
 * yang lebih rinci di depannya. Dua tabel alamat yang ditulis terpisah
 * akan berbeda suatu hari, dan yang tertinggal adalah modul yang terbuka
 * tanpa dibayar.
 */
final class PetaHak
{
    /** Pola khusus yang mendahului peta modul. */
    private const KHUSUS = [
        // Audit Kinerja Lingkungan berada di modul menu "lingkungan"
        // (paket ESG), tetapi dijual sebagai modul audit tersendiri.
        [['audit-lingkungan*'], 'audit.lingkungan'],
    ];

    public static function untuk(Request $request): ?string
    {
        foreach (self::KHUSUS as [$pola, $kunci]) {
            if ($request->is(...$pola)) return $kunci;
        }

        return Katalog::MODUL_MENU[Menu::modulAktif()] ?? null;
    }
}
