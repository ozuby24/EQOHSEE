<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu regu, sarana, mitra, atau bantuan luar yang dikerahkan ke satu aktivasi. */
#[ScopedBy(MilikPerusahaan::class)]
class Pengerahan extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_dispatch';

    protected $fillable = [
        'company_id', 'aktivasi_id', 'jenis', 'tim_id', 'sarana_id', 'mitra_id', 'kontak_id',
        'nama', 'pic', 'dikirim', 'tiba', 'kembali', 'catatan',
    ];

    protected function casts(): array
    {
        return ['dikirim' => 'datetime', 'tiba' => 'datetime', 'kembali' => 'datetime'];
    }

    public function aktivasi(): BelongsTo { return $this->belongsTo(Aktivasi::class, 'aktivasi_id'); }
    public function tim(): BelongsTo { return $this->belongsTo(Tim::class, 'tim_id'); }
    public function sarana(): BelongsTo { return $this->belongsTo(Sarana::class, 'sarana_id'); }
    public function mitra(): BelongsTo { return $this->belongsTo(Mitra::class, 'mitra_id'); }
    public function kontak(): BelongsTo { return $this->belongsTo(Kontak::class, 'kontak_id'); }
}
