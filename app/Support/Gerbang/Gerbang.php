<?php

namespace App\Support\Gerbang;

use App\Models\Pengaturan;

/**
 * Pemilih gateway pembayaran. Pilihan & kunci dapat diisi admin dari
 * Monetization Center (tersimpan di app_settings; rahasia terenkripsi
 * APP_KEY), dengan .env sebagai cadangan — sehingga gateway dapat
 * dinyalakan tanpa menyunting berkas di server.
 *
 *   manual   — QRIS/transfer + verifikasi admin (selalu tersedia)
 *   midtrans — Midtrans Snap
 *   xendit   — Xendit Invoice
 */
final class Gerbang
{
    public const MANUAL   = 'manual';
    public const MIDTRANS = 'midtrans';
    public const XENDIT   = 'xendit';
    /** Uji alur otomatis tanpa uang (Update 35). Bukan PILIHAN gateway aktif — lihat Simulasi. */
    public const SIMULASI = 'simulasi';

    public const PILIHAN = [self::MANUAL, self::MIDTRANS, self::XENDIT];

    public const LABEL = [
        self::MANUAL   => 'Manual (QRIS/transfer + verifikasi admin)',
        self::MIDTRANS => 'Midtrans Snap',
        self::XENDIT   => 'Xendit Invoice',
        self::SIMULASI => 'Simulasi (uji, tanpa uang)',
    ];

    /** Gateway yang dipilih (belum tentu siap). */
    public static function kode(): string
    {
        $k = Pengaturan::ambil('bayar.gerbang') ?: (string) config('anggota.gerbang', self::MANUAL);

        return in_array($k, self::PILIHAN, true) ? $k : self::MANUAL;
    }

    /** Gateway otomatis yang dipilih DAN siap dipakai; null = manual. */
    public static function aktif(): ?GerbangBayar
    {
        $g = self::untuk(self::kode());

        return $g && $g->siap() ? $g : null;
    }

    public static function untuk(?string $kode): ?GerbangBayar
    {
        return match ($kode) {
            self::MIDTRANS => new Midtrans(),
            self::XENDIT   => new Xendit(),
            default        => null,
        };
    }

    /** Rahasia: app_settings terenkripsi lebih dulu, lalu nilai cadangan (.env). */
    public static function rahasia(string $kunci, mixed $cadangan = null): string
    {
        return (string) (Pengaturan::rahasia('bayar.'.$kunci) ?: $cadangan ?: '');
    }

    public static function nilai(string $kunci, mixed $cadangan = null): string
    {
        $isi = Pengaturan::ambil('bayar.'.$kunci);

        return (string) ($isi !== null && $isi !== '' ? $isi : ($cadangan ?? ''));
    }

    /** Ref transaksi gateway: nomor tagihan + cap waktu base-36 (unik per percobaan). */
    public static function ref(\App\Models\Pembelian\Pesanan $p): string
    {
        return substr($p->no_pesanan ?: 'INV'.$p->id, 0, 40).'-'.base_convert((string) now()->timestamp, 10, 36);
    }

    /** Transaksi gateway dipakai ulang bila dibuat kurang dari $jam jam lalu. */
    public static function masihMuda(string $ref, int $jam = 20): bool
    {
        $akhiran = substr($ref, (int) strrpos($ref, '-') + 1);
        $waktu = (int) base_convert($akhiran, 36, 10);

        return $waktu > 0 && now()->timestamp - $waktu < $jam * 3600;
    }
}
