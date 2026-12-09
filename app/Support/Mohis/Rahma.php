<?php

namespace App\Support\Mohis;

/**
 * RAHMA_MATRIX v1.0 — Jakarta Cardiovascular Score × Sindrom Metabolik.
 *
 * Fungsi murni dan deterministik: tidak membaca basis data, tidak
 * menebak. Input yang wajib tetapi kosong menghasilkan `tidak_dihitung`
 * dengan daftar `hilang` — tidak pernah diimputasi diam-diam menjadi nol.
 *
 * Lima perbaikan atas berkas Excel lama dibakukan di sini:
 *  1. ringkasan memakai PRODUK matriks (1–2 Low, 3–4 Medium, 6 High,
 *     9 Critical), tidak dicampur rentang mentah JCS (−7..1);
 *  2. batas tanpa celah — LP ≥ 90/80, HDL < 40/50, TD ≥ 130/85 — dan
 *     usia/IMT di luar studi Kusmana 2002 memunculkan peringatan
 *     eksplisit sesuai kebijakan Clinical Governance;
 *  3–4. dihitung dari nilai klinis mentah, bukan poin dropdown;
 *  5. faktor ganda (TD dan DM/GDP yang masuk ke dua sumbu) diungkapkan
 *     sebagai bendera overlap.
 */
final class Rahma
{
    public const KEBIJAKAN_TIDAK_DIHITUNG = 'tidak_dihitung';
    public const KEBIJAKAN_CLAMP = 'clamp';

    public const KEBIJAKAN = [
        self::KEBIJAKAN_TIDAK_DIHITUNG => 'Tidak dihitung (not_calculable)',
        self::KEBIJAKAN_CLAMP => 'Dihitung dengan pita terdekat (clamping) + peringatan',
    ];

    /** [usia dari, sampai, poin] — Kusmana 2002. */
    public const POIN_USIA = [[25, 34, -4], [35, 39, -3], [40, 44, -2], [45, 49, 0], [50, 54, 1], [55, 59, 2], [60, 64, 3]];
    public const POIN_MEROKOK = ['TIDAK' => 0, 'BEKAS' => 3, 'AKTIF' => 4];
    public const POIN_AKTIVITAS = ['TIDAK_ADA' => 2, 'RINGAN' => 1, 'SEDANG' => 0, 'BERAT' => -3];
    public const POIN_DM = 2;

    public const BMI_MIN = 13.79;
    public const BMI_MAKS = 35.58;

    /** Peringatan baku (dipakai juga oleh uji dan halaman). */
    public const P_USIA = 'out_of_study_range_warning:usia';
    public const P_BMI_RENDAH = 'out_of_study_range_warning:bmi';
    public const P_BMI_KOHORT = 'BMI_OUT_OF_COHORT_RANGE';

    public const OVERLAP_TD = 'BLOOD_PRESSURE';
    public const OVERLAP_DM = 'DIABETES_GLUCOSE';

    public const KATEGORI = [1 => 'Low', 2 => 'Low', 3 => 'Medium', 4 => 'Medium', 6 => 'High', 9 => 'Critical'];
    public const TINGKAT = ['Low' => 1, 'Medium' => 2, 'High' => 3, 'Critical' => 4];
    public const PRIORITAS = ['Low' => Prioritas::RENDAH, 'Medium' => Prioritas::TINJAU, 'High' => Prioritas::TINGGI, 'Critical' => Prioritas::URGENT];

    public const SARAN = [
        'Low' => 'Promosi kesehatan rutin, edukasi berhenti merokok dan olahraga, MCU berkala tahunan.',
        'Medium' => 'Konseling gizi dan gaya hidup; pantau TD, GDP, dan lingkar perut tiap 3–6 bulan.',
        'High' => 'Review dokter perusahaan ≤ 7 hari, program penyakit kronis, kontrol lab/TD tiap 1–3 bulan, verifikasi beban kerja safety-critical.',
        'Critical' => 'Review klinis segera ≤ 48 jam: evaluasi menyeluruh, pertimbangkan EKG/treadmill/HbA1c/profil lipid/eGFR, rujuk bila perlu, dan asesmen kelayakan tersendiri oleh dokter.',
    ];

    /* ═══════════ Sumbu X — JCS ═══════════ */

    /** Kelas TD JCS 0–4: kategori tertinggi antara sistolik dan diastolik. */
    public static function kelasTd(float $sis, float $dia): int
    {
        $s = match (true) { $sis >= 180 => 4, $sis >= 160 => 3, $sis >= 140 => 2, $sis >= 130 => 1, default => 0 };
        $d = match (true) { $dia >= 110 => 4, $dia >= 100 => 3, $dia >= 90 => 2, $dia >= 85 => 1, default => 0 };

        return max($s, $d);
    }

