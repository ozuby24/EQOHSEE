<?php

namespace App\Support\Anggota;

/**
 * Satu-satunya tempat paket, harga dasar, dan matriks hak ditulis
 * (FSD §4.3; harga mengikuti keputusan pemilik di rangkuman monetisasi).
 *
 * `php artisan anggota:paket` menerbitkannya ke anggota_paket/anggota_fitur;
 * Hak membaca dari basis data, dan jatuh ke sini bila paketnya belum
 * diterbitkan — supaya instalasi yang lupa menjalankan perintah itu tetap
 * berperilaku benar alih-alih mengunci semuanya.
 */
final class Katalog
{
    /** Enam modul audit standar (kunci hak → nama). */
    public const AUDIT = [
        'audit.smkp'       => 'Audit SMKP',
        'audit.pjp'        => 'Pemantauan PJP',
        'audit.tpkkp'      => 'Safety Maturity Level (TPKKP)',
        'audit.ko'         => 'Keselamatan Operasi',
        'audit.kepatuhan'  => 'ISO, Dokumen & Kepatuhan',
        'audit.lingkungan' => 'Audit Kinerja Lingkungan',
    ];

    /**
     * Modul menu (Menu::all) → kunci hak. Modul yang tidak tercantum di
     * sini dan tidak di TERBUKA dijaga uji arsitektur (HakArsitekturTest):
     * modul baru tidak boleh lahir tanpa keputusan dijual di paket mana.
     */
    public const MODUL_MENU = [
        'smkp'        => 'audit.smkp',
        'pjp'         => 'audit.pjp',
        'tpkkp'       => 'audit.tpkkp',
        'ko'          => 'audit.ko',
        'dokumen'     => 'audit.kepatuhan',
        'hazrep'      => 'modul.hazrep',
        'investigasi' => 'modul.investigasi',
        'statistik'   => 'modul.statistik',
        'mohis'       => 'modul.mohis',
        'izin'        => 'modul.izin',
        'perancah'    => 'modul.perancah',
        'angkat'      => 'modul.angkat',
        'lingkungan'  => 'modul.lingkungan',
        'air'         => 'modul.air',
        'konservasi'  => 'modul.konservasi',
        'rdas'        => 'modul.rdas',
        'meranti'     => 'modul.meranti',
        'propertia'   => 'modul.propertia',
        'crocolie'    => 'modul.crocolie',
        'energi'      => 'modul.energi',
        'karbon'      => 'modul.karbon',
        'lca'         => 'modul.lca',
        'miners'      => 'modul.miners',
        'hris'        => 'modul.hris',
        'operasi'     => 'modul.operasi',
        'meh'         => 'modul.meh',
        'geoteknik'   => 'modul.geoteknik',
        'peledakan'   => 'modul.peledakan',
        'angkutan'    => 'modul.angkutan',
        'maintenance' => 'modul.maintenance',
        'gudang'      => 'modul.gudang',
        'biaya'       => 'modul.biaya',
        'studio'      => 'modul.studio',
        'darurat'     => 'modul.darurat',
        'komite'      => 'modul.komite',
    ];

    /**
     * Modul di luar paket tarif tetap dan ERP — PROPERTIA dan Crocolie,
     * dua aplikasi di luar tambang yang dipindahkan ke EQOHSEE. Di Cloud
     * hanya terbuka untuk VVIP sampai pemilik memutuskan harga paket
     * tambahannya; tanpa itu layar Terkunci menawarkan VVIP, bukan add-on
     * yang belum dapat dibeli. Di server dedicated mengikuti lisensi
     * seperti modul lain. Sejak Update 56 Gold dan Diamond juga membukanya:
     * Gold ke atas membuka semua modul (AksesPaket).
     */
    public const MODUL_KHUSUS = ['modul.propertia', 'modul.crocolie'];

    /** Modul yang tidak dijual: terbuka bagi semua akun (admin tetap isAdmin()). */
    public const TERBUKA = ['dasbor', 'personalia', 'lms', 'pembelian', 'admin'];

