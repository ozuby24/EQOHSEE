<?php

namespace App\Models;

use App\Casts\JamSetempat;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\JalanTambang;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Inspeksi satu ruas jalan tambang (Update 77). */
#[ScopedBy(MilikPerusahaan::class)]
class AngkutJalanInspeksi extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'user_id', 'angkut_jalan_id', 'waktu', 'pemeriksa', 'cuaca', 'jawaban', 'skor',
        'lebar_m', 'grade_persen', 'cross_slope_persen', 'tinggi_tanggul_m', 'status', 'temuan',
    ];

    protected function casts(): array
    {
        return [
            'waktu' => JamSetempat::class, 'jawaban' => 'array', 'skor' => 'integer',
            'lebar_m' => 'float', 'grade_persen' => 'float', 'cross_slope_persen' => 'float', 'tinggi_tanggul_m' => 'float',
        ];
    }

    public function jalan(): BelongsTo { return $this->belongsTo(AngkutJalan::class, 'angkut_jalan_id'); }

    /** @return list<string> nama masalah butir yang bertemuan */
    public function butirTemuan(): array
    {
        return array_map(fn ($k) => JalanTambang::BUTIR[$k][2] ?? $k, JalanTambang::temuan($this->jawaban ?: []));
    }

    public function toView(): array
    {
        $ukur = array_filter([
            'lebar' => $this->lebar_m !== null ? 'lebar '.$this->lebar_m.' m' : null,
            'grade' => $this->grade_persen !== null ? 'grade '.$this->grade_persen.'%' : null,
            'cross' => $this->cross_slope_persen !== null ? 'cross slope '.$this->cross_slope_persen.'%' : null,
            'tanggul' => $this->tinggi_tanggul_m !== null ? 'tanggul '.$this->tinggi_tanggul_m.' m' : null,
        ]);

        return [
            'id' => $this->id, 'jalan' => $this->jalan?->kode, 'waktu' => $this->waktu?->format('d M Y H:i'),
            'pemeriksa' => $this->pemeriksa, 'cuaca' => $this->cuaca, 'skor' => $this->skor,
            'status' => $this->status, 'statusLabel' => JalanTambang::STATUS[$this->status] ?? $this->status,
            'butirTemuan' => $this->butirTemuan(), 'kritis' => JalanTambang::kritis($this->jawaban ?: []) !== [],
            'ukur' => array_values($ukur), 'temuan' => $this->temuan,
        ];
    }
}
