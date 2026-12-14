<?php

namespace App\Support\Backup;

use App\Models\ActivityLog;
use App\Models\Backup\{Jalan, Salinan, Tujuan};
use Illuminate\Support\Facades\{Cache, File, Http};
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Menjalankan satu backup dari awal sampai akhir:
 *
 *   1. kunci (hanya satu backup sekaligus), cek sandi arsip
 *   2. dump basis data
 *   3. cek ruang disk (1,5 × perkiraan ukuran)
 *   4. susun ZIP AES-256 + manifest, verifikasi
 *   5. salin ke tiap tujuan aktif (tiga percobaan per tujuan)
 *   6. retensi, heartbeat, pemberitahuan bila ada yang gagal
 *
 * Kegagalan satu tujuan jarak jauh tidak menggagalkan jalan: statusnya
 * menjadi `sebagian`. Berkas sementara selalu dibersihkan.
 */
final class Penyusun
{
    public const KUNCI = 'backup:jalan';

    public static function buatJalan(string $profil, string $pemicu, ?int $userId = null): Jalan
    {
        if (! array_key_exists($profil, Jalan::PROFIL)) throw new RuntimeException("Profil '{$profil}' tidak dikenal.");

        return Jalan::create([
            'kode'         => now()->format('Ymd-His').'-'.Str::lower(Str::random(5)),
            'profil'       => $profil,
            'pemicu'       => $pemicu,
            'dimulai_oleh' => $userId,
            'status'       => 'antri',
            'tahap'        => 'Menunggu giliran',
        ]);
    }

    public static function adaYangBerjalan(): bool
    {
        return Jalan::query()->whereIn('status', ['antri', 'berjalan'])
            ->where('created_at', '>', now()->subSeconds((int) config('backup.batas_detik', 7200) + 600))
            ->exists();
    }

