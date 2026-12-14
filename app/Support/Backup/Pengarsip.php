<?php

namespace App\Support\Backup;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Menyusun satu arsip ZIP terenkripsi AES-256 dari dump basis data,
 * folder storage, dan (opsional) .env.
 *
 * Isi arsip:
 *   manifest.json             versi aplikasi, daftar berkas + SHA-256
 *   db/eqohsee.sql|.dump|.sqlite
 *   storage/private/...       salinan storage/app/private
 *   storage/public/...        salinan storage/app/public
 *   config/env.terenkripsi    .env, dienkripsi lagi dengan sandi arsip
 *   PULIHKAN.txt              langkah singkat (satu-satunya entri tanpa sandi)
 *
 * AES pada ZIP mengenkripsi ISI berkas; NAMA berkas di dalamnya tetap
 * terbaca tanpa sandi. Karena itu .env tidak pernah ditaruh dengan
 * namanya sendiri dan isinya dienkripsi dua lapis.
 */
final class Pengarsip
{
    /** Berkas yang sudah terkompres: disimpan apa adanya supaya CPU tidak terbuang. */
    private const TANPA_KOMPRESI = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'mp4', 'mov', 'zip', 'gz', 'docx', 'xlsx', 'pptx', 'apk', 'woff2', 'mp3', 'heic'];

    public const NAMA_ENV = 'config/env.terenkripsi';

    public function __construct(private readonly string $sandi) {}

    /**
     * @param  array{berkas:string,nama:string}|null  $db
     * @param  array<string,string>  $folder  nama di arsip => jalur di disk
     * @param  array<string,mixed>  $meta
     * @param  callable(int,int):void|null  $kemajuan  (selesai, total)
     * @return array{ukuran:int, sha256:string, jumlah:int, ukuran_sumber:int, manifest:array<string,mixed>}
     */
    public function buat(string $jalurZip, ?array $db, array $folder, ?string $envIsi, array $meta, ?callable $kemajuan = null): array
    {
        if (! defined('ZipArchive::EM_AES_256')) {
            throw new RuntimeException('Ekstensi zip PHP di server ini tidak mendukung AES-256 (libzip terlalu lama).');
        }

        $daftar = [];
        if ($db) $daftar[] = ['sumber' => $db['berkas'], 'nama' => $db['nama']];
        foreach ($folder as $awalan => $akar) {
            foreach (self::isiFolder($akar) as $relatif => $jalur) {
                $daftar[] = ['sumber' => $jalur, 'nama' => $awalan.'/'.$relatif];
            }
        }

        $zip = new ZipArchive();
        if ($zip->open($jalurZip, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Arsip tidak dapat dibuat di '.$jalurZip);
        }

        $manifestBerkas = [];
        $ukuranSumber = 0;
        $total = count($daftar);

        foreach ($daftar as $i => $b) {
            $ukuran = (int) @filesize($b['sumber']);
            $hash = hash_file('sha256', $b['sumber']);
            if ($hash === false) continue; // berkas hilang di tengah jalan: dilewati, tidak menggagalkan arsip

            $this->tambah($zip, $b['sumber'], $b['nama']);
            $manifestBerkas[] = ['n' => $b['nama'], 'b' => $ukuran, 'h' => $hash];
            $ukuranSumber += $ukuran;

            if ($kemajuan && ($i % 200 === 0 || $i === $total - 1)) $kemajuan($i + 1, $total);
        }

        if ($envIsi !== null) {
            $zip->addFromString(self::NAMA_ENV, self::kunciEnv($envIsi, $this->sandi));
            $zip->setEncryptionName(self::NAMA_ENV, ZipArchive::EM_AES_256, $this->sandi);
        }

        $manifest = $meta + [
            'format'  => 1,
            'dibuat'  => now()->toIso8601String(),
            'jumlah'  => count($manifestBerkas),
            'ukuran_sumber' => $ukuranSumber,
            'env'     => $envIsi !== null,
            'berkas'  => $manifestBerkas,
        ];

        $zip->addFromString('manifest.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $zip->setEncryptionName('manifest.json', ZipArchive::EM_AES_256, $this->sandi);
        $zip->addFromString('PULIHKAN.txt', self::petunjuk());

        if ($zip->close() !== true) {
            throw new RuntimeException('Arsip gagal ditutup: '.$zip->getStatusString());
        }

        // Buka ulang: arsip harus konsisten DAN sandinya harus benar-benar membuka isinya.
        $cek = new ZipArchive();
        if ($cek->open($jalurZip, ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('Arsip yang baru dibuat tidak lolos pemeriksaan konsistensi.');
        }
        $cek->setPassword($this->sandi);
        $harap = count($manifestBerkas) + 2 + ($envIsi !== null ? 1 : 0);
        $terbaca = $cek->getFromName('manifest.json');
        $jumlah = $cek->numFiles;
        $cek->close();

        if ($jumlah !== $harap || $terbaca === false || json_decode($terbaca, true) === null) {
            throw new RuntimeException("Verifikasi arsip gagal: {$jumlah} entri, diharapkan {$harap}.");
        }

        return [
            'ukuran'        => (int) filesize($jalurZip),
            'sha256'        => (string) hash_file('sha256', $jalurZip),
            'jumlah'        => count($manifestBerkas),
            'ukuran_sumber' => $ukuranSumber,
            'manifest'      => $manifest,
        ];
    }

    private function tambah(ZipArchive $zip, string $sumber, string $nama): void
    {
        if (! $zip->addFile($sumber, $nama)) {
            throw new RuntimeException('Gagal menambahkan '.$nama.' ke arsip.');
        }

        $ext = strtolower(pathinfo($nama, PATHINFO_EXTENSION));
        $zip->setCompressionName($nama, in_array($ext, self::TANPA_KOMPRESI, true) ? ZipArchive::CM_STORE : ZipArchive::CM_DEFLATE, 6);
        $zip->setEncryptionName($nama, ZipArchive::EM_AES_256, $this->sandi);
    }

    /** @return array<string,string> jalur relatif => jalur mutlak */
    public static function isiFolder(string $akar): array
    {
        if (! is_dir($akar)) return [];

        $hasil = [];
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($akar, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO),
        );

        foreach ($it as $f) {
            if (! $f->isFile() || $f->isLink()) continue;
            $nama = $f->getFilename();
            if ($nama === '.gitignore') continue;
            $relatif = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($akar))), '/');
            $hasil[$relatif] = $f->getPathname();
        }

        ksort($hasil);

        return $hasil;
    }

    /** Perkiraan ukuran isi folder, byte. */
    public static function ukuranFolder(string $akar): int
    {
        $n = 0;
        foreach (self::isiFolder($akar) as $jalur) $n += (int) @filesize($jalur);

        return $n;
    }

    /** .env dienkripsi AES-256-GCM, kunci diturunkan dari sandi arsip (PBKDF2, 200.000 putaran). */
    public static function kunciEnv(string $isi, string $sandi): string
    {
        $garam = random_bytes(16);
        $iv = random_bytes(12);
        $kunci = hash_pbkdf2('sha256', $sandi, $garam, 200000, 32, true);
        $tag = '';
        $data = openssl_encrypt($isi, 'aes-256-gcm', $kunci, OPENSSL_RAW_DATA, $iv, $tag);

        return json_encode([
            'v' => 1, 'kdf' => 'pbkdf2-sha256-200000', 'alg' => 'aes-256-gcm',
            'garam' => base64_encode($garam), 'iv' => base64_encode($iv),
            'tag' => base64_encode($tag), 'data' => base64_encode((string) $data),
        ]);
    }

    public static function bukaEnv(string $json, string $sandi): ?string
    {
        $d = json_decode($json, true);
        if (! is_array($d) || ($d['v'] ?? null) !== 1) return null;

        $kunci = hash_pbkdf2('sha256', $sandi, base64_decode($d['garam']), 200000, 32, true);
        $isi = openssl_decrypt(base64_decode($d['data']), 'aes-256-gcm', $kunci, OPENSSL_RAW_DATA, base64_decode($d['iv']), base64_decode($d['tag']));

        return $isi === false ? null : $isi;
    }

    private static function petunjuk(): string
    {
        return <<<'TXT'
        ARSIP BACKUP EQOHSEE
        ====================

        Isi arsip ini terenkripsi AES-256. Buka dengan 7-Zip, WinRAR, atau
        `7z x nama-arsip.zip` di Linux, memakai sandi arsip yang diatur di
        Administrasi > Sistem & Keamanan > Backup Data.

        Pemulihan di server (disarankan):
          1. Salin arsip ke server, mis. /var/www/EQOHSEE/storage/backup-data/
          2. php artisan backup:pulihkan /jalur/arsip.zip            (uji kering)
          3. php artisan backup:pulihkan /jalur/arsip.zip --ya       (pulihkan)

        Perintah itu membuat backup basis data saat ini dulu, menyalakan mode
        pemeliharaan, memulihkan basis data dan berkas storage, lalu
        menjalankan migrasi. File .env TIDAK ditimpa: isinya ditulis ke
        .env.dipulihkan untuk dibandingkan manual.

        Panduan lengkap, termasuk VPS baru: PASANG.md, Update 73.
        TXT;
    }
}
