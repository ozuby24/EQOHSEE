<?php

namespace App\Support\Propertia;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Perhitungan PROPERTIA — dipindahkan dari DashboardService,
 * kalkulator KPR, dan perhitungan progres/biaya per unit aplikasi lama.
 * Murni: menerima koleksi baris, mengembalikan angka; tidak menyentuh
 * basis data, sehingga dapat diuji tanpa satu pun tabel.
 */
final class Hitung
{
    /** Ambang pengingat — sama dengan config propertia.reminder. */
    public const HARI_BOOKING = 3;
    public const HARI_TAGIHAN = 7;
    public const HARI_LEGAL = 7;

    /** Angsuran anuitas per bulan (dibulatkan ke rupiah). */
    public static function angsuran(float $pokok, float $bungaTahun, int $tenorBulan): int
    {
        if ($pokok <= 0 || $tenorBulan <= 0) return 0;

        $r = $bungaTahun / 100 / 12;
        if ($r <= 0) return (int) round($pokok / $tenorBulan);

        $f = (1 + $r) ** $tenorBulan;

        return (int) round($pokok * $r * $f / ($f - 1));
    }

    public static function totalPenjualan(float $harga, float $diskon, float $tambahan): int
    {
        return (int) max(0, round($harga - $diskon + $tambahan));
    }

    /**
     * Progres unit = bobot tahap terakhir yang selesai (bukan jumlahnya):
     * bobot di Katalog::TAHAP_BANGUN sudah kumulatif.
     *
     * @param list<string> $selesai tahap berstatus Selesai
     * @return array{0: string, 1: int} [tahap, persen]
     */
    public static function progresUnit(array $selesai): array
    {
        $tahap = 'Persiapan';
        $persen = 0;

        foreach (Katalog::TAHAP_BANGUN as $nama => $bobot) {
            if (in_array($nama, $selesai, true) && $bobot >= $persen) {
                $tahap = $nama;
                $persen = $bobot;
            }
        }

        return [$tahap, $persen];
    }

