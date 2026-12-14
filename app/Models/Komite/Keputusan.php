<?php

namespace App\Models\Komite;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Keputusan rapat komite. Statusnya dibaca dari tindak lanjutnya. */
#[ScopedBy(MilikPerusahaan::class)]
class Keputusan extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'komite_keputusan';

    protected $fillable = ['company_id', 'rapat_id', 'uraian', 'pic', 'target', 'tindak_lanjut_id'];

    protected function casts(): array
    {
        return ['target' => 'date'];
    }

    public function rapat(): BelongsTo { return $this->belongsTo(Rapat::class, 'rapat_id'); }
    public function tindakLanjut(): BelongsTo { return $this->belongsTo(\App\Models\TindakLanjut::class, 'tindak_lanjut_id'); }
}
