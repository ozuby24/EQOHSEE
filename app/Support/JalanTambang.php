<?php

namespace App\Support;

use App\Models\AngkutAlat;
use App\Models\AngkutJalan;

/**
 * Jalan tambang (Update 77): syarat geometri, butir inspeksi, dan status.
 *
 * Syarat geometri diambil dari ketentuan jalan tambang/produksi dalam
 * Kepmen ESDM 1827 K/30/MEM/2018 (pedoman keselamatan pertambangan):
 *  - lebar jalan lurus paling kurang 3,5 kali lebar alat angkut
 *    terbesar untuk dua arah, 2 kali untuk satu arah;
 *  - tanggul pengaman di sisi luar setinggi paling kurang 3/4 diameter
 *    roda kendaraan terbesar (jalan box cut boleh tanpa tanggul);
 *  - kemiringan melintang (cross slope) paling kurang 2%;
 *  - kemiringan (grade) tidak lebih dari 12%; di atas itu wajib kajian
 *    teknis;
 *  - separator di tikungan dan persimpangan setinggi paling kurang
 *    setengah diameter roda kendaraan terbesar, dengan lebar atas paling
 *    kurang selebar roda itu;
 *  - sudut belokan pada pertigaan tidak kurang dari 70 derajat.
 */
final class JalanTambang
{
    public const DASAR = 'Kepmen ESDM 1827 K/30/MEM/2018, ketentuan jalan tambang/produksi';

    public const FAKTOR_LEBAR = ['dua' => 3.5, 'satu' => 2.0];
    public const FAKTOR_TANGGUL = 0.75;
    public const FAKTOR_SEPARATOR = 0.5;
    public const GRADE_MAKS = 12.0;
    public const CROSS_SLOPE_MIN = 2.0;
    public const SUDUT_SIMPANG_MIN = 70.0;

    /** Jalan yang terbuka dan tidak diinspeksi selama ini masuk peringatan. */
    public const INSPEKSI_MAKS_JAM = 24;

    public const JENIS = [
        'angkut' => 'Jalan angkut (hauling)',
        'ramp'   => 'Ramp / jalan keluar pit',
        'akses'  => 'Jalan akses dan penunjang',
    ];

    public const ARAH = ['dua' => 'Dua arah', 'satu' => 'Satu arah'];

    /** Status jalan, dari yang paling longgar. */
    public const STATUS = [
        'buka'     => 'Buka',
        'terbatas' => 'Terbatas',
        'tutup'    => 'Tutup',
    ];

    public const ARTI_STATUS = [
        'buka'     => 'Boleh dilalui sesuai rambu dan batas kecepatan.',
        'terbatas' => 'Boleh dilalui dengan pembatasan: kecepatan diturunkan, satu arah bergantian, atau unit tertentu saja.',
        'tutup'    => 'Tidak boleh dilalui unit apa pun sampai dibuka kembali oleh pengawas.',
    ];

    /**
     * Butir inspeksi jalan: [pernyataan keadaan baik, kritis, nama masalahnya].
     *
     * Butir kritis yang bertemuan tidak mengizinkan status "buka":
     * jalan licin, tanggul rusak atau kurang tinggi, tepi jenjang yang
     * retak, dan debu yang menutup jarak pandang adalah penyebab unit
     * tergelincir, terguling, atau bertabrakan.
     */
    public const BUTIR = [
        'permukaan'  => ['Permukaan jalan rata, tanpa lubang, gelombang, atau batu lepas', false, 'permukaan rusak'],
        'licin'      => ['Jalan tidak licin atau berlumpur', true, 'jalan licin'],
        'tanggul'    => ['Tanggul pengaman utuh dan cukup tinggi di sepanjang sisi luar', true, 'tanggul rusak atau kurang tinggi'],
        'separator'  => ['Separator di tikungan dan persimpangan utuh', false, 'separator rusak'],
        'tepi'       => ['Tepi jalan di dekat jenjang atau lereng stabil, tanpa retakan', true, 'tepi jalan retak atau labil'],
        'debu'       => ['Debu terkendali (penyiraman), jarak pandang cukup', true, 'debu menutup jarak pandang'],
        'drainase'   => ['Paritan dan penyaliran berfungsi, tidak ada genangan', false, 'genangan atau paritan tersumbat'],
        'lebar'      => ['Lebar jalan tidak menyempit oleh longsoran atau timbunan material', false, 'jalan menyempit'],
        'rambu'      => ['Rambu batas kecepatan, tikungan, tanjakan, dan persimpangan lengkap dan terbaca', false, 'rambu hilang atau tak terbaca'],
        'penerangan' => ['Penerangan atau reflektor di persimpangan dan tikungan untuk shift malam', false, 'penerangan kurang'],
    ];

