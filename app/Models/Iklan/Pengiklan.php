<?php

namespace App\Models\Iklan;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;

/** Sponsor/pengiklan (vendor APD, alat tambang, konsultan, lembaga pelatihan). */
class Pengiklan extends Model
{
    protected $table = 'iklan_pengiklan';

    protected $fillable = ['nama', 'kontak', 'company_id'];

    public function kampanye() { return $this->hasMany(Kampanye::class, 'pengiklan_id'); }
    public function company()  { return $this->belongsTo(Company::class); }
}
