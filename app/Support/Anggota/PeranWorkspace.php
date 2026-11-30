<?php

namespace App\Support\Anggota;

use App\Models\Company;
use App\Models\User;

/**
 * Peran di dalam workspace EQOHSEE Cloud (PASANG Update 31).
 *
 * Di server dedicated, admin perusahaan pelanggan yang menetapkan siapa
 * auditor, siapa pengawas KO, siapa yang menyunting penilaian TPKKP. Di
 * Cloud tidak ada admin seperti itu: yang membeli paket adalah PEMILIK
 * workspace, dan tanpa penyelarasan ini ia membayar modul audit yang
 * tidak dapat ia isi — tombolnya ada, tetapi setiap simpan ditolak "bukan
 * auditor". Kelas ini menutup celah itu:
 *
 *  - pemilik workspace yang paketnya memuat modul audit (uji coba Gold,
 *    Silver/Gold dengan modul pilihan, Diamond, VVIP) otomatis menjadi
 *    auditor; bila paketnya memuat Keselamatan Operasi, juga pengawas KO;
 *  - peran itu tidak dicabut saat paket turun: modulnya sendiri yang
 *    menjadi hanya-baca (Hak/PastikanHak), dan data serta riwayat audit
 *    tetap atas nama orang yang mengisinya;
 *  - pemilik dapat menetapkan peran anggota timnya sendiri (Workspace/Tim).
 */
final class PeranWorkspace
{
    public const AUDITOR = 'auditor';
    public const AUDITI  = 'auditi';
    public const ANGGOTA = 'anggota';

    public const LABEL = [
        self::AUDITOR => 'Auditor',
        self::AUDITI  => 'Auditi — unggah bukti & tindak lanjut',
        self::ANGGOTA => 'Anggota',
    ];

    /** Pemilik workspace Cloud (perusahaan non-demo yang ia buat atau berikan kepadanya). */
    public static function pemilik(?User $u): bool
    {
        if (! $u || $u->isAdmin() || ! Hak::cloud()) return false;
        $c = $u->company;

        return $c && ! $c->demo && (int) $c->pemilik_user_id === (int) $u->id;
    }

    /** Workspace akar: perusahaan itu sendiri, atau induknya bila ia IUJP terhubung. */
    public static function akar(?Company $c): ?Company
    {
        if (! $c) return null;
        if ($c->pemilik_user_id || ! $c->parent_id) return $c;

        $induk = Company::withoutGlobalScopes()->find($c->parent_id);

        return $induk && $induk->pemilik_user_id ? $induk : $c;
    }

    /** IUJP terhubung milik workspace ini. */
    public static function anak(Company $c): \Illuminate\Support\Collection
    {
        return Company::withoutGlobalScopes()->where('parent_id', $c->id)->where('demo', false)->orderBy('name')->get();
    }

    /** id workspace beserta IUJP terhubungnya. @return list<int> */
    public static function lingkup(Company $c): array
    {
        return array_values(array_merge([(int) $c->id], self::anak($c)->pluck('id')->map(fn ($i) => (int) $i)->all()));
    }

    /** Modul audit yang dapat DIISI (bukan sekadar dibaca) menurut paket pemilik. @return list<string> */
    public static function modulAudit(Company $c): array
    {
        $pemilik = $c->pemilik;
        if (! $pemilik || ! Hak::cloud()) return [];

        return array_values(array_filter(array_keys(Katalog::AUDIT),
            fn ($k) => Hak::nilai($pemilik, $k) === '1'));
    }

    /**
     * Selaraskan peran pemilik dengan modul audit paketnya. Idempoten, dan
     * hanya MENAMBAH: peran yang sudah ada tidak pernah diturunkan di sini.
     *
     * @return bool ada yang berubah
     */
    public static function selaraskan(Company $c): bool
    {
        if (! Hak::cloud() || $c->demo || ! $c->pemilik_user_id) return false;

        Hak::lupakan();
        $u = User::query()->find($c->pemilik_user_id);
        if (! $u || $u->isAdmin() || (int) $u->company_id !== (int) $c->id) return false;

        $modul = self::modulAudit($c);
        if ($modul === []) return false;

        $ubah = [];
        if ($u->audit_role !== User::ROLE_AUDITOR) $ubah['audit_role'] = User::ROLE_AUDITOR;
        if (in_array('audit.ko', $modul, true) && $u->ko_role === null) $ubah['ko_role'] = 'pengawas';

        if ($ubah === []) return false;
        $u->forceFill($ubah)->save();

        return true;
    }

    /** Untuk anggota:selaraskan / anggota:siklus — seluruh workspace hidup. */
    public static function selaraskanSemua(): int
    {
        $n = 0;
        Company::withoutGlobalScopes()->where('demo', false)->whereNotNull('pemilik_user_id')
            ->eachById(function (Company $c) use (&$n) {
                if (self::selaraskan($c)) $n++;
            });

        return $n;
    }

