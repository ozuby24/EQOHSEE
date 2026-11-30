<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Undangan anggota tim workspace EQOHSEE Cloud (PASANG Update 30).
 *
 * Yang disimpan hanya sidik SHA-256 token, bukan tokennya: tabel yang bocor
 * tidak memberi siapa pun tautan undangan yang dapat dipakai. Undangan
 * terikat ke satu alamat surel, sekali pakai, dan kedaluwarsa tujuh hari.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anggota_undangan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('email', 150);
            $t->string('token_hash', 64)->unique();
            $t->foreignId('diundang_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('kedaluwarsa_pada');
            $t->timestamp('diterima_pada')->nullable();
            $t->foreignId('diterima_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('dibatalkan_pada')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anggota_undangan');
    }
};
