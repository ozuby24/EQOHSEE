<?php

namespace App\Models;

use App\Casts\JamSetempat;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\LimbahB3;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Inspeksi berkala sebuah TPS limbah B3 (Update 82). `hasil` berbentuk
 * {butir: baik|temuan|na}; skornya persen butir baik dari butir yang
 * berlaku.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LimbahInspeksi extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'user_id', 'tps_id', 'waktu', 'pemeriksa', 'hasil', 'skor', 'temuan'];

    protected function casts(): array
    {
        return [
            'tps_id' => 'integer',
            'waktu'  => JamSetempat::class,
            'hasil'  => 'array',
            'skor'   => 'float',
        ];
    }

    public function tps(): BelongsTo { return $this->belongsTo(LimbahTps::class, 'tps_id'); }

    /** @return array<string,mixed> */
    public function toView(): array
    {
        $temuan = array_keys(array_filter((array) $this->hasil, fn ($v) => $v === 'temuan'));

        return [
            'id'          => $this->id,
            'tps'         => $this->tps?->kode,
            'tpsId'       => $this->tps_id,
            'waktu'       => $this->waktu?->format('d-m-Y H:i'),
            'pemeriksa'   => $this->pemeriksa,
            'skor'        => $this->skor,
            'butirTemuan' => array_map(fn ($b) => LimbahB3::BUTIR[$b][0] ?? $b, $temuan),
            'kritis'      => array_values(array_intersect($temuan, LimbahB3::BUTIR_KRITIS)) !== [],
            'temuan'      => $this->temuan,
        ];
    }
}
