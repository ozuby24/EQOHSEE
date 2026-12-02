<?php

namespace App\Models\Propertia;

use App\Models\Concerns\BarisKatalog;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Propertia\Katalog;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris modul PROPERTIA. Kolom dan cast-nya dibaca dari
 * App\Support\Propertia\Katalog; subkelas hanya menyebut tabel dan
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
