<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Kontraktor mitra yang ikut siaga dan dapat dikerahkan saat keadaan darurat. */
#[ScopedBy(MilikPerusahaan::class)]
class Mitra extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_mitra';

    protected $fillable = ['company_id', 'nama', 'singkatan', 'pic', 'jabatan_pic', 'telepon', 'jumlah_personel', 'sumber_daya', 'nomor_perjanjian', 'berlaku_sampai', 'aktif', 'urutan'];

    protected function casts(): array
    {
        return ['jumlah_personel' => 'integer', 'berlaku_sampai' => 'date', 'aktif' => 'boolean', 'urutan' => 'integer'];
    }

    public function anggota(): HasMany { return $this->hasMany(Anggota::class, 'mitra_id'); }
    public function roster(): HasMany { return $this->hasMany(Roster::class, 'mitra_id'); }
}
