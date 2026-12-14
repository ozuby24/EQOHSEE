<?php

namespace App\Models\Komite;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Satu pertemuan P5M (pertemuan lima menit) sebelum shift. */
#[ScopedBy(MilikPerusahaan::class)]
class P5m extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'p5m';

    protected $fillable = [
        'company_id', 'user_id', 'kode', 'tanggal', 'shift', 'regu_id', 'regu_nama', 'lokasi',
        'topik_id', 'topik', 'jumlah_hadir', 'jumlah_regu', 'catatan',
    ];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jumlah_hadir' => 'integer', 'jumlah_regu' => 'integer'];
    }

    public function pemimpin(): BelongsTo { return $this->belongsTo(\App\Models\User::class, 'user_id'); }
    public function regu(): BelongsTo     { return $this->belongsTo(\App\Models\Hr\Regu::class, 'regu_id'); }
    public function hadir(): HasMany      { return $this->hasMany(P5mHadir::class, 'p5m_id'); }
    public function masukan(): HasMany    { return $this->hasMany(Masukan::class, 'p5m_id'); }
}
