<?php

namespace App\Models;

use App\Casts\JamSetempat;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\CsmsPantau;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Inspeksi lapangan pemberi kerja atas pekerjaan kontraktor (CSMS, Update 80).
 * Butirnya ada di App\Support\CsmsPantau::BUTIR.
 */
#[ScopedBy(MilikPerusahaan::class)]
class PjpKontrakInspeksi extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'pjp_kontrak_id', 'user_id', 'waktu', 'pemeriksa', 'lokasi', 'jumlah_pekerja',
        'jawaban', 'skor', 'jumlah_temuan', 'kritis', 'temuan', 'koreksi', 'hentikan',
    ];

    protected function casts(): array
    {
        return [
            'pjp_kontrak_id' => 'integer',
            'waktu'          => JamSetempat::class,
            'jawaban'        => 'array',
            'skor'           => 'integer',
            'jumlah_temuan'  => 'integer',
            'jumlah_pekerja' => 'integer',
            'kritis'         => 'boolean',
            'hentikan'       => 'boolean',
        ];
    }

    public function kontrak(): BelongsTo { return $this->belongsTo(PjpKontrak::class, 'pjp_kontrak_id'); }
    public function pencatat(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }

    /** @return list<string> label pendek butir yang bertemuan */
    public function butirTemuan(): array
    {
        return array_map(fn (string $k) => CsmsPantau::BUTIR[$k][1] ?? $k, CsmsPantau::temuan($this->jawaban ?: []));
    }

    public function toView(): array
    {
        return [
            'id'            => $this->id,
            'waktu'         => $this->waktu?->format('d-m-Y H:i'),
            'tanggal'       => $this->waktu?->format('Y-m-d'),
            'pemeriksa'     => $this->pemeriksa,
            'lokasi'        => $this->lokasi,
            'jumlahPekerja' => $this->jumlah_pekerja,
            'skor'          => $this->skor,
            'jumlahTemuan'  => $this->jumlah_temuan,
            'kritis'        => $this->kritis,
            'butirTemuan'   => $this->butirTemuan(),
            'temuan'        => $this->temuan,
            'koreksi'       => $this->koreksi,
            'hentikan'      => $this->hentikan,
        ];
    }
}
