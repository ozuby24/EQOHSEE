<?php

namespace App\Models\Anggota;

use Illuminate\Database\Eloquent\Model;

/** Riwayat langganan — hanya bertambah, tidak pernah diubah. */
class Riwayat extends Model
{
    protected $table = 'anggota_riwayat';

    public const UPDATED_AT = null;

    protected $fillable = [
        'langganan_id', 'company_id', 'user_id', 'peristiwa', 'paket_lama_id', 'paket_baru_id',
        'data', 'oleh', 'pesanan_id',
    ];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public static function catat(?Langganan $l, string $peristiwa, array $isi = []): self
    {
        return static::create($isi + [
            'langganan_id' => $l?->id,
            'company_id'   => $l?->company_id ?? ($isi['company_id'] ?? null),
            'peristiwa'    => $peristiwa,
            'oleh'         => $isi['oleh'] ?? 'sistem',
        ]);
    }
}
