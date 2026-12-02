<?php

namespace App\Support\Propertia;

use App\Models\Propertia as P;
use App\Support\Aplikasi\Katalog as Induk;

/**
 * Katalog modul PROPERTIA — Property Management System developer
 * perumahan, dipindahkan dari aplikasi Laravel/Blade PROPERTIA.
 *
 * Alur yang dipertahankan: lead masuk → booking mengunci kavling →
 * penjualan → KPR sampai SP3K → legal sampai balik nama → progres
 * pembangunan berbobot → serah terima; ditambah pembayaran, biaya per
 * unit terhadap anggaran, material dengan deteksi pemborosan, tukang,
 * dan kasbon.
 *
 * Rujukan antarmodul (kavling, customer, proyek) ditulis dengan kode atau
 * nama dan dibantu daftar saran — sama dengan MERANTI menulis nama blok —
 * sehingga baris lama tetap terbaca walau baris rujukannya dihapus.
 */
final class Katalog extends Induk
{
    public const APLIKASI = 'propertia';
    public const NAMA = 'PROPERTIA';

    public const GRUP = ['Properti', 'Penjualan', 'Legal & KPR', 'Keuangan', 'Konstruksi', 'Marketing'];

    /** Status kavling — sumber kebenaran tunggal, sama dengan config lot_statuses PROPERTIA. */
    public const STATUS_KAVLING = ['Tersedia', 'Booking', 'SP3K', 'Terjual', 'Siap Huni', 'Hold'];

    /** Warna status kavling di site plan dan grafik. */
    public const WARNA_KAVLING = [
        'Tersedia' => '#16A34A', 'Booking' => '#F59E0B', 'SP3K' => '#2551EB',
        'Terjual' => '#DC2626', 'Siap Huni' => '#7C3AED', 'Hold' => '#9CA3AF',
    ];

    /** Tahap sales funnel — urutannya urutan kolom pipeline. */
    public const TAHAP_LEAD = ['Lead Baru', 'Dihubungi', 'Survey', 'Berminat', 'Booking', 'KPR', 'SP3K', 'Akad', 'Batal'];

    /** Tahap pembangunan beserta bobot progres kumulatif (%). */
    public const TAHAP_BANGUN = [
        'Persiapan' => 0, 'Pondasi' => 10, 'Struktur' => 30, 'Dinding' => 50, 'Atap' => 65, 'Plester' => 75,
        'Keramik' => 85, 'Pintu & Jendela' => 90, 'Sanitair' => 95, 'Finishing' => 98, 'Ready' => 100,
    ];

    public const TAHAP_LEGAL = ['PPJB', 'Akad', 'AJB', 'BPHTB', 'SHM', 'Balik Nama'];
    public const SKEMA = ['KPR', 'Cash Keras', 'Cash Bertahap', 'In-house'];
    public const JENIS_BERKAS = ['KTP', 'Kartu Keluarga', 'NPWP', 'Slip Gaji', 'Rekening Koran', 'Buku Nikah', 'Form Pengajuan KPR',
        'SP3K', 'PPJB', 'Akta Jual Beli', 'Sertifikat SHM', 'IMB / PBG', 'BPHTB', 'PBB', 'Dokumen Notaris', 'Dokumen Lainnya'];

    /** Berkas yang wajib lengkap sebelum berkas KPR dikirim ke bank. */
    public const BERKAS_WAJIB = ['KTP', 'Kartu Keluarga', 'NPWP', 'Slip Gaji', 'Rekening Koran'];

    /** Masa berlaku booking (hari) bila tanggal kedaluwarsa dikosongkan. */
    public const MASA_BOOKING = 14;

    /** Toleransi pemakaian material di atas standar sebelum ditandai boros (%). */
    public const AMBANG_MATERIAL = 10;

    /**
     * Kategori fitur peta kavling. "Kavling" tersambung ke tabel kavling
     * lewat kodenya dan diwarnai status; sisanya digambar dengan warna
     * tetap di bawah.
     */
    public const KATEGORI_PETA = ['Kavling', 'Batas Kawasan', 'Jalan', 'Taman', 'Fasum', 'Gerbang', 'Lainnya'];
    public const WARNA_PETA = [
        'Batas Kawasan' => '#FFFFFF', 'Jalan' => '#CBD5E1', 'Taman' => '#4ADE80', 'Fasum' => '#38BDF8',
        'Gerbang' => '#FACC15', 'Lainnya' => '#E879F9',
    ];

    /** Kategori foto kegiatan — dokumentasi lapangan dan materi visual. */
    public const KATEGORI_FOTO = ['Progres Konstruksi', 'Serah Terima Kunci', 'Open House', 'Akad & Legal', 'Survei Lokasi',
        'Event & Komunitas', 'Fasilitas', 'Lingkungan', 'Unit Contoh', 'Lainnya'];

    /** Render dan ilustrasi selalu diberi catatan "gambar ilustrasi" di iklan. */
    public const JENIS_FOTO = ['Foto Lapangan', 'Render / Ilustrasi'];

    public const SALURAN = ['LinkedIn', 'Instagram', 'Facebook', 'TikTok', 'WhatsApp', 'Website', 'Lainnya'];
    public const TEMPLAT_IKLAN = ['Unit Tersedia', 'Progres Pembangunan', 'Site Plan', 'Momen Kegiatan'];
    public const STATUS_IKLAN = ['Draft', 'Terjadwal', 'Tayang', 'Selesai'];

    public const HAK_PERAN = [
        'pengelola' => ['tambah', 'ubah', 'hapus', 'master'],
        'staf'      => ['tambah', 'ubah', 'hapus'],
        'lapangan'  => ['tambah'],
        'pemantau'  => [],
    ];

    public const HALAMAN = [
        'Properti' => [
            ['kunci' => '_siteplan', 'judul' => 'Site Plan', 'slug' => 'site-plan', 'ikon' => 'map'],
            ['kunci' => '_peta', 'judul' => 'Peta Satelit', 'slug' => 'peta-satelit', 'ikon' => 'globe'],
        ],
        'Penjualan' => [
            ['kunci' => '_pipeline', 'judul' => 'Pipeline', 'slug' => 'pipeline', 'ikon' => 'workflow'],
            ['kunci' => '_simulasi', 'judul' => 'Simulasi KPR', 'slug' => 'simulasi-kpr', 'ikon' => 'calculator'],
        ],
        'Konstruksi' => [['kunci' => '_unit', 'judul' => 'Progres & Biaya per Unit', 'slug' => 'unit', 'ikon' => 'hard-hat']],
        'Marketing' => [
            ['kunci' => '_galeri', 'judul' => 'Galeri Kegiatan', 'slug' => 'galeri', 'ikon' => 'image'],
            ['kunci' => '_studio', 'judul' => 'Studio Iklan', 'slug' => 'studio-iklan', 'ikon' => 'sparkles'],
        ],
    ];

