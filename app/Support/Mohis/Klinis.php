<?php

namespace App\Support\Mohis;

/**
 * Instrumen klinis tervalidasi (Layer A) — fungsi murni, satuan baku,
 * tanpa basis data. Setiap fungsi mengembalikan bentuk Hasil yang sama
 * sehingga Explain Mode dapat menggambar semuanya dengan satu komponen.
 */
final class Klinis
{
    /* ═══════════ bantu ═══════════ */

    /** Usia penuh pada tanggal tertentu. */
    public static function usia(\DateTimeInterface $lahir, \DateTimeInterface $pada): int
    {
        $u = (int) $pada->format('Y') - (int) $lahir->format('Y');
        if ($pada->format('md') < $lahir->format('md')) $u--;

        return max(0, $u);
    }

    public static function bmi(?float $tinggiCm, ?float $beratKg): ?float
    {
        if (!$tinggiCm || !$beratKg || $tinggiCm <= 0) return null;
        $m = $tinggiCm / 100;

        return round($beratKg / ($m * $m), 2);
    }

    private static function f(float|int|null $v, int $des = 1): string
    {
        return $v === null ? '–' : number_format((float) $v, $des, ',', '.');
    }

    /* ═══════════ Antropometri Asia-Pasifik ═══════════ */

    /** IMT kategori WHO Asia-Pasifik 2000. */
    public static function bmiAsia(array $x): array
    {
        $bmi = self::bmi($x['TINGGI'] ?? null, $x['BERAT'] ?? null);
        if ($bmi === null) {
            return Hasil::tidakDihitung('BMI', array_keys(array_filter(['TINGGI' => !isset($x['TINGGI']), 'BERAT' => !isset($x['BERAT'])])) ?: ['TINGGI']);
        }

        [$kat, $tingkat] = match (true) {
            $bmi < 18.5 => ['Berat badan kurang', 2],
            $bmi < 23.0 => ['Normal', 1],
            $bmi < 25.0 => ['Berat badan lebih (berisiko)', 2],
            $bmi < 30.0 => ['Obesitas I', 3],
            default     => ['Obesitas II', 4],
        };

        return Hasil::dihitung('BMI', $bmi, $kat, $tingkat, null, [
            'komponen' => [
                ['k' => 'Tinggi', 'nilai' => self::f($x['TINGGI']).' cm', 'poin' => null],
                ['k' => 'Berat', 'nilai' => self::f($x['BERAT']).' kg', 'poin' => null],
            ],
            'catatan' => 'Pita Asia-Pasifik: <18,5 · 18,5–22,9 · 23,0–24,9 · 25,0–29,9 · ≥30,0 kg/m².',
        ]);
    }

    /** Rasio lingkar perut terhadap tinggi badan; ≥ 0,50 tanda dini adipositas sentral. */
    public static function whtr(array $x): array
    {
        $hilang = array_keys(array_filter(['LP' => !isset($x['LP']), 'TINGGI' => !isset($x['TINGGI'])]));
        if ($hilang !== []) return Hasil::tidakDihitung('WHTR', $hilang);

        $r = round($x['LP'] / $x['TINGGI'], 3);
        $tinggi = $r >= 0.5;

        return Hasil::dihitung('WHTR', $r, $tinggi ? 'Adipositas sentral (≥ 0,50)' : 'Normal (< 0,50)', $tinggi ? 3 : 1, null, [
            'komponen' => [
                ['k' => 'Lingkar perut', 'nilai' => self::f($x['LP']).' cm', 'poin' => null],
                ['k' => 'Tinggi', 'nilai' => self::f($x['TINGGI']).' cm', 'poin' => null],
            ],
        ]);
    }

    /* ═══════════ FIB-4 ═══════════ */

