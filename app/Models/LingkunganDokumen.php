<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\RklRpl;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Dokumen lingkungan yang sudah disetujui (Update 83): AMDAL, adendum,
 * UKL-UPL, DELH, atau DPLH, beserta nomor keputusan persetujuannya.
 * Matriks RKL-RPL (atau UKL-UPL) dan laporan semesternya menginduk ke sini.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LingkunganDokumen extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'lingkungan_dokumens';

    protected $fillable = [
        'company_id', 'user_id', 'jenis', 'judul', 'nomor_persetujuan', 'tanggal_persetujuan',
        'penerbit', 'penerima_laporan', 'aktif', 'catatan',
    ];

    protected function casts(): array
    {
        return ['tanggal_persetujuan' => 'date', 'aktif' => 'boolean'];
    }

    public function komitmen(): HasMany { return $this->hasMany(LingkunganKomitmen::class, 'dokumen_id'); }
    public function titik(): HasMany    { return $this->hasMany(LingkunganTitik::class, 'dokumen_id'); }
    public function laporan(): HasMany  { return $this->hasMany(LingkunganLaporan::class, 'dokumen_id'); }

    public function label(): string
    {
        return (RklRpl::JENIS_DOKUMEN_SINGKAT[$this->jenis] ?? strtoupper((string) $this->jenis)).' '.$this->nomor_persetujuan;
    }

    public function toView(): array
    {
        return [
            'id'                 => $this->id,
            'jenis'              => $this->jenis,
            'jenisLabel'         => RklRpl::JENIS_DOKUMEN[$this->jenis] ?? $this->jenis,
            'judul'              => $this->judul,
            'label'              => $this->label(),
            'nomorPersetujuan'   => $this->nomor_persetujuan,
            'tanggalPersetujuan' => $this->tanggal_persetujuan?->toDateString(),
            'tanggalLabel'       => $this->tanggal_persetujuan?->format('d-m-Y'),
            'penerbit'           => $this->penerbit,
            'penerimaLaporan'    => $this->penerima_laporan,
            'aktif'              => (bool) $this->aktif,
            'catatan'            => $this->catatan,
        ];
    }
}