    public const LENCANA = [
        // status kavling
        'Tersedia' => 'hijau', 'Booking' => 'emas', 'SP3K' => 'biru', 'Terjual' => 'merah', 'Siap Huni' => 'ungu', 'Hold' => 'abu',
        // tahap lead
        'Lead Baru' => 'abu', 'Dihubungi' => 'toska', 'Survey' => 'toska', 'Berminat' => 'ungu', 'KPR' => 'biru', 'Akad' => 'hijau', 'Batal' => 'merah',
        // umum
        'Aktif' => 'hijau', 'Nonaktif' => 'abu', 'Dikonversi' => 'biru', 'Kedaluwarsa' => 'abu', 'Proses' => 'emas', 'Serah Terima' => 'ungu',
        'Draft' => 'abu', 'Berkas Lengkap' => 'toska', 'Diajukan' => 'biru', 'SP3K Terbit' => 'hijau', 'Ditolak' => 'merah',
        'Menunggu' => 'emas', 'Selesai' => 'hijau', 'Belum Ada' => 'abu', 'Diterima' => 'biru', 'Terverifikasi' => 'hijau',
        'Belum Bayar' => 'abu', 'Menunggu Verifikasi' => 'emas', 'Lunas' => 'hijau', 'Belum Mulai' => 'abu', 'Berjalan' => 'emas',
        'Disetujui' => 'biru', 'Dibayar' => 'toska', 'Jeda' => 'abu', 'Perencanaan' => 'abu', 'Pemasaran' => 'biru', 'Pembangunan' => 'emas',
        // iklan & media
        'Terjadwal' => 'biru', 'Tayang' => 'toska', 'Foto Lapangan' => 'hijau', 'Render / Ilustrasi' => 'ungu', 'Boleh' => 'hijau', 'Internal' => 'abu',
    ];

