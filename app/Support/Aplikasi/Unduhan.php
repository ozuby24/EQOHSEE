<?php

namespace App\Support\Aplikasi;

use App\Models\Pengaturan;
use App\Support\Iklan\Jaringan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Unduhan aplikasi Android EQOHSEE (PASANG Update 54).
 *
 * BERKAS. Admin mengunggah APK dari Administrasi › Monetisasi › Unduh
 * Aplikasi, atau mengisi tautan https ke berkas yang disimpan di tempat
 * lain (rilis GitHub, Google Drive, penyimpanan objek). Berkas unggahan
 * disimpan di disk `local` (storage/app/private/aplikasi), bukan di
 * public/: hanya dapat diambil lewat rute unduhan, sehingga gerbang iklan
 * tidak dapat dilompati dengan alamat langsung.
 *
 * GERBANG IKLAN. Bila dinyalakan, pengunjung melihat layar sponsor penuh
 * (1–3 langkah, masing-masing dengan hitung mundur) sebelum tombol unduh
 * terbuka. Bawaannya MATI, dan sengaja:
 *  - hanya Monetag (Multitag di halaman itu + Direct Link sebagai tautan
 *    sponsor). Halaman unduhan tidak pernah memuat unit AdSense — AdSense
 *    melarang memaksa orang melihat iklan untuk mendapatkan sesuatu;
 *  - tautan sponsor DITAWARKAN, tidak diwajibkan. Mewajibkan klik iklan
 *    adalah klik berinsentif, yang ditolak jaringan iklan dan membuat
 *    pendapatannya dibatalkan;
 *  - admin dan akun berbayar tidak pernah melihat gerbangnya: paket
 *    berbayar membeli "tanpa iklan", dan klik admin pada iklannya sendiri
 *    dihitung klik palsu.
 */
final class Unduhan
{
    public const RUTE = 'aplikasi.unduh';

    public const DISK = 'local';

    public const FOLDER = 'aplikasi';

    /** Batas unggahan di aplikasi (KB). Batas PHP/nginx di server tetap berlaku. */
    public const MAKS_KB = 204800;

    /** Sesi: waktu layar gerbang dibuka, dan izin unduh setelah gerbang selesai. */
    public const SESI_MULAI = 'aplikasi.unduh.mulai';

    public const SESI_IZIN = 'aplikasi.unduh.izin';

    /** Izin unduh berlaku sekian menit sesudah gerbang selesai. */
    public const IZIN_MENIT = 15;

    public const DETIK_BAWAAN = 15;

    public const LANGKAH_BAWAAN = 2;

    /**
     * Keterangan rilis yang tersimpan.
     *
     * @return array{sumber:?string, berkas:?string, tautan:?string, nama:string, versi:string,
     *   ukuran:?int, sha256:?string, catatan:string, android:string, diperbarui:?string, tampil:bool}
     */
    public static function rilis(): array
    {
        $s = array_filter(Pengaturan::semua(), fn ($k) => str_starts_with((string) $k, 'aplikasi.apk.'), ARRAY_FILTER_USE_KEY);
        $t = fn (string $k) => trim((string) ($s["aplikasi.apk.$k"] ?? ''));

        $berkas = $t('berkas');
        if ($berkas !== '' && ! Storage::disk(self::DISK)->exists($berkas)) $berkas = '';
        $tautan = self::tautanSah($t('tautan')) ? $t('tautan') : '';

        return [
            'sumber'     => $berkas !== '' ? 'berkas' : ($tautan !== '' ? 'tautan' : null),
            'berkas'     => $berkas ?: null,
            'tautan'     => $tautan ?: null,
            'nama'       => $t('nama') ?: 'EQOHSEE.apk',
            'versi'      => $t('versi'),
            'ukuran'     => $berkas !== '' ? (int) Storage::disk(self::DISK)->size($berkas) : (ctype_digit($t('ukuran')) ? (int) $t('ukuran') : null),
            'sha256'     => preg_match('/^[a-f0-9]{64}$/', $t('sha256')) ? $t('sha256') : null,
            'catatan'    => $t('catatan'),
            'android'    => $t('android'),
            'diperbarui' => $t('diperbarui') ?: null,
            // Halaman unduhan tampil di menu dan halaman depan hanya bila admin menyalakannya.
            'tampil'     => ($s['aplikasi.apk.tampil'] ?? '1') === '1',
        ];
    }

    /** @return array{aktif:bool, detik:int, langkah:int} */
    public static function gerbang(): array
    {
        $aktif   = Pengaturan::ambil('iklan.unduh.gerbang', '0') === '1';
        $detik   = (int) Pengaturan::ambil('iklan.unduh.detik', (string) self::DETIK_BAWAAN);
        $langkah = (int) Pengaturan::ambil('iklan.unduh.langkah', (string) self::LANGKAH_BAWAAN);

        return [
            'aktif'   => $aktif,
            'detik'   => max(5, min(60, $detik ?: self::DETIK_BAWAAN)),
            'langkah' => max(1, min(3, $langkah ?: self::LANGKAH_BAWAAN)),
        ];
    }

    /**
     * Pengunjung ini harus melewati gerbang iklan?
     *
     * Pengunjung tanpa akun: ya, bila gerbangnya menyala dan domainnya
     * terdaftar. Akun: hanya yang memang diperlihatkan iklan (paket gratis,
     * akun demo) — tidak pernah admin, tidak pernah paket berbayar.
     */
    public static function perluIklan(Request $r): bool
    {
        if (! self::gerbang()['aktif'] || ! Jaringan::hostDiizinkan($r)) return false;

        $u = $r->user();
        if ($u === null) return true;
        if ($u->isAdmin()) return false;

        return Jaringan::bolehMelihat($u);
    }

    /** Tautan sponsor Monetag (Direct Link dari Pengaturan Monetisasi), atau null. */
    public static function tautanSponsor(): ?string
    {
        $t = Jaringan::pengaturan()['monetag']['tautan'] ?? '';

        return Jaringan::tautanSah($t) ? $t : null;
    }

    /** Tautan berkas di luar server: https, tanpa akun di dalam alamatnya. */
    public static function tautanSah(?string $url): bool
    {
        if (! is_string($url) || $url === '' || strlen($url) > 500) return false;
        $p = parse_url($url);

        return is_array($p) && strtolower($p['scheme'] ?? '') === 'https' && ! empty($p['host'])
            && ! isset($p['user']) && ! isset($p['pass']);
    }

    /** Detik minimum yang harus berlalu sejak layar dibuka sebelum izin diberikan. */
    public static function detikMinimum(): int
    {
        $g = self::gerbang();

        // Toleransi 2 detik per langkah untuk jam peramban yang sedikit berbeda.
        return max(0, $g['detik'] * $g['langkah'] - 2 * $g['langkah']);
    }

    /** Ukuran yang terbaca manusia: "15,2 MB". */
    public static function ukuranTeks(?int $b): ?string
    {
        if (! $b) return null;
        if ($b < 1048576) return number_format($b / 1024, 0, ',', '.').' KB';

        return number_format($b / 1048576, 1, ',', '.').' MB';
    }
}
