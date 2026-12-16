<?php

namespace App\Support\Backup\Tujuan;

use App\Models\Backup\{Jalan, Tujuan};
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Server lain lewat SFTP, dikirim dengan rclone (keputusan K1 PRD Backup
 * Otomatis tiga aplikasi, 16 Desember 2026).
 *
 * Kunci SSH dibuat aplikasi saat tujuan disimpan; kunci publiknya
 * ditampilkan untuk ditempel di ~/.ssh/authorized_keys pengguna di server
 * tujuan (sebaiknya pengguna khusus yang hanya boleh menulis ke satu
 * folder, bukan root). Kunci privat ikut tersimpan di kolom `kredensial`
 * yang terenkripsi APP_KEY.
 *
 * Kredensial tidak pernah ditulis ke rclone.conf: rclone menerima setelan
 * lewat variabel lingkungan RCLONE_CONFIG_TJ_* yang hanya hidup selama
 * prosesnya, dan RCLONE_CONFIG diarahkan ke /dev/null. Kunci privat
 * ditulis ke berkas sementara ber-izin 600 dan dihapus sesudahnya.
 */
final class Sftp implements Kontrak
{
    public function __construct(private readonly Tujuan $tujuan) {}

    public static function rclone(): string
    {
        return (string) (config('backup.rclone') ?: 'rclone');
    }

    public static function rcloneTersedia(): bool
    {
        $p = new Process(['sh', '-c', 'command -v "$P"'], null, ['P' => self::rclone()]);
        $p->run();

        return $p->isSuccessful() && trim($p->getOutput()) !== '';
    }

    /** @return array{0:string,1:string} [kunci privat, kunci publik] */
    public static function buatKunci(): array
    {
        $folder = self::folderSementara();
        $jalur = $folder.'/ssh-'.bin2hex(random_bytes(8));

        try {
            $p = new Process(['ssh-keygen', '-q', '-t', 'ed25519', '-N', '', '-C', 'eqohsee-backup', '-f', $jalur], null, null, null, 30);
            $p->run();
            if (! $p->isSuccessful() || ! is_file($jalur)) {
                throw new RuntimeException('Kunci SSH tidak bisa dibuat: '.trim($p->getErrorOutput() ?: 'ssh-keygen tidak ditemukan'));
            }

            return [(string) file_get_contents($jalur), trim((string) file_get_contents($jalur.'.pub'))];
        } finally {
            @unlink($jalur);
            @unlink($jalur.'.pub');
        }
    }

    private static function folderSementara(): string
    {
        $f = rtrim((string) config('backup.folder'), '/').'/sementara';
        if (! is_dir($f)) @mkdir($f, 0700, true);

        return $f;
    }

    private function jalur(string $nama = ''): string
    {
        $folder = trim((string) ($this->tujuan->folder ?: 'eqohsee-backup'), '/');

        return 'tj:'.($nama === '' ? $folder : $folder.'/'.$nama);
    }

    /** @return array{0:int,1:string,2:string} */
    private function jalankan(array $argumen, int $batas = 7200, ?string $masukan = null): array
    {
        $k = $this->tujuan->kredensial ?? [];
        foreach (['host', 'user', 'kunci_privat'] as $wajib) {
            if (empty($k[$wajib])) throw new RuntimeException("Isian {$wajib} untuk SFTP belum diisi.");
        }

        $sementara = [];
        try {
            $kunci = self::folderSementara().'/rclone-'.bin2hex(random_bytes(8));
            file_put_contents($kunci, $k['kunci_privat']);
            chmod($kunci, 0600);
            $sementara[] = $kunci;

            $env = [
                'RCLONE_CONFIG'             => '/dev/null',
                'RCLONE_CONFIG_TJ_TYPE'     => 'sftp',
                'RCLONE_CONFIG_TJ_HOST'     => (string) $k['host'],
                'RCLONE_CONFIG_TJ_PORT'     => (string) ($k['port'] ?? 22),
                'RCLONE_CONFIG_TJ_USER'     => (string) $k['user'],
                'RCLONE_CONFIG_TJ_KEY_FILE' => $kunci,
            ];

            if (! empty($k['known_hosts'])) {
                $kh = self::folderSementara().'/rclone-'.bin2hex(random_bytes(8));
                file_put_contents($kh, trim($k['known_hosts'])."\n");
                chmod($kh, 0600);
                $sementara[] = $kh;
                $env['RCLONE_CONFIG_TJ_KNOWN_HOSTS_FILE'] = $kh;
            }

            $p = new Process(array_merge(
                [self::rclone(), '--contimeout', '30s', '--timeout', '10m', '--retries', '3', '--low-level-retries', '10'],
                $argumen
            ), null, $env, $masukan, $batas);
            $p->run();

            return [(int) $p->getExitCode(), $p->getOutput(), $p->getErrorOutput()];
        } finally {
            foreach ($sementara as $b) @unlink($b);
        }
    }

    private function wajib(array $h, string $apa): array
    {
        if ($h[0] !== 0) {
            $baris = array_values(array_filter(preg_split('/\r?\n/', trim($h[2])) ?: []));
            throw new RuntimeException($apa.' gagal: '.mb_substr((string) end($baris), 0, 300));
        }

        return $h;
    }

    public function kirim(Jalan $jalan, string $berkas, ?callable $kemajuan = null): array
    {
        if (! self::rcloneTersedia()) {
            throw new RuntimeException('rclone belum terpasang di server. Pasang dulu: apt install rclone');
        }

        $tujuan = $this->jalur(basename($berkas));
        $this->wajib($this->jalankan(['copyto', $berkas, $tujuan]), 'Kirim SFTP');

        $h = $this->wajib($this->jalankan(['lsjson', '--files-only', $tujuan], 300), 'Periksa SFTP');
        $isi = json_decode($h[1], true);
        $ukuran = (int) ($isi[0]['Size'] ?? -1);
        if ($ukuran !== (int) filesize($berkas)) {
            throw new RuntimeException("Ukuran di server tujuan ({$ukuran}) berbeda dari arsip.");
        }

        if ($kemajuan) $kemajuan($ukuran, $ukuran);

        return ['id' => $tujuan, 'ukuran' => $ukuran, 'checksum_cocok' => null];
    }

    public function hapus(string $id): void
    {
        if ($id === '') return;
        $h = $this->jalankan(['deletefile', $id], 300);
        if ($h[0] !== 0 && ! str_contains(strtolower($h[2]), 'not found')) {
            $this->wajib($h, 'Hapus di SFTP');
        }
    }

    public function uji(): string
    {
        if (! self::rcloneTersedia()) {
            throw new RuntimeException('rclone belum terpasang di server. Pasang dulu: apt install rclone');
        }

        $jalur = $this->jalur('.uji-eqohsee-'.bin2hex(random_bytes(4)));
        $this->wajib($this->jalankan(['rcat', $jalur], 120, "uji\n"), 'Tulis ke SFTP');
        $this->wajib($this->jalankan(['deletefile', $jalur], 120), 'Hapus berkas uji di SFTP');

        $this->tujuan->update(['status_koneksi' => 'ok', 'pesan_koneksi' => null, 'diuji_pada' => now()]);

        return 'Server tujuan dapat ditulisi dan dihapus.';
    }

    public function kuota(): ?array
    {
        return null;
    }
}