    protected static function susun(): array
    {
        $tahapBangun = array_keys(self::TAHAP_BANGUN);
        $aktif = ['Aktif', 'Nonaktif'];

        return [
            /* ---------- PROPERTI ---------- */
            'proyek' => [
                'judul' => 'Proyek', 'grup' => 'Properti', 'slug' => 'proyek', 'kelas' => P\Proyek::class, 'master' => true,
                'tambah' => 'Tambah proyek', 'ikon' => 'building-2', 'ket' => 'Kawasan perumahan yang dipasarkan dan dibangun.',
                'urut' => [['nama', 'asc']], 'filter' => ['status'],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama Proyek', 't' => 'teks', 'wajib' => true, 'unik' => true, 'panjang' => 150],
                    ['k' => 'kode', 'l' => 'Kode', 't' => 'teks', 'wajib' => true, 'unik' => true, 'besar' => true, 'panjang' => 30],
                    ['k' => 'kota', 'l' => 'Kota', 't' => 'teks', 'panjang' => 100],
                    ['k' => 'alamat', 'l' => 'Alamat', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                    ['k' => 'luas_lahan', 'l' => 'Luas Lahan', 't' => 'angka', 'des' => 0, 'satuan' => 'm²'],
                    ['k' => 'jumlah_kavling', 'l' => 'Rencana Kavling', 't' => 'angka', 'des' => 0, 'satuan' => 'unit'],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'opsi' => ['Perencanaan', 'Pemasaran', 'Pembangunan', 'Serah Terima', 'Selesai'], 'lencana' => true, 'bawaan' => 'Pemasaran'],
                    ['k' => 'tanggal_peluncuran', 'l' => 'Tanggal Peluncuran', 't' => 'tanggal'],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'panjang', 'panjang' => 2000, 'daftar' => false],
                ],
            ],
            'tipe_rumah' => [
                'judul' => 'Tipe Rumah', 'grup' => 'Properti', 'slug' => 'tipe-rumah', 'kelas' => P\TipeRumah::class, 'master' => true,
                'tambah' => 'Tambah tipe rumah', 'ikon' => 'building', 'ket' => 'Tipe unit beserta luas, kamar, dan harga dasarnya.',
                'urut' => [['proyek', 'asc'], ['harga_dasar', 'asc']], 'filter' => ['proyek'],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama Tipe', 't' => 'teks', 'wajib' => true, 'unik' => true, 'panjang' => 100, 'petunjuk' => 'Contoh: Type 36/72'],
                    ['k' => 'proyek', 'l' => 'Proyek', 't' => 'teks', 'saran' => 'proyek', 'panjang' => 150],
                    ['k' => 'luas_tanah', 'l' => 'Luas Tanah', 't' => 'angka', 'des' => 0, 'satuan' => 'm²'],
                    ['k' => 'luas_bangunan', 'l' => 'Luas Bangunan', 't' => 'angka', 'des' => 0, 'satuan' => 'm²'],
                    ['k' => 'kamar_tidur', 'l' => 'Kamar Tidur', 't' => 'angka', 'des' => 0, 'maks' => 20],
                    ['k' => 'kamar_mandi', 'l' => 'Kamar Mandi', 't' => 'angka', 'des' => 0, 'maks' => 20, 'daftar' => false],
                    ['k' => 'lantai', 'l' => 'Lantai', 't' => 'angka', 'des' => 0, 'maks' => 5, 'bawaan' => 1, 'daftar' => false],
                    ['k' => 'harga_dasar', 'l' => 'Harga Dasar', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'spesifikasi', 'l' => 'Spesifikasi', 't' => 'panjang', 'panjang' => 3000, 'daftar' => false, 'petunjuk' => 'Pondasi, dinding, atap, lantai, sanitair…'],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'opsi' => $aktif, 'lencana' => true, 'bawaan' => 'Aktif'],
                ],
            ],
            'kavling' => [
                'judul' => 'Kavling', 'grup' => 'Properti', 'slug' => 'kavling', 'kelas' => P\Kavling::class,
                'tambah' => 'Tambah kavling', 'ikon' => 'map-pin', 'ket' => 'Setiap unit beserta status, harga, pemilik, dan anggaran pembangunannya. Status berubah sendiri saat booking, SP3K, dan akad dicatat.',
                'urut' => [['proyek', 'asc'], ['blok', 'asc'], ['nomor', 'asc']], 'filter' => ['proyek', 'blok', 'status'], 'jumlah' => ['harga', 'anggaran_bangun'],
                'kolom' => [
                    ['k' => 'kode', 'l' => 'Kode Kavling', 't' => 'teks', 'wajib' => true, 'unik' => true, 'besar' => true, 'panjang' => 40, 'petunjuk' => 'Unik per perusahaan, contoh A-01. Dua proyek: beri awalan kode proyek.'],
                    ['k' => 'proyek', 'l' => 'Proyek', 't' => 'teks', 'wajib' => true, 'saran' => 'proyek', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'blok', 'l' => 'Blok', 't' => 'teks', 'wajib' => true, 'saran' => 'blok', 'panjang' => 40],
                    ['k' => 'nomor', 'l' => 'Nomor', 't' => 'angka', 'des' => 0, 'petunjuk' => 'Urutan kavling di dalam bloknya pada site plan.', 'daftar' => false],
                    ['k' => 'tipe', 'l' => 'Tipe Rumah', 't' => 'teks', 'saran' => 'tipe', 'panjang' => 100],
                    ['k' => 'luas_tanah', 'l' => 'Luas Tanah', 't' => 'angka', 'des' => 0, 'satuan' => 'm²', 'daftar' => false],
                    ['k' => 'luas_bangunan', 'l' => 'Luas Bangunan', 't' => 'angka', 'des' => 0, 'satuan' => 'm²', 'daftar' => false],
                    ['k' => 'harga', 'l' => 'Harga', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'hadap', 'l' => 'Hadap', 't' => 'pilih', 'opsi' => ['Utara', 'Selatan', 'Timur', 'Barat', 'Timur Laut', 'Tenggara', 'Barat Daya', 'Barat Laut'], 'daftar' => false],
                    ['k' => 'hook', 'l' => 'Hook', 't' => 'pilih', 'opsi' => ['Ya', 'Tidak'], 'daftar' => false],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => self::STATUS_KAVLING, 'lencana' => true, 'bawaan' => 'Tersedia'],
                    ['k' => 'customer', 'l' => 'Customer', 't' => 'teks', 'saran' => 'customer', 'panjang' => 150],
                    ['k' => 'anggaran_bangun', 'l' => 'Anggaran Bangun', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'mulai_bangun', 'l' => 'Mulai Bangun', 't' => 'tanggal', 'daftar' => false],
                    ['k' => 'target_selesai', 'l' => 'Target Selesai', 't' => 'tanggal', 'daftar' => false],
                    ['k' => 'tahap_bangun', 'l' => 'Tahap Bangun', 't' => 'hitung'],
                    ['k' => 'progres', 'l' => 'Progres', 't' => 'hitung', 'des' => 0, 'satuan' => '%'],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'panjang', 'panjang' => 1000, 'daftar' => false],
                ],
            ],

            'peta' => [
                'judul' => 'Peta Kavling', 'grup' => 'Properti', 'slug' => 'peta-kavling', 'kelas' => P\Peta::class,
                'tambah' => 'Unggah KMZ', 'tambahDi' => ['judul' => 'Peta Satelit', 'slug' => 'peta-satelit'], 'ikon' => 'map-pin',
                'ket' => 'Batas kavling, jalan, taman, dan fasum dari berkas KMZ, KML, atau GeoJSON surveyor. Placemark yang namanya sama dengan kode kavling tersambung sendiri; luasnya dihitung dari poligonnya.',
                'urut' => [['proyek', 'asc'], ['kategori', 'asc'], ['nama', 'asc']], 'filter' => ['proyek', 'kategori'], 'jumlah' => ['luas'],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama Fitur', 't' => 'teks', 'wajib' => true, 'panjang' => 150],
                    ['k' => 'kategori', 'l' => 'Kategori', 't' => 'pilih', 'wajib' => true, 'opsi' => self::KATEGORI_PETA, 'bawaan' => 'Kavling'],
                    ['k' => 'kavling', 'l' => 'Kavling', 't' => 'teks', 'saran' => 'kavling', 'besar' => true, 'panjang' => 40,
                        'petunjuk' => 'Kode kavling yang dibatasi poligon ini. Terisi sendiri bila nama placemark sama dengan kodenya.'],
                    ['k' => 'proyek', 'l' => 'Proyek', 't' => 'teks', 'saran' => 'proyek', 'panjang' => 150],
                    ['k' => 'luas', 'l' => 'Luas Terukur', 't' => 'hitung', 'des' => 0, 'satuan' => 'm²'],
                    ['k' => 'sumber', 'l' => 'Berkas Sumber', 't' => 'teks', 'panjang' => 190, 'daftar' => false],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'panjang', 'panjang' => 1000, 'daftar' => false],
                    ['k' => 'geojson', 'l' => 'Geometri', 't' => 'panjang', 'sembunyi' => true],
                ],
            ],

            /* ---------- PENJUALAN ---------- */
            'lead' => [
                'judul' => 'Leads', 'grup' => 'Penjualan', 'slug' => 'leads', 'kelas' => P\Lead::class,
                'tambah' => 'Tambah lead', 'ikon' => 'users', 'ket' => 'Calon pembeli dari website, WhatsApp, pameran, referral, dan iklan — sembilan tahap pipeline.',
                'urut' => [['tanggal', 'desc']], 'filter' => ['tahap', 'sumber', 'marketing'],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama', 't' => 'teks', 'wajib' => true, 'panjang' => 150],
                    ['k' => 'tanggal', 'l' => 'Tanggal Masuk', 't' => 'tanggal', 'wajib' => true],
                    ['k' => 'telepon', 'l' => 'WhatsApp / Telepon', 't' => 'teks', 'panjang' => 30],
                    ['k' => 'email', 'l' => 'Email', 't' => 'teks', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'sumber', 'l' => 'Sumber', 't' => 'pilih', 'opsi' => ['Website', 'WhatsApp', 'Iklan', 'Pameran', 'Referral', 'Walk-in', 'Impor'], 'bawaan' => 'Website'],
                    ['k' => 'campaign', 'l' => 'Campaign', 't' => 'teks', 'saran' => 'campaign', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'proyek', 'l' => 'Proyek Diminati', 't' => 'teks', 'saran' => 'proyek', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'tipe_minat', 'l' => 'Tipe Diminati', 't' => 'teks', 'saran' => 'tipe', 'panjang' => 100],
                    ['k' => 'anggaran', 'l' => 'Anggaran', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'tahap', 'l' => 'Tahap', 't' => 'pilih', 'wajib' => true, 'opsi' => self::TAHAP_LEAD, 'lencana' => true, 'bawaan' => 'Lead Baru'],
                    ['k' => 'marketing', 'l' => 'Marketing', 't' => 'teks', 'saran' => 'marketing', 'panjang' => 100],
                    ['k' => 'tindak_lanjut', 'l' => 'Tindak Lanjut Berikutnya', 't' => 'tanggal'],
                    ['k' => 'alasan_batal', 'l' => 'Alasan Batal', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'panjang', 'panjang' => 2000, 'daftar' => false],
                ],
            ],
            'customer' => [
                'judul' => 'Customer', 'grup' => 'Penjualan', 'slug' => 'customer', 'kelas' => P\Customer::class,
                'tambah' => 'Tambah customer', 'ikon' => 'user-check', 'ket' => 'Data pembeli: identitas, pekerjaan, penghasilan, dan pasangan — dasar kelayakan KPR.',
                'urut' => [['nama', 'asc']], 'filter' => ['status_nikah'],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama Lengkap', 't' => 'teks', 'wajib' => true, 'panjang' => 150],
                    ['k' => 'kode', 'l' => 'Kode', 't' => 'teks', 'unik' => true, 'besar' => true, 'panjang' => 30],
                    ['k' => 'nik', 'l' => 'NIK', 't' => 'teks', 'panjang' => 32, 'daftar' => false],
                    ['k' => 'telepon', 'l' => 'WhatsApp / Telepon', 't' => 'teks', 'panjang' => 30],
                    ['k' => 'email', 'l' => 'Email', 't' => 'teks', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'pekerjaan', 'l' => 'Pekerjaan', 't' => 'teks', 'panjang' => 150],
                    ['k' => 'penghasilan', 'l' => 'Penghasilan / Bulan', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'status_nikah', 'l' => 'Status Pernikahan', 't' => 'pilih', 'opsi' => ['Lajang', 'Menikah', 'Cerai']],
                    ['k' => 'nama_pasangan', 'l' => 'Nama Pasangan', 't' => 'teks', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'penghasilan_pasangan', 'l' => 'Penghasilan Pasangan', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'alamat', 'l' => 'Alamat KTP', 't' => 'panjang', 'panjang' => 500, 'daftar' => false],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'panjang', 'panjang' => 2000, 'daftar' => false],
                ],
            ],
            'booking' => [
                'judul' => 'Booking', 'grup' => 'Penjualan', 'slug' => 'booking', 'kelas' => P\Booking::class,
                'tambah' => 'Catat booking', 'ikon' => 'lock', 'ket' => 'Booking mengunci kavling yang masih tersedia; batal atau kedaluwarsa melepasnya kembali.',
                'urut' => [['tanggal', 'desc']], 'filter' => ['status', 'skema'], 'jumlah' => ['booking_fee'],
                'kolom' => [
                    ['k' => 'kode', 'l' => 'No. Booking', 't' => 'teks', 'wajib' => true, 'unik' => true, 'besar' => true, 'panjang' => 40],
                    ['k' => 'tanggal', 'l' => 'Tanggal', 't' => 'tanggal', 'wajib' => true],
                    ['k' => 'kavling', 'l' => 'Kavling', 't' => 'teks', 'wajib' => true, 'besar' => true, 'saran' => 'kavling', 'panjang' => 40],
                    ['k' => 'customer', 'l' => 'Customer', 't' => 'teks', 'wajib' => true, 'saran' => 'customer', 'panjang' => 150],
                    ['k' => 'booking_fee', 'l' => 'Booking Fee', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'skema', 'l' => 'Skema', 't' => 'pilih', 'opsi' => self::SKEMA, 'bawaan' => 'KPR'],
                    ['k' => 'kedaluwarsa', 'l' => 'Berlaku Sampai', 't' => 'tanggal', 'petunjuk' => 'Kosongkan: '.self::MASA_BOOKING.' hari sejak tanggal booking.'],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Aktif', 'Dikonversi', 'Batal', 'Kedaluwarsa'], 'lencana' => true, 'bawaan' => 'Aktif'],
                    ['k' => 'marketing', 'l' => 'Marketing', 't' => 'teks', 'saran' => 'marketing', 'panjang' => 100],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'panjang', 'panjang' => 1000, 'daftar' => false],
                ],
            ],
            'penjualan' => [
                'judul' => 'Penjualan', 'grup' => 'Penjualan', 'slug' => 'penjualan', 'kelas' => P\Penjualan::class,
                'tambah' => 'Catat penjualan', 'ikon' => 'hand-coins', 'ket' => 'Transaksi dari booking sampai akad dan serah terima; total dihitung dari harga, diskon, dan biaya tambahan.',
                'urut' => [['tanggal', 'desc']], 'filter' => ['status', 'skema'], 'jumlah' => ['total'],
                'kolom' => [
                    ['k' => 'kode', 'l' => 'No. Penjualan', 't' => 'teks', 'wajib' => true, 'unik' => true, 'besar' => true, 'panjang' => 40],
                    ['k' => 'tanggal', 'l' => 'Tanggal', 't' => 'tanggal', 'wajib' => true],
                    ['k' => 'kavling', 'l' => 'Kavling', 't' => 'teks', 'wajib' => true, 'besar' => true, 'saran' => 'kavling', 'panjang' => 40],
                    ['k' => 'customer', 'l' => 'Customer', 't' => 'teks', 'wajib' => true, 'saran' => 'customer', 'panjang' => 150],
                    ['k' => 'harga', 'l' => 'Harga Rumah', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'wajib' => true, 'daftar' => false],
                    ['k' => 'diskon', 'l' => 'Diskon', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'biaya_tambahan', 'l' => 'Biaya Tambahan', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'total', 'l' => 'Total', 't' => 'hitung', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'uang_muka', 'l' => 'Uang Muka', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'nilai_kpr', 'l' => 'Nilai KPR', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'skema', 'l' => 'Skema', 't' => 'pilih', 'opsi' => self::SKEMA, 'bawaan' => 'KPR'],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Proses', 'Akad', 'Serah Terima', 'Batal'], 'lencana' => true, 'bawaan' => 'Proses'],
                    ['k' => 'tanggal_akad', 'l' => 'Tanggal Akad', 't' => 'tanggal'],
                    ['k' => 'tanggal_serah_terima', 'l' => 'Tanggal Serah Terima', 't' => 'tanggal', 'daftar' => false],
                    ['k' => 'marketing', 'l' => 'Marketing', 't' => 'teks', 'saran' => 'marketing', 'panjang' => 100, 'daftar' => false],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'panjang', 'panjang' => 1000, 'daftar' => false],
                ],
            ],

            /* ---------- LEGAL & KPR ---------- */
            'kpr' => [
                'judul' => 'KPR & SP3K', 'grup' => 'Legal & KPR', 'slug' => 'kpr', 'kelas' => P\Kpr::class,
                'tambah' => 'Catat pengajuan KPR', 'ikon' => 'landmark', 'ket' => 'Pengajuan KPR ke bank sampai SP3K terbit; angsuran dihitung dari plafon disetujui, bunga, dan tenor.',
                'urut' => [['tanggal_ajuan', 'desc']], 'filter' => ['status', 'bank'], 'jumlah' => ['plafon'],
                'kolom' => [
                    ['k' => 'kode', 'l' => 'No. KPR', 't' => 'teks', 'wajib' => true, 'unik' => true, 'besar' => true, 'panjang' => 40],
                    ['k' => 'customer', 'l' => 'Customer', 't' => 'teks', 'wajib' => true, 'saran' => 'customer', 'panjang' => 150],
                    ['k' => 'kavling', 'l' => 'Kavling', 't' => 'teks', 'besar' => true, 'saran' => 'kavling', 'panjang' => 40, 'daftar' => false],
                    ['k' => 'bank', 'l' => 'Bank', 't' => 'teks', 'saran' => 'bank', 'panjang' => 100],
                    ['k' => 'plafon', 'l' => 'Plafon Diajukan', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'disetujui', 'l' => 'Plafon Disetujui', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'tenor', 'l' => 'Tenor', 't' => 'angka', 'des' => 0, 'satuan' => 'bulan', 'maks' => 480, 'bawaan' => 180, 'daftar' => false],
                    ['k' => 'bunga', 'l' => 'Bunga', 't' => 'angka', 'des' => 2, 'satuan' => '%/tahun', 'maks' => 50, 'daftar' => false],
                    ['k' => 'angsuran', 'l' => 'Angsuran / Bulan', 't' => 'hitung', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Draft', 'Berkas Lengkap', 'Diajukan', 'Survey', 'SP3K Terbit', 'Akad', 'Ditolak'], 'lencana' => true, 'bawaan' => 'Draft'],
                    ['k' => 'tanggal_ajuan', 'l' => 'Tanggal Diajukan', 't' => 'tanggal', 'daftar' => false],
                    ['k' => 'no_sp3k', 'l' => 'No. SP3K', 't' => 'teks', 'panjang' => 80],
                    ['k' => 'tanggal_sp3k', 'l' => 'Tanggal SP3K', 't' => 'tanggal', 'daftar' => false],
                    ['k' => 'alasan_tolak', 'l' => 'Alasan Ditolak', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'panjang', 'panjang' => 1000, 'daftar' => false],
                ],
            ],
            'legal' => [
                'judul' => 'Tahapan Legal', 'grup' => 'Legal & KPR', 'slug' => 'legal', 'kelas' => P\Legal::class,
                'tambah' => 'Catat tahapan legal', 'ikon' => 'gavel', 'ket' => 'PPJB → Akad → AJB → BPHTB → SHM → Balik Nama, beserta notaris, tenggat, dan biayanya.',
                'urut' => [['tenggat', 'asc']], 'filter' => ['tahap', 'status', 'notaris'], 'jumlah' => ['biaya'],
                'kolom' => [
                    ['k' => 'kavling', 'l' => 'Kavling', 't' => 'teks', 'wajib' => true, 'besar' => true, 'saran' => 'kavling', 'panjang' => 40],
                    ['k' => 'customer', 'l' => 'Customer', 't' => 'teks', 'saran' => 'customer', 'panjang' => 150],
                    ['k' => 'tahap', 'l' => 'Tahap', 't' => 'pilih', 'wajib' => true, 'opsi' => self::TAHAP_LEGAL],
                    ['k' => 'notaris', 'l' => 'Notaris', 't' => 'teks', 'saran' => 'notaris', 'panjang' => 150],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Menunggu', 'Proses', 'Selesai'], 'lencana' => true, 'bawaan' => 'Menunggu'],
                    ['k' => 'jadwal', 'l' => 'Jadwal', 't' => 'tanggal'],
                    ['k' => 'tenggat', 'l' => 'Tenggat', 't' => 'tanggal'],
                    ['k' => 'selesai', 'l' => 'Tanggal Selesai', 't' => 'tanggal', 'daftar' => false],
                    ['k' => 'biaya', 'l' => 'Biaya', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'nomor_dokumen', 'l' => 'Nomor Dokumen', 't' => 'teks', 'panjang' => 100, 'daftar' => false],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'panjang', 'panjang' => 1000, 'daftar' => false],
                ],
            ],
            'berkas' => [
                'judul' => 'Kelengkapan Berkas', 'grup' => 'Legal & KPR', 'slug' => 'berkas', 'kelas' => P\Berkas::class,
                'tambah' => 'Catat berkas', 'ikon' => 'file-check-2', 'ket' => 'Daftar periksa berkas tiap customer. KTP, KK, NPWP, slip gaji, dan rekening koran wajib terverifikasi sebelum KPR diajukan.',
                'urut' => [['customer', 'asc'], ['jenis', 'asc']], 'filter' => ['jenis', 'status'],
                'kolom' => [
                    ['k' => 'customer', 'l' => 'Customer', 't' => 'teks', 'wajib' => true, 'saran' => 'customer', 'panjang' => 150],
                    ['k' => 'jenis', 'l' => 'Jenis Berkas', 't' => 'pilih', 'wajib' => true, 'opsi' => self::JENIS_BERKAS],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Belum Ada', 'Diterima', 'Terverifikasi', 'Ditolak'], 'lencana' => true, 'bawaan' => 'Diterima'],
                    ['k' => 'tanggal_terima', 'l' => 'Tanggal Diterima', 't' => 'tanggal'],
                    ['k' => 'berlaku_sampai', 'l' => 'Berlaku Sampai', 't' => 'tanggal', 'daftar' => false],
                    ['k' => 'tautan', 'l' => 'Tautan Berkas', 't' => 'tautan', 'petunjuk' => 'Folder privat perusahaan (Drive, SharePoint). Berkas pribadi nasabah tidak diunggah ke halaman ini.'],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'teks', 'panjang' => 300],
                ],
            ],
            'notaris' => [
                'judul' => 'Notaris', 'grup' => 'Legal & KPR', 'slug' => 'notaris', 'kelas' => P\Notaris::class, 'master' => true,
                'tambah' => 'Tambah notaris', 'ikon' => 'book-check', 'ket' => 'Notaris/PPAT rekanan.',
                'urut' => [['nama', 'asc']],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama', 't' => 'teks', 'wajib' => true, 'unik' => true, 'panjang' => 150],
                    ['k' => 'kantor', 'l' => 'Kantor', 't' => 'teks', 'panjang' => 150],
                    ['k' => 'telepon', 'l' => 'Telepon', 't' => 'teks', 'panjang' => 30],
                    ['k' => 'email', 'l' => 'Email', 't' => 'teks', 'panjang' => 150],
                    ['k' => 'alamat', 'l' => 'Alamat', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'opsi' => $aktif, 'lencana' => true, 'bawaan' => 'Aktif'],
                ],
            ],
            'bank' => [
                'judul' => 'Bank', 'grup' => 'Legal & KPR', 'slug' => 'bank', 'kelas' => P\Bank::class, 'master' => true,
                'tambah' => 'Tambah bank', 'ikon' => 'landmark', 'ket' => 'Bank rekanan KPR beserta PIC dan bunga standarnya.',
                'urut' => [['nama', 'asc']],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama Bank', 't' => 'teks', 'wajib' => true, 'unik' => true, 'panjang' => 100],
                    ['k' => 'pic', 'l' => 'PIC', 't' => 'teks', 'panjang' => 150],
                    ['k' => 'telepon', 'l' => 'Telepon PIC', 't' => 'teks', 'panjang' => 30],
                    ['k' => 'bunga', 'l' => 'Bunga Standar', 't' => 'angka', 'des' => 2, 'satuan' => '%/tahun', 'maks' => 50],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'opsi' => $aktif, 'lencana' => true, 'bawaan' => 'Aktif'],
                ],
            ],

            /* ---------- KEUANGAN ---------- */
            'pembayaran' => [
                'judul' => 'Pembayaran', 'grup' => 'Keuangan', 'slug' => 'pembayaran', 'kelas' => P\Pembayaran::class,
                'tambah' => 'Catat pembayaran', 'ikon' => 'banknote', 'ket' => 'Tagihan dan pembayaran customer: booking fee, DP, cicilan, biaya tambahan, pencairan KPR — dengan verifikasi.',
                'urut' => [['jatuh_tempo', 'desc']], 'filter' => ['jenis', 'status'], 'jumlah' => ['jumlah'],
                'kolom' => [
                    ['k' => 'kode', 'l' => 'No. Tagihan', 't' => 'teks', 'wajib' => true, 'unik' => true, 'besar' => true, 'panjang' => 40],
                    ['k' => 'customer', 'l' => 'Customer', 't' => 'teks', 'wajib' => true, 'saran' => 'customer', 'panjang' => 150],
                    ['k' => 'kavling', 'l' => 'Kavling', 't' => 'teks', 'besar' => true, 'saran' => 'kavling', 'panjang' => 40],
                    ['k' => 'jenis', 'l' => 'Jenis', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Booking Fee', 'DP', 'Cicilan DP', 'Pelunasan', 'Biaya Tambahan', 'Pencairan KPR']],
                    ['k' => 'jumlah', 'l' => 'Jumlah', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'wajib' => true],
                    ['k' => 'jatuh_tempo', 'l' => 'Jatuh Tempo', 't' => 'tanggal'],
                    ['k' => 'tanggal_bayar', 'l' => 'Tanggal Bayar', 't' => 'tanggal'],
                    ['k' => 'metode', 'l' => 'Metode', 't' => 'pilih', 'opsi' => ['Transfer', 'Tunai', 'Virtual Account', 'Pencairan Bank'], 'daftar' => false],
                    ['k' => 'referensi', 'l' => 'No. Referensi', 't' => 'teks', 'panjang' => 100, 'daftar' => false],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Belum Bayar', 'Menunggu Verifikasi', 'Lunas', 'Ditolak'], 'lencana' => true, 'bawaan' => 'Belum Bayar'],
                    ['k' => 'bukti', 'l' => 'Bukti Bayar', 't' => 'tautan', 'daftar' => false],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                ],
            ],
            'biaya' => [
                'judul' => 'Biaya Pembangunan', 'grup' => 'Keuangan', 'slug' => 'biaya', 'kelas' => P\Biaya::class,
                'tambah' => 'Catat biaya', 'ikon' => 'coins', 'ket' => 'Realisasi biaya per proyek dan per unit — dibandingkan dengan anggaran bangun kavling.',
                'urut' => [['tanggal', 'desc']], 'filter' => ['kategori', 'proyek'], 'jumlah' => ['jumlah'],
                'kolom' => [
                    ['k' => 'tanggal', 'l' => 'Tanggal', 't' => 'tanggal', 'wajib' => true],
                    ['k' => 'proyek', 'l' => 'Proyek', 't' => 'teks', 'wajib' => true, 'saran' => 'proyek', 'panjang' => 150],
                    ['k' => 'kavling', 'l' => 'Kavling', 't' => 'teks', 'besar' => true, 'saran' => 'kavling', 'panjang' => 40, 'petunjuk' => 'Kosongkan untuk biaya umum proyek.'],
                    ['k' => 'kategori', 'l' => 'Kategori', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Material', 'Upah', 'Peralatan', 'Perizinan', 'Operasional', 'Lainnya']],
                    ['k' => 'uraian', 'l' => 'Uraian', 't' => 'teks', 'wajib' => true, 'panjang' => 300],
                    ['k' => 'jumlah', 'l' => 'Jumlah', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'wajib' => true],
                    ['k' => 'referensi', 'l' => 'No. Nota', 't' => 'teks', 'panjang' => 100, 'daftar' => false],
                    ['k' => 'bukti', 'l' => 'Bukti', 't' => 'tautan', 'daftar' => false],
                ],
            ],

            /* ---------- KONSTRUKSI ---------- */
            'progres' => [
                'judul' => 'Progres Tahapan', 'grup' => 'Konstruksi', 'slug' => 'progres', 'kelas' => P\Progres::class,
                'tambah' => 'Catat progres', 'ikon' => 'construction', 'ket' => 'Sebelas tahap berbobot per kavling. Progres unit = bobot tahap terakhir yang selesai; kavling dan site plan ikut diperbarui.',
                'urut' => [['kavling', 'asc']], 'filter' => ['tahap', 'status'],
                'kolom' => [
                    ['k' => 'kavling', 'l' => 'Kavling', 't' => 'teks', 'wajib' => true, 'besar' => true, 'saran' => 'kavling', 'panjang' => 40],
                    ['k' => 'tahap', 'l' => 'Tahap', 't' => 'pilih', 'wajib' => true, 'opsi' => $tahapBangun, 'petunjuk' => 'Bobot kumulatif: '.implode(' · ', array_map(fn ($t, $b) => "$t $b%", $tahapBangun, self::TAHAP_BANGUN))],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Belum Mulai', 'Berjalan', 'Selesai'], 'lencana' => true, 'bawaan' => 'Berjalan'],
                    ['k' => 'persen', 'l' => 'Progres Tahap', 't' => 'angka', 'des' => 0, 'satuan' => '%', 'maks' => 100],
                    ['k' => 'mulai', 'l' => 'Mulai', 't' => 'tanggal'],
                    ['k' => 'target', 'l' => 'Target', 't' => 'tanggal'],
                    ['k' => 'selesai', 'l' => 'Selesai', 't' => 'tanggal'],
                    ['k' => 'foto', 'l' => 'Foto Tahapan', 't' => 'tautan'],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                ],
            ],
            'material' => [
                'judul' => 'Master Material', 'grup' => 'Konstruksi', 'slug' => 'material', 'kelas' => P\Material::class, 'master' => true,
                'tambah' => 'Tambah material', 'ikon' => 'boxes', 'ket' => 'Material beserta harga dan pemakaian standar per unit — dasar deteksi pemborosan.',
                'urut' => [['nama', 'asc']], 'filter' => ['kategori'],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama Material', 't' => 'teks', 'wajib' => true, 'unik' => true, 'panjang' => 150],
                    ['k' => 'satuan', 'l' => 'Satuan', 't' => 'teks', 'wajib' => true, 'panjang' => 20, 'petunjuk' => 'sak, m³, batang, pcs, dus'],
                    ['k' => 'kategori', 'l' => 'Kategori', 't' => 'pilih', 'opsi' => ['Bahan Bangunan', 'Besi', 'Kayu', 'Keramik', 'Sanitair', 'Listrik', 'Cat', 'Lainnya']],
                    ['k' => 'harga_standar', 'l' => 'Harga Standar', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'pemakaian_standar', 'l' => 'Pemakaian Standar / Unit', 't' => 'angka', 'des' => 2],
                ],
            ],
            'material_masuk' => [
                'judul' => 'Material Masuk', 'grup' => 'Konstruksi', 'slug' => 'material-masuk', 'kelas' => P\MaterialMasuk::class,
                'tambah' => 'Catat material masuk', 'ikon' => 'download', 'ket' => 'Penerimaan material dari supplier, ke gudang proyek atau langsung ke kavling.',
                'urut' => [['tanggal', 'desc']], 'filter' => ['proyek', 'material'], 'jumlah' => ['total'],
                'kolom' => [
                    ['k' => 'tanggal', 'l' => 'Tanggal', 't' => 'tanggal', 'wajib' => true],
                    ['k' => 'proyek', 'l' => 'Proyek', 't' => 'teks', 'wajib' => true, 'saran' => 'proyek', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'kavling', 'l' => 'Kavling', 't' => 'teks', 'besar' => true, 'saran' => 'kavling', 'panjang' => 40],
                    ['k' => 'material', 'l' => 'Material', 't' => 'teks', 'wajib' => true, 'saran' => 'material', 'panjang' => 150],
                    ['k' => 'supplier', 'l' => 'Supplier', 't' => 'teks', 'saran' => 'supplier', 'panjang' => 150],
                    ['k' => 'jumlah', 'l' => 'Jumlah', 't' => 'angka', 'des' => 2, 'wajib' => true],
                    ['k' => 'harga_satuan', 'l' => 'Harga Satuan', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'total', 'l' => 'Total', 't' => 'hitung', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'no_faktur', 'l' => 'No. Faktur', 't' => 'teks', 'panjang' => 100, 'daftar' => false],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                ],
            ],
            'material_pakai' => [
                'judul' => 'Material Terpakai', 'grup' => 'Konstruksi', 'slug' => 'material-terpakai', 'kelas' => P\MaterialPakai::class,
                'tambah' => 'Catat pemakaian', 'ikon' => 'hammer', 'ket' => 'Pemakaian material per kavling dan tahap; dibandingkan dengan pemakaian standar per unit.',
                'urut' => [['tanggal', 'desc']], 'filter' => ['material', 'tahap'],
                'kolom' => [
                    ['k' => 'tanggal', 'l' => 'Tanggal', 't' => 'tanggal', 'wajib' => true],
                    ['k' => 'kavling', 'l' => 'Kavling', 't' => 'teks', 'wajib' => true, 'besar' => true, 'saran' => 'kavling', 'panjang' => 40],
                    ['k' => 'material', 'l' => 'Material', 't' => 'teks', 'wajib' => true, 'saran' => 'material', 'panjang' => 150],
                    ['k' => 'jumlah', 'l' => 'Jumlah', 't' => 'angka', 'des' => 2, 'wajib' => true],
                    ['k' => 'tahap', 'l' => 'Tahap', 't' => 'pilih', 'opsi' => $tahapBangun],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                ],
            ],
            'supplier' => [
                'judul' => 'Supplier', 'grup' => 'Konstruksi', 'slug' => 'supplier', 'kelas' => P\Supplier::class, 'master' => true,
                'tambah' => 'Tambah supplier', 'ikon' => 'truck', 'ket' => 'Pemasok material bangunan.',
                'urut' => [['nama', 'asc']], 'filter' => ['kategori'],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama', 't' => 'teks', 'wajib' => true, 'unik' => true, 'panjang' => 150],
                    ['k' => 'kategori', 'l' => 'Kategori', 't' => 'pilih', 'opsi' => ['Bahan Bangunan', 'Besi', 'Kayu', 'Keramik', 'Sanitair', 'Listrik', 'Cat', 'Lainnya']],
                    ['k' => 'kontak', 'l' => 'Kontak', 't' => 'teks', 'panjang' => 150],
                    ['k' => 'telepon', 'l' => 'Telepon', 't' => 'teks', 'panjang' => 30],
                    ['k' => 'alamat', 'l' => 'Alamat', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'opsi' => $aktif, 'lencana' => true, 'bawaan' => 'Aktif'],
                ],
            ],
            'tukang' => [
                'judul' => 'Tukang', 'grup' => 'Konstruksi', 'slug' => 'tukang', 'kelas' => P\Tukang::class,
                'tambah' => 'Tambah tukang', 'ikon' => 'hard-hat', 'ket' => 'Kepala tukang, tukang, dan kenek beserta keahlian dan upah hariannya.',
                'urut' => [['nama', 'asc']], 'filter' => ['peran', 'keahlian', 'status'],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama', 't' => 'teks', 'wajib' => true, 'unik' => true, 'panjang' => 150],
                    ['k' => 'telepon', 'l' => 'Telepon', 't' => 'teks', 'panjang' => 30],
                    ['k' => 'peran', 'l' => 'Peran', 't' => 'pilih', 'opsi' => ['Mandor', 'Kepala Tukang', 'Tukang', 'Kenek'], 'bawaan' => 'Tukang'],
                    ['k' => 'keahlian', 'l' => 'Keahlian', 't' => 'pilih', 'opsi' => ['Batu', 'Kayu', 'Besi', 'Listrik', 'Cat', 'Pipa', 'Umum']],
                    ['k' => 'upah_harian', 'l' => 'Upah Harian', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'mulai_kerja', 'l' => 'Mulai Kerja', 't' => 'tanggal', 'daftar' => false],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'opsi' => $aktif, 'lencana' => true, 'bawaan' => 'Aktif'],
                ],
            ],
            'kasbon' => [
                'judul' => 'Kasbon', 'grup' => 'Konstruksi', 'slug' => 'kasbon', 'kelas' => P\Kasbon::class,
                'tambah' => 'Ajukan kasbon', 'ikon' => 'hand-coins', 'ket' => 'Kasbon berjenjang: diajukan → disetujui → dibayar → lunas.',
                'urut' => [['tanggal', 'desc']], 'filter' => ['status', 'tukang'], 'jumlah' => ['jumlah', 'dilunasi'],
                'kolom' => [
                    ['k' => 'tanggal', 'l' => 'Tanggal', 't' => 'tanggal', 'wajib' => true],
                    ['k' => 'tukang', 'l' => 'Tukang', 't' => 'teks', 'wajib' => true, 'saran' => 'tukang', 'panjang' => 150],
                    ['k' => 'kavling', 'l' => 'Kavling', 't' => 'teks', 'besar' => true, 'saran' => 'kavling', 'panjang' => 40],
                    ['k' => 'jumlah', 'l' => 'Jumlah', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'wajib' => true],
                    ['k' => 'keperluan', 'l' => 'Keperluan', 't' => 'teks', 'wajib' => true, 'panjang' => 300],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Diajukan', 'Disetujui', 'Dibayar', 'Lunas', 'Ditolak'], 'lencana' => true, 'bawaan' => 'Diajukan'],
                    ['k' => 'disetujui_oleh', 'l' => 'Disetujui Oleh', 't' => 'hitung'],
                    ['k' => 'dilunasi', 'l' => 'Sudah Dilunasi', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                ],
            ],

            /* ---------- MARKETING ---------- */
            'campaign' => [
                'judul' => 'Campaign', 'grup' => 'Marketing', 'slug' => 'campaign', 'kelas' => P\Campaign::class,
                'tambah' => 'Tambah campaign', 'ikon' => 'target', 'ket' => 'Campaign dengan anggaran dan target; biaya per lead dihitung dari lead yang menyebut campaign ini.',
                'urut' => [['mulai', 'desc']], 'filter' => ['kanal', 'status'], 'jumlah' => ['anggaran'],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama Campaign', 't' => 'teks', 'wajib' => true, 'unik' => true, 'panjang' => 150],
                    ['k' => 'proyek', 'l' => 'Proyek', 't' => 'teks', 'saran' => 'proyek', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'kanal', 'l' => 'Kanal', 't' => 'pilih', 'opsi' => ['Meta Ads', 'Google Ads', 'TikTok Ads', 'WhatsApp', 'Pameran', 'Referral', 'Brosur', 'Lainnya']],
                    ['k' => 'anggaran', 'l' => 'Anggaran', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'mulai', 'l' => 'Mulai', 't' => 'tanggal'],
                    ['k' => 'selesai', 'l' => 'Selesai', 't' => 'tanggal'],
                    ['k' => 'target_lead', 'l' => 'Target Lead', 't' => 'angka', 'des' => 0],
                    ['k' => 'target_booking', 'l' => 'Target Booking', 't' => 'angka', 'des' => 0, 'daftar' => false],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'opsi' => ['Draft', 'Aktif', 'Jeda', 'Selesai'], 'lencana' => true, 'bawaan' => 'Aktif'],
                ],
            ],
            'template_wa' => [
                'judul' => 'Template WhatsApp', 'grup' => 'Marketing', 'slug' => 'template-wa', 'kelas' => P\TemplateWa::class, 'master' => true,
                'tambah' => 'Tambah template', 'ikon' => 'bell-ring', 'ket' => 'Pesan siap kirim dari pipeline. Penanda {nama}, {unit}, {proyek}, dan {marketing} diganti otomatis.',
                'urut' => [['pemicu', 'asc']],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama Template', 't' => 'teks', 'wajib' => true, 'unik' => true, 'panjang' => 100],
                    ['k' => 'pemicu', 'l' => 'Dipakai Untuk', 't' => 'pilih', 'opsi' => ['Lead Baru', 'Follow Up', 'Booking Diterima', 'Pembayaran Diverifikasi', 'SP3K Disetujui', 'Progres Pembangunan', 'Serah Terima', 'Lainnya']],
                    ['k' => 'isi', 'l' => 'Isi Pesan', 't' => 'panjang', 'wajib' => true, 'panjang' => 2000],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'opsi' => $aktif, 'lencana' => true, 'bawaan' => 'Aktif'],
                ],
            ],
            'foto' => [
                'judul' => 'Foto Kegiatan', 'grup' => 'Marketing', 'slug' => 'foto-kegiatan', 'kelas' => P\Foto::class,
                'tambah' => 'Unggah foto', 'tambahDi' => ['judul' => 'Galeri Kegiatan', 'slug' => 'galeri'], 'ikon' => 'camera',
                'ket' => 'Dokumentasi lapangan dan materi visual proyek. Foto berizin publikasi menjadi pilihan gambar di Studio Iklan; render dan ilustrasi diberi catatan "gambar ilustrasi".',
                'urut' => [['tanggal', 'desc']], 'filter' => ['kategori', 'jenis', 'publikasi'],
                'kolom' => [
                    ['k' => 'tanggal', 'l' => 'Tanggal', 't' => 'tanggal', 'wajib' => true],
                    ['k' => 'judul', 'l' => 'Judul', 't' => 'teks', 'wajib' => true, 'panjang' => 150],
                    ['k' => 'kategori', 'l' => 'Kategori', 't' => 'pilih', 'wajib' => true, 'opsi' => self::KATEGORI_FOTO],
                    ['k' => 'jenis', 'l' => 'Jenis', 't' => 'pilih', 'wajib' => true, 'opsi' => self::JENIS_FOTO, 'bawaan' => 'Foto Lapangan', 'lencana' => true],
                    ['k' => 'proyek', 'l' => 'Proyek', 't' => 'teks', 'saran' => 'proyek', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'kavling', 'l' => 'Kavling', 't' => 'teks', 'saran' => 'kavling', 'besar' => true, 'panjang' => 40],
                    ['k' => 'publikasi', 'l' => 'Izin Publikasi', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Boleh', 'Internal'], 'bawaan' => 'Boleh', 'lencana' => true,
                        'petunjuk' => 'Pilih Internal bila foto menampilkan customer yang belum memberi izin tertulis — foto Internal tidak ditawarkan di Studio Iklan.'],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'panjang', 'panjang' => 1000, 'daftar' => false],
                    ['k' => 'foto', 'l' => 'Berkas Foto', 't' => 'teks', 'sembunyi' => true],
                    ['k' => 'lebar', 'l' => 'Lebar', 't' => 'hitung', 'des' => 0, 'satuan' => 'px', 'daftar' => false],
                    ['k' => 'tinggi', 'l' => 'Tinggi', 't' => 'hitung', 'des' => 0, 'satuan' => 'px', 'daftar' => false],
                ],
            ],
            'iklan' => [
                'judul' => 'Konten Iklan', 'grup' => 'Marketing', 'slug' => 'konten-iklan', 'kelas' => P\Iklan::class,
                'tambah' => 'Tambah konten', 'ikon' => 'megaphone',
                'ket' => 'Posting LinkedIn dan kanal lain beserta caption dan hasilnya. Draf dari Studio Iklan tersimpan di sini; CTR dihitung dari klik dibagi tayangan.',
                'urut' => [['tanggal', 'desc']], 'filter' => ['saluran', 'status', 'templat'], 'jumlah' => ['tayangan', 'klik', 'lead', 'biaya'],
                'kolom' => [
                    ['k' => 'tanggal', 'l' => 'Tanggal Tayang', 't' => 'tanggal', 'wajib' => true],
                    ['k' => 'judul', 'l' => 'Judul', 't' => 'teks', 'wajib' => true, 'panjang' => 150],
                    ['k' => 'saluran', 'l' => 'Saluran', 't' => 'pilih', 'wajib' => true, 'opsi' => self::SALURAN, 'bawaan' => 'LinkedIn'],
                    ['k' => 'templat', 'l' => 'Templat', 't' => 'pilih', 'opsi' => [...self::TEMPLAT_IKLAN, 'Lainnya'], 'daftar' => false],
                    ['k' => 'proyek', 'l' => 'Proyek', 't' => 'teks', 'saran' => 'proyek', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'campaign', 'l' => 'Campaign', 't' => 'teks', 'saran' => 'campaign', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'caption', 'l' => 'Caption', 't' => 'panjang', 'panjang' => 3000, 'daftar' => false],
                    ['k' => 'tautan', 'l' => 'Tautan Posting', 't' => 'tautan', 'daftar' => false],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => self::STATUS_IKLAN, 'lencana' => true, 'bawaan' => 'Draft'],
                    ['k' => 'tayangan', 'l' => 'Tayangan', 't' => 'angka', 'des' => 0],
                    ['k' => 'klik', 'l' => 'Klik', 't' => 'angka', 'des' => 0],
                    ['k' => 'lead', 'l' => 'Lead', 't' => 'angka', 'des' => 0],
                    ['k' => 'biaya', 'l' => 'Biaya Promosi', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'ctr', 'l' => 'CTR', 't' => 'hitung', 'des' => 2, 'satuan' => '%'],
                ],
            ],
        ];
    }
}
