<?php

namespace App\Support\Anggota;

use App\Models\User;
use App\Support\AturanAksesAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Perusahaan dan pengguna yang boleh TERLIHAT oleh seorang penyewa EQOHSEE
 * Cloud (PASANG Update 31).
 *
 * Data baris sudah dibatasi MilikPerusahaan; yang tidak ikut terbatasi
 * adalah DAFTAR PILIHAN — "pilih perusahaan", "pilih PIC", "man power",
 * "tenaga teknis" — yang ditulis dengan Company::orderBy('name') dan
 * User::orderBy('name'). Di server dedicated itu wajar: seluruh isinya
 * milik satu pelanggan. Di Cloud daftar yang sama memuat nama perusahaan
 * dan nama serta surel karyawan setiap pelanggan lain — dan seluruh akun
 * Bronze berbagi SATU perusahaan demo, sehingga "rekan satu perusahaan"
 * bagi mereka berarti setiap orang asing yang pernah mendaftar.
 *
 * Garisnya sama dengan MilikPerusahaan: perusahaan sendiri, induknya, dan
 * anak-anaknya (IUP ↔ IUJP terhubung) — tidak pernah menyamping ke sesama
 * IUJP — ditambah perusahaan yang ditugaskan kepadanya lewat Aturan Akses
 * Audit. Admin platform, server dedicated, dan proses tanpa pengguna tidak
 * dibatasi (null).
 *
 * Dijaga oleh KebocoranLintasWorkspaceTest, yang membuka setiap halaman
 * sebagai penyewa dan mencari penanda milik penyewa lain.
 */
final class Terlihat
{
    /** @return list<int>|null  null = tanpa batas */
    public static function perusahaan(?User $u = null): ?array
    {
        $u ??= auth()->user();
        if (! $u || $u->isAdmin() || ! Hak::cloud()) return null;

        // Hanya kueri tabel langsung: tidak memicu global scope apa pun.
        $tugas = AturanAksesAudit::tambahan($u);
        $c = $u->company_id ? DB::table('companies')->where('id', $u->company_id)->first(['id', 'parent_id', 'demo']) : null;
        if (! $c) return $tugas;

        /* Perusahaan demo adalah data contoh bersama seluruh akun Bronze.
           Sandbox akun demo (Update 52) bukan bagiannya, walau sedang
           bertanda demo selama data contohnya dimuat: namanya nama
           perusahaan prospek. */
        if ($c->demo) {
            return self::unik(DB::table('companies')->where('demo', true)->where('sandbox_demo', false)->pluck('id')->all(), $tugas);
        }

        return self::unik(
            [$c->id, $c->parent_id],
            DB::table('companies')->where('parent_id', $c->id)->pluck('id')->all(),
            $tugas,
        );
    }

    /**
     * Pengguna yang boleh muncul di daftar pilihan seseorang: pengguna di
     * perusahaan yang terlihat olehnya. Akun di perusahaan demo hanya
     * melihat dirinya sendiri — rekan "satu perusahaannya" adalah orang
     * asing.
     *
     * @return Builder<User>
     */
    public static function pengguna(?User $u = null): Builder
    {
        $u ??= auth()->user();
        $q = User::query();
        $ids = self::perusahaan($u);
        if ($ids === null) return $q;
        if (! $u->company_id || DB::table('companies')->where('id', $u->company_id)->value('demo')) {
            return $q->whereKey($u->id);
        }

        return $q->whereIn('company_id', $ids ?: [0]);
    }

    /** Rekan SATU perusahaan (direktori kontak) — demo: dirinya sendiri. @return Builder<User> */
    public static function rekan(User $u): Builder
    {
        $q = User::query();
        if ($u->isAdmin()) return $q;
        // Dedicated: perilaku lama (akun tanpa perusahaan saling melihat). Cloud:
        // akun tanpa perusahaan — mis. sisa perusahaan yang dihapus — tidak.
        if (! $u->company_id) return Hak::cloud() ? $q->whereKey($u->id) : $q->whereNull('company_id');
        if (Hak::cloud() && DB::table('companies')->where('id', $u->company_id)->value('demo')) return $q->whereKey($u->id);

        return $q->where('company_id', $u->company_id);
    }

    /** @return list<int> */
    private static function unik(array ...$daftar): array
    {
        return array_values(array_unique(array_map('intval', array_filter(array_merge(...$daftar), fn ($v) => $v !== null))));
    }
}
