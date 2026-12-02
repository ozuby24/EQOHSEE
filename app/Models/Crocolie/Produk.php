<?php

namespace App\Models\Crocolie;

/** Crocolie Garage — Barang preloved (satu SKU satu barang). */
class Produk extends Baris
{
    public const KUNCI = 'produk';

    protected $table = 'crocolie_produk';
}
