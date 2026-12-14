<?php

namespace App\Models;

use App\Casts\SaatUtc;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/** Pos jaga (blocking) pada batas radius pengamanan. */
#[ScopedBy(MilikPerusahaan::class)]
class LedakPosJaga extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'ledak_pengamanan_id', 'nama', 'lokasi', 'penjaga', 'radio', 'siap_pada'];

    protected function casts(): array
    {
        return ['siap_pada' => SaatUtc::class];
    }
}
