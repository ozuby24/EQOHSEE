<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Laporan pelaksanaan persetujuan lingkungan satu semester yang sudah
 * dikirim (Update 83), PP 22/2021 Pasal 49 dan Pasal 63. `ringkasan`
 * menyimpan salinan ringkasan pelaksanaan saat laporan dicatat.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LingkunganLaporan extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'lingkungan_laporans';

    protected $fillable = [
        'company_id', 'user_id', 'dokumen_id', 'tahun', 'semester', 'tanggal_kirim', 'nomor_tanda_terima', 'ringkasan', 'catatan',
    ];

    protected function casts(): array
    {
        return ['tahun' => 'integer', 'semester' => 'integer', 'tanggal_kirim' => 'date', 'ringkasan' => 'array'];
    }

    public function dokumen(): BelongsTo  { return $this->belongsTo(LingkunganDokumen::class, 'dokumen_id'); }
    public function pengguna(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
}
