<?php

namespace App\Models;

use App\Casts\SaatUtc;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu butir syarat pra-kerja yang sudah diperiksa (CSMS, Update 79).
 * Daftar butirnya ada di App\Support\Csms::SYARAT.
 */
#[ScopedBy(MilikPerusahaan::class)]
class PjpKontrakSyarat extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'pjp_kontrak_id', 'kunci', 'status', 'bukti', 'berlaku_sampai', 'catatan',
        'diperiksa_oleh', 'diperiksa_pada',
    ];

    protected function casts(): array
    {
        return [
            'pjp_kontrak_id' => 'integer',
            'berlaku_sampai' => 'date',
            'diperiksa_pada' => SaatUtc::class,
        ];
    }

    public function kontrak(): BelongsTo   { return $this->belongsTo(PjpKontrak::class, 'pjp_kontrak_id'); }
    public function pemeriksa(): BelongsTo { return $this->belongsTo(User::class, 'diperiksa_oleh'); }
}
