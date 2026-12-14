<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Peserta satu pelatihan, dengan kehadiran dan hasilnya. */
#[ScopedBy(MilikPerusahaan::class)]
class Peserta extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_pelatihan_peserta';

    protected $fillable = ['company_id', 'pelatihan_id', 'anggota_id', 'hadir', 'lulus', 'nilai', 'kompetensi_id'];

    protected function casts(): array
    {
        return ['hadir' => 'boolean', 'lulus' => 'boolean', 'nilai' => 'integer'];
    }

    public function pelatihan(): BelongsTo { return $this->belongsTo(Pelatihan::class, 'pelatihan_id'); }
    public function anggota(): BelongsTo { return $this->belongsTo(Anggota::class, 'anggota_id'); }
}