    /**
     * Nama masalah beberapa butir, dirangkai untuk kalimat.
     *
     * @param  list<string>  $kode
     */
    public static function masalah(array $kode): string
    {
        return implode(', ', array_map(fn ($k) => self::BUTIR[$k][2] ?? $k, $kode));
    }

    /**
     * @param  array<string,string>  $jawaban
     * @return list<string>  kode butir yang bertemuan
     */
    public static function temuan(array $jawaban): array
    {
        return array_values(array_keys(array_filter($jawaban, fn ($v) => $v === 'temuan')));
    }

    /** @param array<string,string> $jawaban */
    public static function skor(array $jawaban): int
    {
        $dinilai = array_filter($jawaban, fn ($v) => $v !== 'na');

        return $dinilai === [] ? 100 : (int) round(count(array_filter($dinilai, fn ($v) => $v === 'baik')) / count($dinilai) * 100);
    }

    /**
     * @param  array<string,string>  $jawaban
     * @return list<string>  kode butir kritis yang bertemuan
     */
    public static function kritis(array $jawaban): array
    {
        return array_values(array_keys(array_filter($jawaban, fn ($v, $k) => $v === 'temuan' && (self::BUTIR[$k][1] ?? false), ARRAY_FILTER_USE_BOTH)));
    }

    public static function tingkat(string $status): int
    {
        return array_search($status, array_keys(self::STATUS), true) ?: 0;
    }

