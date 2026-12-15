<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\LimbahB3;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu baris logbook keluar TPS limbah B3 (Update 82): penyerahan kepada
 * pengangkut dan penerima berizin, dengan nomor manifes elektroniknya.
 * Kelompok masuk yang dikeluarkannya tercatat di limbah_alokasis.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LimbahKeluar extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'user_id', 'tps_id', 'jenis_id', 'pengangkut_id', 'penerima_id', 'nomor', 'tanggal', 'jumlah',
        'tujuan', 'nomor_manifes', 'kendaraan', 'catatan',
    ];

    protected function casts(): array
    {
        return [
            'tps_id'        => 'integer',
            'jenis_id'      => 'integer',
            'pengangkut_id' => 'integer',
            'penerima_id'   => 'integer',
            'tanggal'       => 'date',
            'jumlah'        => 'float',
        ];
    }

    public function tps(): BelongsTo        { return $this->belongsTo(LimbahTps::class, 'tps_id'); }
    public function jenis(): BelongsTo      { return $this->belongsTo(LimbahJenis::class, 'jenis_id'); }
    public function pengangkut(): BelongsTo { return $this->belongsTo(LimbahPihak::class, 'pengangkut_id'); }
    public function penerima(): BelongsTo   { return $this->belongsTo(LimbahPihak::class, 'penerima_id'); }
    public function alokasis(): HasMany     { return $this->hasMany(LimbahAlokasi::class, 'keluar_id'); }
    public function pencatat(): BelongsTo   { return $this->belongsTo(User::class, 'user_id'); }

    /** @return array<string,mixed> */
    public function toView(): array
    {
        return [
            'id'           => $this->id,
            'nomor'        => $this->nomor,
            'tanggal'      => $this->tanggal?->format('d-m-Y'),
            'tps'          => $this->tps?->kode,
            'jenis'        => $this->jenis?->label(),
            'satuan'       => $this->jenis?->satuan,
            'jumlah'       => (float) $this->jumlah,
            'tujuan'       => $this->tujuan,
            'tujuanLabel'  => LimbahB3::TUJUAN[$this->tujuan] ?? $this->tujuan,
            'pengangkut'   => $this->pengangkut?->nama,
            'penerima'     => $this->penerima?->nama,
            'nomorManifes' => $this->nomor_manifes,
            'kendaraan'    => $this->kendaraan,
            'catatan'      => $this->catatan,
        ];
    }
}
