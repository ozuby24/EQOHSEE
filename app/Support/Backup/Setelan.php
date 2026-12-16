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

    /**
     * Penerima pemberitahuan: HANYA superadmin (administrator yang
     * alamatnya ada di daftar superadmin). Daftar alamat bebas `backup.penerima` dari Update 73 tidak
     * dipakai lagi, supaya kabar backup (lokasi, ukuran, galat server) tidak
     * bisa diarahkan ke orang di luar akun administrator.
     *
     * @return list<string>
     */
    public static function penerima(): array
    {
        /* Keamanan Tahap 0: dari para administrator itu, hanya yang
           SUPERADMIN (lihat App\Support\Superadmin). */
        return User::query()->where('is_admin', true)->whereNotNull('email')->get()
            ->filter(fn (User $u) => $u->isSuperadmin() && filter_var($u->email, FILTER_VALIDATE_EMAIL))
            ->pluck('email')->unique()->values()->all();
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
