<?php

namespace App\Console\Commands;

use App\Models\Pembelian\Pesanan;
use App\Support\Gerbang\{Gerbang, ProsesBayar};
use Illuminate\Console\Command;

/**
 * Rekonsiliasi gateway (FSD §8.5): tagihan menunggu_bayar lewat Midtrans/Xendit
 * yang dibuat 15 menit–7 hari lalu ditanyakan statusnya. Menutup celah
 * webhook yang tidak pernah sampai — pembayaran sah tidak boleh hilang.
 */
class BayarRekonsiliasi extends Command
{
    protected $signature = 'bayar:rekonsiliasi';

    protected $description = 'Cocokkan status tagihan gateway (Midtrans/Xendit) yang belum lunas';

    public function handle(): int
    {
        $n = ['diproses' => 0, 'diabaikan' => 0, 'galat' => 0];

        // Semua gateway otomatis yang kuncinya terisi — tagihan lama tetap dicek walau pilihan aktif sudah berganti.
        $siap = collect([Gerbang::MIDTRANS, Gerbang::XENDIT])->filter(fn ($k) => Gerbang::untuk($k)?->siap())->values()->all();
        if (! $siap) {
            $this->line('Tidak ada gateway otomatis yang dikonfigurasi — tidak ada yang direkonsiliasi.');

            return self::SUCCESS;
        }

        Pesanan::query()->whereIn('gerbang', $siap)->whereNotNull('ref_gerbang')
            ->whereIn('status', [Pesanan::MENUNGGU_BAYAR, Pesanan::BATAL, Pesanan::KEDALUWARSA])
            ->whereBetween('created_at', [now()->subDays(7), now()->subMinutes(15)])
            ->eachById(function (Pesanan $p) use (&$n) {
                try {
                    $g = Gerbang::untuk($p->gerbang);
                    $hasil = ProsesBayar::terima($g->kode(), $g->status($p),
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
