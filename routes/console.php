<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Perkiraan cuaca dihangatkan di latar, bukan oleh permintaan halaman.
 *
 * Lencana cuaca digambar pada halaman awal tiap modul — jalur yang
 * ditunggu orang. Dibiarkan terisi sendiri saat pertama kali kosong,
 * yang menanggung tunggu jaringannya adalah pembuka halaman pertama,
 * dan di site tambang tunggu itu terasa.
 *
 * Setengah jam, sepadan dengan umur singgahannya. withoutOverlapping
 * menjaga agar jaringan yang lambat tidak menumpuk beberapa jalannya
 * sekaligus.
 */
Schedule::command('cuaca:segarkan')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->runInBackground();

/*
 * Masa berlaku Miners — `masa-berlaku:sync` 06:55 dan
 * `app:update-mcu-status` 07:20 Safe Track, kini satu perintah.
 *
 * Pagi WAKTU TAMBANG, bukan UTC: kartu yang habis kemarin harus sudah
 * terbaca expired sebelum regu pagi tiba di gerbang.
 */
Schedule::command('miners:sinkron')
    ->dailyAt('06:55')
    ->timezone(\App\Support\Waktu::zona())
    ->withoutOverlapping();

/*
 * Pengingat email batas waktu tindak lanjut temuan audit SMKP ke akun
 * auditi (porting Aurorasys). Aman dijalankan ulang — pengingat yang
 * sudah terkirim tidak dikirim lagi; penjadwal yang terlewat menyusul.
 */
Schedule::command('smkp:pengingat-tindak-lanjut')
    ->dailyAt(\App\Services\PengingatTindakLanjut::JAM)
    // Jam kirim Aurorasys (07.15 WIB); zona aplikasi EQOHSEE UTC.
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

/*
 * Pengingat masa berlaku Miners — `Alert:MasaBerlaku` Safe Track (07.25
 * WIB), sesudah `miners:sinkron` 06.55. Aman diulang: tiap dokumen
 * diingatkan sekali per ambang (60 hari, 30 hari, lewat).
 */
/*
 * Pengingat kalender kepatuhan energi & GRK (FSD Energi-Karbon §12):
 * laporan ESDM 30 Juni, inventarisasi GRK Maret, audit energi 3-tahunan,
 * sertifikat manajer energi. Kewajiban diturunkan dari data, jadi aman
 * diulang — yang sudah selesai tidak diingatkan lagi. Yang terlambat
 * diingatkan H+1, mingguan sampai H+28, lalu bulanan.
 */
Schedule::command('energi:pengingat')
    ->dailyAt('07:10')
    ->timezone(\App\Support\Waktu::zona())
    ->withoutOverlapping();

Schedule::command('miners:pengingat')
    ->dailyAt('07:25')
    ->timezone(\App\Support\Waktu::zona())
    ->withoutOverlapping();

/* Scafftag yang lewat 7 hari tanpa inspeksi ulang diturunkan menjadi
   merah tiap jam: perancah yang kedaluwarsa pagi hari tidak boleh tetap
   berlabel hijau sampai tengah malam. */
Schedule::command('perancah:kedaluwarsa')->hourlyAt(7)->withoutOverlapping();

/*
 * Membership EQOHSEE Cloud (FSD §6.2, §8.5). Keduanya tidak melakukan apa
 * pun di mode dedicated (bawaan).
 *
 * anggota:siklus — tagihan perpanjangan H-14, tenggang, terbatas, berhenti,
 * uji coba yang habis. Aman diulang; menyusul hari yang terlewat.
 *
 * bayar:rekonsiliasi — tanyakan status tagihan Midtrans yang belum lunas,
 * menutup webhook yang tidak sampai.
 */
Schedule::command('anggota:siklus')
    ->dailyAt('00:10')
    ->timezone(\App\Support\Waktu::zona())
    ->withoutOverlapping();

Schedule::command('bayar:rekonsiliasi')->hourlyAt(17)->withoutOverlapping();

/*
 * Pemantau SLA OHSEC Statistik (FSD §2.4) — tenggat jam: laporan
 * kecelakaan T+1/T+24/T+36, KAPTK 6 & 24 jam, jam kerja harian 08.00 /
 * 09.05. Tiap tahap eskalasi diberitahukan sekali (stat_peringatan),
 * jadi jalan tiap 15 menit aman dan yang terlewat menyusul.
 */
Schedule::command('statistik:pantau')->everyFifteenMinutes()->withoutOverlapping();

/*
 * Akun demo (PASANG Update 52): nonaktifkan yang berakhir, buang sandbox
 * yang berakhir lebih dari DEMO_SIMPAN_HARI hari lalu, dan muat data
 * contoh yang tertinggal. Pintu masuk sudah menolak akun yang berakhir
 * tanpa menunggu ini; aman diulang.
 */
Schedule::command('demo:rapikan')->hourlyAt(23)->withoutOverlapping();

/*
 * Backup Data (PASANG Update 72).
 *
 * backup:jadwal tiap menit menjalankan backup yang diantrekan tombol
 * "Backup sekarang" atau yang jadwalnya (diatur dari layar, tabel
 * backup_jadwal) jatuh tempo. Sengaja tidak lewat queue:work: cukup cron
 * schedule:run ini. runInBackground supaya backup yang panjang tidak
 * menahan perintah terjadwal lain; withoutOverlapping supaya dua backup
 * tidak pernah berjalan bersamaan.
 */
Schedule::command('backup:jadwal')->everyMinute()->withoutOverlapping(240)->runInBackground();
Schedule::command('backup:pantau')->hourlyAt(41)->withoutOverlapping();
Schedule::command('backup:verifikasi')
    ->monthlyOn(1, '03:00')
    ->timezone(\App\Support\Waktu::zona())
    ->withoutOverlapping();
