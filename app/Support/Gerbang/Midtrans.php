<?php

namespace App\Support\Gerbang;

use App\Models\Pembelian\Pesanan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Midtrans Snap — halaman bayar ter-hosting (QRIS, VA, e-wallet, kartu).
 *
 * Rahasia (MIDTRANS_SERVER_KEY) hanya di .env. Tanda tangan notifikasi:
 *   signature_key == sha512(order_id . status_code . gross_amount . server_key)
 * Lunas = transaction_status 'settlement', atau 'capture' dengan
 * fraud_status 'accept'. Peramban yang kembali dari Midtrans TIDAK pernah
 * mengubah status — hanya notifikasi bertanda tangan sah dan rekonsiliasi.
 */
final class Midtrans
{
    /** Snap token Midtrans berlaku 24 jam; dipakai ulang bila masih muda. */
    private const JAM_PAKAI_ULANG = 20;

    public static function aktif(): bool
    {
        return config('anggota.gerbang') === 'midtrans' && filled(config('anggota.midtrans.server_key'));
    }

    private static function snap(): string
    {
        return config('anggota.midtrans.produksi')
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';
    }

    private static function api(): string
    {
        return config('anggota.midtrans.produksi') ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
    }

    /**
     * Buat transaksi Snap (atau pakai ulang yang masih berlaku); isi
     * ref_gerbang & url_bayar pesanan. Mengembalikan alamat bayar.
     */
    public static function buat(Pesanan $p): string
    {
        if (! self::aktif()) throw new RuntimeException('Gateway Midtrans belum dikonfigurasi.');
        if ((int) $p->total < 1) throw new RuntimeException('Tagihan nol rupiah tidak dibayar lewat gateway.');

        if ($p->url_bayar && $p->ref_gerbang && self::masihMuda($p->ref_gerbang)) return $p->url_bayar;

        $ref = substr($p->no_pesanan ?: 'INV'.$p->id, 0, 40).'-'.base_convert((string) now()->timestamp, 10, 36);

        $res = Http::withBasicAuth((string) config('anggota.midtrans.server_key'), '')
            ->acceptJson()->timeout(20)
            ->post(self::snap(), [
                'transaction_details' => ['order_id' => $ref, 'gross_amount' => (int) $p->total],
                'customer_details' => array_filter([
                    'first_name' => mb_substr((string) ($p->pembeli_nama ?: $p->pembeli_perusahaan ?: 'Pelanggan'), 0, 50),
                    'email' => $p->pembeli_email ?: null,
                ]),
                'callbacks' => ['finish' => route('bayar.menunggu', $p->token)],
                'expiry' => ['unit' => 'hours', 'duration' => 24],
            ]);

        if (! $res->successful() || ! $res->json('redirect_url')) {
            throw new RuntimeException('Midtrans menolak membuat transaksi (HTTP '.$res->status().').');
        }

        $p->forceFill(['gerbang' => 'midtrans', 'ref_gerbang' => $ref, 'url_bayar' => (string) $res->json('redirect_url')])->save();

        return $p->url_bayar;
    }

    /** Baca & periksa notifikasi. null = tanda tangan tidak sah / isi tidak lengkap. */
    public static function baca(Request $r): ?EventBayar
    {
        return self::dariIsi((array) $r->json()->all() ?: $r->all());
    }

    /** Tanya status transaksi (rekonsiliasi). */
    public static function status(Pesanan $p): ?EventBayar
    {
        if (! self::aktif() || ! $p->ref_gerbang) return null;

        $res = Http::withBasicAuth((string) config('anggota.midtrans.server_key'), '')
            ->acceptJson()->timeout(20)->get(self::api().'/v2/'.rawurlencode($p->ref_gerbang).'/status');

        return $res->successful() ? self::dariIsi((array) $res->json()) : null;
    }

    public static function dariIsi(array $d): ?EventBayar
    {
        $kunci = (string) config('anggota.midtrans.server_key');
        foreach (['order_id', 'status_code', 'gross_amount', 'signature_key', 'transaction_status'] as $wajib) {
            if (! isset($d[$wajib]) || ! is_scalar($d[$wajib])) return null;
        }
        if ($kunci === '') return null;

        $harus = hash('sha512', $d['order_id'].$d['status_code'].$d['gross_amount'].$kunci);
        if (! hash_equals($harus, (string) $d['signature_key'])) return null;

        $ts = (string) $d['transaction_status'];
        $status = match (true) {
            $ts === 'settlement' => EventBayar::LUNAS,
            $ts === 'capture' => (($d['fraud_status'] ?? 'accept') === 'accept') ? EventBayar::LUNAS : EventBayar::MENUNGGU,
            $ts === 'pending' => EventBayar::MENUNGGU,
            $ts === 'expire' => EventBayar::KEDALUWARSA,
            in_array($ts, ['refund', 'partial_refund', 'chargeback', 'partial_chargeback'], true) => EventBayar::DIKEMBALIKAN,
            default => EventBayar::GAGAL,   // deny · cancel · failure
        };

        return new EventBayar(
            idEvent: substr(($d['transaction_id'] ?? $d['order_id']).':'.$ts, 0, 120),
            ref: (string) $d['order_id'],
            status: $status,
            jumlah: (int) round((float) $d['gross_amount']),
            kanal: isset($d['payment_type']) ? substr((string) $d['payment_type'], 0, 30) : null,
            biaya: null,
            dibayarPada: $d['settlement_time'] ?? $d['transaction_time'] ?? null,
        );
    }

    private static function masihMuda(string $ref): bool
    {
        $akhiran = substr($ref, (int) strrpos($ref, '-') + 1);
        $waktu = (int) base_convert($akhiran, 36, 10);

        return $waktu > 0 && now()->timestamp - $waktu < self::JAM_PAKAI_ULANG * 3600;
    }
}
