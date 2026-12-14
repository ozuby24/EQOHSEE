<?php

namespace App\Console\Commands\Backup;

use App\Models\Backup\{Jadwal, Jalan};
use App\Support\Backup\{Penyusun, Setelan};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Dipanggil penjadwal tiap menit (routes/console.php).
 *
 * Backup tidak dititipkan ke antrian (queue:work): cukup cron
 * `schedule:run` yang sudah dipakai fitur lain. Tombol "Backup sekarang"
 * hanya membuat baris berstatus `antri`, lalu perintah ini yang
 * menjalankannya pada menit berikutnya. Dengan begitu backup tetap
 * berjalan walau worker antrian tidak aktif di server.
 */
class JadwalBackup extends Command
{
    protected $signature = 'backup:jadwal';

    protected $description = 'Jalankan backup yang diantrekan atau yang jadwalnya jatuh tempo';

    public function handle(): int
    {
        if (! Schema::hasTable('backup_jalan')) return self::SUCCESS;

        // Jalan antri yang tertinggal terlalu lama (server mati di tengah jalan) ditutup.
        Jalan::query()->where('status', 'berjalan')
            ->where('updated_at', '<', now()->subSeconds((int) config('backup.batas_detik', 7200) + 600))
            ->update(['status' => 'gagal', 'galat' => 'Proses terhenti sebelum selesai (server mati atau batas waktu).', 'selesai_pada' => now()]);

        $antri = Jalan::query()->where('status', 'antri')->orderBy('id')->first();
        if ($antri) {
            (new Penyusun())->jalankan($antri);

            return self::SUCCESS;
        }

        if (! Setelan::siap()) return self::SUCCESS;

        foreach (Jadwal::query()->where('aktif', true)->orderBy('id')->get() as $j) {
            if (! $j->jatuhTempo()) continue;

            $j->update(['terakhir_pada' => now()]);
            $this->line("Jadwal '{$j->nama}' jatuh tempo.");
            (new Penyusun())->jalankan(Penyusun::buatJalan($j->profil, 'jadwal'));

            break; // satu backup per menit; jadwal lain disusul menit berikutnya
        }

        return self::SUCCESS;
    }
}
