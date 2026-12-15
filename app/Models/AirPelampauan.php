<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\AirLimbah;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan satu pelampauan baku mutu atau debit pada titik penaatan
 * (Update 84). Pelampauannya sendiri dihitung dari data; baris ini
 * menyimpan penyebab, curah hujan, penanggulangan, dan surat laporannya
 * kepada instansi (Kepmen LH 113/2003 Pasal 3 ayat (2)). `kunci` menunjuk
 * temuan asalnya, misalnya "lab:12" atau "harian:40:PH".
 */
#[ScopedBy(MilikPerusahaan::class)]
class AirPelampauan extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'air_pelampauans';

    protected $fillable = [
        'company_id', 'user_id', 'penaatan_id', 'parameter_id', 'kunci', 'jenis', 'tanggal', 'nilai', 'batas', 'satuan',
        'penyebab', 'curah_hujan_mm', 'uraian', 'tindakan', 'dilaporkan_pada', 'nomor_surat',
    ];

    protected function casts(): array
    {
        return [
            'tanggal'         => 'date',
            'nilai'           => 'float',
            'curah_hujan_mm'  => 'float',
            'dilaporkan_pada' => 'date',
        ];
    }

    public function penaatan(): BelongsTo  { return $this->belongsTo(AirPenaatan::class, 'penaatan_id'); }
    public function parameter(): BelongsTo { return $this->belongsTo(LingkunganParameter::class, 'parameter_id'); }
    public function pengguna(): BelongsTo  { return $this->belongsTo(User::class, 'user_id'); }

    public function toView(): array
    {
        return [
            'id'            => $this->id,
            'penaatanId'    => $this->penaatan_id,
            'kunci'         => $this->kunci,
            'jenis'         => $this->jenis,
            'jenisLabel'    => AirLimbah::JENIS_TEMUAN[$this->jenis] ?? $this->jenis,
            'tanggal'       => $this->tanggal?->toDateString(),
            'tanggalLabel'  => $this->tanggal?->format('d-m-Y'),
            'parameter'     => $this->parameter?->kode,
            'nilai'         => $this->nilai,
            'batas'         => $this->batas,
            'satuan'        => $this->satuan,
            'penyebab'      => $this->penyebab,
            'penyebabLabel' => AirLimbah::PENYEBAB[$this->penyebab] ?? $this->penyebab,
            'curahHujan'    => $this->curah_hujan_mm,
            'uraian'        => $this->uraian,
            'tindakan'      => $this->tindakan,
            'dilaporkan'    => $this->dilaporkan_pada?->toDateString(),
            'dilaporkanLabel' => $this->dilaporkan_pada?->format('d-m-Y'),
            'nomorSurat'    => $this->nomor_surat,
            'oleh'          => $this->relationLoaded('pengguna') ? $this->pengguna?->name : null,
        ];
    }
}
