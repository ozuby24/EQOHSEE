<?php

namespace App\Support\Mohis;

/**
 * Kamus observasi MOHIS: kode, satuan baku, satuan yang diterima beserta
 * aturan konversinya, dan rentang nilai yang masuk akal.
 *
 * Nilai MENTAH selalu disimpan apa adanya (nilai_mentah + satuan_mentah)
 * di samping nilai BAKU. Mesin skor hanya membaca nilai baku, sehingga
 * glukosa "6,8 mmol/L" dan "122 mg/dL" dihitung dengan cara yang sama —
 * dan satuan yang tidak punya aturan konversi DITOLAK, tidak pernah
 * dianggap mg/dL diam-diam (ST-06).
 *
 * Faktor konversi termasuk aturan terkunci: mengubahnya mengubah setiap
 * skor yang dihitung sesudahnya, jadi tempatnya di versi skor baru, bukan
 * di halaman pengaturan.
 */
final class Observasi
{
    /** Nilai pilihan baku. */
    public const YA = 'YA';
    public const TIDAK = 'TIDAK';

    public const MEROKOK = ['TIDAK' => 'Tidak merokok', 'BEKAS' => 'Bekas perokok', 'AKTIF' => 'Perokok aktif'];
    public const AKTIVITAS = ['TIDAK_ADA' => 'Tidak ada', 'RINGAN' => 'Ringan', 'SEDANG' => 'Sedang', 'BERAT' => 'Berat'];
    public const YA_TIDAK = ['YA' => 'Ya', 'TIDAK' => 'Tidak'];
    public const MUTU_SPIRO = ['A' => 'A', 'B' => 'B', 'C' => 'C', 'D' => 'D', 'E' => 'E', 'F' => 'F'];

    /** Frekuensi audiometri yang dicatat per telinga (Hz). */
    public const FREKUENSI = [500, 1000, 2000, 3000, 4000, 6000, 8000];