    /**
     * Angka dasbor PROPERTIA.
     *
     * @param array<string, Collection> $d kavling, lead, booking, penjualan, pembayaran, kpr, legal, kasbon, campaign
     */
    public static function dasbor(array $d, Carbon $hari): array
    {
        $hari = $hari->copy()->startOfDay();
        $kav = $d['kavling'];
        $jual = $d['penjualan']->where('status', '!=', 'Batal');
        $bayar = $d['pembayaran'];
        $belum = $bayar->whereIn('status', ['Belum Bayar', 'Menunggu Verifikasi']);
        $telat = $belum->filter(fn ($p) => $p->jatuh_tempo && $p->jatuh_tempo->lt($hari));
        $lead = $d['lead'];
        $dibangun = $kav->whereIn('status', ['Booking', 'SP3K', 'Terjual', 'Siap Huni']);

        $kartu = [
            'kavling' => $kav->count(),
            'tersedia' => $kav->where('status', 'Tersedia')->count(),
            'nilaiTersedia' => (float) $kav->where('status', 'Tersedia')->sum('harga'),
            'terjual' => $kav->whereIn('status', ['Terjual', 'Siap Huni'])->count(),
            'penjualan' => $jual->count(),
            'nilaiPenjualan' => (float) $jual->sum('total'),
            'penjualanBulanIni' => $jual->filter(fn ($j) => $j->tanggal?->isSameMonth($hari))->count(),
            'diterima' => (float) $bayar->where('status', 'Lunas')->sum('jumlah'),
            'piutang' => (float) $belum->sum('jumlah'),
            'telat' => $telat->count(),
            'nilaiTelat' => (float) $telat->sum('jumlah'),
            'menungguVerifikasi' => $bayar->where('status', 'Menunggu Verifikasi')->count(),
            'leadAktif' => $lead->whereNotIn('tahap', ['Akad', 'Batal'])->count(),
            'leadBulanIni' => $lead->filter(fn ($l) => $l->tanggal?->isSameMonth($hari))->count(),
            'konversi' => $lead->count() ? round($lead->where('tahap', 'Akad')->count() / $lead->count() * 100, 1) : null,
            'progres' => $dibangun->count() ? (int) round($dibangun->avg(fn ($k) => (int) $k->progres)) : null,
            'dibangun' => $kav->filter(fn ($k) => $k->progres > 0 && $k->progres < 100)->count(),
            'siap' => $kav->where('progres', 100)->count(),
            'terlambat' => $kav->filter(fn ($k) => $k->target_selesai && $k->target_selesai->lt($hari) && $k->progres < 100)->count(),
        ];

        $bulan = [];
        for ($i = 11; $i >= 0; $i--) {
            $b = $hari->copy()->startOfMonth()->subMonths($i);
            $g = $jual->filter(fn ($j) => $j->tanggal?->isSameMonth($b));
            $bulan['label'][] = $b->translatedFormat('M y');
            $bulan['nilai'][] = (float) $g->sum('total');
            $bulan['unit'][] = $g->count();
        }

        $leadCampaign = $lead->groupBy(fn ($l) => mb_strtolower(trim((string) $l->campaign)));

        return [
            'kartu' => $kartu,
            'statusKavling' => collect(Katalog::STATUS_KAVLING)->map(fn ($s) => ['label' => $s, 'nilai' => $kav->where('status', $s)->count(), 'warna' => Katalog::WARNA_KAVLING[$s]])->values()->all(),
            'funnel' => collect(Katalog::TAHAP_LEAD)->map(fn ($t) => ['tahap' => $t, 'n' => $lead->where('tahap', $t)->count()])->all(),
            'sumber' => $lead->groupBy(fn ($l) => $l->sumber ?: 'Lainnya')->map(fn ($g, $s) => ['label' => $s, 'nilai' => $g->count()])->sortByDesc('nilai')->values()->all(),
            'kpr' => collect(Katalog::kolom('kpr', 'status')['opsi'])->map(fn ($s) => ['label' => $s, 'nilai' => $d['kpr']->where('status', $s)->count()])
                ->filter(fn ($s) => $s['nilai'] > 0)->values()->all(),
            'bulanan' => $bulan,
            'campaign' => $d['campaign']->map(function ($k) use ($leadCampaign) {
                $l = $leadCampaign->get(mb_strtolower(trim((string) $k->nama)), collect());
                $n = $l->count();

                return ['nama' => $k->nama, 'kanal' => $k->kanal, 'status' => $k->status, 'anggaran' => (float) $k->anggaran,
                    'lead' => $n, 'target' => $k->target_lead, 'booking' => $l->whereIn('tahap', ['Booking', 'KPR', 'SP3K', 'Akad'])->count(),
                    'cpl' => $n ? round((float) $k->anggaran / $n) : null];
            })->sortByDesc('lead')->values()->all(),
            'pengingat' => self::pengingat($d, $hari),
        ];
    }

    /**
     * Pengingat terpusat (bagian 33 spesifikasi PROPERTIA): tagihan lewat
     * atau dekat jatuh tempo, booking hampir kedaluwarsa, lead yang
     * jadwal tindak lanjutnya tiba, tenggat legal, dan kasbon menunggu.
     */
    public static function pengingat(array $d, Carbon $hari): array
    {
        $p = [];

        foreach ($d['pembayaran']->whereIn('status', ['Belum Bayar', 'Menunggu Verifikasi']) as $b) {
            if (!$b->jatuh_tempo || $b->jatuh_tempo->gt($hari->copy()->addDays(self::HARI_TAGIHAN))) continue;
            $lewat = $b->jatuh_tempo->lt($hari);
            $p[] = ['jenis' => $lewat ? 'Tagihan lewat' : 'Tagihan jatuh tempo', 'judul' => "{$b->jenis} · {$b->customer}", 'ket' => 'Rp '.number_format((float) $b->jumlah, 0, ',', '.'),
                'tanggal' => $b->jatuh_tempo->format('Y-m-d'), 'nada' => $lewat ? 'merah' : 'emas', 'slug' => 'pembayaran'];
        }
        foreach ($d['booking']->where('status', 'Aktif') as $b) {
            if (!$b->kedaluwarsa || $b->kedaluwarsa->gt($hari->copy()->addDays(self::HARI_BOOKING))) continue;
            $lewat = $b->kedaluwarsa->lt($hari);
            $p[] = ['jenis' => $lewat ? 'Booking kedaluwarsa' : 'Booking hampir habis', 'judul' => "{$b->kavling} · {$b->customer}", 'ket' => $b->kode,
                'tanggal' => $b->kedaluwarsa->format('Y-m-d'), 'nada' => $lewat ? 'merah' : 'emas', 'slug' => 'booking'];
        }
        foreach ($d['lead']->whereNotIn('tahap', ['Akad', 'Batal']) as $l) {
            if (!$l->tindak_lanjut || $l->tindak_lanjut->gt($hari)) continue;
            $p[] = ['jenis' => 'Tindak lanjut lead', 'judul' => $l->nama, 'ket' => $l->tahap.($l->marketing ? ' · '.$l->marketing : ''),
                'tanggal' => $l->tindak_lanjut->format('Y-m-d'), 'nada' => 'biru', 'slug' => 'pipeline'];
        }
        foreach ($d['legal']->where('status', '!=', 'Selesai') as $l) {
            if (!$l->tenggat || $l->tenggat->gt($hari->copy()->addDays(self::HARI_LEGAL))) continue;
            $p[] = ['jenis' => 'Tenggat legal', 'judul' => "{$l->tahap} · {$l->kavling}", 'ket' => $l->notaris ?: ($l->customer ?: ''),
                'tanggal' => $l->tenggat->format('Y-m-d'), 'nada' => $l->tenggat->lt($hari) ? 'merah' : 'ungu', 'slug' => 'legal'];
        }
        foreach ($d['kasbon']->where('status', 'Diajukan') as $k) {
            $p[] = ['jenis' => 'Kasbon menunggu', 'judul' => $k->tukang, 'ket' => 'Rp '.number_format((float) $k->jumlah, 0, ',', '.').' · '.$k->keperluan,
                'tanggal' => $k->tanggal?->format('Y-m-d'), 'nada' => 'toska', 'slug' => 'kasbon'];
        }

        // Yang sudah lewat lebih dulu, lalu yang paling dekat waktunya.
        usort($p, fn ($a, $b) => [$a['nada'] !== 'merah', (string) $a['tanggal']] <=> [$b['nada'] !== 'merah', (string) $b['tanggal']]);

        return $p;
    }

