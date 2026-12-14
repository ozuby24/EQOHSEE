<?php

namespace App\Support\Backup\Tujuan;

use App\Models\Backup\{Jalan, Tujuan};
use App\Support\Backup\Format;
use RuntimeException;

/**
 * Disk VPS sendiri. Arsip memang sudah ditulis di sini oleh Penyusun,
 * jadi "mengirim" hanya mencatat jalurnya. Selalu ada, dan dipakai untuk
 * unduh dari peramban serta pemulihan cepat.
 */
final class Lokal implements Kontrak
{
    public function __construct(private readonly Tujuan $tujuan) {}

    public function kirim(Jalan $jalan, string $berkas, ?callable $kemajuan = null): array
    {
        if (! is_file($berkas)) throw new RuntimeException('Arsip lokal tidak ditemukan.');

        return ['id' => $berkas, 'ukuran' => (int) filesize($berkas), 'checksum_cocok' => true];
    }

    public function hapus(string $id): void
    {
        $folder = realpath((string) config('backup.folder'));
        $nyata = realpath($id);

        // Hanya berkas di dalam folder backup yang boleh dihapus dari sini.
        if ($nyata && $folder && str_starts_with($nyata, $folder.DIRECTORY_SEPARATOR) && is_file($nyata)) {
            @unlink($nyata);
        }
    }

    public function uji(): string
    {
        $folder = (string) config('backup.folder');
        if (! is_dir($folder) && ! @mkdir($folder, 0700, true)) throw new RuntimeException("Folder {$folder} tidak dapat dibuat.");
        if (! is_writable($folder)) throw new RuntimeException("Folder {$folder} tidak dapat ditulisi.");

        $k = $this->kuota();

        return 'Folder dapat ditulisi'.($k ? ', sisa '.Format::ukuranSisa($k) : '').'.';
    }

    public function kuota(): ?array
    {
        $folder = (string) config('backup.folder');
        $cek = is_dir($folder) ? $folder : storage_path();
        $total = @disk_total_space($cek);
        $sisa = @disk_free_space($cek);
        if (! $total || $sisa === false) return null;

        return ['terpakai' => (int) ($total - $sisa), 'batas' => (int) $total];
    }
}
