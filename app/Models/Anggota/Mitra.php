<?php

namespace App\Models\Anggota;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;

/** Relasi IUP pengundang ↔ IUJP (FSD §3.8, §5.2). Bukan kepemilikan: parent_id tidak disentuh. */
class Mitra extends Model
{
    protected $table = 'anggota_mitra';

    protected $fillable = [
        'induk_company_id', 'mitra_company_id', 'surel_undangan', 'token', 'status', 'cakupan',
        'berlaku_sampai', 'disetujui_oleh', 'disetujui_pada', 'dicabut_oleh', 'dicabut_pada',
    ];

    protected function casts(): array
    {
        return [
            'cakupan' => 'array',
            'berlaku_sampai' => 'datetime',
            'disetujui_pada' => 'datetime',
            'dicabut_pada' => 'datetime',
        ];
    }

    public function induk() { return $this->belongsTo(Company::class, 'induk_company_id'); }
    public function mitra() { return $this->belongsTo(Company::class, 'mitra_company_id'); }
}
