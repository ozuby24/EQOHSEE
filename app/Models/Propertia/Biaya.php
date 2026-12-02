<?php

namespace App\Models\Propertia;

/** PROPERTIA — Biaya pembangunan. */
class Biaya extends Baris
{
    public const KUNCI = 'biaya';

    protected $table = 'propertia_biaya';
}
