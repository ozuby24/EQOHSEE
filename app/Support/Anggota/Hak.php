<?php

namespace App\Support\Anggota;

use App\Models\Anggota\{Fitur, Langganan, Paket};
use App\Models\Company;
use App\Models\Pembelian\Lisensi;
use App\Models\User;

/**
 * Satu-satunya sumber keputusan hak akses (FSD §4).
 *
 *   Hak::boleh($user, 'audit.smkp')      bool — modul/fitur
 *   Hak::hanyaBaca($user, 'audit.smkp')  masa terbatas, atau demo Bronze
 *   Hak::kuota($user, 'kuota.iujp')      int, -1 = tak terbatas
 *   Hak::ringkas($user)                  props Inertia (paket, status, lencana, iklan)
 *
 * ── URUTAN ──
 *  0. Admin platform (users.is_admin) → boleh semua, kecuali iklan.*.
 *  1. Mode dedicated (bawaan) → boleh semua. Bila ANGGOTA_DEDICATED_LISENSI
 *     dinyalakan: modul berlisensi perusahaan pengguna saja (+ modul terbuka).
 *  2. Mode cloud → paket langganan hidup workspace (Bronze bila tidak ada)
 *     + modul audit pilihan/tambahan + paket tarif tetap/ERP yang dibeli.
 *     Masa terbatas: hanya baca (+ ekspor).
 *
 * Hasil dihafal per permintaan; PastikanHak memanggil lupakan() di awal
 * setiap permintaan dan Siklus memanggilnya setiap kali langganan berubah.
 */
final class Hak
{
    /** @var array<int, array> */
    private static array $memo = [];

    public static function cloud(): bool
    {
        return config('anggota.mode') === 'cloud';
    }

    /** Apakah mesin hak membatasi apa pun di pemasangan ini. */
    public static function aktif(): bool
    {
        return self::cloud() || (bool) config('anggota.dedicated_lisensi');
    }

    public static function lupakan(): void
    {
        self::$memo = [];
    }

    public static function boleh(?User $u, string $kunci): bool
    {
        if (! $u) return false;

        if ($u->isAdmin()) return ! str_starts_with($kunci, 'iklan.');

        if (! self::cloud()) return self::bolehDedicated($u, $kunci);

        $nilai = self::nilai($u, $kunci);

        return $nilai !== null && $nilai !== '0' && $nilai !== '';
    }

    /** Boleh membuka modul menu ini (kunci Menu::all). */
    public static function bolehModul(?User $u, string $modulMenu): bool
    {
        $kunci = Katalog::MODUL_MENU[$modulMenu] ?? null;

        return $kunci === null ? true : self::boleh($u, $kunci);
    }

    /**
     * Hanya boleh membaca: masa terbatas, atau modul audit demo milik
     * Bronze (perusahaan demo dipakai bersama semua Bronze — tidak boleh
     * diubah siapa pun di antara mereka).
     */
    public static function hanyaBaca(?User $u, string $kunci): bool
    {
        if (! $u || $u->isAdmin() || ! self::cloud()) return false;

        $r = self::hitung($u);
        if ($r['status'] === Langganan::TERBATAS) return true;

        return ($r['fitur'][$kunci] ?? null) === 'demo';
    }

    /** Kuota paket workspace pengguna; -1 = tak terbatas. */
    public static function kuota(?User $u, string $kunci): int
    {
        if (! $u || $u->isAdmin() || ! self::cloud()) return -1;

        return (int) (self::hitung($u)['fitur'][$kunci] ?? 0);
    }

    public static function nilai(User $u, string $kunci): ?string
    {
        return self::hitung($u)['fitur'][$kunci] ?? null;
    }

    public static function langganan(?User $u): ?Langganan
    {
        return $u ? self::hitung($u)['langganan'] : null;
    }

    public static function paket(?User $u): ?Paket
    {
        return $u ? self::hitung($u)['paket'] : null;
    }

