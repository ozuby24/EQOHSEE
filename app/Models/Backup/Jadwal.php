<?php

namespace App\Models\Backup;

use App\Support\Waktu;
use Cron\CronExpression;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Jadwal extends Model
{
    protected $table = 'backup_jadwal';

    protected $guarded = ['id'];

    protected $casts = ['aktif' => 'boolean', 'terakhir_pada' => 'datetime'];

    public static function ekspresiSah(string $ekspresi): bool
    {
        return CronExpression::isValidExpression(trim($ekspresi));
    }

    /**
     * Jatuh tempo sekarang? Dihitung dari waktu jalan TERAKHIR yang
     * semestinya (getPreviousRunDate), bukan dari menit ini saja: bila
     * penjadwal sedang sibuk menjalankan backup lain tepat pada menitnya,
     * jadwal itu tetap disusul pada menit berikutnya, selama belum lewat
     * dua jam.
     */
    public function jatuhTempo(?Carbon $kini = null): bool
    {
        if (! $this->aktif || ! self::ekspresiSah($this->ekspresi_cron)) return false;

        $zona = Waktu::zona();
        $kini = ($kini ?? now())->copy()->setTimezone($zona);
        $semestinya = Carbon::instance((new CronExpression($this->ekspresi_cron))
            ->getPreviousRunDate($kini->toDateTimeString(), 0, true, $zona));

        if ($semestinya->lt($kini->copy()->subHours(2))) return false;
        if ($this->terakhir_pada && $this->terakhir_pada->gte($semestinya)) return false;
        if (! $this->terakhir_pada && $this->created_at && $this->created_at->gt($semestinya)) return false;

        return true;
    }

    public function berikutnya(): ?Carbon
    {
        if (! $this->aktif || ! self::ekspresiSah($this->ekspresi_cron)) return null;

        $t = (new CronExpression($this->ekspresi_cron))->getNextRunDate(now(Waktu::zona()), 0, false, Waktu::zona());

        return Carbon::instance($t);
    }
}
