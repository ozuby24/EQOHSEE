<?php

namespace App\Models;

use App\Casts\JamSetempat;
use App\Casts\SaatUtc;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\GudangHandak;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pengamanan satu peledakan pada harinya: radius, pos jaga, dan urutan
 * sirene, area terkunci, tembak, dan aman (all clear).
 */
#[ScopedBy(MilikPerusahaan::class)]
class LedakPengamanan extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'ledak_rencana_id', 'radius_orang_m', 'radius_alat_m', 'rencana_tembak', 'pengawas', 'status',
        'sirene_pada', 'terkunci_pada', 'ditembak_pada', 'aman_pada', 'aman_oleh', 'pemeriksaan_pasca', 'catatan',
    ];

    protected function casts(): array
    {
        return [
            'rencana_tembak' => JamSetempat::class, 'sirene_pada' => SaatUtc::class, 'terkunci_pada' => SaatUtc::class,
            'ditembak_pada' => SaatUtc::class, 'aman_pada' => SaatUtc::class,
        ];
    }

    public function rencana(): BelongsTo { return $this->belongsTo(LedakRencana::class, 'ledak_rencana_id'); }
    public function pos(): HasMany       { return $this->hasMany(LedakPosJaga::class, 'ledak_pengamanan_id')->orderBy('id'); }

    public function semuaPosSiap(): bool
    {
        return $this->pos->isNotEmpty() && $this->pos->every(fn (LedakPosJaga $p) => $p->siap_pada !== null);
    }

    public function toView(): array
    {
        return [
            'id' => $this->id, 'radiusOrang' => $this->radius_orang_m, 'radiusAlat' => $this->radius_alat_m,
            'rencanaTembak' => $this->rencana_tembak?->format('d M Y H:i'), 'pengawas' => $this->pengawas,
            'status' => $this->status, 'labelStatus' => GudangHandak::STATUS_PENGAMANAN[$this->status] ?? $this->status,
            'sirene' => $this->sirene_pada?->format('H:i'), 'terkunci' => $this->terkunci_pada?->format('H:i'),
            'ditembak' => $this->ditembak_pada?->format('d M H:i'), 'aman' => $this->aman_pada?->format('d M H:i'),
            'amanOleh' => $this->aman_oleh, 'pemeriksaanPasca' => $this->pemeriksaan_pasca, 'catatan' => $this->catatan,
            'semuaPosSiap' => $this->semuaPosSiap(),
            'pos' => $this->pos->map(fn (LedakPosJaga $p) => [
                'id' => $p->id, 'nama' => $p->nama, 'lokasi' => $p->lokasi, 'penjaga' => $p->penjaga, 'radio' => $p->radio,
                'siap' => $p->siap_pada?->format('H:i'),
            ])->values(),
        ];
    }
}