    /**
     * kode => [l label, g grup, s satuan baku, min, maks, des desimal tampil, terima (satuan => [kali, tambah])]
     * atau untuk pilihan: [l, g, opsi].
     *
     * @return array<string, array<string, mixed>>
     */
    public static function semua(): array
    {
        static $d = null;
        if ($d !== null) return $d;

        $d = [
            /* ── Tanda vital & antropometri ── */
            'TD_SIS'  => ['l' => 'Tekanan darah sistolik', 'g' => 'Tanda vital', 's' => 'mmHg', 'min' => 60, 'maks' => 300, 'des' => 0],
            'TD_DIA'  => ['l' => 'Tekanan darah diastolik', 'g' => 'Tanda vital', 's' => 'mmHg', 'min' => 30, 'maks' => 200, 'des' => 0],
            'TINGGI'  => ['l' => 'Tinggi badan', 'g' => 'Antropometri', 's' => 'cm', 'min' => 120, 'maks' => 230, 'des' => 1, 'terima' => ['m' => [100, 0]]],
            'BERAT'   => ['l' => 'Berat badan', 'g' => 'Antropometri', 's' => 'kg', 'min' => 30, 'maks' => 250, 'des' => 1],
            'LP'      => ['l' => 'Lingkar perut', 'g' => 'Antropometri', 's' => 'cm', 'min' => 40, 'maks' => 220, 'des' => 1],

            /* ── Riwayat & gaya hidup ── */
            'MEROKOK'      => ['l' => 'Status merokok', 'g' => 'Riwayat', 'opsi' => self::MEROKOK],
            'DM'           => ['l' => 'Diabetes melitus terdiagnosis', 'g' => 'Riwayat', 'opsi' => self::YA_TIDAK],
            'AKTIVITAS'    => ['l' => 'Aktivitas fisik', 'g' => 'Riwayat', 'opsi' => self::AKTIVITAS],
            'TERAPI_HT'    => ['l' => 'Terapi antihipertensi', 'g' => 'Riwayat', 'opsi' => self::YA_TIDAK],
            'TERAPI_LIPID' => ['l' => 'Terapi lipid', 'g' => 'Riwayat', 'opsi' => self::YA_TIDAK],

            /* ── Laboratorium ── */
            'GDP'       => ['l' => 'Gula darah puasa', 'g' => 'Laboratorium', 's' => 'mg/dL', 'min' => 30, 'maks' => 700, 'des' => 0, 'terima' => ['mmol/L' => [18.016, 0]]],
            'HBA1C'     => ['l' => 'HbA1c', 'g' => 'Laboratorium', 's' => '%', 'min' => 3, 'maks' => 20, 'des' => 1, 'terima' => ['mmol/mol' => [0.0915, 2.15]]],
            'TG'        => ['l' => 'Trigliserida', 'g' => 'Laboratorium', 's' => 'mg/dL', 'min' => 20, 'maks' => 3000, 'des' => 0, 'terima' => ['mmol/L' => [88.57, 0]]],
            'HDL'       => ['l' => 'Kolesterol HDL', 'g' => 'Laboratorium', 's' => 'mg/dL', 'min' => 5, 'maks' => 200, 'des' => 0, 'terima' => ['mmol/L' => [38.67, 0]]],
            'ALT'       => ['l' => 'ALT (SGPT)', 'g' => 'Laboratorium', 's' => 'U/L', 'min' => 1, 'maks' => 5000, 'des' => 0],
            'AST'       => ['l' => 'AST (SGOT)', 'g' => 'Laboratorium', 's' => 'U/L', 'min' => 1, 'maks' => 5000, 'des' => 0],
            'TROMBOSIT' => ['l' => 'Trombosit', 'g' => 'Laboratorium', 's' => '10^9/L', 'min' => 5, 'maks' => 1500, 'des' => 0,
                'terima' => ['10^3/uL' => [1, 0], 'ribu/uL' => [1, 0], '/uL' => [0.001, 0]]],
            'KREATININ' => ['l' => 'Kreatinin serum', 'g' => 'Laboratorium', 's' => 'mg/dL', 'min' => 0.1, 'maks' => 20, 'des' => 2,
                'terima' => ['umol/L' => [1 / 88.4, 0], 'µmol/L' => [1 / 88.4, 0]]],
            'UACR'      => ['l' => 'Rasio albumin-kreatinin urin', 'g' => 'Laboratorium', 's' => 'mg/g', 'min' => 0, 'maks' => 10000, 'des' => 0, 'terima' => ['mg/mmol' => [8.84, 0]]],

            /* ── Skrining kelelahan ── */
            'STOP_BANG' => ['l' => 'STOP-BANG (total)', 'g' => 'Kelelahan', 's' => 'skor', 'min' => 0, 'maks' => 8, 'des' => 0, 'bulat' => true],
            'ESS'       => ['l' => 'Epworth Sleepiness Scale (total)', 'g' => 'Kelelahan', 's' => 'skor', 'min' => 0, 'maks' => 24, 'des' => 0, 'bulat' => true],

            /* ── Spirometri: angka dari laporan alat (GLI), bukan dihitung ulang ── */
            'FEV1'       => ['l' => 'FEV1', 'g' => 'Spirometri', 's' => 'L', 'min' => 0.2, 'maks' => 9, 'des' => 2, 'terima' => ['mL' => [0.001, 0]]],
            'FVC'        => ['l' => 'FVC', 'g' => 'Spirometri', 's' => 'L', 'min' => 0.2, 'maks' => 10, 'des' => 2, 'terima' => ['mL' => [0.001, 0]]],
            'FEV1_PRED'  => ['l' => 'FEV1 % prediksi', 'g' => 'Spirometri', 's' => '%', 'min' => 10, 'maks' => 200, 'des' => 0],
            'FEV1_Z'     => ['l' => 'FEV1 z-score', 'g' => 'Spirometri', 's' => 'z', 'min' => -10, 'maks' => 6, 'des' => 2],
            'FVC_Z'      => ['l' => 'FVC z-score', 'g' => 'Spirometri', 's' => 'z', 'min' => -10, 'maks' => 6, 'des' => 2],
            'RASIO_Z'    => ['l' => 'FEV1/FVC z-score', 'g' => 'Spirometri', 's' => 'z', 'min' => -10, 'maks' => 6, 'des' => 2],
            'SPIRO_MUTU' => ['l' => 'Mutu uji ATS/ERS', 'g' => 'Spirometri', 'opsi' => self::MUTU_SPIRO],

            /* ── Audiometri ── */
            'AUD_KALIBRASI' => ['l' => 'Kalibrasi audiometer valid', 'g' => 'Audiometri', 'opsi' => self::YA_TIDAK],
            'AUD_4K_MAKS'   => ['l' => 'Ambang 4 kHz terburuk (impor)', 'g' => 'Audiometri', 's' => 'dB HL', 'min' => -10, 'maks' => 120, 'des' => 0],
        ];

        foreach (['K' => 'kanan', 'L' => 'kiri'] as $sisi => $nama) {
            foreach (self::FREKUENSI as $hz) {
                $d["AUD_{$sisi}_{$hz}"] = ['l' => 'Ambang '.($hz >= 1000 ? ($hz / 1000).' kHz' : $hz.' Hz').' '.$nama,
                    'g' => 'Audiometri', 's' => 'dB HL', 'min' => -10, 'maks' => 120, 'des' => 0];
            }
        }

        return $d;
    }

