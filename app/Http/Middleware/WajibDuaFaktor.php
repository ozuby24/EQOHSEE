<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dua faktor wajib bagi akun berhak tinggi (keamanan Tahap 0).
 *
 * Sandi superadmin yang bocor tidak boleh cukup untuk mengambil alih
 * pemasangan ini: superadmin mengangkat admin, memutus sesi siapa saja,
 * dan mengunduh backup seluruh data. Akun yang wajib tetapi belum
 * menyalakan dua faktor diantar ke halaman Dua faktor dan hanya dapat
 * membuka halaman itu — serta keluar — sampai selesai.
 *
 * Cakupannya diatur config('keamanan.wajib_dua_faktor'):
 * 'superadmin' (bawaan), 'admin', atau 'mati'.
 */
class WajibDuaFaktor
{
    /** Rute yang tetap terbuka selama dua faktor belum dinyalakan. */
    private const BOLEH = [
        'keamanan.dua-faktor', 'keamanan.dua-faktor.mulai', 'keamanan.dua-faktor.sahkan',
        'keamanan.dua-faktor.pemulihan', 'logout', 'verification.notice', 'verification.periksa',
        'verification.send', 'password.confirm',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();

        if (! $u || ! self::wajib($u) || $u->dua_faktor_aktif_at !== null) {
            return $next($request);
        }

        $rute = $request->route()?->getName();
        if ($rute !== null && in_array($rute, self::BOLEH, true)) {
            return $next($request);
        }

        $pesan = 'Akun ini wajib menyalakan verifikasi dua langkah sebelum melanjutkan.';

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $pesan], 403);
        }

        return redirect()->route('keamanan.dua-faktor')->with('peringatan', $pesan);
    }

    public static function wajib($u): bool
    {
        return match ((string) config('keamanan.wajib_dua_faktor', 'superadmin')) {
            'mati'  => false,
            'admin' => $u->isAdmin(),
            default => $u->isSuperadmin(),
        };
    }
}
