<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hitung fisik stok gudang. Tidak mengubah buku: selisih ditindaklanjuti
 * dan dikoreksi dengan mutasi koreksi yang beralasan, supaya selisihnya
 * tetap terlihat di riwayat.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LedakOpname extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'user_id', 'ledak_gudang_id', 'ledak_barang_id', 'tanggal', 'stok_buku', 'stok_fisik', 'selisih', 'petugas', 'saksi', 'catatan'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'stok_buku' => 'float', 'stok_fisik' => 'float', 'selisih' => 'float'];
    }

    public function gudang(): BelongsTo { return $this->belongsTo(LedakGudang::class, 'ledak_gudang_id'); }
    public function barang(): BelongsTo { return $this->belongsTo(LedakBarang::class, 'ledak_barang_id'); }

    public function toView(): array
    {
        return [
            'id' => $this->id, 'tanggal' => $this->tanggal?->toDateString(),
            'gudang' => $this->gudang?->kode, 'barang' => $this->barang?->nama, 'satuan' => $this->barang?->satuan,
            'stokBuku' => $this->stok_buku, 'stokFisik' => $this->stok_fisik, 'selisih' => $this->selisih,
            'petugas' => $this->petugas, 'saksi' => $this->saksi, 'catatan' => $this->catatan,
        ];
    }
}
