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
        'ketua'       => 'Ketua tim',
        'wakil'       => 'Wakil ketua',
        'rescue'      => 'Regu rescue',
        'pemadam'     => 'Regu pemadam (fire fighter)',
        'p3k'         => 'Regu P3K (first aider)',
        'ambulans'    => 'Kru ambulans',
        'evakuasi'    => 'Evacuation warden',
        'fire_warden' => 'Fire warden kantor dan camp',
        'komunikasi'  => 'Komunikasi (ECC)',
        'keamanan'    => 'Keamanan dan eksternal',
        'logistik'    => 'Logistik',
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
        'klinik'      => 'Klinik',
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

        /* ── peralatan rescue ── */
        'scba' => ['label' => 'SCBA / alat bantu napas', 'awalan' => 'SCBA', 'kelompok' => 'peralatan', 'butir' => [
            'Tekanan tabung pada batas penuh yang ditetapkan',
            'Masker, selang, dan regulator tidak retak atau bocor saat uji tekan',
            'Alarm tekanan rendah berbunyi saat diuji',
            'Harness dan tali pengikat utuh',
        ]],
        'gas_detector' => ['label' => 'Gas detector', 'awalan' => 'GD', 'kelompok' => 'peralatan', 'butir' => [
            'Alat menyala dan lolos uji fungsi (bump test)',
            'Baterai terisi cukup untuk satu shift',
            'Sensor tidak menunjukkan galat',
            'Label kalibrasi terpasang dan masih berlaku',
        ]],
        'aed' => ['label' => 'AED', 'awalan' => 'AED', 'kelompok' => 'peralatan', 'butir' => [
            'Lampu status menunjukkan siap pakai',
            'Bantalan elektroda tersegel dan belum kedaluwarsa',
            'Baterai tidak menunjukkan peringatan',
            'Lemari AED mudah dijangkau dan bertanda',
        ]],
        'rope_rescue' => ['label' => 'Rope rescue kit', 'awalan' => 'RRK', 'kelompok' => 'peralatan', 'butir' => [
            'Tali tidak berbulu, terpotong, atau terkena bahan kimia',
            'Karabiner, descender, dan pulley mengunci dan berputar baik',
            'Harness dan webbing utuh tanpa jahitan lepas',
            'Kartu riwayat pemakaian tali terisi',
        ]],
        'alat_hidrolik' => ['label' => 'Alat rescue hidrolik', 'awalan' => 'HRT', 'kelompok' => 'peralatan', 'butir' => [
            'Mesin pompa menyala dan tekanan tercapai',
            'Selang dan kopling tidak bocor',
            'Cutter, spreader, dan ram bergerak penuh',
        ]],
        'fire_truck' => ['label' => 'Fire truck', 'awalan' => 'FT', 'kelompok' => 'peralatan', 'butir' => [
            'Unit dapat dihidupkan dan siap jalan',
            'Tangki air dan foam terisi',
            'Pompa dan monitor berfungsi saat diuji',
            'Selang, nozel, dan APAR di unit lengkap',
            'Sirene dan lampu darurat menyala',
        ]],
        'radio' => ['label' => 'Radio HT darurat', 'awalan' => 'RAD', 'kelompok' => 'peralatan', 'butir' => [
            'Radio menyala dan terhubung ke kanal darurat',
            'Baterai cadangan tersedia dan terisi',
            'Uji panggil ke ECC terdengar jelas',
        ]],
        'spinal_board' => ['label' => 'Spinal board dan neck collar', 'awalan' => 'SPB', 'kelompok' => 'peralatan', 'butir' => [
            'Papan tidak retak',
            'Tali pengikat dan head immobilizer lengkap',
            'Neck collar tersedia dalam beberapa ukuran',
        ]],
        'oksigen' => ['label' => 'Tabung oksigen medis', 'awalan' => 'OKS', 'kelompok' => 'peralatan', 'butir' => [
            'Isi tabung di atas batas minimum yang ditetapkan',
            'Regulator dan masker lengkap dan bersih',
            'Tabung terikat aman di tempatnya',
        ]],
        'baju_pemadam' => ['label' => 'Baju pemadam (fire suit)', 'awalan' => 'BPM', 'kelompok' => 'peralatan', 'butir' => [
            'Jaket, celana, helm, sarung tangan, dan sepatu lengkap',
            'Tidak ada bagian yang robek atau terbakar',
        ]],

        'lainnya' => ['label' => 'Sarana lain', 'awalan' => 'SRN', 'butir' => [
            'Sarana ada di tempatnya dan dapat dipakai',
        ]],
    ];

    public const KELOMPOK_SARANA = [
        'sarana'    => 'Sarana darurat',
        'peralatan' => 'Peralatan rescue',
    ];

    /* ═══════════ struktur, roster, zona (Update 64) ═══════════ */

    public const LAPIS_POSISI = [
        'komando'    => 'Komando (ERMC)',
        'koordinasi' => 'Koordinasi lapangan (ERC)',
        'pelaksana'  => 'Pusat kendali (ECC / ERT Leader)',
        'fungsi'     => 'Fungsi tim',
        'pendukung'  => 'Pendukung dan mitra',
    ];

    /**
     * Kerangka struktur yang dapat dipasang sekali klik pada perusahaan
     * yang belum punya struktur. Hanya jabatan dan tugas; nama dan
     * nomor diisi perusahaan.
     *
     * [kunci, induk, lapis, jabatan, singkatan, fungsi, tugas]
     */
    public const STRUKTUR_BAKU = [
        ['ermc', null, 'komando', 'Chief Emergency Response Management Coordinator (KTT)', 'ERMC', null, [
            'Menetapkan status keadaan darurat dan menyetujui evakuasi medis ke rumah sakit.',
            'Memutuskan permintaan bantuan dari luar dan penghentian operasi.',
            'Melaporkan keadaan darurat kepada Inspektur Tambang dan manajemen.',
        ]],
        ['wermc', 'ermc', 'komando', 'Deputy Emergency Response Management Coordinator', 'DERMC', null, [
            'Mewakili ERMC saat berhalangan.',
            'Mengoordinasikan sumber daya antar departemen dan kontraktor mitra.',
        ]],
        ['erc', 'wermc', 'koordinasi', 'Emergency Response Coordinator', 'ERC', null, [
            'Memimpin dan mengoordinasikan seluruh respon keadaan darurat di lapangan.',
            'Menilai situasi awal dan menentukan langkah penanganan serta keputusan taktis.',
            'Mengatur pembagian tugas regu dan memastikan keselamatan personel ERT.',
            'Menjadi penghubung komunikasi antara lapangan, ERMC, dan pihak luar.',
            'Melakukan evaluasi awal setelah keadaan terkendali.',
        ]],
        ['ecc', 'erc', 'pelaksana', 'ECC dan ERT Leader', 'ECC', 'komunikasi', [
            'Menerima laporan darurat lewat radio dan hotline, mencatatnya dalam format ETHANE.',
            'Mengerahkan regu, ambulans, dan Pos FAR terdekat.',
            'Mencatat linimasa kejadian sampai keadaan dinyatakan aman.',
        ]],
        ['rescue', 'ecc', 'fungsi', 'Leader Rescue Team', null, 'rescue', [
            'Mencari, menyelamatkan, dan mengevakuasi korban dari area berbahaya sesuai SOP.',
            'Mengamankan lokasi sebelum dan selama penyelamatan serta memastikan jalur evakuasi aman.',
            'Menyerahterimakan korban kepada First Aider dan melaporkan perkembangan ke ERC.',
        ]],
        ['p3k', 'ecc', 'fungsi', 'Leader First Aider', null, 'p3k', [
            'Memberikan pertolongan pertama: menilai kesadaran, pernapasan, perdarahan, dan cedera.',
            'Menstabilkan korban sebelum dirujuk dan menyiapkan peralatan P3K serta AED.',
            'Mendampingi korban saat evakuasi dan mencatat kondisi serta tindakan awal.',
        ]],
        ['pemadam', 'ecc', 'fungsi', 'Leader Fire Fighter', null, 'pemadam', [
            'Memadamkan api awal dengan APAR atau hydrant dan mencegah api meluas.',
            'Mengamankan sumber bahaya: listrik, BBM, dan bahan mudah terbakar.',
            'Memastikan peralatan pemadam siap pakai lewat inspeksi rutin.',
        ]],
        ['evakuasi', 'ecc', 'fungsi', 'Leader Evacuation Warden', null, 'evakuasi', [
            'Mengarahkan pekerja ke titik kumpul lewat jalur evakuasi.',
            'Menghitung orang di titik kumpul dan melaporkan yang belum ditemukan.',
        ]],
        ['fire_warden', 'ecc', 'fungsi', 'Fire Warden Kantor dan Camp', null, 'fire_warden', [
            'Mengawasi kesiapsiagaan kebakaran area kantor dan camp.',
            'Memeriksa jalur evakuasi dan titik kumpul secara berkala.',
        ]],
        ['keamanan', 'erc', 'pendukung', 'Keamanan dan Hubungan Eksternal', null, 'keamanan', [
            'Mengamankan perimeter lokasi kejadian dan mengatur lalu lintas.',
            'Berkoordinasi dengan aparat dan pihak luar.',
        ]],
    ];

    public const SHIFT_ROSTER = [
        'siang' => 'Siang',
        'malam' => 'Malam',
        'off'   => 'Off',
    ];

    /** Jam pergantian shift roster: siang dari JAM_SIANG sampai JAM_MALAM. */
    public const JAM_SIANG = 6;
    public const JAM_MALAM = 18;

    public const POSISI_ROSTER = [
        'leader'    => 'Leader',
        'anggota'   => 'Anggota',
        'paramedis' => 'Paramedis',
        'pengemudi' => 'Pengemudi ambulans',
        'operator'  => 'Operator fire truck',
    ];

    public const WARNA_ZONA = [
        'emerald' => 'Hijau',
        'sky'     => 'Biru',
        'amber'   => 'Kuning',
        'orange'  => 'Oranye',
        'red'     => 'Merah',
        'violet'  => 'Ungu',
    ];

    /** Kecepatan rata-rata ambulans (km/jam) yang dapat dipilih di matriks waktu tempuh. */
    public const KECEPATAN = [60, 70, 80, 90];

    public const RUJUKAN = [
        'berat' => 'Cedera berat',
        'ringan'=> 'Cedera ringan',
        'semua' => 'Cedera ringan dan berat',
    ];

    /** Panduan keputusan rujukan yang tampil di samping matriks waktu tempuh. */
    public const KRITERIA_RUJUKAN = [
        'berat' => [
            'Korban tidak sadarkan diri atau kolaps',
            'Perdarahan berat atau patah tulang terbuka',
            'Dugaan cedera tulang tengkorak atau tulang belakang',
            'Dislokasi sendi besar',
            'Dugaan serangan jantung, sengatan listrik, atau tenggelam',
        ],
        'ringan' => [
            'Luka terbuka tanpa retak atau patah tulang',
            'Luka terbuka tanpa perdarahan hebat',
            'Luka yang tidak dapat ditangani tuntas di Pos FAR, tetapi bukan cedera berat',
        ],
    ];

    /* ═══════════ kompetensi (Update 64) ═══════════ */

    public const KOMPETENSI = [
        'first_aid'     => 'Pertolongan pertama (first aid)',
        'cpr_aed'       => 'CPR dan AED (BLS)',
        'fire_fighting' => 'Pemadam kebakaran',
        'rescue_tambang'=> 'Penyelamat tambang (mine rescue)',
        'rope_rescue'   => 'Rope rescue / bekerja di ketinggian',
        'confined_space'=> 'Penyelamatan ruang terbatas',
        'scba'          => 'Penggunaan SCBA / alat bantu napas',
        'gas_test'      => 'Pengujian gas',
        'extrication'   => 'Penyelamatan korban kendaraan (extrication)',
        'water_rescue'  => 'Penyelamatan di air',
        'hazmat'        => 'Penanganan tumpahan B3',
        'ics'           => 'Sistem komando insiden (ICS)',
        'pengemudi'     => 'Pengemudi ambulans / defensive driving',
        'fire_warden'   => 'Fire warden',
        'lainnya'       => 'Lainnya',
    ];

    /**
     * Usulan kompetensi wajib per peran regu. Hanya usulan yang
     * dicentangkan di formulir regu; yang berlaku adalah pilihan yang
     * disimpan perusahaan pada regunya.
     */
    public const USULAN_KOMPETENSI = [
        'ketua'       => ['ics', 'first_aid'],
        'wakil'       => ['ics', 'first_aid'],
        'rescue'      => ['first_aid', 'rescue_tambang', 'rope_rescue', 'confined_space', 'scba'],
        'pemadam'     => ['fire_fighting', 'scba', 'first_aid'],
        'p3k'         => ['first_aid', 'cpr_aed'],
        'ambulans'    => ['pengemudi', 'first_aid', 'cpr_aed'],
        'evakuasi'    => ['first_aid'],
        'fire_warden' => ['fire_warden', 'fire_fighting'],
        'komunikasi'  => ['ics'],
        'keamanan'    => [],
        'logistik'    => [],
    ];

    public const HASIL_MCU = [
        'fit'             => 'Fit',
        'fit_catatan'     => 'Fit dengan catatan',
        'unfit_sementara' => 'Unfit sementara',
        'unfit'           => 'Unfit',
    ];

    public const HASIL_FIT_TEST = ['lulus' => 'Lulus', 'gagal' => 'Gagal'];

    /** @return list<array{nilai:string,label:string}> */
    public static function opsi(array $daftar): array
    {
        $keluar = [];
        foreach ($daftar as $k => $v) {
            $keluar[] = ['nilai' => (string) $k, 'label' => is_array($v) ? $v['label'] : $v];
        }

        return $keluar;
    }

    public static function kelompok(string $jenis): string
    {
        return self::SARANA[$jenis]['kelompok'] ?? 'sarana';
    }

    /** @return list<string> */
    public static function butir(string $jenis): array
    {
        return self::SARANA[$jenis]['butir'] ?? self::SARANA['lainnya']['butir'];
    }
}
