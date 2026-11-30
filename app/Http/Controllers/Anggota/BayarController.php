<?php

namespace App\Http\Controllers\Anggota;

use App\Http\Controllers\Controller;
use App\Models\Pembelian\Pesanan;
use App\Support\Gerbang\{Gerbang, ProsesBayar};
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
        $g = Gerbang::aktif();
        abort_unless($p->bolehDibayar() && $g, 404);

        try {
            return Inertia::location($g->buat($p));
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
        $g = Gerbang::untuk($p->gerbang);
        if ($p->status !== Pesanan::LUNAS && $g && $g->siap() && $p->ref_gerbang
            && \Illuminate\Support\Facades\Cache::add('bayar-status:'.$p->id, 1, 15)) {
            try {
                ProsesBayar::terima($g->kode(), $g->status($p), ['sumber' => 'menunggu', 'ref' => $p->ref_gerbang], 'rekonsiliasi');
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

    /**
     * Faktur (belum lunas) atau kwitansi (lunas) yang dapat dicetak / disimpan
     * PDF — PASANG Update 29.
     *
     * Beralamat token yang sama dengan halaman bayar: siapa pun yang dapat
     * membayar tagihan ini dapat mencetak bukti tagihannya, tanpa harus
     * masuk — bagian keuangan pelanggan sering bukan pemakai aplikasinya.
     * Angkanya dibaca dari tagihan yang tersimpan (subtotal, diskon, DPP,
     * PPN, total), tidak pernah dihitung ulang dari harga hari ini.
     */
    public function faktur(string $token)
    {
        $p = Pesanan::query()->with(['items', 'pembayaran', 'company:id,name'])->where('token', $token)->firstOrFail();

        $lunas = $p->status === Pesanan::LUNAS;
        $bayar = $lunas ? $p->pembayaran->first() : null;
        $subtotal = (int) ($p->subtotal ?? $p->items->sum('subtotal'));
        $kontak = config('pembelian.kontak');

        return Inertia::render('Print/Faktur', [
            'f' => [
                'judul'   => $lunas ? 'Kwitansi' : 'Faktur',
                'nomor'   => $p->no_pesanan ?? '#'.$p->id,
                'jenis'   => [
                    Pesanan::BELI => 'Pembelian', Pesanan::LANGGANAN_BARU => 'Langganan baru',
                    Pesanan::PERPANJANGAN => 'Perpanjangan langganan', Pesanan::UPGRADE => 'Naik paket',
                    Pesanan::TAMBAHAN => 'Tambahan',
                ][$p->jenis_tagihan] ?? 'Tagihan',
                'tanggal'    => $p->created_at?->toDateString(),
                'jatuhTempo' => $lunas ? null : $p->kedaluwarsa_pada?->toDateString(),
                'periode'    => $p->periode_mulai && $p->periode_akhir
                    ? [$p->periode_mulai->toDateString(), $p->periode_akhir->toDateString()] : null,
                'status'      => $p->keadaan(),
                'statusLabel' => $p->keadaanLabel(),
                'lunas'       => $lunas,

                'pembeli' => [
                    'nama'       => $p->pembeli_nama,
                    'perusahaan' => $p->pembeli_perusahaan ?: $p->company?->name,
                    'email'      => $p->pembeli_email,
                    'telepon'    => $p->pembeli_telepon,
                ],
                'penjual' => [
                    'nama'     => 'EQOHSEE',
                    'situs'    => preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/')),
                    'email'    => $kontak['email'] ?? null,
                    'whatsapp' => $kontak['whatsapp'] ?? null,
                ],

                'items' => $p->items->map(fn ($i) => [
                    'nama' => $i->nama, 'jumlah' => (int) $i->jumlah,
                    'harga' => (int) $i->harga, 'subtotal' => (int) $i->subtotal,
                ])->values(),
                'subtotal'  => $subtotal,
                'diskon'    => (int) $p->diskon,
                'kupon'     => $p->rencana['kupon'] ?? null,
                'dpp'       => (int) ($p->dpp ?? max(0, $subtotal - (int) $p->diskon)),
                'ppn'       => (int) $p->ppn,
                'total'     => (int) $p->total,
                /* Belum PKP (anggota.ppn_aktif mati, A-07): faktur menyebut alasan
                   tidak adanya PPN, supaya bagian pajak pelanggan tidak bertanya. */
                'pkp'       => (bool) config('anggota.ppn_aktif'),
                /* Dicetak sebagai teks: faktur di atas kertas tidak dapat diklik,
                   dan bagian keuangan perlu tahu ke mana membayarnya. */
                'bayarUrl'  => $p->bolehDibayar() ? route('pembelian.bayar', $p->token) : null,

                'pembayaran' => $bayar ? [
                    'tanggal' => ($bayar->dibayar_pada ?? $bayar->tanggal_bayar)?->toDateString(),
                    'cara'    => $bayar->kanal
                        ? strtoupper(str_replace('_', ' ', (string) $bayar->kanal))
                        : (\App\Models\Pembelian\Pembayaran::METODE[$bayar->metode] ?? $bayar->metode),
                    'gerbang' => $bayar->gerbang ? (Gerbang::LABEL[$bayar->gerbang] ?? $bayar->gerbang) : null,
                    'ref'     => $bayar->ref_gerbang,
                    'jumlah'  => (int) $bayar->jumlah,
                ] : null,
            ],
            'kembali' => route('pembelian.bayar', $p->token),
        ]);
    }

    public function webhook(Request $request, string $gerbang)
    {
        $g = Gerbang::untuk($gerbang);
        abort_unless($g !== null, 404);

        $isi = $request->json()->all() ?: $request->all();
        $e = $g->bacaWebhook($request);
        $status = ProsesBayar::terima($g->kode(), $e, $isi);

        return response()->json(['status' => $status], $e ? 200 : 403);
    }
}
