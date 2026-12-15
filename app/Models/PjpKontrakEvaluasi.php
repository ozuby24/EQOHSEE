<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\CsmsPantau;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Evaluasi akhir kontrak (CSMS, Update 80): lima aspek berbobot dan
 * rekomendasi. Totalnya dihitung dari kelima nilai, tidak disimpan.
 */
#[ScopedBy(MilikPerusahaan::class)]
class PjpKontrakEvaluasi extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'pjp_kontrak_id', 'user_id', 'tanggal', 'evaluator',
        'skor_kecelakaan', 'skor_inspeksi', 'skor_temuan', 'skor_pelaporan', 'skor_kepatuhan',
        'rekomendasi', 'kekuatan', 'perbaikan',
    ];

    protected function casts(): array
    {
        return [
            'pjp_kontrak_id'  => 'integer',
            'tanggal'         => 'date',
            'skor_kecelakaan' => 'integer',
            'skor_inspeksi'   => 'integer',
            'skor_temuan'     => 'integer',
            'skor_pelaporan'  => 'integer',
            'skor_kepatuhan'  => 'integer',
        ];
    }

    public function kontrak(): BelongsTo { return $this->belongsTo(PjpKontrak::class, 'pjp_kontrak_id'); }

    /** @return array<string,int> nilai per aspek, berkunci seperti CsmsPantau::ASPEK */
    public function nilai(): array
    {
        $n = [];
        foreach (array_keys(CsmsPantau::ASPEK) as $a) $n[$a] = (int) $this->{'skor_'.$a};

        return $n;
    }

    public function total(): float
    {
        return CsmsPantau::total($this->nilai());
    }

    public function peringkat(): string
    {
        return CsmsPantau::peringkat($this->total());
    }

    public function ringkas(): array
    {
        $total = $this->total();

        return [
            'id'               => $this->id,
            'tanggal'          => $this->tanggal?->format('d-m-Y'),
            'evaluator'        => $this->evaluator,
            'nilai'            => $this->nilai(),
            'total'            => $total,
            'peringkat'        => CsmsPantau::peringkat($total),
            'peringkatLabel'   => CsmsPantau::PERINGKAT[CsmsPantau::peringkat($total)][0],
            'rekomendasi'      => $this->rekomendasi,
            'rekomendasiLabel' => CsmsPantau::REKOMENDASI[$this->rekomendasi] ?? $this->rekomendasi,
            'kekuatan'         => $this->kekuatan,
            'perbaikan'        => $this->perbaikan,
        ];
    }
}
