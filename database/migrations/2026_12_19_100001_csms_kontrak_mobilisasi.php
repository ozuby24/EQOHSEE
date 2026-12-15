<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CSMS kontraktor tahap A (Update 79): kontrak kerja, penilaian risiko,
 * dan mobilisasi.
 *
 *   pjp_kontraks        satu paket pekerjaan yang dikerjakan sebuah PJP:
 *                       lingkup, jadwal, faktor bahaya dan tingkat risiko
 *                       hasil penilaian, serta status kontrak (rencana,
 *                       mobilisasi, berjalan, dihentikan, selesai) dan
 *                       jejak izin mulai kerjanya
 *   pjp_kontrak_syarats syarat pra-kerja yang sudah diperiksa: satu baris
 *                       per butir per kontrak, beserta buktinya dan masa
 *                       berlakunya bila ada
 *
 * Butir syarat dan faktor bahayanya tetap di App\Support\Csms, bukan di
 * tabel; baris syarat dibuat saat butirnya pertama kali diperiksa.
 *
 * Kolom `mulai`, `selesai`, dan `berlaku_sampai` adalah tanggal; kolom
 * `*_pada` adalah saat yang dicatat sistem (UTC, cast SaatUtc).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pjp_kontraks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pjp_id')->constrained('pjps')->cascadeOnDelete();
            // Pekerja kontrak dibaca dari Miners lewat subkontraktornya.
            $t->foreignId('mnr_subkontraktor_id')->nullable()->constrained('mnr_subkontraktor')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nomor', 60);
            $t->string('judul', 200);
            $t->text('lingkup')->nullable();
            $t->string('lokasi', 150)->nullable();
            $t->string('pengawas', 120)->nullable();
            $t->string('pj_kontraktor', 120)->nullable();
            $t->date('mulai');
            $t->date('selesai')->nullable();
            $t->unsignedSmallInteger('jumlah_pekerja')->nullable();
            $t->json('faktor')->nullable();
            $t->string('tingkat_risiko', 10)->default('rendah');
            $t->string('status', 15)->default('rencana');
            $t->dateTime('izin_mulai_pada')->nullable();
            $t->foreignId('izin_mulai_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->text('izin_catatan')->nullable();
            $t->dateTime('dihentikan_pada')->nullable();
            $t->foreignId('dihentikan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->text('dihentikan_alasan')->nullable();
            $t->dateTime('selesai_pada')->nullable();
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'status']);
            $t->index(['company_id', 'pjp_id']);
            $t->index(['company_id', 'nomor']);
        });

        Schema::create('pjp_kontrak_syarats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pjp_kontrak_id')->constrained('pjp_kontraks')->cascadeOnDelete();
            $t->string('kunci', 30);
            $t->string('status', 15)->default('belum');
            $t->string('bukti', 200)->nullable();
            $t->date('berlaku_sampai')->nullable();
            $t->text('catatan')->nullable();
            $t->foreignId('diperiksa_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('diperiksa_pada')->nullable();
            $t->timestamps();

            $t->unique(['pjp_kontrak_id', 'kunci']);
            $t->index(['company_id', 'pjp_kontrak_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pjp_kontrak_syarats');
        Schema::dropIfExists('pjp_kontraks');
    }
};
