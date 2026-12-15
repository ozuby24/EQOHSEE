<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\RklRpl;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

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
    public function penaatan(): HasOne   { return $this->hasOne(AirPenaatan::class, 'titik_id'); }

    /**
     * Tautkan hasil uji lama yang dicatat dengan teks titik yang sama (kode,
     * nama, atau keduanya) dan parameter bermedia sama, supaya riwayatnya
     * tidak tertinggal di luar jadwal. Medianya ikut diperiksa karena dua
     * titik dapat bernama sama (udara dan kebisingan di permukiman yang
     * sama). Mengembalikan banyaknya hasil uji yang ditautkan.
     */
    public function tautkanHasilLama(): int
    {
        $nama = array_values(array_unique(array_map(fn (string $s) => mb_strtolower(trim($s)), [$this->kode, $this->nama, $this->kode.' '.$this->nama])));

        return LingkunganPantau::query()
            ->whereNull('titik_id')
            ->when($this->company_id, fn ($q) => $q->where('company_id', $this->company_id), fn ($q) => $q->whereNull('company_id'))
            ->whereIn(DB::raw('LOWER(TRIM(titik))'), $nama)
            ->whereIn('lingkungan_parameter_id', LingkunganParameter::withoutGlobalScopes()->where('media', $this->media)->select('id'))
            ->update(['titik_id' => $this->id]);
    }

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
