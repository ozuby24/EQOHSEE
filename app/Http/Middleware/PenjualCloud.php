<?php

namespace App\Http\Middleware;

use App\Support\Anggota\Hak;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * /pembelian/* di EQOHSEE Cloud: ruang kerja PENJUAL, hanya untuk admin
 * (PASANG Update 34).
 *
 * Katalog di balik login menerbitkan tagihan atas nama pembeli mana pun;
 * daftar tagihan memperlihatkan SELURUH tagihan beserta arus kas penjual;
 * rincian satu tagihan memuat surel, telepon, tautan bayar bertoken, dan
 * kunci lisensi pembelinya. Di server dedicated semua penggunanya satu
 * pelanggan, dan perilaku itu tetap seperti sebelumnya. Di Cloud setiap
 * pendaftar adalah PELANGGAN yang berbeda, dan alat yang sama memperlihatkan
 * tagihan pelanggan lain — termasuk lewat nomor tagihan berurutan di alamat
 * rinciannya. Itu kebocoran antarpenyewa, bukan fitur.
 *
 * Pelanggan Cloud diantar ke tempat pembeliannya sendiri di Dashboard:
 * daftar & rincian tagihan → Akun & langganan → Tagihan (hanya tagihan
 * miliknya), katalog → Paket & harga. Selain itu ditolak 403.
 */
class PenjualCloud
{
    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();

        if (! Hak::cloud() || ($u && $u->isAdmin())) return $next($request);

        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            if ($request->routeIs('pembelian.katalog')) {
                return redirect()->route('harga');
            }
            if ($request->routeIs('pembelian.daftar', 'pembelian.tagihan')) {
                return redirect()->route('langganan.tagihan');
            }
        }

        abort(403, 'Halaman ini alat penjual EQOHSEE. Tagihan Anda ada di Dashboard → Akun & langganan → Tagihan.');
    }
}
