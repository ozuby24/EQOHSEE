<?php

namespace App\Models\Demo;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Tautan pendaftaran akun demo (PASANG Update 52).
 *
 * Token mentah 48 huruf-angka (±285 bit) hanya ada di tautan yang
 * diserahkan admin kepada prospek; basis data menyimpan sidik SHA-256-nya
 * saja. Sekali pakai, berlaku config('demo.tautan_jam') jam, dapat dicabut.
 */
class Tautan extends Model
{
    protected $table = 'demo_tautan';

    public const PANJANG = 48;

    protected $fillable = ['token_hash', 'catatan', 'lama_hari', 'dibuat_oleh', 'kedaluwarsa_pada'];

    protected function casts(): array
    {
        return [
            'kedaluwarsa_pada' => 'datetime',
            'dipakai_pada'     => 'datetime',
            'dicabut_pada'     => 'datetime',
            'lama_hari'        => 'integer',
        ];
    }

    public function pembuat() { return $this->belongsTo(User::class, 'dibuat_oleh'); }
    public function akun()    { return $this->hasOne(Akun::class, 'tautan_id'); }

    /** @param Builder<self> $q */
    public function scopeBerlaku(Builder $q): void
    {
        $q->whereNull('dipakai_pada')->whereNull('dicabut_pada')->where('kedaluwarsa_pada', '>', now());
    }

    public function berlaku(): bool
    {
        return ! $this->dipakai_pada && ! $this->dicabut_pada && $this->kedaluwarsa_pada->isFuture();
    }

    /** aktif | terpakai | dicabut | kedaluwarsa */
    public function status(): string
    {
        return match (true) {
            (bool) $this->dipakai_pada   => 'terpakai',
            (bool) $this->dicabut_pada   => 'dicabut',
            $this->kedaluwarsa_pada->isPast() => 'kedaluwarsa',
            default => 'aktif',
        };
    }

    public static function sidik(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function dariToken(string $token): ?self
    {
        return strlen($token) === self::PANJANG && ctype_alnum($token)
            ? self::query()->where('token_hash', self::sidik($token))->first()
            : null;
    }

    /** Buat tautan baru; token mentah dikembalikan SEKALI dan tidak disimpan. @return array{0:self,1:string} */
    public static function buat(User $oleh, ?string $catatan = null): array
    {
        $token = Str::random(self::PANJANG);

        $t = self::create([
            'token_hash'       => self::sidik($token),
            'catatan'          => $catatan !== null && trim($catatan) !== '' ? trim($catatan) : null,
            'lama_hari'        => (int) config('demo.lama_hari', 3),
            'dibuat_oleh'      => $oleh->id,
            'kedaluwarsa_pada' => now()->addHours((int) config('demo.tautan_jam', 24)),
        ]);

        return [$t, $token];
    }
}
