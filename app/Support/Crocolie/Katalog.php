<?php

namespace App\Support\Crocolie;

use App\Models\Crocolie as C;
use App\Support\Aplikasi\Katalog as Induk;

/**
 * Katalog modul Crocolie Garage — toko thrift preloved satu-penjual,
 * dipindahkan dari panel admin aplikasi Next.js Crocolie.
 *
 * Yang dipertahankan dari PRD-nya: setiap barang hanya ada satu (SKU
 * tidak dapat masuk dua pesanan yang berjalan), barang tidak dapat
 * ditayangkan sebelum grade, ukuran, dan fotonya lengkap (AC-08), drop
 * tidak dapat dibeli sebelum jam rilisnya (AC-05), dan komplain hanya
 * dalam 2×24 jam sesudah barang diterima (AC-07).
 *
 * Etalase toko, keranjang, dan pembayaran daring pembeli tetap di
 * aplikasi Crocolie; di EQOHSEE yang dipindahkan adalah sisi kerjanya —
 * katalog barang, drop, pesanan, pengemasan, komplain, voucher.
 */
final class Katalog extends Induk
{
    public const APLIKASI = 'crocolie';
    public const NAMA = 'Crocolie Garage';

    public const GRUP = ['Barang', 'Penjualan', 'Pelanggan', 'Promosi'];

    /** Hak yang dikenal aplikasi ini; `kemas` memajukan pesanan di Antrean tanpa hak mengubah data lain. */
    public const HAK = ['tambah', 'ubah', 'hapus', 'master', 'kemas'];

    public const HAK_PERAN = [
        'pemilik'  => ['tambah', 'ubah', 'hapus', 'master', 'kemas'],
        'admin'    => ['tambah', 'ubah', 'hapus', 'kemas'],
        'kemas'    => ['tambah', 'kemas'],
        'pemantau' => [],
    ];

