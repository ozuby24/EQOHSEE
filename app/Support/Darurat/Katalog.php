<?php

namespace App\Support\Darurat;

/**
 * Daftar pilihan modul Tanggap Darurat, dan daftar periksa bawaan per
 * jenis sarana.
 *
 * Butir periksa ditulis sebagai pernyataan yang dapat dijawab Sesuai
 * atau Tidak Sesuai di depan sarananya, sama seperti Master Inspeksi:
 * "Tekanan APAR pada zona hijau" dapat dijawab tanpa ragu, "Periksa
 * APAR" tidak.
 *
 * Tidak ada angka bawaan untuk target waktu evakuasi maupun frekuensi
 * latihan: keduanya keputusan perusahaan dan diisi per skenario.
 */
final class Katalog
{
    public const JENIS_SKENARIO = [
        'kebakaran'       => 'Kebakaran',
        'longsor'         => 'Longsor atau runtuhan lereng',
        'banjir'          => 'Banjir pit atau sump meluap',
        'kecelakaan_unit' => 'Kecelakaan unit',
        'tumpahan_b3'     => 'Tumpahan B3 atau BBM',
        'tenggelam'       => 'Orang tenggelam di sump atau kolam',
        'medis'           => 'Darurat medis',
        'cuaca'           => 'Cuaca ekstrem atau petir',
        'ledakan'         => 'Ledakan atau bahan peledak',
        'lainnya'         => 'Lainnya',
    ];

    public const TINGKAT = [
        1 => 'Tingkat 1 · ditangani di lokasi',
        2 => 'Tingkat 2 · mengerahkan tim site',
        3 => 'Tingkat 3 · butuh bantuan luar',
    ];

    public const PERAN_TIM = [
        'ketua'      => 'Ketua tim',
        'wakil'      => 'Wakil ketua',
        'pemadam'    => 'Regu pemadam',
        'p3k'        => 'Regu P3K',
        'evakuasi'   => 'Regu evakuasi',
        'komunikasi' => 'Komunikasi',
        'keamanan'   => 'Keamanan',
        'logistik'   => 'Logistik',
    ];

    public const JENIS_LATIHAN = [
        'tabletop' => 'Tabletop (diskusi skenario)',
        'parsial'  => 'Drill parsial',
        'penuh'    => 'Drill penuh',
    ];

    public const JENIS_KONTAK = [
        'rumah_sakit' => 'Rumah sakit',
        'pemadam'     => 'Pemadam kebakaran',
        'polisi'      => 'Polisi',
        'bpbd'        => 'BPBD',
        'inspektur'   => 'Inspektur tambang',
        'internal'    => 'Internal perusahaan',
        'lainnya'     => 'Lainnya',
    ];

    public const TINGKAT_TEMUAN = ['rendah' => 'Rendah', 'sedang' => 'Sedang', 'tinggi' => 'Tinggi'];

    public const STATUS_SARANA = [
        'siap'            => 'Siap',
        'perlu_perbaikan' => 'Perlu perbaikan',
        'tidak_siap'      => 'Tidak siap',
    ];

    /** Jenis sarana dan daftar periksanya. */
    public const SARANA = [
        'apar' => ['label' => 'APAR', 'awalan' => 'APAR', 'butir' => [
            'APAR terpasang pada tempatnya dan tidak terhalang barang',
            'Tekanan pada zona hijau',
            'Segel dan pin pengaman utuh',
            'Selang dan nozel tidak retak atau tersumbat',
            'Tabung tidak berkarat atau penyok',
            'Label petunjuk terbaca dan kartu pemeriksaan terisi',
        ]],
        'hydrant' => ['label' => 'Hydrant', 'awalan' => 'HYD', 'butir' => [
            'Kotak hydrant tidak terhalang dan mudah dibuka',
            'Selang dan nozel lengkap dan tidak bocor',
            'Katup dapat dibuka dan air mengalir',
        ]],
        'p3k' => ['label' => 'Kotak P3K', 'awalan' => 'P3K', 'butir' => [
            'Kotak P3K mudah dijangkau dan bertanda',
            'Isi lengkap sesuai daftar isi',
            'Tidak ada obat atau bahan yang kedaluwarsa',
        ]],
        'ambulans' => ['label' => 'Ambulans', 'awalan' => 'AMB', 'butir' => [
            'Unit dapat dihidupkan dan siap jalan',
            'Tandu, oksigen, dan perlengkapan medis ada di dalam',
            'Sirene dan lampu darurat menyala',
            'Pengemudi siaga tercatat untuk shift ini',
        ]],
        'tandu' => ['label' => 'Tandu', 'awalan' => 'TDU', 'butir' => [
            'Tandu lengkap dengan tali pengikat',
            'Tidak ada bagian yang patah atau sobek',
        ]],
        'alarm' => ['label' => 'Alarm darurat', 'awalan' => 'ALM', 'butir' => [
            'Alarm berbunyi saat diuji',
            'Bunyinya terdengar di seluruh area kerja yang dicakup',
        ]],
        'titik_kumpul' => ['label' => 'Titik kumpul', 'awalan' => 'TK', 'butir' => [
            'Rambu titik kumpul terpasang dan terbaca',
            'Area titik kumpul bebas hambatan',
            'Jalur menuju titik kumpul bebas hambatan dan bertanda',
        ]],
        'eyewash' => ['label' => 'Eyewash / safety shower', 'awalan' => 'EYE', 'butir' => [
            'Air mengalir bersih saat diuji',
            'Akses ke eyewash tidak terhalang',
        ]],
        'spill_kit' => ['label' => 'Spill kit', 'awalan' => 'SPK', 'butir' => [
            'Isi spill kit lengkap',
            'Wadah tertutup dan bertanda',
        ]],
        'lainnya' => ['label' => 'Sarana lain', 'awalan' => 'SRN', 'butir' => [
            'Sarana ada di tempatnya dan dapat dipakai',
        ]],
    ];

    /** @return list<array{nilai:string,label:string}> */
    public static function opsi(array $daftar): array
    {
        $keluar = [];
        foreach ($daftar as $k => $v) {
            $keluar[] = ['nilai' => (string) $k, 'label' => is_array($v) ? $v['label'] : $v];
        }

        return $keluar;
    }

    /** @return list<string> */
    public static function butir(string $jenis): array
    {
        return self::SARANA[$jenis]['butir'] ?? self::SARANA['lainnya']['butir'];
    }
}
