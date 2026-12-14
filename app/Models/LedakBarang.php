<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\GudangHandak;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/** Jenis barang bahan peledak dan aksesorinya. */
#[ScopedBy(MilikPerusahaan::class)]
class LedakBarang extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'kode', 'nama', 'golongan', 'satuan', 'isi_bersih_kg', 'aktif'];

    protected function casts(): array
    {
        return ['isi_bersih_kg' => 'float', 'aktif' => 'boolean'];
    }

    /** Kilogram bahan peledak bersih untuk sejumlah satuan barang ini. */
    public function kgPer(float $jumlah): float
    {
        if ($this->satuan === 'kg') return $jumlah;

        return $jumlah * (float) ($this->isi_bersih_kg ?? 0);
    }

    public function toView(): array
    {
        return [
            'id' => $this->id, 'kode' => $this->kode, 'nama' => $this->nama, 'golongan' => $this->golongan,
            'labelGolongan' => GudangHandak::GOLONGAN[$this->golongan] ?? $this->golongan,
            'satuan' => $this->satuan, 'isiBersihKg' => $this->isi_bersih_kg, 'aktif' => $this->aktif,
        ];
    }
}
