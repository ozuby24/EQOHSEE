<?php

namespace App\Models\Statistik;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Kunci periode bulanan. Lunak: data masih dapat disunting HSE untuk
 * rekonsiliasi (H+3). Keras: angka dibekukan sebagai potret saat KTT
 * mengesahkan; membukanya hanya lewat berita acara revisi.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Periode extends Model
{
    use BerpemilikPerusahaan;

    public const TERBUKA = 'terbuka';
    public const LUNAK = 'lunak';
    public const KERAS = 'keras';

    protected $table = 'stat_periode';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['potret' => 'array', 'dikunci_pada' => 'datetime'];
    }

    public function permintaan() { return $this->hasMany(BukaKunci::class, 'periode_id'); }
}
