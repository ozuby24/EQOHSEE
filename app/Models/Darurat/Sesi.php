<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu pengerjaan ujian oleh satu orang, dengan urutan soal dan jawabannya. */
#[ScopedBy(MilikPerusahaan::class)]
class Sesi extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_ujian_sesi';

    protected $fillable = ['company_id', 'ujian_id', 'anggota_id', 'user_id', 'nama', 'soal', 'jawaban', 'mulai', 'selesai', 'benar', 'skor', 'lulus', 'kompetensi_id'];

    protected function casts(): array
    {
        return ['soal' => 'array', 'jawaban' => 'array', 'mulai' => 'datetime', 'selesai' => 'datetime', 'skor' => 'float', 'lulus' => 'boolean', 'benar' => 'integer'];
    }

    public function ujian(): BelongsTo { return $this->belongsTo(Ujian::class, 'ujian_id'); }
    public function anggota(): BelongsTo { return $this->belongsTo(Anggota::class, 'anggota_id'); }

    public function berakhirPada(): ?\Illuminate\Support\Carbon
    {
        $menit = $this->ujian?->durasi_menit;

        return $menit ? $this->mulai->copy()->addMinutes($menit) : null;
    }
}
