<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\RklRpl;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu baris matriks RKL (pengelolaan) atau RPL (pemantauan) sebuah
 * dokumen lingkungan (Update 83), dengan kolom yang lazim pada matriks:
 * dampak, sumber dampak, tolok ukur, bentuk pengelolaan atau metode
 * pemantauan, lokasi, periode, serta pelaksana dan pengawasnya.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LingkunganKomitmen extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'lingkungan_komitmens';

    protected $fillable = [
        'company_id', 'user_id', 'dokumen_id', 'jenis', 'kode', 'dampak', 'sumber_dampak', 'tolok_ukur',
        'uraian', 'lokasi', 'periode', 'pelaksana', 'pengawas', 'aktif',
    ];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    public function dokumen(): BelongsTo { return $this->belongsTo(LingkunganDokumen::class, 'dokumen_id'); }
    public function realisasi(): HasMany { return $this->hasMany(LingkunganRealisasi::class, 'komitmen_id'); }
    public function jadwal(): HasMany    { return $this->hasMany(LingkunganJadwal::class, 'komitmen_id'); }

    public function toView(): array
    {
        return [
            'id'           => $this->id,
            'dokumenId'    => $this->dokumen_id,
            'jenis'        => $this->jenis,
            'jenisLabel'   => RklRpl::JENIS_KOMITMEN[$this->jenis] ?? $this->jenis,
            'kode'         => $this->kode,
            'dampak'       => $this->dampak,
            'sumberDampak' => $this->sumber_dampak,
            'tolokUkur'    => $this->tolok_ukur,
            'uraian'       => $this->uraian,
            'lokasi'       => $this->lokasi,
            'periode'      => $this->periode,
            'pelaksana'    => $this->pelaksana,
            'pengawas'     => $this->pengawas,
            'aktif'        => (bool) $this->aktif,
        ];
    }
}
