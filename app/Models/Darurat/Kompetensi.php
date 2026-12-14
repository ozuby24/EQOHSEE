<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Satu sertifikat atau kompetensi milik satu anggota ERT. */
#[ScopedBy(MilikPerusahaan::class)]
class Kompetensi extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_kompetensi';

    protected $fillable = ['company_id', 'anggota_id', 'pelatihan_id', 'kompetensi', 'nama_lain', 'nomor', 'lembaga', 'terbit', 'berlaku_sampai'];

    protected function casts(): array
    {
        return ['terbit' => 'date', 'berlaku_sampai' => 'date'];
    }

    public function anggota(): BelongsTo { return $this->belongsTo(Anggota::class, 'anggota_id'); }
    public function pelatihan(): BelongsTo { return $this->belongsTo(Pelatihan::class, 'pelatihan_id'); }

    /** Berlaku pada tanggal itu. Tanpa tanggal berakhir berarti tidak berbatas waktu. */
    public function berlaku(?\DateTimeInterface $pada = null): bool
    {
        return $this->berlaku_sampai === null
            || $this->berlaku_sampai->gte(\Illuminate\Support\Carbon::instance($pada ?? now())->startOfDay());
    }
}
