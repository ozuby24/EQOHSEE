<?php

namespace App\Console\Commands\Backup;

use App\Models\Backup\Jalan;
use App\Support\Backup\{Pemulih, Setelan};
use Illuminate\Console\Command;

/**
 * Uji pulih tanpa menyentuh data yang berjalan. Bawaannya memeriksa
 * arsip penuh terbaru yang masih ada di disk lokal; dijadwalkan tiap
 * tanggal 1 pukul 03:00.
 */
class VerifikasiBackup extends Command
{
    protected $signature = 'backup:verifikasi {arsip? : Jalur arsip ZIP; kosong = arsip penuh lokal terbaru} {--tanya-sandi : Ketik sandi arsip alih-alih memakai yang tersimpan}';

    protected $description = 'Uji pulih: baca ulang seluruh isi arsip dan cocokkan dengan manifest';

    public function handle(): int
    {
        $arsip = $this->argument('arsip');
        $kode = $arsip ? basename((string) $arsip) : null;

        if (! $arsip) {
            $jalan = Jalan::query()->where('profil', 'penuh')->whereIn('status', ['sukses', 'sebagian'])
                ->whereNotNull('jalur_lokal')->latest('id')->get()->first(fn (Jalan $j) => $j->adaLokal());
            if (! $jalan) {
                $this->warn('Tidak ada arsip penuh lokal untuk diverifikasi.');

                return self::SUCCESS;
            }
            $arsip = $jalan->jalur_lokal;
            $kode = $jalan->kode;
        }

        $sandi = $this->option('tanya-sandi') ? (string) $this->secret('Sandi arsip') : Setelan::sandi();
        if (! $sandi) {
            $this->error('Sandi arsip belum diatur. Pakai --tanya-sandi.');

            return self::FAILURE;
        }

        try {
            $hasil = Pemulih::verifikasi((string) $arsip, $sandi);
        } catch (\Throwable $e) {
            $hasil = ['lulus' => false, 'pesan' => $e->getMessage(), 'rincian' => [$e->getMessage()], 'manifest' => null];
        }

        Pemulih::catatVerifikasi((string) $kode, $hasil);

        foreach ($hasil['rincian'] as $r) $this->line('  '.$r);
        $hasil['lulus'] ? $this->info($hasil['pesan']) : $this->error($hasil['pesan']);

        if (! $hasil['lulus']) {
            \App\Support\Backup\Pemberitahu::kirim('[EQOHSEE] Uji pulih backup GAGAL', $hasil['pesan']."\n\n".implode("\n", $hasil['rincian']));
        }

        return $hasil['lulus'] ? self::SUCCESS : self::FAILURE;
    }
}
