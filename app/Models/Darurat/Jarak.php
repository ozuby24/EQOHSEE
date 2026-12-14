<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Jarak dari satu zona (Pos FAR-nya) ke satu fasilitas kesehatan rujukan. Waktu tempuh dihitung, tidak disimpan. */
#[ScopedBy(MilikPerusahaan::class)]
class Jarak extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_jarak';

    protected $fillable = ['company_id', 'zona_id', 'kontak_id', 'jarak_km'];

    protected function casts(): array
    {
        return ['jarak_km' => 'float'];
    }

    public function zona(): BelongsTo { return $this->belongsTo(Zona::class, 'zona_id'); }
    public function kontak(): BelongsTo { return $this->belongsTo(Kontak::class, 'kontak_id'); }

    /** Menit tempuh pada kecepatan rata-rata tertentu (km/jam). */
    public function menit(int $kecepatan): float
    {
        return $kecepatan > 0 ? round($this->jarak_km / $kecepatan * 60, 1) : 0.0;
    }
}
