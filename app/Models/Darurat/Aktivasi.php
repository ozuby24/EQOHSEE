<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Investigasi\Insiden;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/**
 * Satu keadaan darurat yang ditangani ECC, dari laporan pertama sampai
 * ditutup. Laporan awalnya mengikuti format ETHANE.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Aktivasi extends Model
{
    use BerpemilikPerusahaan;

    public const AKTIF = 'aktif';
    public const TERKENDALI = 'terkendali';
    public const DITUTUP = 'ditutup';

    protected $table = 'darurat_aktivasi';

    protected $fillable = [
        'company_id', 'nomor', 'simulasi', 'judul', 'jenis', 'skenario_id', 'tingkat', 'status',
        'lokasi', 'km', 'zona_id', 'kejadian', 'bahaya', 'akses', 'jumlah_korban', 'kebutuhan',
        'pelapor', 'kanal', 'komandan',
        'waktu_lapor', 'waktu_dispatch', 'waktu_tiba', 'waktu_terkendali', 'waktu_ditutup',
        'ringkasan', 'pelajaran', 'insiden_id', 'user_id',
    ];

    protected function casts(): array
    {
        return [
            'simulasi' => 'boolean', 'tingkat' => 'integer', 'km' => 'float', 'jumlah_korban' => 'integer',
            'waktu_lapor' => 'datetime', 'waktu_dispatch' => 'datetime', 'waktu_tiba' => 'datetime',
            'waktu_terkendali' => 'datetime', 'waktu_ditutup' => 'datetime',
        ];
    }

    public function skenario(): BelongsTo { return $this->belongsTo(Skenario::class, 'skenario_id'); }
    public function zona(): BelongsTo { return $this->belongsTo(Zona::class, 'zona_id'); }
    public function insiden(): BelongsTo { return $this->belongsTo(Insiden::class, 'insiden_id'); }
    public function log(): HasMany { return $this->hasMany(LogEcc::class, 'aktivasi_id'); }
    public function pengerahan(): HasMany { return $this->hasMany(Pengerahan::class, 'aktivasi_id'); }
    public function korban(): HasMany { return $this->hasMany(Korban::class, 'aktivasi_id'); }

    public function terbuka(): bool
    {
        return $this->status !== self::DITUTUP;
    }

    /** Detik dari laporan sampai regu pertama tiba di lokasi. */
    public function detikRespon(): ?int
    {
        return $this->waktu_tiba ? max(0, (int) $this->waktu_lapor->diffInSeconds($this->waktu_tiba)) : null;
    }
}
