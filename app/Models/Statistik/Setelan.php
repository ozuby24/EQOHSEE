<?php

namespace App\Models\Statistik;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/** Setelan OHSEC per perusahaan: durasi shift, pagar kelelahan, tenggat harian. */
#[ScopedBy(MilikPerusahaan::class)]
class Setelan extends Model
{
    use BerpemilikPerusahaan;

    /** Durasi shift standar (jam) bila belum disetel. */
    public const DURASI = ['Siang' => 12, 'Malam' => 12, 'Non-shift' => 8];

    protected $table = 'stat_setelan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['durasi_shift' => 'array', 'batas_jam_shift' => 'float', 'batas_jam_minggu' => 'float'];
    }

    /** Setelan sebuah perusahaan, atau bawaan bila belum pernah disimpan. */
    public static function untuk(?int $c): self
    {
        $s = static::withoutGlobalScopes()->where('company_id', $c)->first();

        return $s ?? new static(['company_id' => $c, 'durasi_shift' => self::DURASI, 'batas_jam_shift' => 14,
            'batas_jam_minggu' => 60, 'jam_tenggat' => '09:00']);
    }

    /** @return array<string, float> shift => jam */
    public function durasi(): array
    {
        return array_map('floatval', $this->durasi_shift ?: self::DURASI);
    }
}
