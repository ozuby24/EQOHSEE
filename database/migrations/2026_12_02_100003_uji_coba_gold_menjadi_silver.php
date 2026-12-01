<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Uji coba Gold yang masih berjalan menjadi uji coba Silver (PASANG Update 35).
 *
 * Sejak Update 35 workspace baru mendapat Silver 7 hari, bukan Gold 14 hari.
 * Tanpa migrasi ini, workspace yang memulai uji coba sebelum deploy tetap
 * tampil "Uji coba Gold" sampai tanggal berakhirnya — persis keluhan
 * "langganan masih Gold" sesudah aturannya diganti.
 *
 * Sekali jalan, hanya baris berstatus uji_coba berpaket GOLD: paketnya
 * menjadi paket uji coba yang berlaku (bawaan SILVER) dan sisa waktunya
 * paling lama 7 hari terhitung hari ini (atau `anggota.uji_coba_hari` bila
 * lebih pendek — .env dari templat lama yang masih berisi 14 tidak membuat
 * uji coba yang dipindah lebih panjang dari aturan barunya). Tidak ada yang
 * terputus seketika, dan tidak ada yang diperpanjang.
 * Modul audit pilihannya tetap (Silver: satu modul audit), datanya tidak
 * disentuh. Langganan berbayar dan tenggang tidak ikut.
 *
 * Tidak dibalik: down() tidak tahu paket mana yang dulu dijanjikan; riwayat
 * "downgrade" oleh sistem mencatat paket dan tanggal lamanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('anggota_langganan') || ! Schema::hasTable('anggota_paket')) return;

        $tujuan = strtoupper((string) config('anggota.uji_coba_paket', 'SILVER'));
        if ($tujuan === 'GOLD') return;

        $gold = DB::table('anggota_paket')->where('kode', 'GOLD')->value('id');
        $baru = DB::table('anggota_paket')->where('kode', $tujuan)->value('id');
        if (! $gold || ! $baru) return;

        $hari = max(1, min(7, (int) config('anggota.uji_coba_hari', 7)));
        $batas = now()->startOfDay()->addDays($hari)->toDateString();
        $kini = now();

        $baris = DB::table('anggota_langganan')
            ->where('status', 'uji_coba')->where('paket_id', $gold)
            ->get(['id', 'company_id', 'berakhir']);

        foreach ($baris as $l) {
            $lama = $l->berakhir ? substr((string) $l->berakhir, 0, 10) : null;
            $akhir = $lama !== null && $lama < $batas ? $lama : $batas;

            DB::table('anggota_langganan')->where('id', $l->id)
                ->update(['paket_id' => $baru, 'berakhir' => $akhir, 'updated_at' => $kini]);

            if (Schema::hasTable('anggota_riwayat')) {
                DB::table('anggota_riwayat')->insert([
                    'langganan_id' => $l->id, 'company_id' => $l->company_id, 'user_id' => null,
                    'peristiwa' => 'downgrade', 'paket_lama_id' => $gold, 'paket_baru_id' => $baru,
                    'data' => json_encode([
                        'alasan' => 'Update 35: uji coba Gold menjadi uji coba '.ucfirst(strtolower($tujuan))." {$hari} hari",
                        'berakhir_lama' => $lama, 'berakhir_baru' => $akhir,
                    ]),
                    'oleh' => 'sistem', 'created_at' => $kini,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Sengaja kosong — lihat catatan di atas.
    }
};
