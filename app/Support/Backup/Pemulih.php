<?php

namespace App\Support\Backup;

use App\Models\ActivityLog;
use App\Models\Pengaturan;
use Illuminate\Support\Facades\{Artisan, File, Process};
use PDO;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Verifikasi dan pemulihan arsip backup.
 *
 * Verifikasi tidak menyentuh data yang berjalan: setiap berkas di arsip
 * dibaca ulang dan dicocokkan dengan SHA-256 di manifest, dump basis data
 * diperiksa kelengkapannya, dan untuk SQLite jumlah baris tabel utama
 * dihitung dari salinan sementara.
 *
 * Pemulihan hanya lewat artisan di server (`backup:pulihkan`), tidak dari
 * peramban: memulihkan dari aplikasi yang sedang berjalan berisiko
 * menimpa dirinya sendiri di tengah jalan.
 */
final class Pemulih
{
    /** @return array{lulus:bool, pesan:string, rincian:list<string>, manifest:array<string,mixed>|null} */
    public static function verifikasi(string $arsip, string $sandi): array
    {
        $rincian = [];
        $zip = self::buka($arsip, $sandi);
        $manifest = self::manifest($zip);

        $salah = 0;
        foreach ($manifest['berkas'] ?? [] as $b) {
            $h = self::hashEntri($zip, $b['n']);
            if ($h !== $b['h']) {
                $salah++;
                if ($salah <= 10) $rincian[] = "Checksum tidak cocok: {$b['n']}";
            }
        }
        $jumlah = count($manifest['berkas'] ?? []);
        $rincian[] = "{$jumlah} berkas dibaca ulang, {$salah} tidak cocok.";

        $db = self::namaDb($manifest);
        if ($db) {
            $rincian = array_merge($rincian, self::periksaDb($zip, $db, $manifest));
        }

        if (! empty($manifest['env'])) {
            $env = $zip->getFromName(Pengarsip::NAMA_ENV);
            $ok = $env !== false && Pengarsip::bukaEnv($env, $sandi) !== null;
            if (! $ok) $salah++;
            $rincian[] = $ok ? '.env terenkripsi dapat dibuka.' : '.env terenkripsi TIDAK dapat dibuka.';
        }

        $zip->close();

        $gagalDb = array_filter($rincian, fn ($r) => str_starts_with($r, 'GAGAL')) !== [];
        $lulus = $salah === 0 && ! $gagalDb;

        return [
            'lulus'    => $lulus,
            'pesan'    => $lulus ? 'Arsip utuh dan dapat dipulihkan.' : 'Arsip bermasalah; lihat rincian.',
            'rincian'  => $rincian,
            'manifest' => array_diff_key($manifest, ['berkas' => 1]),
        ];
    }

    public static function catatVerifikasi(string $kode, array $hasil): void
    {
        Pengaturan::simpan(['backup.verifikasi_terakhir' => json_encode([
            'waktu' => now()->toIso8601String(), 'kode' => $kode,
            'lulus' => $hasil['lulus'], 'pesan' => $hasil['pesan'],
            'rincian' => array_slice($hasil['rincian'], 0, 20),
        ])]);
        ActivityLog::write('backup.verifikasi', "{$kode}: ".($hasil['lulus'] ? 'lulus' : 'GAGAL'), 'backup');
    }

    /**
     * Pulihkan arsip ke server ini.
     *
     * @param  list<string>  $bagian  db | berkas | env
     * @param  callable(string):void  $tulis
     */
    public static function pulihkan(string $arsip, string $sandi, array $bagian, callable $tulis): void
    {
        $zip = self::buka($arsip, $sandi);
        $manifest = self::manifest($zip);
        $cap = now()->format('Ymd-His');

        if (in_array('db', $bagian, true) && ($db = self::namaDb($manifest))) {
            $tulis('Memulihkan basis data dari '.$db.' …');
            self::pulihkanDb($zip, $db, (string) ($manifest['driver'] ?? ''));
        }

        if (in_array('berkas', $bagian, true)) {
            foreach (['storage/private' => config('backup.sumber_berkas.private'), 'storage/public' => config('backup.sumber_berkas.public')] as $awalan => $akar) {
                $n = self::pulihkanFolder($zip, $manifest, $awalan, (string) $akar, storage_path('backup-karantina/'.$cap.'/'.basename((string) $akar)));
                $tulis("{$awalan}: {$n['tulis']} berkas ditulis, {$n['karantina']} berkas lama dipindah ke storage/backup-karantina/{$cap}.");
            }
        }

        if (in_array('env', $bagian, true) && ! empty($manifest['env'])) {
            $isi = Pengarsip::bukaEnv((string) $zip->getFromName(Pengarsip::NAMA_ENV), $sandi);
            if ($isi === null) throw new RuntimeException('.env di arsip tidak dapat dibuka.');
            file_put_contents(base_path('.env.dipulihkan'), $isi);
            @chmod(base_path('.env.dipulihkan'), 0600);
            $tulis('.env ditulis ke .env.dipulihkan (izin 0600). Bandingkan manual sebelum dipakai; APP_KEY harus sama agar data terenkripsi terbaca.');
        }

        $zip->close();
        ActivityLog::write('backup.pulih', basename($arsip).' · '.implode(',', $bagian), 'backup');
    }

