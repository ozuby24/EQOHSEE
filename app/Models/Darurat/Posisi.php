<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Satu jabatan dalam struktur komando ERT. Induknya jabatan satu lapis di atasnya. */
#[ScopedBy(MilikPerusahaan::class)]
class Posisi extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_posisi';

    protected $fillable = ['company_id', 'induk_id', 'mitra_id', 'pekerja_id', 'lapis', 'jabatan', 'singkatan', 'fungsi', 'nama', 'telepon', 'tugas', 'urutan'];

    protected function casts(): array
    {
        return ['tugas' => 'array', 'urutan' => 'integer'];
    }

    public function induk(): BelongsTo { return $this->belongsTo(self::class, 'induk_id'); }
    public function anak(): HasMany { return $this->hasMany(self::class, 'induk_id'); }
    public function mitra(): BelongsTo { return $this->belongsTo(Mitra::class, 'mitra_id'); }
}
