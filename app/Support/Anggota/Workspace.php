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
 * dan mendapat uji coba Gold sekali per akun (K-08).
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

            $gold = Paket::kode(Paket::GOLD);
            $hari = (int) ($gold?->uji_coba_hari ?: config('anggota.uji_coba_hari', 14));

            if ($gold && $hari > 0 && ! self::pernahUjiCoba($u)) {
                $l = Langganan::create([
                    'company_id' => $company->id,
                    'paket_id'   => $gold->id,
                    'siklus'     => 'bulanan',
                    'status'     => Langganan::UJI_COBA,
                    'mulai'      => today(),
                    'berakhir'   => today()->addDays($hari),
                    'perpanjang_otomatis' => false,
                    'dibuat_oleh' => $u->id,
                ]);

                // Gold: satu modul audit pilihan — SMKP bawaannya, dapat diganti di /langganan.
                LanggananModul::create([
                    'langganan_id' => $l->id, 'modul' => 'audit.smkp', 'sumber' => 'pilihan',
                    'mulai' => today(), 'berakhir' => null,
                ]);

                Riwayat::catat($l, 'uji_coba', [
                    'user_id' => $u->id, 'paket_baru_id' => $gold->id, 'oleh' => 'user',
                    'data' => ['hari' => $hari],
                ]);
            }

            Hak::lupakan();

            /* Uji coba Gold memuat satu modul audit: pemilik langsung menjadi
               auditor workspace-nya sendiri (Update 31). */
            PeranWorkspace::selaraskan($company);

            return $company;
        });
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
