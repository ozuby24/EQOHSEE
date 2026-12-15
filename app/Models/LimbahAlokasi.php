<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bagian sebuah kelompok limbah masuk yang dikeluarkan oleh satu
 * penyerahan (Update 82). Tanpa kolom perusahaan: barisnya selalu dibaca
 * lewat penyerahan atau kelompok masuknya, yang sudah dibatasi
 * perusahaan.
 */
class LimbahAlokasi extends Model
{
    public $timestamps = false;

    protected $fillable = ['keluar_id', 'masuk_id', 'jumlah'];

    protected function casts(): array
    {
        return [
            'keluar_id' => 'integer',
            'masuk_id'  => 'integer',
            'jumlah'    => 'float',
        ];
    }

    public function keluar(): BelongsTo { return $this->belongsTo(LimbahKeluar::class, 'keluar_id'); }
    public function masuk(): BelongsTo  { return $this->belongsTo(LimbahMasuk::class, 'masuk_id'); }
}
