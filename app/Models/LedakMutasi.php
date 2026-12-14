<?php

namespace App\Models;

use App\Casts\JamSetempat;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\GudangHandak;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris buku gudang bahan peledak. */
#[ScopedBy(MilikPerusahaan::class)]
class LedakMutasi extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'user_id', 'ledak_gudang_id', 'ledak_barang_id', 'jenis', 'jumlah', 'waktu',
        'ledak_rencana_id', 'ledak_juru_id', 'nomor_dokumen', 'pihak', 'petugas', 'catatan',
    ];

    protected function casts(): array
    {
        return ['jumlah' => 'float', 'waktu' => JamSetempat::class];
    }

    public function gudang(): BelongsTo  { return $this->belongsTo(LedakGudang::class, 'ledak_gudang_id'); }
    public function barang(): BelongsTo  { return $this->belongsTo(LedakBarang::class, 'ledak_barang_id'); }
    public function rencana(): BelongsTo { return $this->belongsTo(LedakRencana::class, 'ledak_rencana_id'); }
    public function juru(): BelongsTo    { return $this->belongsTo(LedakJuru::class, 'ledak_juru_id'); }

    public function toView(): array
    {
        return [
            'id' => $this->id, 'jenis' => $this->jenis, 'labelJenis' => GudangHandak::JENIS_MUTASI[$this->jenis] ?? $this->jenis,
            'jumlah' => $this->jumlah, 'arah' => GudangHandak::arah($this->jenis, $this->jumlah),
            'waktu' => $this->waktu?->format('d M Y H:i'),
            'gudang' => $this->gudang?->kode, 'barang' => $this->barang?->nama, 'satuan' => $this->barang?->satuan,
            'rencana' => $this->rencana?->kode, 'juru' => $this->juru?->nama,
            'nomorDokumen' => $this->nomor_dokumen, 'pihak' => $this->pihak, 'petugas' => $this->petugas, 'catatan' => $this->catatan,
        ];
    }
}
