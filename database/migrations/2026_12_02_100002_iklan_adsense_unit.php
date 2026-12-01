<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keadaan unit Google AdSense per hari — PASANG Update 34.
 *
 * DIAGNOSIS, bukan tayangan: berapa unit yang diminta halaman, berapa yang
 * diisi Google, berapa yang dibiarkan kosong, dan berapa yang tidak pernah
 * diproses skripnya (pemblokir iklan, jaringan site yang menutup Google).
 * Tanpanya "iklan tidak muncul" tidak dapat dibedakan antara situs yang
 * belum disetujui AdSense, unit yang tidak terisi, dan peramban yang
 * memblokir. Tayangan dan pendapatan resmi tetap hanya di dasbor AdSense.
 *
 * Hanya agregat harian per jenis unit dan keadaan: tanpa IP, agen peramban,
 * atau id pengguna (UU 27/2022).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('iklan_adsense_harian', function (Blueprint $t) {
            $t->id();
            $t->date('tanggal');
            $t->string('jenis', 20);    // tampilan · multipleks · infeed · artikel
            $t->string('status', 20);   // terisi · kosong · diblokir
            $t->unsignedInteger('jumlah')->default(0);
            $t->timestamps();
            $t->unique(['tanggal', 'jenis', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('iklan_adsense_harian');
    }
};