    /**
     * Boleh menyunting modul audit ini untuk perusahaannya sendiri — dipakai
     * modul yang dulu hanya mengizinkan admin (TPKKP): admin, atau auditor
     * / pemilik workspace Cloud yang paketnya memuat modul itu dan tidak
     * sedang hanya-baca.
     */
    public static function bolehSuntingAudit(?User $u, string $kunci): bool
    {
        if (! $u) return false;
        if ($u->isAdmin()) return true;
        if (! Hak::cloud() || ! $u->company || $u->company->demo) return false;
        if (! Hak::boleh($u, $kunci) || Hak::hanyaBaca($u, $kunci)) return false;

        return self::pemilik($u) || $u->audit_role === User::ROLE_AUDITOR;
    }

    /**
     * Boleh menghapus baris-baris ini (Update 31): admin platform, atau
     * PEMILIK workspace Cloud atas data yang perusahaannya berada di
     * workspace-nya sendiri — perusahaan itu dan IUJP terhubungnya.
     *
     * Gagal-tertutup: baris bersama tanpa perusahaan (company_id NULL —
     * terlihat oleh semua penyewa), baris anak yang tidak dapat ditelusuri
     * ke perusahaan pemiliknya, dan baris penyewa lain hanya dapat dihapus
     * admin. Satu saja yang tidak lolos, semuanya ditolak.
     *
     * @param  iterable<mixed>  $baris  model yang terikat pada rute
     */
    public static function bolehHapus(?User $u, iterable $baris): bool
    {
        if (! $u) return false;
        if ($u->isAdmin()) return true;
        if (! self::pemilik($u)) return false;

        $lingkup = self::lingkup(self::akar($u->company));
        $ada = false;
        foreach ($baris as $m) {
            if (! $m instanceof \Illuminate\Database\Eloquent\Model) continue;
            $cid = self::jangkar($m);
            if ($cid === null || ! in_array($cid, $lingkup, true)) return false;
            $ada = true;
        }

        return $ada;
    }

    /** company_id pemilik sebuah baris, menelusuri induk BerindukPerusahaan; null = tidak dapat dipastikan. */
    private static function jangkar(\Illuminate\Database\Eloquent\Model $m, int $kedalaman = 0): ?int
    {
        $atribut = $m->getAttributes();
        if (array_key_exists('company_id', $atribut)) {
            return $atribut['company_id'] === null ? null : (int) $atribut['company_id'];
        }
        if ($kedalaman >= 3 || ! in_array(\App\Models\Concerns\BerindukPerusahaan::class, class_uses_recursive($m), true)) return null;

        $relasi = (new \ReflectionProperty($m, 'indukPerusahaan'))->getValue();
        $induk = $m->{$relasi};

        return $induk instanceof \Illuminate\Database\Eloquent\Model ? self::jangkar($induk, $kedalaman + 1) : null;
    }

    /** Peran tampilan seorang anggota. */
    public static function peranAnggota(User $u): string
    {
        if ($u->audit_role === User::ROLE_AUDITOR) return self::AUDITOR;
        if ($u->audit_role === User::ROLE_AUDITI) return self::AUDITI;

        return self::ANGGOTA;
    }

    /** Terapkan peran pilihan pemilik ke seorang anggota (kolom audit_role & ko_role). */
    public static function terapkan(User $u, string $peran, Company $workspace): void
    {
        $ko = in_array('audit.ko', self::modulAudit($workspace), true);

        $u->forceFill(match ($peran) {
            self::AUDITOR => ['audit_role' => User::ROLE_AUDITOR, 'ko_role' => $ko ? 'pengawas' : $u->ko_role],
            self::AUDITI  => ['audit_role' => User::ROLE_AUDITI, 'ko_role' => null],
            default       => ['audit_role' => null, 'ko_role' => null],
        })->save();
    }

    /**
     * Apakah masih ada baris data milik perusahaan ini di tabel mana pun.
     *
     * Hampir seluruh kolom company_id memakai nullOnDelete: menghapus
     * perusahaan yang masih berdata mengubah barisnya menjadi company_id
     * NULL — dan baris NULL terlihat oleh SEMUA penyewa (MilikPerusahaan).
     * Perusahaan pelanggan karena itu hanya boleh dihapus bila kosong.
     */
    public static function adaData(Company $c): bool
    {
        foreach (\Illuminate\Support\Facades\Schema::getTables() as $t) {
            $nama = $t['name'];
            if (str_starts_with($nama, 'sqlite_') || ! \Illuminate\Support\Facades\Schema::hasColumn($nama, 'company_id')) continue;
            if (\Illuminate\Support\Facades\DB::table($nama)->where('company_id', $c->id)->exists()) return true;
        }

        return false;
    }

    /** Auditi aktif di satu perusahaan (batas Aurorasys User::MAKS_AUDITI). */
    public static function jumlahAuditi(int $companyId, ?int $kecuali = null): int
    {
        return User::query()->where('company_id', $companyId)->where('audit_role', User::ROLE_AUDITI)
            ->where(fn ($q) => $q->where('active', true)->orWhereNull('active'))
            ->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali))
            ->count();
    }
}
