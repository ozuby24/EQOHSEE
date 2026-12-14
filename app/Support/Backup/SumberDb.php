<?php

namespace App\Support\Backup;

use Illuminate\Support\Facades\{DB, Process};
use RuntimeException;

/**
 * Dump basis data ke satu berkas.
 *
 * Logikanya dipindah dari deploy/deploy.sh: MySQL/MariaDB lewat
 * `mysqldump --single-transaction` (tidak mengunci tabel), PostgreSQL
 * lewat `pg_dump -Fc`, SQLite lewat `VACUUM INTO` (salinan yang
 * konsisten walau aplikasi sedang menulis). Sandi dikirim lewat variabel
 * lingkungan, bukan argumen: argumen terbaca siapa pun lewat `ps aux`.
 */
final class SumberDb
{
    /** @return array{berkas:string, nama:string, driver:string, ukuran:int} */
    public static function dump(string $folder): array
    {
        $koneksi = config('database.default');
        $c = config("database.connections.{$koneksi}");
        $driver = $c['driver'] ?? 'sqlite';

        return match ($driver) {
            'sqlite'           => self::sqlite($folder, $c),
            'mysql', 'mariadb' => self::mysql($folder, $c),
            'pgsql'            => self::pgsql($folder, $c),
            default            => throw new RuntimeException("Driver basis data '{$driver}' belum didukung modul backup."),
        };
    }

    private static function sqlite(string $folder, array $c): array
    {
        $berkas = $folder.'/eqohsee.sqlite';
        @unlink($berkas);

        if (DB::transactionLevel() === 0) {
            // Salinan yang konsisten walau aplikasi sedang menulis.
            DB::statement('VACUUM INTO ?', [$berkas]);
        } else {
            // VACUUM tidak boleh di dalam transaksi; salin berkasnya langsung.
            $sumber = (string) ($c['database'] ?? '');
            if ($sumber === '' || $sumber === ':memory:' || ! is_file($sumber)) {
                throw new RuntimeException('Basis data SQLite sedang dalam transaksi dan tidak berbentuk berkas; dump tidak dapat dibuat.');
            }
            copy($sumber, $berkas);
        }

        if (! is_file($berkas)) throw new RuntimeException('Salinan SQLite tidak terbentuk.');

        return ['berkas' => $berkas, 'nama' => 'db/eqohsee.sqlite', 'driver' => 'sqlite', 'ukuran' => (int) filesize($berkas)];
    }

    private static function mysql(string $folder, array $c): array
    {
        $berkas = $folder.'/eqohsee.sql';

        $hasil = Process::timeout((int) config('backup.batas_detik', 7200))
            ->env(['MYSQL_PWD' => (string) ($c['password'] ?? '')])
            ->run([
                config('backup.mysqldump', 'mysqldump'),
                '--single-transaction', '--quick', '--routines', '--triggers', '--events',
                '--default-character-set=utf8mb4',
                '-h', (string) ($c['host'] ?? '127.0.0.1'),
                '-P', (string) ($c['port'] ?? '3306'),
                '-u', (string) ($c['username'] ?? ''),
                '--result-file='.$berkas,
                (string) $c['database'],
            ]);

        if (! $hasil->successful() || ! is_file($berkas) || filesize($berkas) === 0) {
            @unlink($berkas);
            throw new RuntimeException('mysqldump gagal: '.self::pendek($hasil->errorOutput()));
        }

        return ['berkas' => $berkas, 'nama' => 'db/eqohsee.sql', 'driver' => 'mysql', 'ukuran' => (int) filesize($berkas)];
    }

    private static function pgsql(string $folder, array $c): array
    {
        $berkas = $folder.'/eqohsee.dump';

        $hasil = Process::timeout((int) config('backup.batas_detik', 7200))
            ->env(['PGPASSWORD' => (string) ($c['password'] ?? '')])
            ->run([
                config('backup.pg_dump', 'pg_dump'), '-Fc',
                '-h', (string) ($c['host'] ?? '127.0.0.1'),
                '-p', (string) ($c['port'] ?? '5432'),
                '-U', (string) ($c['username'] ?? ''),
                '-f', $berkas,
                (string) $c['database'],
            ]);

        if (! $hasil->successful() || ! is_file($berkas) || filesize($berkas) === 0) {
            @unlink($berkas);
            throw new RuntimeException('pg_dump gagal: '.self::pendek($hasil->errorOutput()));
        }

        return ['berkas' => $berkas, 'nama' => 'db/eqohsee.dump', 'driver' => 'pgsql', 'ukuran' => (int) filesize($berkas)];
    }

    /** Jumlah baris tabel utama, dicatat di manifest untuk uji pulih. @return array<string,int> */
    public static function hitungBaris(): array
    {
        $hasil = [];
        foreach (['users', 'companies', 'hazard_reports', 'documents', 'activity_log'] as $tabel) {
            try {
                $hasil[$tabel] = (int) DB::table($tabel)->count();
            } catch (\Throwable) {
                // Tabel tidak ada di pemasangan ini: dilewati.
            }
        }

        return $hasil;
    }

    private static function pendek(string $s): string
    {
        // Pesan galat tanpa sandi: kata sandi tidak pernah ada di argumen,
        // tetapi baris galat tetap dipotong supaya log tidak membengkak.
        return mb_substr(trim($s), 0, 500) ?: 'tanpa pesan';
    }
}
