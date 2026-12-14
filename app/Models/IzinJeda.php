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
 * Satu penangguhan izin (stop work). Selama `selesai` kosong, izinnya
 * tidak berlaku walau jamnya masih di dalam masa berlaku.
 */
#[ScopedBy(MilikPerusahaan::class)]
class IzinJeda extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'izin_kerja_id', 'alasan', 'keterangan', 'mulai', 'dihentikan_oleh', 'orang_dikeluarkan',
        'selesai', 'dilanjutkan_oleh', 'catatan_lanjut',
    ];

    protected function casts(): array
    {
        return ['mulai' => SaatUtc::class, 'selesai' => SaatUtc::class, 'orang_dikeluarkan' => 'integer'];
    }

    public function izin(): BelongsTo { return $this->belongsTo(IzinKerja::class, 'izin_kerja_id'); }
    public function penghenti(): BelongsTo { return $this->belongsTo(User::class, 'dihentikan_oleh'); }
    public function pelanjut(): BelongsTo { return $this->belongsTo(User::class, 'dilanjutkan_oleh'); }

    public function berjalan(): bool { return $this->selesai === null; }

    public function toView(): array
    {
        $akhir = $this->selesai ?? now();

        return [
            'id' => $this->id,
            'alasan' => $this->alasan,
            'labelAlasan' => Izin::ALASAN_JEDA[$this->alasan] ?? $this->alasan,
            'keterangan' => $this->keterangan,
            'mulai' => $this->mulai?->format('d M H:i'),
            'selesai' => $this->selesai?->format('d M H:i'),
            'menit' => $this->mulai ? (int) $this->mulai->diffInMinutes($akhir) : null,
            'olehHenti' => $this->penghenti?->name,
            'olehLanjut' => $this->pelanjut?->name,
            'orangDikeluarkan' => $this->orang_dikeluarkan,
            'catatanLanjut' => $this->catatan_lanjut,
            'berjalan' => $this->berjalan(),
        ];
    }
}
