<?php

namespace App\Support\Gerbang;

use App\Models\Pembelian\{Pembayaran, Pesanan, Webhook};
use App\Support\Pembelian;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\{DB, Log};

/**
 * Memproses peristiwa pembayaran dari gateway (webhook atau rekonsiliasi).
 *
 * ATURAN WAJIB (FSD §8.3):
 *  1. Redirect peramban tidak pernah mengubah status — hanya ini.
 *  2. Nominal dari gateway harus SAMA dengan total tagihan; berbeda →
 *     galat, tidak diaktifkan, dicatat untuk admin.
 *  3. Peristiwa yang sama (gerbang + id_event) diproses sekali; tagihan
 *     yang sudah lunas diabaikan.
 *  4. Status lunas dan seluruh aktivasinya dalam SATU transaksi DB.
 */
final class ProsesBayar
{
    /** @return string status_proses: diproses · diabaikan · galat */
    public static function terima(string $gerbang, ?EventBayar $e, array $payload, string $sumber = 'webhook'): string
    {
        $idEvent = substr($e?->idEvent ?? ('tidak-sah:'.hash('sha256', (string) json_encode($payload))), 0, 120);

        /* Peristiwa yang sudah tuntas (diproses/diabaikan) tidak diulang.
           Yang berhenti di tengah (diterima/galat karena pengecualian)
           BOLEH diulang: gateway mengirim ulang saat menerima 5xx, dan
           pembayaran sah tidak boleh hilang karena galat sesaat. */
        $catatan = Webhook::query()->where('gerbang', $gerbang)->where('id_event', $idEvent)->first();
        if ($catatan && in_array($catatan->status_proses, ['diproses', 'diabaikan'], true)) return 'diabaikan';

        if (! $catatan) {
            try {
                $catatan = Webhook::create([
                    'gerbang' => $gerbang, 'id_event' => $idEvent, 'ref_gerbang' => $e?->ref,
                    'payload' => $payload, 'tanda_tangan_sah' => $e !== null,
                    'status_proses' => 'diterima', 'diterima_pada' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                return 'diabaikan';   // kiriman kembar yang sedang diproses permintaan lain
            }
        }

        if (! $e) return self::akhiri($catatan, 'galat', 'Tanda tangan tidak sah.');

        try {
            return self::proses($e, $catatan, $gerbang, $sumber);
        } catch (\Throwable $t) {
            self::akhiri($catatan, 'galat', 'Galat saat memproses: '.class_basename($t));
            report($t);

            throw $t;   // 5xx → gateway mengirim ulang
        }
    }

    private static function proses(EventBayar $e, Webhook $catatan, string $gerbang, string $sumber): string
    {
        return DB::transaction(function () use ($e, $catatan, $gerbang, $sumber) {
            $p = Pesanan::query()->where('ref_gerbang', $e->ref)->lockForUpdate()->first();
            if (! $p) return self::akhiri($catatan, 'galat', "Tagihan untuk ref {$e->ref} tidak ditemukan.");

            if ($e->status !== EventBayar::LUNAS) {
                return self::akhiri($catatan, 'diabaikan', "Status {$e->status} — tagihan tidak diubah.");
            }

            if ($p->status === Pesanan::LUNAS) return self::akhiri($catatan, 'diabaikan', 'Tagihan sudah lunas.');

            if ($e->jumlah !== (int) $p->total) {
                Log::warning('Pembayaran gateway tidak cocok nominal', [
                    'pesanan' => $p->no_pesanan, 'gateway' => $e->jumlah, 'tagihan' => (int) $p->total,
                ]);

                return self::akhiri($catatan, 'galat', "Nominal {$e->jumlah} tidak sama dengan total {$p->total}.");
            }

            $pembayaran = new Pembayaran([
                'pesanan_id' => $p->id, 'metode' => substr($gerbang, 0, 20), 'jumlah' => $e->jumlah,
                'tanggal_bayar' => today(), 'catatan' => "Dikonfirmasi {$gerbang} ({$sumber}).",
            ]);
            $pembayaran->forceFill([
                'gerbang' => $gerbang, 'ref_gerbang' => $e->ref, 'kanal' => $e->kanal,
                'biaya_gerbang' => $e->biaya, 'dibayar_pada' => $e->dibayarPada ? \Illuminate\Support\Carbon::parse($e->dibayarPada) : now(),
                'mentah' => ['id_event' => $e->idEvent, 'sumber' => $sumber],
            ])->save();

            // Uang sudah masuk: tagihan yang sempat dibatalkan/kedaluwarsa tetap dilunasi.
            Pembelian::tandaiLunas($p, null);

            return self::akhiri($catatan, 'diproses', "Lunas lewat {$gerbang}.");
        });
    }

    private static function akhiri(Webhook $w, string $status, string $hasil): string
    {
        $w->forceFill(['status_proses' => $status, 'hasil' => substr($hasil, 0, 255), 'diproses_pada' => now()])->save();

        /* Peringatan admin (Update 30), paling banyak satu per gateway tiap
           enam jam: alamat webhook dapat dikirimi siapa saja, dan yang
           perlu diketahui admin adalah bahwa ada yang salah — bukan
           berapa kali. */
        if ($status === 'galat') {
            $blok = now()->format('Y-m-d').'-'.intdiv((int) now()->format('G'), 6);
            \Illuminate\Support\Facades\DB::afterCommit(fn () => \App\Support\Anggota\Surel::kabari(
                \App\Support\Anggota\Surel::WEBHOOK_GALAT, null, null, $w->gerbang.':'.$blok,
                ['gerbang' => (string) $w->gerbang, 'hasil' => $hasil]));
        }

        return $status;
    }
}
