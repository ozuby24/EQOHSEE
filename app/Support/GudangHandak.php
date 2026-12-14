<?php

namespace App\Support;

/**
 * Aturan juru ledak dan buku gudang bahan peledak (Update 70).
 *
 * Bahan peledak adalah barang yang diawasi kepolisian dan Kepala
 * Inspektur Tambang: setiap kilogram yang masuk harus dapat ditunjukkan
 * ke mana perginya, dan selisih sekecil apa pun antara buku dan fisik
 * harus dilaporkan. Karena itu stok di sini tidak pernah disunting;
 * ia selalu dihitung dari mutasinya.
 */
final class GudangHandak
{
    public const KELAS_JURU = [
        'kelas-1' => 'Juru ledak kelas I',
        'kelas-2' => 'Juru ledak kelas II',
        'pengawas' => 'Pengawas peledakan',
    ];

    public const JENIS_GUDANG = [
        'utama' => 'Gudang utama',
        'sementara' => 'Gudang sementara',
        'mmu' => 'Mobile manufacturing unit (MMU)',
    ];

    public const GOLONGAN = [
        'bahan-peledak' => 'Bahan peledak (ANFO, emulsi)',
        'penguat' => 'Penguat (booster, primer)',
        'detonator' => 'Detonator',
        'sumbu' => 'Sumbu ledak, sumbu api',
        'lain' => 'Lainnya',
    ];

    public const SATUAN = ['kg', 'buah', 'm'];

    public const JENIS_MUTASI = [
        'masuk' => 'Penerimaan',
        'keluar' => 'Pengeluaran untuk peledakan',
        'kembali' => 'Pengembalian sisa',
        'musnah' => 'Pemusnahan (rusak, kedaluwarsa)',
        'koreksi' => 'Koreksi buku',
    ];

    /** KIM atau izin gudang yang habis dalam sekian hari diperingatkan. */
    public const SEGERA_HARI = 30;

    /** Selisih rekonsiliasi peledakan yang diperingatkan, persen dari rencana. */
    public const AMBANG_SELISIH_PERSEN = 10;

    /* ═══════════ pengamanan hari peledakan (Update 71) ═══════════ */

    /** Radius pengamanan paling kecil, meter. Radius orang juga tidak boleh kurang dari radius lemparan rencananya. */
    public const RADIUS_ORANG_MIN = 500;
    public const RADIUS_ALAT_MIN = 300;

    /** Waktu tunggu sesudah tembak sebelum siapa pun boleh mendekat untuk pemeriksaan, menit. */
    public const TUNGGU_PASCA_MENIT = 5;

    /** Waktu tunggu sebelum lubang misfire boleh didekati untuk ditangani, menit. */
    public const TUNGGU_MISFIRE_MENIT = 30;

    public const STATUS_PENGAMANAN = [
        'persiapan' => 'Persiapan',
        'terkunci' => 'Area terkunci',
        'ditembak' => 'Sudah ditembak',
        'aman' => 'Aman (all clear)',
        'batal' => 'Dibatalkan',
    ];

    public const CARA_MISFIRE = [
        'ledak-ulang' => 'Diledakkan ulang',
        'netralisasi' => 'Dinetralkan (dibilas air, dsb.)',
        'bongkar-hati-hati' => 'Dibongkar hati-hati oleh juru ledak',
    ];

    /** Arah mutasi terhadap stok. */
    public static function arah(string $jenis, float $jumlah): float
    {
        return match ($jenis) {
            'masuk', 'kembali' => abs($jumlah),
            'keluar', 'musnah' => -abs($jumlah),
            default => $jumlah,
        };
    }

    /** Golongan yang dihitung ke kapasitas bahan peledak gudang (kg). */
    public static function hitungKg(string $golongan): bool
    {
        return in_array($golongan, ['bahan-peledak', 'penguat'], true);
    }
}
