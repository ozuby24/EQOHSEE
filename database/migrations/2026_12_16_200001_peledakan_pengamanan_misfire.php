<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Peledakan tahap B (Update 71): pengamanan hari peledakan dan register
 * misfire.
 *
 * Pengamanan dicatat sebagai urutan waktu, bukan sebagai centang: kapan
 * sirene awal dibunyikan, kapan semua pos jaga melapor siap, kapan
 * ditembak, dan kapan area dinyatakan aman. Pertanyaan pertama setelah
 * kejadian selalu "jam berapa", dan centang tidak dapat menjawabnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledak_pengamanans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('ledak_rencana_id')->unique()->constrained('ledak_rencanas')->cascadeOnDelete();
            $t->unsignedInteger('radius_orang_m');
            $t->unsignedInteger('radius_alat_m');
            $t->dateTime('rencana_tembak')->nullable();
            $t->string('pengawas')->nullable();
            $t->string('status')->default('persiapan');   // persiapan, terkunci, ditembak, aman, batal
            $t->dateTime('sirene_pada')->nullable();
            $t->dateTime('terkunci_pada')->nullable();
            $t->dateTime('ditembak_pada')->nullable();
            $t->dateTime('aman_pada')->nullable();
            $t->string('aman_oleh')->nullable();
            $t->text('pemeriksaan_pasca')->nullable();
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'status']);
        });

        Schema::create('ledak_pos_jagas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('ledak_pengamanan_id')->constrained('ledak_pengamanans')->cascadeOnDelete();
            $t->string('nama');
            $t->string('lokasi')->nullable();
            $t->string('penjaga');
            $t->string('radio')->nullable();
            $t->dateTime('siap_pada')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'ledak_pengamanan_id']);
        });

        Schema::create('ledak_misfires', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('ledak_rencana_id')->constrained('ledak_rencanas')->cascadeOnDelete();
            $t->dateTime('ditemukan_pada');
            $t->unsignedInteger('jumlah_lubang')->default(1);
            $t->string('lokasi_lubang')->nullable();
            $t->string('dugaan_penyebab')->nullable();
            $t->string('ditemukan_oleh')->nullable();
            $t->string('cara_penanganan')->nullable();    // ledak-ulang, netralisasi, bongkar-hati-hati
            $t->dateTime('ditangani_pada')->nullable();
            $t->foreignId('ledak_juru_id')->nullable()->constrained('ledak_jurus')->nullOnDelete();
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'ditangani_pada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledak_misfires');
        Schema::dropIfExists('ledak_pos_jagas');
        Schema::dropIfExists('ledak_pengamanans');
    }
};
