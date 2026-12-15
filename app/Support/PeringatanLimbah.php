<?php

namespace App\Support;

use App\Models\LimbahInspeksi;
use App\Models\LimbahJenis;
use App\Models\LimbahKeluar;
use App\Models\LimbahLaporan;
use App\Models\LimbahMasuk;
use App\Models\LimbahPihak;
use App\Models\LimbahTps;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Peringatan limbah B3 (Update 82) untuk dasbor limbah dan dasbor
 * lingkungan. Bentuknya sama dengan peringatan modul lain:
 * {kode, level, judul, ket, saran}.
 *
 * Yang diperiksa: limbah yang melewati atau mendekati batas simpan, isi
 * TPS terhadap kapasitasnya, kemasan tanpa label, penyerahan tanpa
 * nomor manifes, izin pihak penerima, TPS tanpa persetujuan atau tanpa
 * inspeksi, laporan neraca semester, dan jenis yang lajunya naik
 * melewati 50 kg per hari.
 */
final class PeringatanLimbah
{
    public const TINGGI = 'tinggi';
    public const SEDANG = 'sedang';

    /**
     * @param  Collection<int,LimbahMasuk>|null  $bersisa  hasil LimbahB3::bersisa() dengan relasi jenis dan tps
     * @return list<array{kode:string, level:string, judul:string, ket:string, saran:string}>
     */
    public static function susun(?Carbon $pada = null, ?Collection $bersisa = null): array
    {
        $hari = LimbahB3::hari($pada ? Waktu::lokal($pada) : Waktu::kini());
        $bersisa ??= LimbahB3::bersisa()->with(['jenis', 'tps'])->get();
        $p = [];

        // Limbah yang sudah melewati batas simpannya dan masih di TPS.
        $lewat = $bersisa->filter(fn (LimbahMasuk $m) => $m->batas_simpan !== null && Waktu::sisaHari($m->batas_simpan, $hari) < 0);
        if ($lewat->isNotEmpty()) {
            $p[] = [
                'kode'  => 'limbah-lewat',
                'level' => self::TINGGI,
                'judul' => $lewat->count().' kelompok limbah B3 melewati batas simpan',
                'ket'   => self::rincian($lewat, $hari).'.',
                'saran' => 'Serahkan kepada pengangkut dan penerima berizin secepatnya, lalu catat penyerahannya di logbook keluar. Batas simpan dihitung sejak limbah dihasilkan (Permen LHK 6/2021 Pasal 79 ayat (1)).',
            ];
        }

        // Batas simpan yang tinggal beberapa hari.
        $segera = $bersisa->filter(function (LimbahMasuk $m) use ($hari) {
            $s = Waktu::sisaHari($m->batas_simpan, $hari);

            return $s !== null && $s >= 0 && $s <= LimbahB3::HARI_SEGERA;
        });
        if ($segera->isNotEmpty()) {
            $p[] = [
                'kode'  => 'limbah-segera',
                'level' => self::SEDANG,
                'judul' => $segera->count().' kelompok limbah B3 mencapai batas simpan dalam '.LimbahB3::HARI_SEGERA.' hari',
                'ket'   => self::rincian($segera, $hari).'.',
                'saran' => 'Jadwalkan pengangkutan sebelum batasnya. Penyerahan mengeluarkan kelompok yang tertua lebih dulu.',
            ];
        }

        // Isi TPS terhadap kapasitasnya.
        $isi = LimbahB3::isiTps($bersisa, $hari);
        $semuaTps = LimbahTps::query()->where('aktif', true)->orderBy('kode')->get();
        foreach ($semuaTps as $t) {
            $persen = LimbahB3::persenIsi($isi[$t->id]['kg'] ?? 0.0, $t->kapasitas_kg);
            if ($persen === null || $persen < LimbahB3::TPS_INGAT) continue;
            $p[] = [
                'kode'  => 'limbah-tps-'.$t->id,
                'level' => $persen >= LimbahB3::TPS_GAWAT ? self::TINGGI : self::SEDANG,
                'judul' => "TPS {$t->kode} terisi ".LimbahB3::angka($persen, 1).'% dari kapasitasnya',
                'ket'   => LimbahB3::angka($isi[$t->id]['kg']).' kg dari kapasitas '.LimbahB3::angka((float) $t->kapasitas_kg).' kg, '.$isi[$t->id]['kelompok'].' kelompok.',
                'saran' => 'Jadwalkan penyerahan sebelum TPS penuh; jangan menumpuk melebihi batas tumpukan atau menyimpan limbah di luar TPS.',
            ];
        }

        // TPS tanpa nomor persetujuan atau rincian teknis.
        $tanpaPersetujuan = $semuaTps->filter(fn (LimbahTps $t) => blank($t->nomor_persetujuan));
        if ($tanpaPersetujuan->isNotEmpty()) {
            $p[] = [
                'kode'  => 'limbah-tps-persetujuan',
                'level' => self::SEDANG,
                'judul' => $tanpaPersetujuan->count().' TPS limbah B3 belum dicatat nomor persetujuannya',
                'ket'   => $tanpaPersetujuan->pluck('kode')->implode(', ').'.',
                'saran' => 'Isi nomor dan tanggal persetujuan atau rincian teknis penyimpanan limbah B3 (bagian dari Persetujuan Lingkungan) di halaman Data Limbah B3.',
            ];
        }

        // Kemasan tanpa label.
        $tanpaLabel = $bersisa->filter(fn (LimbahMasuk $m) => !$m->berlabel);
        if ($tanpaLabel->isNotEmpty()) {
            $p[] = [
                'kode'  => 'limbah-label',
                'level' => self::SEDANG,
                'judul' => $tanpaLabel->count().' kelompok limbah di TPS belum berlabel',
                'ket'   => $tanpaLabel->take(5)->map(fn (LimbahMasuk $m) => $m->nomor.' '.($m->jenis?->kode ?? ''))->implode(', ').($tanpaLabel->count() > 5 ? ', dan lainnya.' : '.'),
                'saran' => 'Pasang label dan simbol pada kemasannya: nama limbah, identitas penghasil, tanggal dihasilkan, dan tanggal pengemasan. Tandai berlabel lewat logbook.',
            ];
        }

        // Penyerahan tanpa nomor manifes.
        $tanpaManifes = LimbahKeluar::query()
            ->where(fn ($q) => $q->whereNull('nomor_manifes')->orWhere('nomor_manifes', ''))
            ->where('tanggal', '<', $hari->copy()->subDays(LimbahB3::HARI_MANIFES)->toDateString())
            ->orderBy('tanggal')->get(['nomor', 'tanggal']);
        if ($tanpaManifes->isNotEmpty()) {
            $p[] = [
                'kode'  => 'limbah-manifes',
                'level' => self::SEDANG,
                'judul' => $tanpaManifes->count().' penyerahan limbah B3 belum bernomor manifes',
                'ket'   => $tanpaManifes->take(5)->pluck('nomor')->implode(', ').($tanpaManifes->count() > 5 ? ', dan lainnya.' : '.').' Lebih dari '.LimbahB3::HARI_MANIFES.' hari sejak diserahkan.',
                'saran' => 'Minta nomor manifes elektronik dari pengangkutnya dan lengkapi di logbook keluar. Manifes adalah bukti limbahnya sampai kepada penerima berizin.',
            ];
        }

        // Izin pihak penerima.
        $pihak = LimbahPihak::query()->where('aktif', true)->whereNotNull('izin_berlaku_sampai')->orderBy('izin_berlaku_sampai')->get();
        $habis = $pihak->filter(fn (LimbahPihak $x) => Waktu::sisaHari($x->izin_berlaku_sampai, $hari) < 0);
        $hampir = $pihak->filter(function (LimbahPihak $x) use ($hari) {
            $s = Waktu::sisaHari($x->izin_berlaku_sampai, $hari);

            return $s >= 0 && $s <= LimbahB3::HARI_IZIN;
        });
        if ($habis->isNotEmpty()) {
            $p[] = [
                'kode'  => 'limbah-izin',
                'level' => self::TINGGI,
                'judul' => 'Izin '.$habis->count().' pihak penerima limbah B3 sudah habis',
                'ket'   => $habis->map(fn (LimbahPihak $x) => $x->nama.' ('.(LimbahB3::PERAN[$x->peran] ?? $x->peran).', habis '.$x->izin_berlaku_sampai->format('d-m-Y').')')->implode('; ').'.',
                'saran' => 'Jangan menyerahkan limbah kepada pihak ini sampai izin barunya diterima; aplikasi menolak penyerahan kepada pihak yang izinnya tidak berlaku.',
            ];
        }
        if ($hampir->isNotEmpty()) {
            $p[] = [
                'kode'  => 'limbah-izin-segera',
                'level' => self::SEDANG,
                'judul' => 'Izin '.$hampir->count().' pihak penerima limbah B3 habis dalam '.LimbahB3::HARI_IZIN.' hari',
                'ket'   => $hampir->map(fn (LimbahPihak $x) => $x->nama.' ('.$x->izin_berlaku_sampai->format('d-m-Y').')')->implode('; ').'.',
                'saran' => 'Minta salinan izin perpanjangannya, lalu perbarui tanggal berlakunya di halaman Data Limbah B3.',
            ];
        }

        // TPS berisi yang lama tidak diinspeksi.
        $terakhir = LimbahInspeksi::query()->selectRaw('tps_id, max(waktu) as terakhir')->groupBy('tps_id')->pluck('terakhir', 'tps_id');
        $batasInspeksi = $hari->copy()->subDays(LimbahB3::HARI_INSPEKSI)->format('Y-m-d H:i:s');
        $belumDiperiksa = $semuaTps->filter(fn (LimbahTps $t) => ($isi[$t->id]['kelompok'] ?? 0) > 0
            && (($terakhir[$t->id] ?? null) === null || (string) $terakhir[$t->id] < $batasInspeksi));
        if ($belumDiperiksa->isNotEmpty()) {
            $p[] = [
                'kode'  => 'limbah-inspeksi',
                'level' => self::SEDANG,
                'judul' => $belumDiperiksa->count().' TPS berisi limbah belum diinspeksi '.LimbahB3::HARI_INSPEKSI.' hari terakhir',
                'ket'   => $belumDiperiksa->pluck('kode')->implode(', ').'.',
                'saran' => 'Lakukan inspeksi TPS di halaman TPS & Inspeksi: kemasan, label, bak ceceran, peralatan darurat, dan batas simpan.',
            ];
        }

        // Laporan neraca semester yang sudah lewat.
        [$tahun, $semester] = LimbahB3::semesterLalu($hari);
        [, $akhir] = LimbahB3::semester($tahun, $semester);
        $adaKegiatan = LimbahMasuk::query()->where('tanggal_masuk', '<', $akhir->copy()->addDay()->toDateString())->exists();
        if ($adaKegiatan && !LimbahLaporan::query()->where('tahun', $tahun)->where('semester', $semester)->exists()) {
            $sejak = (int) $akhir->diffInDays($hari);
            $p[] = [
                'kode'  => 'limbah-laporan',
                'level' => $sejak > LimbahB3::HARI_LAPOR ? self::TINGGI : self::SEDANG,
                'judul' => 'Laporan neraca limbah B3 '.LimbahB3::namaSemester($tahun, $semester).' belum dicatat',
                'ket'   => "Semesternya berakhir {$sejak} hari lalu.",
                'saran' => 'Susun neracanya di halaman Neraca & Laporan, sampaikan lewat pelaporan elektronik KLHK, lalu catat tanggal dan nomor tanda terimanya. Laporan paling sedikit 1 kali dalam 6 bulan (Permen LHK 6/2021 Pasal 80).',
            ];
        }

        // Jenis yang lajunya kini 50 kg per hari atau lebih, tetapi kelompoknya masih memakai masa simpan panjang.
        $perJenis = $bersisa->filter(fn (LimbahMasuk $m) => (int) $m->masa_simpan_hari > 90)->groupBy('jenis_id');
        foreach ($perJenis as $jenisId => $kel) {
            /** @var LimbahJenis|null $j */
            $j = $kel->first()->jenis;
            if (!$j || ((int) $j->kategori === 2 && $j->sumber === 'spesifik_khusus')) continue;
            $laju = LimbahB3::laju($j, $hari);
            if ($laju < LimbahB3::BATAS_LAJU_KG) continue;
            $p[] = [
                'kode'  => 'limbah-laju-'.$jenisId,
                'level' => self::SEDANG,
                'judul' => "Laju {$j->label()} kini ".LimbahB3::angka($laju).' kg per hari',
                'ket'   => $kel->count().' kelompok di TPS masih memakai masa simpan '.$kel->max('masa_simpan_hari').' hari yang dihitung dengan laju lebih kecil.',
                'saran' => 'Limbah yang dihasilkan 50 kg per hari atau lebih disimpan paling lama 90 hari. Batas simpan kelompok lama tidak diubah otomatis; jadwalkan penyerahannya lebih awal.',
            ];
        }

        return $p;
    }

    /** "B105d 1.200 liter di TPS-01 (lewat 3 hari)", lima pertama. */
    private static function rincian(Collection $kelompok, Carbon $hari): string
    {
        $teks = $kelompok->take(5)->map(function (LimbahMasuk $m) use ($hari) {
            $s = Waktu::sisaHari($m->batas_simpan, $hari);
            $kapan = $s < 0 ? 'lewat '.abs($s).' hari' : ($s === 0 ? 'batasnya hari ini' : "{$s} hari lagi");

            return trim(($m->jenis?->kode ?? '').' '.LimbahB3::angka($m->sisa()).' '.($m->jenis?->satuan ?? '')).' di '.($m->tps?->kode ?? 'TPS').' ('.$kapan.')';
        })->implode('; ');

        return $teks.($kelompok->count() > 5 ? '; dan lainnya' : '');
    }
}
