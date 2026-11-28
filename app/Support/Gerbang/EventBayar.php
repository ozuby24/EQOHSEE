<?php

namespace App\Support\Gerbang;

/** Peristiwa pembayaran dari gateway yang sudah diperiksa tanda tangannya dan dinormalkan (FSD §8.1). */
final class EventBayar
{
    public const LUNAS        = 'lunas';
    public const MENUNGGU     = 'menunggu';
    public const GAGAL        = 'gagal';
    public const KEDALUWARSA  = 'kedaluwarsa';
    public const DIKEMBALIKAN = 'dikembalikan';

    public function __construct(
        public readonly string $idEvent,
        public readonly string $ref,
        public readonly string $status,
        public readonly int $jumlah,
        public readonly ?string $kanal = null,
        public readonly ?int $biaya = null,
        public readonly ?string $dibayarPada = null,
    ) {}
}
