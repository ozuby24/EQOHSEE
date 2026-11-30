<?php

namespace App\Support\Gerbang;

use App\Models\Pembelian\Pesanan;
use Illuminate\Http\Request;

/** Antarmuka gateway pembayaran (FSD §8.1). Setiap gateway: buat, baca notifikasi, tanya status. */
interface GerbangBayar
{
    public function kode(): string;

    /** Kunci yang diperlukan sudah diisi. */
    public function siap(): bool;

    /** Buat (atau pakai ulang) transaksi di gateway; isi ref_gerbang & url_bayar; kembalikan alamat bayar. */
    public function buat(Pesanan $p): string;

    /** Periksa keaslian notifikasi; null = tidak sah. */
    public function bacaWebhook(Request $r): ?EventBayar;

    /** Tanya status transaksi (rekonsiliasi). */
    public function status(Pesanan $p): ?EventBayar;
}
