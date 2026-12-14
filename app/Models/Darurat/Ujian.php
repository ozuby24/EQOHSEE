<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Paket ujian: bab yang diujikan, jumlah soal, durasi, dan ambang lulus. */
#[ScopedBy(MilikPerusahaan::class)]
class Ujian extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_ujian';

    protected $fillable = ['company_id', 'kode', 'judul', 'bab', 'jumlah_soal', 'durasi_menit', 'ambang_lulus', 'kompetensi', 'masa_berlaku_bulan', 'buka', 'user_id'];

    protected function casts(): array
    {
        return ['bab' => 'array', 'buka' => 'boolean', 'jumlah_soal' => 'integer', 'durasi_menit' => 'integer', 'ambang_lulus' => 'integer', 'masa_berlaku_bulan' => 'integer'];
    }

    public function sesi(): HasMany { return $this->hasMany(Sesi::class, 'ujian_id'); }
}
