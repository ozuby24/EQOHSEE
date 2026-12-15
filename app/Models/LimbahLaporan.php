<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Laporan neraca limbah B3 satu semester yang sudah disampaikan lewat
 * aplikasi pelaporan KLHK (Update 82), Permen LHK 6/2021 Pasal 80 ayat
 * (8) dan (10). `neraca` menyimpan salinan neraca saat laporan dicatat.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LimbahLaporan extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'user_id', 'tahun', 'semester', 'tanggal_lapor', 'nomor_tanda_terima', 'neraca', 'catatan'];

    protected function casts(): array
    {
        return [
            'tahun'         => 'integer',
            'semester'      => 'integer',
            'tanggal_lapor' => 'date',
            'neraca'        => 'array',
        ];
    }
}
