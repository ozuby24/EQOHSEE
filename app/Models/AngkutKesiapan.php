<?php

namespace App\Models;

use App\Casts\JamSetempat;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Miners\Pekerja;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Kelelahan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pemeriksaan kesiapan kerja satu operator sebelum shift (Update 76).
 *
 * Skor, hasil, dan alasan dihitung SEKALI saat diperiksa lalu disimpan,
 * tidak dihitung ulang saat dibaca. Keputusan "boleh mengoperasikan
 * unit" diambil pada pagi itu dengan aturan yang berlaku pagi itu; bila
 * ambangnya kelak diubah, catatan lama harus tetap menunjukkan apa yang
 * diputuskan, bukan apa yang akan diputuskan dengan aturan baru.
 */
#[ScopedBy(MilikPerusahaan::class)]
class AngkutKesiapan extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'user_id', 'mnr_pekerja_id', 'nama', 'kunci', 'angkut_alat_id',
        'tanggal', 'shift', 'waktu',
        'tidur_24', 'tidur_48', 'bangun_pada', 'lama_shift_jam', 'kss', 'obat', 'keluhan', 'alkohol',
        'skor', 'terjaga_jam', 'hasil', 'alasan', 'pengendalian', 'keputusan', 'simper_ok', 'boleh_operasi',
        'pemeriksa', 'catatan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal'        => 'date',
            'waktu'          => JamSetempat::class,
            'bangun_pada'    => JamSetempat::class,
            'tidur_24'       => 'float',
            'tidur_48'       => 'float',
            'lama_shift_jam' => 'float',
            'terjaga_jam'    => 'float',
            'kss'            => 'integer',
            'skor'           => 'integer',
            'obat'           => 'boolean',
            'alasan'         => 'array',
            'pengendalian'   => 'array',
            'simper_ok'      => 'boolean',
            'boleh_operasi'  => 'boolean',
        ];
    }

    public function alat(): BelongsTo     { return $this->belongsTo(AngkutAlat::class, 'angkut_alat_id'); }
    public function pekerja(): BelongsTo  { return $this->belongsTo(Pekerja::class, 'mnr_pekerja_id'); }
    public function kejadian(): HasMany   { return $this->hasMany(AngkutLelah::class, 'angkut_kesiapan_id'); }

    public function toView(): array
    {
        return [
            'id'           => $this->id,
            'nama'         => $this->nama,
            'unit'         => $this->alat?->kode,
            'tanggal'      => $this->tanggal?->format('d M Y'),
            'shift'        => $this->shift,
            'waktu'        => $this->waktu?->format('d M H:i'),
            'jam'          => $this->waktu?->format('H:i'),
            'tidur24'      => $this->tidur_24,
            'tidur48'      => $this->tidur_48,
            'bangun'       => $this->bangun_pada?->format('d M H:i'),
            'terjaga'      => $this->terjaga_jam,
            'kss'          => $this->kss,
            'kssLabel'     => Kelelahan::KSS[$this->kss] ?? null,
            'obat'         => $this->obat,
            'keluhan'      => $this->keluhan,
            'alkohol'      => $this->alkohol,
            'skor'         => $this->skor,
            'hasil'        => $this->hasil,
            'hasilLabel'   => Kelelahan::HASIL[$this->hasil] ?? $this->hasil,
            'alasan'       => $this->alasan ?: [],
            'pengendalian' => collect($this->pengendalian ?: [])->map(fn ($k) => Kelelahan::PENGENDALIAN[$k] ?? $k)->values()->all(),
            'keputusan'    => $this->keputusan ? (Kelelahan::KEPUTUSAN[$this->keputusan] ?? $this->keputusan) : null,
            'simperOk'     => $this->simper_ok,
            'bolehOperasi' => $this->boleh_operasi,
            'pemeriksa'    => $this->pemeriksa,
            'catatan'      => $this->catatan,
        ];
    }
}
