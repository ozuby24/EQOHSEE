<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/**
 * Satu latihan atau simulasi: rencana di program tahunan, lalu laporan
 * pelaksanaannya.
 *
 * Status: rencana → disetujui → dilaksanakan → diajukan → disahkan. Minta
 * revisi mengembalikan laporan yang diajukan ke dilaksanakan dengan
 * catatan. Durasi dihitung dari cap waktu, tidak disimpan.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Latihan extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_latihan';

    protected $fillable = ['company_id', 'user_id', 'skenario_id', 'kode', 'jenis', 'rencana_tanggal', 'status', 'tanggal_pelaksanaan', 'lokasi', 'jumlah_peserta', 'jumlah_hadir', 'alarm_pada', 'kumpul_pada', 'hitung_selesai_pada', 'pengamat', 'ringkasan', 'ringkasan_ai', 'nilai', 'foto', 'catatan_revisi', 'disetujui_oleh', 'disetujui_pada', 'diajukan_oleh', 'diajukan_pada', 'disahkan_oleh', 'disahkan_pada'];

    protected function casts(): array
    {
        return ['rencana_tanggal' => 'date', 'tanggal_pelaksanaan' => 'date', 'alarm_pada' => 'datetime', 'kumpul_pada' => 'datetime', 'hitung_selesai_pada' => 'datetime', 'disetujui_pada' => 'datetime', 'diajukan_pada' => 'datetime', 'disahkan_pada' => 'datetime', 'jumlah_peserta' => 'integer', 'jumlah_hadir' => 'integer', 'nilai' => 'integer'];
    }

    public const RENCANA      = 'rencana';
    public const DISETUJUI    = 'disetujui';
    public const DILAKSANAKAN = 'dilaksanakan';
    public const DIAJUKAN     = 'diajukan';
    public const DISAHKAN     = 'disahkan';
    public const BATAL        = 'batal';

    public const STATUS = [self::RENCANA, self::DISETUJUI, self::DILAKSANAKAN, self::DIAJUKAN, self::DISAHKAN, self::BATAL];

    public const LABEL_STATUS = [
        self::RENCANA      => 'Direncanakan',
        self::DISETUJUI    => 'Disetujui',
        self::DILAKSANAKAN => 'Dilaksanakan',
        self::DIAJUKAN     => 'Menunggu pengesahan',
        self::DISAHKAN     => 'Disahkan',
        self::BATAL        => 'Batal',
    ];

    public function skenario(): BelongsTo { return $this->belongsTo(Skenario::class, 'skenario_id'); }

    public function temuan(): HasMany { return $this->hasMany(Temuan::class, 'latihan_id'); }

    public function penyusun(): BelongsTo { return $this->belongsTo(\App\Models\User::class, 'user_id'); }

    public function penyetuju(): BelongsTo { return $this->belongsTo(\App\Models\User::class, 'disetujui_oleh'); }

    public function pengesah(): BelongsTo { return $this->belongsTo(\App\Models\User::class, 'disahkan_oleh'); }

    public function company(): BelongsTo { return $this->belongsTo(\App\Models\Company::class); }

    /** Detik dari alarm sampai semua tiba di titik kumpul, atau null bila belum lengkap. */
    public function durasiKumpulDetik(): ?int
    {
        if (!$this->alarm_pada || !$this->kumpul_pada || $this->kumpul_pada->lt($this->alarm_pada)) return null;

        return (int) $this->alarm_pada->diffInSeconds($this->kumpul_pada);
    }

    /** Detik dari alarm sampai hitung orang selesai, atau null. */
    public function durasiHitungDetik(): ?int
    {
        if (!$this->alarm_pada || !$this->hitung_selesai_pada || $this->hitung_selesai_pada->lt($this->alarm_pada)) return null;

        return (int) $this->alarm_pada->diffInSeconds($this->hitung_selesai_pada);
    }

    public function dapatDisunting(): bool
    {
        return in_array($this->status, [self::RENCANA, self::DISETUJUI, self::DILAKSANAKAN], true);
    }
}
