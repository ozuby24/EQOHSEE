<?php

namespace App\Models\Komite;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Daftar hadir satu rapat komite. */
#[ScopedBy(MilikPerusahaan::class)]
class Hadir extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'komite_hadir';

    protected $fillable = ['company_id', 'rapat_id', 'anggota_id', 'nama', 'hadir', 'keterangan'];

    protected function casts(): array
    {
        return ['hadir' => 'boolean'];
    }

    public function rapat(): BelongsTo { return $this->belongsTo(Rapat::class, 'rapat_id'); }
}
