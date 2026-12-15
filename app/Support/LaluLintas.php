<?php

namespace App\Support;

use App\Models\Miners\Pelanggaran;

/**
 * Lalu lintas tambang (Update 78): survei kecepatan dan pelanggaran.
 *
 * Kecepatan dinilai dari V85, kecepatan yang tidak dilampaui 85% unit.
 * Rata-rata menyembunyikan sebagian kecil pengemudi yang jauh lebih
 * cepat; V85 di atas batas berarti sebagian besar pengemudi tidak
 * mengikuti batas itu, sehingga yang perlu diperbaiki adalah pengawasan
 * atau batasnya, bukan satu-dua orang.
 *
 * Toleransi, jenjang tingkat, dan tangga tindakan di bawah adalah
 * kebijakan bawaan aplikasi, bukan angka peraturan. Sesuaikan dengan
 * peraturan lalu lintas tambang dan peraturan perusahaan.
 */
final class LaluLintas
{
    /** Toleransi alat ukur: pembacaan sampai batas + toleransi bukan pelanggaran. */
    public const TOLERANSI_KMH = 5;

    /** Lebihan di atas batas: sampai 10 km/jam ringan, sampai 20 sedang, di atasnya berat. */
    public const LEBIH_RINGAN = 10;
    public const LEBIH_SEDANG = 20;

    /** Jendela pelanggaran berulang dan ambang pelanggar berulang. */
    public const JENDELA_HARI = 90;
    public const BERULANG = 3;

    /** Survei kecepatan dianggap usang sesudah sekian hari. */
    public const SURVEI_MAKS_HARI = 30;

    /** Survei dengan pembacaan di atas batas sebanyak ini (persen) masuk peringatan. */
    public const PERSEN_LEBIH_WASPADA = 15;

    public const ALAT = [
        'speed-gun' => 'Speed gun (radar atau laser)',
        'fms'       => 'GPS / FMS',
        'stopwatch' => 'Stopwatch jarak dan waktu',
    ];

    public const MUATAN = ['isi' => 'Bermuatan', 'kosong' => 'Kosong'];

    /** Jenis pelanggaran: [label, tingkat paling ringan]. Kecepatan dinilai dari lebihannya. */
    public const JENIS = [
        'kecepatan'    => ['Melebihi batas kecepatan', 'ringan'],
        'jarak-iring'  => ['Jarak iring terlalu dekat', 'sedang'],
        'mendahului'   => ['Mendahului di tempat terlarang', 'berat'],
        'simpang'      => ['Tidak berhenti atau tidak memberi jalan di simpang', 'sedang'],
        'jalur'        => ['Melawan arah atau keluar jalur', 'berat'],
        'jalan-tutup'  => ['Melintasi jalan yang ditutup', 'berat'],
        'ponsel'       => ['Memakai ponsel saat mengemudi', 'sedang'],
        'sabuk'        => ['Tidak memakai sabuk keselamatan', 'sedang'],
        'tanpa-simper' => ['Mengoperasikan unit tanpa SIMPER yang berlaku', 'berat'],
        'parkir'       => ['Parkir atau berhenti di tempat tidak aman', 'ringan'],
        'rambu'        => ['Mengabaikan rambu atau instruksi radio', 'ringan'],
        'lainnya'      => ['Lainnya', 'ringan'],
    ];

    public const TINGKAT = ['ringan' => 'Ringan', 'sedang' => 'Sedang', 'berat' => 'Berat'];

    public const SUMBER = [
        'survei'   => 'Survei kecepatan',
        'pengawas' => 'Temuan pengawas',
        'fms'      => 'GPS / FMS',
        'kamera'   => 'Kamera',
        'laporan'  => 'Laporan rekan kerja',
    ];

    /**
     * Tangga tindakan bawaan, dengan kunci yang sama dengan sanksi Riwayat
     * Karyawan (Miners) supaya dapat diajukan apa adanya.
     */
    public const TANGGA = ['teguran', 'sp1', 'sp2', 'sp3'];

    /** Tindakan yang dapat dipilih, dari Pelanggaran::SANKSI. */
    public const TINDAKAN = ['teguran', 'sp1', 'sp2', 'sp3', 'cabut_simper', 'skorsing'];

    /** Anak tangga awal menurut tingkat. */
    private const DASAR = ['ringan' => 0, 'sedang' => 1, 'berat' => 2];

    public static function kunci(?string $nama): string
    {
        return Kelelahan::kunci($nama);
    }

    /**
     * Tingkat pelanggaran kecepatan; null bila masih dalam toleransi alat.
     */
    public static function tingkatKecepatan(float $kecepatan, int $batas): ?string
    {
        $lebih = round($kecepatan - $batas, 1);
        if ($lebih <= self::TOLERANSI_KMH) return null;

        return $lebih <= self::LEBIH_RINGAN ? 'ringan' : ($lebih <= self::LEBIH_SEDANG ? 'sedang' : 'berat');
    }

    public static function urutanTingkat(string $tingkat): int
    {
        return self::DASAR[$tingkat] ?? 0;
    }

    /**
     * Saran tindakan: naik satu anak tangga untuk tiap pelanggaran orang
     * yang sama dalam jendela berulang, paling tinggi SP 3.
     */
    public static function saran(string $tingkat, int $sebelumnya): string
    {
        return self::TANGGA[min(count(self::TANGGA) - 1, (self::DASAR[$tingkat] ?? 0) + max(0, $sebelumnya))];
    }

    /** Berat tindakan untuk membandingkan pilihan dengan saran. */
    public static function berat(string $tindakan): int
    {
        return Pelanggaran::BERAT_SANKSI[$tindakan] ?? 0;
    }

    public static function labelTindakan(string $tindakan): string
    {
        return Pelanggaran::SANKSI[$tindakan] ?? $tindakan;
    }

    /**
     * Persentil ke-85 dengan interpolasi linear di antara dua pembacaan.
     *
     * @param  list<float|int>  $nilai
     */
    public static function v85(array $nilai): ?float
    {
        if ($nilai === []) return null;
        sort($nilai);
        $posisi = 0.85 * (count($nilai) - 1);
        $bawah = (int) floor($posisi);
        $atas = (int) ceil($posisi);

        return round($nilai[$bawah] + ($nilai[$atas] - $nilai[$bawah]) * ($posisi - $bawah), 1);
    }

    /**
     * Ringkasan satu survei.
     *
     * @param  list<float|int>  $nilai
     * @return array{jumlah:int,rata:?float,v85:?float,maks:?float,lebih:int,persenLebih:?int}
     */
    public static function statistik(array $nilai, int $batas): array
    {
        $n = count($nilai);
        $lebih = count(array_filter($nilai, fn ($v) => self::tingkatKecepatan((float) $v, $batas) !== null));

        return [
            'jumlah' => $n,
            'rata' => $n ? round(array_sum($nilai) / $n, 1) : null,
            'v85' => self::v85($nilai),
            'maks' => $n ? round((float) max($nilai), 1) : null,
            'lebih' => $lebih,
            'persenLebih' => $n ? (int) round($lebih / $n * 100) : null,
        ];
    }
}
