<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu soal pilihan ganda: pertanyaan dwibahasa, pilihan a sampai d, satu jawaban. */
#[ScopedBy(MilikPerusahaan::class)]
class Soal extends Model
{
    use BerpemilikPerusahaan;

    public const PILIHAN = ['a', 'b', 'c', 'd'];

    protected $table = 'darurat_soal';

    protected $fillable = ['company_id', 'bab_id', 'nomor', 'pertanyaan', 'pertanyaan_en', 'opsi', 'jawaban', 'penjelasan', 'aktif', 'publik'];

    protected function casts(): array
    {
        return ['opsi' => 'array', 'aktif' => 'boolean', 'publik' => 'boolean', 'nomor' => 'integer'];
    }

    public function bab(): BelongsTo { return $this->belongsTo(Bab::class, 'bab_id'); }
}
