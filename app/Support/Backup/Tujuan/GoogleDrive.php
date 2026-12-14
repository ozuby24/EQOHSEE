<?php

namespace App\Support\Backup\Tujuan;

use App\Models\Backup\{Jalan, Tujuan};
use Illuminate\Http\Client\{PendingRequest, Response};
use Illuminate\Support\Facades\{Cache, Http};
use RuntimeException;

/**
 * Google Drive lewat REST API v3, tanpa SDK tambahan.
 *
 * Izin yang diminta hanya `drive.file` (non-sensitif menurut Google):
 * aplikasi hanya bisa melihat dan menghapus berkas yang dibuatnya
 * sendiri, jadi isi Drive lain milik pemilik akun tidak terbaca.
 *
 * Unggah memakai resumable upload dengan potongan 8 MiB. Bila satu
 * potongan putus, posisi terakhir ditanyakan ke Google dan unggah
 * dilanjutkan dari sana, bukan diulang dari awal.
 */
final class GoogleDrive implements Kontrak
{
    private const API = 'https://www.googleapis.com/drive/v3';
    private const UNGGAH = 'https://www.googleapis.com/upload/drive/v3/files';
    private const TOKEN = 'https://oauth2.googleapis.com/token';

    public function __construct(private readonly Tujuan $tujuan) {}

    /* ───────── OAuth ───────── */

