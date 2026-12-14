<?php

namespace App\Console\Commands\Backup;

use App\Models\Backup\Tujuan;
use App\Support\Backup\Retensi;
use Illuminate\Console\Command;

class RetensiBackup extends Command
{
    protected $signature = 'backup:retensi {--kering : Sebutkan jumlah yang akan dihapus tanpa menghapus}';

    protected $description = 'Hapus arsip backup lama sesuai aturan retensi tiap tujuan';

    public function handle(): int
    {
        foreach (Tujuan::query()->where('aktif', true)->get() as $t) {
            $n = Retensi::terapkan($t, (bool) $this->option('kering'));
            $this->line("{$t->nama}: {$n} arsip ".($this->option('kering') ? 'akan dihapus' : 'dihapus'));
        }

        return self::SUCCESS;
    }
}
