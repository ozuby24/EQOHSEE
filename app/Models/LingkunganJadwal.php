<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\RklRpl;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jadwal pengambilan contoh satu parameter di satu titik (Update 83).
 * Slotnya mengikuti kalender: bulan, triwulan, semester, atau tahun.
 * Slot yang berakhir sebelum `mulai` tidak dihitung.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LingkunganJadwal extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'lingkungan_jadwals';

    protected $fillable = ['company_id', 'titik_id', 'parameter_id', 'komitmen_id', 'frekuensi', 'mulai', 'aktif'];

    protected function casts(): array
    {
        return ['mulai' => 'date', 'aktif' => 'boolean'];
    }

    public function titik(): BelongsTo     { return $this->belongsTo(LingkunganTitik::class, 'titik_id'); }
    public function parameter(): BelongsTo { return $this->belongsTo(LingkunganParameter::class, 'parameter_id'); }
    public function komitmen(): BelongsTo  { return $this->belongsTo(LingkunganKomitmen::class, 'komitmen_id'); }

    public function toView(): array
    {
        return [
            'id'             => $this->id,
            'titikId'        => $this->titik_id,
            'titik'          => $this->titik?->label(),
            'titikKode'      => $this->titik?->kode,
            'parameterId'    => $this->parameter_id,
            'parameter'      => $this->parameter?->nama,
            'parameterKode'  => $this->parameter?->kode,
            'satuan'         => $this->parameter?->satuan,
            'rentang'        => $this->parameter?->rentangLabel(),
            'komitmenId'     => $this->komitmen_id,
            'komitmen'       => $this->komitmen?->kode,
            'frekuensi'      => $this->frekuensi,
            'frekuensiLabel' => RklRpl::FREKUENSI[$this->frekuensi] ?? $this->frekuensi,
            'mulai'          => $this->mulai?->toDateString(),
            'mulaiLabel'     => $this->mulai?->format('d-m-Y'),
            'aktif'          => (bool) $this->aktif,
        ];
    }
}
