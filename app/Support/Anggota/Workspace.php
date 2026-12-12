<?php

namespace App\Support\Anggota;

use App\Models\Anggota\{Langganan, LanggananModul, Paket, Riwayat};
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Workspace Cloud (FSD §5.1): pengguna Bronze — yang tinggal di
 * perusahaan demo — membuat perusahaannya sendiri, menjadi pemiliknya,
 * dan mendapat uji coba sekali per akun (K-08): sejak Update 35 Silver
 * 7 hari (anggota.uji_coba_paket / anggota.uji_coba_hari), dibatasi
 * BatasUjiCoba sampai Berita Acara Tahap I.
 */
final class Workspace
{
    /**
     * @param  array{nama:string, izin:string, komoditas?:?string, lokasi?:?string}  $data
     */
    public static function buat(User $u, array $data): Company
    {
        return DB::transaction(function () use ($u, $data) {
            $iup = strtoupper($data['izin']) === 'IUP';

            $company = new Company([
                'name'      => trim($data['nama']),
                'code'      => self::kode($data['nama']),
                'kategori'  => $iup ? 'induk' : 'pjp',
                'izin_type' => $iup ? 'IUP' : 'IUJP',
                'commodity' => $data['komoditas'] ?? null,
                'location'  => $data['lokasi'] ?? null,
                'demo'      => false,
            ]);
            $company->forceFill(['pemilik_user_id' => $u->id])->save();

            $u->forceFill(['company_id' => $company->id])->save();

            $paket = Paket::kode(self::paketUjiCoba());
            $hari = self::hariUjiCoba(self::paketUjiCoba());

            if ($paket && $hari > 0 && ! self::pernahUjiCoba($u)) {
                $l = Langganan::create([
                    'company_id' => $company->id,
                    'paket_id'   => $paket->id,
                    'siklus'     => 'bulanan',
                    'status'     => Langganan::UJI_COBA,
                    'mulai'      => today(),
                    'berakhir'   => today()->addDays($hari),
                    'perpanjang_otomatis' => false,
                    'dibuat_oleh' => $u->id,
                ]);

                // Satu modul audit pilihan (kuota.modul_audit) — SMKP bawaannya, dapat diganti di /langganan.
                LanggananModul::create([
                    'langganan_id' => $l->id, 'modul' => 'audit.smkp', 'sumber' => 'pilihan',
                    'mulai' => today(), 'berakhir' => null,
                ]);

                Riwayat::catat($l, 'uji_coba', [
                    'user_id' => $u->id, 'paket_baru_id' => $paket->id, 'oleh' => 'user',
                    'data' => ['hari' => $hari],
                ]);
            }

            Hak::lupakan();

            /* Uji coba memuat satu modul audit: pemilik langsung menjadi
               auditor workspace-nya sendiri (Update 31). */
            PeranWorkspace::selaraskan($company);

            return $company;
        });
    }

    /** Kode paket uji coba workspace baru (bawaan SILVER sejak Update 35). */
    public static function paketUjiCoba(): string
    {
        $kode = strtoupper((string) config('anggota.uji_coba_paket', Paket::SILVER));

        return in_array($kode, Paket::URUTAN, true) ? $kode : Paket::SILVER;
    }

    /** Lama uji coba untuk paket ini; 0 bila paket ini bukan paket uji coba. */
    public static function hariUjiCoba(string $kode): int
    {
        return strtoupper($kode) === self::paketUjiCoba() ? max(0, (int) config('anggota.uji_coba_hari', 7)) : 0;
    }

    /**
     * Uji coba untuk teks layar dan surel — satu sumber, supaya tidak ada lagi
     * halaman yang menjanjikan "Gold 14 hari" sesudah aturannya berubah.
     *
     * @return array{paket:string, nama:string, hari:int}
     */
    public static function ujiCoba(): array
    {
        $kode = self::paketUjiCoba();

        return ['paket' => $kode, 'nama' => ucfirst(strtolower($kode)), 'hari' => self::hariUjiCoba($kode)];
    }

    /** Satu uji coba per akun, dicatat di riwayat menurut user_id. */
    public static function pernahUjiCoba(User $u): bool
    {
        return Riwayat::query()->where('user_id', $u->id)->where('peristiwa', 'uji_coba')->exists();
    }

    /** Pemilik workspace (atau admin platform) yang boleh mengurus langganan. */
    public static function pemilik(?User $u): bool
    {
        if (! $u) return false;
        if ($u->isAdmin()) return true;

        /* Akun demo (Update 52) tidak mengurus langganan sandbox-nya:
           pembayaran di sana akan berhenti bersama akunnya. */
        if (\App\Support\Demo\AkunDemo::aktif($u)) return false;

        $c = $u->company;

        return $c && ! $c->demo && (int) $c->pemilik_user_id === (int) $u->id;
    }

    public static function kode(string $nama): string
    {
        $inisial = collect(preg_split('/\s+/', Str::upper(Str::ascii($nama))))
            ->reject(fn ($k) => in_array($k, ['PT', 'CV', 'TBK', 'PT.', 'CV.'], true) || $k === '')
            ->map(fn ($k) => substr(preg_replace('/[^A-Z0-9]/', '', $k), 0, 1))
            ->implode('');

        return substr($inisial ?: 'WS', 0, 4).'-'.strtoupper(Str::random(4));
    }
}
