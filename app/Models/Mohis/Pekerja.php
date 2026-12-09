<?php

namespace App\Models\Mohis;

use App\Models\Concerns\BarisKatalog;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Mohis\Katalog;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Register pekerja MOHIS — identitas kerja, bukan rekam medis. Kolom
 * dan cast-nya dibaca dari katalog; rekam klinis menempel lewat
 * pemeriksaan, keputusan, dan tindak lanjut.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Pekerja extends Model
{
    use BarisKatalog;

    public const KATALOG = Katalog::class;
    public const KUNCI = 'pekerja';

    protected $table = 'mohis_pekerja';

    protected $guarded = ['id'];

    public function pemeriksaan(): HasMany
    {
        return $this->hasMany(Pemeriksaan::class, 'pekerja_id');
    }

    public function keputusan(): HasMany
    {
        return $this->hasMany(Keputusan::class, 'pekerja_id');
    }

    /** 'L' / 'P' untuk mesin skor. */
    public function jk(): ?string
    {
        return match ($this->jenis_kelamin) { 'Laki-laki' => 'L', 'Perempuan' => 'P', default => null };
    }

    public function kritis(): bool
    {
        return $this->kritis === 'Ya';
    }

    public function namaBaris(): string
    {
        return trim($this->kode.' · '.$this->nama, ' ·');
    }
}