    public static function fib4(array $x, ?int $usia): array
    {
        $hilang = array_keys(array_filter(['USIA' => $usia === null, 'AST' => !isset($x['AST']), 'ALT' => !isset($x['ALT']), 'TROMBOSIT' => !isset($x['TROMBOSIT'])]));
        if ($hilang !== []) return Hasil::tidakDihitung('FIB4', $hilang);
        if ($x['ALT'] <= 0 || $x['TROMBOSIT'] <= 0) return Hasil::tidakDihitung('FIB4', [], ['nilai_tidak_valid']);

        $nilai = round(($usia * $x['AST']) / ($x['TROMBOSIT'] * sqrt($x['ALT'])), 2);
        $komponen = [
            ['k' => 'Usia', 'nilai' => $usia.' th', 'poin' => null],
            ['k' => 'AST', 'nilai' => self::f($x['AST'], 0).' U/L', 'poin' => null],
            ['k' => 'ALT', 'nilai' => self::f($x['ALT'], 0).' U/L', 'poin' => null],
            ['k' => 'Trombosit', 'nilai' => self::f($x['TROMBOSIT'], 0).' ×10⁹/L', 'poin' => null],
        ];

        if ($usia < 35 || $usia > 65) {
            return Hasil::dihitung('FIB4', $nilai, null, null, null, [
                'komponen' => $komponen, 'peringatan' => ['out_of_range_warning:usia'],
                'catatan' => 'FIB-4 divalidasi untuk usia 35–65 tahun; nilai ditampilkan tanpa kategori.',
            ], null, null, Hasil::DI_LUAR_RENTANG);
        }

        [$kat, $tingkat, $prio] = match (true) {
            $nilai < 1.30  => ['Risiko rendah fibrosis lanjut', 1, null],
            $nilai <= 2.67 => ['Zona indeterminate — evaluasi lanjutan', 2, Prioritas::TINJAU],
            default        => ['Risiko tinggi fibrosis — rujuk/elastografi', 3, Prioritas::TINGGI],
        };

        return Hasil::dihitung('FIB4', $nilai, $kat, $tingkat, $prio, [
            'komponen' => $komponen, 'catatan' => 'Ambang EASL/AASLD untuk MASLD: < 1,30 · 1,30–2,67 · > 2,67.',
        ]);
    }

    /* ═══════════ Ginjal: CKD-EPI 2021 + KDIGO ═══════════ */

    /** eGFR CKD-EPI 2021 bebas ras (mL/menit/1,73 m²). */
    public static function egfr(float $kreatinin, int $usia, bool $perempuan): float
    {
        $kappa = $perempuan ? 0.7 : 0.9;
        $alfa = $perempuan ? -0.241 : -0.302;
        $r = $kreatinin / $kappa;

        $e = 142 * (min($r, 1) ** $alfa) * (max($r, 1) ** -1.200) * (0.9938 ** $usia) * ($perempuan ? 1.012 : 1.0);

        return round($e, 1);
    }

    public const KATEGORI_G = ['G1', 'G2', 'G3a', 'G3b', 'G4', 'G5'];
    public const KATEGORI_A = ['A1', 'A2', 'A3'];

    /** Indeks 1–6 kategori G dari eGFR yang dibulatkan ke bilangan bulat. */
    public static function indeksG(float $egfr): int
    {
        $e = (int) round($egfr);

        return match (true) { $e >= 90 => 1, $e >= 60 => 2, $e >= 45 => 3, $e >= 30 => 4, $e >= 15 => 5, default => 6 };
    }

    /** Indeks 1–3 kategori A dari uACR (mg/g). */
    public static function indeksA(float $uacr): int
    {
        return $uacr < 30 ? 1 : ($uacr <= 300 ? 2 : 3);
    }

    /** Peta risiko KDIGO: 1 rendah · 2 sedang · 3 tinggi · 4 sangat tinggi. */
    public static function risikoKdigo(int $g, int $a): int
    {
        return match (true) {
            $g <= 2 => $a,
            $g === 3 => $a + 1,
            $g === 4 => $a === 1 ? 3 : 4,
            default => 4,
        };
    }

