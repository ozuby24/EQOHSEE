<?php

namespace App\Support\Statistik;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Rumus dan tabel acuan regulasi OHSEC Statistik — fungsi murni, tanpa
 * basis data, sehingga setiap angka dapat diuji terhadap contoh resmi.
 *
 * Acuan: Kepmen ESDM 1827 K/30/MEM/2018 Lampiran III (lima kriteria,
 * keparahan, pembebanan hari), Kepdirjen Minerba 185.K/37.04/DJB/2019
 * (FR, SR, enam indikator kesehatan, spell), Permen ESDM 10/2023 (laporan
 * berkala), dan FSD MineSafe360 (manpower, SLA, rapor IUJP).
 */
final class Regulasi
{
    /** Konstanta pengali FR/SR dan indikator kesehatan. */
    public const JUTA = 1_000_000;

    /** Pembebanan hari hilang untuk kematian dan cacat total tetap. */
    public const BEBAN_MATI = 6000;

    /** Hari hilang yang menjadikan cidera Berat (≥ 3 minggu, termasuk Minggu dan libur). */
    public const HARI_BERAT = 21;

    public const MATI = 'mati';
    public const BERAT = 'berat';
    public const RINGAN = 'ringan';
    /** ≤ 1 hari: First Aid / Medical Treatment — bukan kecelakaan tambang ber-cidera. */
    public const NON_KT = 'non_kt';

    public const LABEL_KEPARAHAN = [self::MATI => 'Mati', self::BERAT => 'Berat', self::RINGAN => 'Ringan', self::NON_KT => 'FA / MTI'];

    /** Empat kondisi medis yang menjadikan cidera Berat tanpa memandang lamanya. */
    public const KONDISI_BERAT = [
        'patah_tulang_kritis' => 'Keretakan tengkorak, tulang punggung, pinggul, lengan, atau tungkai',
        'pendarahan_dalam'    => 'Pendarahan di dalam / pingsan karena kekurangan oksigen',
        'luka_berat'          => 'Luka berat / terbuka yang dapat mengakibatkan ketidakmampuan tetap',
        'sendi_lepas'         => 'Persendian lepas yang sebelumnya tidak pernah terjadi',
    ];

    /**
     * Pembebanan hari hilang cacat tetap (Lampiran III Kepmen 1827K).
     *
     * @var array<string, array{0: string, 1: int}> kode => [uraian, hari]
     */
    public const CACAT = [
        'total'               => ['Cacat total tetap', 6000],
        'mata_1'              => ['Kehilangan penglihatan satu mata', 1800],
        'mata_2'              => ['Kehilangan penglihatan kedua mata', 6000],
        'telinga_1'           => ['Kehilangan pendengaran satu telinga', 600],
        'telinga_2'           => ['Kehilangan pendengaran kedua telinga', 3000],
        'lengan_atas_siku'    => ['Amputasi lengan di atas siku', 4500],
        'lengan_bawah_siku'   => ['Amputasi lengan di bawah siku', 3600],
        'tangan'              => ['Amputasi tangan', 3000],
        'tungkai_atas_lutut'  => ['Amputasi tungkai di atas lutut', 4500],
        'tungkai_bawah_lutut' => ['Amputasi tungkai di bawah lutut', 3000],
        'telapak_kaki'        => ['Amputasi telapak kaki', 2400],
        'ibu_jari_pangkal'    => ['Ibu jari — ruas pangkal', 600],
        'ibu_jari_ujung'      => ['Ibu jari — ruas ujung', 300],
        'telunjuk_pangkal'    => ['Telunjuk — ruas pangkal', 400],
        'telunjuk_tengah'     => ['Telunjuk — ruas tengah', 200],
        'telunjuk_ujung'      => ['Telunjuk — ruas ujung', 100],
        'tengah_pangkal'      => ['Jari tengah — ruas pangkal', 300],
        'tengah_tengah'       => ['Jari tengah — ruas tengah', 150],
        'tengah_ujung'        => ['Jari tengah — ruas ujung', 75],
        'manis_pangkal'       => ['Jari manis — ruas pangkal', 240],
        'manis_tengah'        => ['Jari manis — ruas tengah', 120],
        'manis_ujung'         => ['Jari manis — ruas ujung', 60],
        'kelingking_pangkal'  => ['Kelingking — ruas pangkal', 200],
        'kelingking_tengah'   => ['Kelingking — ruas tengah', 100],
        'kelingking_ujung'    => ['Kelingking — ruas ujung', 50],
    ];

