<?php

namespace App\Support;

use App\Models\PjpKontrak;
use Illuminate\Support\Carbon;

/**
 * Peringatan CSMS kontraktor (Update 79) untuk halaman Kontrak dan beranda
 * modul PJP. Bentuknya sama dengan peringatan modul lain:
 * {kode, level, judul, ket, saran}.
 *
 * Yang diperiksa hanya kontrak yang masih menuntut pengawasan; kontrak
 * selesai tidak lagi diingatkan.
 */
final class PeringatanCsms
{
    public const TINGGI = 'tinggi';
    public const SEDANG = 'sedang';

    /** @return list<array{kode:string,level:string,judul:string,ket:string,saran:string}> */
    public static function susun(?Carbon $pada = null): array
    {
        $kontrak = PjpKontrak::query()
            ->whereIn('status', Csms::AKTIF)
            ->with(['pjp', 'syarats'])
            ->orderBy('mulai')
            ->get();

        if ($kontrak->isEmpty()) return [];

        $nilai = [];
        $tenaga = [];
        $p = [];

        foreach ($kontrak as $k) {
            $nilai[$k->pjp_id] ??= Csms::nilaiPjp($k->pjp);
            $t = null;
            if ($k->mnr_subkontraktor_id) {
                $t = $tenaga[$k->mnr_subkontraktor_id] ??= Csms::tenagaKerja($k->mnr_subkontraktor_id);
            }

            $syarat = Csms::syarat($k, $t);
            $gerbang = Csms::gerbang($k, $syarat, $nilai[$k->pjp_id]['skor'], $nilai[$k->pjp_id]['legalitas']);
            $nama = $k->nomor.' '.$k->judul;
            $pjp = $k->pjp?->nama_perusahaan ?? 'PJP';
            $sisaMulai = Waktu::sisaHari($k->mulai, $pada ? Waktu::lokal($pada) : null);

            // Skor PJP tidak lagi cukup untuk tingkat risiko kontraknya.
            $persen = (float) $nilai[$k->pjp_id]['skor']['persentase'];
            if (!Csms::layak($persen, $k->tingkat_risiko)) {
                $p[] = [
                    'kode'  => 'csms-layak-'.$k->id,
                    'level' => $k->status === 'berjalan' ? self::TINGGI : self::SEDANG,
                    'judul' => "{$pjp} belum layak untuk {$nama}",
                    'ket'   => 'Skor prakualifikasi '.Csms::persen($persen).' (kategori '.$nilai[$k->pjp_id]['skor']['kategori_risiko']
                        .'), pekerjaan ini berisiko '.Csms::TINGKAT[$k->tingkat_risiko].'.',
                    'saran' => $k->status === 'berjalan'
                        ? 'Tinjau ulang apakah pekerjaan boleh diteruskan. Perketat pengawasan langsung sampai skor prakualifikasi dinaikkan.'
                        : 'Lengkapi checklist Persyaratan PJP, kurangi lingkup berisiko, atau tunjuk PJP lain sebelum izin mulai kerja.',
                ];
            }

            if ($k->praKerja()) {
                $kurang = array_values(array_filter($gerbang['alasan'], fn (string $a) => str_starts_with($a, 'Belum terpenuhi')));

                if ($sisaMulai !== null && $sisaMulai < 0) {
                    $p[] = [
                        'kode'  => 'csms-telat-'.$k->id,
                        'level' => self::TINGGI,
                        'judul' => "{$nama}: jadwal mulai lewat ".abs($sisaMulai).' hari, izin mulai kerja belum terbit',
                        'ket'   => $gerbang['boleh'] ? 'Seluruh syarat sudah lengkap, tinggal diterbitkan.' : count($gerbang['alasan']).' hal masih menahan izin.',
                        'saran' => 'Pastikan kontraktor belum bekerja di lapangan tanpa izin mulai kerja. Lengkapi syaratnya atau geser jadwalnya.',
                    ];
                } elseif ($sisaMulai !== null && $sisaMulai <= Csms::HARI_MULAI && $kurang !== []) {
                    $p[] = [
                        'kode'  => 'csms-mulai-'.$k->id,
                        'level' => self::SEDANG,
                        'judul' => "{$nama} mulai ".($sisaMulai === 0 ? 'hari ini' : "{$sisaMulai} hari lagi").', '.count($kurang).' syarat wajib belum terpenuhi',
                        'ket'   => implode(' ', array_slice($kurang, 0, 3)).(count($kurang) > 3 ? ' …' : ''),
                        'saran' => 'Tagih kekurangannya ke kontraktor sekarang supaya izin mulai kerja tidak menahan jadwal.',
                    ];
                }

                continue;
            }

            if ($k->status === 'dihentikan') {
                $p[] = [
                    'kode'  => 'csms-henti-'.$k->id.'-'.($k->dihentikan_pada?->format('YmdHi') ?? '0'),
                    'level' => self::SEDANG,
                    'judul' => "{$nama} dihentikan".($k->dihentikan_pada ? ' sejak '.$k->dihentikan_pada->format('d M H:i') : ''),
                    'ket'   => (string) ($k->dihentikan_alasan ?: 'Alasan penghentian belum ditulis.'),
                    'saran' => 'Lanjutkan hanya sesudah tindakan perbaikan diperiksa dan seluruh syarat wajib kembali lengkap.',
                ];
            }

            // Berjalan atau dihentikan: syarat yang habis atau tidak lagi lengkap.
            foreach ($syarat as $s) {
                if (!$s['wajib'] || $s['otomatis'] || $s['status'] !== 'terpenuhi' || $s['sisaHari'] === null) continue;

                if ($s['sisaHari'] < 0) {
                    $p[] = [
                        'kode'  => 'csms-habis-'.$k->id.'-'.$s['kunci'],
                        'level' => self::TINGGI,
                        'judul' => "{$nama}: {$s['label']} kedaluwarsa",
                        'ket'   => 'Berakhir '.Csms::tgl($s['berlaku_sampai']).' ('.abs($s['sisaHari']).' hari lalu).',
                        'saran' => 'Minta bukti perpanjangan dari kontraktor dan perbarui syaratnya. Bila tidak ada, hentikan pekerjaan sampai diperbarui.',
                    ];
                } elseif ($s['sisaHari'] <= Csms::HARI_INGAT) {
                    $p[] = [
                        'kode'  => 'csms-ingat-'.$k->id.'-'.$s['kunci'],
                        'level' => self::SEDANG,
                        'judul' => "{$nama}: {$s['label']} habis ".($s['sisaHari'] === 0 ? 'hari ini' : "{$s['sisaHari']} hari lagi"),
                        'ket'   => 'Berlaku sampai '.Csms::tgl($s['berlaku_sampai']).'.',
                        'saran' => 'Minta bukti perpanjangan sebelum tanggal itu.',
                    ];
                }
            }

            if ($k->status === 'berjalan') {
                $lepas = array_values(array_filter($syarat, fn ($s) => $s['wajib'] && !$s['otomatis'] && $s['status'] !== 'terpenuhi'));
                if ($lepas !== []) {
                    $p[] = [
                        'kode'  => 'csms-lepas-'.$k->id,
                        'level' => self::SEDANG,
                        'judul' => "{$nama}: ".count($lepas).' syarat wajib tidak lagi lengkap',
                        'ket'   => implode(', ', array_map(fn ($s) => $s['label'], array_slice($lepas, 0, 3))).(count($lepas) > 3 ? ', …' : '.'),
                        'saran' => 'Biasanya karena penilaian risiko dinaikkan sesudah izin terbit. Penuhi butir barunya atau hentikan pekerjaan.',
                    ];
                }

                if ($t !== null && $t['jumlah'] > 0 && $t['siap'] < $t['jumlah']) {
                    $tidak = $t['jumlah'] - $t['siap'];
                    $p[] = [
                        'kode'  => 'csms-pekerja-'.$k->id,
                        'level' => self::SEDANG,
                        'judul' => "{$nama}: {$tidak} dari {$t['jumlah']} pekerja tidak lagi memenuhi syarat",
                        'ket'   => implode('; ', array_map(
                            fn ($b) => $b['nama'].' ('.implode(', ', $b['catatan']).')',
                            array_slice(array_values(array_filter($t['baris'], fn ($b) => !$b['siap'])), 0, 3),
                        )).'.',
                        'saran' => 'Tarik pekerja tersebut dari lokasi sampai induksi atau MCU-nya diperbarui di Miners.',
                    ];
                }

                $sisaSelesai = Waktu::sisaHari($k->selesai, $pada ? Waktu::lokal($pada) : null);
                if ($sisaSelesai !== null && $sisaSelesai < 0) {
                    $p[] = [
                        'kode'  => 'csms-lewat-'.$k->id,
                        'level' => self::SEDANG,
                        'judul' => "{$nama} melewati tanggal selesai ".abs($sisaSelesai).' hari',
                        'ket'   => 'Tanggal selesai kontrak '.$k->selesai?->format('d-m-Y').'.',
                        'saran' => 'Tutup kontraknya bila pekerjaan sudah selesai, atau perbarui tanggal selesainya bila diperpanjang.',
                    ];
                }
            }
        }

        usort($p, fn ($a, $b) => ($a['level'] === self::TINGGI ? 0 : 1) <=> ($b['level'] === self::TINGGI ? 0 : 1));

        return $p;
    }
}
