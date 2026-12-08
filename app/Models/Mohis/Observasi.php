<?php

namespace App\Models\Mohis;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu nilai klinis: mentah apa adanya dan baku untuk mesin skor.
 *
 * Koreksi tidak menimpa: baris lama dinonaktifkan dan tetap utuh, baris
 * baru menunjuk ke sana lewat `koreksi_dari` beserta alasannya (ST-17).
 */
#[ScopedBy(MilikPerusahaan::class)]
class Observasi extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'mohis_observasi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['nilai' => 'float', 'aktif' => 'boolean'];
    }

    public function pemeriksaan(): BelongsTo
    {
        return $this->belongsTo(Pemeriksaan::class, 'pemeriksaan_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Nilai untuk mesin skor: teks pilihan, atau angka baku. */
    public function nilaiBaku(): string|float|null
    {
        return $this->teks ?? $this->nilai;
    }
}