    public const LABEL_KDIGO = [1 => 'Risiko rendah', 2 => 'Risiko sedang', 3 => 'Risiko tinggi', 4 => 'Risiko sangat tinggi'];
    public const LABEL_G = [1 => 'Normal/tinggi', 2 => 'Sedikit menurun', 3 => 'Menurun ringan–sedang', 4 => 'Menurun sedang–berat', 5 => 'Menurun berat', 6 => 'Gagal ginjal'];

    public static function ckdEpi(array $x, ?int $usia, ?string $jk): array
    {
        $hilang = array_keys(array_filter(['KREATININ' => !isset($x['KREATININ']), 'USIA' => $usia === null, 'JENIS_KELAMIN' => $jk === null]));
        if ($hilang !== []) return Hasil::tidakDihitung('CKD_EPI', $hilang);
        if ($usia < 18) return Hasil::tidakDihitung('CKD_EPI', [], ['out_of_range_warning:usia'], ['catatan' => 'CKD-EPI 2021 berlaku untuk usia ≥ 18 tahun.'], Hasil::DI_LUAR_RENTANG);

        $e = self::egfr((float) $x['KREATININ'], $usia, $jk === 'P');
        $g = self::indeksG($e);
        $prio = match (true) { $g >= 6 => Prioritas::URGENT, $g >= 4 => Prioritas::TINGGI, $g === 3 => Prioritas::TINJAU, default => null };

        return Hasil::dihitung('CKD_EPI', $e, self::KATEGORI_G[$g - 1].' · '.self::LABEL_G[$g], min(4, max(1, $g - 1)), $prio, [
            'komponen' => [
                ['k' => 'Kreatinin', 'nilai' => self::f($x['KREATININ'], 2).' mg/dL', 'poin' => null],
                ['k' => 'Usia', 'nilai' => $usia.' th', 'poin' => null],
                ['k' => 'Jenis kelamin', 'nilai' => $jk === 'P' ? 'Perempuan (×1,012)' : 'Laki-laki', 'poin' => null],
            ],
            'catatan' => '142 × min(Scr/κ,1)^α × max(Scr/κ,1)^−1,200 × 0,9938^usia × 1,012 [perempuan]; κ 0,7/0,9 · α −0,241/−0,302.',
        ], $g);
    }

    public static function kdigo(array $ckd, array $x): array
    {
        if ($ckd['status'] !== Hasil::DIHITUNG) {
            return Hasil::tidakDihitung('KDIGO', array_merge($ckd['rincian']['hilang'] ?? [], isset($x['UACR']) ? [] : ['UACR']), $ckd['rincian']['peringatan'] ?? []);
        }
        if (!isset($x['UACR'])) return Hasil::tidakDihitung('KDIGO', ['UACR'], [], ['catatan' => 'Kategori G tersedia di CKD-EPI; peta KDIGO butuh uACR.']);

        $g = (int) $ckd['sumbu_x'];
        $a = self::indeksA((float) $x['UACR']);
        $r = self::risikoKdigo($g, $a);
        $prio = $g >= 6 ? Prioritas::URGENT : match ($r) { 4, 3 => Prioritas::TINGGI, 2 => Prioritas::TINJAU, default => null };

        return Hasil::dihitung('KDIGO', $r, self::KATEGORI_G[$g - 1].'·'.self::KATEGORI_A[$a - 1].' — '.self::LABEL_KDIGO[$r], $r, $prio, [
            'komponen' => [
                ['k' => 'eGFR', 'nilai' => self::f($ckd['nilai'], 0).' mL/mnt/1,73m² ('.self::KATEGORI_G[$g - 1].')', 'poin' => $g],
                ['k' => 'uACR', 'nilai' => self::f($x['UACR'], 0).' mg/g ('.self::KATEGORI_A[$a - 1].')', 'poin' => $a],
            ],
            'catatan' => 'Satu kali pemeriksaan belum menegakkan PGK — perlu konfirmasi kronisitas ≥ 3 bulan.',
        ], $g, $a);
    }

    /* ═══════════ Kelelahan: STOP-BANG & ESS ═══════════ */

