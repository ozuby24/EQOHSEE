<?php

namespace App\Models\Statistik;

use App\Models\Statistik\Concerns\MasaBerlaku;

/** OHSEC Statistik — Rekam pemeriksaan kesehatan (MCU) pekerja. */
class Mcu extends Baris
{
    use MasaBerlaku;

    public const KUNCI = 'mcu';

    protected $table = 'stat_mcu';
}
