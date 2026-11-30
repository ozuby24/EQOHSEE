<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Klik item bersponsor jaringan iklan (Monetag Direct Link) — PASANG Update 29.
 *
 * HANYA agregat harian per jaringan dan tempat: tanpa IP, agen peramban,
 * atau id pengguna (UU 27/2022). Yang perlu diketahui admin adalah tempat
 * mana yang menghasilkan klik, bukan siapa yang mengklik.
 *
 * Tayangan dan pendapatan AdSense tidak dicatat di sini: angka resminya ada
 * di dasbor AdSense, dan hitungan tandingan dari sisi server selalu
 * berselisih dengan yang dibayarkan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('iklan_klik_harian', function (Blueprint $t) {
            $t->id();
            $t->date('tanggal');
            $t->string('jaringan', 20);   // monetag
            $t->string('tempat', 30);     // pembuka · dasbor · kursus
            $t->unsignedInteger('klik')->default(0);
            $t->timestamps();
            $t->unique(['tanggal', 'jaringan', 'tempat']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('iklan_klik_harian');
    }
};
