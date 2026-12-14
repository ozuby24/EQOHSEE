<?php

namespace App\Models\Komite;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Rapat Komite KP: jadwal, notulen, daftar hadir, keputusan. */
#[ScopedBy(MilikPerusahaan::class)]
class Rapat extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'komite_rapat';

    protected $fillable = [
        'company_id', 'user_id', 'kode', 'jenis', 'rencana_tanggal', 'tanggal', 'tempat', 'agenda', 'pembahasan',
        'status', 'catatan_revisi', 'notulis_id', 'diajukan_pada', 'disahkan_oleh', 'disahkan_pada',
    ];

    protected function casts(): array
    {
        return ['rencana_tanggal' => 'date', 'tanggal' => 'date', 'agenda' => 'array', 'diajukan_pada' => 'datetime', 'disahkan_pada' => 'datetime'];
    }

    public const DIJADWALKAN = 'dijadwalkan';
    public const BERLANGSUNG = 'berlangsung';
    public const MENUNGGU    = 'menunggu_pengesahan';
    public const DISAHKAN    = 'disahkan';
    public const BATAL       = 'batal';

    public const LABEL_STATUS = [
        self::DIJADWALKAN => 'Dijadwalkan',
        self::BERLANGSUNG => 'Berlangsung',
        self::MENUNGGU    => 'Menunggu pengesahan',
        self::DISAHKAN    => 'Disahkan',
        self::BATAL       => 'Batal',
    ];

    public function hadir(): HasMany     { return $this->hasMany(Hadir::class, 'rapat_id'); }
    public function keputusan(): HasMany { return $this->hasMany(Keputusan::class, 'rapat_id'); }
    public function notulis(): BelongsTo { return $this->belongsTo(\App\Models\User::class, 'notulis_id'); }
    public function pengesah(): BelongsTo { return $this->belongsTo(\App\Models\User::class, 'disahkan_oleh'); }
    public function company(): BelongsTo { return $this->belongsTo(\App\Models\Company::class); }

    public function dapatDisunting(): bool
    {
        return in_array($this->status, [self::DIJADWALKAN, self::BERLANGSUNG], true);
    }
}
