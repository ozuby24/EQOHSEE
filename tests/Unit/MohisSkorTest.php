<?php

namespace Tests\Unit;

use App\Support\Mohis\{Hasil, Klinis, Observasi, Penilai, Prioritas, Privasi, Rahma};
use PHPUnit\Framework\TestCase;

/**
 * Mesin skor MOHIS — tanpa basis data.
 *
 * Yang dijaga: RAHMA 3×3 (JCS × sindrom metabolik) beserta kebijakan
 * usia di luar rentang studi; observasi hilang yang tidak pernah
 * ditebak; audiometri STS terhadap baseline (pernah tidak dinilai sama
 * sekali karena pemicunya terbaca kosong — ujinya ada di sini);
 * spirometri berbasis LLN beserta mutu uji dan penurunan FEV1; CKD-EPI
 * 2021 dan KDIGO; FIB-4 dengan rentang usianya; STOP-BANG dan ESS yang
 * menaikkan prioritas bagi jabatan kritis; pembakuan satuan; serta
 * supresi sel kecil primer dan sekunder.
 */
class MohisSkorTest extends TestCase
{
    /** Ambang 500 Hz–8 kHz satu pemeriksaan menjadi observasi AUD_*. */
    private function audio(array $ambang, string $kalibrasi = 'YA'): array
    {
        $x = ['AUD_KALIBRASI' => $kalibrasi];
        foreach ($ambang as $sisi => $hz) {
            foreach ($hz as $f => $db) $x["AUD_{$sisi}_{$f}"] = (float) $db;
        }

        return $x;
    }