    /** Bobot rapor IUJP (FSD §4 B). */
    public const BOBOT_IUJP = ['manpower' => 0.25, 'capa' => 0.30, 'mcu' => 0.25, 'program' => 0.20];

    /** CAPA kritis yang lewat tenggat lebih dari ini menjadikan rapor IUJP merah. */
    public const CAPA_KRITIS_HARI = 7;

    /** Ambang hari menjelang habis masa berlaku (MCU, KIMPER, POP/POM/POU). */
    public const AMBANG_MASA = [60, 30, 14];

    /* ═══════════ jam kerja ═══════════ */

    /**
     * Jam kerja satu baris manpower: hadir × durasi shift + lembur − izin
     * (FSD §2.1). Tidak pernah negatif.
     *
     * @return array{reguler: float, total: float}
     */
    public static function jamKerja(int $hadir, float $durasi, float $lembur = 0, float $izin = 0): array
    {
        $reguler = round(max(0, $hadir) * max(0, $durasi), 2);

        return ['reguler' => $reguler, 'total' => round(max(0, $reguler + max(0, $lembur) - max(0, $izin)), 2)];
    }

    /** Rata-rata jam per orang per shift — pagar kelelahan (tolak > batas tanpa alasan darurat). */
    public static function jamPerOrang(int $hadir, float $total): float
    {
        return $hadir > 0 ? round($total / $hadir, 2) : 0.0;
    }

    /* ═══════════ kecelakaan tambang ═══════════ */

    /** Lima kriteria kumulatif: C1 ∧ C2 ∧ C3 ∧ C4 ∧ C5. */
    public static function kecelakaanTambang(bool $c1, bool $c2, bool $c3, bool $c4, bool $c5): bool
    {
        return $c1 && $c2 && $c3 && $c4 && $c5;
    }

    /**
     * Hari hilang di antara dua tanggal: sejak hari pertama tidak bekerja
     * sampai SEHARI SEBELUM kembali bertugas semula. Kejadian 25 Maret dan
     * kembali 10 April = 26 Maret s.d. 9 April = 15 hari.
     */
    public static function hariHilang(CarbonInterface $mulai, ?CarbonInterface $kembali, ?CarbonInterface $sampai = null): int
    {
        $akhir = $kembali ?? ($sampai ? CarbonImmutable::parse($sampai)->addDay() : null);
        if (!$akhir) return 0;

        $a = CarbonImmutable::parse($mulai)->startOfDay();
        $b = CarbonImmutable::parse($akhir)->startOfDay();

        return $b->greaterThan($a) ? (int) $a->diffInDays($b) : 0;
    }

    /**
     * Hari hilang dibagi per bulan kalender (carry-over, FSD §2.2 WARNING).
     * Korban yang belum kembali dihitung sampai $sampai (bawaan: hari ini).
     *
     * @return array<string, int> 'YYYY-MM' => hari
     */
    public static function hariPerBulan(CarbonInterface $mulai, ?CarbonInterface $kembali, ?CarbonInterface $sampai = null): array
    {
        $a = CarbonImmutable::parse($mulai)->startOfDay();
        $b = $kembali ? CarbonImmutable::parse($kembali)->startOfDay()
            : CarbonImmutable::parse(($sampai ?? \App\Support\Waktu::kini())->format('Y-m-d'))->addDay();

        $hasil = [];
        while ($a->lessThan($b)) {
            $akhirBulan = $a->endOfMonth()->startOfDay()->addDay();
            $batas = $akhirBulan->lessThan($b) ? $akhirBulan : $b;
            $hasil[$a->format('Y-m')] = ($hasil[$a->format('Y-m')] ?? 0) + (int) $a->diffInDays($batas);
            $a = $batas;
        }

        return $hasil;
    }

