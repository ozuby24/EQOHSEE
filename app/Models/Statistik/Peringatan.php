<?php

namespace App\Models\Statistik;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/** Eskalasi SLA yang sudah dikirim — satu per (aturan, objek, tahap). */
#[ScopedBy(MilikPerusahaan::class)]
class Peringatan extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'stat_peringatan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tenggat' => 'datetime'];
    }
}
