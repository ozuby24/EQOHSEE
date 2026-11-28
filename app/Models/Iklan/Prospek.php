<?php

namespace App\Models\Iklan;

use Illuminate\Database\Eloquent\Model;

/**
 * Prospek "Minta penawaran" (CPL). Hanya kontak yang diketik sendiri oleh
 * pengguna, dengan persetujuan eksplisit untuk diteruskan ke pengiklan
 * kampanyenya — bukan profil akun (UU 27/2022).
 */
class Prospek extends Model
{
    protected $table = 'iklan_prospek';

    protected $fillable = ['kampanye_id', 'modul', 'nama', 'perusahaan', 'jabatan', 'surel', 'telepon', 'pesan', 'setuju_pada', 'diteruskan_pada'];

    protected function casts(): array
    {
        return ['setuju_pada' => 'datetime', 'diteruskan_pada' => 'datetime'];
    }

    public function kampanye() { return $this->belongsTo(Kampanye::class, 'kampanye_id'); }
}
