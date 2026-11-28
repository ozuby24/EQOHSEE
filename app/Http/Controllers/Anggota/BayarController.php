<?php

namespace App\Http\Controllers\Anggota;

use App\Http\Controllers\Controller;
use App\Models\Pembelian\Pesanan;
use App\Support\Gerbang\{Midtrans, ProsesBayar};
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Pembayaran lewat gateway untuk tagihan bertoken (tanpa login, seperti
 * /bayar/{token}) dan webhook gateway (FSD §8).
 */
class BayarController extends Controller
{
    /** Buat transaksi gateway dan alihkan ke halaman bayarnya. */
    public function gerbang(string $token)
    {
        $p = Pesanan::query()->where('token', $token)->firstOrFail();
        abort_unless($p->bolehDibayar() && Midtrans::aktif(), 404);

        try {
            return Inertia::location(Midtrans::buat($p));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('galat', 'Gateway pembayaran sedang tidak dapat dihubungi. Gunakan QRIS atau transfer di bawah.');
        }
    }

    /**
     * Kembali dari gateway: "menunggu konfirmasi". Status HANYA berubah
     * oleh webhook bertanda tangan sah; halaman ini cuma membacanya
     * (dan sesekali bertanya ke gateway bila webhook belum datang).
     */
    public function menunggu(Request $request, string $token)
    {
        $p = Pesanan::query()->where('token', $token)->firstOrFail();

        /* Bertanya ke gateway paling sering sekali per 15 detik per tagihan —
           halaman ini memuat ulang dirinya tiap 3 detik. */
        if ($p->status !== Pesanan::LUNAS && $p->gerbang === 'midtrans' && $p->ref_gerbang && Midtrans::aktif()
            && \Illuminate\Support\Facades\Cache::add('bayar-status:'.$p->id, 1, 15)) {
            try {
                ProsesBayar::terima('midtrans', Midtrans::status($p), ['sumber' => 'menunggu', 'ref' => $p->ref_gerbang], 'rekonsiliasi');
                $p->refresh();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return Inertia::render('Pembelian/Menunggu', [
            'nomor'  => $p->no_pesanan,
            'total'  => (int) $p->total,
            'status' => $p->keadaan(),
            'statusLabel' => $p->keadaanLabel(),
            'membership' => $p->tagihanLangganan(),
            'tautan' => ['bayar' => route('pembelian.bayar', $p->token), 'langganan' => route('langganan')],
        ]);
    }

    public function webhook(Request $request, string $gerbang)
    {
        abort_unless($gerbang === 'midtrans', 404);

        $isi = $request->json()->all() ?: $request->all();
        $e = Midtrans::dariIsi($isi);
        $status = ProsesBayar::terima('midtrans', $e, $isi);

        return response()->json(['status' => $status], $e ? 200 : 403);
    }
}
