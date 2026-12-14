<?php

namespace App\Http\Controllers\Anggota;

use App\Http\Controllers\Controller;
use App\Models\Pembelian\Pesanan;
use App\Support\Gerbang\{EventBayar, Gerbang, ProsesBayar, Simulasi};
use App\Support\{KopSurat, Terbilang};
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Pembayaran lewat gateway untuk tagihan bertoken (tanpa login, seperti
 * /bayar/{token}) dan webhook gateway (FSD §8).
 */
class BayarController extends Controller
{
    /** Pengganti kalimat bawaan kerangka publik (yang menyebut penilaian PTPKKP). */
    private const CATATAN_KAKI = 'Tagihan ini diterbitkan EQOHSEE. Pembayaran lewat gateway dikonfirmasi otomatis — tanpa unggah bukti.';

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
            'tautan' => ['bayar' => route('pembelian.bayar', $p->token), 'langganan' => route('langganan'),
                // Lunas = akses aktif seketika (Update 35): langsung ke aplikasi.
                'aplikasi' => route('dashboard')],
            'catatanKaki' => self::CATATAN_KAKI,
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
        $p = Pesanan::query()->with(['items', 'pembayaran', 'company:id,name', 'penawaran:id,nomor'])->where('token', $token)->firstOrFail();

        $lunas = $p->status === Pesanan::LUNAS;
        $bayar = $lunas ? $p->pembayaran->first() : null;
        $subtotal = (int) ($p->subtotal ?? $p->items->sum('subtotal'));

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
                /* Kop yang sama dengan surat penawaran, dari satu sumber: dua dokumen
                   EQOHSEE tidak boleh menyebut dua nomor WhatsApp yang berbeda. */
                'penjual' => KopSurat::penjual(),
                /* Penandatangan yang sama dengan surat penawaran: stempel dan tanda tangan Eqohsee
                   dibubuhkan sistem, bukan diketik per tagihan. */
                'penandatangan' => KopSurat::penandatangan(route('bayar.faktur.ttd', $token)),

                'items' => $p->items->map(fn ($i) => [
                    'nama' => $i->nama, 'jumlah' => (int) $i->jumlah,
                    'harga' => (int) $i->harga, 'subtotal' => (int) $i->subtotal,
                ])->values(),
                'subtotal'  => $subtotal,
                'diskon'    => (int) $p->diskon,
                'kupon'     => $p->rencana['kupon'] ?? null,
                /* Keterangan diskon admin pada tagihan pembelian ("Diskon kemitraan"). */
                'diskonLabel' => $p->diskon_label ?: null,
                /* Surat penawaran asal tagihan ini: pembeli membaca dua dokumen yang saling menunjuk. */
                'penawaranNomor' => $p->penawaran?->nomor,
                'dpp'       => (int) ($p->dpp ?? max(0, $subtotal - (int) $p->diskon)),
                'ppn'       => (int) $p->ppn,
                'total'     => (int) $p->total,
                /* Nilai yang sama ditulis dengan kata, dari angka tersimpan di atas:
                   angka yang diubah tangan sesudah dicetak tidak lolos tanpa terlihat. */
                'terbilang' => Terbilang::rupiah((int) $p->total),
                /* Belum PKP (anggota.ppn_aktif mati, A-07): faktur menyebut alasan
                   tidak adanya PPN, supaya bagian pajak pelanggan tidak bertanya. */
                'pkp'       => (bool) config('anggota.ppn_aktif'),
                'catatanKaki' => KopSurat::catatanKaki(),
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

    /* ═══════════════ gerbang SIMULASI (Update 35) ═══════════════ */

