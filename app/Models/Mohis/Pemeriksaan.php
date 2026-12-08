<?php

namespace App\Models\Mohis;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Mohis\Concerns\TanggalMurni;
use App\Models\Scopes\MilikPerusahaan;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Satu pemeriksaan kesehatan (MCU) — wadah observasi dan hasil skor. */
#[ScopedBy(MilikPerusahaan::class)]
class Pemeriksaan extends Model
{
    use BerpemilikPerusahaan, TanggalMurni;

    /** Kolom DATE yang dirapikan menjadi 'Y-m-d' sebelum disimpan. */
    public const TANGGAL = ['tanggal'];

    public const JENIS = ['Pra Kerja', 'Berkala', 'Khusus', 'Purna Kerja'];

    protected $table = 'mohis_pemeriksaan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date:Y-m-d', 'dihitung_pada' => 'datetime', 'usia' => 'integer'];
    }

    public function pekerja(): BelongsTo
    {
        return $this->belongsTo(Pekerja::class, 'pekerja_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function observasi(): HasMany
    {
        return $this->hasMany(Observasi::class, 'pemeriksaan_id');
    }

    public function skor(): HasMany
    {
        return $this->hasMany(Skor::class, 'pemeriksaan_id');
    }
}
