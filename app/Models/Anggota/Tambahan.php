<?php

namespace App\Models\Anggota;

use Illuminate\Database\Eloquent\Model;

/** Add-on langganan: pengguna, slot IUJP, penyimpanan, paket tarif tetap, ERP. */
class Tambahan extends Model
{
    protected $table = 'anggota_tambahan';

    protected $fillable = ['langganan_id', 'kode', 'jumlah', 'harga_satuan', 'minimum', 'mulai', 'berakhir', 'item_id'];

    protected function casts(): array
    {
        return [
            'mulai' => 'date', 'berakhir' => 'date',
            'jumlah' => 'integer', 'harga_satuan' => 'integer', 'minimum' => 'integer',
        ];
    }

    public function langganan() { return $this->belongsTo(Langganan::class, 'langganan_id'); }

    public function berlaku(): bool
    {
        return $this->mulai->lte(today()) && ($this->berakhir === null || $this->berakhir->gte(today()));
    }
}
