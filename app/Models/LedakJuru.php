<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\GudangHandak;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Juru ledak pemegang Kartu Izin Meledakkan (KIM).
 *
 * Seperti penerbit izin kerja: selama perusahaan belum mendaftarkan
 * seorang pun, rencana peledakan disetujui seperti sebelumnya. Begitu
 * satu juru ledak aktif terdaftar, mode ketat berlaku: rencana hanya
 * dapat disetujui bila juru ledaknya ditunjuk dan KIM-nya masih berlaku
 * pada tanggal peledakan, dan bahan peledak hanya dapat dikeluarkan
 * kepada juru ledak yang KIM-nya berlaku.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LedakJuru extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'nama', 'nomor_kim', 'kelas', 'perusahaan', 'diterbitkan_oleh', 'berlaku_sampai', 'aktif', 'catatan'];

    protected function casts(): array
    {
        return ['berlaku_sampai' => 'date', 'aktif' => 'boolean'];
    }

    public function berlakuPada(?Carbon $tanggal = null): bool
    {
        // Dibandingkan sebagai TANGGAL setempat (lihat Waktu::sisaHari).
        // Ujung hari UTC jatuh pukul 08.00 WITA esok harinya, sehingga
        // yang habis kemarin masih dianggap berlaku sampai pagi.
        return $this->aktif && ($this->berlaku_sampai === null || Waktu::sisaHari($this->berlaku_sampai, $tanggal ?? now()) >= 0);
    }

    public function segeraHabis(?Carbon $kini = null): bool
    {
        $kini ??= now();

        return $this->berlakuPada($kini) && $this->berlaku_sampai !== null
            && $this->berlaku_sampai->lte($kini->copy()->addDays(GudangHandak::SEGERA_HARI));
    }

    public static function modeKetat(): bool
    {
        return static::query()->where('aktif', true)->exists();
    }

    public function toView(): array
    {
        return [
            'id' => $this->id, 'nama' => $this->nama, 'nomorKim' => $this->nomor_kim,
            'kelas' => $this->kelas, 'labelKelas' => GudangHandak::KELAS_JURU[$this->kelas] ?? $this->kelas,
            'perusahaan' => $this->perusahaan, 'diterbitkanOleh' => $this->diterbitkan_oleh,
            'berlakuSampai' => $this->berlaku_sampai?->toDateString(),
            'aktif' => $this->aktif, 'berlaku' => $this->berlakuPada(), 'segeraHabis' => $this->segeraHabis(),
            'catatan' => $this->catatan,
        ];
    }
}
