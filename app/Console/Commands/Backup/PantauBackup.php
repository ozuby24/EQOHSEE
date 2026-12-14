<?php

namespace App\Console\Commands\Backup;

use App\Support\Backup\Pemantau;
use Illuminate\Console\Command;

class PantauBackup extends Command
{
    protected $signature = 'backup:pantau';

    protected $description = 'Periksa umur backup, ruang disk, kuota, dan izin tujuan; kirim peringatan bila perlu';

    public function handle(): int
    {
        $dikirim = Pemantau::periksa();
        $this->line($dikirim === [] ? 'Tidak ada peringatan.' : 'Peringatan dikirim: '.implode(', ', $dikirim));

        return self::SUCCESS;
    }
}
