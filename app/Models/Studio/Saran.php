<?php

namespace App\Models\Studio;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu usulan AI untuk satu bagian. Tidak ada usulan yang tertulis ke
 * dokumen sebelum penyusun menerimanya; yang ditolak tetap tersimpan
 * sebagai jejak, bersama penyedia, model, dan kredit yang dipakainya.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Saran extends Model
{
    use BerpemilikPerusahaan;

    public const BARU     = 'baru';
    public const DITERIMA = 'diterima';
    public const DITOLAK  = 'ditolak';

    protected $table = 'studio_saran';

    protected $fillable = [
        'company_id', 'dokumen_id', 'user_id', 'bagian_kunci', 'aksi', 'usulan_teks', 'usulan_baris',
        'alasan', 'perlu_cek', 'status', 'kredit', 'penyedia', 'model',
    ];

    protected function casts(): array
    {
        return ['usulan_baris' => 'array', 'perlu_cek' => 'array', 'kredit' => 'integer'];
    }

    public function dokumen(): BelongsTo { return $this->belongsTo(Dokumen::class, 'dokumen_id'); }
}
