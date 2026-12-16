<?php

namespace App\Support\Backup\Tujuan;

use App\Models\Backup\{Jalan, Tujuan};
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google Drive lewat Apps Script, tanpa Google Cloud Console.
 *
 * Pemilik Drive memasang deploy/backup-drive-apps-script.gs sebagai
 * aplikasi web di akunnya sendiri (jalankan sebagai: Saya; akses: Siapa
 * saja). EQOHSEE memanggil skrip itu dengan kata rahasia untuk membuka sesi
 * unggah Drive (resumable upload), lalu mengirim arsip langsung ke alamat
 * sesi itu dalam potongan 8 MB yang dilanjutkan bila putus. Skrip hanya
 * bekerja di dalam satu folder dan hanya memindahkan berkas lama ke Sampah.
 */
final class AppsScript implements Kontrak
{
    public const POLA_URL = '#^https://script\.google\.com/(macros|a/macros/[A-Za-z0-9.-]+)/s/[A-Za-z0-9_-]{20,}/exec$#';
    private const POLA_SESI = '#^https://www\.googleapis\.com/upload/drive/v3/files\?#';

    public function __construct(private readonly Tujuan $tujuan) {}

    /** @return array<string,mixed> */
    private function panggil(array $data, int $batas = 120): array
    {
        $k = $this->tujuan->kredensial ?? [];
        $url = (string) ($k['url'] ?? '');
        if (! preg_match(self::POLA_URL, $url)) throw new RuntimeException('URL aplikasi web Apps Script tidak sah.');

        try {
            $r = Http::timeout($batas)->connectTimeout(30)->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['https']]])
                ->asJson()->post($url, $data + ['rahasia' => (string) ($k['rahasia'] ?? '')]);
        } catch (\Throwable $e) {
            throw new RuntimeException('Skrip tidak bisa dihubungi: '.$e->getMessage());
        }

        $json = $r->json();
        if (! is_array($json)) {
            throw new RuntimeException("Balasan skrip bukan JSON (HTTP {$r->status()}). Pastikan penerapan \"Aplikasi web\" dengan akses \"Siapa saja\".");
        }
        if (empty($json['ok'])) throw new RuntimeException('Skrip: '.mb_substr((string) ($json['galat'] ?? 'gagal'), 0, 300));

        return $json;
    }

    public function kirim(Jalan $jalan, string $berkas, ?callable $kemajuan = null): array
    {
        $total = (int) filesize($berkas);
        if ($total <= 0) throw new RuntimeException('Arsip kosong atau tidak terbaca.');

        $sesi = (string) ($this->panggil(['aksi' => 'mulai', 'nama' => basename($berkas), 'ukuran' => $total])['sesi'] ?? '');
        if (! preg_match(self::POLA_SESI, $sesi)) throw new RuntimeException('Alamat sesi unggah dari skrip tidak dikenal.');

        $potongan = (int) config('backup.potongan_byte', 8 * 1024 * 1024);
        $potongan = max(256 * 1024, intdiv($potongan, 256 * 1024) * 256 * 1024);

        $h = fopen($berkas, 'rb');
        if (! $h) throw new RuntimeException('Arsip tidak dapat dibaca.');

        try {
            $posisi = 0;
            $gagal = 0;
            $id = null;
            while ($id === null) {
                fseek($h, $posisi);
                $isi = (string) fread($h, $potongan);
                $akhir = $posisi + strlen($isi) - 1;

                try {
                    $r = Http::timeout(600)->withOptions(['allow_redirects' => false])
                        ->withHeaders(['Content-Range' => "bytes {$posisi}-{$akhir}/{$total}"])
                        ->withBody($isi, 'application/octet-stream')->put($sesi);
                } catch (\Throwable) {
                    $r = null;
                }

                if ($r && in_array($r->status(), [200, 201], true)) { $id = (string) $r->json('id'); break; }
                if ($r && $r->status() === 308) {
                    $posisi = self::posisiDari($r->header('Range'));
                    $gagal = 0;
                    if ($kemajuan) $kemajuan($posisi, $total);
                    continue;
                }
                if ($r && $r->status() >= 400 && $r->status() < 500 && ! in_array($r->status(), [408, 429], true)) {
                    throw new RuntimeException("Unggah ke Drive ditolak ({$r->status()}).");
                }
                if (++$gagal > 5) throw new RuntimeException('Unggah ke Drive gagal berulang'.($r ? " ({$r->status()})" : '').'.');
                sleep(min(30, 2 ** $gagal));

                $s = Http::timeout(60)->withOptions(['allow_redirects' => false])
                    ->withHeaders(['Content-Range' => "bytes */{$total}"])->withBody('', 'application/octet-stream')->put($sesi);
                if (in_array($s->status(), [200, 201], true)) { $id = (string) $s->json('id'); break; }
                if ($s->status() === 308) $posisi = self::posisiDari($s->header('Range'));
                if ($s->status() === 404 || $s->status() === 410) throw new RuntimeException('Sesi unggah Drive kedaluwarsa.');
            }
        } finally {
            fclose($h);
        }

        if ($id === '') throw new RuntimeException('Drive tidak mengembalikan ID berkas.');

        $info = $this->panggil(['aksi' => 'info', 'id' => $id]);
        $ukuran = (int) ($info['ukuran'] ?? -1);
        if (empty($info['ada']) || $ukuran !== $total) {
            throw new RuntimeException("Ukuran di Drive ({$ukuran}) berbeda dari arsip ({$total}).");
        }
        if ($kemajuan) $kemajuan($total, $total);

        $sha = $info['sha256'] ?? null;

        return ['id' => $id, 'ukuran' => $ukuran, 'checksum_cocok' => $sha ? hash_equals(hash_file('sha256', $berkas), strtolower((string) $sha)) : null];
    }

    private static function posisiDari(?string $range): int
    {
        if ($range && preg_match('/bytes=0-(\d+)/', $range, $m)) return (int) $m[1] + 1;

        return 0;
    }

    public function hapus(string $id): void
    {
        if ($id === '') return;
        $this->panggil(['aksi' => 'hapus', 'id' => $id]);
    }

    public function uji(): string
    {
        $u = $this->panggil(['aksi' => 'uji']);

        $berkas = rtrim((string) config('backup.folder'), '/').'/sementara';
        if (! is_dir($berkas)) @mkdir($berkas, 0700, true);
        $berkas .= '/.uji-eqohsee-'.bin2hex(random_bytes(4));
        file_put_contents($berkas, 'uji koneksi '.now()->toIso8601String()."\n");

        try {
            $jalan = new Jalan(['kode' => 'uji', 'profil' => 'uji']);
            $hasil = $this->kirim($jalan, $berkas);
            $this->hapus($hasil['id']);
        } finally {
            @unlink($berkas);
        }

        $this->tujuan->update(['status_koneksi' => 'ok', 'pesan_koneksi' => null, 'diuji_pada' => now()]);

        return 'Tulis dan baca berhasil di folder "'.($u['folder'] ?? '-').'".';
    }

    public function kuota(): ?array
    {
        return null;
    }
}