    /**
     * Paket tarif tetap & ERP SaaS — add-on Gold/Diamond, termasuk VVIP.
     * Harga ERP People per karyawan aktif (minimum), ERP Operations per site.
     */
    public const PAKET_TAMBAHAN = [
        'PAKET_SAFETY' => [
            'nama' => 'Paket Safety Operations', 'harga' => 999000, 'satuan' => 'paket',
            'kunci' => ['modul.investigasi', 'modul.statistik', 'modul.mohis', 'modul.izin', 'modul.perancah', 'modul.angkat'],
        ],
        'PAKET_ESG' => [
            'nama' => 'Paket Environment & ESG', 'harga' => 999000, 'satuan' => 'paket',
            'kunci' => ['modul.lingkungan', 'modul.air', 'modul.konservasi', 'modul.rdas',
                'modul.meranti', 'modul.energi', 'modul.karbon', 'modul.lca'],
        ],
        'ERP_PEOPLE' => [
            'nama' => 'ERP People (HRIS, payroll, Authority)', 'harga' => 9000, 'minimum' => 999000,
            'satuan' => 'karyawan aktif',
            'kunci' => ['modul.miners', 'modul.hris', 'modul.lms.perusahaan'],
        ],
        'ERP_OPERATIONS' => [
            'nama' => 'ERP Operations', 'harga' => 1499000, 'satuan' => 'site',
            'kunci' => ['modul.operasi', 'modul.meh', 'modul.geoteknik', 'modul.peledakan',
                'modul.angkutan', 'modul.maintenance', 'modul.gudang', 'modul.biaya'],
        ],
    ];

    /** Add-on lain (FSD §3.6) — harga per satuan per bulan. */
    public const TAMBAHAN_LAIN = [
        'MODUL_AUDIT'      => ['nama' => 'Modul audit tambahan', 'harga' => 149000],
        'SLOT_IUJP'        => ['nama' => 'Slot IUJP tambahan', 'harga' => 49000],
        'PENGGUNA'         => ['nama' => 'Pengguna tambahan', 'harga' => 29000],
        'PENYIMPANAN_10GB' => ['nama' => 'Penyimpanan +10 GB', 'harga' => 49000],
    ];

    /** Paket yang boleh membeli paket tarif tetap & ERP sebagai add-on. */
    public const BOLEH_TAMBAHAN_PAKET = ['GOLD', 'DIAMOND'];

