<?php

namespace App\Models\Komite;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Bahaya, usulan, atau pertanyaan yang disampaikan pekerja di P5M. */
#[ScopedBy(MilikPerusahaan::class)]
class Masukan extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'p5m_masukan';

    protected $fillable = ['company_id', 'p5m_id', 'uraian', 'jenis', 'perlu_tindakan', 'tindak_lanjut_id'];

    protected function casts(): array
    {
        return ['perlu_tindakan' => 'boolean'];
    }

    public function p5m(): BelongsTo { return $this->belongsTo(P5m::class, 'p5m_id'); }
    public function tindakLanjut(): BelongsTo { return $this->belongsTo(\App\Models\TindakLanjut::class, 'tindak_lanjut_id'); }
}
