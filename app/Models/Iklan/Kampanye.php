<?php

namespace App\Models\Iklan;

use Illuminate\Database\Eloquent\Model;

class Kampanye extends Model
{
    protected $table = 'iklan_kampanye';

    public const PROMO     = 'promo';
    public const EKSKLUSIF = 'eksklusif';
    public const ECPM      = 'ecpm';
    public const PROSPEK   = 'prospek';

    public const MODEL = [
        self::PROMO     => 'Promosi EQOHSEE',
        self::EKSKLUSIF => 'Sponsor eksklusif modul (per bulan)',
        self::ECPM      => 'Per 1.000 tayangan (eCPM)',
        self::PROSPEK   => 'Per prospek "Minta penawaran"',
    ];

    protected $fillable = [
        'pengiklan_id', 'slot', 'kode', 'judul', 'isi', 'jenis_materi', 'materi', 'durasi_detik',
        'ajakan', 'tautan', 'target_modul', 'mulai', 'berakhir', 'bobot', 'maks_tayang', 'cadangan',
        'model_harga', 'harga', 'terima_prospek', 'pesanan_id', 'catatan', 'aktif',
    ];

    protected function casts(): array
    {
        return [
            'target_modul' => 'array',
            'mulai' => 'date',
            'berakhir' => 'date',
            'cadangan' => 'boolean',
            'terima_prospek' => 'boolean',
            'harga' => 'integer',
            'aktif' => 'boolean',
            'bobot' => 'integer',
            'maks_tayang' => 'integer',
            'durasi_detik' => 'integer',
        ];
    }

    public function statistik() { return $this->hasMany(StatistikHarian::class, 'kampanye_id'); }
    public function pengiklan() { return $this->belongsTo(Pengiklan::class, 'pengiklan_id'); }
    public function prospek()   { return $this->hasMany(Prospek::class, 'kampanye_id'); }
}
