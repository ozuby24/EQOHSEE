<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Papan izin aktif untuk layar ruang kendali atau pos, dibuka tanpa
 * masuk lewat token acak. Menonaktifkan atau menghapus papan mematikan
 * alamatnya.
 */
#[ScopedBy(MilikPerusahaan::class)]
class IzinPapan extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'nama', 'lokasi', 'aktif'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (IzinPapan $p) {
            $p->token ??= Str::lower(Str::random(32));
        });
    }
}
