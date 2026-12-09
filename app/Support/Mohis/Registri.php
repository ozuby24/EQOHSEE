<?php

namespace App\Support\Mohis;

/**
 * Registri definisi skor — versi, status tata kelola, dan acuannya.
 *
 * Hanya definisi berstatus `aktif` yang dihitung mesin. Definisi `draf`
 * (menunggu validasi dan persetujuan Clinical Governance) tampil di
 * halaman Pengaturan tetapi TIDAK PERNAH dihitung pada data produksi
 * (ST-18). Mengubah rumus berarti menaikkan versi di sini: hasil lama
 * tersimpan dengan versi lamanya dan tidak ikut berubah (ST-07).
 */
final class Registri
{
    public const AKTIF = 'aktif';
    public const DRAF = 'draf';

    /** @var array<string, array{nama: string, versi: string, status: string, domain: string, acuan: string, kelas: string}> */
    public const SKOR = [
        'RAHMA'      => ['nama' => 'RAHMA Matrix 3×3', 'versi' => 'v1.0', 'status' => self::AKTIF, 'domain' => 'Kardiometabolik',
            'acuan' => 'Matriks operasional perusahaan: JCS × MetS', 'kelas' => Rahma::class],
        'JCS'        => ['nama' => 'Jakarta Cardiovascular Score', 'versi' => 'KUSMANA_2002', 'status' => self::AKTIF, 'domain' => 'Kardiometabolik',
            'acuan' => 'Kusmana D., Med J Indones 2002;11:230–41', 'kelas' => Rahma::class],
        'METS'       => ['nama' => 'Sindrom Metabolik', 'versi' => 'IDF_ATP3_ASIA', 'status' => self::AKTIF, 'domain' => 'Kardiometabolik',
            'acuan' => 'Harmonized IDF/NCEP ATP III, cut-off Asia', 'kelas' => Rahma::class],
        'BMI'        => ['nama' => 'IMT Asia-Pasifik', 'versi' => 'WHO_WPRO_2000', 'status' => self::AKTIF, 'domain' => 'Metabolik',
            'acuan' => 'WHO WPRO 2000', 'kelas' => Klinis::class],
        'WHTR'       => ['nama' => 'Rasio lingkar perut–tinggi', 'versi' => 'v1', 'status' => self::AKTIF, 'domain' => 'Metabolik',
            'acuan' => 'Ashwell 2012, ambang 0,50', 'kelas' => Klinis::class],
        'FIB4'       => ['nama' => 'FIB-4 Index', 'versi' => 'STERLING_2006', 'status' => self::AKTIF, 'domain' => 'Hati (MASLD)',
            'acuan' => 'Sterling 2006; ambang EASL/AASLD', 'kelas' => Klinis::class],
        'CKD_EPI'    => ['nama' => 'eGFR CKD-EPI', 'versi' => '2021_RACE_FREE', 'status' => self::AKTIF, 'domain' => 'Ginjal',
            'acuan' => 'Inker et al., NEJM 2021', 'kelas' => Klinis::class],
        'KDIGO'      => ['nama' => 'Peta risiko KDIGO', 'versi' => 'G1-5xA1-3', 'status' => self::AKTIF, 'domain' => 'Ginjal',
            'acuan' => 'KDIGO CKD Guideline', 'kelas' => Klinis::class],
        'STOP_BANG'  => ['nama' => 'STOP-BANG', 'versi' => 'CHUNG_2008', 'status' => self::AKTIF, 'domain' => 'Kelelahan & tidur',
            'acuan' => 'Chung et al., Anesthesiology 2008', 'kelas' => Klinis::class],
        'ESS'        => ['nama' => 'Epworth Sleepiness Scale', 'versi' => 'JOHNS_1991', 'status' => self::AKTIF, 'domain' => 'Kelelahan & tidur',
            'acuan' => 'Johns, Sleep 1991', 'kelas' => Klinis::class],
        'SPIRO'      => ['nama' => 'Spirometri z-score/LLN', 'versi' => 'ATS_ERS_2022', 'status' => self::AKTIF, 'domain' => 'Pernapasan',
            'acuan' => 'ATS/ERS 2022 interpretive strategies, GLI', 'kelas' => Klinis::class],
        'AUDIO_STS'  => ['nama' => 'Audiometri STS', 'versi' => 'OSHA_NIOSH_v1', 'status' => self::AKTIF, 'domain' => 'Pendengaran',
            'acuan' => 'OSHA 29 CFR 1910.95; NIOSH 98-126', 'kelas' => Klinis::class],

        'WHO_CVD'    => ['nama' => 'WHO CVD Risk Chart', 'versi' => '2019_SEAR', 'status' => self::DRAF, 'domain' => 'Kardiometabolik',
            'acuan' => 'WHO CVD Risk Chart Working Group 2019', 'kelas' => ''],
        'FRAMINGHAM' => ['nama' => 'Framingham General CVD', 'versi' => '2008', 'status' => self::DRAF, 'domain' => 'Kardiometabolik',
            'acuan' => "D'Agostino et al., Circulation 2008", 'kelas' => ''],
        'FINDRISC'   => ['nama' => 'FINDRISC', 'versi' => 'v1', 'status' => self::DRAF, 'domain' => 'Metabolik',
            'acuan' => 'Lindström & Tuomilehto 2003', 'kelas' => ''],
    ];

    public static function versi(string $kode): string
    {
        return self::SKOR[$kode]['versi'] ?? 'v?';
    }

    /** @return list<string> */
    public static function aktif(): array
    {
        return array_keys(array_filter(self::SKOR, fn ($d) => $d['status'] === self::AKTIF));
    }

    public static function nama(string $kode): string
    {
        return self::SKOR[$kode]['nama'] ?? $kode;
    }

    /** Sidik SHA-256 sumber kelas perhitungan — berubah bila rumusnya disunting. */
    public static function sidik(string $kelas): ?string
    {
        if ($kelas === '' || !class_exists($kelas)) return null;
        $berkas = (new \ReflectionClass($kelas))->getFileName();

        return $berkas && is_file($berkas) ? substr(hash_file('sha256', $berkas), 0, 16) : null;
    }

    /** Registri untuk halaman Pengaturan. */
    public static function untukHalaman(): array
    {
        $sidik = [];

        return array_map(function ($kode) use (&$sidik) {
            $d = self::SKOR[$kode];
            $sidik[$d['kelas']] ??= self::sidik($d['kelas']);

            return ['kode' => $kode, 'nama' => $d['nama'], 'versi' => $d['versi'], 'status' => $d['status'], 'domain' => $d['domain'],
                'acuan' => $d['acuan'], 'sidik' => $sidik[$d['kelas']]];
        }, array_keys(self::SKOR));
    }
}
