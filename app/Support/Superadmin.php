<?php

namespace App\Support;

use App\Models\{Pengaturan, User};

/**
 * Superadmin — satu tingkat di atas administrator (keamanan Tahap 0).
 *
 * Sebelum ini EQOHSEE hanya mengenal satu tingkat: is_admin. Setiap
 * administrator dapat membuat administrator lain, sehingga satu akun
 * admin yang dicuri cukup untuk menanam akun admin baru yang tidak
 * dikenal siapa pun.
 *
 * Sekarang hanya superadmin yang dapat:
 *   - mengangkat atau mencabut administrator, dan mengubah, menonaktifkan
 *     atau menghapus akun administrator;
 *   - membuka Keamanan & Jaringan dan Backup Data;
 *   - menambah dan mencabut superadmin lain.
 *
 * ── Siapa superadmin ──
 *
 * Akarnya DITULIS DI KODE (AKAR), bukan di basis data atau di .env:
 * penyerang yang menjadi admin lewat aplikasi tidak dapat menambah
 * dirinya ke sana, dan .env yang kosong tidak membuat daftarnya hilang.
 * Superadmin tambahan diangkat superadmin lain lewat layar Superadmin,
 * disimpan di app_settings, dan dapat dicabut. Akar tidak dapat dicabut.
 *
 * Alamat di daftar saja tidak cukup. Akunnya juga harus is_admin, aktif,
 * dan surelnya SUDAH TERVERIFIKASI — pendaftaran memakai alamat akar yang
 * belum punya akun tidak akan pernah lolos verifikasi kode surel.
 */
final class Superadmin
{
    /** Akar superadmin — hanya dapat diubah lewat kode. */
    public const AKAR = ['febrian@eqohsee.id', 'febrian24z@gmail.com'];

    /** Kunci app_settings untuk superadmin tambahan (dipisah koma). */
    public const KUNCI = 'superadmin_tambahan';

    /** @return array<int, string> */
    public static function akar(): array
    {
        return array_values(array_unique(array_map([self::class, 'normal'], self::AKAR)));
    }

    /** @return array<int, string> */
    public static function tambahan(): array
    {
        try {
            $teks = (string) Pengaturan::ambil(self::KUNCI, '');
        } catch (\Throwable) {
            // Tabel pengaturan belum ada (migrasi belum jalan): cukup akar.
            return [];
        }

        $daftar = array_filter(array_map([self::class, 'normal'], preg_split('/[,;\s]+/', $teks) ?: []));

        return array_values(array_diff(array_unique($daftar), self::akar()));
    }

    /** @return array<int, string> */
    public static function daftar(): array
    {
        return array_values(array_unique(array_merge(self::akar(), self::tambahan())));
    }

    /** Alamat ini tercantum sebagai superadmin (tanpa memeriksa akunnya). */
    public static function alamat(?string $email): bool
    {
        $e = self::normal($email);

        return $e !== '' && in_array($e, self::daftar(), true);
    }

    public static function akarKah(?string $email): bool
    {
        return in_array(self::normal($email), self::akar(), true);
    }

    /** Akun ini benar-benar superadmin. */
    public static function adalah(?User $u): bool
    {
        return $u !== null
            && $u->isAdmin()
            && (bool) $u->active
            && $u->hasVerifiedEmail()
            && self::alamat($u->email);
    }

    public static function tambah(string $email): void
    {
        $e = self::normal($email);
        if ($e === '' || self::alamat($e)) return;

        Pengaturan::simpan([self::KUNCI => implode(',', array_merge(self::tambahan(), [$e]))]);
    }

    /** Mencabut superadmin tambahan. Akar tidak dapat dicabut. */
    public static function cabut(string $email): bool
    {
        $e = self::normal($email);
        if (self::akarKah($e) || ! in_array($e, self::tambahan(), true)) return false;

        $sisa = array_values(array_diff(self::tambahan(), [$e]));
        Pengaturan::simpan([self::KUNCI => $sisa === [] ? null : implode(',', $sisa)]);

        return true;
    }

    private static function normal(?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }
}
