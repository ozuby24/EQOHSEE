<?php

namespace App\Models\Mohis;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Support\Mohis\Konfigurasi;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/** Setelan MOHIS per perusahaan — hanya butir yang memang boleh diatur. */
#[ScopedBy(MilikPerusahaan::class)]
class Setelan extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'mohis_setelan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sinkron_statistik' => 'boolean', 'kebijakan_pada' => 'datetime',
            'sla_urgent_jam' => 'integer', 'sla_tinggi_hari' => 'integer', 'sla_tinjau_hari' => 'integer',
            'ambang_supresi' => 'integer', 'interval_mcu_bulan' => 'integer', 'pengingat_hari' => 'integer'];
    }

    /**
     * Setelan perusahaan, atau bawaan yang belum tersimpan. Dibaca tanpa
     * lingkup pengguna: mesin skor dan penjadwal memanggilnya untuk
     * perusahaan pemilik data, bukan perusahaan yang sedang dipilih.
     */
    public static function untuk(?int $c): self
    {
        $s = static::withoutGlobalScopes()->where('company_id', $c)->first();
        if ($s) return $s;

        $baru = new static(['company_id' => $c]);
        foreach (Konfigurasi::DIATUR as $k => $d) $baru->setAttribute($k, $d['bawaan']);

        return $baru;
    }
}
