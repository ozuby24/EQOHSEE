<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/** Rencana tindakan perusahaan untuk satu tingkat kewaspadaan lereng. */
#[ScopedBy(MilikPerusahaan::class)]
class GeoTarp extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'tingkat', 'tindakan', 'respons_menit', 'penanggung_jawab'];

    protected function casts(): array
    {
        return ['tindakan' => 'array', 'respons_menit' => 'integer'];
    }
}