    public static function stopBang(array $x, bool $kritis): array
    {
        if (!isset($x['STOP_BANG'])) return Hasil::tidakDihitung('STOP_BANG', ['STOP_BANG']);

        $n = (int) $x['STOP_BANG'];
        [$kat, $tingkat] = $n >= 5 ? ['Risiko OSA tinggi', 3] : ($n >= 3 ? ['Risiko OSA sedang', 2] : ['Risiko OSA rendah', 1]);
        $prio = match (true) {
            $kritis && $n >= 6 => Prioritas::URGENT,
            $kritis && $n >= 5 => Prioritas::TINGGI,
            $n >= 5            => Prioritas::TINJAU,
            default            => null,
        };

        return Hasil::dihitung('STOP_BANG', $n, $kat, $tingkat, $prio, [
            'komponen' => [['k' => 'Total 8 butir', 'nilai' => $n.' / 8', 'poin' => $n], ['k' => 'Jabatan safety-critical', 'nilai' => $kritis ? 'Ya' : 'Tidak', 'poin' => null]],
            'catatan' => 'Skrining, bukan diagnosis OSA. Hasil tinggi pada jabatan safety-critical masuk antrean review dokter — tidak otomatis unfit.',
        ]);
    }

    public static function ess(array $x, bool $kritis): array
    {
        if (!isset($x['ESS'])) return Hasil::tidakDihitung('ESS', ['ESS']);

        $n = (int) $x['ESS'];
        [$kat, $tingkat] = match (true) {
            $n >= 16 => ['Kantuk berlebih berat', 4],
            $n >= 13 => ['Kantuk berlebih sedang', 3],
            $n >= 11 => ['Kantuk berlebih ringan', 2],
            default  => ['Normal', 1],
        };
        $prio = match (true) {
            $kritis && $n >= 16 => Prioritas::URGENT,
            $kritis && $n >= 11 => Prioritas::TINGGI,
            $n >= 11            => Prioritas::TINJAU,
            default             => null,
        };

        return Hasil::dihitung('ESS', $n, $kat, $tingkat, $prio, [
            'komponen' => [['k' => 'Total 8 situasi', 'nilai' => $n.' / 24', 'poin' => $n], ['k' => 'Jabatan safety-critical', 'nilai' => $kritis ? 'Ya' : 'Tidak', 'poin' => null]],
        ]);
    }

    /* ═══════════ Spirometri ATS/ERS 2022 ═══════════ */

    public const LLN_Z = -1.645;

