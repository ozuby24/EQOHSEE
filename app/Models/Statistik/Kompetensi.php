<?php

namespace App\Models\Statistik;

use App\Models\Statistik\Concerns\MasaBerlaku;

/** OHSEC Statistik — Sertifikat kompetensi dan lisensi pekerja. */
class Kompetensi extends Baris
{
    use MasaBerlaku;

    public const KUNCI = 'kompetensi';

    protected $table = 'stat_kompetensi';
}