    public const GRADE = ['A+', 'A', 'B', 'C'];
    public const GRADE_LABEL = ['A+' => 'Seperti Baru', 'A' => 'Sangat Baik', 'B' => 'Baik', 'C' => 'Layak Pakai'];
    public const ERA = ['80-an', '90-an', 'Y2K', '2010-an', 'Modern'];
    public const UKURAN_LABEL = ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'All size', '26', '27', '28', '29', '30', '31', '32', '33', '34', '36'];
    public const WARNA = ['Mauve', 'Pink', 'Merah', 'Krem', 'Putih', 'Cokelat', 'Hijau', 'Biru', 'Navy', 'Abu-abu', 'Hitam', 'Motif'];
    public const SUBTIPE = ['Kaos', 'Kemeja', 'Blus', 'Sweater', 'Cardigan', 'Rompi', 'Jaket', 'Hoodie', 'Blazer', 'Dress', 'Celana', 'Jeans', 'Rok', 'Tas', 'Syal', 'Topi'];
    public const STATUS_BARANG = ['Draf', 'Tersedia', 'Dipesan', 'Terjual', 'Arsip'];

    /** Alur pesanan; dua yang terakhir bukan pesanan berjalan. */
    public const STATUS_PESANAN = ['Menunggu Bayar', 'Dibayar', 'Dikemas', 'Dikirim', 'Diterima', 'Selesai', 'Dibatalkan', 'Refund'];
    public const PESANAN_BERHENTI = ['Dibatalkan', 'Refund'];
    public const PESANAN_LUNAS = ['Dibayar', 'Dikemas', 'Dikirim', 'Diterima', 'Selesai'];

    /** Jendela komplain sesudah pesanan diterima (jam) — AC-07. */
    public const JENDELA_KOMPLAIN_JAM = 48;

    /** Barang tayang lebih lama dari ini tanpa terjual dianggap mengendap (hari). */
    public const HARI_MENGENDAP = 30;

    /** Sell-through drop dihitung dari barang terjual dalam jam ini sejak rilis. */
    public const JAM_SELL_THROUGH = 72;

    /** Sisi foto barang — "Depan" menjadi sampul di galeri dan Studio Iklan. */
    public const SISI_FOTO = ['Depan', 'Belakang', 'Detail', 'Label', 'Tekstur', 'Cacat', 'Dipakai', 'Lainnya'];

    public const SALURAN = ['LinkedIn', 'Instagram', 'Facebook', 'TikTok', 'WhatsApp', 'Website', 'Lainnya'];
    public const TEMPLAT_IKLAN = ['Barang Pilihan', 'Drop Baru', 'Koleksi'];
    public const STATUS_IKLAN = ['Draf', 'Terjadwal', 'Tayang', 'Selesai'];

    public const HALAMAN = [
        'Barang' => [['kunci' => '_galeri', 'judul' => 'Galeri Produk', 'slug' => 'galeri', 'ikon' => 'image']],
        'Penjualan' => [['kunci' => '_antrean', 'judul' => 'Antrean Pesanan', 'slug' => 'antrean', 'ikon' => 'package']],
        'Promosi' => [['kunci' => '_studio', 'judul' => 'Studio Iklan', 'slug' => 'studio-iklan', 'ikon' => 'sparkles']],
    ];

    public const LENCANA = [
        // barang
        'Draf' => 'abu', 'Tersedia' => 'hijau', 'Dipesan' => 'emas', 'Terjual' => 'mawar', 'Arsip' => 'abu',
        'A+' => 'hijau', 'A' => 'toska', 'B' => 'emas', 'C' => 'merah',
        // pesanan
        'Menunggu Bayar' => 'abu', 'Dibayar' => 'biru', 'Dikemas' => 'emas', 'Dikirim' => 'ungu', 'Diterima' => 'toska',
        'Selesai' => 'hijau', 'Dibatalkan' => 'merah', 'Refund' => 'merah',
        // komplain, voucher, pelanggan
        'Diajukan' => 'biru', 'Ditinjau' => 'emas', 'Disetujui' => 'hijau', 'Ditolak' => 'merah',
        'Aktif' => 'hijau', 'Nonaktif' => 'abu', 'Diblokir' => 'merah', 'Ya' => 'hijau', 'Tidak' => 'abu',
        // promosi
        'Terjadwal' => 'biru', 'Tayang' => 'toska',
    ];

    protected static function susun(): array
    {
        return [
            /* ---------- BARANG ---------- */
            'produk' => [
                'judul' => 'Barang', 'grup' => 'Barang', 'slug' => 'barang', 'kelas' => C\Produk::class,
                'tambah' => 'Tambah barang', 'ikon' => 'tag',
                'ket' => 'Satu SKU satu barang. Barang baru dapat Tersedia bila grade, ukuran label & cm, dan foto depan lengkap; grade C wajib catatan cacat, grade B/C wajib foto cacat/tekstur.',
                'urut' => [['created_at', 'desc']], 'filter' => ['status', 'kategori', 'grade', 'drop'], 'jumlah' => ['harga'],
                'kolom' => [
                    ['k' => 'sku', 'l' => 'SKU', 't' => 'teks', 'wajib' => true, 'unik' => true, 'besar' => true, 'panjang' => 40],
                    ['k' => 'nama', 'l' => 'Nama Barang', 't' => 'teks', 'wajib' => true, 'panjang' => 150],
                    ['k' => 'kategori', 'l' => 'Kategori', 't' => 'teks', 'saran' => 'kategori', 'panjang' => 60, 'daftar' => false],
                    ['k' => 'subtipe', 'l' => 'Jenis', 't' => 'pilih', 'opsi' => self::SUBTIPE, 'daftar' => false],
                    ['k' => 'merek', 'l' => 'Merek', 't' => 'teks', 'saran' => 'merek', 'panjang' => 80, 'bawaan' => 'Tanpa merek'],
                    ['k' => 'era', 'l' => 'Era', 't' => 'pilih', 'opsi' => self::ERA, 'daftar' => false],
                    ['k' => 'ukuran_label', 'l' => 'Ukuran Label', 't' => 'pilih', 'opsi' => self::UKURAN_LABEL],
                    ['k' => 'ukuran_cm', 'l' => 'Ukuran (cm)', 't' => 'teks', 'panjang' => 300, 'daftar' => false, 'petunjuk' => 'Contoh: lebar dada 52 · panjang badan 70 · lebar bahu 46 · panjang lengan 60'],
                    ['k' => 'fit', 'l' => 'Fit', 't' => 'pilih', 'opsi' => ['Oversize', 'Regular', 'Slim'], 'daftar' => false],
                    ['k' => 'warna', 'l' => 'Warna', 't' => 'pilih', 'opsi' => self::WARNA, 'daftar' => false],
                    ['k' => 'bahan', 'l' => 'Bahan', 't' => 'teks', 'panjang' => 80, 'daftar' => false],
                    ['k' => 'grade', 'l' => 'Grade', 't' => 'pilih', 'opsi' => self::GRADE, 'lencana' => true, 'petunjuk' => 'A+ Seperti Baru · A Sangat Baik · B Baik · C Layak Pakai'],
                    ['k' => 'catatan_cacat', 'l' => 'Catatan Cacat', 't' => 'panjang', 'panjang' => 600, 'daftar' => false],
                    ['k' => 'harga', 'l' => 'Harga', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'wajib' => true],
                    ['k' => 'harga_asli', 'l' => 'Harga Coret', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'berat_g', 'l' => 'Berat', 't' => 'angka', 'des' => 0, 'satuan' => 'gram', 'maks' => 30000, 'bawaan' => 300, 'daftar' => false],
                    ['k' => 'foto_depan', 'l' => 'Foto Depan', 't' => 'tautan', 'daftar' => false, 'petunjuk' => 'Tautan foto, atau kosongkan bila foto sisi Depan sudah diunggah di Galeri Produk.'],
                    ['k' => 'foto_cacat', 'l' => 'Foto Cacat / Tekstur', 't' => 'tautan', 'daftar' => false, 'petunjuk' => 'Tautan foto, atau kosongkan bila foto sisi Cacat/Tekstur/Detail sudah diunggah di Galeri Produk.'],
                    ['k' => 'drop', 'l' => 'Drop', 't' => 'teks', 'saran' => 'drop', 'panjang' => 150, 'petunjuk' => 'Barang drop baru dapat dipesan sesudah jam rilisnya.'],
                    ['k' => 'batch', 'l' => 'Batch Sumber', 't' => 'teks', 'besar' => true, 'saran' => 'sumber', 'panjang' => 40, 'daftar' => false],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => self::STATUS_BARANG, 'lencana' => true, 'bawaan' => 'Draf',
                        'petunjuk' => 'Dipesan dan Terjual diatur sendiri oleh pesanan.'],
                    ['k' => 'pesanan', 'l' => 'Di Pesanan', 't' => 'hitung'],
                    ['k' => 'terbit', 'l' => 'Tayang Sejak', 't' => 'hitung', 'tipe' => 'waktu', 'daftar' => false],
                    ['k' => 'terjual', 'l' => 'Terjual Pada', 't' => 'hitung', 'tipe' => 'waktu', 'daftar' => false],
                ],
            ],
            'drop' => [
                'judul' => 'Drop', 'grup' => 'Barang', 'slug' => 'drop', 'kelas' => C\Drop::class,
                'tambah' => 'Jadwalkan drop', 'ikon' => 'calendar-clock', 'ket' => 'Rilis terjadwal (WIB). Barang di dalam drop tidak dapat dipesan sebelum jam rilisnya.',
                'urut' => [['rilis', 'desc']],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama Drop', 't' => 'teks', 'wajib' => true, 'unik' => true, 'panjang' => 150],
                    ['k' => 'nomor', 'l' => 'Nomor', 't' => 'angka', 'des' => 0, 'wajib' => true, 'unik' => true],
                    ['k' => 'tagline', 'l' => 'Tagline', 't' => 'teks', 'panjang' => 200],
                    ['k' => 'rilis', 'l' => 'Jam Rilis', 't' => 'waktu', 'wajib' => true],
                    ['k' => 'tayang', 'l' => 'Diumumkan', 't' => 'pilih', 'opsi' => ['Ya', 'Tidak'], 'lencana' => true, 'bawaan' => 'Ya'],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'panjang', 'panjang' => 1000, 'daftar' => false],
                ],
            ],
            'sumber' => [
                'judul' => 'Sumber Barang', 'grup' => 'Barang', 'slug' => 'sumber-barang', 'kelas' => C\Sumber::class,
                'tambah' => 'Catat batch', 'ikon' => 'boxes', 'ket' => 'Bukti asal-usul barang per batch: beli putus atau titip jual.',
                'urut' => [['tanggal', 'desc']], 'filter' => ['jenis'], 'jumlah' => ['jumlah_barang', 'biaya'],
                'kolom' => [
                    ['k' => 'kode', 'l' => 'Kode Batch', 't' => 'teks', 'wajib' => true, 'unik' => true, 'besar' => true, 'panjang' => 40],
                    ['k' => 'asal', 'l' => 'Asal', 't' => 'teks', 'wajib' => true, 'panjang' => 200],
                    ['k' => 'tanggal', 'l' => 'Tanggal Diperoleh', 't' => 'tanggal', 'wajib' => true],
                    ['k' => 'jenis', 'l' => 'Jenis', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Beli', 'Titip'], 'bawaan' => 'Beli'],
                    ['k' => 'jumlah_barang', 'l' => 'Jumlah Barang', 't' => 'angka', 'des' => 0],
                    ['k' => 'biaya', 'l' => 'Biaya', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'bukti', 'l' => 'Bukti', 't' => 'tautan'],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                ],
            ],
            'kategori' => [
                'judul' => 'Kategori', 'grup' => 'Barang', 'slug' => 'kategori', 'kelas' => C\Kategori::class, 'master' => true,
                'tambah' => 'Tambah kategori', 'ikon' => 'tags', 'ket' => 'Kategori etalase toko.',
                'urut' => [['urutan', 'asc'], ['nama', 'asc']],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama', 't' => 'teks', 'wajib' => true, 'unik' => true, 'panjang' => 60],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'teks', 'panjang' => 300],
                    ['k' => 'urutan', 'l' => 'Urutan', 't' => 'angka', 'des' => 0],
                ],
            ],

            /* ---------- PENJUALAN ---------- */
            'pesanan' => [
                'judul' => 'Pesanan', 'grup' => 'Penjualan', 'slug' => 'pesanan', 'kelas' => C\Pesanan::class,
                'tambah' => 'Catat pesanan', 'ikon' => 'package',
                'ket' => 'Satu barang hanya dapat masuk satu pesanan berjalan. Subtotal dari harga barang, diskon dari voucher, total dihitung server; pesanan batal atau refund mengembalikan barangnya ke etalase.',
                'urut' => [['tanggal', 'desc']], 'filter' => ['status', 'kurir', 'metode_bayar'], 'jumlah' => ['total'],
                'kolom' => [
                    ['k' => 'kode', 'l' => 'No. Pesanan', 't' => 'teks', 'wajib' => true, 'unik' => true, 'besar' => true, 'panjang' => 40],
                    ['k' => 'tanggal', 'l' => 'Waktu Pesan', 't' => 'waktu', 'wajib' => true],
                    ['k' => 'pelanggan', 'l' => 'Pelanggan', 't' => 'teks', 'wajib' => true, 'saran' => 'pelanggan', 'panjang' => 150],
                    ['k' => 'barang', 'l' => 'SKU Barang', 't' => 'teks', 'wajib' => true, 'besar' => true, 'saran' => 'sku', 'panjang' => 500, 'petunjuk' => 'Pisahkan dengan koma bila lebih dari satu: CRG-0012, CRG-0031'],
                    ['k' => 'subtotal', 'l' => 'Subtotal', 't' => 'hitung', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'ongkir', 'l' => 'Ongkir', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'asuransi', 'l' => 'Asuransi', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'voucher', 'l' => 'Voucher', 't' => 'teks', 'besar' => true, 'saran' => 'voucher', 'panjang' => 32, 'daftar' => false],
                    ['k' => 'diskon', 'l' => 'Diskon', 't' => 'hitung', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'total', 'l' => 'Total', 't' => 'hitung', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'metode_bayar', 'l' => 'Pembayaran', 't' => 'pilih', 'opsi' => ['QRIS', 'Virtual Account', 'E-Wallet', 'Transfer Bank'], 'daftar' => false],
                    ['k' => 'kurir', 'l' => 'Kurir', 't' => 'pilih', 'opsi' => ['JNE', 'J&T', 'SiCepat', 'AnterAja', 'POS Indonesia', 'GoSend', 'GrabExpress', 'Ambil Sendiri']],
                    ['k' => 'layanan', 'l' => 'Layanan', 't' => 'teks', 'panjang' => 40, 'daftar' => false],
                    ['k' => 'resi', 'l' => 'No. Resi', 't' => 'teks', 'panjang' => 60],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => self::STATUS_PESANAN, 'lencana' => true, 'bawaan' => 'Menunggu Bayar'],
                    ['k' => 'alamat', 'l' => 'Alamat Kirim', 't' => 'panjang', 'panjang' => 600, 'daftar' => false],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                    ['k' => 'dibayar', 'l' => 'Dibayar Pada', 't' => 'hitung', 'tipe' => 'waktu', 'daftar' => false],
                    ['k' => 'dikirim', 'l' => 'Dikirim Pada', 't' => 'hitung', 'tipe' => 'waktu', 'daftar' => false],
                    ['k' => 'diterima', 'l' => 'Diterima Pada', 't' => 'hitung', 'tipe' => 'waktu', 'daftar' => false],
                ],
            ],
            'komplain' => [
                'judul' => 'Komplain', 'grup' => 'Penjualan', 'slug' => 'komplain', 'kelas' => C\Komplain::class,
                'tambah' => 'Catat komplain', 'ikon' => 'shield-alert',
                'ket' => 'Komplain hanya untuk pesanan yang sudah diterima, paling lambat 2×24 jam sesudahnya, satu komplain terbuka per pesanan. Refund yang disetujui menandai pesanannya Refund.',
                'urut' => [['tanggal', 'desc']], 'filter' => ['status', 'alasan'], 'jumlah' => ['nominal'],
                'kolom' => [
                    ['k' => 'kode', 'l' => 'No. Komplain', 't' => 'teks', 'wajib' => true, 'unik' => true, 'besar' => true, 'panjang' => 40],
                    ['k' => 'tanggal', 'l' => 'Waktu Komplain', 't' => 'waktu', 'wajib' => true],
                    ['k' => 'pesanan', 'l' => 'No. Pesanan', 't' => 'teks', 'wajib' => true, 'besar' => true, 'saran' => 'pesanan', 'panjang' => 40],
                    ['k' => 'alasan', 'l' => 'Alasan', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Cacat tidak tercatat', 'Selisih ukuran', 'Barang salah']],
                    ['k' => 'uraian', 'l' => 'Uraian Pembeli', 't' => 'panjang', 'wajib' => true, 'panjang' => 2000, 'daftar' => false],
                    ['k' => 'video', 'l' => 'Video Unboxing', 't' => 'tautan', 'petunjuk' => 'Tautan berkas privat — jangan ke folder publik.'],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Diajukan', 'Ditinjau', 'Disetujui', 'Ditolak'], 'lencana' => true, 'bawaan' => 'Diajukan'],
                    ['k' => 'penyelesaian', 'l' => 'Penyelesaian', 't' => 'pilih', 'opsi' => ['Refund', 'Voucher']],
                    ['k' => 'nominal', 'l' => 'Nominal', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'keputusan', 'l' => 'Catatan Keputusan', 't' => 'panjang', 'panjang' => 1000, 'daftar' => false],
                ],
            ],
            'voucher' => [
                'judul' => 'Voucher', 'grup' => 'Penjualan', 'slug' => 'voucher', 'kelas' => C\Voucher::class, 'master' => true,
                'tambah' => 'Buat voucher', 'ikon' => 'percent', 'ket' => 'Potongan nominal atau persen dengan minimal belanja, kuota, dan batas per pelanggan. Hanya pemilik yang mengelola.',
                'urut' => [['berakhir', 'desc']], 'filter' => ['status', 'jenis'],
                'kolom' => [
                    ['k' => 'kode', 'l' => 'Kode', 't' => 'teks', 'wajib' => true, 'unik' => true, 'besar' => true, 'panjang' => 32, 'petunjuk' => 'Huruf kapital, angka, - dan _ (3–32 karakter).'],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'teks', 'panjang' => 200],
                    ['k' => 'jenis', 'l' => 'Jenis', 't' => 'pilih', 'wajib' => true, 'opsi' => ['Nominal', 'Persen'], 'bawaan' => 'Nominal'],
                    ['k' => 'nilai', 'l' => 'Nilai', 't' => 'angka', 'des' => 0, 'wajib' => true, 'min' => 1, 'petunjuk' => 'Rupiah untuk Nominal, persen (1–100) untuk Persen.'],
                    ['k' => 'maks_diskon', 'l' => 'Diskon Maksimal', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'min_belanja', 'l' => 'Minimal Belanja', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp'],
                    ['k' => 'kuota', 'l' => 'Kuota', 't' => 'angka', 'des' => 0],
                    ['k' => 'batas_pelanggan', 'l' => 'Batas per Pelanggan', 't' => 'angka', 'des' => 0, 'bawaan' => 1, 'daftar' => false],
                    ['k' => 'mulai', 'l' => 'Mulai', 't' => 'tanggal'],
                    ['k' => 'berakhir', 'l' => 'Berakhir', 't' => 'tanggal'],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'opsi' => ['Aktif', 'Nonaktif'], 'lencana' => true, 'bawaan' => 'Aktif'],
                ],
            ],

            /* ---------- PELANGGAN ---------- */
            'pelanggan' => [
                'judul' => 'Pelanggan', 'grup' => 'Pelanggan', 'slug' => 'pelanggan', 'kelas' => C\Pelanggan::class,
                'tambah' => 'Tambah pelanggan', 'ikon' => 'users', 'ket' => 'Pembeli beserta Ukuran Saya, persetujuan WhatsApp, dan catatan. Pelanggan diblokir tidak dapat dicatatkan pesanan baru.',
                'urut' => [['nama', 'asc']], 'filter' => ['status', 'kota'],
                'kolom' => [
                    ['k' => 'nama', 'l' => 'Nama', 't' => 'teks', 'wajib' => true, 'unik' => true, 'panjang' => 150],
                    ['k' => 'email', 'l' => 'Email', 't' => 'teks', 'unik' => true, 'panjang' => 150],
                    ['k' => 'telepon', 'l' => 'WhatsApp', 't' => 'teks', 'panjang' => 30],
                    ['k' => 'kota', 'l' => 'Kota', 't' => 'teks', 'panjang' => 100],
                    ['k' => 'ukuran_saya', 'l' => 'Ukuran Saya (cm)', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                    ['k' => 'setuju_wa', 'l' => 'Setuju Dihubungi WA', 't' => 'pilih', 'opsi' => ['Ya', 'Tidak'], 'bawaan' => 'Tidak', 'daftar' => false],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'opsi' => ['Aktif', 'Diblokir'], 'lencana' => true, 'bawaan' => 'Aktif'],
                    ['k' => 'catatan', 'l' => 'Catatan', 't' => 'teks', 'panjang' => 300, 'daftar' => false],
                ],
            ],

            /* ---------- FOTO & PROMOSI ---------- */
            'foto' => [
                'judul' => 'Foto Produk', 'grup' => 'Barang', 'slug' => 'foto-produk', 'kelas' => C\Foto::class,
                'tambah' => 'Unggah foto', 'tambahDi' => ['judul' => 'Galeri Produk', 'slug' => 'galeri'], 'ikon' => 'camera',
                'ket' => 'Foto tiap barang: depan, belakang, detail, label, dan cacatnya. Foto sisi Depan menjadi sampul di galeri dan Studio Iklan.',
                'urut' => [['produk', 'asc'], ['urutan', 'asc']], 'filter' => ['jenis'],
                'kolom' => [
                    ['k' => 'produk', 'l' => 'SKU', 't' => 'teks', 'wajib' => true, 'saran' => 'sku_semua', 'besar' => true, 'panjang' => 40],
                    ['k' => 'jenis', 'l' => 'Sisi', 't' => 'pilih', 'wajib' => true, 'opsi' => self::SISI_FOTO, 'bawaan' => 'Depan'],
                    ['k' => 'urutan', 'l' => 'Urutan', 't' => 'angka', 'des' => 0],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'teks', 'panjang' => 300],
                    ['k' => 'foto', 'l' => 'Berkas Foto', 't' => 'teks', 'sembunyi' => true],
                    ['k' => 'lebar', 'l' => 'Lebar', 't' => 'hitung', 'des' => 0, 'satuan' => 'px', 'daftar' => false],
                    ['k' => 'tinggi', 'l' => 'Tinggi', 't' => 'hitung', 'des' => 0, 'satuan' => 'px', 'daftar' => false],
                ],
            ],
            'iklan' => [
                'judul' => 'Konten Iklan', 'grup' => 'Promosi', 'slug' => 'konten-iklan', 'kelas' => C\Iklan::class,
                'tambah' => 'Tambah konten', 'ikon' => 'megaphone',
                'ket' => 'Posting LinkedIn, Instagram, dan kanal lain beserta caption dan hasilnya. Draf dari Studio Iklan tersimpan di sini; CTR dihitung dari klik dibagi tayangan.',
                'urut' => [['tanggal', 'desc']], 'filter' => ['saluran', 'status', 'templat'], 'jumlah' => ['tayangan', 'klik', 'pesanan', 'biaya'],
                'kolom' => [
                    ['k' => 'tanggal', 'l' => 'Tanggal Tayang', 't' => 'tanggal', 'wajib' => true],
                    ['k' => 'judul', 'l' => 'Judul', 't' => 'teks', 'wajib' => true, 'panjang' => 150],
                    ['k' => 'saluran', 'l' => 'Saluran', 't' => 'pilih', 'wajib' => true, 'opsi' => self::SALURAN, 'bawaan' => 'LinkedIn'],
                    ['k' => 'templat', 'l' => 'Templat', 't' => 'pilih', 'opsi' => [...self::TEMPLAT_IKLAN, 'Lainnya'], 'daftar' => false],
                    ['k' => 'drop', 'l' => 'Drop', 't' => 'teks', 'saran' => 'drop', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'caption', 'l' => 'Caption', 't' => 'panjang', 'panjang' => 3000, 'daftar' => false],
                    ['k' => 'tautan', 'l' => 'Tautan Posting', 't' => 'tautan', 'daftar' => false],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => self::STATUS_IKLAN, 'lencana' => true, 'bawaan' => 'Draf'],
                    ['k' => 'tayangan', 'l' => 'Tayangan', 't' => 'angka', 'des' => 0],
                    ['k' => 'klik', 'l' => 'Klik', 't' => 'angka', 'des' => 0],
                    ['k' => 'pesanan', 'l' => 'Pesanan', 't' => 'angka', 'des' => 0],
                    ['k' => 'biaya', 'l' => 'Biaya Promosi', 't' => 'angka', 'des' => 0, 'satuan' => 'Rp', 'daftar' => false],
                    ['k' => 'ctr', 'l' => 'CTR', 't' => 'hitung', 'des' => 2, 'satuan' => '%'],
                ],
            ],
        ];
    }
}
