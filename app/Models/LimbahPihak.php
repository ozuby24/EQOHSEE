<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\LimbahB3;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Pihak berizin yang menerima limbah B3 dari perusahaan (Update 82):
 * pengangkut, pengumpul, pemanfaat, pengolah, atau penimbun, beserta
 * nomor dan masa berlaku izinnya.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LimbahPihak extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'nama', 'peran', 'nomor_izin', 'izin_berlaku_sampai', 'alamat', 'kontak', 'aktif'];

    protected function casts(): array
    {
        return [
            'izin_berlaku_sampai' => 'date',
            'aktif'               => 'boolean',
        ];
    }

    /** Izinnya berlaku pada tanggal itu: tanpa tanggal akhir berarti tidak dibatasi aplikasi. */
    public function izinBerlakuPada(\DateTimeInterface|string $tanggal): bool
    {
        if ($this->izin_berlaku_sampai === null) return true;

        return LimbahB3::hari($this->izin_berlaku_sampai)->gte(LimbahB3::hari($tanggal));
    }

    /** @return array<string,mixed> */
    public function toView(?\Illuminate\Support\Carbon $hari = null): array
    {
        return [
            'id'          => $this->id,
            'nama'        => $this->nama,
            'peran'       => $this->peran,
            'peranLabel'  => LimbahB3::PERAN[$this->peran] ?? $this->peran,
            'nomorIzin'   => $this->nomor_izin,
            'berlaku'     => $this->izin_berlaku_sampai?->format('d-m-Y'),
            'berlakuIsi'  => $this->izin_berlaku_sampai?->format('Y-m-d'),
            'sisaHari'    => Waktu::sisaHari($this->izin_berlaku_sampai, $hari),
            'alamat'      => $this->alamat,
            'kontak'      => $this->kontak,
            'aktif'       => (bool) $this->aktif,
        ];
    }
}