    /* ───────── bantu ───────── */

    public static function buka(string $arsip, string $sandi): ZipArchive
    {
        if (! is_file($arsip)) throw new RuntimeException("Arsip {$arsip} tidak ditemukan.");

        $zip = new ZipArchive();
        if ($zip->open($arsip, ZipArchive::CHECKCONS) !== true) throw new RuntimeException('Arsip rusak atau bukan ZIP.');
        $zip->setPassword($sandi);

        return $zip;
    }

    /** @return array<string,mixed> */
    public static function manifest(ZipArchive $zip): array
    {
        $isi = $zip->getFromName('manifest.json');
        $m = $isi === false ? null : json_decode($isi, true);
        if (! is_array($m)) throw new RuntimeException('Manifest tidak dapat dibaca: sandi arsip salah atau arsip bukan buatan EQOHSEE.');

        return $m;
    }

    private static function namaDb(array $manifest): ?string
    {
        foreach ($manifest['berkas'] ?? [] as $b) {
            if (str_starts_with($b['n'], 'db/')) return $b['n'];
        }

        return null;
    }

    private static function hashEntri(ZipArchive $zip, string $nama): ?string
    {
        $s = $zip->getStream($nama);
        if (! $s) return null;

        $ctx = hash_init('sha256');
        while (! feof($s)) {
            $potong = fread($s, 1048576);
            if ($potong === false) { fclose($s); return null; }
            hash_update($ctx, $potong);
        }
        fclose($s);

        return hash_final($ctx);
    }

    /** @return list<string> */
    private static function periksaDb(ZipArchive $zip, string $nama, array $manifest): array
    {
        $r = [];
        $driver = (string) ($manifest['driver'] ?? '');
        $tmp = self::ekstrakSementara($zip, $nama);

        try {
            if ($driver === 'sqlite') {
                $pdo = new PDO('sqlite:'.$tmp);
                foreach (($manifest['baris'] ?? []) as $tabel => $harap) {
                    try {
                        $ada = (int) $pdo->query('SELECT COUNT(*) FROM "'.str_replace('"', '', $tabel).'"')->fetchColumn();
                    } catch (Throwable) {
                        $r[] = "GAGAL: tabel {$tabel} tidak ada di salinan.";
                        continue;
                    }
                    $r[] = $ada === (int) $harap ? "{$tabel}: {$ada} baris, cocok." : "{$tabel}: {$ada} baris (manifest {$harap}); selisih kecil wajar bila ada tulisan saat backup.";
                }
                $pdo = null;
            } elseif ($driver === 'mysql') {
                $ekor = self::ekor($tmp, 4096);
                $r[] = str_contains($ekor, 'Dump completed') ? 'Dump MySQL lengkap (penanda "Dump completed" ada).' : 'GAGAL: dump MySQL terpotong, penanda akhir tidak ada.';
            } elseif ($driver === 'pgsql') {
                $kepala = (string) file_get_contents($tmp, false, null, 0, 5);
                $r[] = $kepala === 'PGDMP' ? 'Dump PostgreSQL berformat custom dan terbaca.' : 'GAGAL: dump PostgreSQL tidak dikenali.';
            }
        } finally {
            @unlink($tmp);
        }

        return $r;
    }

    private static function ekstrakSementara(ZipArchive $zip, string $nama): string
    {
        $folder = rtrim((string) config('backup.folder'), '/').'/.uji';
        File::ensureDirectoryExists($folder, 0700);
        $tujuan = $folder.'/'.bin2hex(random_bytes(6)).'-'.basename($nama);

        $masuk = $zip->getStream($nama);
        if (! $masuk) throw new RuntimeException("Entri {$nama} tidak dapat dibaca.");
        $keluar = fopen($tujuan, 'wb');
        stream_copy_to_stream($masuk, $keluar);
        fclose($masuk);
        fclose($keluar);

        return $tujuan;
    }

