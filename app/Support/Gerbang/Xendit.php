<?php

namespace App\Support\Gerbang;

use App\Models\Pembelian\Pesanan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Xendit Invoice — halaman bayar ter-hosting (QRIS, VA, e-wallet, kartu, ritel).
 *
 * Keaslian notifikasi: header `x-callback-token` harus SAMA dengan token
 * verifikasi di dasbor Xendit (Settings → Callbacks). Lunas = status
 * PAID atau SETTLED. Nominal dicocokkan dengan `amount` tagihan yang kita
 * buat sendiri; biaya yang dibebankan ke pembeli tidak mengubahnya.
 */
final class Xendit implements GerbangBayar
{
    private const API = 'https://api.xendit.co';

    public function kode(): string
    {
        return Gerbang::XENDIT;
    }

    public static function kunciRahasia(): string
    {
        return Gerbang::rahasia('xendit.secret_key', config('anggota.xendit.secret_key'));
    }

    public static function tokenCallback(): string
    {
        return Gerbang::rahasia('xendit.callback_token', config('anggota.xendit.callback_token'));
    }

    public function siap(): bool
    {
        return self::kunciRahasia() !== '' && self::tokenCallback() !== '';
    }

    public function buat(Pesanan $p): string
    {
        if (! $this->siap()) throw new RuntimeException('Gateway Xendit belum dikonfigurasi.');
        if ((int) $p->total < 1) throw new RuntimeException('Tagihan nol rupiah tidak dibayar lewat gateway.');

        if ($p->gerbang === Gerbang::XENDIT && $p->url_bayar && $p->ref_gerbang && Gerbang::masihMuda($p->ref_gerbang)) {
            return $p->url_bayar;
        }

        $ref = Gerbang::ref($p);

        $res = Http::withBasicAuth(self::kunciRahasia(), '')
            ->acceptJson()->timeout(20)
            ->post(self::API.'/v2/invoices', array_filter([
                'external_id' => $ref,
                'amount' => (int) $p->total,
                'currency' => 'IDR',
                'description' => 'Tagihan '.($p->no_pesanan ?: '#'.$p->id).' — '.config('app.name'),
                'invoice_duration' => 86400,
                'payer_email' => filter_var($p->pembeli_email, FILTER_VALIDATE_EMAIL) ? $p->pembeli_email : null,
                'customer' => ['given_names' => mb_substr((string) ($p->pembeli_nama ?: 'Pelanggan'), 0, 50)],
                'success_redirect_url' => route('bayar.menunggu', $p->token),
                'failure_redirect_url' => route('pembelian.bayar', $p->token),
            ], fn ($v) => $v !== null));

        if (! $res->successful() || ! $res->json('invoice_url')) {
            throw new RuntimeException('Xendit menolak membuat tagihan (HTTP '.$res->status().').');
        }

        $p->forceFill(['gerbang' => Gerbang::XENDIT, 'ref_gerbang' => $ref, 'url_bayar' => (string) $res->json('invoice_url')])->save();

        return $p->url_bayar;
    }

    public function bacaWebhook(Request $r): ?EventBayar
    {
        $harus = self::tokenCallback();
        if ($harus === '' || ! hash_equals($harus, (string) $r->header('x-callback-token'))) return null;

        return self::dariIsi((array) ($r->json()->all() ?: $r->all()));
    }

    public function status(Pesanan $p): ?EventBayar
    {
        if (! $this->siap() || ! $p->ref_gerbang) return null;

        $res = Http::withBasicAuth(self::kunciRahasia(), '')->acceptJson()->timeout(20)
            ->get(self::API.'/v2/invoices', ['external_id' => $p->ref_gerbang]);
        if (! $res->successful()) return null;

        $baris = $res->json();
        $isi = is_array($baris) && array_is_list($baris) ? ($baris[0] ?? null) : $baris;

        return is_array($isi) ? self::dariIsi($isi) : null;
    }

    /** Normalkan isi tagihan Xendit (notifikasi yang sudah diverifikasi, atau jawaban API). */
    public static function dariIsi(array $d): ?EventBayar
    {
        foreach (['external_id', 'status', 'amount'] as $wajib) {
            if (! isset($d[$wajib]) || ! is_scalar($d[$wajib])) return null;
        }

        $st = strtoupper((string) $d['status']);
        $status = match ($st) {
            'PAID', 'SETTLED' => EventBayar::LUNAS,
            'PENDING' => EventBayar::MENUNGGU,
            'EXPIRED' => EventBayar::KEDALUWARSA,
            default => EventBayar::GAGAL,
        };

        return new EventBayar(
            idEvent: substr(($d['id'] ?? $d['external_id']).':'.$st, 0, 120),
            ref: (string) $d['external_id'],
            status: $status,
            jumlah: (int) round((float) $d['amount']),
            kanal: isset($d['payment_channel']) || isset($d['payment_method'])
                ? substr((string) ($d['payment_channel'] ?? $d['payment_method']), 0, 30) : null,
            biaya: isset($d['fees_paid_amount']) ? (int) round((float) $d['fees_paid_amount']) : null,
            dibayarPada: $d['paid_at'] ?? null,
        );
    }
}
