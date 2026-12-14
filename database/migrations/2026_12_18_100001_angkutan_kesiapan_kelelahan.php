<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Angkutan tahap A (Update 76): pemeriksaan kesiapan kerja operator
 * sebelum shift (fit to work) dan kejadian kelelahan selama shift.
 *
 * Kelelahan bukan perasaan yang dapat ditanyakan "capek atau tidak";
 * yang dapat diukur adalah tidurnya. Pemeriksaan menyimpan jam tidur 24
 * dan 48 jam terakhir serta jam bangun, lalu skor kemungkinan lelah
 * dihitung dari angka itu. Angka mentahnya ikut disimpan supaya
 * keputusan hari itu dapat ditelusuri ulang bila aturannya berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('angkut_kesiapans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('mnr_pekerja_id')->nullable()->constrained('mnr_pekerja')->nullOnDelete();
            $t->string('nama', 150);
            $t->string('kunci', 150);
            $t->foreignId('angkut_alat_id')->nullable()->constrained('angkut_alats')->nullOnDelete();
            $t->date('tanggal');
            $t->string('shift', 5);
            $t->dateTime('waktu');

            $t->decimal('tidur_24', 4, 1);
            $t->decimal('tidur_48', 4, 1);
            $t->dateTime('bangun_pada');
            $t->decimal('lama_shift_jam', 4, 1)->default(12);
            $t->unsignedTinyInteger('kss');
            $t->boolean('obat')->default(false);
            $t->string('keluhan', 300)->nullable();
            $t->string('alkohol', 15)->default('tidak-diuji');

            $t->unsignedSmallInteger('skor');
            $t->decimal('terjaga_jam', 4, 1);
            $t->string('hasil', 15);
            $t->json('alasan')->nullable();
            $t->json('pengendalian')->nullable();
            $t->string('keputusan', 20)->nullable();
            $t->boolean('simper_ok')->nullable();
            $t->boolean('boleh_operasi');

            $t->string('pemeriksa', 120);
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'tanggal']);
            $t->index(['company_id', 'kunci', 'waktu']);
        });

        Schema::create('angkut_lelahs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nama', 150);
            $t->string('kunci', 150);
            $t->foreignId('angkut_alat_id')->nullable()->constrained('angkut_alats')->nullOnDelete();
            $t->foreignId('angkut_kesiapan_id')->nullable()->constrained('angkut_kesiapans')->nullOnDelete();
            $t->dateTime('waktu');
            $t->string('jenis', 20);
            $t->string('sumber', 20);
            $t->string('tindakan', 20);
            $t->unsignedTinyInteger('tingkat');
            $t->unsignedTinyInteger('tingkat_minimum');
            $t->string('lokasi', 150)->nullable();
            $t->string('pencatat', 120);
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'waktu']);
            $t->index(['company_id', 'kunci', 'waktu']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('angkut_lelahs');
        Schema::dropIfExists('angkut_kesiapans');
    }
};
