<?php

namespace App\Models\Anggota;

use Illuminate\Database\Eloquent\Model;

/**
 * Paket membership Cloud: Bronze, Silver, Gold, Diamond, VVIP.
 * Fiturnya di anggota_fitur; diterbitkan `php artisan anggota:paket`.
 */
class Paket extends Model
{
    protected $table = 'anggota_paket';

    public const BRONZE  = 'BRONZE';
    public const SILVER  = 'SILVER';
    public const GOLD    = 'GOLD';
    public const DIAMOND = 'DIAMOND';
    public const VVIP    = 'VVIP';

    /** Urutan naik — dipakai untuk "paket termurah yang membuka modul ini". */
    public const URUTAN = [self::BRONZE, self::SILVER, self::GOLD, self::DIAMOND, self::VVIP];

    protected $fillable = [
        'kode', 'nama', 'lencana', 'harga_bulanan', 'harga_tahunan', 'uji_coba_hari',
        'dapat_dibeli_sendiri', 'aktif', 'urutan',
    ];

    protected function casts(): array
    {
        return [
            'harga_bulanan' => 'integer',
            'harga_tahunan' => 'integer',
            'uji_coba_hari' => 'integer',
            'dapat_dibeli_sendiri' => 'boolean',
            'aktif' => 'boolean',
        ];
    }

    public function fitur() { return $this->hasMany(Fitur::class, 'paket_id'); }

    public static function kode(string $kode): ?self
    {
        return static::query()->where('kode', strtoupper($kode))->first();
    }

    /** Harga satu periode untuk siklus itu; null bila tidak dijual begitu. */
    public function hargaSiklus(string $siklus): ?int
    {
        return $siklus === 'tahunan' ? $this->harga_tahunan : $this->harga_bulanan;
    }

    public function peringkat(): int
    {
        $i = array_search($this->kode, self::URUTAN, true);

        return $i === false ? 0 : $i;
    }
}
