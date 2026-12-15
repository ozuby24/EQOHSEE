<?php

namespace App\Models;

use App\Casts\JamSetempat;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Miners\{Pekerja, Pelanggaran};
use App\Models\Scopes\MilikPerusahaan;
use App\Support\LaluLintas;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pelanggaran lalu lintas tambang (Update 78).
 *
 * Saran tindakan dan jumlah pelanggaran sebelumnya disimpan apa adanya
 * pada saat dicatat, supaya tindakan yang lebih ringan dari saran tetap
 * terbaca kemudian, bersama alasannya.
 */
#[ScopedBy(MilikPerusahaan::class)]
class AngkutPelanggaran extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'user_id', 'waktu', 'angkut_jalan_id', 'angkut_survei_ukur_id', 'angkut_alat_id', 'mnr_pekerja_id',
        'nama', 'kunci', 'jenis', 'kecepatan_kmh', 'batas_kmh', 'tingkat', 'tindakan', 'tindakan_saran', 'sebelumnya',
        'sumber', 'lokasi', 'pencatat', 'catatan', 'mnr_pelanggaran_id',
    ];

    protected function casts(): array
    {
        return [
            'waktu' => JamSetempat::class, 'kecepatan_kmh' => 'float', 'batas_kmh' => 'integer', 'sebelumnya' => 'integer',
        ];
    }

    public function jalan(): BelongsTo    { return $this->belongsTo(AngkutJalan::class, 'angkut_jalan_id'); }
    public function alat(): BelongsTo     { return $this->belongsTo(AngkutAlat::class, 'angkut_alat_id'); }
    public function pekerja(): BelongsTo  { return $this->belongsTo(Pekerja::class, 'mnr_pekerja_id'); }
    public function catatanMiners(): BelongsTo { return $this->belongsTo(Pelanggaran::class, 'mnr_pelanggaran_id'); }

    public function diBawahSaran(): bool
    {
        return LaluLintas::berat($this->tindakan) < LaluLintas::berat($this->tindakan_saran);
    }

    /** Uraian untuk catatan Riwayat Karyawan. */
    public function uraian(): string
    {
        $jenis = LaluLintas::JENIS[$this->jenis][0] ?? $this->jenis;
        $kecepatan = $this->kecepatan_kmh !== null ? ' '.rtrim(rtrim(number_format($this->kecepatan_kmh, 1, ',', ''), '0'), ',')
            .' km/jam'.($this->batas_kmh ? ' pada batas '.$this->batas_kmh.' km/jam' : '') : '';
        $tempat = $this->jalan ? ' di '.$this->jalan->kode.' '.$this->jalan->nama : ($this->lokasi ? ' di '.$this->lokasi : '');

        return trim($jenis.$kecepatan.$tempat.'.'.($this->catatan ? ' '.$this->catatan : ''));
    }

    public function toView(): array
    {
        $miners = $this->relationLoaded('catatanMiners') ? $this->catatanMiners : null;

        return [
            'id' => $this->id, 'waktu' => $this->waktu?->format('d M Y H:i'), 'nama' => $this->nama, 'kunci' => $this->kunci,
            'terhubung' => $this->mnr_pekerja_id !== null,
            'jenis' => $this->jenis, 'jenisLabel' => LaluLintas::JENIS[$this->jenis][0] ?? $this->jenis,
            'jalan' => $this->jalan?->kode, 'unit' => $this->alat?->kode, 'kecepatan' => $this->kecepatan_kmh, 'batas' => $this->batas_kmh,
            'tingkat' => $this->tingkat, 'tindakan' => LaluLintas::labelTindakan($this->tindakan),
            'saran' => LaluLintas::labelTindakan($this->tindakan_saran), 'diBawahSaran' => $this->diBawahSaran(),
            'sebelumnya' => $this->sebelumnya, 'sumber' => LaluLintas::SUMBER[$this->sumber] ?? $this->sumber,
            'lokasi' => $this->lokasi, 'pencatat' => $this->pencatat, 'catatan' => $this->catatan,
            'miners' => $this->mnr_pelanggaran_id === null ? null
                : ($miners ? (Pelanggaran::STATUS[$miners->status] ?? 'Diajukan') : 'Diajukan'),
        ];
    }
}
