<?php

namespace App\Support\Backup\Tujuan;

use App\Models\Backup\{Jalan, Tujuan};
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Penyimpanan S3-compatible: Cloudflare R2, Backblaze B2, AWS S3, Wasabi.
 *
 * Kunci API sebaiknya dibuat khusus untuk satu bucket. Bila penyedia
 * mendukung Object Lock atau versioning, nyalakan: penyerang yang
 * menguasai VPS lalu tidak bisa menghapus backup jarak jauh.
 *
 * Butuh paket league/flysystem-aws-s3-v3 (belum termasuk di composer.json
 * EQOHSEE). Tanpa paket itu tujuan ini menolak dengan pesan yang jelas.
 */
final class S3 implements Kontrak
{
    public function __construct(private readonly Tujuan $tujuan) {}

    public static function paketTersedia(): bool
    {
        return class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class);
    }

    private function disk(): Filesystem
    {
        if (! self::paketTersedia()) {
            throw new RuntimeException('Paket league/flysystem-aws-s3-v3 belum terpasang. Jalankan di server: composer require league/flysystem-aws-s3-v3 "^3.0"');
        }

        $k = $this->tujuan->kredensial ?? [];
        foreach (['endpoint', 'bucket', 'key', 'secret'] as $wajib) {
            if (empty($k[$wajib])) throw new RuntimeException("Isian {$wajib} untuk S3 belum diisi.");
        }

        return Storage::build([
            'driver'   => 's3',
            'key'      => $k['key'],
            'secret'   => $k['secret'],
            'region'   => $k['region'] ?? 'auto',
            'bucket'   => $k['bucket'],
            'endpoint' => $k['endpoint'],
            'use_path_style_endpoint' => (bool) ($k['path_style'] ?? true),
            'throw'    => true,
        ]);
    }

    private function awalan(): string
    {
        return trim((string) ($this->tujuan->folder ?: 'eqohsee-backup'), '/');
    }

    public function kirim(Jalan $jalan, string $berkas, ?callable $kemajuan = null): array
    {
        $disk = $this->disk();
        $kunci = $this->awalan().'/'.basename($berkas);

        $h = fopen($berkas, 'rb');
        if (! $h) throw new RuntimeException('Arsip tidak dapat dibaca.');
        try {
            $disk->writeStream($kunci, $h);
        } finally {
            if (is_resource($h)) fclose($h);
        }

        $ukuran = (int) $disk->size($kunci);
        if ($ukuran !== (int) filesize($berkas)) {
            throw new RuntimeException("Ukuran di bucket ({$ukuran}) berbeda dari arsip.");
        }

        return ['id' => $kunci, 'ukuran' => $ukuran, 'checksum_cocok' => null];
    }

    public function hapus(string $id): void
    {
        if ($id === '') return;
        $disk = $this->disk();
        if ($disk->exists($id)) $disk->delete($id);
    }

    public function uji(): string
    {
        $disk = $this->disk();
        $kunci = $this->awalan().'/.uji-eqohsee-'.bin2hex(random_bytes(4));
        $disk->put($kunci, 'uji');
        $disk->delete($kunci);

        $this->tujuan->update(['status_koneksi' => 'ok', 'pesan_koneksi' => null, 'diuji_pada' => now()]);

        return 'Bucket dapat ditulisi dan dihapus.';
    }

    public function kuota(): ?array
    {
        return null; // S3/R2 tidak berkuota tetap; biaya mengikuti pemakaian.
    }
}