    public function jalankan(Jalan $jalan): Jalan
    {
        $kunci = Cache::lock(self::KUNCI, (int) config('backup.batas_detik', 7200) + 120);
        if (! $kunci->get()) {
            $jalan->update(['status' => 'dibatalkan', 'galat' => 'Backup lain sedang berjalan.', 'selesai_pada' => now()]);

            return $jalan;
        }

        @set_time_limit((int) config('backup.batas_detik', 7200) + 60);

        $folder = rtrim((string) config('backup.folder'), '/');
        $kerja = $folder.'/.kerja-'.$jalan->kode;
        $jalurZip = null;

        try {
            $sandi = Setelan::sandi();
            if ($sandi === null) throw new RuntimeException('Sandi arsip belum diatur. Atur di Backup Data > Pengaturan.');

            File::ensureDirectoryExists($folder, 0750);
            File::ensureDirectoryExists($kerja, 0700);
            self::samakanPemilik($folder);

            $jalan->update(['status' => 'berjalan', 'mulai_pada' => now(), 'terenkripsi' => true, 'commit_aplikasi' => self::commit()]);
            $jalan->catat('Memulai backup '.Jalan::PROFIL[$jalan->profil], 2);
            ActivityLog::write('backup.mulai', "{$jalan->kode} ({$jalan->profil}, {$jalan->pemicu})", 'backup');

            /* ── basis data ── */
            $db = null;
            $baris = [];
            if (in_array($jalan->profil, ['penuh', 'db'], true)) {
                $jalan->catat('Dump basis data', 5);
                $baris = SumberDb::hitungBaris();
                $db = SumberDb::dump($kerja);
                $jalan->update(['ukuran_db_byte' => $db['ukuran']]);
                $jalan->catat('Dump selesai: '.Format::ukuran($db['ukuran']), 25);
            }

            /* ── ruang disk ── */
            $folderSumber = in_array($jalan->profil, ['penuh', 'berkas'], true)
                ? ['storage/private' => config('backup.sumber_berkas.private'), 'storage/public' => config('backup.sumber_berkas.public')]
                : [];
            $perkiraan = ($db['ukuran'] ?? 0) + array_sum(array_map(fn ($p) => Pengarsip::ukuranFolder((string) $p), $folderSumber));
            $sisa = @disk_free_space($folder);
            $perlu = (int) ceil($perkiraan * (float) config('backup.rasio_ruang', 1.5));
            if ($sisa !== false && $sisa < $perlu) {
                throw new RuntimeException('Ruang disk tidak cukup: perlu '.Format::ukuran($perlu).', tersisa '.Format::ukuran((int) $sisa).'.');
            }

            /* ── ZIP ── */
            $jalan->catat('Menyusun arsip ZIP AES-256', 30);
            $namaArsip = 'eqohsee-'.$jalan->profil.'-'.$jalan->kode.'.zip';
            $jalurZip = $folder.'/'.$namaArsip;

            $env = null;
            if ($jalan->profil === 'penuh' && Setelan::sertakanEnv() && is_file(base_path('.env'))) {
                $env = (string) file_get_contents(base_path('.env'));
            }

            $hasil = (new Pengarsip($sandi))->buat($jalurZip, $db, array_map('strval', $folderSumber), $env, [
                'aplikasi' => 'EQOHSEE',
                'kode'     => $jalan->kode,
                'profil'   => $jalan->profil,
                'commit'   => $jalan->commit_aplikasi,
                'driver'   => $db['driver'] ?? null,
                'baris'    => $baris,
                'host'     => parse_url((string) config('app.url'), PHP_URL_HOST),
            ], function (int $n, int $total) use ($jalan) {
                $jalan->catat("Menyusun arsip: {$n} dari {$total} berkas", 30 + (int) floor(40 * $n / max(1, $total)));
            });
            @chmod($jalurZip, 0640);
            self::samakanPemilik($jalurZip);

            $jalan->update([
                'nama_arsip'         => $namaArsip,
                'jalur_lokal'        => $jalurZip,
                'ukuran_byte'        => $hasil['ukuran'],
                'ukuran_sumber_byte' => $hasil['ukuran_sumber'],
                'jumlah_berkas'      => $hasil['jumlah'],
                'sha256'             => $hasil['sha256'],
                'manifest_ringkas'   => [
                    'jumlah' => $hasil['jumlah'],
                    'baris'  => $baris,
                    'env'    => $env !== null,
                    'folder' => self::ringkasFolder($hasil['manifest']['berkas'] ?? []),
                ],
            ]);
            $jalan->catat('Arsip terverifikasi: '.Format::ukuran($hasil['ukuran']), 72);

            /* ── tujuan ── */
            $gagal = 0;
            $tujuan = Tujuan::query()->where('aktif', true)->orderByRaw("CASE WHEN jenis = 'lokal' THEN 0 ELSE 1 END")->orderBy('id')->get();
            foreach ($tujuan as $i => $t) {
                $ok = $this->salin($jalan, $t, $jalurZip, 72 + (int) floor(25 * ($i + 1) / max(1, $tujuan->count())));
                if (! $ok) $gagal++;
            }

            $jalan->status = $gagal === 0 ? 'sukses' : 'sebagian';
            $jalan->catat($gagal === 0 ? 'Selesai' : "Selesai, {$gagal} tujuan gagal", 100);
        } catch (Throwable $e) {
            $jalan->status = 'gagal';
            $jalan->galat = mb_substr($e->getMessage(), 0, 2000);
            $jalan->catat('Gagal: '.mb_substr($e->getMessage(), 0, 100));
            if ($jalurZip && is_file($jalurZip)) @unlink($jalurZip);
            $jalan->jalur_lokal = null;
        } finally {
            File::deleteDirectory($kerja);
            $jalan->selesai_pada = now();
            $jalan->durasi_detik = $jalan->mulai_pada ? (int) $jalan->mulai_pada->diffInSeconds(now(), true) : 0;
            $jalan->save();
            $kunci->release();
        }

        ActivityLog::write('backup.'.($jalan->status === 'gagal' ? 'gagal' : 'selesai'),
            "{$jalan->kode}: {$jalan->status}".($jalan->ukuran_byte ? ', '.Format::ukuran($jalan->ukuran_byte) : ''), 'backup');

        if ($jalan->status !== 'gagal') {
            foreach (Tujuan::query()->where('aktif', true)->get() as $t) {
                try { Retensi::terapkan($t); } catch (Throwable) { /* dicatat per salinan */ }
            }
            self::denyut();
        }

        if (in_array($jalan->status, ['gagal', 'sebagian'], true)) {
            Pemberitahu::jalanBermasalah($jalan);
        }

        return $jalan;
    }

