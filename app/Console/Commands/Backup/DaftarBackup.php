<?php

namespace App\Console\Commands\Backup;

use App\Models\Backup\Jalan;
use App\Support\Backup\{Format, Pemantau};
use Illuminate\Console\Command;

class DaftarBackup extends Command
{
    protected $signature = 'backup:daftar {--jumlah=20}';

    protected $description = 'Tampilkan riwayat backup dan di mana salinannya berada';

    public function handle(): int
    {
        $baris = Jalan::query()->with('salinan.tujuan')->latest('id')->limit((int) $this->option('jumlah'))->get()
            ->map(fn (Jalan $j) => [
                $j->kode, $j->profil, $j->status, Pemantau::jam($j->created_at), Format::ukuran($j->ukuran_byte) ?? '-',
                $j->salinan->where('status', 'sukses')->map(fn ($s) => $s->tujuan?->nama)->implode(', ') ?: '-',
                $j->adaLokal() ? $j->jalur_lokal : '-',
            ]);

        $this->table(['Kode', 'Profil', 'Status', 'Waktu', 'Ukuran', 'Salinan', 'Berkas lokal'], $baris->all());

        return self::SUCCESS;
    }
}
