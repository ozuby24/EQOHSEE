<?php

namespace App\Models\Anggota;

use Illuminate\Database\Eloquent\Model;

/** Modul audit pilihan (termasuk paket) atau tambahan (add-on). */
class LanggananModul extends Model
{
    protected $table = 'anggota_langganan_modul';

    protected $fillable = ['langganan_id', 'modul', 'sumber', 'mulai', 'berakhir', 'dikunci_sampai'];

    protected function casts(): array
    {
        return ['mulai' => 'date', 'berakhir' => 'date', 'dikunci_sampai' => 'date'];
    }

    public function langganan() { return $this->belongsTo(Langganan::class, 'langganan_id'); }

    public function berlaku(): bool
    {
        return $this->mulai->lte(today()) && ($this->berakhir === null || $this->berakhir->gte(today()));
    }
}
