<?php

namespace App\Models;

use App\Casts\SaatUtc;
use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Miners\Subkontraktor;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Csms;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Satu paket pekerjaan yang dikerjakan sebuah PJP (CSMS, Update 79).
 *
 * Tingkat risikonya DISIMPAN, tidak dihitung ulang tiap kali dibaca:
 * penilaian risiko adalah keputusan pada saat kontrak dinilai, dan syarat
 * pra-kerja yang sudah dipenuhi mengacu pada tingkat itu. Bila faktornya
 * diubah, tingkatnya dihitung ulang saat disimpan, bukan diam-diam saat
 * halaman dibuka.
 */
#[ScopedBy(MilikPerusahaan::class)]
class PjpKontrak extends Model
{
    use BerpemilikPerusahaan;

    protected $fillable = [
        'company_id', 'pjp_id', 'mnr_subkontraktor_id', 'user_id',
        'nomor', 'judul', 'lingkup', 'lokasi', 'pengawas', 'pj_kontraktor',
        'mulai', 'selesai', 'jumlah_pekerja', 'faktor', 'tingkat_risiko', 'status', 'catatan',
    ];

    /** Bawaan ikut ada di memori; lihat catatan yang sama di Miners\Pekerja. */
    protected $attributes = ['status' => 'rencana', 'tingkat_risiko' => 'rendah'];

    protected function casts(): array
    {
        return [
            'pjp_id'               => 'integer',
            'mnr_subkontraktor_id' => 'integer',
            'jumlah_pekerja'       => 'integer',
            'mulai'                => 'date',
            'selesai'              => 'date',
            'faktor'               => 'array',
            'izin_mulai_pada'      => SaatUtc::class,
            'mulai_kerja_pada'     => SaatUtc::class,
            'dihentikan_pada'      => SaatUtc::class,
            'selesai_pada'         => SaatUtc::class,
        ];
    }

    public function pjp(): BelongsTo           { return $this->belongsTo(Pjp::class); }
    public function subkontraktor(): BelongsTo { return $this->belongsTo(Subkontraktor::class, 'mnr_subkontraktor_id'); }
    public function syarats(): HasMany         { return $this->hasMany(PjpKontrakSyarat::class); }
    public function pencatat(): BelongsTo      { return $this->belongsTo(User::class, 'user_id'); }
    public function pemberiIzin(): BelongsTo   { return $this->belongsTo(User::class, 'izin_mulai_oleh'); }
    public function penghenti(): BelongsTo     { return $this->belongsTo(User::class, 'dihentikan_oleh'); }
    public function inspeksis(): HasMany       { return $this->hasMany(PjpKontrakInspeksi::class); }
    public function kinerjas(): HasMany        { return $this->hasMany(PjpKontrakKinerja::class); }
    public function evaluasi(): HasOne         { return $this->hasOne(PjpKontrakEvaluasi::class); }

    /**
     * Faktor tersimpan yang masih dikenal, dalam urutan Csms::FAKTOR.
     *
     * @return list<string>
     */
    public function faktorTerpilih(): array
    {
        return array_values(array_intersect(array_keys(Csms::FAKTOR), array_map('strval', (array) $this->faktor)));
    }

    public function praKerja(): bool
    {
        return in_array($this->status, Csms::PRA_KERJA, true);
    }
}
