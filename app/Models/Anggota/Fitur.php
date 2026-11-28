<?php

namespace App\Models\Anggota;

use Illuminate\Database\Eloquent\Model;

class Fitur extends Model
{
    protected $table = 'anggota_fitur';

    protected $fillable = ['paket_id', 'kunci', 'nilai', 'diubah_admin'];

    protected function casts(): array
    {
        return ['diubah_admin' => 'boolean'];
    }

    public function paket() { return $this->belongsTo(Paket::class, 'paket_id'); }
}
