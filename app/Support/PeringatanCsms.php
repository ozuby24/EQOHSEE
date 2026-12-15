<?php

namespace App\Support;

use App\Models\PjpKontrak;
use App\Models\PjpKontrakEvaluasi;
use App\Models\PjpKontrakInspeksi;
use App\Models\PjpLaporan;
use App\Models\TindakLanjut;
use Illuminate\Support\Carbon;

/**
 * Peringatan CSMS kontraktor (Update 79) untuk halaman Kontrak dan beranda
 * modul PJP. Bentuknya sama dengan peringatan modul lain:
 * {kode, level, judul, ket, saran}.
 *
 * Yang diperiksa hanya kontrak yang masih menuntut pengawasan. Kontrak
 * selesai hanya diingatkan bila evaluasi akhirnya belum diisi (Update 80).
 *
 * Update 80 menambah peringatan pemantauan: inspeksi lapangan yang lewat
 * selangnya, laporan kinerja bulanan yang belum masuk, kecelakaan berat
 * atau mati bulan ini dan bulan lalu, tindak lanjut temuan inspeksi yang
 * lewat tenggat, dan PJP yang evaluasi akhirnya tidak merekomendasikan
 * pemakaian ulang tanpa perbaikan.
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
            ->with(['pjp', 'syarats', 'inspeksis', 'kinerjas'])
            ->orderBy('mulai')
            ->get();

        $hariIni = CsmsPantau::hari($pada ? Waktu::lokal($pada) : Waktu::kini());
        $nilai = [];
        $tenaga = [];
        $p = [];

        $evaluasi = CsmsPantau::evaluasiTerakhir($kontrak->filter(fn (PjpKontrak $k) => $k->praKerja())
            ->pluck('pjp_id')->filter()->map(fn ($v) => (int) $v)->unique()->values()->all());
        $tindak = CsmsPantau::tindakLanjut($kontrak->flatMap(fn (PjpKontrak $k) => $k->inspeksis->pluck('id'))
            ->map(fn ($v) => (int) $v)->values()->all())->groupBy('sumber_id');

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

            // Tindak lanjut temuan inspeksi lapangan yang lewat tenggat (Update 80).
            $pantau = CsmsPantau::keadaan($k, $k->inspeksis->flatMap(fn (PjpKontrakInspeksi $i) => $tindak->get($i->id, collect())), $hariIni);
            $telat = $pantau['terlambat'];
            if ($telat->isNotEmpty()) {
                $tertua = $telat->sortBy(fn (TindakLanjut $t) => $t->target_selesai?->toDateString())->first();
                $p[] = [
                    'kode'  => 'csms-temuan-'.$k->id,
                    'level' => $telat->contains(fn (TindakLanjut $t) => in_array($t->prioritas, ['tinggi', 'kritis'], true)) ? self::TINGGI : self::SEDANG,
                    'judul' => "{$nama}: ".$telat->count().' temuan inspeksi lewat tenggat',
                    'ket'   => $tertua->judul.' (tenggat '.$tertua->target_selesai?->format('d-m-Y').').',
                    'saran' => 'Tagih penutupannya ke '.($k->pj_kontraktor ?: $pjp).'. Temuan kritis yang belum ditutup adalah alasan untuk menghentikan pekerjaan.',
                ];
            }

            if ($k->praKerja()) {
                $kurang = array_values(array_filter($gerbang['alasan'], fn (string $a) => str_starts_with($a, 'Belum terpenuhi')));

                // Evaluasi akhir kontrak sebelumnya tidak merekomendasikan PJP ini tanpa perbaikan.
                $ev = $evaluasi->get((int) $k->pjp_id);
                if ($ev instanceof PjpKontrakEvaluasi && $ev->rekomendasi !== 'lanjut') {
                    $tidak = $ev->rekomendasi === 'tidak';
                    $p[] = [
                        'kode'  => 'csms-rekomendasi-'.$k->id,
                        'level' => $tidak ? self::TINGGI : self::SEDANG,
                        'judul' => "{$pjp} ".($tidak ? 'tidak direkomendasikan' : 'direkomendasikan dengan perbaikan')
                            .' pada evaluasi '.($ev->kontrak?->nomor ?? 'kontrak sebelumnya'),
                        'ket'   => $ev->perbaikan ? 'Perbaikan yang dituntut: '.$ev->perbaikan : 'Total evaluasi '.CsmsPantau::angka($ev->total(), 1).'.',
                        'saran' => $tidak
                            ? "Pastikan pemakaian PJP ini untuk {$nama} disetujui KTT dan perbaikannya terbukti sebelum izin mulai kerja."
                            : 'Periksa bukti perbaikannya sebelum izin mulai kerja diterbitkan.',
                    ];
                }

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

            // Laporan kinerja K3 bulanan yang sudah lewat batasnya (Update 80).
            $belum = $pantau['belumLapor'];
            if ($belum !== []) {
                $p[] = [
                    'kode'  => 'csms-kinerja-'.$k->id,
                    'level' => self::SEDANG,
                    'judul' => "{$nama}: ".count($belum).' laporan kinerja K3 bulanan belum masuk',
                    'ket'   => implode(', ', array_map(fn (string $b) => CsmsPantau::namaBulan($b), array_slice($belum, -3)))
                        .(count($belum) > 3 ? ', dan bulan sebelumnya.' : '.'),
                    'saran' => 'Tagih laporannya ke kontraktor: jam kerja, kecelakaan, dan indikator pendahulu. Batasnya tanggal '
                        .PjpLaporan::BATAS_TANGGAL_LAPORAN.' bulan berikutnya.',
                ];
            }

            // Kecelakaan berat atau mati bulan ini dan bulan lalu.
            $sejak = $hariIni->copy()->startOfMonth()->subMonthNoOverflow();
            foreach ($k->kinerjas as $r) {
                if ($r->periode === null || ($r->kecelakaan_berat + $r->kecelakaan_mati) === 0) continue;
                $periode = CsmsPantau::hari($r->periode);
                if ($periode->lt($sejak)) continue;

                $bagian = array_filter([
                    $r->kecelakaan_mati > 0 ? "{$r->kecelakaan_mati} kecelakaan mati" : null,
                    $r->kecelakaan_berat > 0 ? "{$r->kecelakaan_berat} kecelakaan berat" : null,
                ]);
                $p[] = [
                    'kode'  => 'csms-celaka-'.$k->id.'-'.$periode->format('Ym'),
                    'level' => self::TINGGI,
                    'judul' => "{$nama}: ".implode(' dan ', $bagian).' pada '.CsmsPantau::namaBulan($periode),
                    'ket'   => (string) ($r->catatan ?: 'Uraian kecelakaannya belum ditulis.'),
                    'saran' => 'Pastikan kecelakaannya dilaporkan ke Kepala Inspektur Tambang dan diinvestigasi, lalu tinjau ulang kelayakan kontraktor dan pengawasan pekerjaannya.',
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
                // Inspeksi lapangan yang lewat selang tingkat risikonya (Update 80).
                $terakhir = $pantau['terakhir']?->waktu;
                $berikut = $pantau['berikut'];
                if ($berikut !== null && $hariIni->gt($berikut)) {
                    $p[] = [
                        'kode'  => 'csms-inspeksi-'.$k->id,
                        'level' => self::SEDANG,
                        'judul' => "{$nama}: inspeksi lapangan terlambat ".abs((int) Waktu::sisaHari($berikut, $hariIni)).' hari',
                        'ket'   => ($terakhir ? 'Inspeksi terakhir '.$terakhir->format('d-m-Y') : 'Belum pernah diinspeksi sejak mulai bekerja')
                            .'. Pekerjaan berisiko '.Csms::TINGKAT[$k->tingkat_risiko].' diinspeksi paling lambat tiap '
                            .CsmsPantau::hariInspeksi($k->tingkat_risiko).' hari.',
                        'saran' => 'Jadwalkan inspeksi lapangan pekerjaan ini dan catat hasilnya di halaman Inspeksi kontrak.',
                    ];
                }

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

        // Kontrak selesai yang belum dievaluasi (Update 80).
        $tanpaNilai = PjpKontrak::query()
            ->where('status', 'selesai')
            ->whereDoesntHave('evaluasi')
            ->with('pjp')
            ->orderBy('selesai_pada')
            ->get();
        foreach ($tanpaNilai as $k) {
            $p[] = [
                'kode'  => 'csms-evaluasi-'.$k->id,
                'level' => self::SEDANG,
                'judul' => "{$k->nomor} {$k->judul} selesai tanpa evaluasi akhir",
                'ket'   => ($k->pjp?->nama_perusahaan ?? 'PJP').($k->selesai_pada ? ', ditutup '.$k->selesai_pada->format('d-m-Y') : '').'.',
                'saran' => 'KTT atau admin mengisi evaluasi akhirnya supaya rekomendasi PJP ini tercatat sebelum dipakai lagi.',
            ];
        }

        usort($p, fn ($a, $b) => ($a['level'] === self::TINGGI ? 0 : 1) <=> ($b['level'] === self::TINGGI ? 0 : 1));

        return $p;
    }
}