    /**
     * Definisi lima paket.
     *
     * @return array<string, array{nama:string, lencana:string, harga_bulanan:?int, harga_tahunan:?int,
     *   uji_coba_hari:int, dapat_dibeli_sendiri:bool, urutan:int, sebutan:string, fitur:array<string,string>}>
     */
    public static function paket(): array
    {
        $semuaModulPaket = [];
        foreach (self::PAKET_TAMBAHAN as $p) {
            foreach ($p['kunci'] as $k) $semuaModulPaket[$k] = '0';
        }

        $audit = fn (string $nilai) => array_fill_keys(array_keys(self::AUDIT), $nilai);

        $dasar = fn (array $fitur) => $semuaModulPaket + array_fill_keys(self::MODUL_KHUSUS, '0') + $fitur + [
            'modul.lms.peserta' => '1',
            'ai.asisten'        => '1',
            'iklan.tampil'      => '0',
            'iklan.pembuka_modul' => '0',
        ];

        // Gold ke atas: semua modul (Update 56, AksesPaket).
        $semua = fn (array $fitur) => array_merge($fitur, array_fill_keys(AksesPaket::semuaModul(), '1'));

        return [
            'BRONZE' => [
                'nama' => 'Bronze — Free', 'sebutan' => 'Untuk pengunjung, mahasiswa, dan pekerja HSE',
                'lencana' => 'perunggu', 'harga_bulanan' => 0, 'harga_tahunan' => null,
                'uji_coba_hari' => 0, 'dapat_dibeli_sendiri' => false, 'urutan' => 1,
                // Semua modul terkunci; dibuka sementara dengan iklan (Update 56, AksesPaket).
                'fitur' => $dasar($audit('0') + [
                    'modul.hazrep' => '0',
                    // Studio Dokumen (Update 58): dibuka dengan iklan, hanya baca.
                    'modul.studio' => '0',
                    // Tanggap Darurat (Update 62): dibuka dengan iklan, hanya baca.
                    'modul.darurat' => '0',
                    // Komite KP & P5M (Update 63): dibuka dengan iklan, hanya baca.
                    'modul.komite' => '0',
                    'ekspor.pdf' => 'tanda_air', 'ekspor.excel' => '0', 'dasbor.konsolidasi' => '0',
                    'template.premium' => '3',
                    'iklan.tampil' => '1', 'iklan.pembuka_modul' => '1',
                    'kuota.pengguna' => '1', 'kuota.iup' => '0', 'kuota.iujp' => '0',
                    'kuota.modul_audit' => '0', 'kuota.penyimpanan_mb' => '100', 'ai.kredit_bulanan' => '0',
                ]),
            ],
            'SILVER' => [
                'nama' => 'Silver — Personal IUJP', 'sebutan' => 'Untuk perusahaan jasa pertambangan (IUJP)',
                'lencana' => 'perak', 'harga_bulanan' => 149000, 'harga_tahunan' => 1490000,
                // Paket uji coba sejak Update 35 (anggota.uji_coba_paket); lamanya dari anggota.uji_coba_hari.
                'uji_coba_hari' => 7, 'dapat_dibeli_sendiri' => true, 'urutan' => 2,
                'fitur' => $dasar($audit('0') + [
                    'modul.hazrep' => '1',
                    // Studio Dokumen (Update 58): modul penuh, kuota 50 kredit AI.
                    'modul.studio' => '1',
                    // Tanggap Darurat (Update 62): modul penuh.
                    'modul.darurat' => '1',
                    // Komite KP & P5M (Update 63): modul penuh.
                    'modul.komite' => '1',
                    'ekspor.pdf' => '1', 'ekspor.excel' => '0', 'dasbor.konsolidasi' => '0',
                    'template.premium' => 'diskon_10',
                    'kuota.pengguna' => '3', 'kuota.iup' => '0', 'kuota.iujp' => '1',
                    'kuota.modul_audit' => '1', 'kuota.penyimpanan_mb' => '2048', 'ai.kredit_bulanan' => '50',
                ]),
            ],
            'GOLD' => [
                'nama' => 'Gold — Professional IUP', 'sebutan' => 'Untuk pemegang IUP dengan hingga 3 IUJP',
                'lencana' => 'emas', 'harga_bulanan' => 399000, 'harga_tahunan' => 3990000,
                'uji_coba_hari' => 0, 'dapat_dibeli_sendiri' => true, 'urutan' => 3,
                'fitur' => $semua($dasar($audit('0') + [
                    'modul.hazrep' => '1',
                    'ekspor.pdf' => '1', 'ekspor.excel' => '1', 'dasbor.konsolidasi' => 'ringkas',
                    'template.premium' => '1',
                    'kuota.pengguna' => '10', 'kuota.iup' => '1', 'kuota.iujp' => '3',
                    'kuota.modul_audit' => '1', 'kuota.penyimpanan_mb' => '10240', 'ai.kredit_bulanan' => '200',
                ])),
            ],
            'DIAMOND' => [
                'nama' => 'Diamond — Business', 'sebutan' => 'Untuk IUP dengan ekosistem hingga 10 IUJP',
                'lencana' => 'berlian', 'harga_bulanan' => 799000, 'harga_tahunan' => 7990000,
                'uji_coba_hari' => 0, 'dapat_dibeli_sendiri' => true, 'urutan' => 4,
                'fitur' => $semua($dasar($audit('1') + [
                    'modul.hazrep' => '1',
                    'ekspor.pdf' => '1', 'ekspor.excel' => '1', 'dasbor.konsolidasi' => '1',
                    'template.premium' => '1',
                    'kuota.pengguna' => '30', 'kuota.iup' => '1', 'kuota.iujp' => '10',
                    'kuota.modul_audit' => '6', 'kuota.penyimpanan_mb' => '51200', 'ai.kredit_bulanan' => '1000',
                ])),
            ],
            'VVIP' => [
                'nama' => 'VVIP — Custom Enterprise', 'sebutan' => 'Grup perusahaan, multi-IUP, kontrak & SLA',
                'lencana' => 'vvip', 'harga_bulanan' => null, 'harga_tahunan' => null,
                'uji_coba_hari' => 0, 'dapat_dibeli_sendiri' => false, 'urutan' => 5,
                'fitur' => array_fill_keys(AksesPaket::semuaModul(), '1') + array_map(fn () => '1', $semuaModulPaket) + array_fill_keys(self::MODUL_KHUSUS, '1') + $audit('1') + [
                    'modul.hazrep' => '1', 'modul.lms.peserta' => '1', 'ai.asisten' => '1',
                    'ekspor.pdf' => '1', 'ekspor.excel' => '1', 'dasbor.konsolidasi' => '1',
                    'template.premium' => '1', 'iklan.tampil' => '0', 'iklan.pembuka_modul' => '0',
                    'kuota.pengguna' => '-1', 'kuota.iup' => '-1', 'kuota.iujp' => '-1',
                    'kuota.modul_audit' => '-1', 'kuota.penyimpanan_mb' => '-1', 'ai.kredit_bulanan' => '-1',
                ],
            ],
        ];
    }

    /** Nama tampilan sebuah kunci hak (untuk layar Terkunci dan daftar modul). */
    public static function namaKunci(string $kunci): string
    {
        if (isset(self::AUDIT[$kunci])) return self::AUDIT[$kunci];

        $menu = array_search($kunci, self::MODUL_MENU, true);
        if ($menu !== false) {
            $m = \App\Support\Menu::all()[$menu] ?? null;
            if ($m) return $m['label'];
        }

        return $kunci;
    }

    /** Paket tambahan yang memuat kunci modul ini, atau null. */
    public static function paketTambahanUntuk(string $kunci): ?string
    {
        foreach (self::PAKET_TAMBAHAN as $kode => $p) {
            if (in_array($kunci, $p['kunci'], true)) return $kode;
        }

        return null;
    }
}
