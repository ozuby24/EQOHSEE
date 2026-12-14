<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris log ECC pada satu aktivasi, ditulis petugas atau otomatis. */
#[ScopedBy(MilikPerusahaan::class)]
class LogEcc extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_aktivasi_log';

    protected $fillable = ['company_id', 'aktivasi_id', 'waktu', 'jenis', 'isi', 'oleh', 'otomatis', 'user_id'];

    protected function casts(): array
    {
        return ['waktu' => 'datetime', 'otomatis' => 'boolean'];
    }

    public function aktivasi(): BelongsTo { return $this->belongsTo(Aktivasi::class, 'aktivasi_id'); }
}
