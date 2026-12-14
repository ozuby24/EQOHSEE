<?php

namespace App\Models;

use App\Casts\JamSetempat;
use App\Casts\SaatUtc;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\GudangHandak;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lubang yang gagal meledak. Selama belum ditangani, area peledakannya
 * tidak dapat dinyatakan aman dan peringatannya tidak padam.
 */
#[ScopedBy(MilikPerusahaan::class)]
class LedakMisfire extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'ledak_rencana_id', 'ditemukan_pada', 'jumlah_lubang', 'lokasi_lubang', 'dugaan_penyebab',
        'ditemukan_oleh', 'cara_penanganan', 'ditangani_pada', 'ledak_juru_id', 'catatan',
    ];

    protected function casts(): array
    {
        return ['ditemukan_pada' => JamSetempat::class, 'ditangani_pada' => SaatUtc::class, 'jumlah_lubang' => 'integer'];
    }

    public function rencana(): BelongsTo { return $this->belongsTo(LedakRencana::class, 'ledak_rencana_id'); }
    public function juru(): BelongsTo    { return $this->belongsTo(LedakJuru::class, 'ledak_juru_id'); }

    public function terbuka(): bool { return $this->ditangani_pada === null; }

    public function toView(): array
    {
        return [
            'id' => $this->id, 'rencana' => $this->rencana?->kode, 'rencanaId' => $this->ledak_rencana_id,
            'ditemukan' => $this->ditemukan_pada?->format('d M Y H:i'), 'jumlahLubang' => $this->jumlah_lubang,
            'lokasiLubang' => $this->lokasi_lubang, 'penyebab' => $this->dugaan_penyebab, 'ditemukanOleh' => $this->ditemukan_oleh,
            'cara' => $this->cara_penanganan, 'labelCara' => GudangHandak::CARA_MISFIRE[$this->cara_penanganan] ?? $this->cara_penanganan,
            'ditangani' => $this->ditangani_pada?->format('d M Y H:i'), 'juru' => $this->juru?->nama,
            'terbuka' => $this->terbuka(), 'catatan' => $this->catatan,
            'bolehDidekatiPada' => $this->ditemukan_pada?->copy()->addMinutes(GudangHandak::TUNGGU_MISFIRE_MENIT)->format('H:i'),
        ];
    }
}