    /** Poin IMT JCS; IMT dibulatkan dua desimal agar 25,995 tidak jatuh di celah 25,99–26,00. */
    public static function poinBmi(float $bmi): int
    {
        $b = round($bmi, 2);

        return $b >= 30.0 ? 2 : ($b >= 26.0 ? 1 : 0);
    }

    public static function poinUsia(int $usia): ?int
    {
        foreach (self::POIN_USIA as [$dari, $sampai, $poin]) {
            if ($usia >= $dari && $usia <= $sampai) return $poin;
        }

        return null;
    }

    public static function tierJcs(int $total): int
    {
        return $total <= 1 ? 1 : ($total <= 4 ? 2 : 3);
    }

    /**
     * @param array<string, mixed> $x  nilai baku per kode observasi
     * @param array{jk: ?string, usia: ?int, kebijakan?: string} $k
     */
    public static function jcs(array $x, array $k): array
    {
        $kebijakan = $k['kebijakan'] ?? self::KEBIJAKAN_TIDAK_DIHITUNG;
        $hilang = [];
        $peringatan = [];
        $komponen = [];
        $catatan = [];

        $jk = $k['jk'] ?? null;
        $usia = $k['usia'] ?? null;
        $bmi = $x['BMI'] ?? Klinis::bmi($x['TINGGI'] ?? null, $x['BERAT'] ?? null);

        if ($jk === null) $hilang[] = 'JENIS_KELAMIN';
        if ($usia === null) $hilang[] = 'USIA';
        foreach (['TD_SIS', 'TD_DIA', 'MEROKOK', 'AKTIVITAS'] as $wajib) {
            if (!isset($x[$wajib])) $hilang[] = $wajib;
        }
        if ($bmi === null) {
            if (!isset($x['TINGGI'])) $hilang[] = 'TINGGI';
            if (!isset($x['BERAT'])) $hilang[] = 'BERAT';
        }

        // DM: terdiagnosis, atau GDP ≥ 126 mg/dL, atau HbA1c ≥ 6,5 %.
        $dmLab = (isset($x['GDP']) && $x['GDP'] >= 126) || (isset($x['HBA1C']) && $x['HBA1C'] >= 6.5);
        $dm = ($x['DM'] ?? null) === Observasi::YA || $dmLab;
        if (!$dm && !isset($x['DM'])) $hilang[] = 'DM';

        $diLuar = false;
        if ($usia !== null && ($usia < 25 || $usia > 64)) {
            $peringatan[] = self::P_USIA;
            $diLuar = true;
        }
        if ($bmi !== null && round($bmi, 2) < self::BMI_MIN) {
            $peringatan[] = self::P_BMI_RENDAH;
            $diLuar = true;
        }
        if ($bmi !== null && round($bmi, 2) > self::BMI_MAKS) {
            $peringatan[] = self::P_BMI_KOHORT;
        }

        if ($hilang !== []) {
            return Hasil::tidakDihitung('JCS', $hilang, $peringatan);
        }
        if ($diLuar && $kebijakan !== self::KEBIJAKAN_CLAMP) {
            return Hasil::tidakDihitung('JCS', [], $peringatan, [
                'catatan' => 'Usia atau IMT di luar rentang studi Kusmana 2002. Kebijakan Clinical Governance saat ini: tidak dihitung.',
            ]);
        }

        $poinJk = $jk === 'L' ? 1 : 0;
        $komponen[] = ['k' => 'Jenis kelamin', 'nilai' => $jk === 'L' ? 'Laki-laki' : 'Perempuan', 'poin' => $poinJk];

        $poinUsia = self::poinUsia($usia) ?? ($usia < 25 ? -4 : 3);
        $komponen[] = ['k' => 'Usia', 'nilai' => $usia.' th'.(self::poinUsia($usia) === null ? ' (pita terdekat)' : ''), 'poin' => $poinUsia];

        $kelas = self::kelasTd((float) $x['TD_SIS'], (float) $x['TD_DIA']);
        $komponen[] = ['k' => 'Tekanan darah', 'nilai' => self::td($x['TD_SIS'], $x['TD_DIA']).' mmHg', 'poin' => $kelas];

        $poinBmi = self::poinBmi($bmi);
        $komponen[] = ['k' => 'IMT', 'nilai' => number_format($bmi, 2, ',', '.').' kg/m²'.(round($bmi, 2) > self::BMI_MAKS ? ' (di atas kohort)' : ''), 'poin' => $poinBmi];

        $poinRokok = self::POIN_MEROKOK[$x['MEROKOK']] ?? 0;
        $komponen[] = ['k' => 'Merokok', 'nilai' => Observasi::MEROKOK[$x['MEROKOK']] ?? $x['MEROKOK'], 'poin' => $poinRokok];

        $poinDm = $dm ? self::POIN_DM : 0;
        $komponen[] = ['k' => 'Diabetes melitus', 'nilai' => $dm ? (($x['DM'] ?? null) === Observasi::YA ? 'Ya (terdiagnosis)' : 'Ya (kriteria lab)') : 'Tidak', 'poin' => $poinDm];
        if ($dm && ($x['DM'] ?? null) !== Observasi::YA) {
            $catatan[] = 'GDP ≥ 126 mg/dL atau HbA1c ≥ 6,5 % dihitung sebagai DM untuk JCS; diagnosis tetap ditegakkan dokter.';
        }

        $poinAkt = self::POIN_AKTIVITAS[$x['AKTIVITAS']] ?? 0;
        $komponen[] = ['k' => 'Aktivitas fisik', 'nilai' => Observasi::AKTIVITAS[$x['AKTIVITAS']] ?? $x['AKTIVITAS'], 'poin' => $poinAkt];

        $total = $poinJk + $poinUsia + $kelas + $poinBmi + $poinRokok + $poinDm + $poinAkt;
        $tier = self::tierJcs($total);
        if ($diLuar) $catatan[] = 'Dihitung dengan pita terdekat sesuai kebijakan clamping — tafsirkan dengan hati-hati.';

        return Hasil::dihitung('JCS', $total, ['', 'Risiko rendah (<10%)', 'Risiko sedang (10–20%)', 'Risiko tinggi (>20%)'][$tier], $tier, null, [
            'komponen' => $komponen, 'peringatan' => $peringatan, 'catatan' => implode(' ', $catatan),
            'td_poin' => $kelas, 'dm_poin' => $poinDm,
        ], $tier);
    }

