<?php

namespace App\Support\Statistik;

use App\Models\Statistik as S;
use App\Support\Aplikasi\Katalog as Induk;

/**
 * Katalog OHSEC Statistik — statistik keselamatan, kesehatan kerja, dan
 * compliance monitoring pertambangan (PRD/FSD MineSafe360).
 *
 * Yang ada di katalog hanyalah register sederhana: perusahaan (IUP dan
 * IUJP), area kerja, target RKAB, program leading indicator, rekam MCU,
 * dan kompetensi. Alur yang bernalar — jam kerja harian berjenjang
 * persetujuan, lapisan statistik atas insiden, spell sakit, SLA, rapor
 * IUJP, kunci periode — ditulis sebagai halaman khusus (HALAMAN) dengan
 * mesinnya sendiri di App\Support\Statistik.
 *
 * Insiden, lima kriteria kecelakaan tambang, SCAT/ICAM, dan CAPA TIDAK
 * disalin: modul Investigasi tetap sumbernya, statistik membacanya.
 */
final class Katalog extends Induk
{
    public const APLIKASI = 'statistik';
    public const NAMA = 'OHSEC Statistik';

    public const GRUP = ['Keselamatan', 'Kesehatan', 'Compliance', 'Data Master'];

    public const JENIS_PERUSAHAAN = ['IUP', 'IUJP', 'IUPK', 'Mitra Lain'];
    public const KATEGORI_AREA = ['Pit', 'Disposal', 'Hauling', 'Workshop', 'Pelabuhan', 'Stockpile', 'Processing', 'Office', 'Camp', 'Lainnya'];
    public const GOLONGAN_PEKERJA = ['Operator', 'Pengawas', 'Staf', 'Mekanik', 'Lainnya'];
    public const HASIL_MCU = ['Fit', 'Fit dengan Catatan', 'Fit Terbatas', 'Unfit Sementara', 'Unfit'];
    public const JENIS_MCU = ['Pra Kerja', 'Berkala', 'Khusus', 'Purna Kerja'];
    public const JENIS_KOMPETENSI = ['POP', 'POM', 'POU', 'KIMPER/SIMPER', 'Juru Ledak', 'Ahli K3 Umum', 'Operator Alat Angkat', 'Pengawas Operasional', 'Lainnya'];
    public const JENIS_PROGRAM = ['Inspeksi Terencana', 'Observasi PTO', 'Safety Talk', 'Pelatihan K3', 'Rapat P2K3', 'Audit Internal', 'Drill Tanggap Darurat', 'Lainnya'];

    public const HAK_PERAN = [
        // KTT / PJO: menyetujui jam kerja, mengesahkan laporan, mengunci periode, memutus buka kunci.
        'ktt'       => ['tambah', 'ubah', 'hapus', 'master', 'setujui', 'kunci', 'medis'],
        // HSE Manager / Safety Officer: memverifikasi dan mengelola seluruh data.
        'hse'       => ['tambah', 'ubah', 'hapus', 'master', 'verifikasi'],
        // Dokter perusahaan: rekam medis, spell, PAK, KAPTK — satu-satunya yang membaca diagnosis.
        'dokter'    => ['tambah', 'ubah', 'medis'],
        // Admin HSE IUJP: menginput jam kerja dan register perusahaannya.
        'admin'     => ['tambah', 'ubah'],
        'pemantau'  => [],
    ];

    public const HAK = ['tambah', 'ubah', 'hapus', 'master', 'verifikasi', 'setujui', 'kunci', 'medis'];

    public const HALAMAN = [
        'Keselamatan' => [
            ['kunci' => '_manpower', 'judul' => 'Jam Kerja Harian', 'slug' => 'manpower', 'ikon' => 'clock'],
            ['kunci' => '_kecelakaan', 'judul' => 'Kecelakaan & Hari Hilang', 'slug' => 'kecelakaan', 'ikon' => 'siren'],
            ['kunci' => '_akar', 'judul' => 'Akar Masalah & CAPA', 'slug' => 'akar-masalah', 'ikon' => 'git-compare-arrows'],
        ],
        'Kesehatan' => [
            ['kunci' => '_kesehatan', 'judul' => 'Sakit, Spell, PAK & KAPTK', 'slug' => 'kesehatan', 'ikon' => 'activity'],
        ],
        'Compliance' => [
            ['kunci' => '_kepatuhan', 'judul' => 'Command Center SLA', 'slug' => 'kepatuhan', 'ikon' => 'bell-ring'],
            ['kunci' => '_rapor', 'judul' => 'Rapor IUJP', 'slug' => 'rapor-iujp', 'ikon' => 'badge-check'],
            ['kunci' => '_periode', 'judul' => 'Periode & Laporan MINERS', 'slug' => 'periode', 'ikon' => 'lock'],
        ],
    ];

