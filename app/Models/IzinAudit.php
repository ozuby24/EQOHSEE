<?php

namespace App\Models;

use App\Casts\SaatUtc;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Izin;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Audit lapangan satu izin: izin di atas kertas dibandingkan dengan yang terjadi. */
#[ScopedBy(MilikPerusahaan::class)]
class IzinAudit extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'izin_kerja_id', 'waktu', 'auditor', 'jawaban', 'skor', 'temuan', 'hentikan', 'dicatat_oleh',
    ];

    protected function casts(): array
    {
        return ['waktu' => SaatUtc::class, 'jawaban' => 'array', 'skor' => 'integer', 'hentikan' => 'boolean'];
    }

    public function izin(): BelongsTo { return $this->belongsTo(IzinKerja::class, 'izin_kerja_id'); }

    public function lulus(): bool
    {
        return $this->skor >= Izin::AMBANG_AUDIT && !$this->hentikan;
    }

    public function toView(): array
    {
        $jawaban = $this->jawaban ?: [];

        return [
            'id' => $this->id,
            'waktu' => $this->waktu?->format('d M Y H:i'),
            'auditor' => $this->auditor,
            'skor' => $this->skor,
            'lulus' => $this->lulus(),
            'hentikan' => $this->hentikan,
            'temuan' => $this->temuan,
            'tidak' => collect($jawaban)->filter(fn ($j) => $j === 'tidak')->keys()
                ->map(fn ($k) => Izin::BUTIR_AUDIT[$k] ?? $k)->values()->all(),
            'izinId' => $this->izin_kerja_id,
            'nomor' => $this->relationLoaded('izin') ? $this->izin?->nomor : null,
            'lokasi' => $this->relationLoaded('izin') ? $this->izin?->lokasi : null,
            'jenis' => $this->relationLoaded('izin') ? $this->izin?->jenis : null,
        ];
    }
}
