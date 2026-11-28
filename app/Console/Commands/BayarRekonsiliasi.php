<?php

namespace App\Console\Commands;

use App\Models\Pembelian\Pesanan;
use App\Support\Gerbang\{Midtrans, ProsesBayar};
use Illuminate\Console\Command;

/**
 * Rekonsiliasi gateway (FSD §8.5): tagihan menunggu_bayar lewat Midtrans
 * yang dibuat 15 menit–7 hari lalu ditanyakan statusnya. Menutup celah
 * webhook yang tidak pernah sampai — pembayaran sah tidak boleh hilang.
 */
class BayarRekonsiliasi extends Command
{
    protected $signature = 'bayar:rekonsiliasi';

    protected $description = 'Cocokkan status tagihan gateway (Midtrans) yang belum lunas';

    public function handle(): int
    {
        if (! Midtrans::aktif()) {
            $this->line('Gateway Midtrans tidak aktif — tidak ada yang direkonsiliasi.');

            return self::SUCCESS;
        }

        $n = ['diproses' => 0, 'diabaikan' => 0, 'galat' => 0];

        Pesanan::query()->where('gerbang', 'midtrans')->whereNotNull('ref_gerbang')
            ->whereIn('status', [Pesanan::MENUNGGU_BAYAR, Pesanan::BATAL, Pesanan::KEDALUWARSA])
            ->whereBetween('created_at', [now()->subDays(7), now()->subMinutes(15)])
            ->eachById(function (Pesanan $p) use (&$n) {
                try {
                    $hasil = ProsesBayar::terima('midtrans', Midtrans::status($p),
                        ['sumber' => 'rekonsiliasi', 'ref' => $p->ref_gerbang], 'rekonsiliasi');
                    $n[$hasil] = ($n[$hasil] ?? 0) + 1;
                } catch (\Throwable $e) {
                    report($e);
                    $n['galat']++;
                }
            });

        $this->info("Rekonsiliasi: {$n['diproses']} dilunasi, {$n['diabaikan']} tanpa perubahan, {$n['galat']} galat.");

        return self::SUCCESS;
    }
}