    /** Jumlah pembebanan cacat tetap; dibatasi 6.000 hari seperti cacat total. */
    public static function bebanCacat(array $kode): int
    {
        $total = 0;
        foreach ($kode as $k) $total += self::CACAT[$k][1] ?? 0;

        return min(self::BEBAN_MATI, $total);
    }

    /**
     * Keparahan per korban (FSD §2.2 B), deterministik:
     *  - meninggal → Mati;
     *  - ≥ 21 hari, cacat tetap, atau satu dari empat kondisi medis → Berat;
     *  - > 1 dan < 21 hari → Ringan;
     *  - ≤ 1 hari → FA / MTI, bukan kecelakaan tambang ber-cidera.
     *
     * @param array<string, bool> $kondisi kunci KONDISI_BERAT
     */
    public static function keparahan(bool $meninggal, int $hari, bool $cacatTetap = false, array $kondisi = []): string
    {
        if ($meninggal) return self::MATI;
        if ($cacatTetap || $hari >= self::HARI_BERAT) return self::BERAT;
        foreach (array_keys(self::KONDISI_BERAT) as $k) {
            if (!empty($kondisi[$k])) return self::BERAT;
        }

        return $hari > 1 ? self::RINGAN : self::NON_KT;
    }

    /**
     * Hari yang dibebankan untuk SR seorang korban di luar hari aktual:
     * 6.000 untuk kematian (menggantikan hari aktual), tabel cacat untuk
     * cacat tetap. Dibukukan pada bulan kejadian. Cacat tetap tanpa jenis
     * cacat tidak dibebani apa pun — formulir korban mewajibkan jenisnya,
     * dan menebak 6.000 hari akan melambungkan SR satu tahun penuh.
     */
    public static function pembebanan(bool $meninggal, bool $cacatTetap, array $kodeCacat): int
    {
        if ($meninggal) return self::BEBAN_MATI;

        return $cacatTetap ? self::bebanCacat($kodeCacat) : 0;
    }

    /** Frequency Rate = kasus kecelakaan tambang (ringan + berat + mati) ÷ jam kerja × 1.000.000. */
    public static function fr(int $kasus, float $jam): float
    {
        return $jam > 0 ? round($kasus / $jam * self::JUTA, 2) : 0.0;
    }

    /** Severity Rate = hari hilang (aktual + pembebanan) ÷ jam kerja × 1.000.000. */
    public static function sr(float $hari, float $jam): float
    {
        return $jam > 0 ? round($hari / $jam * self::JUTA, 2) : 0.0;
    }

    /* ═══════════ kesehatan kerja (Kepdirjen 185/2019 hal. 51–55) ═══════════ */

    /** Rasio Kelayakan Kerja (%) = pekerja layak berdasar MCU ÷ pekerja kumulatif × 100. */
    public static function rasioKelayakan(int $layak, int $pekerja): float
    {
        return $pekerja > 0 ? round($layak / $pekerja * 100, 2) : 0.0;
    }

    /** CMR (%) = pekerja sakit karena penyakit (bukan kecelakaan) ÷ pekerja kumulatif × 100. */
    public static function cmr(int $sakit, int $pekerja): float
    {
        return $pekerja > 0 ? round($sakit / $pekerja * 100, 2) : 0.0;
    }

    /** MFR = pekerja sakit (bukan kecelakaan) ÷ jam kerja kumulatif × 1.000.000. */
    public static function mfr(int $sakit, float $jam): float
    {
        return $jam > 0 ? round($sakit / $jam * self::JUTA, 2) : 0.0;
    }

    /** SSR = hari kerja hilang karena sakit ÷ jumlah spell × 1.000.000; 0 bila tidak ada spell. */
    public static function ssr(int $hariSakit, int $spell): float
    {
        return $spell > 0 ? round($hariSakit / $spell * self::JUTA, 2) : 0.0;
    }