    /* ═══════════ Sumbu Y — Sindrom Metabolik ═══════════ */

    public static function tierMets(int $kriteria, bool $lp): int
    {
        return $kriteria >= 3 ? 3 : ($lp ? 2 : 1);
    }

    /** @param array<string, mixed> $x */
    public static function mets(array $x, array $k): array
    {
        $jk = $k['jk'] ?? null;
        $hilang = [];
        $catatan = [];

        $terapiHt = ($x['TERAPI_HT'] ?? null) === Observasi::YA;
        $terapiLipid = ($x['TERAPI_LIPID'] ?? null) === Observasi::YA;
        $dm = ($x['DM'] ?? null) === Observasi::YA;

        if ($jk === null) $hilang[] = 'JENIS_KELAMIN';
        if (!isset($x['LP'])) $hilang[] = 'LP';
        if (!isset($x['HDL'])) $hilang[] = 'HDL';
        if (!$terapiLipid && !isset($x['TG'])) $hilang[] = 'TG';
        if (!$terapiHt && (!isset($x['TD_SIS']) || !isset($x['TD_DIA']))) {
            if (!isset($x['TD_SIS'])) $hilang[] = 'TD_SIS';
            if (!isset($x['TD_DIA'])) $hilang[] = 'TD_DIA';
        }
        if (!$dm && !isset($x['GDP'])) $hilang[] = 'GDP';

        if ($hilang !== []) return Hasil::tidakDihitung('METS', $hilang);

        if (!isset($x['TERAPI_HT'])) $catatan[] = 'Terapi antihipertensi tidak tercatat — dianggap tidak dalam terapi.';
        if (!isset($x['TERAPI_LIPID'])) $catatan[] = 'Terapi lipid tidak tercatat — dianggap tidak dalam terapi.';

        $pria = $jk === 'L';
        $lp = $x['LP'] >= ($pria ? 90 : 80);
        $tg = $terapiLipid || $x['TG'] >= 150;
        $hdl = $x['HDL'] < ($pria ? 40 : 50);
        $td = $terapiHt || (isset($x['TD_SIS']) && ($x['TD_SIS'] >= 130 || $x['TD_DIA'] >= 85));
        $gdp = $dm || $x['GDP'] >= 100;

        $komponen = [
            ['k' => 'Lingkar perut', 'nilai' => self::angka($x['LP'], 1).' cm (≥ '.($pria ? 90 : 80).')', 'poin' => (int) $lp],
            ['k' => 'Trigliserida', 'nilai' => $terapiLipid && !isset($x['TG']) ? 'dalam terapi' : self::angka($x['TG'], 0).' mg/dL (≥ 150)'.($terapiLipid ? ' · terapi' : ''), 'poin' => (int) $tg],
            ['k' => 'HDL', 'nilai' => self::angka($x['HDL'], 0).' mg/dL (< '.($pria ? 40 : 50).')', 'poin' => (int) $hdl],
            ['k' => 'Tekanan darah', 'nilai' => (isset($x['TD_SIS'], $x['TD_DIA']) ? self::td($x['TD_SIS'], $x['TD_DIA']).' mmHg (≥ 130/85)' : 'tidak diukur').($terapiHt ? ' · terapi' : ''), 'poin' => (int) $td],
            ['k' => 'Gula darah puasa', 'nilai' => (isset($x['GDP']) ? self::angka($x['GDP'], 0).' mg/dL (≥ 100)' : 'DM terdiagnosis').($dm && isset($x['GDP']) ? ' · DM' : ''), 'poin' => (int) $gdp],
        ];
        $n = (int) $lp + (int) $tg + (int) $hdl + (int) $td + (int) $gdp;
        $tier = self::tierMets($n, $lp);

        $label = match ($tier) {
            1 => 'Non-MetS tanpa obesitas sentral',
            2 => 'Obesitas sentral / risiko metabolik dini',
            3 => 'Memenuhi kriteria sindrom metabolik',
        };

        return Hasil::dihitung('METS', $n, $label, $tier, null, [
            'komponen' => $komponen, 'catatan' => implode(' ', $catatan), 'td' => $td, 'gdp' => $gdp, 'lp' => $lp,
        ], null, $tier);
    }