    private const DASAR = [
        'K' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 20, 4000 => 25, 6000 => 30, 8000 => 25],
        'L' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 20, 4000 => 25, 6000 => 25, 8000 => 20],
    ];

    private const PRIA_45 = ['jk' => 'L', 'usia' => 45, 'kritis' => false];

    /** Profil metabolik pria 52 tahun perokok aktif — sel kanan atas matriks. */
    private const BERAT = [
        'TD_SIS' => 150.0, 'TD_DIA' => 95.0, 'TINGGI' => 170.0, 'BERAT' => 82.0, 'LP' => 98.0, 'TG' => 180.0, 'HDL' => 35.0,
        'GDP' => 105.0, 'MEROKOK' => 'AKTIF', 'AKTIVITAS' => 'RINGAN', 'DM' => 'TIDAK',
    ];

    public function test_rahma_menggabungkan_jcs_dan_sindrom_metabolik_ke_matriks_tiga_kali_tiga(): void
    {
        $h = Rahma::hitung(self::BERAT, ['jk' => 'L', 'usia' => 52]);
        $this->assertSame([Hasil::DIHITUNG, 10, 3], [$h['JCS']['status'], (int) $h['JCS']['nilai'], $h['JCS']['sumbu_x']]);
        $this->assertSame([Hasil::DIHITUNG, 5, 3], [$h['METS']['status'], (int) $h['METS']['nilai'], $h['METS']['sumbu_y']]);
        $this->assertSame(['Critical', 9, 3, 3, Prioritas::URGENT],
            [$h['RAHMA']['kategori'], (int) $h['RAHMA']['nilai'], $h['RAHMA']['sumbu_x'], $h['RAHMA']['sumbu_y'], $h['RAHMA']['prioritas']]);

        // Perempuan 30 tahun dengan nilai normal: sel kiri bawah.
        $rendah = ['TD_SIS' => 110.0, 'TD_DIA' => 70.0, 'TINGGI' => 158.0, 'BERAT' => 52.0, 'LP' => 72.0, 'TG' => 90.0, 'HDL' => 60.0,
            'GDP' => 85.0, 'MEROKOK' => 'TIDAK', 'AKTIVITAS' => 'SEDANG', 'DM' => 'TIDAK'];
        $h = Rahma::hitung($rendah, ['jk' => 'P', 'usia' => 30]);
        $this->assertSame(['Low', 1, Prioritas::RENDAH], [$h['RAHMA']['kategori'], (int) $h['RAHMA']['nilai'], $h['RAHMA']['prioritas']]);
        $this->assertFalse(Prioritas::perluTugas($h['RAHMA']['prioritas']), 'kategori Low tidak membuka tugas tindak lanjut');

        // Pria 45 tahun, overweight dengan obesitas sentral: JCS menengah × satu kriteria MetS.
        $sedang = ['TD_SIS' => 128.0, 'TD_DIA' => 82.0, 'TINGGI' => 170.0, 'BERAT' => 78.0, 'LP' => 92.0, 'TG' => 120.0, 'HDL' => 45.0,
            'GDP' => 95.0, 'MEROKOK' => 'TIDAK', 'AKTIVITAS' => 'RINGAN', 'DM' => 'TIDAK'];
        $h = Rahma::hitung($sedang, ['jk' => 'L', 'usia' => 45]);
        $this->assertSame(['Medium', 4, 2, 2, Prioritas::TINJAU],
            [$h['RAHMA']['kategori'], (int) $h['RAHMA']['nilai'], $h['RAHMA']['sumbu_x'], $h['RAHMA']['sumbu_y'], $h['RAHMA']['prioritas']]);
    }

    public function test_usia_di_luar_rentang_studi_mengikuti_kebijakan_dan_observasi_hilang_tidak_ditebak(): void
    {
        // Bawaan: tidak dihitung, dengan peringatan yang menyebut sebabnya.
        $h = Rahma::hitung(self::BERAT, ['jk' => 'L', 'usia' => 22]);
        $this->assertSame(Hasil::TIDAK_DIHITUNG, $h['RAHMA']['status']);
        $this->assertSame(Hasil::TIDAK_DIHITUNG, $h['JCS']['status']);
        $this->assertContains('out_of_study_range_warning:usia', $h['RAHMA']['rincian']['peringatan']);
        $this->assertNull($h['RAHMA']['prioritas']);

        // Kebijakan clamp: tetap dihitung, peringatannya ikut tersimpan.
        $h = Rahma::hitung(self::BERAT, ['jk' => 'L', 'usia' => 22, 'kebijakan' => Rahma::KEBIJAKAN_CLAMP]);
        $this->assertSame([Hasil::DIHITUNG, 'Critical'], [$h['RAHMA']['status'], $h['RAHMA']['kategori']]);
        $this->assertContains('out_of_study_range_warning:usia', $h['JCS']['rincian']['peringatan']);

        // HDL belum ada: RAHMA dan MetS tidak dihitung — tidak pernah diisi nilai rekaan.
        $tanpa = self::BERAT;
        unset($tanpa['HDL']);
        $h = Rahma::hitung($tanpa, ['jk' => 'L', 'usia' => 52]);
        $this->assertSame([Hasil::TIDAK_DIHITUNG, Hasil::TIDAK_DIHITUNG], [$h['RAHMA']['status'], $h['METS']['status']]);
        $this->assertSame(['HDL'], $h['RAHMA']['rincian']['hilang']);
        $this->assertSame(Hasil::DIHITUNG, $h['JCS']['status'], 'JCS tidak memakai HDL');
    }

    public function test_audiometri_sts_dinilai_terhadap_baseline(): void
    {
        $dasar = self::DASAR + ['tanggal' => '2024-01-10'];
        $akhir = [
            'K' => [500 => 10, 1000 => 10, 2000 => 25, 3000 => 35, 4000 => 45, 6000 => 45, 8000 => 35],
            'L' => [500 => 10, 1000 => 10, 2000 => 25, 3000 => 30, 4000 => 40, 6000 => 35, 8000 => 30],
        ];

        // Regresi: skor ini dulu tidak pernah muncul sama sekali.
        $h = Penilai::nilai($this->audio($akhir), self::PRIA_45 + ['audio_dasar' => $dasar]);
        $this->assertArrayHasKey('AUDIO_STS', $h, 'audiogram lengkap harus selalu dinilai');
        $this->assertSame([Hasil::DIHITUNG, 15.0, Prioritas::TINGGI],
            [$h['AUDIO_STS']['status'], (float) $h['AUDIO_STS']['nilai'], $h['AUDIO_STS']['prioritas']]);
        $this->assertStringContainsString('OSHA', $h['AUDIO_STS']['kategori']);

        // Peringatan dini NIOSH: +15 dB di 4 kHz satu telinga, rerata belum 10 dB.
        $niosh = self::DASAR;
        $niosh['L'][4000] += 15;
        $niosh['L'][3000] += 5;
        $h = Penilai::nilai($this->audio($niosh), self::PRIA_45 + ['audio_dasar' => $dasar]);
        $this->assertSame(Prioritas::TINJAU, $h['AUDIO_STS']['prioritas']);
        $this->assertStringContainsString('NIOSH', $h['AUDIO_STS']['kategori']);

        // Takik 4 kHz tanpa pergeseran bermakna tetap ditinjau.
        $takik = ['K' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 25, 4000 => 35, 6000 => 30, 8000 => 20], 'L' => self::DASAR['L']];
        $awalTakik = ['K' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 20, 4000 => 25, 6000 => 25, 8000 => 20],
            'L' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 15, 4000 => 20, 6000 => 20, 8000 => 15], 'tanggal' => '2024-01-10'];
        $h = Penilai::nilai($this->audio($takik), self::PRIA_45 + ['audio_dasar' => $awalTakik]);
        $this->assertSame(Prioritas::TINJAU, $h['AUDIO_STS']['prioritas']);
        $this->assertStringContainsString('Notch', $h['AUDIO_STS']['kategori']);

        // Sama dengan baseline: dihitung, tanpa prioritas.
        $h = Penilai::nilai($this->audio(self::DASAR), self::PRIA_45 + ['audio_dasar' => $dasar]);
        $this->assertSame([Hasil::DIHITUNG, null], [$h['AUDIO_STS']['status'], $h['AUDIO_STS']['prioritas']]);

        // Belum ada baseline: audiogram ini menjadi baseline; takiknya tetap ditinjau.
        $h = Penilai::nilai($this->audio($akhir), self::PRIA_45);
        $this->assertSame([Hasil::BASELINE, Prioritas::TINJAU], [$h['AUDIO_STS']['status'], $h['AUDIO_STS']['prioritas']]);
        $this->assertTrue(Hasil::memicu($h['AUDIO_STS']));

        // Audiometer tanpa kalibrasi sah: uji ulang, bukan pergeseran.
        $h = Penilai::nilai($this->audio($akhir, 'TIDAK'), self::PRIA_45 + ['audio_dasar' => $dasar]);
        $this->assertSame([Hasil::MUTU_RENDAH, null], [$h['AUDIO_STS']['status'], $h['AUDIO_STS']['prioritas']]);

        // Frekuensi 3 kHz satu telinga hilang: tidak dihitung.
        $kurang = $this->audio($akhir);
        unset($kurang['AUD_L_3000']);
        $h = Penilai::nilai($kurang, self::PRIA_45 + ['audio_dasar' => $dasar]);
        $this->assertSame(Hasil::TIDAK_DIHITUNG, $h['AUDIO_STS']['status']);

        // Kolom impor 4 kHz terburuk bukan audiogram: tidak memicu STS.
        $this->assertArrayNotHasKey('AUDIO_STS', Penilai::nilai(['AUD_4K_MAKS' => 45.0], self::PRIA_45));
    }

    public function test_spirometri_memakai_lln_mutu_uji_dan_penurunan_fev1(): void
    {
        $spiro = fn (float $fev1z, float $fvcz, float $rasioz, string $mutu = 'A', array $lain = []) => Penilai::nilai(
            ['FEV1_Z' => $fev1z, 'FVC_Z' => $fvcz, 'RASIO_Z' => $rasioz, 'SPIRO_MUTU' => $mutu] + $lain,
            self::PRIA_45 + ['fev1_dasar' => $lain['_dasar'] ?? null])['SPIRO'];

        $this->assertSame(['Obstruksi sedang', Prioritas::TINGGI], [$spiro(-2.64, -1.2, -2.31)['kategori'], $spiro(-2.64, -1.2, -2.31)['prioritas']]);
        $this->assertSame(['Obstruksi berat', Prioritas::TINGGI], [$spiro(-4.2, -2.0, -3.1)['kategori'], $spiro(-4.2, -2.0, -3.1)['prioritas']]);
        $this->assertSame(['Obstruksi ringan', Prioritas::TINJAU], [$spiro(-1.35, -0.42, -1.95)['kategori'], $spiro(-1.35, -0.42, -1.95)['prioritas']]);
        $this->assertSame(Prioritas::TINJAU, $spiro(-1.9, -1.8, -0.3)['prioritas'], 'PRISm: rasio normal, FEV1 dan FVC di bawah LLN');
        $this->assertStringContainsString('PRISm', $spiro(-1.9, -1.8, -0.3)['kategori']);
        $this->assertSame([Hasil::DIHITUNG, null], [$spiro(-0.4, -0.3, -0.2)['status'], $spiro(-0.4, -0.3, -0.2)['prioritas']]);

        // Mutu D: diulang, angkanya tidak dipakai.
        $this->assertSame([Hasil::MUTU_RENDAH, null], [$spiro(-2.64, -1.2, -2.31, 'D')['status'], $spiro(-2.64, -1.2, -2.31, 'D')['prioritas']]);

        // FEV1 turun 17% dari baseline walau z-score masih normal: ditinjau.
        $turun = Penilai::nilai(['FEV1_Z' => -0.4, 'FVC_Z' => -0.3, 'RASIO_Z' => -0.2, 'SPIRO_MUTU' => 'A', 'FEV1' => 3.0], self::PRIA_45 + ['fev1_dasar' => 3.6]);
        $this->assertSame(Prioritas::TINJAU, $turun['SPIRO']['prioritas']);
    }

    public function test_ginjal_ckd_epi_2021_dan_kdigo(): void
    {
        $this->assertSame(51.3, Klinis::egfr(1.58, 55, false));
        $this->assertSame(8.3, Klinis::egfr(7.0, 60, false));
        $this->assertSame(112.1, Klinis::egfr(0.7, 40, true));

        // G3a tanpa UACR: CKD-EPI sendiri yang membawa prioritas tinjau.
        $h = Penilai::nilai(['KREATININ' => 1.58], ['jk' => 'L', 'usia' => 55]);
        $this->assertStringStartsWith('G3a', $h['CKD_EPI']['kategori']);
        $this->assertSame(Prioritas::TINJAU, $h['CKD_EPI']['prioritas']);
        $this->assertSame(Hasil::TIDAK_DIHITUNG, $h['KDIGO']['status']);

        // Dengan albuminuria A2: KDIGO risiko tinggi yang memimpin, prioritas tidak dihitung dua kali.
        $h = Penilai::nilai(['KREATININ' => 1.58, 'UACR' => 86.0], ['jk' => 'L', 'usia' => 55]);
        $this->assertSame(['G3a·A2 — Risiko tinggi', Prioritas::TINGGI], [$h['KDIGO']['kategori'], $h['KDIGO']['prioritas']]);
        $this->assertNull($h['CKD_EPI']['prioritas']);

        $h = Penilai::nilai(['KREATININ' => 7.0], ['jk' => 'L', 'usia' => 60]);
        $this->assertSame(Prioritas::URGENT, $h['CKD_EPI']['prioritas']);
        $this->assertStringStartsWith('G5', $h['CKD_EPI']['kategori']);

        $h = Penilai::nilai(['KREATININ' => 0.9, 'UACR' => 12.0], ['jk' => 'L', 'usia' => 40]);
        $this->assertSame([null, null], [$h['CKD_EPI']['prioritas'], $h['KDIGO']['prioritas']]);
    }

    public function test_fib4_dengan_rentang_usianya(): void
    {
        $tinggi = Klinis::fib4(['AST' => 58.0, 'ALT' => 41.0, 'TROMBOSIT' => 138.0], 50);
        $this->assertSame([3.28, Prioritas::TINGGI], [(float) $tinggi['nilai'], $tinggi['prioritas']]);

        $h = Penilai::nilai(['AST' => 30.0, 'ALT' => 25.0, 'TROMBOSIT' => 200.0], ['jk' => 'L', 'usia' => 45]);
        $this->assertSame([1.35, Prioritas::TINJAU], [(float) $h['FIB4']['nilai'], $h['FIB4']['prioritas']]);

        // Di bawah 35 tahun FIB-4 tidak tervalidasi: nilainya terlihat, kategorinya tidak.
        $h = Penilai::nilai(['AST' => 30.0, 'ALT' => 25.0, 'TROMBOSIT' => 200.0], ['jk' => 'L', 'usia' => 30]);
        $this->assertSame([Hasil::DI_LUAR_RENTANG, null, null], [$h['FIB4']['status'], $h['FIB4']['kategori'], $h['FIB4']['prioritas']]);
    }

    public function test_stop_bang_dan_ess_lebih_mendesak_bagi_jabatan_kritis(): void
    {
        $p = fn (string $kode, float $n, bool $kritis) => Penilai::nilai([$kode => $n], ['jk' => 'L', 'usia' => 45, 'kritis' => $kritis])[$kode]['prioritas'];

        $this->assertSame(Prioritas::URGENT, $p('STOP_BANG', 6, true));
        $this->assertSame(Prioritas::TINGGI, $p('STOP_BANG', 5, true));
        $this->assertSame(Prioritas::TINJAU, $p('STOP_BANG', 5, false));
        $this->assertNull($p('STOP_BANG', 3, true));

        $this->assertSame(Prioritas::URGENT, $p('ESS', 17, true));
        $this->assertSame(Prioritas::TINGGI, $p('ESS', 12, true));
        $this->assertSame(Prioritas::TINJAU, $p('ESS', 12, false));
        $this->assertNull($p('ESS', 8, true));
    }

    public function test_satuan_dibakukan_dan_yang_tidak_dikenal_ditolak(): void
    {
        $this->assertSame(['ok' => true, 'nilai' => 99.088, 'teks' => null, 'satuan' => 'mg/dL'], Observasi::baku('GDP', '5,5', 'mmol/l'));
        $this->assertSame(38.67, Observasi::baku('HDL', '1', 'MMOL / L')['nilai']);
        $this->assertSame(1.5837, Observasi::baku('KREATININ', '140', 'µmol/L')['nilai']);
        $this->assertSame([6.9995, '%'], [Observasi::baku('HBA1C', '53', 'mmol/mol')['nilai'], Observasi::baku('HBA1C', '53', 'mmol/mol')['satuan']]);

        // Satuan tanpa aturan konversi tidak pernah dianggap satuan baku.
        $tg = Observasi::baku('TG', '1.5', 'g/L');
        $this->assertFalse($tg['ok']);
        $this->assertStringContainsString('g/L', $tg['galat']);

        $this->assertFalse(Observasi::baku('TD_SIS', '400')['ok'], 'di luar rentang yang masuk akal');
        $this->assertSame('AKTIF', Observasi::baku('MEROKOK', 'smoker')['teks']);
        $this->assertSame('YA', Observasi::baku('DM', 'yes')['teks']);
    }

    public function test_supresi_sel_kecil_primer_dan_sekunder(): void
    {
        // Satu departemen kecil tersupresi → departemen terkecil berikutnya ikut, nol tidak dihitung.
        $this->assertSame(['A' => false, 'B' => true, 'C' => true, 'D' => false], Privasi::kelompok(['A' => 12, 'B' => 3, 'C' => 7, 'D' => 0], 5));
        $this->assertSame(['A' => false, 'B' => false], Privasi::kelompok(['A' => 12, 'B' => 9], 5));
        // Ambang tidak pernah turun di bawah minimum.
        $this->assertSame(['A' => false, 'B' => true, 'C' => true], Privasi::kelompok(['A' => 30, 'B' => 4, 'C' => 6], 2));
        $this->assertSame(5, Privasi::ambang(3));

        // Sel: disamarkan bagi non-klinis, terbuka bagi tenaga kesehatan.
        $this->assertSame([null, 3, 5, 0], [Privasi::sel(3, 5, false), Privasi::sel(3, 5, true), Privasi::sel(5, 5, false), Privasi::sel(0, 5, false)]);

        // Tabulasi berjenjang: tidak ada sel tertutup yang dapat dihitung ulang dari total yang tampil.
        $r = Privasi::berjenjang(['Low' => ['a' => 9, 'b' => 2], 'High' => ['a' => 3, 'b' => 0], 'Medium' => ['a' => 8, 'b' => 7]], 5, false);
        foreach ($r['sel'] as $k => $isi) {
            foreach ($isi as $v) $this->assertTrue($v === null || $v === 0 || $v >= 5);
            if ($r['kelompok'][$k] === null) {
                // Kelompok tertutup menutup semua sel positifnya.
                $this->assertSame([], array_filter($isi, fn ($v) => $v !== null && $v > 0), "kelompok {$k} tertutup tetapi selnya terbuka");
            } else {
                $this->assertNotCount(1, array_filter($isi, fn ($v) => $v === null), "kelompok {$k}: satu sel tertutup sendirian dapat dihitung dari totalnya");
            }
        }
        $this->assertNotCount(1, array_filter($r['kelompok'], fn ($v) => $v === null));
        $this->assertSame(['a' => 8, 'b' => 7], $r['sel']['Medium']);

        $this->assertSame(Prioritas::URGENT, Prioritas::tertinggi([null, Prioritas::TINJAU, Prioritas::URGENT, Prioritas::RENDAH]));
        $this->assertNull(Prioritas::tertinggi([null]));
    }
}
