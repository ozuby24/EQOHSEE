<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Satu potensi keadaan darurat yang disiapkan tanggapannya. */
#[ScopedBy(MilikPerusahaan::class)]
class Skenario extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_skenario';

    protected $fillable = ['company_id', 'user_id', 'kode', 'nama', 'jenis', 'tingkat', 'lokasi', 'pemicu', 'dampak', 'tindakan_awal', 'titik_kumpul_id', 'target_evakuasi_menit', 'frekuensi_latihan_bulan', 'studio_dokumen_id', 'aktif'];

    protected function casts(): array
    {
        return ['tingkat' => 'integer', 'target_evakuasi_menit' => 'integer', 'frekuensi_latihan_bulan' => 'integer', 'aktif' => 'boolean'];
    }

    public function titikKumpul(): BelongsTo { return $this->belongsTo(Sarana::class, 'titik_kumpul_id'); }

    public function prosedur(): BelongsTo { return $this->belongsTo(\App\Models\Studio\Dokumen::class, 'studio_dokumen_id'); }

    public function latihan(): HasMany { return $this->hasMany(Latihan::class, 'skenario_id'); }
}
