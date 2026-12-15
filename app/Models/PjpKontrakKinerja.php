<?php

namespace App\Models;

use App\Casts\SaatUtc;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\CsmsPantau;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Laporan kinerja K3 bulanan sebuah kontrak (CSMS, Update 80).
 *
 * FR dan SR dihitung dari angkanya, tidak disimpan, dengan rumus yang sama
 * dengan OHSEC Statistik (App\Support\Statistik\Regulasi).
 */
#[ScopedBy(MilikPerusahaan::class)]
class PjpKontrakKinerja extends Model
{
    use BerpemilikPerusahaan;

    /** Kolom cacahan yang diisi dari formulir. */
    public const CACAH = [
        'jumlah_pekerja', 'kecelakaan_ringan', 'kecelakaan_berat', 'kecelakaan_mati', 'hari_hilang',
        'p3k', 'nyaris', 'kerusakan', 'inspeksi_rencana', 'inspeksi_realisasi', 'observasi', 'toolbox',
    ];

    protected $fillable = [
        'company_id', 'pjp_kontrak_id', 'user_id', 'periode', 'jumlah_pekerja', 'jam_kerja',
        'kecelakaan_ringan', 'kecelakaan_berat', 'kecelakaan_mati', 'hari_hilang', 'p3k', 'nyaris', 'kerusakan',
        'inspeksi_rencana', 'inspeksi_realisasi', 'observasi', 'toolbox', 'pelatihan_jam', 'catatan', 'dilaporkan_pada',
    ];

    protected function casts(): array
    {
        return [
            'pjp_kontrak_id'     => 'integer',
            'periode'            => 'date',
            'jumlah_pekerja'     => 'integer',
            'jam_kerja'          => 'float',
            'kecelakaan_ringan'  => 'integer',
            'kecelakaan_berat'   => 'integer',
            'kecelakaan_mati'    => 'integer',
            'hari_hilang'        => 'integer',
            'p3k'                => 'integer',
            'nyaris'             => 'integer',
            'kerusakan'          => 'integer',
            'inspeksi_rencana'   => 'integer',
            'inspeksi_realisasi' => 'integer',
            'observasi'          => 'integer',
            'toolbox'            => 'integer',
            'pelatihan_jam'      => 'float',
            'dilaporkan_pada'    => SaatUtc::class,
        ];
    }

    public function kontrak(): BelongsTo { return $this->belongsTo(PjpKontrak::class, 'pjp_kontrak_id'); }

    /** Kasus kecelakaan tambang: ringan + berat + mati. */
    public function kasus(): int
    {
        return $this->kecelakaan_ringan + $this->kecelakaan_berat + $this->kecelakaan_mati;
    }

    public function tepatWaktu(): bool
    {
        return CsmsPantau::tepatWaktu($this->periode, $this->dilaporkan_pada);
    }
}