    public static function urlIzin(string $state, string $kembali): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id'     => config('backup.google.client_id'),
            'redirect_uri'  => $kembali,
            'response_type' => 'code',
            'scope'         => config('backup.google.scope'),
            'access_type'   => 'offline',
            'prompt'        => 'consent',
            'state'         => $state,
        ]);
    }

    public static function siapDikonfigurasi(): bool
    {
        return filled(config('backup.google.client_id')) && filled(config('backup.google.client_secret'));
    }

    /** Tukar kode izin dengan refresh token. @return array{refresh_token:string, access_token:string, expires_in:int} */
    public static function tukarKode(string $kode, string $kembali): array
    {
        $r = Http::asForm()->timeout(30)->post(self::TOKEN, [
            'code'          => $kode,
            'client_id'     => config('backup.google.client_id'),
            'client_secret' => config('backup.google.client_secret'),
            'redirect_uri'  => $kembali,
            'grant_type'    => 'authorization_code',
        ]);

        if (! $r->successful() || ! $r->json('refresh_token')) {
            throw new RuntimeException('Google tidak memberikan refresh token: '.($r->json('error_description') ?? $r->json('error') ?? $r->status()));
        }

        return [
            'refresh_token' => (string) $r->json('refresh_token'),
            'access_token'  => (string) $r->json('access_token'),
            'expires_in'    => (int) $r->json('expires_in', 3600),
        ];
    }

    private function token(): string
    {
        $kred = $this->tujuan->kredensial ?? [];
        $refresh = $kred['refresh_token'] ?? null;
        if (! $refresh) throw new RuntimeException('Google Drive belum dihubungkan.');

        $kunci = 'backup:gdrive:token:'.$this->tujuan->id.':'.substr(hash('sha256', $refresh), 0, 16);

        return Cache::remember($kunci, now()->addMinutes(50), function () use ($refresh) {
            $r = Http::asForm()->timeout(30)->post(self::TOKEN, [
                'client_id'     => config('backup.google.client_id'),
                'client_secret' => config('backup.google.client_secret'),
                'refresh_token' => $refresh,
                'grant_type'    => 'refresh_token',
            ]);

            if ($r->json('error') === 'invalid_grant') {
                $this->tujuan->update([
                    'status_koneksi' => 'perlu_hubung',
                    'pesan_koneksi'  => 'Izin Google dicabut atau kedaluwarsa. Hubungkan ulang akun Drive. Bila ini terjadi tiap 7 hari, ubah status layar persetujuan OAuth ke "In production".',
                ]);
                throw new RuntimeException('Izin Google Drive dicabut atau kedaluwarsa; perlu dihubungkan ulang.');
            }

            if (! $r->successful() || ! $r->json('access_token')) {
                throw new RuntimeException('Token Google gagal diperbarui: '.($r->json('error_description') ?? $r->status()));
            }

            return (string) $r->json('access_token');
        });
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->token())->acceptJson()->timeout(120)->withOptions(['allow_redirects' => false]);
    }

    private static function pastikan(Response $r, string $apa): Response
    {
        if (! $r->successful()) {
            throw new RuntimeException("{$apa} gagal ({$r->status()}): ".mb_substr((string) ($r->json('error.message') ?? $r->body()), 0, 300));
        }

        return $r;
    }

    /** Folder tujuan di Drive; dibuat sekali lalu ID-nya disimpan. */
    public function folder(): string
    {
        $kred = $this->tujuan->kredensial ?? [];
        if (! empty($kred['folder_id'])) return (string) $kred['folder_id'];

        $nama = 'EQOHSEE Backup - '.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'server');
        $r = self::pastikan($this->http()->post(self::API.'/files?fields=id', [
            'name' => $nama, 'mimeType' => 'application/vnd.google-apps.folder',
        ]), 'Membuat folder Drive');

        $kred['folder_id'] = (string) $r->json('id');
        $this->tujuan->update(['kredensial' => $kred, 'folder' => $nama]);

        return $kred['folder_id'];
    }

    /* ───────── Kontrak ───────── */

    public function kirim(Jalan $jalan, string $berkas, ?callable $kemajuan = null): array
    {
        $total = (int) filesize($berkas);
        $folder = $this->folder();

        $mulai = $this->http()->withHeaders([
            'X-Upload-Content-Type'   => 'application/zip',
            'X-Upload-Content-Length' => (string) $total,
        ])->post(self::UNGGAH.'?uploadType=resumable&fields=id,size,md5Checksum', [
            'name' => basename($berkas), 'parents' => [$folder],
            'description' => "Backup EQOHSEE {$jalan->kode} ({$jalan->profil})",
        ]);
        self::pastikan($mulai, 'Memulai unggah ke Drive');

        $sesi = (string) $mulai->header('Location');
        if ($sesi === '') throw new RuntimeException('Drive tidak memberikan alamat sesi unggah.');

        $potongan = (int) config('backup.potongan_byte', 8 * 1024 * 1024);
        $potongan = max(256 * 1024, intdiv($potongan, 256 * 1024) * 256 * 1024);

        $h = fopen($berkas, 'rb');
        if (! $h) throw new RuntimeException('Arsip tidak dapat dibaca.');

        try {
            $posisi = 0;
            $gagalBeruntun = 0;
            $selesai = null;

            while ($selesai === null) {
                fseek($h, $posisi);
                $isi = $total === 0 ? '' : (string) fread($h, $potongan);
                $akhir = $posisi + strlen($isi) - 1;
                $rentang = $total === 0 ? 'bytes */0' : "bytes {$posisi}-{$akhir}/{$total}";

                try {
                    $r = Http::withToken($this->token())->timeout(600)->withOptions(['allow_redirects' => false])
                        ->withHeaders(['Content-Range' => $rentang])
                        ->withBody($isi, 'application/zip')->put($sesi);
                } catch (\Throwable $e) {
                    $r = null;
                }

                if ($r && in_array($r->status(), [200, 201], true)) {
                    $selesai = $r;
                    break;
                }

                if ($r && $r->status() === 308) {
                    $posisi = self::posisiDari($r->header('Range'));
                    $gagalBeruntun = 0;
                    if ($kemajuan) $kemajuan($posisi, $total);
                    continue;
                }

                // Putus atau galat sementara: tanyakan posisi lalu lanjutkan.
                if (++$gagalBeruntun > 5) {
                    throw new RuntimeException('Unggah ke Drive gagal berulang'.($r ? " ({$r->status()})" : '').'.');
                }
                sleep(min(30, 2 ** $gagalBeruntun));

                $status = Http::withToken($this->token())->timeout(60)->withOptions(['allow_redirects' => false])
                    ->withHeaders(['Content-Range' => "bytes */{$total}"])->withBody('', 'application/zip')->put($sesi);
                if (in_array($status->status(), [200, 201], true)) { $selesai = $status; break; }
                if ($status->status() === 308) $posisi = self::posisiDari($status->header('Range'));
                if ($status->status() === 404 || $status->status() === 410) throw new RuntimeException('Sesi unggah Drive kedaluwarsa.');
            }
        } finally {
            fclose($h);
        }

        $id = (string) $selesai->json('id');
        $md5 = $selesai->json('md5Checksum');
        $ukuran = (int) $selesai->json('size', 0);

        if ($ukuran !== $total) {
            throw new RuntimeException("Ukuran di Drive ({$ukuran}) berbeda dari arsip ({$total}).");
        }

        return ['id' => $id, 'ukuran' => $ukuran, 'checksum_cocok' => $md5 ? hash_equals((string) md5_file($berkas), (string) $md5) : null];
    }

    private static function posisiDari(?string $range): int
    {
        // "bytes=0-8388607" → lanjut dari 8388608; tanpa header berarti belum ada yang diterima.
        if ($range && preg_match('/bytes=0-(\d+)/', $range, $m)) return (int) $m[1] + 1;

        return 0;
    }

    public function hapus(string $id): void
    {
        if ($id === '') return;
        $r = $this->http()->delete(self::API.'/files/'.rawurlencode($id));
        if (! $r->successful() && $r->status() !== 404) self::pastikan($r, 'Menghapus berkas Drive');
    }

    public function uji(): string
    {
        $r = self::pastikan($this->http()->get(self::API.'/about', ['fields' => 'user(emailAddress),storageQuota']), 'Membaca akun Drive');
        $this->folder();

        $email = (string) $r->json('user.emailAddress');
        $batas = $r->json('storageQuota.limit');
        $pakai = (int) $r->json('storageQuota.usage', 0);

        $this->tujuan->update([
            'akun_label' => $email ?: $this->tujuan->akun_label,
            'status_koneksi' => 'ok', 'pesan_koneksi' => null, 'diuji_pada' => now(),
        ]);

        return 'Terhubung ke '.$email.($batas ? ', sisa kuota '.\App\Support\Backup\Format::ukuran(max(0, (int) $batas - $pakai)) : '').'.';
    }

    public function kuota(): ?array
    {
        $r = $this->http()->get(self::API.'/about', ['fields' => 'storageQuota']);
        if (! $r->successful()) return null;

        $batas = $r->json('storageQuota.limit');

        return ['terpakai' => (int) $r->json('storageQuota.usage', 0), 'batas' => $batas !== null ? (int) $batas : null];
    }
}
