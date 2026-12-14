<?php

namespace App\Models;

use App\Casts\SaatUtc;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Serah terima izin dari pengawas satu shift ke shift berikutnya. */
#[ScopedBy(MilikPerusahaan::class)]
class IzinSerahTerima extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'izin_kerja_id', 'waktu', 'dari_pengawas', 'ke_pengawas', 'keadaan_pekerjaan',
        'bahaya_tersisa', 'isolasi_diperiksa', 'dicatat_oleh',
    ];

    protected function casts(): array
    {
        return ['waktu' => SaatUtc::class, 'isolasi_diperiksa' => 'boolean'];
    }

    public function izin(): BelongsTo { return $this->belongsTo(IzinKerja::class, 'izin_kerja_id'); }

    public function toView(): array
    {
        return [
            'id' => $this->id,
            'waktu' => $this->waktu?->format('d M H:i'),
            'dari' => $this->dari_pengawas,
            'ke' => $this->ke_pengawas,
            'keadaan' => $this->keadaan_pekerjaan,
            'bahaya' => $this->bahaya_tersisa,
            'isolasiDiperiksa' => $this->isolasi_diperiksa,
        ];
    }
}
