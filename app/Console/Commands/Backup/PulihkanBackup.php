<?php

namespace App\Console\Commands\Backup;

use App\Support\Backup\{Pemulih, Penyusun, Setelan};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Pulihkan arsip backup ke server ini.
 *
 * Tanpa --ya perintah ini hanya memverifikasi arsip dan menyebutkan apa
 * yang akan dilakukan. Dengan --ya: backup basis data saat ini dibuat
 * dulu, mode pemeliharaan dinyalakan, bagian yang dipilih dipulihkan,
 * migrasi dijalankan, lalu situs dinyalakan lagi. Bila gagal di tengah,
 * situs SENGAJA dibiarkan dalam mode pemeliharaan.
 */
class PulihkanBackup extends Command
{
    protected $signature = 'backup:pulihkan {arsip : Jalur arsip ZIP} {--bagian=db,berkas : db, berkas, env (pisahkan koma)} {--ya : Benar-benar memulihkan} {--tanpa-cadangan : Lewati backup basis data sebelum memulihkan}';

    protected $description = 'Pulihkan basis data dan berkas storage dari arsip backup';

    public function handle(): int
    {
        $arsip = (string) $this->argument('arsip');
        $bagian = array_values(array_intersect(['db', 'berkas', 'env'], array_map('trim', explode(',', (string) $this->option('bagian')))));
        if ($bagian === []) {
            $this->error('--bagian harus berisi db, berkas, dan/atau env.');

            return self::INVALID;
        }

        $sandi = Setelan::sandi();
        if (! $sandi || ! $this->confirm('Pakai sandi arsip yang tersimpan di server ini?', true)) {
            $sandi = (string) $this->secret('Sandi arsip');
        }

        $this->line('Memverifikasi arsip…');
        try {
            $cek = Pemulih::verifikasi($arsip, $sandi);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        foreach ($cek['rincian'] as $r) $this->line('  '.$r);
        if (! $cek['lulus']) {
            $this->error('Arsip tidak lolos verifikasi; pemulihan dibatalkan.');

            return self::FAILURE;
        }

        $m = $cek['manifest'] ?? [];
        $this->table(['Arsip', 'Profil', 'Dibuat', 'Commit'], [[basename($arsip), $m['profil'] ?? '-', $m['dibuat'] ?? '-', substr((string) ($m['commit'] ?? '-'), 0, 10)]]);
        if (($m['commit'] ?? null) && ($kini = Penyusun::commit()) && $kini !== $m['commit']) {
            $this->warn('Commit aplikasi saat ini berbeda dari saat backup dibuat. Migrasi akan dijalankan sesudah pemulihan.');
        }

        if (! $this->option('ya')) {
            $this->info('Uji kering selesai. Ulangi dengan --ya untuk memulihkan bagian: '.implode(', ', $bagian).'.');

            return self::SUCCESS;
        }

        if (! $this->confirm('Data di server ini akan ditimpa. Lanjutkan?', false)) return self::FAILURE;

        if (in_array('db', $bagian, true) && ! $this->option('tanpa-cadangan')) {
            $this->line('Mencadangkan basis data saat ini…');
            if (Setelan::siap()) {
                $pra = (new Penyusun())->jalankan(Penyusun::buatJalan('db', 'konsol'));
                if ($pra->status === 'gagal') {
                    $this->error('Cadangan sebelum pulih gagal: '.$pra->galat.' Pakai --tanpa-cadangan bila memang disengaja.');

                    return self::FAILURE;
                }
                $this->line("  tersimpan sebagai {$pra->kode}");
            } else {
                $this->warn('  sandi arsip belum diatur di server ini, cadangan sebelum pulih dilewati.');
            }
        }

        Artisan::call('down', ['--retry' => 60]);
        $this->line('Mode pemeliharaan menyala.');

        try {
            Pemulih::pulihkan($arsip, $sandi, $bagian, fn (string $p) => $this->line('  '.$p));
            Artisan::call('migrate', ['--force' => true]);
            $this->line('  migrasi: '.trim(Artisan::output()));
            Artisan::call('optimize:clear');
        } catch (Throwable $e) {
            $this->error('Pemulihan gagal: '.$e->getMessage());
            $this->warn('Situs tetap dalam mode pemeliharaan. Periksa, lalu jalankan php artisan up.');

            return self::FAILURE;
        }

        Artisan::call('up');
        $this->info('Pemulihan selesai dan situs menyala kembali.');

        return self::SUCCESS;
    }
}
