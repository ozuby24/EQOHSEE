<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Miners\Jabatan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu sel matriks APD (Update 81): jenis APD yang dibutuhkan sebuah
 * jabatan Miners, wajib atau bila bahayanya ada, beserta jumlahnya.
 * Lihat App\Support\Apd::matriks untuk aturan baris bersama.
 */
#[ScopedBy(MilikPerusahaan::class)]
class ApdKebutuhan extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'jabatan_id', 'jenis', 'sifat', 'jumlah', 'keterangan'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'jabatan_id' => 'integer',
            'jumlah'     => 'integer',
        ];
    }

    public function jabatan(): BelongsTo { return $this->belongsTo(Jabatan::class, 'jabatan_id'); }
}
