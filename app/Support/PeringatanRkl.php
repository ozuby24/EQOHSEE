<?php

namespace App\Support;

use App\Models\LingkunganDokumen;
use App\Models\LingkunganJadwal;
use App\Models\LingkunganKomitmen;
use App\Models\LingkunganLaporan;
use App\Models\LingkunganRealisasi;
use Illuminate\Support\Carbon;

/**
 * Peringatan pelaksanaan RKL-RPL (Update 83).
 *
 * Yang diperingatkan adalah hal yang masih dapat diperbaiki sebelum
 * laporan semesternya dikirim: slot pengambilan contoh yang terlewat atau
 * hampir berakhir, hasil uji yang belum ditinjau sehingga belum terhitung,
 * baris RPL tanpa jadwal, laporan semester lalu yang belum tercatat, dan
 * komitmen yang tidak terlaksana penuh. Pelampauan baku mutu sudah
 * diperingatkan modul lingkungan (PeringatanLingkungan).
 */
final class PeringatanRkl
{
    public const TINGGI = 'tinggi';
    public const SEDANG = 'sedang';

    /** @return list<array{kode:string,level:string,judul:string,ket:string,saran:string}> */
    public static function susun(?Carbon $kini = null): array
    {
        $hari = LimbahB3::hari($kini ?? Waktu::kini());
        $hariTeks = $hari->toDateString();
        $p = [];

        $dokumen = LingkunganDokumen::query()->where('aktif', true)->orderBy('id')->get();
        if ($dokumen->isEmpty()) {
            $p[] = [
                'kode'  => 'rkl-dokumen',
                'level' => self::SEDANG,
                'judul' => 'Belum ada dokumen persetujuan lingkungan terdaftar',
                'ket'   => 'Matriks RKL-RPL, jadwal pemantauannya, dan laporan semesternya menginduk pada dokumen lingkungan yang disetujui.',
                'saran' => 'Daftarkan AMDAL atau UKL-UPL beserta nomor keputusan persetujuannya, lalu isi matriks RKL-RPL-nya.',
            ];
        }

        [$tahunKini, $semKini] = LimbahB3::semesterDari($hari);
        [$tahunLalu, $semLalu] = LimbahB3::semesterLalu($hari);
        [$awalLalu, $akhirLalu] = LimbahB3::semester($tahunLalu, $semLalu);
        [$awalKini, $akhirKini] = LimbahB3::semester($tahunKini, $semKini);

        /* ── jadwal: sejak awal semester lalu sampai akhir semester berjalan ──
           Semester lalu hanya ikut diperiksa selama laporannya belum
           tercatat: sesudah laporan dikirim, slot yang terlewat di sana
           tidak dapat diperbaiki lagi dan sudah tertulis di laporannya. */
        $jadwal = LingkunganJadwal::query()->with(['titik', 'parameter', 'komitmen'])
            ->where('aktif', true)->whereHas('titik', fn ($q) => $q->where('aktif', true))->get();
        $sudahLapor = LingkunganLaporan::query()->where('tahun', $tahunLalu)->where('semester', $semLalu)
            ->pluck('dokumen_id')->map(fn ($v) => (int) $v)->all();

        if ($jadwal->isNotEmpty()) {
            $sampel = RklRpl::sampel($jadwal, sprintf('%04d-01-01', $awalLalu->year), $akhirKini->toDateString());
            $segera = $hari->copy()->addDays(RklRpl::HARI_SEGERA)->toDateString();
            $terlewat = [];
            $dekat = [];
            $tunggu = 0;

            foreach ($jadwal as $j) {
                $dok = $j->komitmen?->dokumen_id ?? $j->titik?->dokumen_id;
                $mulai = $dok !== null && in_array((int) $dok, $sudahLapor, true) ? $awalKini : $awalLalu;
                $c = RklRpl::cakupan($j, $mulai->toDateString(), $akhirKini->toDateString(), $hariTeks,
                    $sampel->get($j->titik_id.'|'.$j->parameter_id, collect()));
                $par = $j->parameter?->kode ?? 'parameter';

                foreach ($c['slot'] as $s) {
                    if ($s['status'] === 'terlewat') $terlewat[$j->titik_id][] = $par.' ('.$s['label'].')';
                    if ($s['status'] === 'berjalan' && $s['akhir'] <= $segera) $dekat[$j->titik_id][] = [$par, $s['akhir']];
                    if ($s['status'] === 'menunggu' && $s['akhir'] < $hariTeks) $tunggu++;
                }
            }

            foreach ($terlewat as $titikId => $daftar) {
                $t = $jadwal->firstWhere('titik_id', $titikId)?->titik;
                $p[] = [
                    'kode'  => 'rkl-terlewat-'.$titikId,
                    'level' => self::TINGGI,
                    'judul' => ($t?->kode ?? 'Titik').': '.count($daftar).' pengambilan contoh terlewat',
                    'ket'   => 'Slot tanpa hasil uji: '.implode(', ', array_slice($daftar, 0, 6)).(count($daftar) > 6 ? ', dan lainnya' : '').'.',
                    'saran' => 'Slot yang terlewat tetap tercatat tidak terpenuhi pada laporan semesternya. Ambil contoh pada slot berjalan dan tulis kendalanya pada realisasi baris RPL-nya.',
                ];
            }

            foreach ($dekat as $titikId => $daftar) {
                $t = $jadwal->firstWhere('titik_id', $titikId)?->titik;
                $akhir = min(array_column($daftar, 1));
                $p[] = [
                    'kode'  => 'rkl-segera-'.$titikId,
                    'level' => self::SEDANG,
                    'judul' => ($t?->kode ?? 'Titik').': '.count($daftar).' parameter belum diambil contohnya',
                    'ket'   => implode(', ', array_column($daftar, 0)).'. Slotnya berakhir '.LimbahB3::hari($akhir)->format('d-m-Y').'.',
                    'saran' => 'Jadwalkan pengambilan contoh sebelum slotnya berakhir.',
                ];
            }

            if ($tunggu > 0) {
                $p[] = [
                    'kode'  => 'rkl-tinjau',
                    'level' => self::SEDANG,
                    'judul' => $tunggu.' slot pemantauan menunggu hasil uji disetujui',
                    'ket'   => 'Hasil ujinya sudah dicatat tetapi belum disetujui, sehingga belum dihitung dalam cakupan pemantauan.',
                    'saran' => 'Ajukan hasil ujinya, lalu minta KTT atau administrator meninjaunya di halaman Pemantauan Mutu.',
                ];
            }
        }

        if ($dokumen->isEmpty()) return $p;

        /* ── baris RPL yang tidak ditautkan ke jadwal mana pun ── */
        $tanpaJadwal = LingkunganKomitmen::query()
            ->where('aktif', true)->where('jenis', 'rpl')->whereIn('dokumen_id', $dokumen->pluck('id'))
            ->whereDoesntHave('jadwal', fn ($q) => $q->where('aktif', true))
            ->orderBy('kode')->pluck('kode');
        if ($tanpaJadwal->isNotEmpty()) {
            $p[] = [
                'kode'  => 'rkl-rpl-jadwal',
                'level' => self::SEDANG,
                'judul' => $tanpaJadwal->count().' baris RPL belum berjadwal',
                'ket'   => 'Baris '.$tanpaJadwal->take(8)->implode(', ').' belum ditautkan ke jadwal pengambilan contoh, sehingga cakupannya tidak dapat diperiksa.',
                'saran' => 'Tautkan jadwal titik dan parameternya di halaman Titik & Jadwal Pantau.',
            ];
        }

        /* ── laporan semester lalu ── */
        $lewat = (int) round(abs($akhirLalu->diffInDays($hari)));
        foreach ($dokumen as $d) {
            // Dokumen yang baru disetujui sesudah semester itu belum wajib melaporkannya.
            if ($d->tanggal_persetujuan && $d->tanggal_persetujuan->toDateString() > $akhirLalu->toDateString()) continue;

            $aktif = LingkunganKomitmen::query()->where('dokumen_id', $d->id)->where('aktif', true)->orderBy('kode')->pluck('kode', 'id');
            if ($aktif->isEmpty()) continue;
            if (LingkunganLaporan::query()->where('dokumen_id', $d->id)->where('tahun', $tahunLalu)->where('semester', $semLalu)->exists()) continue;

            $terisi = LingkunganRealisasi::query()->whereIn('komitmen_id', $aktif->keys())
                ->where('tahun', $tahunLalu)->where('semester', $semLalu)->pluck('komitmen_id')->all();
            $kosong = $aktif->except($terisi);

            $p[] = [
                'kode'  => 'rkl-laporan-'.$d->id,
                'level' => $lewat > RklRpl::HARI_LAPOR ? self::TINGGI : self::SEDANG,
                'judul' => 'Laporan pelaksanaan '.LimbahB3::namaSemester($tahunLalu, $semLalu).' belum tercatat',
                'ket'   => $d->label().'. '.($kosong->isEmpty()
                        ? 'Seluruh realisasinya sudah diisi.'
                        : 'Realisasi belum diisi untuk '.$kosong->count().' baris: '.$kosong->take(6)->implode(', ').'.')
                    .' Semesternya berakhir '.$lewat.' hari lalu.',
                'saran' => 'Lengkapi realisasinya, kirim laporan lewat sistem pelaporan instansi lingkungan, lalu catat tanggal dan nomor tanda terimanya.',
            ];
        }

        /* ── komitmen yang tidak terlaksana penuh, semester lalu dan berjalan ── */
        $kurang = LingkunganRealisasi::query()->with('komitmen')
            ->whereIn('status', ['tidak', 'sebagian'])
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('tahun', $tahunLalu)->where('semester', $semLalu))
                ->orWhere(fn ($w) => $w->where('tahun', $tahunKini)->where('semester', $semKini)))
            ->whereHas('komitmen', fn ($q) => $q->where('aktif', true)->whereIn('dokumen_id', $dokumen->pluck('id')))
            ->orderBy('tahun')->orderBy('semester')
            ->get();

        foreach ($kurang->groupBy(fn (LingkunganRealisasi $r) => $r->komitmen?->dokumen_id) as $dokId => $g) {
            $p[] = [
                'kode'  => 'rkl-kurang-'.$dokId,
                'level' => $g->contains('status', 'tidak') ? self::TINGGI : self::SEDANG,
                'judul' => $g->count().' komitmen RKL-RPL tidak terlaksana penuh',
                'ket'   => $g->take(6)->map(fn (LingkunganRealisasi $r) => ($r->komitmen?->kode ?? '?').' ('
                        .mb_strtolower(RklRpl::STATUS[$r->status] ?? $r->status).', semester '.($r->semester === 1 ? 'I' : 'II').' '.$r->tahun.')')
                    ->implode(', ').'.',
                'saran' => 'Susun rencana perbaikan untuk tiap baris dan jadikan tindak lanjut; komitmen yang sama pada semester berikutnya menjadi bahan pengawasan.',
            ];
        }

        return $p;
    }
}
