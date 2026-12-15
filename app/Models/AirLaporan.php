<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Laporan triwulan penaatan air limbah yang sudah dikirim (Update 84),
 * Kepmen LH 113/2003 Pasal 10 ayat (2) huruf c. `ringkasan` menyimpan
 * salinan ringkasan penaatan seluruh titik saat laporan dicatat.
 */
#[ScopedBy(MilikPerusahaan::class)]
class AirLaporan extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'air_laporans';

    protected $fillable = ['company_id', 'user_id', 'tahun', 'triwulan', 'tanggal_kirim', 'nomor', 'penerima', 'catatan', 'ringkasan'];

    protected function casts(): array
    {
        return ['tahun' => 'integer', 'triwulan' => 'integer', 'tanggal_kirim' => 'date', 'ringkasan' => 'array'];
    }

    public function pengguna(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
}
