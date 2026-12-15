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
 * Titik pemantauan terdaftar (Update 83): tempat contoh diambil, dengan
 * media, jenis (mutu lingkungan atau titik penaatan), dan koordinatnya.
 * Jadwal pengambilan contoh per parameter menempel pada titik ini.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LingkunganTitik extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'lingkungan_titiks';

    protected $fillable = [
        'company_id', 'user_id', 'dokumen_id', 'kode', 'nama', 'media', 'jenis',
        'lokasi', 'lintang', 'bujur', 'aktif', 'catatan',
    ];

    protected function casts(): array
    {
        return ['lintang' => 'float', 'bujur' => 'float', 'aktif' => 'boolean'];
    }

    public function dokumen(): BelongsTo { return $this->belongsTo(LingkunganDokumen::class, 'dokumen_id'); }
    public function jadwal(): HasMany    { return $this->hasMany(LingkunganJadwal::class, 'titik_id'); }
    public function pantau(): HasMany    { return $this->hasMany(LingkunganPantau::class, 'titik_id'); }

    public function label(): string
    {
        return trim($this->kode.' '.$this->nama);
    }

    /** Koordinat desimal "lintang, bujur", atau null bila belum diisi. */
    public function koordinat(): ?string
    {
        if ($this->lintang === null || $this->bujur === null) return null;

        return number_format((float) $this->lintang, 6, '.', '').', '.number_format((float) $this->bujur, 6, '.', '');
    }

    public function toView(): array
    {
        return [
            'id'         => $this->id,
            'kode'       => $this->kode,
            'nama'       => $this->nama,
            'label'      => $this->label(),
            'media'      => $this->media,
            'jenis'      => $this->jenis,
            'jenisLabel' => RklRpl::JENIS_TITIK[$this->jenis] ?? $this->jenis,
            'lokasi'     => $this->lokasi,
            'lintang'    => $this->lintang,
            'bujur'      => $this->bujur,
            'koordinat'  => $this->koordinat(),
            'dokumenId'  => $this->dokumen_id,
            'dokumen'    => $this->relationLoaded('dokumen') ? $this->dokumen?->label() : null,
            'aktif'      => (bool) $this->aktif,
            'catatan'    => $this->catatan,
        ];
    }
}
