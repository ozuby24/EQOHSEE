<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Iklan pembuka modul untuk pengguna Bronze (FSD §3.12, §11.4; K-16) dan
 * sponsor langsung yang menghasilkan uang (PRD §7.7):
 *
 *   model_harga  promo     — promosi EQOHSEE sendiri (cadangan, tanpa uang)
 *                eksklusif — satu sponsor menguasai modul targetnya; harga per bulan
 *                ecpm      — dibayar per 1.000 tayangan; maks_tayang = kuota pesanan
 *                prospek   — dibayar per prospek "Minta penawaran" (CPL)
 *
 * Google AdSense TIDAK dipakai di sini: kebijakannya melarang iklan
 * AdSense di layar penuh buatan sendiri. AdSense hanya untuk halaman
 * publik (Tahap 4, K-15).
 *
 * Statistik HANYA agregat harian per kampanye dan modul — tanpa IP, agen
 * peramban, atau id pengguna (UU 27/2022). Prospek menyimpan kontak yang
 * DIKETIK SENDIRI pengguna dengan persetujuan eksplisit untuk diteruskan
 * ke pengiklan itu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('iklan_pengiklan', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 150);
            $t->string('kontak', 150)->nullable();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index('company_id');
        });

        Schema::create('iklan_kampanye', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pengiklan_id')->nullable()->constrained('iklan_pengiklan')->nullOnDelete(); // null = EQOHSEE
            $t->string('slot', 30)->default('pembuka_modul');
            $t->string('kode', 40)->nullable()->unique();      // kampanye cadangan bawaan
            $t->string('judul', 120);
            $t->string('isi', 300)->nullable();
            $t->string('jenis_materi', 10)->default('promo');  // promo · gambar · video
            $t->string('materi', 255)->nullable();             // path disk privat (gambar/video sponsor)
            $t->unsignedSmallInteger('durasi_detik')->default(5);
            $t->string('ajakan', 60)->nullable();
            $t->string('tautan', 255)->nullable();
            $t->json('target_modul')->nullable();              // null = semua modul
            $t->date('mulai')->nullable();
            $t->date('berakhir')->nullable();
            $t->unsignedInteger('bobot')->default(1);
            $t->unsignedInteger('maks_tayang')->nullable();
            $t->boolean('cadangan')->default(false);
            $t->string('model_harga', 12)->default('promo');    // promo · eksklusif · ecpm · prospek
            $t->bigInteger('harga')->nullable();                // eksklusif: per bulan · ecpm: per 1.000 tayang · prospek: per prospek
            $t->boolean('terima_prospek')->default(false);      // tampilkan "Minta penawaran"
            $t->unsignedBigInteger('pesanan_id')->nullable();   // tagihan sponsor (beli_pesanan), bila ditagih lewat Pembelian
            $t->string('catatan', 255)->nullable();             // nomor kontrak / PO sponsor
            $t->boolean('aktif')->default(true);
            $t->timestamps();
            $t->index(['slot', 'aktif']);
        });

        Schema::create('iklan_statistik_harian', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kampanye_id')->constrained('iklan_kampanye')->cascadeOnDelete();
            $t->date('tanggal');
            $t->string('modul', 40)->default('');
            $t->unsignedInteger('tayang')->default(0);
            $t->unsignedInteger('selesai')->default(0);
            $t->unsignedInteger('lewati')->default(0);
            $t->unsignedInteger('klik')->default(0);
            $t->unsignedInteger('klik_upgrade')->default(0);
            $t->unsignedInteger('prospek')->default(0);
            $t->unique(['kampanye_id', 'tanggal', 'modul']);
        });

        Schema::create('iklan_prospek', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kampanye_id')->constrained('iklan_kampanye')->cascadeOnDelete();
            $t->string('modul', 40)->default('');
            $t->string('nama', 150);
            $t->string('perusahaan', 150)->nullable();
            $t->string('jabatan', 100)->nullable();
            $t->string('surel', 150)->nullable();
            $t->string('telepon', 40)->nullable();
            $t->string('pesan', 1000)->nullable();
            $t->timestamp('setuju_pada');                       // persetujuan diteruskan ke pengiklan
            $t->timestamp('diteruskan_pada')->nullable();
            $t->timestamps();
            $t->index(['kampanye_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('iklan_prospek');
        Schema::dropIfExists('iklan_statistik_harian');
        Schema::dropIfExists('iklan_kampanye');
        Schema::dropIfExists('iklan_pengiklan');
    }
};
