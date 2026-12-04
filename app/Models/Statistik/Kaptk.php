<?php

namespace App\Models\Statistik;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Kejadian Akibat Penyakit Tenaga Kerja (KAPTK) — pekerja yang kolaps
 * atau meninggal di tempat kerja karena penyakit, bukan kecelakaan.
 * Wajib diberitahukan < 24 jam (target internal < 6 jam).
 */
#[ScopedBy(MilikPerusahaan::class)]
class Kaptk extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'stat_kaptk';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['waktu' => 'datetime', 'dilaporkan_pada' => 'datetime', 'uraian' => 'encrypted'];
    }
}
