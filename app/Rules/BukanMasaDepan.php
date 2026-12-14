<?php

namespace App\Rules;

use App\Support\Waktu;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Isian waktu tidak boleh berada di masa depan, dibaca sebagai jam
 * dinding setempat.
 *
 * Pengganti `before_or_equal:now`. Aturan bawaan itu membandingkan
 * untaian isian dengan jam server yang UTC, sehingga di WITA setiap jam
 * dalam delapan jam terakhir ditolak sebagai masa depan. Kelonggaran
 * beberapa menit menampung jam perangkat yang sedikit mendahului server.
 */
final class BukanMasaDepan implements ValidationRule
{
    public function __construct(private readonly int $kelonggaranMenit = 5) {}

    public function validate(string $atribut, mixed $nilai, Closure $gagal): void
    {
        if (blank($nilai)) return;

        try {
            $saat = Waktu::dariIsian($nilai);
        } catch (\Throwable) {
            $gagal('Isian :attribute bukan waktu yang sah.');

            return;
        }

        if ($saat->greaterThan(now()->addMinutes($this->kelonggaranMenit))) {
            $gagal('Isian :attribute berada di masa depan.');
        }
    }
}
