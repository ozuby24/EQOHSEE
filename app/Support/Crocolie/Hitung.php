<?php

namespace App\Support\Crocolie;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Perhitungan Crocolie Garage — diskon voucher, total pesanan, dan
 * angka ringkasan kerja panel admin (omzet, antrean kemas, sell-through
 * drop 72 jam, stok mengendap, merek terlaris). Murni: tanpa basis data.
 */
final class Hitung
{
    /**
     * SKU dari isian "barang" pesanan: dipisah koma, titik koma, atau
     * baris baru; huruf kapital; tanpa ganda.
     *
     * @return list<string>
     */
    public static function daftarSku(?string $barang): array
    {
        $sku = preg_split('/[\s,;]+/u', mb_strtoupper(trim((string) $barang)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique($sku));
    }

    /** Potongan voucher atas subtotal: nominal tidak melebihi subtotal; persen dibatasi diskon maksimal. */
    public static function diskonVoucher(string $jenis, int $nilai, ?int $maks, int $subtotal): int
    {
        $diskon = $jenis === 'Persen' ? intdiv($subtotal * min(100, $nilai), 100) : $nilai;
        if ($jenis === 'Persen' && $maks) $diskon = min($diskon, $maks);

        return max(0, min($diskon, $subtotal));
    }

    public static function total(int $subtotal, int $ongkir, int $asuransi, int $diskon): int
    {
        return max(0, $subtotal + $ongkir + $asuransi - $diskon);
    }

    /**
     * Ringkasan kerja hari ini.
     *
     * @param array{produk: Collection, pesanan: Collection, drop: Collection, komplain: Collection} $d
     */
    public static function dasbor(array $d, Carbon $kini): array
    {
        $produk = $d['produk'];
        $pesanan = $d['pesanan'];
        $lunas = $pesanan->whereIn('status', Katalog::PESANAN_LUNAS);
        // Barang drop yang belum rilis berstatus Tersedia tetapi belum tayang.
        $terjadwal = $produk->filter(fn ($p) => $p->status === 'Tersedia' && $p->terbit && $p->terbit->gt($kini));
        $tersedia = $produk->filter(fn ($p) => $p->status === 'Tersedia' && !($p->terbit && $p->terbit->gt($kini)));
        $endap = $kini->copy()->subDays(Katalog::HARI_MENGENDAP);
        $mengendap = $tersedia->filter(fn ($p) => $p->terbit && $p->terbit->lt($endap))->sortBy('terbit');

        $harian = ['label' => [], 'nilai' => []];
        for ($i = 13; $i >= 0; $i--) {
            $h = $kini->copy()->startOfDay()->subDays($i);
            $harian['label'][] = $h->translatedFormat('j M');
            $harian['nilai'][] = (int) $lunas->filter(fn ($o) => $o->tanggal?->isSameDay($h))->sum('total');
        }

        $drop = $d['drop']->sortByDesc('rilis')->map(function ($x) use ($produk, $kini) {
            $isi = $produk->filter(fn ($p) => mb_strtolower((string) $p->drop) === mb_strtolower((string) $x->nama));
            $batas = $x->rilis?->copy()->addHours(Katalog::JAM_SELL_THROUGH);
            $cepat = $isi->filter(fn ($p) => $p->terjual && $batas && $p->terjual->lte($batas))->count();
            $rilis = $x->rilis && $x->rilis->lte($kini);

            return ['nama' => $x->nama, 'nomor' => $x->nomor, 'rilis' => $x->rilis?->format('Y-m-d H:i'), 'sudahRilis' => $rilis,
                'barang' => $isi->count(), 'terjual' => $isi->whereIn('status', ['Terjual', 'Dipesan'])->count(),
                'sellThrough' => $rilis && $isi->count() ? round($cepat / $isi->count() * 100, 1) : null];
        })->values();

        return [
            'kartu' => [
                'omzetBulanIni' => (int) $lunas->filter(fn ($o) => $o->tanggal?->isSameMonth($kini))->sum('total'),
                'omzet30' => (int) $lunas->filter(fn ($o) => $o->tanggal && $o->tanggal->gte($kini->copy()->subDays(30)))->sum('total'),
                'pesananBulanIni' => $pesanan->filter(fn ($o) => $o->tanggal?->isSameMonth($kini) && !in_array($o->status, Katalog::PESANAN_BERHENTI, true))->count(),
                'menungguBayar' => $pesanan->where('status', 'Menunggu Bayar')->count(),
                'antreanKemas' => $pesanan->where('status', 'Dibayar')->count(),
                'siapKirim' => $pesanan->where('status', 'Dikemas')->count(),
                'dikirim' => $pesanan->where('status', 'Dikirim')->count(),
                'tersedia' => $tersedia->count(),
                'nilaiStok' => (int) $tersedia->sum('harga'),
                'draf' => $produk->where('status', 'Draf')->count(),
                'terjadwal' => $terjadwal->count(),
                'terjual' => $produk->where('status', 'Terjual')->count(),
                'komplainTerbuka' => $d['komplain']->whereIn('status', ['Diajukan', 'Ditinjau'])->count(),
                'mengendap' => $mengendap->count(),
            ],
            'harian' => $harian,
            'statusPesanan' => collect(Katalog::STATUS_PESANAN)->map(fn ($s) => ['label' => $s, 'nilai' => $pesanan->where('status', $s)->count()])->filter(fn ($s) => $s['nilai'] > 0)->values()->all(),
            'grade' => collect(Katalog::GRADE)->map(fn ($g) => ['label' => "Grade $g", 'nilai' => $tersedia->where('grade', $g)->count()])->filter(fn ($g) => $g['nilai'] > 0)->values()->all(),
            'drop' => $drop->all(),
            'dropBerikutnya' => $drop->filter(fn ($x) => !$x['sudahRilis'] && $x['rilis'])->sortBy('rilis')->first(),
            'merek' => $produk->where('status', 'Terjual')->groupBy(fn ($p) => $p->merek ?: 'Tanpa merek')
                ->map(fn ($g, $m) => ['label' => $m, 'nilai' => $g->count()])->sortByDesc('nilai')->take(6)->values()->all(),
            'mengendap' => $mengendap->take(8)->map(fn ($p) => ['sku' => $p->sku, 'nama' => $p->nama, 'harga' => (int) $p->harga,
                'hari' => (int) $p->terbit->diffInDays($kini)])->values()->all(),
        ];
    }
}
