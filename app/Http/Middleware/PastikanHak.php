<?php

namespace App\Http\Middleware;

use App\Support\Anggota\{BatasUjiCoba, Hak, Katalog, PetaHak, Workspace};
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

        /* Batas uji coba (Update 35) — juga di rute tanpa kunci modul
           (asisten AI audit), jadi diperiksa sebelum lolos-awal di bawah. */
        if (BatasUjiCoba::berlaku($u) && ($alasan = BatasUjiCoba::alasan($request, $kunci))) {
            return $this->batasUjiCoba($request, $u, $alasan);
        }

        if ($kunci === null) return $next($request);

        if (! Hak::boleh($u, $kunci)) return $this->terkunci($request, $u, $kunci);

        if (! $request->isMethodSafe() && Hak::hanyaBaca($u, $kunci)) {
            $pesan = Hak::langganan($u)?->status === \App\Models\Anggota\Langganan::TERBATAS
                ? 'Langganan workspace ini dalam masa terbatas: data hanya dapat dibaca dan diekspor. Perpanjang langganan untuk mengubahnya.'
                : 'Modul yang dibuka dengan iklan di paket gratis hanya dapat dibaca. Buat workspace sendiri (uji coba '
                    .Workspace::ujiCoba()['nama'].' '.Workspace::ujiCoba()['hari'].' hari) untuk mengisi data Anda.';

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $pesan, 'hak' => $kunci], 423);
            }

            return back(303)->with('galat', $pesan);
        }

        return $next($request);
    }

    /**
     * Ditolak karena batas uji coba: layar Terkunci versi uji coba untuk
     * kunjungan, kembali dengan pesan untuk formulir, JSON 402 untuk fetch.
     */
    private function batasUjiCoba(Request $request, $u, string $alasan): Response
    {
        $pesan = BatasUjiCoba::pesan($alasan);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $pesan['uraian'], 'uji_coba' => $alasan], 402);
        }

        if (! $request->isMethodSafe()) return back(303)->with('galat', $pesan['uraian']);

        $request->attributes->set(\App\Support\Iklan\Pembuka::PENANDA_TERKUNCI, true);
        $l = Hak::langganan($u);
        $harga = collect(\App\Support\Anggota\DaftarHarga::paket())->keyBy('kode')
            ->map(fn ($p) => ['kode' => $p['kode'], 'nama' => $p['nama'], 'harga' => $p['bulanan']])->all();

        $res = Inertia::render('Hak/Terkunci', [
            'judul'    => $pesan['judul'],
            'subjudul' => 'Batas uji coba',
            'kunci'    => 'uji_coba.'.$alasan,
            'nama'     => $pesan['judul'],
            'pembuka'  => ['paket' => Workspace::paketUjiCoba(), 'nama' => $harga[Workspace::paketUjiCoba()]['nama'] ?? null,
                'harga' => $harga[Workspace::paketUjiCoba()]['harga'] ?? null, 'tambahan' => null, 'namaTambahan' => null],
            'ringkas'  => Hak::ringkas($u),
            'bolehUjiCoba' => false,
            'pemilik'  => Workspace::pemilik($u),
            'ujiCoba'  => [
                'alasan'   => $alasan,
                'uraian'   => $pesan['uraian'],
                'sisaHari' => $l?->sisaHari(),
                'paket'    => collect($harga)->only([Workspace::paketUjiCoba(), \App\Models\Anggota\Paket::GOLD])
                    ->map(fn ($p, $kode) => $p + ['checkout' => route('harga.checkout', strtolower($kode))])->values(),
            ],
            'tautan'   => [
                'harga'     => route('harga'),
                'langganan' => route('langganan'),
                'workspace' => route('workspace.baru'),
                'checkout'  => route('harga.checkout', strtolower(Workspace::paketUjiCoba())),
            ],
        ])->toResponse($request);

        $res->setStatusCode(402);

        return $res;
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
                'buka_dengan_iklan' => \App\Support\Anggota\AksesPaket::bolehBukaDenganIklan($u, $kunci),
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
            /* Paket gratis (Update 56): modul dibuka sementara dengan menonton iklan. */
            'iklan'     => \App\Support\Anggota\AksesPaket::bolehBukaDenganIklan($u, $kunci)
                ? \App\Support\Anggota\AksesPaket::iklan() + [
                    'mulai' => route('hak.iklan.mulai', $kunci),
                    'buka'  => route('hak.iklan.buka', $kunci),
                ] : null,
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
