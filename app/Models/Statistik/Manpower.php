<?php

namespace App\Models\Statistik;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Scopes\MilikPerusahaan;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Eksposur jam kerja harian — satu baris per (tanggal, perusahaan,
 * area, golongan, shift). Hanya baris DISETUJUI yang masuk pembagi
 * FR/SR; draf dan yang ditolak tidak pernah ikut dihitung.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Manpower extends Model
{
    use BerpemilikPerusahaan;

    public const DRAF = 'draf';
    public const DIAJUKAN = 'diajukan';
    public const DIVERIFIKASI = 'diverifikasi';
    public const DISETUJUI = 'disetujui';
    public const DITOLAK = 'ditolak';

    public const STATUS = [self::DRAF, self::DIAJUKAN, self::DIVERIFIKASI, self::DISETUJUI, self::DITOLAK];

    protected $table = 'stat_manpower';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d', 'hadir' => 'integer',
            'durasi_shift' => 'float', 'jam_reguler' => 'float', 'jam_lembur' => 'float', 'jam_izin' => 'float', 'jam_total' => 'float',
            'diajukan_pada' => 'datetime', 'diverifikasi_pada' => 'datetime', 'disetujui_pada' => 'datetime',
        ];
    }

    public function user() { return $this->belongsTo(User::class); }

    /** Baris yang isinya masih boleh disunting oleh penginput. */
    public function bolehDisunting(): bool
    {
        return in_array($this->status, [self::DRAF, self::DITOLAK], true);
    }
}
