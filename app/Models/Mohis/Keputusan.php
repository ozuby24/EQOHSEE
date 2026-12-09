<?php

namespace App\Models\Mohis;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Mohis\Concerns\TanggalMurni;
use App\Models\Scopes\MilikPerusahaan;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Keputusan kelayakan kerja bertanda tangan dokter.
 *
 * Tidak pernah dibuat mesin skor. Amandemen melahirkan VERSI BARU yang
 * menunjuk ke versi lama; versi lama dinonaktifkan dan tidak diubah.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Keputusan extends Model
{
    use BerpemilikPerusahaan, TanggalMurni;

    /** Kolom DATE yang dirapikan menjadi 'Y-m-d' sebelum disimpan. */
    public const TANGGAL = ['berlaku_sampai'];

    public const FIT = 'fit';
    public const TERBATAS = 'fit_with_restrictions';
    public const SEMENTARA = 'temporarily_unfit';
    public const UNFIT = 'unfit';

    public const STATUS = [
        self::FIT => 'Fit',
        self::TERBATAS => 'Fit dengan pembatasan',
        self::SEMENTARA => 'Unfit sementara',
        self::UNFIT => 'Unfit',
    ];

    /** Padanan hasil MCU di OHSEC Statistik (Rasio Kelayakan Kerja). */
    public const KE_STATISTIK = [
        self::FIT => 'Fit',
        self::TERBATAS => 'Fit Terbatas',
        self::SEMENTARA => 'Unfit Sementara',
        self::UNFIT => 'Unfit',
    ];

    protected $table = 'mohis_keputusan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['berlaku_sampai' => 'date:Y-m-d', 'ditandatangani_pada' => 'datetime', 'aktif' => 'boolean',
            'catatan_klinis' => 'encrypted', 'versi' => 'integer'];
    }

    public function pekerja(): BelongsTo
    {
        return $this->belongsTo(Pekerja::class, 'pekerja_id');
    }

    public function pemeriksaan(): BelongsTo
    {
        return $this->belongsTo(Pemeriksaan::class, 'pemeriksaan_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function layak(?string $status): bool
    {
        return in_array($status, [self::FIT, self::TERBATAS], true);
    }
}