    /** @return array<string, mixed>|null */
    public static function definisi(string $kode): ?array
    {
        return self::semua()[$kode] ?? null;
    }

    public static function pilihan(string $kode): bool
    {
        return isset(self::semua()[$kode]['opsi']);
    }

    /** Satuan yang diterima untuk sebuah kode — satuan baku selalu pertama. */
    public static function satuan(string $kode): array
    {
        $d = self::definisi($kode);
        if (!$d || isset($d['opsi'])) return [];

        return array_merge([$d['s']], array_keys($d['terima'] ?? []));
    }

    /**
     * Normalkan satu isian ke nilai baku.
     *
     * @return array{ok: bool, nilai?: float|null, teks?: string|null, satuan?: string|null, galat?: string}
     */
    public static function baku(string $kode, mixed $mentah, ?string $satuan = null): array
    {
        $d = self::definisi($kode);
        if (!$d) return ['ok' => false, 'galat' => "Kode observasi {$kode} tidak dikenal."];

        if (isset($d['opsi'])) {
            $t = self::pilihanBaku($kode, $mentah);
            if ($t === null) {
                return ['ok' => false, 'galat' => "{$d['l']}: nilai \"".mb_substr((string) $mentah, 0, 40)."\" bukan pilihan yang dikenal."];
            }

            return ['ok' => true, 'nilai' => null, 'teks' => $t, 'satuan' => null];
        }

        $angka = self::angka($mentah);
        if ($angka === null) return ['ok' => false, 'galat' => "{$d['l']}: \"".mb_substr((string) $mentah, 0, 40).'" bukan angka.'];

        $satuan = trim((string) ($satuan ?? '')) ?: $d['s'];
        $cocok = self::cocokSatuan($kode, $satuan);
        if ($cocok === $d['s']) {
            $baku = $angka;
        } elseif ($cocok !== null) {
            [$kali, $tambah] = $d['terima'][$cocok];
            $baku = $angka * $kali + $tambah;
        } else {
            // ST-06: satuan tanpa aturan konversi aktif tidak pernah dihitung mentah.
            return ['ok' => false, 'galat' => "{$d['l']}: satuan \"{$satuan}\" tidak punya aturan konversi aktif ke {$d['s']}."];
        }

        $baku = round($baku, 4);
        if (($d['bulat'] ?? false) && floor($baku) != $baku) {
            return ['ok' => false, 'galat' => "{$d['l']}: harus bilangan bulat."];
        }
        if ($baku < $d['min'] || $baku > $d['maks']) {
            return ['ok' => false, 'galat' => "{$d['l']}: ".self::format($baku, $d)." {$d['s']} di luar rentang yang masuk akal ({$d['min']}–{$d['maks']} {$d['s']})."];
        }

        return ['ok' => true, 'nilai' => $baku, 'teks' => null, 'satuan' => $d['s']];
    }

