<?php

namespace App\Console\Commands\Backup;

use App\Models\Backup\Jalan;
use App\Support\Backup\{Format, Penyusun, Setelan};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Jalankan satu backup sekarang, dari SSH atau dari deploy.sh.
 *
 *   php artisan backup:jalankan                  backup penuh
 *   php artisan backup:jalankan --profil=db      basis data saja
 *   php artisan backup:jalankan --pemicu=deploy  dicatat sebagai cadangan deploy
 */
class JalankanBackup extends Command
{
    protected $signature = 'backup:jalankan {--profil=penuh : penuh, db, atau berkas} {--pemicu=konsol : konsol atau deploy}';

    protected $description = 'Jalankan satu backup sekarang (ZIP AES-256) dan salin ke tujuan aktif';

    public function handle(): int
    {
        if (! Schema::hasTable('backup_jalan')) {
            $this->warn('Tabel backup belum ada; jalankan php artisan migrate dulu.');

            return self::SUCCESS;
        }

        if (! Setelan::siap()) {
            $this->warn('Sandi arsip belum diatur di Administrasi > Backup Data > Pengaturan. Backup dilewati.');

            return self::SUCCESS;
        }

        $profil = (string) $this->option('profil');
        if (! array_key_exists($profil, Jalan::PROFIL)) {
            $this->error('Profil harus penuh, db, atau berkas.');

            return self::INVALID;
        }

        $pemicu = in_array($this->option('pemicu'), ['konsol', 'deploy'], true) ? (string) $this->option('pemicu') : 'konsol';
        $jalan = Penyusun::buatJalan($profil, $pemicu);
        $this->line("Backup {$jalan->kode} ({$profil}) dimulai…");

        $jalan = (new Penyusun())->jalankan($jalan);

        $this->line("Status: {$jalan->status}".($jalan->ukuran_byte ? ' · '.Format::ukuran($jalan->ukuran_byte) : '').' · '.Format::durasi($jalan->durasi_detik));
        foreach ($jalan->salinan()->with('tujuan')->get() as $s) {
            $this->line("  {$s->tujuan?->nama}: {$s->status}".($s->galat ? " ({$s->galat})" : ''));
        }
        if ($jalan->galat) $this->error($jalan->galat);

        return $jalan->status === 'gagal' ? self::FAILURE : self::SUCCESS;
    }
}
