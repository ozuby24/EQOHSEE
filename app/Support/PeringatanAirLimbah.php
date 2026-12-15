<?php

namespace App\Support;

use App\Models\AirLaporan;
use App\Models\AirPenaatan;
use App\Models\WaterSump;

/**
 * Peringatan penaatan air limbah (Update 84), sebentuk dengan
 * PeringatanAir supaya dapat langsung dijadikan tindak lanjut di dasbor
 * penirisan.
 *
 *   airlimbah-tanpa-titik      ada kolam pengendap aktif, belum ada titik penaatan
 *   airlimbah-izin-{id}        persetujuan belum ada, kedaluwarsa, uji coba
 *                              berakhir tanpa SLO, atau segera berakhir
 *   airlimbah-kolam-{id}       titik belum ditautkan ke kolam penirisannya
 *   airlimbah-baku-{id}        titik belum punya baku mutu
 *   airlimbah-ph-{id}          hari membuang tanpa pH tercatat
 *   airlimbah-lab-{id}         uji bulanan terlewat (bulan lalu atau bulan ini)
 *   airlimbah-lab-segera-{id}  bulan berjalan segera berakhir tanpa contoh
 *   airlimbah-lab-tinjau-{id}  hasil uji menunggu tinjauan pada bulan yang sudah berakhir
 *   airlimbah-temuan-{id}      pelampauan belum dicatat penyebab dan penanggulangannya
 *   airlimbah-lapor-{id}       pelampauan tercatat tetapi belum dilaporkan ke instansi
 *   airlimbah-laporan          laporan triwulan lalu belum tercatat
 *
 * Jendela pantauan: uji dan pH sejak awal bulan lalu; pelampauan sejak
 * awal triwulan lalu (laporan triwulan menuntut semuanya sudah dicatat).
 */