    /**
     * Ringkasan untuk layar (props Inertia `hak`). Hanya untuk tampilan —
     * setiap keputusan tetap diperiksa ulang di server.
     *
     * @return array<string,mixed>|null null di mode dedicated
     */
    public static function ringkas(?User $u): ?array
    {
        if (! $u || ! self::cloud()) return null;

        $r = self::hitung($u);
        $l = $r['langganan'];
        $paket = $r['paket'];
        $company = $u->company;

        return [
            'mode'      => 'cloud',
            'paket'     => $paket?->kode ?? Paket::BRONZE,
            'namaPaket' => $paket?->nama ?? 'Bronze — Free',
            'lencana'   => $u->isAdmin() ? null : ($paket?->lencana ?? 'perunggu'),
            'status'    => $l?->status,
            'statusLabel' => $l?->label(),
            'berakhir'  => $l?->berakhir?->toDateString(),
            'sisaHari'  => $l?->sisaHari(),
            'iklan'     => self::boleh($u, 'iklan.pembuka_modul'),
            'demo'      => (bool) $company?->demo,
            'pemilik'   => $company && (int) $company->pemilik_user_id === (int) $u->id,
            'workspace' => $company && ! $company->demo,
            'pernahUjiCoba' => Workspace::pernahUjiCoba($u),
            // Paket & lama uji coba (Update 35: Silver 7 hari) — satu sumber teks layar.
            'ujiCoba'   => Workspace::ujiCoba(),
            // Penawaran lanjut personal sesudah uji coba (Update 33) — chip, pop-up, harga.
            'penawaran' => Konversi::penawaran($u),
        ];
    }

    /**
     * Paket termurah (dapat dibeli sendiri) yang membuka kunci ini, dan
     * paket tambahan yang dibutuhkan bila ada — untuk layar Terkunci.
     *
     * @return array{paket:?string, nama:?string, harga:?int, tambahan:?string, namaTambahan:?string}
     */
    public static function pembuka(string $kunci): array
    {
        $tambahan = Katalog::paketTambahanUntuk($kunci);
        $semua = Katalog::paket();

        foreach (Paket::URUTAN as $kode) {
            $def = $semua[$kode];
            // Akses modul per paket (Update 56) menimpa matriks Katalog untuk kunci modul.
            $nilai = AksesPaket::terapkan($kode, $def['fitur'])[$kunci] ?? '0';
            $langsung = $nilai !== '0' && $nilai !== 'demo';

            $buka = $langsung
                || (str_starts_with($kunci, 'audit.') && (int) ($def['fitur']['kuota.modul_audit'] ?? 0) !== 0)
                || ($tambahan && in_array($kode, Katalog::BOLEH_TAMBAHAN_PAKET, true));

            if ($buka && $def['dapat_dibeli_sendiri']) {
                $perluTambahan = $langsung ? null : $tambahan;

                return [
                    'paket' => $kode, 'nama' => $def['nama'], 'harga' => $def['harga_bulanan'],
                    'tambahan' => $perluTambahan,
                    'namaTambahan' => $perluTambahan ? Katalog::PAKET_TAMBAHAN[$perluTambahan]['nama'] : null,
                ];
            }
        }

        return ['paket' => Paket::VVIP, 'nama' => $semua['VVIP']['nama'], 'harga' => null,
            'tambahan' => null, 'namaTambahan' => null];
    }

    /* ───────────────────────── dalaman ───────────────────────── */

    private static function bolehDedicated(User $u, string $kunci): bool
    {
        if (! config('anggota.dedicated_lisensi')) return true;

        // Kunci yang bukan modul (fitur, kuota) tidak dibatasi lisensi.
        $modul = array_search($kunci, Katalog::MODUL_MENU, true);
        if ($modul === false) return ! str_starts_with($kunci, 'iklan.');

        $berlaku = Lisensi::query()
            ->where('company_id', $u->company_id)
            ->where('aktif', true)
            ->where(fn ($q) => $q->whereNull('berakhir')->orWhere('berakhir', '>=', today()))
            ->get(['modul_kunci']);

        // Lisensi paket menyeluruh (tanpa modul_kunci) membuka semuanya.
        return $berlaku->contains(fn ($l) => $l->modul_kunci === null || $l->modul_kunci === $modul);
    }

