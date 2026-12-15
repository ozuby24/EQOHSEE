<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\LimbahB3;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tempat penyimpanan sementara (TPS) limbah B3 (Update 82) beserta
 * persetujuan atau rincian teknis penyimpanannya, yang sejak PP 22/2021
 * terintegrasi dalam Persetujuan Lingkungan.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LimbahTps extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'limbah_tps';

    protected $fillable = [
        'company_id', 'kode', 'nama', 'fasilitas', 'lokasi', 'koordinat', 'nomor_persetujuan', 'tanggal_persetujuan',
        'kapasitas_kg', 'aktif', 'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_persetujuan' => 'date',
            'kapasitas_kg'        => 'float',
            'aktif'               => 'boolean',
        ];
    }

    public function masuks(): HasMany    { return $this->hasMany(LimbahMasuk::class, 'tps_id'); }
    public function inspeksis(): HasMany { return $this->hasMany(LimbahInspeksi::class, 'tps_id'); }

    /** @return array<string,mixed> */
    public function toView(): array
    {
        return [
            'id'                 => $this->id,
            'kode'               => $this->kode,
            'nama'               => $this->nama,
            'label'              => trim($this->kode.' · '.$this->nama, ' ·'),
            'fasilitas'          => $this->fasilitas,
            'fasilitasLabel'     => LimbahB3::FASILITAS[$this->fasilitas] ?? $this->fasilitas,
            'lokasi'             => $this->lokasi,
            'koordinat'          => $this->koordinat,
            'nomorPersetujuan'   => $this->nomor_persetujuan,
            'tanggalPersetujuan' => $this->tanggal_persetujuan?->format('d-m-Y'),
            'tanggalPersetujuanIsi' => $this->tanggal_persetujuan?->format('Y-m-d'),
            'kapasitasKg'        => $this->kapasitas_kg,
            'aktif'              => (bool) $this->aktif,
            'keterangan'         => $this->keterangan,
        ];
    }
}
