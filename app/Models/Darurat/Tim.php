<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Satu regu Tim Tanggap Darurat: satu peran pada satu shift. */
#[ScopedBy(MilikPerusahaan::class)]
class Tim extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_tim';

    protected $fillable = ['company_id', 'nama', 'peran', 'shift', 'tugas', 'kompetensi_wajib', 'urutan'];

    protected function casts(): array
    {
        return ['urutan' => 'integer', 'kompetensi_wajib' => 'array'];
    }

    public function anggota(): HasMany { return $this->hasMany(Anggota::class, 'tim_id'); }
}
