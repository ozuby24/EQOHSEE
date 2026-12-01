<?php

namespace App\Support\Gerbang;

use App\Models\Pembelian\Pesanan;
use App\Models\Pengaturan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Gerbang pembayaran SIMULASI — uji alur QRIS otomatis tanpa uang (PASANG Update 35).
 *
 * Meniru yang dilakukan Midtrans/Xendit: tagihan mendapat transaksi gateway
 * (ref), halaman bayarnya menampilkan QRIS dinamis bernominal tepat, dan
 * pelunasan datang sebagai NOTIFIKASI bertanda tangan yang diproses
 * ProsesBayar — jalur yang sama persis dengan webhook sungguhan: nominal
 * dicocokkan, peristiwa kembar diabaikan, lalu tagihan lunas dan langganan
 * aktif dalam satu transaksi. Yang diuji karena itu benar-benar jalur yang
 * nanti dilalui uang sungguhan.
 *
 * ── TIDAK PERNAH MENJADI GERBANG PELANGGAN ──
 *
 * Gerbang ini tidak dapat dipilih sebagai gateway aktif dan tidak dikenal
 * rute webhook dari luar (Gerbang::untuk tidak memulangkannya), jadi
 * notifikasinya tidak dapat dikirim siapa pun dari internet. Pelunasan
 * simulasi hanya dapat ditekan admin, atau akun penguji yang didaftarkan
 * admin — dan penguji hanya atas tagihannya sendiri. Pembayaran simulasi
 * bertanda gerbang 'simulasi' dan tidak dihitung sebagai pendapatan.
 */
final class Simulasi implements GerbangBayar
{
    public const STATUS = [EventBayar::LUNAS, EventBayar::GAGAL, EventBayar::KEDALUWARSA];

    public function kode(): string
    {
        return Gerbang::SIMULASI;
    }

    public function siap(): bool
    {
        return (bool) config('anggota.simulasi_bayar', true);
    }

    public function buat(Pesanan $p): string
    {
        if (! $this->siap()) throw new RuntimeException('Simulasi pembayaran dimatikan di server ini.');
        if ((int) $p->total < 1) throw new RuntimeException('Tagihan nol rupiah tidak dibayar lewat gateway.');

        if ($p->gerbang !== Gerbang::SIMULASI || ! $p->ref_gerbang || ! Gerbang::masihMuda($p->ref_gerbang)) {
            $p->forceFill([
                'gerbang' => Gerbang::SIMULASI, 'ref_gerbang' => Gerbang::ref($p),
                'url_bayar' => route('bayar.simulasi', $p->token),
            ])->save();
        }

        return (string) $p->url_bayar;
    }

    /**
     * Notifikasi yang akan dikirim gateway sesudah pelanggan memindai QRIS —
     * lengkap dengan tanda tangannya, seperti signature_key Midtrans.
     *
     * @return array<string,mixed>
     */
    public static function notifikasi(Pesanan $p, string $status = EventBayar::LUNAS): array
    {
        $isi = [
            'id_event' => 'sim-'.Str::lower(Str::random(20)),
            'ref'      => (string) $p->ref_gerbang,
            'status'   => $status,
            'jumlah'   => (int) $p->total,
            'kanal'    => 'qris',
            'waktu'    => now()->toIso8601String(),
        ];
        $isi['tanda_tangan'] = self::tanda($isi);

        return $isi;
    }

    public function bacaWebhook(Request $r): ?EventBayar
    {
        return self::dariIsi((array) ($r->json()->all() ?: $r->all()));
    }

    /** Periksa keaslian notifikasi; null = tidak sah. */
    public static function dariIsi(array $d): ?EventBayar
    {
        foreach (['id_event', 'ref', 'status', 'jumlah', 'tanda_tangan'] as $wajib) {
            if (! isset($d[$wajib]) || ! is_scalar($d[$wajib])) return null;
        }
        if (! hash_equals(self::tanda($d), (string) $d['tanda_tangan'])) return null;
        if (! in_array($d['status'], self::STATUS, true)) return null;

        return new EventBayar(
            (string) $d['id_event'], (string) $d['ref'], (string) $d['status'], (int) $d['jumlah'],
            (string) ($d['kanal'] ?? 'qris'), 0, isset($d['waktu']) ? (string) $d['waktu'] : null,
        );
    }

    /** Tidak ada pihak luar yang dapat ditanya — status datang dari simulator. */
    public function status(Pesanan $p): ?EventBayar
    {
        return null;
    }

    /**
     * Boleh menekan simulator pada tagihan ini? Admin: semua tagihan.
     * Penguji (surel di Monetisasi → Pengaturan): hanya tagihannya sendiri.
     */
    public static function boleh(?User $u, Pesanan $p): bool
    {
        if (! $u || ! (new self())->siap()) return false;
        if ($u->isAdmin()) return true;
        if (! in_array(strtolower((string) $u->email), self::penguji(), true)) return false;

        return (int) $p->dibuat_oleh === (int) $u->id
            || ($p->company_id && (int) $p->company_id === (int) $u->company_id && ! $u->company?->demo);
    }

    /** Surel akun penguji: isian admin, lalu ANGGOTA_PENGUJI_BAYAR. */
    public static function penguji(): array
    {
        $teks = Pengaturan::ambil('bayar.simulasi.penguji') ?? (string) config('anggota.penguji_bayar', '');

        return array_values(array_unique(array_filter(array_map(
            fn ($e) => strtolower(trim($e)), preg_split('/[\s,;]+/', (string) $teks) ?: []))));
    }

    private static function tanda(array $isi): string
    {
        $kunci = hash_hmac('sha256', 'eqohsee-gerbang-simulasi', (string) config('app.key'));

        return hash_hmac('sha256', implode('|', [$isi['id_event'], $isi['ref'], $isi['status'], (int) $isi['jumlah']]), $kunci);
    }
}
