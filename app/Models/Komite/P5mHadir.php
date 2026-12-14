<?php

namespace App\Models\Komite;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Daftar hadir satu P5M. */
#[ScopedBy(MilikPerusahaan::class)]
class P5mHadir extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'p5m_hadir';

    protected $fillable = ['company_id', 'p5m_id', 'pekerja_id', 'nama', 'hadir'];

    protected function casts(): array
    {
        return ['hadir' => 'boolean'];
    }
}
