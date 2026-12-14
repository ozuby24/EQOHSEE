<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\LaluLintas;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu pembacaan kecepatan dalam survei (Update 78). */
#[ScopedBy(MilikPerusahaan::class)]
class AngkutSurveiUkur extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'angkut_survei_id', 'angkut_alat_id', 'unit', 'muatan', 'kecepatan_kmh', 'nama', 'mnr_pekerja_id'];

    protected function casts(): array
    {
        return ['kecepatan_kmh' => 'float'];
    }

    public function survei(): BelongsTo { return $this->belongsTo(AngkutSurvei::class, 'angkut_survei_id'); }
    public function alat(): BelongsTo   { return $this->belongsTo(AngkutAlat::class, 'angkut_alat_id'); }

    public function toView(int $batas): array
    {
        return [
            'id' => $this->id, 'unit' => $this->alat?->kode ?? $this->unit, 'muatan' => $this->muatan,
            'kecepatan' => $this->kecepatan_kmh, 'nama' => $this->nama,
            'tingkat' => LaluLintas::tingkatKecepatan($this->kecepatan_kmh, $batas),
        ];
    }
}
