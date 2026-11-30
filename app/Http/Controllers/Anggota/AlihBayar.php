<?php

namespace App\Http\Controllers\Anggota;

use App\Models\Pembelian\Pesanan;
use App\Support\Gerbang\Gerbang;
use Inertia\Inertia;

/** Sesudah tagihan membership terbit: ke gateway bila aktif, atau ke halaman bayar manual. */
trait AlihBayar
{
    protected function keBayar(Pesanan $p, string $pesan = '')
    {
        $g = Gerbang::aktif();
        if ($g && (int) $p->total > 0) {
            try {
                return Inertia::location($g->buat($p));
            } catch (\Throwable $e) {
                report($e);   // gateway sedang bermasalah — jatuh ke QRIS/transfer manual
            }
        }

        return redirect()->route('pembelian.bayar', $p->token)
            ->with('sukses', trim($pesan.' Tagihan '.$p->no_pesanan.' sudah terbit.'));
    }
}
