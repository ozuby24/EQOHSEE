<?php

namespace App\Models\Statistik;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/** Laporan berkala ke KaIT / MINERS: bulanan (H+5) dan triwulanan (H+30). */
#[ScopedBy(MilikPerusahaan::class)]
class Laporan extends Model
{
    use BerpemilikPerusahaan;

    public const BULANAN = 'bulanan';
    public const TRIWULAN = 'triwulan';

    protected $table = 'stat_laporan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['disahkan_pada' => 'datetime', 'dikirim_pada' => 'datetime'];
    }

    public function pengesah() { return $this->belongsTo(User::class, 'disahkan_oleh'); }
}
