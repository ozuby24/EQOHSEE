<?php

namespace App\Models\Statistik;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/** Berita acara revisi data: permintaan membuka kunci keras sebuah periode. */
#[ScopedBy(MilikPerusahaan::class)]
class BukaKunci extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'stat_buka_kunci';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['diputus_pada' => 'datetime'];
    }

    public function periode() { return $this->belongsTo(Periode::class, 'periode_id'); }
    public function peminta() { return $this->belongsTo(User::class, 'diminta_oleh'); }
    public function pemutus() { return $this->belongsTo(User::class, 'diputus_oleh'); }
}
