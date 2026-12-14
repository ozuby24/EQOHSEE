<?php

namespace App\Models;

use App\Casts\JamSetempat;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Tarp;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Inspeksi visual satu lereng (Update 74). */
#[ScopedBy(MilikPerusahaan::class)]
class GeoInspeksi extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'user_id', 'geo_lereng_id', 'waktu', 'pemeriksa', 'cuaca', 'jawaban', 'skor', 'temuan', 'geo_kejadian_id'];

    protected function casts(): array
    {
        return ['waktu' => JamSetempat::class, 'jawaban' => 'array', 'skor' => 'integer'];
    }

    public function lereng(): BelongsTo { return $this->belongsTo(GeoLereng::class, 'geo_lereng_id'); }

    /** @return list<string> */
    public function butirTemuan(): array
    {
        return collect($this->jawaban ?: [])->filter(fn ($v) => $v === 'temuan')
            ->keys()->map(fn ($k) => Tarp::BUTIR_INSPEKSI[$k][0] ?? $k)->values()->all();
    }

    public function toView(): array
    {
        return [
            'id' => $this->id, 'lereng' => $this->lereng?->kode, 'waktu' => $this->waktu?->format('d M Y H:i'),
            'pemeriksa' => $this->pemeriksa, 'cuaca' => $this->cuaca, 'skor' => $this->skor,
            'butirTemuan' => $this->butirTemuan(), 'temuan' => $this->temuan, 'memicuTarp' => $this->geo_kejadian_id !== null,
        ];
    }
}
