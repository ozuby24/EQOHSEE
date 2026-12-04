<?php

namespace App\Models\Statistik;

use App\Models\Concerns\BarisKatalog;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Statistik\Katalog;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris register katalog OHSEC Statistik. Kolom dan cast-nya
 * dibaca dari App\Support\Statistik\Katalog; subkelas hanya menyebut
 * tabel dan kunci katalognya.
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
