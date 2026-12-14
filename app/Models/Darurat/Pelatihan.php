<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Satu pelatihan ERT. Peserta yang lulus mendapat catatan kompetensi. */
#[ScopedBy(MilikPerusahaan::class)]
class Pelatihan extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_pelatihan';

    protected $fillable = ['company_id', 'user_id', 'kode', 'judul', 'kompetensi', 'tanggal', 'jam', 'penyelenggara', 'lokasi', 'masa_berlaku_bulan', 'catatan'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jam' => 'float', 'masa_berlaku_bulan' => 'integer'];
    }

    public function peserta(): HasMany { return $this->hasMany(Peserta::class, 'pelatihan_id'); }
}
