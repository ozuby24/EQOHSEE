<?php

namespace App\Models\Statistik;

/** OHSEC Statistik — Area kerja — pit, disposal, hauling, workshop. */
class Area extends Baris
{
    public const KUNCI = 'area';

    protected $table = 'stat_area';
}