    /**
     * Pemeriksaan geometri satu ruas terhadap unit acuannya.
     *
     * Butir yang angkanya belum diisi (ukuran jalan atau ukuran unit)
     * berstatus "belum terukur", bukan lulus dan bukan gagal: angka yang
     * tidak ada tidak boleh menenangkan siapa pun.
     *
     * @return list<array{kode:string,butir:string,syarat:string,nilai:?string,hasil:string}>
     *         hasil: memenuhi | kurang | kajian | belum-terukur | tidak-berlaku
     */
    public static function geometri(AngkutJalan $j, ?AngkutAlat $acuan): array
    {
        $lebarUnit = $acuan?->lebar_m;
        $roda = $acuan?->diameter_roda_m;
        $lebarRoda = $acuan?->lebar_roda_m;
        $f = self::FAKTOR_LEBAR[$j->arah] ?? self::FAKTOR_LEBAR['dua'];
        $butir = [];

        $perlu = $lebarUnit ? round($f * $lebarUnit, 2) : null;
        $butir[] = [
            'kode' => 'lebar', 'butir' => 'Lebar jalan lurus ('.mb_strtolower(self::ARAH[$j->arah] ?? $j->arah).')',
            'syarat' => $perlu ? 'paling kurang '.self::m($perlu).' ('.self::angka($f).' × lebar unit '.self::m($lebarUnit).')' : self::angka($f).' × lebar unit terbesar',
            'nilai' => $j->lebar_m !== null ? self::m($j->lebar_m) : null,
            'hasil' => $j->lebar_m === null || $perlu === null ? 'belum-terukur' : ($j->lebar_m >= $perlu ? 'memenuhi' : 'kurang'),
        ];

        $perlu = $roda ? round(self::FAKTOR_TANGGUL * $roda, 2) : null;
        $butir[] = [
            'kode' => 'tanggul', 'butir' => 'Tinggi tanggul pengaman sisi luar',
            'syarat' => $j->box_cut ? 'jalan box cut: tanggul tidak wajib' : ($perlu ? 'paling kurang '.self::m($perlu).' (3/4 diameter roda '.self::m($roda).')' : '3/4 diameter roda unit terbesar'),
            'nilai' => $j->tinggi_tanggul_m !== null ? self::m($j->tinggi_tanggul_m) : null,
            'hasil' => $j->box_cut ? 'tidak-berlaku' : ($j->tinggi_tanggul_m === null || $perlu === null ? 'belum-terukur' : ($j->tinggi_tanggul_m >= $perlu ? 'memenuhi' : 'kurang')),
        ];

        $butir[] = [
            'kode' => 'grade', 'butir' => 'Kemiringan (grade) terbesar',
            'syarat' => 'tidak lebih dari '.self::angka(self::GRADE_MAKS).'%; di atasnya wajib kajian teknis',
            'nilai' => $j->grade_persen !== null ? self::angka($j->grade_persen).'%'.($j->grade_persen > self::GRADE_MAKS && $j->kajian_grade ? ' (ada kajian teknis)' : '') : null,
            'hasil' => $j->grade_persen === null ? 'belum-terukur' : ($j->grade_persen <= self::GRADE_MAKS ? 'memenuhi' : ($j->kajian_grade ? 'kajian' : 'kurang')),
        ];

        $butir[] = [
            'kode' => 'cross-slope', 'butir' => 'Kemiringan melintang (cross slope)',
            'syarat' => 'paling kurang '.self::angka(self::CROSS_SLOPE_MIN).'%',
            'nilai' => $j->cross_slope_persen !== null ? self::angka($j->cross_slope_persen).'%' : null,
            'hasil' => $j->cross_slope_persen === null ? 'belum-terukur' : ($j->cross_slope_persen >= self::CROSS_SLOPE_MIN ? 'memenuhi' : 'kurang'),
        ];

        if ($j->ada_simpang) {
            $perlu = $roda ? round(self::FAKTOR_SEPARATOR * $roda, 2) : null;
            $tinggiOk = $j->tinggi_separator_m !== null && $perlu !== null ? $j->tinggi_separator_m >= $perlu : null;
            $lebarOk = $lebarRoda && $j->lebar_separator_m !== null ? $j->lebar_separator_m >= $lebarRoda : null;
            $butir[] = [
                'kode' => 'separator', 'butir' => 'Separator di tikungan dan persimpangan',
                'syarat' => ($perlu ? 'tinggi paling kurang '.self::m($perlu) : 'tinggi 1/2 diameter roda unit terbesar')
                    .($lebarRoda ? ', lebar atas paling kurang '.self::m($lebarRoda) : ', lebar atas selebar roda'),
                'nilai' => $j->tinggi_separator_m !== null ? 'tinggi '.self::m($j->tinggi_separator_m).($j->lebar_separator_m !== null ? ', lebar '.self::m($j->lebar_separator_m) : '') : null,
                'hasil' => $tinggiOk === false || $lebarOk === false ? 'kurang' : ($tinggiOk === null ? 'belum-terukur' : 'memenuhi'),
            ];
            $butir[] = [
                'kode' => 'sudut', 'butir' => 'Sudut belokan pada pertigaan',
                'syarat' => 'tidak kurang dari '.self::angka(self::SUDUT_SIMPANG_MIN).'°',
                'nilai' => $j->sudut_simpang_derajat !== null ? self::angka($j->sudut_simpang_derajat).'°' : null,
                'hasil' => $j->sudut_simpang_derajat === null ? 'belum-terukur' : ($j->sudut_simpang_derajat >= self::SUDUT_SIMPANG_MIN ? 'memenuhi' : 'kurang'),
            ];
        }

        return $butir;
    }

    /**
     * Ringkasan geometri: berapa butir memenuhi dari yang terukur.
     *
     * @param  list<array{hasil:string}>  $butir
     * @return array{terukur:int,memenuhi:int,kurang:int,persen:?int}
     */
    public static function ringkas(array $butir): array
    {
        $terukur = array_filter($butir, fn ($b) => in_array($b['hasil'], ['memenuhi', 'kurang', 'kajian'], true));
        $kurang = count(array_filter($terukur, fn ($b) => $b['hasil'] === 'kurang'));

        return [
            'terukur' => count($terukur),
            'memenuhi' => count($terukur) - $kurang,
            'kurang' => $kurang,
            'persen' => $terukur === [] ? null : (int) round((count($terukur) - $kurang) / count($terukur) * 100),
        ];
    }

    private static function m(float $x): string
    {
        return self::angka($x).' m';
    }

    private static function angka(float $x): string
    {
        return rtrim(rtrim(number_format($x, 2, ',', ''), '0'), ',');
    }
}