    /**
     * Tafsir pola dari z-score alat (GLI). Tidak memakai ambang kaku 80 %
     * prediksi. Mutu D/E/F dikecualikan dari pemicu otomatis.
     *
     * @param float|null $fev1Dasar FEV1 (L) uji bermutu sebelumnya, untuk penurunan longitudinal
     */
    public static function spirometri(array $x, ?float $fev1Dasar = null): array
    {
        $hilang = array_keys(array_filter(['SPIRO_MUTU' => !isset($x['SPIRO_MUTU']), 'RASIO_Z' => !isset($x['RASIO_Z']),
            'FEV1_Z' => !isset($x['FEV1_Z']), 'FVC_Z' => !isset($x['FVC_Z'])]));
        if ($hilang !== []) {
            return Hasil::tidakDihitung('SPIRO', $hilang, [], isset($x['FEV1_PRED'])
                ? ['catatan' => 'FEV1 '.self::f($x['FEV1_PRED'], 0).' % prediksi tercatat, tetapi tafsir ATS/ERS 2022 butuh z-score/LLN dan mutu uji.'] : []);
        }

        $mutu = (string) $x['SPIRO_MUTU'];
        $komponen = [
            ['k' => 'FEV1/FVC z', 'nilai' => self::f($x['RASIO_Z'], 2), 'poin' => null],
            ['k' => 'FEV1 z', 'nilai' => self::f($x['FEV1_Z'], 2), 'poin' => null],
            ['k' => 'FVC z', 'nilai' => self::f($x['FVC_Z'], 2), 'poin' => null],
            ['k' => 'Mutu uji', 'nilai' => $mutu, 'poin' => null],
        ];

        if (in_array($mutu, ['D', 'E', 'F'], true)) {
            return Hasil::dihitung('SPIRO', null, 'Uji ulang — mutu '.$mutu, null, null, [
                'komponen' => $komponen, 'peringatan' => ['low_quality_test'],
                'catatan' => 'Mutu ATS/ERS D–F: hasil tidak dipakai untuk pemicu otomatis maupun pembanding longitudinal.',
            ], null, null, Hasil::MUTU_RENDAH);
        }

        $rz = (float) $x['RASIO_Z'];
        $fz = (float) $x['FEV1_Z'];
        $vz = (float) $x['FVC_Z'];

        [$kat, $tingkat, $prio] = match (true) {
            $rz < self::LLN_Z && $fz < -4.0  => ['Obstruksi berat', 4, Prioritas::TINGGI],
            $rz < self::LLN_Z && $fz < -2.5  => ['Obstruksi sedang', 3, Prioritas::TINGGI],
            $rz < self::LLN_Z                => ['Obstruksi ringan', 2, Prioritas::TINJAU],
            $fz < self::LLN_Z                => ['PRISm / kemungkinan restriksi', 2, Prioritas::TINJAU],
            $vz < self::LLN_Z                => ['FVC rendah — kemungkinan restriksi', 2, Prioritas::TINJAU],
            default                          => ['Dalam batas normal', 1, null],
        };

        $peringatan = [];
        $turun = null;
        if ($fev1Dasar !== null && isset($x['FEV1']) && $fev1Dasar > 0) {
            $turun = round(($fev1Dasar - $x['FEV1']) / $fev1Dasar * 100, 1);
            $komponen[] = ['k' => 'FEV1 vs baseline', 'nilai' => self::f($x['FEV1'], 2).' L vs '.self::f($fev1Dasar, 2).' L ('.($turun >= 0 ? '−' : '+').self::f(abs($turun), 1).' %)', 'poin' => null];
            if ($turun >= 15) {
                $peringatan[] = 'penurunan_fev1_longitudinal';
                $prio = Prioritas::tertinggi([$prio, Prioritas::TINJAU]);
                $tingkat = max($tingkat, 2);
            }
        }

        return Hasil::dihitung('SPIRO', $fz, $kat, $tingkat, $prio, [
            'komponen' => $komponen, 'peringatan' => $peringatan, 'turun_fev1' => $turun,
            'catatan' => 'LLN = z −1,645. Keparahan obstruksi dari FEV1 z: > −2,5 ringan · −2,5 s.d. −4 sedang · < −4 berat. Penurunan FEV1 ≥ 15 % dari baseline perlu ditinjau.',
        ]);
    }

    /* ═══════════ Audiometri: STS OSHA/NIOSH & notch 4 kHz ═══════════ */

    /** Ambang satu telinga dari observasi: [hz => dB]. */
    public static function ambang(array $x, string $sisi): array
    {
        $a = [];
        foreach (Observasi::FREKUENSI as $hz) {
            if (isset($x["AUD_{$sisi}_{$hz}"])) $a[$hz] = (float) $x["AUD_{$sisi}_{$hz}"];
        }

        return $a;
    }

    /** Notch akustik 4 kHz: ≥ 10 dB lebih buruk dari 1 atau 2 kHz DAN dari 8 kHz. */
    public static function notch(array $t): bool
    {
        if (!isset($t[4000], $t[8000]) || (!isset($t[1000]) && !isset($t[2000]))) return false;
        $rendah = min(array_filter([$t[1000] ?? null, $t[2000] ?? null], fn ($v) => $v !== null));

        return $t[4000] - $rendah >= 10 && $t[4000] - $t[8000] >= 10;
    }

