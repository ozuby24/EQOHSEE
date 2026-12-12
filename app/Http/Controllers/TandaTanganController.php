<?php

namespace App\Http\Controllers;

use App\Models\Pembelian\Pesanan;
use App\Support\KopSurat;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Gambar tanda tangan EQOHSEE untuk dokumen cetak (Update 50).
 *
 * Dulu berkasnya di public/brand/, jadi siapa pun dapat mengunduhnya dari
 * alamat tetap tanpa membuka satu dokumen pun. Kini berkasnya di
 * storage/app/private dan hanya keluar bagi yang memang boleh membaca
 * dokumennya:
 *
 * - faktur/kwitansi: pemegang token tagihan, sama dengan halaman fakturnya;
 * - surat penawaran: admin, sama dengan halaman cetak suratnya.
 *
 * Tanpa berkas di server, atau dengan tanda tangan otomatis dimatikan,
 * jawabannya 404 dan dokumen mencetak stempel tanpa goresan.
 */
class TandaTanganController extends Controller
{
    public function faktur(string $token): BinaryFileResponse
    {
        abort_unless(Pesanan::query()->where('token', $token)->exists(), 404);

        return $this->kirim();
    }

    public function penawaran(Request $request): BinaryFileResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        return $this->kirim();
    }

    private function kirim(): BinaryFileResponse
    {
        $berkas = KopSurat::berkasTandaTangan();
        $gambar = KopSurat::penandatangan('-')['gambar'];

        abort_if($gambar === null || ! is_file($berkas), 404);

        return response()->file($berkas, [
            'Content-Type'           => 'image/png',
            'Cache-Control'          => 'private, no-store, max-age=0',
            'X-Robots-Tag'           => 'noindex, noimageindex, noarchive',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition'    => 'inline; filename="ttd.png"',
        ]);
    }
}
