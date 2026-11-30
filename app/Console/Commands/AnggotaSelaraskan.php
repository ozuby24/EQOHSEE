<?php

namespace App\Console\Commands;

use App\Support\Anggota\{Hak, PeranWorkspace};
use Illuminate\Console\Command;

/**
 * Selaraskan peran pemilik workspace Cloud dengan modul audit paketnya
 * (PASANG Update 31). Dijalankan deploy.sh sesudah migrasi, dan setiap
 * hari oleh anggota:siklus — workspace yang dibuat sebelum update ini
 * ikut diperbaiki tanpa menunggu siapa pun membuka halamannya.
 */
class AnggotaSelaraskan extends Command
{
    protected $signature = 'anggota:selaraskan';

    protected $description = 'Jadikan pemilik workspace Cloud auditor/pengawas sesuai modul audit paketnya';

    public function handle(): int
    {
        if (! Hak::cloud()) {
            $this->line('Mode dedicated — peran diatur admin di Kelola Pengguna.');

            return self::SUCCESS;
        }

        $n = PeranWorkspace::selaraskanSemua();
        $this->info("Peran pemilik workspace diselaraskan: {$n} akun diperbarui.");

        return self::SUCCESS;
    }
}
