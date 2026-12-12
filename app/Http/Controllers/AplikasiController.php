<?php

namespace App\Http\Controllers;

use App\Support\Aplikasi\Unduhan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/**
 * Halaman unduhan aplikasi Android EQOHSEE (PASANG Update 54).
 *
 * Terbuka tanpa masuk. Bila gerbang iklan menyala (Unduhan::perluIklan),
 * tombol unduh baru terbuka sesudah layar sponsor selesai, dan SERVER yang
 * memastikannya: izin unduh hanya diberikan bila waktu sejak layar dibuka
 * sudah mencukupi, dan rute berkas menolak tanpa izin itu. Hitung mundur di
 * peramban hanya tampilannya.
 */
class AplikasiController extends Controller
{
    public function unduh(Request $request)
    {
        $rilis = Unduhan::rilis();
        $iklan = Unduhan::perluIklan($request) && $rilis['sumber'] !== null;
        $g = Unduhan::gerbang();

        if ($iklan) {
            $request->session()->put(Unduhan::SESI_MULAI, now()->getTimestamp());
        }

        return Inertia::render('Aplikasi/Unduh', [
            'rilis' => [
                'tersedia'   => $rilis['sumber'] !== null,
                'versi'      => $rilis['versi'] ?: null,
                'ukuran'     => Unduhan::ukuranTeks($rilis['ukuran']),
                'sha256'     => $rilis['sha256'],
                'catatan'    => $rilis['catatan'] ?: null,
                'android'    => $rilis['android'] ?: null,
                'diperbarui' => $rilis['diperbarui']
                    ? \Illuminate\Support\Carbon::parse($rilis['diperbarui'])->timezone(\App\Support\Waktu::zona())->translatedFormat('j F Y')
                    : null,
            ],
            'gerbang' => $iklan ? [
                'detik'   => $g['detik'],
                'langkah' => $g['langkah'],
                'sponsor' => Unduhan::tautanSponsor(),
            ] : null,
            'tautan' => [
                'izin'   => route('aplikasi.unduh.izin'),
                'berkas' => route('aplikasi.unduh.berkas'),
                'masuk'  => route('login'),
                'beranda'=> route('beranda'),
                'privasi'=> route('hukum.privasi'),
            ],
            'masuk' => $request->user() !== null,
        ]);
    }

    /** Gerbang selesai: catat izin unduh bila waktunya memang sudah berlalu. */
    public function izin(Request $request)
    {
        if (Unduhan::perluIklan($request)) {
            $mulai = (int) $request->session()->get(Unduhan::SESI_MULAI, 0);
            $lewat = $mulai ? now()->getTimestamp() - $mulai : -1;
            $perlu = Unduhan::detikMinimum();

            if ($mulai === 0 || $lewat < $perlu) {
                return response()->json([
                    'ok'   => false,
                    'sisa' => $mulai === 0 ? $perlu : $perlu - $lewat,
                    'pesan'=> $mulai === 0
                        ? 'Muat ulang halaman ini lalu coba lagi.'
                        : 'Tunggu beberapa detik lagi sampai tayangan sponsor selesai.',
                ], 422);
            }
        }

        $request->session()->put(Unduhan::SESI_IZIN, now()->getTimestamp());

        return response()->json(['ok' => true, 'url' => route('aplikasi.unduh.berkas')]);
    }

    public function berkas(Request $request)
    {
        $rilis = Unduhan::rilis();
        if ($rilis['sumber'] === null) {
            return redirect()->route('aplikasi.unduh')->with('galat', 'Berkas aplikasi belum tersedia.');
        }

        if (Unduhan::perluIklan($request)) {
            $izin = (int) $request->session()->get(Unduhan::SESI_IZIN, 0);
            if (! $izin || now()->getTimestamp() - $izin > Unduhan::IZIN_MENIT * 60) {
                return redirect()->route('aplikasi.unduh');
            }
        }

        if ($rilis['sumber'] === 'tautan') {
            return redirect()->away($rilis['tautan']);
        }

        return Storage::disk(Unduhan::DISK)->download($rilis['berkas'], $rilis['nama'], [
            'Content-Type' => 'application/vnd.android.package-archive',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
