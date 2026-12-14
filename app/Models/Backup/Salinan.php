<?php

namespace App\Models\Backup;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Salinan extends Model
{
    protected $table = 'backup_salinan';

    protected $guarded = ['id'];

    protected $casts = [
        'checksum_cocok' => 'boolean',
        'mulai_pada'     => 'datetime',
        'selesai_pada'   => 'datetime',
        'dihapus_pada'   => 'datetime',
        'ukuran_byte'    => 'integer',
    ];

    public function jalan(): BelongsTo
    {
        return $this->belongsTo(Jalan::class, 'jalan_id');
    }

    public function tujuan(): BelongsTo
    {
        return $this->belongsTo(Tujuan::class, 'tujuan_id');
    }
}