    public const LENCANA = [
        'IUP' => 'biru', 'IUPK' => 'biru', 'IUJP' => 'toska', 'Mitra Lain' => 'abu',
        'Aktif' => 'hijau', 'Nonaktif' => 'abu', 'Dibekukan' => 'merah',
        'Fit' => 'hijau', 'Fit dengan Catatan' => 'toska', 'Fit Terbatas' => 'emas', 'Unfit Sementara' => 'mawar', 'Unfit' => 'merah',
        'Berlaku' => 'hijau', 'Segera Habis' => 'emas', 'Kedaluwarsa' => 'merah',
    ];

    protected static function susun(): array
    {
        $aktif = ['Aktif', 'Nonaktif'];

        return [
            /* ---------- KESELAMATAN ---------- */
            'program' => [
                'judul' => 'Program Leading', 'grup' => 'Keselamatan', 'slug' => 'program', 'kelas' => S\Program::class,
                'tambah' => 'Catat program', 'ikon' => 'list-checks',
                'ket' => 'Rencana dan realisasi program keselamatan per bulan — inspeksi, observasi, safety talk, pelatihan. Menjadi komponen Program KP pada rapor IUJP.',
                'urut' => [['periode', 'desc'], ['perusahaan', 'asc']], 'filter' => ['perusahaan', 'jenis'], 'jumlah' => ['rencana', 'realisasi'],
                'kolom' => [
                    ['k' => 'periode', 'l' => 'Bulan', 't' => 'tanggal', 'wajib' => true, 'petunjuk' => 'Tanggal berapa pun di bulan programnya.'],
                    ['k' => 'perusahaan', 'l' => 'Perusahaan', 't' => 'teks', 'wajib' => true, 'saran' => 'perusahaan', 'panjang' => 150],
                    ['k' => 'jenis', 'l' => 'Jenis Program', 't' => 'pilih', 'wajib' => true, 'opsi' => self::JENIS_PROGRAM],
                    ['k' => 'rencana', 'l' => 'Rencana', 't' => 'angka', 'des' => 0, 'wajib' => true, 'maks' => 100000],
                    ['k' => 'realisasi', 'l' => 'Realisasi', 't' => 'angka', 'des' => 0, 'maks' => 100000],
                    ['k' => 'capaian', 'l' => 'Capaian', 't' => 'hitung', 'des' => 0, 'satuan' => '%'],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                ],
            ],

            /* ---------- KESEHATAN ---------- */
            'mcu' => [
                'judul' => 'Rekam MCU', 'grup' => 'Kesehatan', 'slug' => 'mcu', 'kelas' => S\Mcu::class,
                'tambah' => 'Catat MCU', 'ikon' => 'clipboard-check',
                'ket' => 'Hasil pemeriksaan kesehatan pekerja IUP dan IUJP. Dasar Rasio Kelayakan Kerja; masa berlaku diingatkan H-60, H-30, H-14 dan menjadi EXPIRED pada H-0.',
                'urut' => [['tanggal', 'desc']], 'filter' => ['perusahaan', 'hasil', 'jenis'],
                'kolom' => [
                    ['k' => 'pekerja', 'l' => 'Nama Pekerja', 't' => 'teks', 'wajib' => true, 'panjang' => 150],
                    ['k' => 'nrp', 'l' => 'NRP / NIK', 't' => 'teks', 'wajib' => true, 'besar' => true, 'panjang' => 40],
                    ['k' => 'perusahaan', 'l' => 'Perusahaan', 't' => 'teks', 'saran' => 'perusahaan', 'panjang' => 150],
                    ['k' => 'jabatan', 'l' => 'Jabatan', 't' => 'teks', 'panjang' => 120, 'daftar' => false],
                    ['k' => 'golongan', 'l' => 'Golongan', 't' => 'pilih', 'opsi' => self::GOLONGAN_PEKERJA, 'daftar' => false],
                    ['k' => 'jenis', 'l' => 'Jenis MCU', 't' => 'pilih', 'opsi' => self::JENIS_MCU, 'bawaan' => 'Berkala'],
                    ['k' => 'tanggal', 'l' => 'Tanggal MCU', 't' => 'tanggal', 'wajib' => true],
                    ['k' => 'hasil', 'l' => 'Hasil', 't' => 'pilih', 'wajib' => true, 'opsi' => self::HASIL_MCU, 'lencana' => true],
                    ['k' => 'berlaku_sampai', 'l' => 'Berlaku Sampai', 't' => 'tanggal', 'petunjuk' => 'Kosongkan untuk satu tahun sejak tanggal MCU.'],
                    ['k' => 'masa', 'l' => 'Masa Berlaku', 't' => 'hitung', 'lencana' => true],
                    ['k' => 'klinik', 'l' => 'Klinik / Provider', 't' => 'teks', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'pembatasan', 'l' => 'Pembatasan Kerja', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                    ['k' => 'asal_ref', 'l' => 'Referensi Impor', 't' => 'hitung', 'daftar' => false],
                ],
            ],
            'kompetensi' => [
                'judul' => 'Kompetensi & Lisensi', 'grup' => 'Kesehatan', 'slug' => 'kompetensi', 'kelas' => S\Kompetensi::class,
                'tambah' => 'Catat kompetensi', 'ikon' => 'badge-check',
                'ket' => 'Sertifikat POP/POM/POU, KIMPER/SIMPER, juru ledak, dan lisensi lain (Form XII-i). Masa berlaku diawasi seperti MCU.',
                'urut' => [['berlaku_sampai', 'asc']], 'filter' => ['perusahaan', 'jenis'],
                'kolom' => [
                    ['k' => 'pekerja', 'l' => 'Nama Pekerja', 't' => 'teks', 'wajib' => true, 'panjang' => 150],
                    ['k' => 'nrp', 'l' => 'NRP / NIK', 't' => 'teks', 'wajib' => true, 'besar' => true, 'panjang' => 40],
                    ['k' => 'perusahaan', 'l' => 'Perusahaan', 't' => 'teks', 'saran' => 'perusahaan', 'panjang' => 150],
                    ['k' => 'jenis', 'l' => 'Jenis', 't' => 'pilih', 'wajib' => true, 'opsi' => self::JENIS_KOMPETENSI],
                    ['k' => 'nomor', 'l' => 'Nomor Sertifikat', 't' => 'teks', 'panjang' => 100],
                    ['k' => 'terbit', 'l' => 'Terbit', 't' => 'tanggal', 'daftar' => false],
                    ['k' => 'berlaku_sampai', 'l' => 'Berlaku Sampai', 't' => 'tanggal', 'wajib' => true],
                    ['k' => 'masa', 'l' => 'Masa Berlaku', 't' => 'hitung', 'lencana' => true],
                    ['k' => 'penerbit', 'l' => 'Penerbit', 't' => 'teks', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                    ['k' => 'asal_ref', 'l' => 'Referensi Impor', 't' => 'hitung', 'daftar' => false],
                ],
            ],

            /* ---------- DATA MASTER ---------- */
            'perusahaan' => [
                'judul' => 'Perusahaan IUP & IUJP', 'grup' => 'Data Master', 'slug' => 'perusahaan', 'kelas' => S\Perusahaan::class, 'master' => true,
                'tambah' => 'Tambah perusahaan', 'ikon' => 'building-2',
                'ket' => 'Pemegang izin dan kontraktor yang bekerja di wilayahnya. Nama di sini menjadi pilihan pelapor jam kerja dan dasar rapor IUJP.',
                'urut' => [['jenis', 'asc'], ['nama', 'asc']], 'filter' => ['jenis', 'status'],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama Perusahaan', 't' => 'teks', 'wajib' => true, 'unik' => true, 'panjang' => 150],
                    ['k' => 'kode', 'l' => 'Kode', 't' => 'teks', 'besar' => true, 'panjang' => 30],
                    ['k' => 'jenis', 'l' => 'Jenis Izin', 't' => 'pilih', 'wajib' => true, 'opsi' => self::JENIS_PERUSAHAAN, 'lencana' => true, 'bawaan' => 'IUJP'],
                    ['k' => 'induk', 'l' => 'Pemberi Kerja', 't' => 'teks', 'saran' => 'perusahaan', 'panjang' => 150, 'petunjuk' => 'IUP tempat IUJP ini bekerja.'],
                    ['k' => 'no_izin', 'l' => 'Nomor Izin', 't' => 'teks', 'panjang' => 100, 'daftar' => false],
                    ['k' => 'berlaku_sampai', 'l' => 'Izin Berlaku Sampai', 't' => 'tanggal'],
                    ['k' => 'pjo', 'l' => 'PJO / KTT', 't' => 'teks', 'panjang' => 150],
                    ['k' => 'no_pengesahan', 'l' => 'No. Pengesahan PJO', 't' => 'teks', 'panjang' => 100, 'daftar' => false],
                    ['k' => 'telepon', 'l' => 'Telepon', 't' => 'teks', 'panjang' => 40, 'daftar' => false],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'opsi' => ['Aktif', 'Nonaktif', 'Dibekukan'], 'lencana' => true, 'bawaan' => 'Aktif'],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'panjang', 'panjang' => 2000, 'daftar' => false],
                ],
            ],
            'area' => [
                'judul' => 'Area Kerja', 'grup' => 'Data Master', 'slug' => 'area', 'kelas' => S\Area::class, 'master' => true,
                'tambah' => 'Tambah area', 'ikon' => 'map-pin',
                'ket' => 'Pit, disposal, hauling road, workshop, pelabuhan. Dipakai pada jam kerja harian dan peta sebaran insiden.',
                'urut' => [['site', 'asc'], ['kode', 'asc']], 'filter' => ['site', 'kategori', 'status'],
                'kolom' => [
                    ['k' => 'kode', 'l' => 'Kode Area', 't' => 'teks', 'wajib' => true, 'unik' => true, 'besar' => true, 'panjang' => 30],
                    ['k' => 'nama', 'l' => 'Nama Area', 't' => 'teks', 'wajib' => true, 'panjang' => 150],
                    ['k' => 'site', 'l' => 'Site', 't' => 'teks', 'saran' => 'site', 'panjang' => 100],
                    ['k' => 'kategori', 'l' => 'Kategori', 't' => 'pilih', 'opsi' => self::KATEGORI_AREA],
                    ['k' => 'lat', 'l' => 'Lintang', 't' => 'angka', 'des' => 6, 'min' => -90, 'maks' => 90, 'daftar' => false],
                    ['k' => 'lng', 'l' => 'Bujur', 't' => 'angka', 'des' => 6, 'min' => -180, 'maks' => 180, 'daftar' => false],
                    ['k' => 'pic', 'l' => 'Penanggung Jawab', 't' => 'teks', 'panjang' => 150],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'opsi' => $aktif, 'lencana' => true, 'bawaan' => 'Aktif'],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'panjang', 'panjang' => 2000, 'daftar' => false],
                ],
            ],
            'target' => [
                'judul' => 'Target RKAB', 'grup' => 'Data Master', 'slug' => 'target', 'kelas' => S\Target::class, 'master' => true,
                'tambah' => 'Tambah target', 'ikon' => 'target',
                'ket' => 'Batas FR, SR, dan jumlah kecelakaan tahunan serta anggaran keselamatan RKAB. Perusahaan kosong = target gabungan IUP.',
                'urut' => [['tahun', 'desc'], ['perusahaan', 'asc']], 'filter' => ['tahun'],
                'kolom' => [
                    ['k' => 'tahun', 'l' => 'Tahun', 't' => 'angka', 'des' => 0, 'wajib' => true, 'min' => 2000, 'maks' => 2100],
                    ['k' => 'perusahaan', 'l' => 'Perusahaan', 't' => 'teks', 'saran' => 'perusahaan', 'panjang' => 150, 'petunjuk' => 'Kosongkan untuk target gabungan.'],
                    ['k' => 'fr_maks', 'l' => 'FR Maksimum', 't' => 'angka', 'des' => 2, 'maks' => 1000],
                    ['k' => 'sr_maks', 'l' => 'SR Maksimum', 't' => 'angka', 'des' => 2, 'maks' => 1000000],
                    ['k' => 'jam_kerja', 'l' => 'Rencana Jam Kerja', 't' => 'angka', 'des' => 0, 'satuan' => 'jam', 'daftar' => false],
                    ['k' => 'kecelakaan_maks', 'l' => 'Kecelakaan Maks.', 't' => 'angka', 'des' => 0, 'maks' => 10000],
                    ['k' => 'anggaran_kp', 'l' => 'Anggaran KP', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'realisasi_kp', 'l' => 'Realisasi Anggaran KP', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'panjang', 'panjang' => 2000, 'daftar' => false],
                ],
            ],
        ];
    }
}
