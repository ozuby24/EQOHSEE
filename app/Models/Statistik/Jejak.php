<?php

namespace App\Models\Statistik;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Keamanan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Jejak audit APPEND-ONLY OHSEC Statistik. Model ini menolak diubah dan
 * dihapus satu per satu; tidak ada rute yang menyunting jejak.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Jejak extends Model
{
    use BerpemilikPerusahaan;

    public const UPDATED_AT = null;

    protected $table = 'stat_jejak';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sebelum' => 'array', 'sesudah' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    public static function catat(?int $c, string $objek, ?int $id, string $aksi, ?array $sebelum = null, ?array $sesudah = null, ?string $alasan = null): self
    {
        $u = auth()->user();

        return static::create([
            'company_id' => $c, 'user_id' => $u?->id, 'nama_pengguna' => $u?->name, 'ip' => $u ? Keamanan::alamat() : null,
            'objek' => $objek, 'objek_id' => $id, 'aksi' => $aksi, 'sebelum' => $sebelum, 'sesudah' => $sesudah, 'alasan' => $alasan,
        ]);
    }
}