    /**
     * Halaman gerbang simulasi — pengganti halaman QRIS hosted Midtrans/Xendit:
     * QRIS dinamis bernominal tepat dan status yang diperbarui sendiri.
     * Simulator (tombol "QRIS dibayar") hanya tampil bagi yang boleh.
     */
    public function simulasi(Request $request, string $token)
    {
        $p = Pesanan::query()->where('token', $token)->firstOrFail();
        abort_unless($p->gerbang === Gerbang::SIMULASI && $p->ref_gerbang, 404);

        $qris = \App\Support\Pembelian::tujuanBayar($p)['qris'];

        return Inertia::render('Pembelian/Simulasi', [
            'nomor'  => $p->no_pesanan,
            'total'  => (int) $p->total,
            'ref'    => $p->ref_gerbang,
            'status' => $p->keadaan(),
            'statusLabel' => $p->keadaanLabel(),
            'kedaluwarsa' => $p->kedaluwarsa_pada?->toIso8601String(),
            'membership'  => $p->tagihanLangganan(),
            /* QRIS dinamis dari kode merchant bila sudah diatur; bila belum,
               isi contoh yang tetap memuat ref & nominal — QR di halaman uji
               tidak boleh dapat dibayar sungguhan dengan nominal lain. */
            'qris'   => $qris['ada'] && $qris['dinamis']
                ? ['payload' => $qris['payload'], 'merchant' => $qris['merchant'], 'contoh' => false]
                : ['payload' => 'EQOHSEE-SIMULASI|'.$p->ref_gerbang.'|IDR'.(int) $p->total, 'merchant' => null, 'contoh' => true],
            'simulator' => Simulasi::boleh($request->user(), $p) && $p->bolehDibayar()
                ? route('bayar.simulasi.kirim', $p->token) : null,
            'tautan' => [
                'tagihan'   => route('pembelian.bayar', $p->token),
                'aplikasi'  => route('dashboard'),
                'langganan' => route('langganan'),
            ],
            'catatanKaki' => self::CATATAN_KAKI,
        ]);
    }

    /** Mulai transaksi simulasi untuk tagihan ini (admin/penguji). */
    public function mulaiSimulasi(Request $request, string $token)
    {
        $p = Pesanan::query()->where('token', $token)->firstOrFail();
        abort_unless(Simulasi::boleh($request->user(), $p), 403, 'Simulasi pembayaran hanya untuk admin dan akun penguji.');
        abort_unless($p->bolehDibayar(), 422, 'Tagihan ini tidak menunggu pembayaran.');

        return Inertia::location((new Simulasi())->buat($p));
    }

    /**
     * Simulator: kirim notifikasi gateway bertanda tangan (lunas/gagal/kedaluwarsa)
     * ke ProsesBayar — jalur yang sama dengan webhook sungguhan.
     */
    public function simulasikan(Request $request, string $token)
    {
        $data = $request->validate(['status' => ['required', \Illuminate\Validation\Rule::in(Simulasi::STATUS)]]);
        $p = Pesanan::query()->where('token', $token)->firstOrFail();
        abort_unless(Simulasi::boleh($request->user(), $p), 403, 'Simulasi pembayaran hanya untuk admin dan akun penguji.');

        if ($p->gerbang !== Gerbang::SIMULASI || ! $p->ref_gerbang) {
            if (! $p->bolehDibayar()) return back()->with('galat', 'Tagihan ini tidak menunggu pembayaran.');
            (new Simulasi())->buat($p);
        }

        $isi = Simulasi::notifikasi($p->refresh(), $data['status']);
        $hasil = ProsesBayar::terima(Gerbang::SIMULASI, Simulasi::dariIsi($isi), $isi, 'simulasi');

        $pesan = match (true) {
            $data['status'] === EventBayar::LUNAS && $p->refresh()->status === Pesanan::LUNAS
                => 'Simulasi: notifikasi QRIS "lunas" diterima — tagihan '.$p->no_pesanan.' lunas dan aksesnya aktif.',
            $data['status'] !== EventBayar::LUNAS
                => 'Simulasi: notifikasi "'.$data['status'].'" diterima — tagihan tidak berubah, sama seperti gateway sungguhan.',
            default => 'Simulasi diproses ('.$hasil.').',
        };

        return back()->with($p->status === Pesanan::LUNAS || $data['status'] !== EventBayar::LUNAS ? 'sukses' : 'galat', $pesan);
    }

    /**
     * Alamat webhook dibuka di peramban (GET). Tampilan: resources/views/
     * bayar/webhook-aktif.blade.php (Update 61). Gateway selalu mengirim POST;
     * halaman ini hanya menjawab orang yang memeriksa alamatnya, supaya
     * tidak disangka rusak. Tidak menyentuh basis data dan tidak menyebut
     * apakah kunci gateway sudah terpasang.
     */
    public function webhookAktif(string $gerbang)
    {
        abort_unless(Gerbang::untuk($gerbang) !== null, 404);

        $nama = $gerbang === Gerbang::XENDIT ? 'Xendit' : 'Midtrans';

        return response()->view('bayar.webhook-aktif', [
            'nama'   => $nama,
            'alamat' => route('bayar.webhook', ['gerbang' => $gerbang]),
            'waktu'  => now()->timezone('Asia/Jakarta')->translatedFormat('j F Y, H.i'),
        ])->header('X-Robots-Tag', 'noindex, nofollow')
          ->header('Cache-Control', 'no-store');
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
