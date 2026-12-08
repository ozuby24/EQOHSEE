<?php

namespace App\Models\Mohis;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Hasil satu skor terversi untuk satu pemeriksaan. */
#[ScopedBy(MilikPerusahaan::class)]
class Skor extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'mohis_skor';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['nilai' => 'float', 'tingkat' => 'integer', 'sumbu_x' => 'integer', 'sumbu_y' => 'integer', 'rincian' => 'array'];
    }

    public function pemeriksaan(): BelongsTo
    {
        return $this->belongsTo(Pemeriksaan::class, 'pemeriksaan_id');
    }
}
