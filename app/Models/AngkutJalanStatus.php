<?php

namespace App\Models;

use App\Casts\SaatUtc;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\JalanTambang;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu perubahan status jalan tambang (Update 77); waktunya dicatat sistem. */
#[ScopedBy(MilikPerusahaan::class)]
class AngkutJalanStatus extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'user_id', 'angkut_jalan_id', 'angkut_jalan_inspeksi_id', 'status', 'alasan', 'oleh', 'waktu'];

    protected function casts(): array
    {
        return ['waktu' => SaatUtc::class];
    }

    public function jalan(): BelongsTo { return $this->belongsTo(AngkutJalan::class, 'angkut_jalan_id'); }

    public function toView(): array
    {
        return [
            'id' => $this->id, 'jalan' => $this->jalan?->kode, 'status' => $this->status,
            'statusLabel' => JalanTambang::STATUS[$this->status] ?? $this->status,
            'alasan' => $this->alasan, 'oleh' => $this->oleh, 'waktu' => $this->waktu?->format('d M Y H:i'),
            'dariInspeksi' => $this->angkut_jalan_inspeksi_id !== null,
        ];
    }
}
