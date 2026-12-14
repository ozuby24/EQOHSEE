<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Satu sarana darurat: APAR, hydrant, kotak P3K, titik kumpul, dan sebagainya. */
#[ScopedBy(MilikPerusahaan::class)]
class Sarana extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_sarana';

    protected $fillable = ['company_id', 'kode', 'jenis', 'nama', 'lokasi', 'lat', 'lng', 'spesifikasi', 'isi_ulang_terakhir', 'kedaluwarsa', 'kalibrasi_sampai', 'zona_id', 'jadwal_cek_hari', 'status', 'cek_terakhir', 'token_qr', 'kode_barang', 'catatan'];

    protected function casts(): array
    {
        return ['spesifikasi' => 'array', 'isi_ulang_terakhir' => 'date', 'kedaluwarsa' => 'date', 'kalibrasi_sampai' => 'date', 'cek_terakhir' => 'date', 'jadwal_cek_hari' => 'integer', 'lat' => 'float', 'lng' => 'float'];
    }

    public const SIAP = 'siap';
    public const PERLU_PERBAIKAN = 'perlu_perbaikan';
    public const TIDAK_SIAP = 'tidak_siap';

    public function cek(): HasMany { return $this->hasMany(Cek::class, 'sarana_id'); }
    public function zona(): BelongsTo { return $this->belongsTo(Zona::class, 'zona_id'); }
}
