<?php

namespace App\Models;

use App\Casts\JamSetempat;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\LaluLintas;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu survei kecepatan pada satu ruas jalan (Update 78).
 *
 * Batas kecepatan disalin saat survei: batas ruas dapat berubah
 * kemudian, sedangkan survei dinilai terhadap batas yang berlaku saat
 * diukur.
 */
#[ScopedBy(MilikPerusahaan::class)]
class AngkutSurvei extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'user_id', 'angkut_jalan_id', 'waktu', 'petugas', 'alat', 'lokasi', 'cuaca', 'batas_kmh',
        'jumlah', 'rata_kmh', 'v85_kmh', 'maks_kmh', 'jumlah_lebih', 'catatan',
    ];

    protected function casts(): array
    {
        return [
            'waktu' => JamSetempat::class, 'batas_kmh' => 'integer', 'jumlah' => 'integer', 'jumlah_lebih' => 'integer',
            'rata_kmh' => 'float', 'v85_kmh' => 'float', 'maks_kmh' => 'float',
        ];
    }

    public function jalan(): BelongsTo { return $this->belongsTo(AngkutJalan::class, 'angkut_jalan_id'); }
    public function ukur(): HasMany    { return $this->hasMany(AngkutSurveiUkur::class, 'angkut_survei_id'); }

    public function persenLebih(): ?int
    {
        return $this->jumlah ? (int) round($this->jumlah_lebih / $this->jumlah * 100) : null;
    }

    public function toView(): array
    {
        return [
            'id' => $this->id, 'jalanId' => $this->angkut_jalan_id, 'jalan' => $this->jalan?->kode, 'jalanNama' => $this->jalan?->nama,
            'waktu' => $this->waktu?->format('d M Y H:i'), 'petugas' => $this->petugas,
            'alat' => LaluLintas::ALAT[$this->alat] ?? $this->alat, 'lokasi' => $this->lokasi, 'cuaca' => $this->cuaca,
            'batas' => $this->batas_kmh, 'jumlah' => $this->jumlah, 'rata' => $this->rata_kmh, 'v85' => $this->v85_kmh,
            'maks' => $this->maks_kmh, 'lebih' => $this->jumlah_lebih, 'persenLebih' => $this->persenLebih(),
            'catatan' => $this->catatan,
            'ukur' => $this->relationLoaded('ukur') ? $this->ukur->map(fn (AngkutSurveiUkur $u) => $u->toView($this->batas_kmh))->values()->all() : [],
        ];
    }
}
