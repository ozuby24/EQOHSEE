<?php

namespace App\Models;

use App\Casts\SaatUtc;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\JalanTambang;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu ruas jalan tambang (Update 77).
 *
 * Geometri yang disimpan adalah pengukuran TERAKHIR: inspeksi yang
 * membawa angka ukur baru ikut memperbaruinya, sedangkan angka tiap
 * inspeksi tetap tersimpan pada inspeksinya. Status (buka, terbatas,
 * tutup) hanya berubah lewat AngkutJalanController supaya setiap
 * perubahan tercatat di riwayatnya.
 */
#[ScopedBy(MilikPerusahaan::class)]
class AngkutJalan extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'user_id', 'kode', 'nama', 'jenis', 'arah', 'angkut_alat_id', 'panjang_m',
        'lebar_m', 'grade_persen', 'kajian_grade', 'cross_slope_persen', 'box_cut', 'tinggi_tanggul_m',
        'ada_simpang', 'tinggi_separator_m', 'lebar_separator_m', 'sudut_simpang_derajat', 'batas_kecepatan_kmh',
        'status', 'status_alasan', 'status_sejak', 'aktif', 'catatan',
    ];

    protected $attributes = ['status' => 'buka', 'aktif' => true];

    protected function casts(): array
    {
        return [
            'panjang_m' => 'float', 'lebar_m' => 'float', 'grade_persen' => 'float', 'cross_slope_persen' => 'float',
            'tinggi_tanggul_m' => 'float', 'tinggi_separator_m' => 'float', 'lebar_separator_m' => 'float',
            'sudut_simpang_derajat' => 'float', 'batas_kecepatan_kmh' => 'integer',
            'kajian_grade' => 'boolean', 'box_cut' => 'boolean', 'ada_simpang' => 'boolean', 'aktif' => 'boolean',
            'status_sejak' => SaatUtc::class,
        ];
    }

    public function acuan(): BelongsTo     { return $this->belongsTo(AngkutAlat::class, 'angkut_alat_id'); }
    public function inspeksi(): HasMany    { return $this->hasMany(AngkutJalanInspeksi::class, 'angkut_jalan_id'); }
    public function riwayat(): HasMany     { return $this->hasMany(AngkutJalanStatus::class, 'angkut_jalan_id'); }

    /** @return list<array{kode:string,butir:string,syarat:string,nilai:?string,hasil:string}> */
    public function geometri(): array
    {
        return JalanTambang::geometri($this, $this->acuan);
    }

    public function toView(): array
    {
        $g = $this->geometri();

        return [
            'id' => $this->id, 'kode' => $this->kode, 'nama' => $this->nama,
            'jenis' => $this->jenis, 'jenisLabel' => JalanTambang::JENIS[$this->jenis] ?? $this->jenis,
            'arah' => $this->arah, 'arahLabel' => JalanTambang::ARAH[$this->arah] ?? $this->arah,
            'acuanId' => $this->angkut_alat_id, 'acuan' => $this->acuan?->kode,
            'acuanUkur' => $this->acuan ? ($this->acuan->lebar_m !== null && $this->acuan->diameter_roda_m !== null) : false,
            'panjang' => $this->panjang_m, 'lebar' => $this->lebar_m, 'grade' => $this->grade_persen, 'kajianGrade' => $this->kajian_grade,
            'crossSlope' => $this->cross_slope_persen, 'boxCut' => $this->box_cut, 'tanggul' => $this->tinggi_tanggul_m,
            'adaSimpang' => $this->ada_simpang, 'separatorTinggi' => $this->tinggi_separator_m, 'separatorLebar' => $this->lebar_separator_m,
            'sudut' => $this->sudut_simpang_derajat, 'batasKecepatan' => $this->batas_kecepatan_kmh,
            'status' => $this->status, 'statusLabel' => JalanTambang::STATUS[$this->status] ?? $this->status,
            'statusAlasan' => $this->status_alasan, 'statusSejak' => $this->status_sejak?->format('d M H:i'),
            'aktif' => $this->aktif, 'catatan' => $this->catatan,
            'geometri' => $g, 'ringkas' => JalanTambang::ringkas($g),
        ];
    }
}
