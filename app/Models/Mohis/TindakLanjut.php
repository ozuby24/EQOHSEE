<?php

namespace App\Models\Mohis;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tugas antrean klinis ber-SLA yang lahir dari prioritas pemeriksaan. */
#[ScopedBy(MilikPerusahaan::class)]
class TindakLanjut extends Model
{
    use BerpemilikPerusahaan;

    public const TERBUKA = 'terbuka';
    public const DIJADWALKAN = 'dijadwalkan';
    public const SELESAI = 'selesai';
    public const BATAL = 'batal';

    public const STATUS = [self::TERBUKA => 'Terbuka', self::DIJADWALKAN => 'Dijadwalkan', self::SELESAI => 'Selesai', self::BATAL => 'Batal'];
    public const BERJALAN = [self::TERBUKA, self::DIJADWALKAN];

    protected $table = 'mohis_tindak_lanjut';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tenggat' => 'datetime', 'selesai_pada' => 'datetime', 'catatan' => 'encrypted'];
    }

    public function pekerja(): BelongsTo
    {
        return $this->belongsTo(Pekerja::class, 'pekerja_id');
    }

    public function pemeriksaan(): BelongsTo
    {
        return $this->belongsTo(Pemeriksaan::class, 'pemeriksaan_id');
    }

    public function penutup(): BelongsTo
    {
        return $this->belongsTo(User::class, 'selesai_oleh');
    }

    public function berjalan(): bool
    {
        return in_array($this->status, self::BERJALAN, true);
    }
}
