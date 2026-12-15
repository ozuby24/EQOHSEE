<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\AirLimbah;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Titik penaatan air limbah (Update 84): titik di saluran keluar kolam
 * pengendap sebelum air dibuang ke badan air (Kepmen LH 113/2003 Pasal 8),
 * dengan persetujuan teknis atau izin pembuangannya, masa uji coba dan
 * SLO (Permen LHK 5/2021), debit maksimum, serta baku mutunya sendiri.
 *
 * Titiknya adalah titik pemantauan terdaftar (lingkungan_titiks), supaya
 * hasil uji laboratorium dicatat sekali. Kolam penirisannya memberi pH
 * dan debit harian lewat catatan harian penirisan.
 */
#[ScopedBy(MilikPerusahaan::class)]
class AirPenaatan extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'air_penaatans';

    protected $fillable = [
        'company_id', 'user_id', 'titik_id', 'water_sump_id', 'kegiatan', 'badan_air',
        'jenis_izin', 'izin_nomor', 'izin_tanggal', 'izin_penerbit', 'izin_berlaku_sampai',
        'uji_coba_sampai', 'slo_nomor', 'slo_tanggal', 'debit_maks_m3_hari',
        'penerima_laporan', 'aktif', 'catatan',
    ];

    protected function casts(): array
    {
        return [
            'izin_tanggal'        => 'date',
            'izin_berlaku_sampai' => 'date',
            'uji_coba_sampai'     => 'date',
            'slo_tanggal'         => 'date',
            'debit_maks_m3_hari'  => 'float',
            'aktif'               => 'boolean',
        ];
    }

    public function titik(): BelongsTo   { return $this->belongsTo(LingkunganTitik::class, 'titik_id'); }
    public function kolam(): BelongsTo   { return $this->belongsTo(WaterSump::class, 'water_sump_id'); }
    public function baku(): HasMany      { return $this->hasMany(AirPenaatanBaku::class, 'penaatan_id'); }
    public function pelampauan(): HasMany { return $this->hasMany(AirPelampauan::class, 'penaatan_id'); }

    public function kode(): string
    {
        return (string) ($this->titik?->kode ?? '#'.$this->id);
    }

    public function label(): string
    {
        return $this->titik?->label() ?? 'Titik penaatan #'.$this->id;
    }

    /** Tanggal mulai kewajiban uji bulanan: tanggal persetujuan, atau tanggal titik didaftarkan. */
    public function mulai(): string
    {
        if ($this->izin_tanggal) return $this->izin_tanggal->format('Y-m-d');

        return ($this->created_at ?? now())->copy()->setTimezone(Waktu::zona())->format('Y-m-d');
    }

    public function toView(): array
    {
        $tgl = fn ($d) => $d?->format('d-m-Y');

        return [
            'id'            => $this->id,
            'titikId'       => $this->titik_id,
            'kode'          => $this->kode(),
            'nama'          => $this->titik?->nama,
            'label'         => $this->label(),
            'lokasi'        => $this->titik?->lokasi,
            'koordinat'     => $this->titik?->koordinat(),
            'kolamId'       => $this->water_sump_id,
            'kolam'         => $this->kolam ? trim($this->kolam->kode.' '.$this->kolam->nama) : null,
            'kegiatan'      => $this->kegiatan,
            'kegiatanLabel' => AirLimbah::KEGIATAN[$this->kegiatan] ?? $this->kegiatan,
            'badanAir'      => $this->badan_air,
            'jenisIzin'     => $this->jenis_izin,
            'jenisIzinLabel'=> AirLimbah::JENIS_IZIN[$this->jenis_izin] ?? $this->jenis_izin,
            'izinNomor'     => $this->izin_nomor,
            'izinTanggal'   => $this->izin_tanggal?->toDateString(),
            'izinTanggalLabel' => $tgl($this->izin_tanggal),
            'izinPenerbit'  => $this->izin_penerbit,
            'izinBerlakuSampai' => $this->izin_berlaku_sampai?->toDateString(),
            'izinBerlakuLabel'  => $tgl($this->izin_berlaku_sampai),
            'ujiCobaSampai'     => $this->uji_coba_sampai?->toDateString(),
            'ujiCobaLabel'      => $tgl($this->uji_coba_sampai),
            'sloNomor'      => $this->slo_nomor,
            'sloTanggal'    => $this->slo_tanggal?->toDateString(),
            'sloTanggalLabel' => $tgl($this->slo_tanggal),
            'debitMaks'     => $this->debit_maks_m3_hari,
            'penerimaLaporan' => $this->penerima_laporan,
            'aktif'         => (bool) $this->aktif,
            'catatan'       => $this->catatan,
        ];
    }
}
