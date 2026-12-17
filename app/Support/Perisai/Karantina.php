<?php

namespace App\Support\Perisai;

use App\Models\User;
use App\Support\Keamanan;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;

/**
 * Perisai: karantina akun (Update 88).
 *
 * Lebih keras daripada mematikan "Akun aktif" di Kelola Pengguna:
 *   - akun dinonaktifkan dan diturunkan dari administrator;
 *   - sandinya diganti acak, token "Ingat saya" dan seluruh sesinya
 *     dibatalkan, jadi sandi yang mungkin sudah bocor tidak berguna lagi;
 *   - administrator tidak dapat mengaktifkannya lagi dari Kelola
 *     Pengguna. Hanya superadmin yang melepasnya, dari layar Perisai.
 *
 * Akun tidak dihapus: data yang pernah dibuatnya tetap utuh, dan jejak
 * masuk serta aksinya tetap dapat dianalisa.
 */
final class Karantina
{
    public static function aktif(?User $u): bool
    {
        return $u !== null && $u->karantina_at !== null;
    }

    /** @return string|null pesan galat, atau null bila berhasil */
    public static function karantinakan(User $akun, string $alasan, User $oleh): ?string
    {
        if ($akun->isSuperadmin()) return 'Akun superadmin tidak dapat dikarantina.';
        if ($akun->is($oleh))       return 'Akun sendiri tidak dapat dikarantina.';
        if (self::aktif($akun))     return 'Akun ini sudah dikarantina.';

        $akun->forceFill([
            'karantina_sebelum' => ['is_admin' => (bool) $akun->is_admin, 'active' => (bool) ($akun->active ?? true)],
            'karantina_at'      => now(),
            'karantina_alasan'  => Str::limit(trim($alasan), 480, ''),
            'karantina_oleh'    => $oleh->email,
            'is_admin'          => false,
            'active'            => false,
            'password'          => Str::password(48),
            'remember_token'    => Str::random(60),
        ])->save();

        self::putusSemuaSesi($akun);

        Keamanan::catat('Akun dikarantina', $akun->email.' — '.$akun->karantina_alasan);

        return null;
    }

    /**
     * Lepas karantina: peran dan status kembali seperti sebelumnya, dengan
     * sandi baru yang ditampilkan sekali kepada superadmin.
     *
     * @return array{0: string|null, 1: string|null} [galat, sandiBaru]
     */
    public static function lepas(User $akun, User $oleh): array
    {
        if (! self::aktif($akun)) return ['Akun ini tidak sedang dikarantina.', null];

        $sebelum = (array) ($akun->karantina_sebelum ?? []);
        $sandi = Str::password(14, symbols: false);

        $akun->forceFill([
            'is_admin'          => (bool) ($sebelum['is_admin'] ?? false),
            'active'            => (bool) ($sebelum['active'] ?? true),
            'karantina_at'      => null,
            'karantina_alasan'  => null,
            'karantina_oleh'    => null,
            'karantina_sebelum' => null,
            'password'          => $sandi,
            'remember_token'    => Str::random(60),
        ])->save();

        Keamanan::catat('Karantina dilepas', $akun->email.' oleh '.$oleh->email);

        return [null, $sandi];
    }

    private static function putusSemuaSesi(User $akun): void
    {
        try {
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $akun->id)->delete();
            }
        } catch (\Throwable) {
            // Penyimpan sesi lain (berkas, redis): PastikanAktif tetap
            // mengeluarkannya pada permintaan berikutnya karena akunnya nonaktif.
        }
    }
}