    /** ASR = hari kerja hilang karena sakit ÷ jam kerja kumulatif × 1.000.000. */
    public static function asr(int $hariSakit, float $jam): float
    {
        return $jam > 0 ? round($hariSakit / $jam * self::JUTA, 2) : 0.0;
    }

    /** FR PAK = kasus PAK ÷ jumlah tenaga kerja × 1.000.000. */
    public static function frPak(int $kasus, int $pekerja): float
    {
        return $pekerja > 0 ? round($kasus / $pekerja * self::JUTA, 2) : 0.0;
    }

    /** Hasil MCU yang dihitung layak kerja. */
    public static function layak(?string $hasil): bool
    {
        return in_array($hasil, ['Fit', 'Fit dengan Catatan', 'Fit Terbatas'], true);
    }

    /* ═══════════ masa berlaku & kepatuhan ═══════════ */

    /** Status masa berlaku: Berlaku, Segera Habis (≤ 60 hari), Kedaluwarsa (H-0 dan sesudahnya). */
    public static function masaBerlaku(mixed $sampai, ?CarbonInterface $hariIni = null): ?string
    {
        if (!$sampai) return null;
        $hari = self::sisaHari($sampai, $hariIni);

        return $hari <= 0 ? 'Kedaluwarsa' : ($hari <= self::AMBANG_MASA[0] ? 'Segera Habis' : 'Berlaku');
    }

    /** Sisa hari sampai tanggal berakhir; 0 pada harinya, negatif sesudahnya. */
    public static function sisaHari(mixed $sampai, ?CarbonInterface $hariIni = null): int
    {
        // Dibandingkan sebagai TANGGAL waktu tambang (lihat App\Support\Waktu::sisaHari).
        $a = CarbonImmutable::parse(($hariIni ?? \App\Support\Waktu::kini())->format('Y-m-d'));
        $b = CarbonImmutable::parse(substr((string) ($sampai instanceof \DateTimeInterface ? $sampai->format('Y-m-d') : $sampai), 0, 10));

        return (int) $a->diffInDays($b, false);
    }

    /**
     * Skor kepatuhan IUJP 0–100 = 0,25·Manpower SLA + 0,30·CAPA tepat waktu
     * + 0,25·MCU & kompetensi + 0,20·Program KP.
     *
     * @param array{manpower: float, capa: float, mcu: float, program: float} $s komponen 0–100
     */
    public static function skorIujp(array $s): float
    {
        $total = 0.0;
        foreach (self::BOBOT_IUJP as $k => $b) $total += $b * max(0, min(100, (float) ($s[$k] ?? 0)));

        return round($total, 1);
    }

    /** Hijau ≥ 90; kuning 75–89,9; merah < 75 atau ada CAPA kritis lewat > 7 hari. */
    public static function warnaIujp(float $skor, int $capaKritisTerlambat = 0): string
    {
        if ($capaKritisTerlambat > 0 || $skor < 75) return 'merah';

        return $skor >= 90 ? 'hijau' : 'kuning';
    }

    /* ═══════════ periode ═══════════ */

    /** Batas bulan 'YYYY-MM' → [awal, akhir] (inklusif). */
    public static function bulan(string $bulan): array
    {
        $a = CarbonImmutable::createFromFormat('!Y-m', $bulan);

        return [$a->startOfMonth(), $a->endOfMonth()->startOfDay()];
    }

    /** Daftar 'YYYY-MM' dari awal tahun sampai bulan itu. */
    public static function bulanSampai(string $bulan): array
    {
        [$a] = self::bulan($bulan);
        $hasil = [];
        for ($m = 1; $m <= (int) $a->format('n'); $m++) $hasil[] = $a->format('Y').'-'.str_pad((string) $m, 2, '0', STR_PAD_LEFT);

        return $hasil;
    }

    /** Triwulan sebuah bulan: '2026-Q1'. */
    public static function triwulan(string $bulan): string
    {
        [$a] = self::bulan($bulan);

        return $a->format('Y').'-Q'.(int) ceil((int) $a->format('n') / 3);
    }
}
