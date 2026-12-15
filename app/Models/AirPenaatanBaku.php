<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\AirLimbah;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baku mutu satu parameter pada satu titik penaatan (Update 84): kadar
 * minimum/maksimum dan beban pencemaran maksimum. Angkanya milik titik,
 * bukan parameter, karena persetujuan teknis tiap titik dapat menetapkan
 * angka sendiri (Lampiran I dan II Kepmen LH 113/2003 pun berbeda TSS-nya).
 */
#[ScopedBy(MilikPerusahaan::class)]
class AirPenaatanBaku extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'air_penaatan_bakus';

    protected $fillable = ['company_id', 'penaatan_id', 'parameter_id', 'kadar_min', 'kadar_maks', 'beban_maks_kg_hari', 'acuan'];

    protected function casts(): array
    {
        return ['kadar_min' => 'float', 'kadar_maks' => 'float', 'beban_maks_kg_hari' => 'float'];
    }

    public function penaatan(): BelongsTo  { return $this->belongsTo(AirPenaatan::class, 'penaatan_id'); }
    public function parameter(): BelongsTo { return $this->belongsTo(LingkunganParameter::class, 'parameter_id'); }

    public function lampau(?float $nilai): bool
    {
        return AirLimbah::lampau($this->kadar_min, $this->kadar_maks, $nilai);
    }

    public function batasLabel(): string
    {
        return AirLimbah::batasLabel($this->kadar_min, $this->kadar_maks, $this->parameter?->satuan);
    }

    /** Beban pencemaran hanya bermakna untuk parameter yang kadarnya massa per volume (mg/L). */
    public function bermassa(): bool
    {
        return AirLimbah::bermassa($this->parameter?->satuan);
    }

    public function toView(): array
    {
        return [
            'id'          => $this->id,
            'parameterId' => $this->parameter_id,
            'kode'        => $this->parameter?->kode,
            'nama'        => $this->parameter?->nama,
            'satuan'      => $this->parameter?->satuan,
            'kadarMin'    => $this->kadar_min,
            'kadarMaks'   => $this->kadar_maks,
            'bebanMaks'   => $this->beban_maks_kg_hari,
            'batas'       => $this->batasLabel(),
            'bermassa'    => $this->bermassa(),
            'acuan'       => $this->acuan,
        ];
    }
}
