<?php

namespace App\Console\Commands;

use App\Models\Demo\Akun;
use App\Support\Demo\AkunDemo;
use Illuminate\Console\Command;

/**
 * Perapian akun demo (PASANG Update 52), tiap jam.
 *
 *  1. Akun yang masa berlakunya lewat → nonaktif, seluruh sesinya diputus.
 *     (Pintu masuk dan PastikanAktif sudah menolaknya sejak detik
 *     berakhir; ini membuat statusnya tampak dan menutup sesi lain.)
 *  2. Sandbox yang berakhir lebih dari config('demo.simpan_hari') hari
 *     lalu → data contoh, data isian prospek, akun, dan perusahaannya
 *     dibuang. Data prospek (demo_akun) tetap.
 *  3. Sandbox yang data contohnya belum termuat (pemuatan sesudah
 *     tanggapan terputus) → dimuat sekarang, selama akunnya masih berlaku.
 *
 * Aman diulang: setiap langkah hanya menyentuh baris yang belum selesai.
 */
class RapikanAkunDemo extends Command
{
    protected $signature = 'demo:rapikan {--pratinjau : Sebutkan yang akan dikerjakan tanpa mengubah apa pun}';

    protected $description = 'Nonaktifkan akun demo yang berakhir, buang sandbox lama, dan muat data contoh yang tertinggal.';

    public function handle(): int
    {
        $pratinjau = (bool) $this->option('pratinjau');

        $habis = Akun::query()->whereNull('dinonaktifkan_pada')->whereNull('dibersihkan_pada')
            ->where('berakhir_pada', '<=', now())->orderBy('id')->get();
        foreach ($habis as $a) {
            $this->line("  nonaktif   #{$a->id} {$a->email}");
            if (! $pratinjau) AkunDemo::nonaktifkan($a);
        }

        $batas = now()->subDays((int) config('demo.simpan_hari', 14));
        $lama = Akun::query()->whereNull('dibersihkan_pada')->where('berakhir_pada', '<=', $batas)->orderBy('id')->get();
        foreach ($lama as $a) {
            $hasil = $pratinjau ? 'pratinjau' : AkunDemo::bersihkan($a);
            $this->line("  bersihkan  #{$a->id} {$a->email} ({$hasil})");
        }

        $belum = config('demo.isi_contoh')
            ? Akun::query()->whereNull('status_contoh')->whereNull('dibersihkan_pada')
                ->where('berakhir_pada', '>', now())->where('created_at', '<=', now()->subMinutes(10))->orderBy('id')->get()
            : collect();
        foreach ($belum as $a) {
            $this->line("  isi contoh #{$a->id} {$a->email}");
            if (! $pratinjau) AkunDemo::isiContoh($a);
        }

        $this->info(sprintf('%d dinonaktifkan, %d dibersihkan, %d diisi data contoh%s.',
            $habis->count(), $lama->count(), $belum->count(), $pratinjau ? ' (pratinjau)' : ''));

        return self::SUCCESS;
    }
}
