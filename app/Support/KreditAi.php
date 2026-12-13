<?php

namespace App\Support;

use App\Models\{AiKreditPakai, User};
use App\Support\Anggota\Hak;
use Illuminate\Database\Eloquent\Model;

/**
 * Meteran kredit AI per perusahaan per bulan.
 *
 * Kuotanya kuota paket workspace (`ai.kredit_bulanan`): Bronze 0,
 * Silver 50, Gold 200, Diamond 1.000, VVIP tak terbatas. Di luar mode
 * Cloud, dan bagi administrator, kuota tak terbatas — kunci API-nya
 * milik pemasang sendiri, jadi tidak ada yang perlu dibatasi.
 *
 * Kredit dicatat SESUDAH panggilan AI berhasil. Panggilan yang gagal
 * (kunci belum diisi, penyedia sibuk, jawaban terpotong) tidak memotong
 * apa pun: yang dibayar pengguna adalah jawaban, bukan percobaan.
 */
final class KreditAi
{
    public const TAK_TERBATAS = -1;

    public static function periode(): string
    {
        return now()->format('Y-m');
    }

    /** Kuota bulanan; -1 tak terbatas. */
    public static function kuota(?User $u): int
    {
        return Hak::kuota($u, 'ai.kredit_bulanan');
    }

    /** Kredit terpakai perusahaan pengguna bulan ini. */
    public static function terpakai(?User $u): int
    {
        if (!$u) return 0;

        return (int) AiKreditPakai::withoutGlobalScopes()
            ->where('company_id', $u->company_id)
            ->where('periode', self::periode())
            ->sum('kredit');
    }

    /** Sisa kredit bulan ini; -1 tak terbatas. */
    public static function sisa(?User $u): int
    {
        $kuota = self::kuota($u);
        if ($kuota < 0) return self::TAK_TERBATAS;

        return max(0, $kuota - self::terpakai($u));
    }

    public static function cukup(?User $u, int $kredit): bool
    {
        $sisa = self::sisa($u);

        return $sisa === self::TAK_TERBATAS || $sisa >= $kredit;
    }

    public static function catat(?User $u, string $modul, string $aksi, int $kredit, ?Model $sumber = null): void
    {
        if ($kredit <= 0) return;

        AiKreditPakai::create([
            'company_id'  => $u?->company_id,
            'user_id'     => $u?->id,
            'modul'       => $modul,
            'aksi'        => $aksi,
            'kredit'      => $kredit,
            'periode'     => self::periode(),
            'sumber_type' => $sumber?->getMorphClass(),
            'sumber_id'   => $sumber?->getKey(),
        ]);
    }

    /** Untuk layar: kuota, terpakai, dan sisa. @return array{kuota:int,terpakai:int,sisa:int,takTerbatas:bool} */
    public static function ringkas(?User $u): array
    {
        $kuota = self::kuota($u);

        return [
            'kuota'       => $kuota,
            'terpakai'    => self::terpakai($u),
            'sisa'        => self::sisa($u),
            'takTerbatas' => $kuota < 0,
        ];
    }
}
