<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\RklRpl;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Realisasi satu baris RKL-RPL pada satu semester (Update 83). Untuk baris
 * RPL yang berjadwal, `cakupan` menyimpan salinan cakupan pengambilan
 * contohnya saat realisasi dicatat.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LingkunganRealisasi extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'lingkungan_realisasis';

    protected $fillable = [
        'company_id', 'user_id', 'komitmen_id', 'tahun', 'semester', 'status', 'uraian', 'bukti', 'kendala', 'cakupan',
    ];

    protected function casts(): array
    {
        return ['tahun' => 'integer', 'semester' => 'integer', 'cakupan' => 'array'];
    }

    public function komitmen(): BelongsTo { return $this->belongsTo(LingkunganKomitmen::class, 'komitmen_id'); }
    public function pengguna(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }

    public function toView(): array
    {
        return [
            'id'          => $this->id,
            'status'      => $this->status,
            'statusLabel' => RklRpl::STATUS[$this->status] ?? $this->status,
            'uraian'      => $this->uraian,
            'bukti'       => $this->bukti,
            'kendala'     => $this->kendala,
            'oleh'        => $this->pengguna?->name,
            'diperbarui'  => $this->updated_at?->copy()->setTimezone(\App\Support\Waktu::zona())->format('d-m-Y H:i'),
        ];
    }
}
