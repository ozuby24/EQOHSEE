<?php

namespace App\Support\Anggota;

use App\Models\Anggota\{Langganan, Paket, Tambahan};
use App\Models\Company;
use App\Models\Pembelian\{Pesanan, Produk};
use Illuminate\Support\Facades\DB;

/**
 * Metrik Monetization Center (FSD §14.2). Semua dari basis data; tidak
 * ada angka yang ditulis di tampilan.
 */
final class Metrik
{
    /**
     * MRR: Σ langganan aktif/tenggang — harga periode ÷ bulan periode —
     * ditambah add-on yang berlaku. Uji coba, terbatas, dan kontrak tanpa
     * harga tidak dihitung.
     */
    public static function mrr(): int
    {
        $harga = Produk::query()->where('jenis', Produk::PAKET_ANGGOTA)->get()
            ->mapWithKeys(fn ($p) => [$p->paket_kode.'|'.$p->siklus => (int) $p->harga]);
        $hargaTambahan = Produk::query()->where('jenis', Produk::TAMBAHAN)->pluck('harga', 'kode_tambahan');

        $total = 0.0;
        Langganan::query()->with(['paket', 'tambahan'])
            ->whereIn('status', [Langganan::AKTIF, Langganan::TENGGANG])
            ->each(function (Langganan $l) use (&$total, $harga, $hargaTambahan) {
                $bulan = Tagihan::BULAN[$l->siklus] ?? null;
                if (! $bulan) return;   // kontrak: dicatat di luar tagihan bulanan

                $periode = $l->harga_terkunci ?? $harga[$l->paket?->kode.'|'.$l->siklus] ?? $l->paket?->hargaSiklus($l->siklus) ?? 0;
                $total += $periode / $bulan;

                foreach ($l->tambahan as $t) {
                    if (! $t->berlaku()) continue;
                    $satuan = (int) ($hargaTambahan[$t->kode] ?? $t->harga_satuan);
                    $total += $satuan * max(1, $t->jumlah) * (Tagihan::KALI_TAMBAHAN[$l->siklus] ?? 1) / $bulan;
                }
            });

        return (int) round($total);
    }

    /** @return array<string,mixed> */
    public static function ringkasan(): array
    {
        $mrr = self::mrr();
        $berbayar = Langganan::query()->whereIn('status', [Langganan::AKTIF, Langganan::TENGGANG])->count();
        $kini = now();

        $membership = fn () => Pesanan::query()->where('jenis_tagihan', '!=', Pesanan::BELI);

        $terbuka = $membership()->where(function ($q) use ($kini) {
            $q->where('status', Pesanan::MENUNGGU_VERIFIKASI)
                ->orWhere(fn ($w) => $w->where('status', Pesanan::MENUNGGU_BAYAR)
                    ->where(fn ($e) => $e->whereNull('kedaluwarsa_pada')->orWhere('kedaluwarsa_pada', '>=', $kini)));
        });

        return [
            'mrr' => $mrr,
            'arr' => $mrr * 12,
            'arpu' => $berbayar ? (int) round($mrr / $berbayar) : 0,
            'berbayar' => $berbayar,
            'ujiCoba' => Langganan::query()->where('status', Langganan::UJI_COBA)->count(),
            'terbatas' => Langganan::query()->where('status', Langganan::TERBATAS)->count(),
            'berhentiBulanIni' => DB::table('anggota_riwayat')->where('peristiwa', 'berhenti')
                ->where('created_at', '>=', $kini->copy()->startOfMonth())->count(),
            'tagihanTerbuka' => ['jumlah' => (clone $terbuka)->count(), 'nilai' => (int) (clone $terbuka)->sum('total')],
            'masukBulanIni' => (int) $membership()->where('status', Pesanan::LUNAS)->bukanSimulasi()
                ->whereBetween('diverifikasi_pada', [$kini->copy()->startOfMonth(), $kini->copy()->endOfMonth()])->sum('total'),
            'tanpaLangganan' => Company::query()->where('demo', false)->whereDoesntHave('langgananHidup')->count(),
            // Perkiraan pendapatan sponsor 30 hari (eksklusif + eCPM + prospek) — di luar MRR.
            'iklan30' => (int) collect(self::iklan(30))->sum('nilai'),
        ];
    }

    /** Sebaran langganan hidup per paket & status. @return list<array<string,mixed>> */
    public static function sebaran(): array
    {
        $baris = Langganan::query()->whereIn('status', Langganan::HIDUP)
            ->selectRaw('paket_id, status, COUNT(*) AS n')->groupBy('paket_id', 'status')->get();
        $paket = Paket::query()->orderBy('urutan')->get();

        return $paket->map(fn (Paket $p) => [
            'kode' => $p->kode, 'nama' => $p->nama, 'lencana' => $p->lencana,
            'status' => collect(Langganan::HIDUP)->mapWithKeys(fn ($s) => [$s => (int) ($baris->first(fn ($b) => $b->paket_id === $p->id && $b->status === $s)?->n ?? 0)])->all(),
        ])->values()->all();
    }

    /**
     * Statistik iklan pembuka per kampanye dalam $hari terakhir, berikut
     * perkiraan nilainya menurut model harga kampanye:
     *   eksklusif → harga per bulan × (hari ÷ 30), hanya bila kampanye berjalan
     *   ecpm      → tayang ÷ 1.000 × harga
     *   prospek   → prospek × harga
     *   promo     → 0 (nilainya di klik upgrade)
     *
     * @return list<array<string,mixed>>
     */
    public static function iklan(int $hari = 30): array
    {
        return DB::table('iklan_statistik_harian as s')
            ->join('iklan_kampanye as k', 'k.id', '=', 's.kampanye_id')
            ->where('s.tanggal', '>=', today()->subDays($hari - 1)->toDateString())
            ->groupBy('k.id', 'k.judul', 'k.cadangan', 'k.model_harga', 'k.harga')
            ->selectRaw('k.id, k.judul, k.cadangan, k.model_harga, k.harga, SUM(s.tayang) AS tayang, SUM(s.selesai) AS selesai,
                SUM(s.lewati) AS lewati, SUM(s.klik) AS klik, SUM(s.klik_upgrade) AS klik_upgrade, SUM(s.prospek) AS prospek,
                COUNT(DISTINCT s.tanggal) AS hari_tayang')
            ->orderByDesc('tayang')->get()
            ->map(fn ($r) => [
                'id' => (int) $r->id, 'judul' => $r->judul, 'cadangan' => (bool) $r->cadangan, 'model' => $r->model_harga,
                'tayang' => (int) $r->tayang, 'selesai' => (int) $r->selesai, 'lewati' => (int) $r->lewati,
                'klik' => (int) $r->klik, 'klikUpgrade' => (int) $r->klik_upgrade, 'prospek' => (int) $r->prospek,
                'ctr' => $r->tayang ? round(((int) $r->klik + (int) $r->klik_upgrade + (int) $r->prospek) * 100 / (int) $r->tayang, 2) : 0,
                'nilai' => self::nilaiIklan((string) $r->model_harga, (int) $r->harga, (int) $r->tayang, (int) $r->prospek,
                    min($hari, (int) $r->hari_tayang)),
            ])->all();
    }

    public static function nilaiIklan(string $model, int $harga, int $tayang, int $prospek, int $hari): int
    {
        return match ($model) {
            'eksklusif' => (int) round($harga * min(30, $hari) / 30),
            'ecpm' => (int) round($tayang * $harga / 1000),
            'prospek' => $prospek * $harga,
            default => 0,
        };
    }
}
