<?php

namespace App\Models;

use App\Casts\SaatUtc;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Izin;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu orang yang masuk ke bawah satu izin (sign on) dan keluar lagi
 * (sign off). Baris yang `keluar_pada`-nya kosong berarti orang itu
 * masih di area kerja, dan izinnya tidak dapat ditutup.
 */
#[ScopedBy(MilikPerusahaan::class)]
class IzinPekerja extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'izin_kerja_id', 'nama', 'nomor_induk', 'perusahaan', 'peran',
        'gembok_pribadi', 'masuk_pada', 'keluar_pada', 'dicatat_oleh',
    ];

    protected function casts(): array
    {
        return ['masuk_pada' => SaatUtc::class, 'keluar_pada' => SaatUtc::class];
    }

    public function izin(): BelongsTo { return $this->belongsTo(IzinKerja::class, 'izin_kerja_id'); }

    public function diDalam(): bool
    {
        return $this->keluar_pada === null;
    }

    public function toView(): array
    {
        $akhir = $this->keluar_pada ?? now();

        return [
            'id' => $this->id,
            'nama' => $this->nama,
            'nomorInduk' => $this->nomor_induk,
            'perusahaan' => $this->perusahaan,
            'peran' => $this->peran,
            'labelPeran' => Izin::PERAN_PEKERJA[$this->peran] ?? $this->peran,
            'gembok' => $this->gembok_pribadi,
            'masuk' => $this->masuk_pada?->format('d M H:i'),
            'keluar' => $this->keluar_pada?->format('d M H:i'),
            'diDalam' => $this->diDalam(),
            'menit' => $this->masuk_pada ? (int) $this->masuk_pada->diffInMinutes($akhir) : null,
        ];
    }
}
