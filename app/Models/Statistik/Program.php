<?php

namespace App\Models\Statistik;

/** OHSEC Statistik — Rencana dan realisasi program leading indicator. */
class Program extends Baris
{
    public const KUNCI = 'program';

    protected $table = 'stat_program';
}
