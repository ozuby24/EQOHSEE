<?php

namespace App\Models\Statistik;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu spell sakit non-kecelakaan (Kepdirjen 185/2019): satu atau lebih
 * absensi yang oleh dokter perusahaan dinyatakan satu episode penyakit.
 * Diagnosis dan alasan penggabungan disimpan terenkripsi.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Spell extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'stat_spell';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'mulai' => 'date:Y-m-d', 'selesai' => 'date:Y-m-d', 'pak' => 'boolean',
            'hari_hilang' => 'integer', 'jumlah_absen' => 'integer', 'digabung_pada' => 'datetime',
            'diagnosis' => 'encrypted', 'alasan_gabung' => 'encrypted',
        ];
    }

    public function absen() { return $this->hasMany(AbsenSakit::class, 'spell_id')->orderBy('mulai'); }
    public function penggabung() { return $this->belongsTo(User::class, 'digabung_oleh'); }
}
