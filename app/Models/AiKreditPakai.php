<?php

namespace App\Models;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu pemakaian kredit AI. Dijumlahkan per perusahaan per bulan
 * (`periode` YYYY-MM) dan dibandingkan dengan kuota `ai.kredit_bulanan`
 * paket workspace-nya — lihat App\Support\KreditAi.
 */
#[ScopedBy(MilikPerusahaan::class)]
class AiKreditPakai extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'ai_kredit_pakai';

    protected $fillable = ['company_id', 'user_id', 'modul', 'aksi', 'kredit', 'periode', 'sumber_type', 'sumber_id'];

    protected function casts(): array
    {
        return ['kredit' => 'integer'];
    }
}
