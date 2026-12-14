<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu korban pada satu aktivasi, dengan triase P1–P4 dan rujukannya. */
#[ScopedBy(MilikPerusahaan::class)]
class Korban extends Model
{
    use BerpemilikPerusahaan;

    /** Status yang berarti korban masih di lokasi kejadian. */
    public const DI_LOKASI = ['di_tkp', 'ditangani'];

    protected $table = 'darurat_korban';

    protected $fillable = [
        'company_id', 'aktivasi_id', 'nama', 'perusahaan', 'jabatan', 'triase', 'kesadaran', 'kondisi',
        'keluhan', 'tindakan', 'ditemukan', 'ditangani', 'status', 'kontak_id', 'berangkat', 'tiba_faskes', 'catatan',
    ];

    protected function casts(): array
    {
        return [
            'kondisi' => 'array', 'ditemukan' => 'datetime', 'ditangani' => 'datetime',
            'berangkat' => 'datetime', 'tiba_faskes' => 'datetime',
        ];
    }

    public function aktivasi(): BelongsTo { return $this->belongsTo(Aktivasi::class, 'aktivasi_id'); }
    public function faskes(): BelongsTo { return $this->belongsTo(Kontak::class, 'kontak_id'); }
}
