<?php

namespace App\Models;

use App\Casts\SaatUtc;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Tarp;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Satu kejadian TARP pada satu lereng: dari pemicu, pengakuan, tindakan,
 * sampai ditutup orang berwenang. Satu lereng hanya punya satu kejadian
 * terbuka; pemicu yang lebih tinggi menaikkan tingkatnya.
 */
#[ScopedBy(MilikPerusahaan::class)]
class GeoKejadian extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'geo_lereng_id', 'tingkat', 'pemicu', 'nilai', 'mulai', 'respons_menit', 'diakui_oleh', 'diakui_pada',
        'tindakan', 'zona_ditutup', 'zona_uraian', 'orang_dievakuasi', 'riwayat', 'status', 'selesai_pada', 'selesai_oleh', 'alasan_selesai',
    ];

    protected function casts(): array
    {
        return [
            'mulai' => SaatUtc::class, 'diakui_pada' => SaatUtc::class, 'selesai_pada' => SaatUtc::class,
            'tindakan' => 'array', 'riwayat' => 'array', 'zona_ditutup' => 'boolean',
            'respons_menit' => 'integer', 'orang_dievakuasi' => 'integer',
        ];
    }

    public function lereng(): BelongsTo { return $this->belongsTo(GeoLereng::class, 'geo_lereng_id'); }

    public function terbuka(): bool { return $this->status === 'terbuka'; }

    public function batasRespons(): Carbon { return $this->mulai->copy()->addMinutes($this->respons_menit); }

    /** Belum diakui dan sudah melewati batas respons. */
    public function terlambat(?Carbon $kini = null): bool
    {
        $kini ??= now();

        return $this->terbuka() && $this->diakui_pada === null && $kini->gt($this->batasRespons());
    }

    /** Menit dari mulai sampai diakui. */
    public function menitRespons(): ?int
    {
        return $this->diakui_pada ? (int) $this->mulai->diffInMinutes($this->diakui_pada) : null;
    }

    public function tindakanLengkap(): bool
    {
        return collect($this->tindakan ?: [])->every(fn ($t) => !empty($t['selesai']));
    }

    public function toView(): array
    {
        return [
            'id' => $this->id, 'lereng' => $this->lereng?->kode, 'lerengNama' => $this->lereng?->nama, 'lerengId' => $this->geo_lereng_id,
            'tingkat' => $this->tingkat, 'labelTingkat' => Tarp::LABEL[$this->tingkat] ?? $this->tingkat,
            'pemicu' => $this->pemicu, 'labelPemicu' => Tarp::PEMICU[$this->pemicu] ?? $this->pemicu, 'nilai' => $this->nilai,
            'mulai' => $this->mulai?->format('d M Y H:i'), 'batasRespons' => $this->batasRespons()->format('d M H:i'),
            'responsMenit' => $this->respons_menit, 'menitRespons' => $this->menitRespons(), 'terlambat' => $this->terlambat(),
            'diakuiOleh' => $this->diakui_oleh, 'diakuiPada' => $this->diakui_pada?->format('d M H:i'),
            'tindakan' => array_values($this->tindakan ?: []), 'tindakanLengkap' => $this->tindakanLengkap(),
            'zonaDitutup' => $this->zona_ditutup, 'zonaUraian' => $this->zona_uraian, 'orangDievakuasi' => $this->orang_dievakuasi,
            'riwayat' => array_values($this->riwayat ?: []),
            'status' => $this->status, 'selesaiPada' => $this->selesai_pada?->format('d M Y H:i'),
            'selesaiOleh' => $this->selesai_oleh, 'alasanSelesai' => $this->alasan_selesai,
        ];
    }
}
