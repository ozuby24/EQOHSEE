<?php

namespace App\Models\Mohis;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu berkas impor MCU. Baris mentahnya disimpan terenkripsi selama
 * pratinjau; tidak ada yang masuk ke rekam klinis sebelum diterapkan,
 * dan pratinjau yang dibatalkan tidak meninggalkan apa pun.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Impor extends Model
{
    use BerpemilikPerusahaan;

    public const PRATINJAU = 'pratinjau';
    public const DITERAPKAN = 'diterapkan';
    public const DIBATALKAN = 'dibatalkan';

    protected $table = 'mohis_impor';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ringkasan' => 'array', 'data' => 'encrypted:array', 'diterapkan_pada' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
