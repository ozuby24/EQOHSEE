<?php

namespace App\Models\Statistik;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu surat sakit / absensi. Asal 'kecelakaan' (pemulihan cedera) tidak
 * pernah masuk CMR, MFR, SSR, maupun ASR — hari hilangnya sudah dihitung
 * pada SR keselamatan.
 */
#[ScopedBy(MilikPerusahaan::class)]
class AbsenSakit extends Model
{
    use BerpemilikPerusahaan;

    public const PENYAKIT = 'penyakit';
    public const KECELAKAAN = 'kecelakaan';

    protected $table = 'stat_absen_sakit';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['mulai' => 'date:Y-m-d', 'selesai' => 'date:Y-m-d', 'hari' => 'integer', 'diagnosis' => 'encrypted'];
    }

    public function spell() { return $this->belongsTo(Spell::class, 'spell_id'); }
}
