<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Satu anggota regu. Sertifikat yang lewat tidak menghapus anggotanya, hanya membuatnya tidak dihitung siap. */
#[ScopedBy(MilikPerusahaan::class)]
class Anggota extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_anggota';

    protected $fillable = ['company_id', 'tim_id', 'user_id', 'pekerja_id', 'nama', 'jabatan', 'telepon', 'pimpinan_regu', 'sertifikat', 'berlaku_sampai',
        'mitra_id', 'golongan_darah', 'mcu_tanggal', 'mcu_hasil', 'mcu_berlaku_sampai', 'fit_test_tanggal', 'fit_test_hasil', 'fit_test_berlaku_sampai'];

    protected function casts(): array
    {
        return ['pimpinan_regu' => 'boolean', 'berlaku_sampai' => 'date', 'mcu_tanggal' => 'date', 'mcu_berlaku_sampai' => 'date',
            'fit_test_tanggal' => 'date', 'fit_test_berlaku_sampai' => 'date'];
    }

    public function tim(): BelongsTo { return $this->belongsTo(Tim::class, 'tim_id'); }
    public function mitra(): BelongsTo { return $this->belongsTo(Mitra::class, 'mitra_id'); }
    public function kompetensi(): HasMany { return $this->hasMany(Kompetensi::class, 'anggota_id'); }
    public function roster(): HasMany { return $this->hasMany(Roster::class, 'anggota_id'); }

    /** Bersertifikat dan sertifikatnya masih berlaku pada tanggal itu. */
    public function siap(?\DateTimeInterface $pada = null): bool
    {
        $pada ??= now();

        return filled($this->sertifikat) && $this->berlaku_sampai !== null && $this->berlaku_sampai->gte(\Illuminate\Support\Carbon::instance($pada)->startOfDay());
    }
}
