<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Papan status penirisan untuk layar ruang kendali dan pos pit, dibuka tanpa masuk lewat token acak (Update 84). */
#[ScopedBy(MilikPerusahaan::class)]
class AirPapan extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'air_papans';

    protected $fillable = ['company_id', 'nama', 'aktif'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (AirPapan $p) {
            $p->token ??= Str::lower(Str::random(32));
        });
    }
}
