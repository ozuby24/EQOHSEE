<?php

namespace App\Support\Anggota;

use App\Models\Anggota\Paket;
use App\Models\Pengaturan;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Akses modul per paket (PASANG Update 56) — keputusan pemilik, 13 Des 2026:
 *
 *   Gratis (Bronze)  semua modul terkunci. Modul dibuka dengan menonton
 *                    iklan, untuk sementara (bawaan 60 menit) dan HANYA BACA:
 *                    akun gratis memakai perusahaan demo bersama, dan data
 *                    bersama itu tidak boleh diubah siapa pun di antara mereka.
 *   Silver           modul yang dipilih admin (Administrasi › Monetisasi ›
 *                    Akses Modul per Paket), ditambah modul audit pilihan dan
 *                    add-on yang dibeli workspace itu.
 *   Gold ke atas     semua modul, termasuk Paket Safety, ESG, dan ERP.
 *
 * Kuota (pengguna, IUJP, penyimpanan, kredit AI) dan fitur bukan modul
 * (ekspor, konsolidasi) tetap mengikuti Katalog — yang diatur di sini
 * hanya modul mana yang terbuka.
 *
 * Diterapkan Hak::susun SESUDAH nilai basis data dibaca, sehingga berlaku
 * walau `anggota:paket` belum dijalankan ulang di server.
 */
final class AksesPaket
{
    /** app_settings: daftar kunci modul Silver (JSON). Tidak ada = bawaan Katalog. */
    public const KUNCI_SILVER = 'akses.silver.modul';

    public const KUNCI_IKLAN_AKTIF = 'akses.gratis.iklan';
    public const KUNCI_IKLAN_MENIT = 'akses.gratis.menit';
    public const KUNCI_IKLAN_DETIK = 'akses.gratis.detik';

    public const MENIT_BAWAAN = 60;
    public const DETIK_BAWAAN = 15;

    /** Batas isian admin. */
    public const MENIT_MIN = 5;
    public const MENIT_MAKS = 1440;
    public const DETIK_MIN = 5;
    public const DETIK_MAKS = 60;

    /** Nilai hak modul yang dibuka iklan: terbuka, hanya baca (Hak::hanyaBaca). */
    public const NILAI_IKLAN = 'demo';

    /** Sesi: waktu tayangan iklan pembuka akses dimulai, per kunci. */
    public const SESI_MULAI = 'hak.iklan.mulai';

    /**
     * Seluruh kunci hak yang berupa modul — yang diatur per paket.
     *
     * @return list<string>
     */
    public static function semuaModul(): array
    {
        return array_values(array_unique(array_merge(
            array_keys(Katalog::AUDIT),
            array_values(Katalog::MODUL_MENU),
            ['modul.lms.perusahaan'],
        )));
    }

    public static function modul(string $kunci): bool
    {
        return in_array($kunci, self::semuaModul(), true);
    }

    /**
     * Daftar untuk layar admin: kunci, nama, dan kelompoknya.
     *
     * @return list<array{kunci:string, nama:string, grup:string}>
     */
    public static function daftar(): array
    {
        $grup = function (string $k): string {
            if (isset(Katalog::AUDIT[$k])) return 'Modul audit';
            if ($k === 'modul.hazrep') return 'Hazard & Inspeksi';
            if (in_array($k, Katalog::MODUL_KHUSUS, true)) return 'Aplikasi di luar tambang';
            $t = Katalog::paketTambahanUntuk($k);

            return $t ? Katalog::PAKET_TAMBAHAN[$t]['nama'] : 'Lainnya';
        };

        return array_map(fn ($k) => [
            'kunci' => $k,
            'nama'  => $k === 'modul.lms.perusahaan' ? 'Learning Center perusahaan' : Katalog::namaKunci($k),
            'grup'  => $grup($k),
        ], self::semuaModul());
    }

    /* ───────────────────────── Silver ───────────────────────── */

    /** Pilihan admin untuk Silver, atau null bila belum pernah diatur. @return list<string>|null */
    public static function silver(): ?array
    {
        $isi = Pengaturan::ambil(self::KUNCI_SILVER);
        if ($isi === null) return null;

        $daftar = json_decode($isi, true);
        if (! is_array($daftar)) return null;

        return array_values(array_intersect(self::semuaModul(), array_map('strval', $daftar)));
    }

    /** Bawaan Silver bila admin belum memilih: modul yang terbuka di Katalog. @return list<string> */
    public static function silverBawaan(): array
    {
        $f = Katalog::paket()[Paket::SILVER]['fitur'];

        return array_values(array_filter(self::semuaModul(), fn ($k) => ($f[$k] ?? '0') === '1'));
    }

