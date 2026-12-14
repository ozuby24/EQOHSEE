<?php

namespace App\Models;

use App\Casts\JamSetempat;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Kelelahan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu kejadian kelelahan selama shift (Update 76): microsleep yang
 * tertangkap kamera kabin, unit yang keluar jalur, atau operator yang
 * melapor mengantuk.
 *
 * `tingkat_minimum` disimpan bersama tindakan yang dipilih supaya
 * pembaca dapat melihat apakah tindakannya setara dengan yang dituntut
 * riwayat operator itu pada saat kejadian, bukan riwayat sesudahnya.
 */
#[ScopedBy(MilikPerusahaan::class)]
class AngkutLelah extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'user_id', 'nama', 'kunci', 'angkut_alat_id', 'angkut_kesiapan_id',
        'waktu', 'jenis', 'sumber', 'tindakan', 'tingkat', 'tingkat_minimum',
        'lokasi', 'pencatat', 'catatan',
    ];

    protected function casts(): array
    {
        return [
            'waktu'           => JamSetempat::class,
            'tingkat'         => 'integer',
            'tingkat_minimum' => 'integer',
        ];
    }

    public function alat(): BelongsTo      { return $this->belongsTo(AngkutAlat::class, 'angkut_alat_id'); }
    public function kesiapan(): BelongsTo  { return $this->belongsTo(AngkutKesiapan::class, 'angkut_kesiapan_id'); }

    public function toView(): array
    {
        return [
            'id'            => $this->id,
            'nama'          => $this->nama,
            'unit'          => $this->alat?->kode,
            'waktu'         => $this->waktu?->format('d M Y H:i'),
            'jenis'         => $this->jenis,
            'jenisLabel'    => Kelelahan::JENIS_LELAH[$this->jenis] ?? $this->jenis,
            'sumber'        => Kelelahan::SUMBER[$this->sumber] ?? $this->sumber,
            'tindakan'      => $this->tindakan,
            'tindakanLabel' => Kelelahan::TINDAKAN[$this->tindakan][1] ?? $this->tindakan,
            'tingkat'       => $this->tingkat,
            'periksa'       => $this->kesiapan ? [
                'hasil' => $this->kesiapan->hasil,
                'label' => Kelelahan::HASIL[$this->kesiapan->hasil] ?? $this->kesiapan->hasil,
                'skor'  => $this->kesiapan->skor,
            ] : null,
            'lokasi'        => $this->lokasi,
            'pencatat'      => $this->pencatat,
            'catatan'       => $this->catatan,
        ];
    }
}
