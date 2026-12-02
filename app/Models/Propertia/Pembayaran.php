<?php

namespace App\Models\Propertia;

/** PROPERTIA — Pembayaran customer. */
class Pembayaran extends Baris
{
    public const KUNCI = 'pembayaran';

    protected $table = 'propertia_pembayaran';
}
