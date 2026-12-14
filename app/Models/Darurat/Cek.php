<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Satu pemeriksaan sarana, butir per butir. */
#[ScopedBy(MilikPerusahaan::class)]
class Cek extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_cek';

    protected $fillable = ['company_id', 'sarana_id', 'user_id', 'tanggal', 'hasil', 'status', 'catatan', 'foto'];

    protected function casts(): array
    {
        return ['hasil' => 'array', 'tanggal' => 'date'];
    }

    public function sarana(): BelongsTo { return $this->belongsTo(Sarana::class, 'sarana_id'); }

    public function pemeriksa(): BelongsTo { return $this->belongsTo(\App\Models\User::class, 'user_id'); }
}
