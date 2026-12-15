<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\LimbahB3;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Satu baris logbook masuk TPS limbah B3 (Update 82): limbah sejenis yang
 * dihasilkan pada satu tanggal dan disimpan di satu TPS.
 *
 * Batas simpannya dihitung saat dicatat dari tanggal limbah dihasilkan
 * (bukan tanggal masuk TPS) menurut Permen LHK 6/2021 Pasal 79, lalu
 * disimpan bersama dasarnya, supaya tidak bergeser diam-diam bila data
 * jenis limbahnya kelak diubah.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LimbahMasuk extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'user_id', 'tps_id', 'jenis_id', 'nomor', 'tanggal_dihasilkan', 'tanggal_masuk', 'sumber_kegiatan',
        'jumlah', 'kemasan', 'jumlah_kemasan', 'berlabel', 'masa_simpan_hari', 'dasar_masa', 'batas_simpan', 'catatan',
    ];

    protected function casts(): array
    {
        return [
            'tps_id'             => 'integer',
            'jenis_id'           => 'integer',
            'tanggal_dihasilkan' => 'date',
            'tanggal_masuk'      => 'date',
            'jumlah'             => 'float',
            'jumlah_kemasan'     => 'integer',
            'berlabel'           => 'boolean',
            'masa_simpan_hari'   => 'integer',
            'batas_simpan'       => 'date',
        ];
    }

    public function tps(): BelongsTo      { return $this->belongsTo(LimbahTps::class, 'tps_id'); }
    public function jenis(): BelongsTo    { return $this->belongsTo(LimbahJenis::class, 'jenis_id'); }
    public function alokasis(): HasMany   { return $this->hasMany(LimbahAlokasi::class, 'masuk_id'); }
    public function pencatat(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }

    /** Jumlah yang sudah diserahkan dari kelompok ini. */
    public function keluarJumlah(): float
    {
        return (float) match (true) {
            $this->relationLoaded('alokasis')                         => $this->alokasis->sum('jumlah'),
            array_key_exists('alokasis_sum_jumlah', $this->attributes) => $this->attributes['alokasis_sum_jumlah'] ?? 0,
            default                                                    => $this->alokasis()->sum('jumlah'),
        };
    }

    /** Sisa di TPS, dalam satuan catat jenisnya. */
    public function sisa(): float
    {
        return round(max(0.0, (float) $this->jumlah - $this->keluarJumlah()), 2);
    }

    /** @return array<string,mixed> */
    public function toView(?Carbon $hari = null): array
    {
        $sisa = $this->sisa();

        return [
            'id'              => $this->id,
            'nomor'           => $this->nomor,
            'tps'             => $this->tps?->kode,
            'tpsId'           => $this->tps_id,
            'jenisId'         => $this->jenis_id,
            'jenis'           => $this->jenis?->label(),
            'kategori'        => $this->jenis?->kategori,
            'satuan'          => $this->jenis?->satuan,
            'dihasilkan'      => $this->tanggal_dihasilkan?->format('d-m-Y'),
            'masuk'           => $this->tanggal_masuk?->format('d-m-Y'),
            'sumberKegiatan'  => $this->sumber_kegiatan,
            'jumlah'          => (float) $this->jumlah,
            'sisa'            => $sisa,
            'kemasan'         => $this->kemasan,
            'kemasanLabel'    => LimbahB3::KEMASAN[$this->kemasan] ?? $this->kemasan,
            'jumlahKemasan'   => $this->jumlah_kemasan,
            'berlabel'        => (bool) $this->berlabel,
            'masaSimpanHari'  => (int) $this->masa_simpan_hari,
            'dasarMasa'       => $this->dasar_masa,
            'batasSimpan'     => $this->batas_simpan?->format('d-m-Y'),
            'sisaHari'        => $sisa > 0 ? Waktu::sisaHari($this->batas_simpan, $hari) : null,
            'catatan'         => $this->catatan,
        ];
    }
}
