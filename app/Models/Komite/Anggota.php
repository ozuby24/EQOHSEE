<?php

namespace App\Models\Komite;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Support\Carbon;

/** Anggota Komite Keselamatan Pertambangan. Aktif bila hari ini di antara mulai dan selesai. */
#[ScopedBy(MilikPerusahaan::class)]
class Anggota extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'komite_anggota';

    protected $fillable = ['company_id', 'user_id', 'pekerja_id', 'nama', 'peran', 'unsur', 'jabatan', 'mulai', 'selesai', 'nomor_sk'];

    protected function casts(): array
    {
        return ['mulai' => 'date', 'selesai' => 'date'];
    }

    public function user(): BelongsTo { return $this->belongsTo(\App\Models\User::class); }

    public function aktifPada(?Carbon $pada = null): bool
    {
        $pada = ($pada ?? now())->copy()->startOfDay();

        return $this->mulai !== null && $this->mulai->lte($pada)
            && ($this->selesai === null || $this->selesai->gte($pada));
    }

    /** Anggota yang aktif hari ini. */
    public function scopeAktif($q)
    {
        $hari = now()->toDateString();

        return $q->where('mulai', '<=', $hari.' 23:59:59')
            ->where(fn ($w) => $w->whereNull('selesai')->orWhere('selesai', '>=', $hari));
    }
}
