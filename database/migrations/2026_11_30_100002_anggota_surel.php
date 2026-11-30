<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Surel otomatis membership (PASANG Update 30): tagihan perpanjangan, lunas,
 * pengingat uji coba & perpanjangan, tenggang, terbatas, berhenti, dan
 * peringatan webhook bagi admin.
 *
 * `kunci` unik membuat setiap surel terkirim SEKALI meski penjadwal
 * berjalan dua kali, webhook datang kembar, atau peralihan harian menyusul
 * hari yang terlewat. Yang gagal terkirim dicoba lagi oleh anggota:siklus
 * (paling banyak tiga kali) — surel "lunas" yang hilang karena server
 * surel sedang turun bukan surel yang boleh hilang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anggota_surel', function (Blueprint $t) {
            $t->id();
            $t->string('kunci', 150)->unique();
            $t->string('jenis', 40);
            $t->unsignedBigInteger('company_id')->nullable()->index();
            $t->unsignedBigInteger('langganan_id')->nullable();
            $t->unsignedBigInteger('pesanan_id')->nullable();
            $t->string('akhiran', 60)->nullable();      // tanggal acuan, untuk mengulang yang gagal
            $t->string('penerima', 500)->nullable();
            $t->unsignedTinyInteger('percobaan')->default(0);
            $t->timestamp('terkirim_pada')->nullable();
            $t->string('galat', 255)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anggota_surel');
    }
};