    /** @return array{paket:?Paket, langganan:?Langganan, status:?string, fitur:array<string,string>} */
    private static function hitung(User $u): array
    {
        return self::$memo[$u->id] ??= self::susun($u);
    }

    private static function susun(User $u): array
    {
        /* Akun demo yang masih berlaku (Update 52): semua modul terbuka di
           sandbox-nya, tanpa langganan dan tanpa batas uji coba. Yang
           sudah berakhir tidak pernah sampai di sini — PastikanAktif
           mengeluarkannya lebih dulu. */
        if (\App\Support\Demo\AkunDemo::aktif($u)) {
            return ['paket' => Paket::kode(Paket::VVIP), 'langganan' => null, 'status' => null,
                'fitur' => \App\Support\Demo\AkunDemo::fitur()];
        }

        $l = Langganan::hidupUntuk($u->company_id);

        /* IUJP terhubung (Update 31) memakai langganan workspace induknya:
           "Gold — hingga 3 IUJP" berarti orang di IUJP itu bekerja dengan
           paket Gold, bukan sebagai Bronze yang hanya dapat membaca. */
        if (! $l && $u->company?->parent_id) {
            $akar = PeranWorkspace::akar($u->company);
            if ($akar && $akar->id !== $u->company_id) $l = Langganan::hidupUntuk($akar->id);
        }
        $paket = $l?->paket ?? Paket::kode(Paket::BRONZE);
        $kode = $paket?->kode ?? Paket::BRONZE;

        $fitur = Katalog::paket()[$kode]['fitur'] ?? [];

        if ($paket) {
            foreach (Fitur::query()->where('paket_id', $paket->id)->get(['kunci', 'nilai']) as $f) {
                $fitur[$f->kunci] = $f->nilai;
            }
        }

        /* Akses modul per paket (Update 56): Gold ke atas semua modul,
           Silver pilihan admin, gratis tertutup. Sesudah nilai basis data,
           supaya berlaku walau anggota:paket belum dijalankan ulang. */
        $fitur = AksesPaket::terapkan($kode, $fitur);

        if ($l) {
            // Modul audit pilihan & tambahan yang berlaku.
            foreach ($l->modul()->get() as $m) {
                if ($m->berlaku()) $fitur[$m->modul] = '1';
            }

            // Paket tarif tetap & ERP yang dibeli.
            foreach ($l->tambahan()->get() as $t) {
                if (! $t->berlaku()) continue;
                foreach (Katalog::PAKET_TAMBAHAN[$t->kode]['kunci'] ?? [] as $k) $fitur[$k] = '1';
            }

            // Uji coba & berbayar tidak pernah melihat iklan.
            $fitur['iklan.tampil'] = '0';
            $fitur['iklan.pembuka_modul'] = '0';
        } elseif (($fitur['iklan.pembuka_modul'] ?? '0') === '1') {
            /* Paket gratis: modul yang dibuka dengan menonton iklan, sampai
               waktunya habis — hanya baca (Update 56). */
            foreach (array_keys(AksesPaket::bukaan($u)) as $k) {
                if (($fitur[$k] ?? '0') === '0') $fitur[$k] = AksesPaket::NILAI_IKLAN;
            }
        }

        /* Tanpa langganan hidup = Bronze, juga bagi workspace yang
           langganannya sudah berhenti: sejak Update 56 semua modul terkunci
           dan dibuka sementara dengan menonton iklan — bernilai 'demo',
           datanya terbaca (tidak pernah dihapus) tetapi tidak dapat diubah
           sampai berlangganan lagi. Perusahaan lama yang dipindah ke Cloud diberi paket lebih
           dulu lewat anggota:berikan (PASANG Update 28). */
        return ['paket' => $paket, 'langganan' => $l, 'status' => $l?->status, 'fitur' => $fitur];
    }
}