final class PeringatanAirLimbah
{
    /** @return list<array{kode:string,level:string,judul:string,ket:string,saran:string}> */
    public static function susun(?int $perusahaan = null): array
    {
        $hari = LimbahB3::hari(Waktu::kini());
        $kini = $hari->toDateString();
        $titik = AirLimbah::titik($perusahaan);
        $p = [];

        if ($titik->isEmpty()) {
            $kolam = ($perusahaan === null ? WaterSump::query() : WaterSump::withoutGlobalScopes()->where('company_id', $perusahaan))
                ->where('status', 'aktif')->whereIn('jenis', ['sediment_pond', 'settling_pond'])->count();
            if ($kolam > 0) {
                $p[] = [
                    'kode'  => 'airlimbah-tanpa-titik',
                    'level' => PeringatanAir::SEDANG,
                    'judul' => 'Belum ada titik penaatan air limbah',
                    'ket'   => "{$kolam} kolam pengendap aktif, tetapi titik penaatannya belum didaftarkan.",
                    'saran' => 'Daftarkan titik penaatan di saluran keluar kolam pengendap beserta persetujuan teknisnya (Kepmen LH 113/2003 Pasal 8).',
                ];
            }

            return $p;
        }

        [$tahunLalu, $twLalu] = AirLimbah::triwulanLalu($hari);
        [$awalTwLalu, $akhirTwLalu] = AirLimbah::triwulan($tahunLalu, $twLalu);
        $awalBulanLalu = $hari->copy()->startOfMonth()->subMonthNoOverflow()->toDateString();

        $bulan = AirLimbah::susun($titik, $awalBulanLalu, $hari->copy()->endOfMonth()->toDateString(), $kini, $perusahaan);
        $lampau = AirLimbah::susun($titik, $awalTwLalu->toDateString(), $kini, $kini, $perusahaan);
        $perId = fn (array $data) => collect($data['titik'])->keyBy('id');
        $bulanPer = $perId($bulan);
        $lampauPer = $perId($lampau);

        foreach ($titik as $t) {
            $k = $t->kode();
            $izin = AirLimbah::statusIzin($t, $kini);

            /* ---------- persetujuan ---------- */

            $level = match ($izin['kode']) {
                'tanpa_izin', 'kedaluwarsa', 'tertahan' => PeringatanAir::TINGGI,
                'belum_slo' => PeringatanAir::SEDANG,
                'uji_coba', 'berlaku' => $izin['sisa'] !== null && $izin['sisa'] <= AirLimbah::HARI_IZIN ? PeringatanAir::SEDANG : null,
                default => null,
            };
            if ($level !== null) {
                $p[] = [
                    'kode'  => 'airlimbah-izin-'.$t->id,
                    'level' => $level,
                    'judul' => match ($izin['kode']) {
                        'uji_coba' => "Uji coba {$k} berakhir dalam {$izin['sisa']} hari",
                        'berlaku'  => "Izin pembuangan {$k} berakhir dalam {$izin['sisa']} hari",
                        default    => "{$k}: {$izin['label']}",
                    },
                    'ket'   => $izin['ket'],
                    'saran' => match ($izin['kode']) {
                        'uji_coba', 'tertahan', 'belum_slo' => 'Ajukan verifikasi dan SLO dengan laporan uji coba; tanpa SLO, pembuangan harus berhenti sesudah masa uji coba.',
                        default => 'Urus persetujuan teknis pemenuhan baku mutu air limbah; selama belum ada, air dari kolam ini tidak boleh dibuang.',
                    },
                ];
            }

            if (!$t->water_sump_id) {
                $p[] = [
                    'kode'  => 'airlimbah-kolam-'.$t->id,
                    'level' => PeringatanAir::SEDANG,
                    'judul' => "{$k} belum ditautkan ke kolamnya",
                    'ket'   => 'pH dan debit harian titik ini diambil dari catatan harian kolam penirisan yang airnya dibuang lewat titik ini.',
                    'saran' => 'Pilih kolam sumber pada titik penaatan, lalu catat pH dan debit keluarnya setiap hari.',
                ];
            }

            if ($t->baku->isEmpty()) {
                $p[] = [
                    'kode'  => 'airlimbah-baku-'.$t->id,
                    'level' => PeringatanAir::SEDANG,
                    'judul' => "{$k} belum punya baku mutu",
                    'ket'   => 'Tanpa baku mutu, pelampauan dan kewajiban uji bulanan titik ini tidak dapat dihitung.',
                    'saran' => 'Isi baku mutu dari persetujuan teknis, atau pakai Lampiran Kepmen LH 113/2003 sebagai titik awal.',
                ];
            }

            /* ---------- harian dan laboratorium sejak awal bulan lalu ---------- */

            $b = $bulanPer->get($t->id);
            if ($b && $b['harian']['tanpaPh'] > 0) {
                $n = $b['harian']['tanpaPh'];
                $p[] = [
                    'kode'  => 'airlimbah-ph-'.$t->id,
                    'level' => $n > 3 ? PeringatanAir::TINGGI : PeringatanAir::SEDANG,
                    'judul' => "{$n} hari pembuangan {$k} tanpa pH",
                    'ket'   => 'pH air limbah wajib diperiksa setiap hari ada pembuangan (Kepmen LH 113/2003 Pasal 10 ayat (2) huruf a).',
                    'saran' => 'Isi pH pada catatan harian kolam sumbernya; hari yang terlewat tidak dapat dipenuhi lagi.',
                ];
            }

            if ($b) {
                $terlewat = [];
                $segera = [];
                $tinjau = 0;
                foreach ($b['lab'] as $l) {
                    foreach ($l['cakupan']['slot'] as $s) {
                        if ($s['status'] === 'terlewat') $terlewat[] = $l['kode'].' '.$s['label'];
                        if ($s['status'] === 'berjalan' && LimbahB3::hari($s['akhir'])->diffInDays($hari, true) <= AirLimbah::HARI_SEGERA) {
                            $segera[] = $l['kode'];
                        }
                        if ($s['status'] === 'menunggu' && $s['akhir'] < $kini) $tinjau++;
                    }
                }
                if ($terlewat) {
                    $p[] = [
                        'kode'  => 'airlimbah-lab-'.$t->id,
                        'level' => PeringatanAir::TINGGI,
                        'judul' => "Uji bulanan {$k} terlewat",
                        'ket'   => implode(', ', $terlewat).'. Seluruh parameter wajib diuji laboratorium terakreditasi paling sedikit sebulan sekali (Pasal 10 ayat (2) huruf b).',
                        'saran' => 'Ambil contoh secepatnya dan catat sebabnya pada laporan triwulan.',
                    ];
                }
                if ($segera) {
                    $p[] = [
                        'kode'  => 'airlimbah-lab-segera-'.$t->id,
                        'level' => PeringatanAir::SEDANG,
                        'judul' => "Uji bulan ini {$k} belum diambil",
                        'ket'   => 'Belum ada contoh untuk '.implode(', ', array_unique($segera)).', sedangkan bulannya berakhir dalam '.AirLimbah::HARI_SEGERA.' hari.',
                        'saran' => 'Jadwalkan pengambilan contoh bersama laboratorium.',
                    ];
                }
                if ($tinjau > 0) {
                    $p[] = [
                        'kode'  => 'airlimbah-lab-tinjau-'.$t->id,
                        'level' => PeringatanAir::SEDANG,
                        'judul' => "{$tinjau} hasil uji {$k} menunggu tinjauan",
                        'ket'   => 'Bulan ujinya sudah berakhir, tetapi hasilnya belum disetujui sehingga belum terhitung.',
                        'saran' => 'Tinjau hasil uji pada halaman Pemantauan Mutu modul Lingkungan.',
                    ];
                }
            }

            /* ---------- pelampauan sejak awal triwulan lalu ---------- */

            $l = $lampauPer->get($t->id);
            if ($l) {
                $belum = array_values(array_filter($l['temuan'], fn (array $x) => $x['catatan'] === null));
                $tanpaSurat = array_values(array_filter($l['temuan'], fn (array $x) => $x['catatan'] !== null && !$x['catatan']['dilaporkan']));
                if ($belum) {
                    $contoh = array_map(fn (array $x) => $x['parameter'].' '.$x['tanggalLabel'], array_slice($belum, 0, 3));
                    $p[] = [
                        'kode'  => 'airlimbah-temuan-'.$t->id,
                        'level' => PeringatanAir::TINGGI,
                        'judul' => count($belum)." pelampauan {$k} belum dicatat",
                        'ket'   => implode(', ', $contoh).(count($belum) > 3 ? ', dan lainnya' : '').'. Baku mutu setiap saat tidak boleh dilampaui (Kepmen LH 113/2003 Pasal 3).',
                        'saran' => 'Catat penyebab, curah hujan, dan penanggulangannya pada halaman Pelampauan & Laporan, lalu laporkan ke instansi.',
                    ];
                }
                if ($tanpaSurat) {
                    $p[] = [
                        'kode'  => 'airlimbah-lapor-'.$t->id,
                        'level' => PeringatanAir::SEDANG,
                        'judul' => count($tanpaSurat)." pelampauan {$k} belum dilaporkan",
                        'ket'   => 'Pelampauan karena keadaan atau cuaca tertentu wajib dilaporkan beserta penanggulangannya (Pasal 3 ayat (2)).',
                        'saran' => 'Kirim laporannya kepada bupati/wali kota dengan tembusan gubernur dan menteri, lalu catat tanggal dan nomor suratnya.',
                    ];
                }
            }
        }

        /* ---------- laporan triwulan lalu ---------- */

        $wajib = $titik->contains(fn (AirPenaatan $t) => $t->mulai() <= $akhirTwLalu->toDateString());
        $ada = ($perusahaan === null ? AirLaporan::query() : AirLaporan::withoutGlobalScopes()->where('company_id', $perusahaan))
            ->where('tahun', $tahunLalu)->where('triwulan', $twLalu)->exists();
        if ($wajib && !$ada) {
            $lewat = (int) $akhirTwLalu->diffInDays($hari, true);
            $p[] = [
                'kode'  => 'airlimbah-laporan',
                'level' => $lewat > AirLimbah::HARI_LAPOR ? PeringatanAir::TINGGI : PeringatanAir::SEDANG,
                'judul' => 'Laporan '.AirLimbah::namaTriwulan($tahunLalu, $twLalu).' belum tercatat',
                'ket'   => "Triwulan itu berakhir {$lewat} hari lalu. Laporan penaatan air limbah wajib disampaikan paling sedikit tiga bulan sekali (Pasal 10 ayat (2) huruf c).",
                'saran' => 'Cetak laporan triwulan, kirim ke instansi, lalu catat tanggal kirim dan nomor tanda terimanya.',
            ];
        }

        return $p;
    }
}
