<?php

namespace App\Models\Darurat;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Satu baris jadwal jaga ERT: satu orang, satu shift, pada rentang tanggal tertentu. */
#[ScopedBy(MilikPerusahaan::class)]
class Roster extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'darurat_roster';

    protected $fillable = ['company_id', 'anggota_id', 'mitra_id', 'zona_id', 'nama', 'posisi', 'telepon', 'mulai', 'selesai', 'shift', 'catatan'];

    protected function casts(): array
    {
        return ['mulai' => 'date', 'selesai' => 'date'];
    }

    public function anggota(): BelongsTo { return $this->belongsTo(Anggota::class, 'anggota_id'); }
    public function mitra(): BelongsTo { return $this->belongsTo(Mitra::class, 'mitra_id'); }
    public function zona(): BelongsTo { return $this->belongsTo(Zona::class, 'zona_id'); }
}