    /**
     * Satuan yang dikenal untuk sebuah kode, dicocokkan tanpa peduli huruf
     * besar-kecil dan spasi: ekspor laboratorium menulis "mmol/l", "MG/DL",
     * atau "mg / dL" untuk satuan yang sama. Mengembalikan ejaan baku
     * katalog, atau null bila tidak ada aturan konversinya.
     */
    public static function cocokSatuan(string $kode, string $satuan): ?string
    {
        // Tanda mikro (U+00B5) dan huruf mu Yunani (U+03BC) sama-sama berarti "u".
        $rapi = fn (string $s) => str_replace(['µ', 'μ'], 'u', mb_strtolower((string) preg_replace('/\s+/u', '', $s)));
        $cari = $rapi($satuan);
        foreach (self::satuan($kode) as $s) {
            if ($rapi($s) === $cari) return $s;
        }

        return null;
    }

    /** "6,8" dan "6.8" sama-sama 6.8; ribuan bertitik tidak dipakai di isian klinis. */
    public static function angka(mixed $v): ?float
    {
        if (is_int($v) || is_float($v)) return is_finite((float) $v) ? (float) $v : null;
        $s = str_replace(',', '.', trim((string) $v));
        if ($s === '' || !is_numeric($s)) return null;

        return (float) $s;
    }

    /** Pilihan dari isian bebas: kode baku, label, atau padanan templat impor. */
    public static function pilihanBaku(string $kode, mixed $mentah): ?string
    {
        $d = self::definisi($kode);
        if (!$d || !isset($d['opsi'])) return null;

        $s = mb_strtoupper(trim((string) $mentah));
        if ($s === '') return null;
        if (isset($d['opsi'][$s])) return $s;

        foreach ($d['opsi'] as $k => $label) {
            if (mb_strtoupper($label) === $s) return $k;
        }

        $padanan = match ($d['opsi']) {
            self::MEROKOK => ['NEVER' => 'TIDAK', 'NON-SMOKER' => 'TIDAK', 'NONSMOKER' => 'TIDAK', 'FORMER' => 'BEKAS', 'EX-SMOKER' => 'BEKAS',
                'SMOKER' => 'AKTIF', 'CURRENT' => 'AKTIF'],
            self::AKTIVITAS => ['NONE' => 'TIDAK_ADA', 'TIDAK ADA' => 'TIDAK_ADA', 'LIGHT' => 'RINGAN', 'MODERATE' => 'SEDANG',
                'HEAVY' => 'BERAT', 'VIGOROUS' => 'BERAT'],
            self::YA_TIDAK => ['TRUE' => 'YA', '1' => 'YA', 'Y' => 'YA', 'YES' => 'YA', 'FALSE' => 'TIDAK', '0' => 'TIDAK', 'N' => 'TIDAK', 'NO' => 'TIDAK'],
            default => [],
        };

        return $padanan[$s] ?? null;
    }

    /** Teks tampil nilai baku. */
    public static function format(?float $v, array $d): string
    {
        if ($v === null) return '–';

        return number_format($v, (int) ($d['des'] ?? 1), ',', '.');
    }

    /**
     * Nilai baku dalam satuan tampil pilihan perusahaan. Hanya glukosa
     * dan lipid yang punya padanan mmol/L; sisanya tetap satuan baku.
     *
     * @return array{0: float|null, 1: string}
     */
    public static function tampil(string $kode, ?float $baku, string $satuanTampil): array
    {
        $d = self::definisi($kode);
        if (!$d || isset($d['opsi'])) return [$baku, ''];
        if ($baku === null || $satuanTampil !== 'mmol/L' || !in_array($kode, ['GDP', 'TG', 'HDL'], true)) return [$baku, $d['s']];

        [$kali] = $d['terima']['mmol/L'];

        return [round($baku / $kali, 2), 'mmol/L'];
    }
}
