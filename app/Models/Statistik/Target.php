<?php

namespace App\Models\Statistik;

/** OHSEC Statistik — Target FR, SR, dan anggaran keselamatan RKAB. */
class Target extends Baris
{
    public const KUNCI = 'target';

    protected $table = 'stat_target';
}
