<?php

namespace App\Models\Statistik;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/** Kasus Penyakit Akibat Kerja — dugaan sampai ditetapkan dokter. */
#[ScopedBy(MilikPerusahaan::class)]
class Pak extends Model
{
    use BerpemilikPerusahaan;

    public const STATUS = ['dugaan', 'ditetapkan', 'bukan_pak'];

    protected $table = 'stat_pak';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date:Y-m-d', 'dilaporkan_pada' => 'datetime', 'diagnosis' => 'encrypted'];
    }
}
