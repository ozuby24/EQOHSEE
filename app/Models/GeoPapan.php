<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Papan status lereng untuk layar pit atau pos, dibuka tanpa masuk lewat token acak (Update 74). */
#[ScopedBy(MilikPerusahaan::class)]
class GeoPapan extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'nama', 'aktif'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (GeoPapan $p) {
            $p->token ??= Str::lower(Str::random(32));
        });
    }
}
