<?php

namespace App\Models\Iklan;

use Illuminate\Database\Eloquent\Model;

/** Agregat harian per kampanye & modul — tanpa data pribadi. */
class StatistikHarian extends Model
{
    protected $table = 'iklan_statistik_harian';

    public $timestamps = false;

    protected $fillable = ['kampanye_id', 'tanggal', 'modul', 'tayang', 'selesai', 'lewati', 'klik', 'klik_upgrade', 'prospek'];

    protected function casts(): array
    {
        return ['tanggal' => 'date'];
    }
}
