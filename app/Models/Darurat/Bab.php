<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu bab bank soal ERT. */
#[ScopedBy(MilikPerusahaan::class)]
class Bab extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_bab';

    protected $fillable = ['company_id', 'kode', 'nama', 'urutan'];

    public function soal(): HasMany { return $this->hasMany(Soal::class, 'bab_id'); }
}