    private static function ekor(string $berkas, int $n): string
    {
        $h = fopen($berkas, 'rb');
        $ukuran = filesize($berkas);
        fseek($h, max(0, $ukuran - $n));
        $isi = (string) stream_get_contents($h);
        fclose($h);

        return $isi;
    }

    private static function pulihkanDb(ZipArchive $zip, string $nama, string $driver): void
    {
        $koneksi = config('database.default');
        $c = config("database.connections.{$koneksi}");
        $tmp = self::ekstrakSementara($zip, $nama);

        try {
            if ($driver === 'sqlite' && ($c['driver'] ?? '') === 'sqlite') {
                $tujuan = (string) $c['database'];
                if ($tujuan === ':memory:') throw new RuntimeException('Basis data :memory: tidak dapat dipulihkan.');
                copy($tmp, $tujuan);
            } elseif ($driver === 'mysql' && in_array($c['driver'] ?? '', ['mysql', 'mariadb'], true)) {
                $masuk = fopen($tmp, 'rb');
                $h = Process::timeout((int) config('backup.batas_detik', 7200))
                    ->env(['MYSQL_PWD' => (string) ($c['password'] ?? '')])
                    ->input($masuk)
                    ->run([config('backup.mysql', 'mysql'), '-h', (string) ($c['host'] ?? '127.0.0.1'), '-P', (string) ($c['port'] ?? '3306'), '-u', (string) ($c['username'] ?? ''), (string) $c['database']]);
                if (is_resource($masuk)) fclose($masuk);
                if (! $h->successful()) throw new RuntimeException('mysql gagal: '.mb_substr($h->errorOutput(), 0, 500));
            } elseif ($driver === 'pgsql' && ($c['driver'] ?? '') === 'pgsql') {
                $h = Process::timeout((int) config('backup.batas_detik', 7200))
                    ->env(['PGPASSWORD' => (string) ($c['password'] ?? '')])
                    ->run([config('backup.pg_restore', 'pg_restore'), '--clean', '--if-exists', '--no-owner', '-h', (string) ($c['host'] ?? '127.0.0.1'), '-p', (string) ($c['port'] ?? '5432'), '-U', (string) ($c['username'] ?? ''), '-d', (string) $c['database'], $tmp]);
                if (! $h->successful()) throw new RuntimeException('pg_restore gagal: '.mb_substr($h->errorOutput(), 0, 500));
            } else {
                throw new RuntimeException("Arsip berisi dump {$driver}, sedangkan server ini memakai ".($c['driver'] ?? '?').'. Pulihkan manual.');
            }
        } finally {
            @unlink($tmp);
        }
    }

    /** @return array{tulis:int, karantina:int} */
    private static function pulihkanFolder(ZipArchive $zip, array $manifest, string $awalan, string $akar, string $karantina): array
    {
        $diArsip = [];
        foreach ($manifest['berkas'] ?? [] as $b) {
            if (str_starts_with($b['n'], $awalan.'/')) $diArsip[substr($b['n'], strlen($awalan) + 1)] = $b['n'];
        }

        // Berkas yang ada di server tetapi tidak di arsip dipindah, bukan dihapus.
        $pindah = 0;
        foreach (Pengarsip::isiFolder($akar) as $relatif => $jalur) {
            if (isset($diArsip[$relatif])) continue;
            File::ensureDirectoryExists(dirname($karantina.'/'.$relatif));
            File::move($jalur, $karantina.'/'.$relatif);
            $pindah++;
        }

        $tulis = 0;
        foreach ($diArsip as $relatif => $nama) {
            if (str_contains($relatif, '..')) continue; // jalur aneh di arsip: tolak
            $tujuan = $akar.'/'.$relatif;
            File::ensureDirectoryExists(dirname($tujuan));
            $masuk = $zip->getStream($nama);
            if (! $masuk) continue;
            $keluar = fopen($tujuan, 'wb');
            stream_copy_to_stream($masuk, $keluar);
            fclose($masuk);
            fclose($keluar);
            $tulis++;
        }

        return ['tulis' => $tulis, 'karantina' => $pindah];
    }
}
