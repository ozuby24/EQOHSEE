<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\LimbahB3;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu jenis limbah B3 yang dihasilkan perusahaan (Update 82): kode
 * limbah menurut Lampiran IX PP 22/2021, kategori bahaya, sumbernya, dan
 * karakteristiknya.
 *
 * Jumlah dicatat dalam satuan yang biasa dipakai di lapangan (liter untuk
 * oli bekas, unit untuk aki) dan dikonversi ke kilogram dengan
 * `kg_per_satuan`, karena batas 50 kg per hari pada aturan masa simpan
 * dan neraca dihitung dalam berat.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LimbahJenis extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'limbah_jenis';

    protected $fillable = [
        'company_id', 'kode', 'nama', 'kategori', 'sumber', 'karakteristik', 'wujud', 'satuan',
        'kg_per_satuan', 'laju_kg_hari', 'masa_simpan_hari', 'aktif', 'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'kategori'         => 'integer',
            'karakteristik'    => 'array',
            'kg_per_satuan'    => 'float',
            'laju_kg_hari'     => 'float',
            'masa_simpan_hari' => 'integer',
            'aktif'            => 'boolean',
        ];
    }

    public function masuks(): HasMany  { return $this->hasMany(LimbahMasuk::class, 'jenis_id'); }
    public function keluars(): HasMany { return $this->hasMany(LimbahKeluar::class, 'jenis_id'); }

    /** Berat dalam kilogram untuk jumlah dalam satuan catat jenis ini. */
    public function keKg(float $jumlah): float
    {
        return $jumlah * ($this->kg_per_satuan > 0 ? $this->kg_per_satuan : 1.0);
    }

    public function label(): string
    {
        return trim($this->kode.' · '.$this->nama, ' ·');
    }

    /** @return array<string,mixed> */
    public function toView(): array
    {
        return [
            'id'               => $this->id,
            'kode'             => $this->kode,
            'nama'             => $this->nama,
            'label'            => $this->label(),
            'kategori'         => (int) $this->kategori,
            'sumber'           => $this->sumber,
            'sumberLabel'      => LimbahB3::SUMBER[$this->sumber] ?? $this->sumber,
            'karakteristik'    => array_values((array) $this->karakteristik),
            'karakteristikLabel' => implode(', ', array_map(fn ($k) => LimbahB3::KARAKTERISTIK[$k] ?? $k, (array) $this->karakteristik)),
            'wujud'            => $this->wujud,
            'satuan'           => $this->satuan,
            'kgPerSatuan'      => (float) $this->kg_per_satuan,
            'lajuKgHari'       => $this->laju_kg_hari,
            'masaSimpanHari'   => $this->masa_simpan_hari,
            'aktif'            => (bool) $this->aktif,
            'keterangan'       => $this->keterangan,
        ];
    }
}