    /**
     * Progres dan biaya per unit. Realisasi biaya dari modul Biaya
     * Pembangunan yang menyebut kavlingnya; material boros bila total
     * pemakaiannya melebihi pemakaian standar per unit lebih dari
     * Katalog::AMBANG_MATERIAL persen.
     */
    public static function perUnit(Collection $kavling, Collection $biaya, Collection $pakai, Collection $material, Carbon $hari): array
    {
        $biayaPer = $biaya->filter(fn ($b) => filled($b->kavling))->groupBy('kavling');
        $pakaiPer = $pakai->groupBy('kavling');
        $standar = $material->keyBy(fn ($m) => mb_strtolower($m->nama));
        $ambang = 1 + Katalog::AMBANG_MATERIAL / 100;

        return $kavling->filter(fn ($k) => !in_array($k->status, ['Tersedia', 'Hold'], true) || $k->progres > 0 || $biayaPer->has($k->kode))
            ->sortBy(fn ($k) => [$k->proyek, $k->blok, $k->nomor ?? PHP_INT_MAX, $k->kode])
            ->map(function ($k) use ($biayaPer, $pakaiPer, $standar, $ambang, $hari) {
                $realisasi = (float) $biayaPer->get($k->kode, collect())->sum('jumlah');
                $boros = $pakaiPer->get($k->kode, collect())->groupBy(fn ($u) => mb_strtolower($u->material))
                    ->map(function ($g, $nama) use ($standar, $ambang) {
                        $m = $standar->get($nama);
                        $std = (float) ($m->pemakaian_standar ?? 0);
                        $dipakai = (float) $g->sum('jumlah');

                        return $std > 0 && $dipakai > $std * $ambang
                            ? ['material' => $m->nama, 'satuan' => $m->satuan, 'dipakai' => $dipakai, 'standar' => $std, 'lebih' => round(($dipakai / $std - 1) * 100, 1)]
                            : null;
                    })->filter()->values()->all();

                return [
                    'id' => $k->id, 'kode' => $k->kode, 'proyek' => $k->proyek, 'blok' => $k->blok, 'tipe' => $k->tipe, 'customer' => $k->customer,
                    'status' => $k->status, 'tahap' => $k->tahap_bangun ?: 'Persiapan', 'progres' => (int) $k->progres,
                    'target' => $k->target_selesai?->format('Y-m-d'),
                    'terlambat' => $k->target_selesai && $k->target_selesai->lt($hari) && $k->progres < 100,
                    'anggaran' => (float) $k->anggaran_bangun, 'realisasi' => $realisasi,
                    'selisih' => (float) $k->anggaran_bangun - $realisasi, 'boros' => $boros,
                ];
            })->values()->all();
    }
}