    /* ═══════════ Matriks 3×3 ═══════════ */

    public static function kategori(int $produk): string
    {
        return self::KATEGORI[$produk] ?? throw new \InvalidArgumentException("Produk RAHMA {$produk} tidak ada di matriks 3×3.");
    }

    public static function matriks(array $jcs, array $mets): array
    {
        if ($jcs['status'] !== Hasil::DIHITUNG || $mets['status'] !== Hasil::DIHITUNG) {
            return Hasil::tidakDihitung('RAHMA',
                array_merge($jcs['rincian']['hilang'] ?? [], $mets['rincian']['hilang'] ?? []),
                array_merge($jcs['rincian']['peringatan'] ?? [], $mets['rincian']['peringatan'] ?? []),
                ['catatan' => 'RAHMA butuh kedua sumbu: '.($jcs['status'] !== Hasil::DIHITUNG ? 'JCS ' : '').($mets['status'] !== Hasil::DIHITUNG ? 'MetS ' : '').'belum dapat dihitung.'],
            );
        }

        $x = (int) $jcs['tingkat'];
        $y = (int) $mets['tingkat'];
        $produk = $x * $y;
        $kat = self::kategori($produk);

        $overlap = [];
        if (($jcs['rincian']['td_poin'] ?? 0) > 0 && ($mets['rincian']['td'] ?? false)) $overlap[] = self::OVERLAP_TD;
        if (($jcs['rincian']['dm_poin'] ?? 0) > 0 && ($mets['rincian']['gdp'] ?? false)) $overlap[] = self::OVERLAP_DM;

        return Hasil::dihitung('RAHMA', $produk, $kat, self::TINGKAT[$kat], self::PRIORITAS[$kat], [
            'komponen' => [
                ['k' => 'Tier JCS (sumbu X)', 'nilai' => 'Σ '.$jcs['nilai'], 'poin' => $x],
                ['k' => 'Tier MetS (sumbu Y)', 'nilai' => $mets['nilai'].' kriteria', 'poin' => $y],
                ['k' => 'Produk matriks', 'nilai' => $x.' × '.$y, 'poin' => $produk],
            ],
            'overlap' => $overlap,
            'peringatan' => $jcs['rincian']['peringatan'] ?? [],
            'saran' => self::SARAN[$kat],
            'catatan' => 'Matriks operasional perusahaan, bukan probabilitas penyakit dan bukan dasar status kelayakan.',
        ], $x, $y);
    }

    /** Ketiganya sekaligus. */
    public static function hitung(array $x, array $k): array
    {
        $jcs = self::jcs($x, $k);
        $mets = self::mets($x, $k);

        return ['JCS' => $jcs, 'METS' => $mets, 'RAHMA' => self::matriks($jcs, $mets)];
    }

    private static function td(float|int $s, float|int $d): string
    {
        return (int) round((float) $s).'/'.(int) round((float) $d);
    }

    private static function angka(float|int $v, int $des): string
    {
        return number_format((float) $v, $des, ',', '.');
    }
}
