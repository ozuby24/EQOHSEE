<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Zona operasi berdasarkan kilometer jalan, beserta Pos FAR, ambulans, dan PIC yang menjaganya. */
#[ScopedBy(MilikPerusahaan::class)]
class Zona extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_zona';

    protected $fillable = ['company_id', 'kode', 'nama', 'km_awal', 'km_akhir', 'pos_far', 'cakupan', 'ambulans', 'pic', 'telepon', 'warna', 'urutan'];

    protected function casts(): array
    {
        return ['km_awal' => 'float', 'km_akhir' => 'float', 'urutan' => 'integer'];
    }

    public function jarak(): HasMany { return $this->hasMany(Jarak::class, 'zona_id'); }

    /** Kilometer itu berada di dalam zona ini (batas bawah dan atas ikut). */
    public function mencakup(float $km): bool
    {
        return $km >= $this->km_awal && $km <= $this->km_akhir;
    }
}
