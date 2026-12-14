<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Papan siaga publik yang dibuka lewat QR atau ditampilkan di layar pos. */
#[ScopedBy(MilikPerusahaan::class)]
class Papan extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_papan';

    protected $fillable = ['company_id', 'nama', 'token', 'zona_id', 'tampil_siaga', 'tampil_kuis', 'aktif'];

    protected function casts(): array
    {
        return ['tampil_siaga' => 'boolean', 'tampil_kuis' => 'boolean', 'aktif' => 'boolean'];
    }

    public function zona(): BelongsTo { return $this->belongsTo(Zona::class, 'zona_id'); }
}
