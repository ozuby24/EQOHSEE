<?php

namespace App\Models\Statistik;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Investigasi\Insiden;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Lapisan statistik sebuah insiden modul Investigasi: kategori piramida
 * yang diverifikasi, perusahaan dan area untuk peta sebaran, HIPO, dan
 * biaya kecelakaan (Form IX-i). Insidennya sendiri tidak disalin.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Kejadian extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'stat_kejadian';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'hipo' => 'boolean', 'lat' => 'float', 'lng' => 'float',
            'biaya_langsung' => 'float', 'biaya_tidak_langsung' => 'float', 'diverifikasi_pada' => 'datetime',
        ];
    }

    public function insiden() { return $this->belongsTo(Insiden::class, 'insiden_id'); }
}
