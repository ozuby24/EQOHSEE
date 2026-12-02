<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris modul aplikasi berkatalog (PROPERTIA, Crocolie).
 *
 * Kolomnya disebut sekali saja, di katalog aplikasinya; tipe cast
 * diturunkan dari sana — tanggal sebagai tanggal, angka tanpa desimal
 * sebagai bilangan bulat, sisanya pecahan. Kelas yang memakainya hanya
 * menyebut tabel, KATALOG, dan KUNCI modulnya.
 */
trait BarisKatalog
{
    use BerpemilikPerusahaan;

    protected function casts(): array
    {
        $cast = [];
        $katalog = static::KATALOG;

        foreach ($katalog::modul(static::KUNCI)['kolom'] ?? [] as $k) {
            // Kolom hitung menyebut tipe nilainya lewat `tipe`; tanpa itu, ber-`des` berarti angka.
            $t = $k['t'] === 'hitung' ? ($k['tipe'] ?? (isset($k['des']) ? 'angka' : 'teks')) : $k['t'];

            if ($t === 'tanggal') $cast[$k['k']] = 'date:Y-m-d';
            elseif ($t === 'waktu') $cast[$k['k']] = 'datetime:Y-m-d H:i';
            elseif ($t === 'angka') $cast[$k['k']] = ($k['des'] ?? 2) === 0 ? 'integer' : 'float';
        }

        return $cast;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Nama singkat baris untuk log dan dialog: nilai kolom pertamanya. */
    public function namaBaris(): string
    {
        $katalog = static::KATALOG;
        $k = $katalog::modul(static::KUNCI)['kolom'][0]['k'] ?? 'id';
        $v = $this->getAttribute($k);

        return $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (string) ($v ?? $this->getKey());
    }
}
