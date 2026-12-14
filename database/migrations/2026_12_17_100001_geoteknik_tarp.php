<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Geoteknik tahap A (Update 72): TARP (Trigger Action Response Plan).
 *
 * Tingkat waspada, siaga, dan awas sudah dihitung sejak modul ini ada,
 * tetapi angka itu berhenti di layar. TARP mengubahnya menjadi kejadian
 * yang harus diakui seseorang dalam waktu tertentu, tindakan yang harus
 * dicentang satu per satu, dan penutupan yang hanya dapat dilakukan
 * orang berwenang dengan alasan tertulis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('geo_tarps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('tingkat');                         // waspada, siaga, awas
            $t->json('tindakan');
            $t->unsignedInteger('respons_menit');
            $t->string('penanggung_jawab')->nullable();
            $t->timestamps();

            $t->unique(['company_id', 'tingkat']);
        });

        Schema::create('geo_kejadians', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('geo_lereng_id')->constrained('geo_lerengs')->cascadeOnDelete();
            $t->string('tingkat');
            $t->string('pemicu');                          // laju, gejala, hujan, manual
            $t->string('nilai')->nullable();
            $t->dateTime('mulai');
            $t->unsignedInteger('respons_menit');
            $t->string('diakui_oleh')->nullable();
            $t->dateTime('diakui_pada')->nullable();
            $t->json('tindakan');
            $t->boolean('zona_ditutup')->default(false);
            $t->string('zona_uraian')->nullable();
            $t->unsignedInteger('orang_dievakuasi')->nullable();
            $t->json('riwayat')->nullable();
            $t->string('status')->default('terbuka');      // terbuka, selesai
            $t->dateTime('selesai_pada')->nullable();
            $t->string('selesai_oleh')->nullable();
            $t->text('alasan_selesai')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'status']);
            $t->index(['company_id', 'geo_lereng_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_kejadians');
        Schema::dropIfExists('geo_tarps');
    }
};
