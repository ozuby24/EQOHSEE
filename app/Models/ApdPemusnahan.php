<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Apd;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Berita acara pemusnahan APD (Update 81), Permenakertrans
 * PER.08/MEN/VII/2010 Pasal 8: APD yang rusak atau tidak berfungsi
 * dibuang atau dimusnahkan, dan pemusnahan APD yang mengandung bahan
 * berbahaya dilengkapi berita acara.
 *
 * Isinya APD kembalian pekerja (apd_distribusis.pemusnahan_id) dan, bila
 * ada, barang APD dari stok gudang (`stok`, dicatat sebagai mutasi rusak
 * Gudang): [{barang_id, kode, nama, satuan, jumlah, mutasi_id}].
 */
#[ScopedBy(MilikPerusahaan::class)]
class ApdPemusnahan extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'user_id', 'nomor', 'tanggal', 'lokasi', 'metode', 'b3', 'penerima', 'manifes',
        'pelaksana', 'saksi_1', 'saksi_2', 'stok', 'catatan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'b3'      => 'boolean',
            'stok'    => 'array',
        ];
    }

    public function distribusis(): HasMany { return $this->hasMany(ApdDistribusi::class, 'pemusnahan_id'); }
    public function pencatat(): BelongsTo  { return $this->belongsTo(User::class, 'user_id'); }

    /** Jumlah satuan yang dimusnahkan: kembalian pekerja ditambah barang dari stok. */
    public function jumlahSatuan(): int
    {
        $kembali = match (true) {
            $this->relationLoaded('distribusis')                  => $this->distribusis->sum('jumlah'),
            array_key_exists('distribusis_sum_jumlah', $this->attributes) => $this->attributes['distribusis_sum_jumlah'] ?? 0,
            default                                               => $this->distribusis()->sum('jumlah'),
        };

        return (int) $kembali + (int) collect($this->stok ?: [])->sum('jumlah');
    }

    public function toView(): array
    {
        return [
            'id'          => $this->id,
            'nomor'       => $this->nomor,
            'tanggal'     => $this->tanggal?->format('d-m-Y'),
            'lokasi'      => $this->lokasi,
            'metode'      => $this->metode,
            'metodeLabel' => Apd::METODE[$this->metode] ?? $this->metode,
            'b3'          => (bool) $this->b3,
            'penerima'    => $this->penerima,
            'manifes'     => $this->manifes,
            'pelaksana'   => $this->pelaksana,
            'saksi'       => array_values(array_filter([$this->saksi_1, $this->saksi_2])),
            'jumlah'      => $this->jumlahSatuan(),
            'catatan'     => $this->catatan,
        ];
    }
}
