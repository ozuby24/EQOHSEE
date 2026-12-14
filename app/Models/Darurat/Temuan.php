<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Satu temuan latihan; tindak lanjutnya di tabel tindak_lanjut bersama. */
#[ScopedBy(MilikPerusahaan::class)]
class Temuan extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_temuan';

    protected $fillable = ['company_id', 'latihan_id', 'uraian', 'tingkat', 'otomatis', 'tindak_lanjut_id'];

    protected function casts(): array
    {
        return ['otomatis' => 'boolean'];
    }

    public function latihan(): BelongsTo { return $this->belongsTo(Latihan::class, 'latihan_id'); }

    public function tindakLanjut(): BelongsTo { return $this->belongsTo(\App\Models\TindakLanjut::class, 'tindak_lanjut_id'); }
}
