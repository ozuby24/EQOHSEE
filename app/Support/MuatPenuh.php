<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pengalihan sesudah status masuk berubah — masuk, dua langkah, daftar,
 * verifikasi surel — sebagai navigasi peramban PENUH bagi Inertia.
 *
 * Kunjungan Inertia mengganti halaman tanpa memuat ulang dokumennya, jadi
 * apa pun yang dipasang dokumen tamu ikut terbawa ke sesi yang baru masuk:
 * skrip Google AdSense halaman depan beserta CSP longgarnya (Update 29)
 * akan tetap hidup di layar admin dan pelanggan berbayar, yang semestinya
 * tidak pernah melihat iklan. Dokumen baru juga berarti nonce CSP baru.
 *
 * Permintaan biasa (formulir Blade, uji) tetap menerima pengalihan 302
 * yang sama, lengkap dengan pesan kilatnya.
 */
final class MuatPenuh
{
    public static function dari(RedirectResponse $pengalihan): Response
    {
        if (! request()->header('X-Inertia')) return $pengalihan;

        return Inertia::location($pengalihan->getTargetUrl());
    }
}