    /**
     * @param array{K: array<int, float>, L: array<int, float>, tanggal?: string}|null $dasar audiogram baseline sah
     */
    public static function audiometri(array $x, ?array $dasar): array
    {
        $kanan = self::ambang($x, 'K');
        $kiri = self::ambang($x, 'L');

        $hilang = [];
        foreach (['K' => $kanan, 'L' => $kiri] as $s => $t) {
            foreach ([2000, 3000, 4000] as $hz) {
                if (!isset($t[$hz])) $hilang[] = "AUD_{$s}_{$hz}";
            }
        }
        if ($hilang !== []) return Hasil::tidakDihitung('AUDIO_STS', $hilang);

        if (($x['AUD_KALIBRASI'] ?? null) !== Observasi::YA) {
            return Hasil::dihitung('AUDIO_STS', null, 'Uji ulang — kalibrasi tidak valid', null, null, [
                'peringatan' => ['low_quality_test'],
                'catatan' => 'Audiometer tanpa kalibrasi valid: dikecualikan dari deteksi STS dan tidak menjadi baseline.',
            ], null, null, Hasil::MUTU_RENDAH);
        }

        $notch = ['K' => self::notch($kanan), 'L' => self::notch($kiri)];
        $adaNotch = $notch['K'] || $notch['L'];

        if ($dasar === null) {
            return Hasil::dihitung('AUDIO_STS', null, $adaNotch ? 'Baseline · notch 4 kHz' : 'Audiogram baseline', $adaNotch ? 2 : 1,
                $adaNotch ? Prioritas::TINJAU : null, [
                    'notch' => $notch, 'catatan' => 'Audiogram sah pertama menjadi baseline pembanding STS.',
                ], null, null, Hasil::BASELINE);
        }

        $pergeseran = [];
        $osha = false;
        $niosh = false;
        $komponen = [];
        foreach (['K' => [$kanan, 'Kanan'], 'L' => [$kiri, 'Kiri']] as $s => [$t, $nama]) {
            $b = $dasar[$s] ?? [];
            $rata = null;
            if (isset($b[2000], $b[3000], $b[4000])) {
                $rata = round((($t[2000] + $t[3000] + $t[4000]) - ($b[2000] + $b[3000] + $b[4000])) / 3, 1);
                if ($rata >= 10) $osha = true;
            }
            $maks = null;
            foreach ([500, 1000, 2000, 3000, 4000, 6000] as $hz) {
                if (isset($t[$hz], $b[$hz])) {
                    $geser = $t[$hz] - $b[$hz];
                    $maks = $maks === null ? $geser : max($maks, $geser);
                    if ($geser >= 15) $niosh = true;
                }
            }
            $pergeseran[$s] = ['rata_2_3_4' => $rata, 'maks' => $maks];
            $komponen[] = ['k' => "Telinga {$nama}", 'nilai' => 'rerata 2–3–4 kHz '.($rata === null ? '–' : ($rata >= 0 ? '+' : '').self::f($rata, 1)).' dB · maks '.($maks === null ? '–' : ($maks >= 0 ? '+' : '').self::f($maks, 0)).' dB'.($notch[$s] ? ' · notch 4 kHz' : ''), 'poin' => null];
        }

        [$kat, $tingkat, $prio] = match (true) {
            $osha     => ['STS OSHA (≥ 10 dB rerata 2–3–4 kHz)', 3, Prioritas::TINGGI],
            $niosh    => ['Peringatan dini NIOSH (≥ 15 dB) — uji ulang 30 hari', 2, Prioritas::TINJAU],
            $adaNotch => ['Notch 4 kHz — pertimbangkan evaluasi PAK', 2, Prioritas::TINJAU],
            default   => ['Tanpa pergeseran bermakna', 1, null],
        };

        $nilai = max(array_filter([$pergeseran['K']['rata_2_3_4'], $pergeseran['L']['rata_2_3_4']], fn ($v) => $v !== null) ?: [0]);

        return Hasil::dihitung('AUDIO_STS', $nilai, $kat, $tingkat, $prio, [
            'komponen' => $komponen, 'notch' => $notch, 'pergeseran' => $pergeseran, 'dasar' => $dasar['tanggal'] ?? null,
            'catatan' => 'Tanpa koreksi presbikusis (v1). Pergeseran NIOSH perlu dikonfirmasi uji ulang dalam 30 hari.',
        ]);
    }
}
