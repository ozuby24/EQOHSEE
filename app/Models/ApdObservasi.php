<?php

namespace App\Models;

use App\Casts\JamSetempat;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Apd;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Observasi kepatuhan pemakaian APD di lapangan (Update 81): per jenis,
 * berapa pemakaian yang diamati dan berapa yang benar. `hasil` berbentuk
 * {jenis: {diamati, patuh}}; persen kepatuhan dihitung, tidak disimpan.
 */
#[ScopedBy(MilikPerusahaan::class)]
class ApdObservasi extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'user_id', 'waktu', 'lokasi', 'pekerjaan', 'pengamat', 'jumlah_pekerja', 'hasil', 'temuan', 'tindakan',
    ];

    protected function casts(): array
    {
        return [
            'waktu'          => JamSetempat::class,
            'jumlah_pekerja' => 'integer',
            'hasil'          => 'array',
        ];
    }

    public function pencatat(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }

    public function toView(): array
    {
        $r = Apd::rekapKepatuhan([$this]);

        return [
            'id'            => $this->id,
            'waktu'         => $this->waktu?->format('d-m-Y H:i'),
            'lokasi'        => $this->lokasi,
            'pekerjaan'     => $this->pekerjaan,
            'pengamat'      => $this->pengamat,
            'jumlahPekerja' => (int) $this->jumlah_pekerja,
            'diamati'       => $r['diamati'],
            'patuh'         => $r['patuh'],
            'persen'        => $r['persen'],
            'tidakPatuh'    => array_values(array_map(
                fn (array $j) => ['nama' => $j['nama'], 'jumlah' => $j['diamati'] - $j['patuh']],
                array_filter($r['perJenis'], fn (array $j) => $j['patuh'] < $j['diamati']),
            )),
            'temuan'        => $this->temuan,
            'tindakan'      => $this->tindakan,
        ];
    }
}
