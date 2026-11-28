<?php

namespace App\Console\Commands;

use App\Support\Anggota\{Hak, Siklus};
use Illuminate\Console\Command;

/**
 * Peralihan harian langganan Cloud (FSD §6.2): tagihan perpanjangan
 * H-14, tenggang, terbatas, berhenti, dan uji coba yang habis.
 * Dijadwalkan 00:10 WIB; aman diulang dan menyusul hari terlewat.
 */
class AnggotaSiklus extends Command
{
    protected $signature = 'anggota:siklus';

    protected $description = 'Jalankan siklus harian langganan Cloud (tagihan perpanjangan, tenggang, terbatas, berhenti)';

    public function handle(): int
    {
        if (! Hak::cloud()) {
            $this->line('Mode dedicated — tidak ada langganan Cloud yang diproses.');

            return self::SUCCESS;
        }

        $n = Siklus::jalankan();

        $this->info(sprintf(
            'Siklus langganan: %d tagihan perpanjangan, %d masuk tenggang, %d masuk terbatas, %d berhenti, %d uji coba habis.',
            $n['tagihan'], $n['tenggang'], $n['terbatas'], $n['berhenti'], $n['uji_coba_habis'],
        ));

        return self::SUCCESS;
    }
}