    /** @return list<string> */
    public static function silverBerlaku(): array
    {
        return self::silver() ?? self::silverBawaan();
    }

    /** @param list<string> $kunci */
    public static function simpanSilver(array $kunci): void
    {
        $sah = array_values(array_intersect(self::semuaModul(), $kunci));
        Pengaturan::simpan([self::KUNCI_SILVER => json_encode($sah)]);
        Hak::lupakan();
    }

    /* ───────────────────────── Gratis ───────────────────────── */

    /** @return array{aktif:bool, menit:int, detik:int} */
    public static function iklan(): array
    {
        $menit = (int) Pengaturan::ambil(self::KUNCI_IKLAN_MENIT, (string) self::MENIT_BAWAAN);
        $detik = (int) Pengaturan::ambil(self::KUNCI_IKLAN_DETIK, (string) self::DETIK_BAWAAN);

        return [
            'aktif' => Pengaturan::ambil(self::KUNCI_IKLAN_AKTIF, '1') === '1',
            'menit' => max(self::MENIT_MIN, min(self::MENIT_MAKS, $menit ?: self::MENIT_BAWAAN)),
            'detik' => max(self::DETIK_MIN, min(self::DETIK_MAKS, $detik ?: self::DETIK_BAWAAN)),
        ];
    }

    /* ───────────────────────── aturan ───────────────────────── */

    /**
     * Terapkan akses modul paket ini ke matriks fitur.
     *
     * @param array<string,string> $fitur
     * @return array<string,string>
     */
    public static function terapkan(string $kode, array $fitur): array
    {
        $peringkat = array_search($kode, Paket::URUTAN, true);
        $gold = array_search(Paket::GOLD, Paket::URUTAN, true);

        if ($peringkat !== false && $peringkat >= $gold) {
            foreach (self::semuaModul() as $k) $fitur[$k] = '1';

            return $fitur;
        }

        if ($kode === Paket::SILVER) {
            $buka = self::silverBerlaku();
            foreach (self::semuaModul() as $k) $fitur[$k] = in_array($k, $buka, true) ? '1' : '0';

            return $fitur;
        }

        // Gratis: semuanya terkunci; Hak menambahkan yang dibuka iklan.
        foreach (self::semuaModul() as $k) $fitur[$k] = '0';

        return $fitur;
    }

    /* ───────────────────────── buka dengan iklan ───────────────────────── */

    private static function kunciCache(int $userId): string
    {
        return "hak:iklan:buka:{$userId}";
    }

    /**
     * Modul yang sedang terbuka karena iklan, dengan waktu berakhirnya.
     *
     * @return array<string,int> kunci → stempel waktu berakhir
     */
    public static function bukaan(User $u): array
    {
        $isi = Cache::get(self::kunciCache((int) $u->id), []);
        if (! is_array($isi)) return [];

        $kini = now()->getTimestamp();

        return array_filter($isi, fn ($sampai, $k) => is_string($k) && (int) $sampai > $kini, ARRAY_FILTER_USE_BOTH);
    }

    /** Catat modul dibuka iklan; mengembalikan stempel waktu berakhirnya. */
    public static function buka(User $u, string $kunci): int
    {
        $menit = self::iklan()['menit'];
        $sampai = now()->addMinutes($menit)->getTimestamp();

        $isi = self::bukaan($u);
        $isi[$kunci] = $sampai;
        Cache::put(self::kunciCache((int) $u->id), $isi, now()->addMinutes($menit + 5));
        Hak::lupakan();

        return $sampai;
    }

    /**
     * Akun ini boleh membuka modul ini dengan menonton iklan? Hanya akun
     * paket gratis (yang memang diperlihatkan iklan), di Cloud, bila admin
     * menyalakannya, untuk kunci modul yang sedang tertutup baginya.
     */
    public static function bolehBukaDenganIklan(?User $u, string $kunci): bool
    {
        if (! $u || $u->isAdmin() || ! Hak::cloud()) return false;
        if (! self::modul($kunci) || ! self::iklan()['aktif']) return false;
        if (Hak::nilai($u, 'iklan.pembuka_modul') !== '1') return false;

        return ! Hak::boleh($u, $kunci);
    }

    /** Modul menu (Menu::all) untuk sebuah kunci hak — dipakai memilih kampanye iklan. */
    public static function modulMenu(string $kunci): string
    {
        if ($kunci === 'audit.lingkungan') return 'lingkungan';

        $m = array_search($kunci, Katalog::MODUL_MENU, true);

        return $m === false ? 'lms' : $m;
    }
}
