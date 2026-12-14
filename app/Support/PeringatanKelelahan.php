<?php

namespace App\Support;

use App\Models\AngkutKesiapan;
use App\Models\AngkutLelah;
use App\Models\AngkutRegu;
use Illuminate\Support\Carbon;

/**
 * Peringatan kesiapan kerja dan kelelahan operator (Update 76).
 *
 * Tampil di halaman Kesiapan Kerja dan ikut di ringkasan Dispatch &
 * Pengangkutan, dengan bentuk yang sama dengan PeringatanAngkutan
 * (kode, level, judul, ket, saran) supaya tombol "buat tindak lanjut"
 * di sana langsung berlaku.
 *
 * Kolom waktu kedua tabel menyimpan jam setempat (JamSetempat), jadi
 * batas kuerinya juga jam setempat.
 */
final class PeringatanKelelahan
{
    /** @return list<array{kode:string,level:string,judul:string,ket:string,saran:string}> */
    public static function susun(?Carbon $pada = null): array
    {
        $kini = Waktu::lokal($pada ?? now());
        $p = [];

        // Operator yang dinyatakan tidak boleh mengoperasikan unit tetapi
        // tercatat lelah di balik kemudi: keputusan pagi itu tidak dijalankan.
        $lolos = AngkutLelah::query()->with('kesiapan')
            ->where('waktu', '>=', $kini->copy()->subHours(24))
            ->whereHas('kesiapan', fn ($q) => $q->where('boleh_operasi', false))
            ->orderByDesc('waktu')->get();
        foreach ($lolos as $l) {
            $p[] = [
                'kode'  => 'lelah-tak-layak-'.$l->id,
                'level' => PeringatanAngkutan::TINGGI,
                'judul' => "{$l->nama} tetap mengoperasikan unit padahal dinyatakan tidak boleh",
                'ket'   => 'Pemeriksaan kesiapan '.$l->kesiapan?->waktu?->format('d M H:i').' menyatakan '.mb_strtolower(Kelelahan::HASIL[$l->kesiapan?->hasil] ?? '-')
                    .', lalu pada '.$l->waktu?->format('d M H:i').' tercatat '.mb_strtolower(Kelelahan::JENIS_LELAH[$l->jenis] ?? $l->jenis).'.',
                'saran' => 'Telusuri mengapa keputusan pemeriksaan tidak sampai ke pengawas lapangan dan dispatcher; pastikan daftar operator tidak layak dibagikan sebelum shift mulai.',
            ];
        }

        $positif = AngkutKesiapan::query()->where('alkohol', 'positif')
            ->where('waktu', '>=', $kini->copy()->subDays(3))->orderByDesc('waktu')->get();
        foreach ($positif as $k) {
            $p[] = [
                'kode'  => 'alkohol-positif-'.$k->id,
                'level' => PeringatanAngkutan::TINGGI,
                'judul' => "Uji alkohol positif: {$k->nama}",
                'ket'   => 'Pemeriksaan '.$k->waktu?->format('d M H:i').' oleh '.$k->pemeriksa.'.',
                'saran' => 'Jalankan prosedur alkohol dan obat perusahaan: konfirmasi uji, tidak bekerja pada shift ini, dan tindak lanjut oleh atasan dan HR.',
            ];
        }

        $berulang = AngkutLelah::query()->where('waktu', '>=', $kini->copy()->subDays(30))
            ->orderByDesc('waktu')->get(['id', 'nama', 'kunci', 'waktu', 'jenis'])
            ->groupBy('kunci')->filter(fn ($g) => $g->count() >= Kelelahan::BERULANG_30_HARI);
        foreach ($berulang as $kunci => $g) {
            $p[] = [
                'kode'  => 'lelah-berulang-'.substr(md5((string) $kunci), 0, 10),
                'level' => PeringatanAngkutan::SEDANG,
                'judul' => "{$g->first()->nama}: {$g->count()} kejadian lelah dalam 30 hari",
                'ket'   => 'Terakhir '.$g->first()->waktu?->format('d M H:i').'. Kejadian yang berulang pada orang yang sama jarang soal kemauan; biasanya soal tidur, roster, atau kesehatan.',
                'saran' => 'Bicarakan dengan operatornya, tinjau pola shift dan jam tidurnya, dan rujuk ke pemeriksaan kesehatan (misalnya gangguan tidur) bila perlu.',
            ];
        }

        // Unit yang dijadwalkan pada shift ini lebih banyak dari operator
        // yang sudah diperiksa. Dihitung hanya bila regunya sudah dicatat.
        $tanggal = Kelelahan::tanggalShift($kini);
        $unit = (int) AngkutRegu::query()->whereDate('tanggal', $tanggal)->where('status', '!=', 'ditolak')
            ->get(['jumlah_truk', 'jumlah_alat_muat'])->sum(fn ($r) => (int) $r->jumlah_truk + (int) $r->jumlah_alat_muat);
        if ($unit > 0) {
            $diperiksa = AngkutKesiapan::query()->whereDate('tanggal', $tanggal)->distinct()->count('kunci');
            if ($diperiksa < $unit) {
                $p[] = [
                    'kode'  => 'kesiapan-kurang-'.$tanggal,
                    'level' => PeringatanAngkutan::SEDANG,
                    'judul' => "Baru {$diperiksa} dari {$unit} operator yang diperiksa kesiapannya",
                    'ket'   => 'Regu angkut tanggal '.Carbon::parse($tanggal)->format('d M Y').' menjadwalkan '.$unit.' unit truk dan alat muat.',
                    'saran' => 'Periksa kesiapan kerja seluruh operator sebelum unitnya bergerak; operator yang belum diperiksa jangan diberi kunci unit.',
                ];
            }
        }

        return $p;
    }
}
