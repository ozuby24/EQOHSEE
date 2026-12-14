<?php

namespace App\Support;

use App\Models\AngkutJalan;
use App\Models\AngkutJalanInspeksi;
use Illuminate\Support\Carbon;

/**
 * Peringatan jalan tambang (Update 77), dalam bentuk yang sama dengan
 * PeringatanAngkutan supaya ikut di ringkasan Dispatch & Pengangkutan.
 */
final class PeringatanJalan
{
    /** Butir geometri yang kekurangannya langsung berakibat unit terguling atau keluar jalan. */
    private const BERAT = ['lebar', 'tanggul', 'grade', 'separator'];

    /** @return list<array{kode:string,level:string,judul:string,ket:string,saran:string}> */
    public static function susun(?Carbon $pada = null): array
    {
        $kini = Waktu::lokal($pada ?? now());
        $jalan = AngkutJalan::query()->with('acuan')->where('aktif', true)->orderBy('kode')->get();
        if ($jalan->isEmpty()) return [];

        // Kolom waktu inspeksi jam setempat: nilainya dibaca lewat model, bukan agregat mentah.
        $terakhir = AngkutJalanInspeksi::query()->whereIn('angkut_jalan_id', $jalan->pluck('id'))
            ->orderByDesc('waktu')->get(['id', 'angkut_jalan_id', 'waktu'])->unique('angkut_jalan_id')->keyBy('angkut_jalan_id');

        $p = [];
        foreach ($jalan as $j) {
            if ($j->status !== 'buka') {
                $p[] = [
                    'kode' => 'jalan-status-'.$j->id.'-'.($j->status_sejak?->format('YmdHi') ?? '0'),
                    'level' => $j->status === 'tutup' ? PeringatanAngkutan::TINGGI : PeringatanAngkutan::SEDANG,
                    'judul' => "{$j->kode} {$j->nama}: ".mb_strtoupper(JalanTambang::STATUS[$j->status] ?? $j->status)
                        .($j->status_sejak ? ' sejak '.$j->status_sejak->format('d M H:i') : ''),
                    'ket' => $j->status_alasan ?: JalanTambang::ARTI_STATUS[$j->status],
                    'saran' => $j->status === 'tutup'
                        ? 'Arahkan unit ke jalur lain. Buka kembali hanya sesudah inspeksi ulang tanpa temuan kritis.'
                        : 'Pastikan pembatasannya diketahui seluruh operator lewat radio dan rambu sementara; perbaiki penyebabnya.',
                ];
            }

            $acuanUkur = $j->acuan && $j->acuan->lebar_m !== null && $j->acuan->diameter_roda_m !== null;
            if (!$acuanUkur) {
                $p[] = [
                    'kode' => 'jalan-acuan-'.$j->id,
                    'level' => PeringatanAngkutan::SEDANG,
                    'judul' => "Syarat lebar dan tanggul {$j->kode} belum dapat diperiksa",
                    'ket' => $j->acuan ? "Unit acuan {$j->acuan->kode} belum punya lebar dan diameter roda." : 'Ruas ini belum menunjuk unit terbesar yang melintasinya.',
                    'saran' => 'Pilih unit terbesar yang melintas, lalu isi lebar unit dan diameter rodanya di menu Armada.',
                ];
            }

            if ($j->status !== 'tutup') {
                $kurang = array_values(array_filter($j->geometri(), fn ($b) => $b['hasil'] === 'kurang'));
                if ($kurang !== []) {
                    $berat = array_filter($kurang, fn ($b) => in_array($b['kode'], self::BERAT, true)) !== [];
                    $p[] = [
                        'kode' => 'jalan-geometri-'.$j->id,
                        'level' => $berat ? PeringatanAngkutan::TINGGI : PeringatanAngkutan::SEDANG,
                        'judul' => "{$j->kode} belum memenuhi syarat jalan tambang",
                        'ket' => implode('; ', array_map(fn ($b) => "{$b['butir']} {$b['nilai']}, syarat {$b['syarat']}", $kurang)).'.',
                        'saran' => 'Perbaiki ruasnya atau batasi lalu lintasnya sampai diperbaiki. Dasar: '.JalanTambang::DASAR.'.',
                    ];
                }

                $akhir = $terakhir->get($j->id)?->waktu;
                if ($akhir === null || $akhir->lt($kini->copy()->subHours(JalanTambang::INSPEKSI_MAKS_JAM))) {
                    $p[] = [
                        'kode' => 'jalan-inspeksi-'.$j->id,
                        'level' => PeringatanAngkutan::SEDANG,
                        'judul' => "{$j->kode} belum diinspeksi lebih dari ".JalanTambang::INSPEKSI_MAKS_JAM.' jam',
                        'ket' => $akhir ? 'Inspeksi terakhir '.$akhir->format('d M H:i').'.' : 'Belum pernah diinspeksi.',
                        'saran' => 'Inspeksi jalan tiap shift, dan selalu sesudah hujan, sebelum unit mulai mengangkut.',
                    ];
                }
            }
        }

        return $p;
    }
}
