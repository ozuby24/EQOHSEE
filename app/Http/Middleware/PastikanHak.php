<?php

namespace App\Http\Middleware;

use App\Support\Anggota\{Hak, Katalog, PetaHak, Workspace};
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penjaga hak akses modul (FSD §4.4) — satu tempat untuk SELURUH rute
 * web, bukan pemeriksaan yang ditempel per controller.
 *
 *  - Modul yang tidak termasuk paket workspace → 402 layar Hak/Terkunci
 *    (atau JSON 402 bagi permintaan fetch).
 *  - Masa terbatas / modul audit demo Bronze → hanya baca: permintaan
 *    yang mengubah data ditolak (kembali dengan pesan, atau JSON 423).
 *
 * Mode dedicated (bawaan) tidak membatasi apa pun, sehingga server
 * pelanggan lama berperilaku persis seperti sebelum fitur ini ada.
 * Admin platform melewati semuanya (kecuali iklan, diatur di Hak).
 */
class PastikanHak
{
    public function handle(Request $request, Closure $next): Response
    {
        // Hasil Hak dihafal per permintaan; worker yang hidup lama (Octane, antrean) tidak boleh mewarisi.
        Hak::lupakan();

        if (! Hak::aktif()) return $next($request);

        $u = $request->user();
        if (! $u || $u->isAdmin()) return $next($request);

        $kunci = PetaHak::untuk($request);
        if ($kunci === null) return $next($request);

        if (! Hak::boleh($u, $kunci)) return $this->terkunci($request, $u, $kunci);

        if (! $request->isMethodSafe() && Hak::hanyaBaca($u, $kunci)) {
            $pesan = Hak::langganan($u)?->status === \App\Models\Anggota\Langganan::TERBATAS
                ? 'Langganan workspace ini dalam masa terbatas: data hanya dapat dibaca dan diekspor. Perpanjang langganan untuk mengubahnya.'
                : 'Paket Bronze hanya dapat membaca contoh di perusahaan demo. Buat workspace sendiri (uji coba Gold 14 hari) untuk mengisi data Anda.';

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $pesan, 'hak' => $kunci], 423);
            }

            return back(303)->with('galat', $pesan);
        }

        return $next($request);
    }

    private function terkunci(Request $request, $u, string $kunci): Response
    {
        // Layar Terkunci sudah berisi ajakan upgrade — tidak ditimpa iklan pembuka.
        $request->attributes->set(\App\Support\Iklan\Pembuka::PENANDA_TERKUNCI, true);

        $pembuka = Hak::pembuka($kunci);
        $nama = Katalog::namaKunci($kunci);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => "{$nama} tidak termasuk paket workspace Anda.",
                'hak' => $kunci, 'paket_minimal' => $pembuka['paket'],
            ], 402);
        }

        /* Halaman Blade lama dan kunjungan Inertia sama-sama mendapat
           layar Inertia — kerangka aplikasinya tetap utuh di sekelilingnya. */
        $res = Inertia::render('Hak/Terkunci', [
            'judul'     => $nama,
            'subjudul'  => 'Tidak termasuk paket workspace Anda',
            'kunci'     => $kunci,
            'nama'      => $nama,
            'pembuka'   => $pembuka,
            'ringkas'   => Hak::ringkas($u),
            'bolehUjiCoba' => ! Workspace::pernahUjiCoba($u),
            'pemilik'   => Workspace::pemilik($u),
            'tautan'    => [
                'harga'     => route('harga'),
                'langganan' => route('langganan'),
                'workspace' => route('workspace.baru'),
                'checkout'  => $pembuka['paket'] && $pembuka['harga']
                    ? route('harga.checkout', strtolower($pembuka['paket'])) : null,
            ],
        ])->toResponse($request);

        $res->setStatusCode(402);

        return $res;
    }
}
