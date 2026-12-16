<?php

namespace App\Support\Backup;

use App\Models\{Pengaturan, User};

/**
 * Pengaturan modul backup yang diubah dari layar (tabel app_settings,
 * kunci berawalan `backup.`). Sandi arsip disimpan terenkripsi APP_KEY
 * dan tidak pernah dikirim kembali ke peramban.
 */
final class Setelan
{
    public const SANDI = 'backup.sandi_arsip';

    /** Sandi arsip, atau null bila belum diatur. */
    public static function sandi(): ?string
    {
        $s = Pengaturan::rahasia(self::SANDI);

        return $s !== null && $s !== '' ? $s : null;
    }

    /** Backup hanya dijalankan bila sandi arsip sudah ada (keputusan K1). */
    public static function siap(): bool
    {
        return self::sandi() !== null;
    }

    /** `.env` ikut dicadangkan, terenkripsi lapis dua (keputusan K2). */
    public static function sertakanEnv(): bool
    {
        return Pengaturan::ambil('backup.sertakan_env', '1') === '1';
    }

    /** @return list<string> alamat surel penerima pemberitahuan */
    public static function penerima(): array
    {
        $isi = (string) Pengaturan::ambil('backup.penerima', '');
        $daftar = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $isi) ?: []),
            fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));

        if ($daftar !== []) return $daftar;

        /* Keamanan Tahap 0: pemberitahuan backup hanya ke SUPERADMIN,
           bukan ke setiap administrator. */
        return User::query()->where('is_admin', true)->whereNotNull('email')->get()
            ->filter(fn (User $u) => $u->isSuperadmin() && filter_var($u->email, FILTER_VALIDATE_EMAIL))
            ->pluck('email')->values()->all();
    }

    /** Jam tanpa backup penuh yang sukses sebelum peringatan dikirim. */
    public static function ambangJam(): int
    {
        return max(2, (int) Pengaturan::ambil('backup.ambang_jam', '26'));
    }

    public static function heartbeat(): ?string
    {
        $u = trim((string) Pengaturan::ambil('backup.heartbeat', ''));

        return $u !== '' && str_starts_with($u, 'https://') ? $u : null;
    }

    public static function ringkasanMingguan(): bool
    {
        return Pengaturan::ambil('backup.ringkasan_mingguan', '0') === '1';
    }
}
