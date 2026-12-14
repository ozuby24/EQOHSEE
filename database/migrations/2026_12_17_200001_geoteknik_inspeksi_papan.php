<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Geoteknik tahap B (Update 73): inspeksi visual lereng dan papan status
 * lereng.
 *
 * Alat membaca satu titik; mata pengawas membaca seluruh muka lereng.
 * Sebagian besar longsoran memberi tanda yang terlihat lebih dulu
 * (retakan di crest, rembesan baru, tonjolan di kaki) sebelum alat
 * mencatat percepatan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('geo_inspeksis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('geo_lereng_id')->constrained('geo_lerengs')->cascadeOnDelete();
            $t->dateTime('waktu');
            $t->string('pemeriksa');
            $t->string('cuaca')->nullable();
            $t->json('jawaban');
            $t->unsignedTinyInteger('skor');
            $t->text('temuan')->nullable();
            $t->foreignId('geo_kejadian_id')->nullable()->constrained('geo_kejadians')->nullOnDelete();
            $t->timestamps();

            $t->index(['company_id', 'waktu']);
            $t->index(['company_id', 'geo_lereng_id']);
        });

        Schema::create('geo_papans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nama');
            $t->string('token', 32)->unique();
            $t->boolean('aktif')->default(true);
            $t->timestamps();

            $t->index(['company_id', 'aktif']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_papans');
        Schema::dropIfExists('geo_inspeksis');
    }
};
