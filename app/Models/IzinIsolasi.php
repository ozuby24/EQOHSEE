<?php

namespace App\Models;

use App\Casts\SaatUtc;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Izin;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu titik isolasi energi (LOTO) pada satu izin.
 *
 * Keadaannya bergerak satu arah: rencana → terpasang → terverifikasi →
 * dilepas. Verifikasi adalah uji coba nol energi (try-out) dan harus
 * dilakukan orang lain dari pemasangnya; gembok yang dipasang dan
 * diperiksa oleh orang yang sama hanya membuktikan bahwa ia yakin.
 */
#[ScopedBy(MilikPerusahaan::class)]
class IzinIsolasi extends Model
{
    use BerpemilikPerusahaan;

    public const RENCANA = 'rencana';
    public const TERPASANG = 'terpasang';
    public const TERVERIFIKASI = 'terverifikasi';
    public const DILEPAS = 'dilepas';

    public const LABEL = [
        self::RENCANA => 'Rencana', self::TERPASANG => 'Terpasang',
        self::TERVERIFIKASI => 'Terverifikasi', self::DILEPAS => 'Dilepas',
    ];

    protected $fillable = [
        'company_id', 'izin_kerja_id', 'urutan', 'peralatan', 'titik', 'jenis_energi', 'metode',
        'nomor_gembok', 'nomor_tag', 'catatan',
    ];

    protected function casts(): array
    {
        return [
            'urutan' => 'integer',
            'dipasang_pada' => SaatUtc::class,
            'diverifikasi_pada' => SaatUtc::class,
            'dilepas_pada' => SaatUtc::class,
        ];
    }

    public function izin(): BelongsTo { return $this->belongsTo(IzinKerja::class, 'izin_kerja_id'); }

    public function keadaan(): string
    {
        if ($this->dilepas_pada) return self::DILEPAS;
        if ($this->diverifikasi_pada) return self::TERVERIFIKASI;
        if ($this->dipasang_pada) return self::TERPASANG;

        return self::RENCANA;
    }

    /** Gembok masih menggantung di titik ini. */
    public function masihTerpasang(): bool
    {
        return in_array($this->keadaan(), [self::TERPASANG, self::TERVERIFIKASI], true);
    }

    public function pasang(string $oleh): void
    {
        if ($this->keadaan() !== self::RENCANA) {
            throw new \RuntimeException('Titik ini sudah pernah dipasang.');
        }

        $this->forceFill(['dipasang_oleh' => $oleh, 'dipasang_pada' => now()])->save();
    }

    public function verifikasi(string $oleh): void
    {
        if ($this->keadaan() !== self::TERPASANG) {
            throw new \RuntimeException('Hanya titik yang terpasang dan belum diverifikasi yang dapat diverifikasi.');
        }

        if (Izin::orangSama($oleh, $this->dipasang_oleh)) {
            throw new \RuntimeException('Verifikasi nol energi harus dilakukan orang lain dari pemasang gemboknya.');
        }

        $this->forceFill(['diverifikasi_oleh' => $oleh, 'diverifikasi_pada' => now()])->save();
    }

    public function lepas(string $oleh): void
    {
        if (!$this->masihTerpasang()) {
            throw new \RuntimeException('Titik ini tidak sedang terpasang.');
        }

        $this->forceFill(['dilepas_oleh' => $oleh, 'dilepas_pada' => now()])->save();
    }

    public function toView(): array
    {
        $k = $this->keadaan();

        return [
            'id' => $this->id,
            'urutan' => $this->urutan,
            'peralatan' => $this->peralatan,
            'titik' => $this->titik,
            'jenisEnergi' => $this->jenis_energi,
            'labelEnergi' => Izin::JENIS_ENERGI[$this->jenis_energi] ?? $this->jenis_energi,
            'metode' => $this->metode,
            'labelMetode' => Izin::METODE_ISOLASI[$this->metode] ?? $this->metode,
            'gembok' => $this->nomor_gembok,
            'tag' => $this->nomor_tag,
            'keadaan' => $k,
            'labelKeadaan' => self::LABEL[$k],
            'dipasangOleh' => $this->dipasang_oleh,
            'dipasangPada' => $this->dipasang_pada?->format('d M Y H:i'),
            'diverifikasiOleh' => $this->diverifikasi_oleh,
            'diverifikasiPada' => $this->diverifikasi_pada?->format('d M Y H:i'),
            'dilepasOleh' => $this->dilepas_oleh,
            'dilepasPada' => $this->dilepas_pada?->format('d M Y H:i'),
            'catatan' => $this->catatan,
        ];
    }
}
