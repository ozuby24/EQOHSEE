<?php

namespace App\Models\Komite;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Topik P5M milik perusahaan. Topik bawaan ada di App\Support\Komite\Katalog. */
#[ScopedBy(MilikPerusahaan::class)]
class Topik extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'p5m_topik';

    protected $fillable = ['company_id', 'judul', 'isi', 'bulan', 'studio_dokumen_id', 'aktif'];

    protected function casts(): array
    {
        return ['bulan' => 'integer', 'aktif' => 'boolean'];
    }

    public function prosedur(): BelongsTo { return $this->belongsTo(\App\Models\Studio\Dokumen::class, 'studio_dokumen_id'); }
}
