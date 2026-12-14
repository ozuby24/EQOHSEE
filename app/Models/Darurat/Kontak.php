<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Kontak darurat: rumah sakit, pemadam, polisi, BPBD, inspektur tambang. */
#[ScopedBy(MilikPerusahaan::class)]
class Kontak extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_kontak';

    protected $fillable = ['company_id', 'nama', 'jenis', 'instansi', 'telepon', 'waktu_tempuh_menit', 'rujukan', 'catatan', 'urutan'];

    protected function casts(): array
    {
        return ['waktu_tempuh_menit' => 'integer', 'urutan' => 'integer'];
    }

    public function jarak(): HasMany { return $this->hasMany(Jarak::class, 'kontak_id'); }
}
