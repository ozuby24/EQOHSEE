<?php

namespace App\Models\Statistik;

/** OHSEC Statistik — Perusahaan IUP dan IUJP. */
class Perusahaan extends Baris
{
    public const KUNCI = 'perusahaan';

    protected $table = 'stat_perusahaan';
}
