<?php

namespace App\Models\Pembelian;

use Illuminate\Database\Eloquent\Model;

/** Catatan setiap webhook gateway — unik (gerbang, id_event) untuk idempotensi. */
class Webhook extends Model
{
    protected $table = 'beli_webhook';

    public $timestamps = false;

    protected $fillable = [
        'gerbang', 'id_event', 'ref_gerbang', 'payload', 'tanda_tangan_sah', 'status_proses',
        'hasil', 'diterima_pada', 'diproses_pada',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'tanda_tangan_sah' => 'boolean',
            'diterima_pada' => 'datetime',
            'diproses_pada' => 'datetime',
        ];
    }
}
