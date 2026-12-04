<?php

namespace App\Models\Statistik;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Investigasi\{Insiden, InsidenOrang};
use App\Models\Scopes\MilikPerusahaan;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Buku besar hari hilang seorang korban: kapan mulai tidak bekerja,
 * kapan kembali bertugas, dan pembebanan cacat tetap atau kematian.
 * Hari hilangnya dibagi per bulan kalender (carry-over) oleh mesin
 * statistik, bukan disimpan sebagai satu angka.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Korban extends Model
{
    use BerpemilikPerusahaan;

    protected $table = 'stat_korban';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'mulai_hilang' => 'date:Y-m-d', 'kembali_bertugas' => 'date:Y-m-d', 'beban_cacat' => 'array',
            'meninggal' => 'boolean', 'cacat_tetap' => 'boolean', 'patah_tulang_kritis' => 'boolean',
            'pendarahan_dalam' => 'boolean', 'luka_berat' => 'boolean', 'sendi_lepas' => 'boolean',
        ];
    }

    public function insiden() { return $this->belongsTo(Insiden::class, 'insiden_id'); }
    public function orang() { return $this->belongsTo(InsidenOrang::class, 'orang_id'); }
}
