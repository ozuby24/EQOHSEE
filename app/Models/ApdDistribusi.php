<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Miners\Pekerja;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Apd;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * APD yang diserahkan kepada seorang pekerja dari stok Gudang (Update 81).
 *
 * Setiap penyerahan mencatat satu mutasi keluar Gudang, sehingga stok
 * dan riwayat pemakaian tidak dapat berselisih. Jenis APD disalin dari
 * barangnya saat diserahkan, supaya riwayat tidak berubah bila barangnya
 * kelak digolongkan ulang. Batas masa pakai dihitung saat diserahkan dari
 * masa pakai barangnya.
 */
#[ScopedBy(MilikPerusahaan::class)]
class ApdDistribusi extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'pekerja_id', 'barang_id', 'gudang_mutasi_id', 'menggantikan_id', 'pemusnahan_id', 'user_id',
        'jenis', 'tanggal', 'jumlah', 'ukuran', 'alasan', 'jatuh_tempo', 'status', 'kembali_pada', 'kondisi', 'catatan',
    ];

    protected function casts(): array
    {
        return [
            'pekerja_id'       => 'integer',
            'barang_id'        => 'integer',
            'gudang_mutasi_id' => 'integer',
            'menggantikan_id'  => 'integer',
            'pemusnahan_id'    => 'integer',
            'tanggal'          => 'date',
            'jumlah'           => 'integer',
            'jatuh_tempo'      => 'date',
            'kembali_pada'     => 'date',
        ];
    }

    public function pekerja(): BelongsTo      { return $this->belongsTo(Pekerja::class, 'pekerja_id'); }
    public function barang(): BelongsTo       { return $this->belongsTo(GudangBarang::class, 'barang_id'); }
    public function mutasi(): BelongsTo       { return $this->belongsTo(GudangMutasi::class, 'gudang_mutasi_id'); }
    public function menggantikan(): BelongsTo { return $this->belongsTo(self::class, 'menggantikan_id'); }
    public function pengganti(): HasOne       { return $this->hasOne(self::class, 'menggantikan_id'); }
    public function pemusnahan(): BelongsTo   { return $this->belongsTo(ApdPemusnahan::class, 'pemusnahan_id'); }
    public function pencatat(): BelongsTo     { return $this->belongsTo(User::class, 'user_id'); }

    public function sisaHari(?Carbon $hari = null): ?int
    {
        return Waktu::sisaHari($this->jatuh_tempo, $hari);
    }

    public function toView(?Carbon $hari = null): array
    {
        $sisa = $this->status === 'dipakai' ? $this->sisaHari($hari) : null;

        return [
            'id'          => $this->id,
            'tanggal'     => $this->tanggal?->format('d-m-Y'),
            'tanggalIsi'  => $this->tanggal?->format('Y-m-d'),
            'jenis'       => $this->jenis,
            'jenisLabel'  => Apd::namaJenis($this->jenis),
            'barang'      => $this->barang?->nama,
            'kode'        => $this->barang?->kode,
            'satuan'      => $this->barang?->satuan,
            'jumlah'      => (int) $this->jumlah,
            'ukuran'      => $this->ukuran,
            'alasan'      => $this->alasan,
            'alasanLabel' => Apd::ALASAN[$this->alasan] ?? $this->alasan,
            'jatuhTempo'  => $this->jatuh_tempo?->format('d-m-Y'),
            'sisa'        => $sisa,
            'status'      => $this->status,
            'statusLabel' => Apd::STATUS[$this->status] ?? $this->status,
            'kembali'     => $this->kembali_pada?->format('d-m-Y'),
            'kondisi'     => $this->kondisi,
            'kondisiLabel'=> $this->kondisi ? (Apd::KONDISI[$this->kondisi] ?? $this->kondisi) : null,
            'nomorMutasi' => $this->mutasi?->nomor,
            'pemusnahan'  => $this->pemusnahan?->nomor,
            'catatan'     => $this->catatan,
        ];
    }
}
