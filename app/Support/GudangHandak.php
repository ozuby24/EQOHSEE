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
