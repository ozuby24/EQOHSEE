<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Izin;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Penerbit izin berwenang.
 *
 * Selama perusahaan belum mendaftarkan seorang pun, penerbitan
 * mengikuti hak peninjau biasa (seperti sebelum Update 67). Begitu satu
 * penerbit aktif terdaftar, mode ketat berlaku: hanya penerbit yang
 * terdaftar, masih berlaku, dan mencakup jenis izinnya yang dapat
 * menerbitkan.
 */
#[ScopedBy(MilikPerusahaan::class)]
class IzinPenerbit extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = ['company_id', 'user_id', 'jenis', 'dasar', 'berlaku_sampai', 'aktif', 'catatan'];

    protected function casts(): array
    {
        return ['jenis' => 'array', 'berlaku_sampai' => 'date', 'aktif' => 'boolean'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function mencakup(string $jenis): bool
    {
        $daftar = $this->jenis ?: [];

        return $daftar === [] || in_array($jenis, $daftar, true);
    }

    public function masihBerlaku(?Carbon $kini = null): bool
    {
        // Dibandingkan sebagai TANGGAL setempat (lihat Waktu::sisaHari).
        // Ujung hari UTC jatuh pukul 08.00 WITA esok harinya, sehingga
        // yang habis kemarin masih dianggap berlaku sampai pagi.
        return $this->aktif && ($this->berlaku_sampai === null || Waktu::sisaHari($this->berlaku_sampai, $kini ?? now()) >= 0);
    }

    public function segeraHabis(?Carbon $kini = null): bool
    {
        $kini ??= now();

        return $this->masihBerlaku($kini) && $this->berlaku_sampai !== null
            && $this->berlaku_sampai->lte($kini->copy()->addDays(Izin::PENERBIT_SEGERA_HARI));
    }

    /** Mode ketat berlaku bila ada penerbit aktif terdaftar. */
    public static function modeKetat(): bool
    {
        return self::query()->where('aktif', true)->exists();
    }

    /**
     * Apakah pengguna ini boleh menerbitkan izin berjenis ini.
     *
     * @return array{boleh:bool,alasan:?string}
     */
    public static function wewenang(?User $u, string $jenis, ?Carbon $kini = null): array
    {
        if (!self::modeKetat()) return ['boleh' => true, 'alasan' => null];

        $p = $u ? self::query()->where('user_id', $u->getKey())->first() : null;

        if (!$p || !$p->aktif) {
            return ['boleh' => false, 'alasan' => 'Anda tidak terdaftar sebagai penerbit izin berwenang.'];
        }
        if (!$p->masihBerlaku($kini)) {
            return ['boleh' => false, 'alasan' => 'Masa wewenang Anda sebagai penerbit izin sudah habis.'];
        }
        if (!$p->mencakup($jenis)) {
            return ['boleh' => false, 'alasan' => 'Wewenang Anda tidak mencakup izin jenis '.$jenis.'.'];
        }

        return ['boleh' => true, 'alasan' => null];
    }

    public function toView(?Carbon $kini = null): array
    {
        return [
            'id' => $this->id,
            'userId' => $this->user_id,
            'nama' => $this->user?->name,
            'jenis' => $this->jenis ?: [],
            'dasar' => $this->dasar,
            'berlakuSampai' => $this->berlaku_sampai?->toDateString(),
            'berlakuLabel' => $this->berlaku_sampai?->format('d M Y'),
            'aktif' => $this->aktif,
            'berlaku' => $this->masihBerlaku($kini),
            'segeraHabis' => $this->segeraHabis($kini),
            'catatan' => $this->catatan,
        ];
    }
}