    private function salin(Jalan $jalan, Tujuan $t, string $berkas, int $persen): bool
    {
        $s = Salinan::create(['jalan_id' => $jalan->id, 'tujuan_id' => $t->id, 'status' => 'mengunggah', 'mulai_pada' => now()]);
        $jalan->catat('Menyalin ke '.$t->nama, $persen);
        $penggerak = $t->penggerak();

        // Kuota sempit: jalankan retensi tujuan itu dulu, lalu periksa lagi.
        try {
            $k = $penggerak->kuota();
            if ($k && $k['batas'] && ($k['batas'] - $k['terpakai']) < (int) filesize($berkas)) {
                Retensi::terapkan($t);
                $k = $penggerak->kuota();
                if ($k && $k['batas'] && ($k['batas'] - $k['terpakai']) < (int) filesize($berkas)) {
                    throw new RuntimeException('Kuota '.$t->nama.' penuh: tersisa '.Format::ukuranSisa($k).'.');
                }
            }
        } catch (RuntimeException $e) {
            $s->update(['status' => 'gagal', 'galat' => $e->getMessage(), 'selesai_pada' => now()]);

            return false;
        } catch (Throwable) {
            // Kuota tidak terbaca: tetap coba kirim.
        }

        $galat = null;
        for ($coba = 1; $coba <= 3; $coba++) {
            try {
                $h = $penggerak->kirim($jalan, $berkas);
                $s->update([
                    'status' => 'sukses', 'id_jarak_jauh' => $h['id'], 'ukuran_byte' => $h['ukuran'],
                    'checksum_cocok' => $h['checksum_cocok'], 'selesai_pada' => now(), 'galat' => null,
                ]);
                if ($t->jenis !== 'lokal' && $t->status_koneksi !== 'ok') $t->update(['status_koneksi' => 'ok', 'pesan_koneksi' => null]);

                return true;
            } catch (Throwable $e) {
                $galat = $e->getMessage();
                if ($t->status_koneksi === 'perlu_hubung') break; // percobaan ulang tidak akan menolong
                if ($coba < 3 && ! app()->runningUnitTests()) sleep($coba * 10);
            }
        }

        $s->update(['status' => 'gagal', 'galat' => mb_substr((string) $galat, 0, 1000), 'selesai_pada' => now()]);
        if ($t->jenis !== 'lokal' && $t->status_koneksi === 'ok') $t->update(['status_koneksi' => 'galat', 'pesan_koneksi' => mb_substr((string) $galat, 0, 500)]);

        return false;
    }

    /** @param list<array{n:string,b:int}> $berkas @return array<string,array{jumlah:int,byte:int}> */
    private static function ringkasFolder(array $berkas): array
    {
        $r = [];
        foreach ($berkas as $b) {
            $bagian = explode('/', $b['n']);
            $kunci = $bagian[0] === 'storage' ? implode('/', array_slice($bagian, 0, min(3, count($bagian) - 1))) : $bagian[0];
            $r[$kunci] ??= ['jumlah' => 0, 'byte' => 0];
            $r[$kunci]['jumlah']++;
            $r[$kunci]['byte'] += (int) $b['b'];
        }
        ksort($r);

        return $r;
    }

    /** Commit aplikasi saat ini, dibaca dari .git tanpa memanggil git. */
    public static function commit(): ?string
    {
        $head = @file_get_contents(base_path('.git/HEAD'));
        if (! $head) return null;
        $head = trim($head);
        if (! str_starts_with($head, 'ref: ')) return substr($head, 0, 40);

        $ref = substr($head, 5);
        $isi = @file_get_contents(base_path('.git/'.$ref));
        if ($isi) return substr(trim($isi), 0, 40);

        $packed = @file_get_contents(base_path('.git/packed-refs')) ?: '';
        if (preg_match('/^([0-9a-f]{40}) '.preg_quote($ref, '/').'$/m', $packed, $m)) return $m[1];

        return null;
    }

    /**
     * Cron server bisa berjalan sebagai root, sedangkan PHP-FPM (yang
     * melayani tombol Unduh dan menjalankan retensi dari layar) sebagai
     * www-data. Berkas milik root berizin 0640 tidak terbaca www-data,
     * jadi pemiliknya disamakan dengan pemilik folder storage.
     */
    public static function samakanPemilik(string $jalur): void
    {
        if (! function_exists('posix_geteuid') || posix_geteuid() !== 0) return;

        $pemilik = @fileowner(storage_path());
        $grup = @filegroup(storage_path());
        if ($pemilik !== false) @chown($jalur, $pemilik);
        if ($grup !== false) @chgrp($jalur, $grup);
    }

    /** Panggil URL heartbeat (Healthchecks.io, UptimeRobot) bila diisi. */
    private static function denyut(): void
    {
        $url = Setelan::heartbeat();
        if (! $url) return;

        try { Http::timeout(10)->get($url); } catch (Throwable) { /* pemantau luar akan menandai sendiri */ }
    }
}
