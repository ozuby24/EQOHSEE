<?php

namespace App\Models;

use App\Casts\JamSetempat;
use App\Casts\SaatUtc;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Permohonan perpanjangan masa berlaku izin. Jam selesai lama disimpan
 * supaya jejaknya tetap terbaca setelah jam selesai izin digeser.
 */
#[ScopedBy(MilikPerusahaan::class)]
class IzinPerpanjangan extends Model
{
    use BerpemilikPerusahaan;

    public const DIAJUKAN = 'diajukan';
    public const DISETUJUI = 'disetujui';
    public const DITOLAK = 'ditolak';

    protected $fillable = [
        'company_id', 'izin_kerja_id', 'selesai_lama', 'selesai_baru', 'alasan', 'status',
        'diajukan_oleh', 'ditinjau_oleh', 'ditinjau_pada', 'catatan_tinjau',
    ];

    protected function casts(): array
    {
        return ['selesai_lama' => JamSetempat::class, 'selesai_baru' => JamSetempat::class, 'ditinjau_pada' => SaatUtc::class];
    }

    public function izin(): BelongsTo { return $this->belongsTo(IzinKerja::class, 'izin_kerja_id'); }
    public function pengaju(): BelongsTo { return $this->belongsTo(User::class, 'diajukan_oleh'); }
    public function peninjau(): BelongsTo { return $this->belongsTo(User::class, 'ditinjau_oleh'); }

    public function toView(): array
    {
        return [
            'id' => $this->id,
            'selesaiLama' => $this->selesai_lama?->format('d M H:i'),
            'selesaiBaru' => $this->selesai_baru?->format('d M H:i'),
            'tambahMenit' => ($this->selesai_lama && $this->selesai_baru) ? (int) $this->selesai_lama->diffInMinutes($this->selesai_baru) : null,
            'alasan' => $this->alasan,
            'status' => $this->status,
            'pengaju' => $this->pengaju?->name,
            'peninjau' => $this->peninjau?->name,
            'ditinjauPada' => $this->ditinjau_pada?->format('d M H:i'),
            'catatanTinjau' => $this->catatan_tinjau,
        ];
    }
}
