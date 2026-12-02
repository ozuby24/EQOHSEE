<?php

namespace App\Models\Crocolie;

use App\Models\Concerns\BarisKatalog;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Crocolie\Katalog;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris modul Crocolie Garage. Kolom dan cast-nya dibaca dari
 * App\Support\Crocolie\Katalog; subkelas hanya menyebut tabel dan
 * kunci katalognya.
 */
#[ScopedBy(MilikPerusahaan::class)]
abstract class Baris extends Model
{
    use BarisKatalog;

    public const KATALOG = Katalog::class;

    /** Kunci modul di Katalog. */
    public const KUNCI = '';

    protected $guarded = ['id'];
}
