<?php

namespace App\Http\Middleware;

use App\Support\Anggota\PeranWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penghapusan data modul audit: admin platform, atau pemilik workspace
 * EQOHSEE Cloud atas data milik workspace-nya sendiri (PASANG Update 31).
 *
 * Menggantikan `can:admin` pada rute hapus modul audit. Di server
 * dedicated perilakunya tidak berubah — pemilik workspace hanya ada di
 * Cloud. Yang diperiksa adalah SEMUA model yang terikat pada rute; lihat
 * PeranWorkspace::bolehHapus untuk aturan gagal-tertutupnya.
 */
class HapusMilikWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(
            PeranWorkspace::bolehHapus($request->user(), $request->route()?->parameters() ?? []),
            403,
            'Hanya admin atau pemilik workspace yang boleh menghapus data ini.'
        );

        return $next($request);
    }
}
