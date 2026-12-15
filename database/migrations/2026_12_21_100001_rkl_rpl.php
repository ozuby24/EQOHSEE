<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RKL-RPL (Update 83): pelaksanaan persetujuan lingkungan per semester.
 *
 *   lingkungan_dokumens    dokumen lingkungan yang disetujui (AMDAL, adendum,
 *                          UKL-UPL, DELH, DPLH) beserta nomor keputusan
 *                          persetujuannya dan instansi penerima laporannya
 *   lingkungan_titiks      titik pemantauan terdaftar: kode, media, jenis
 *                          (mutu lingkungan atau titik penaatan), koordinat
 *   lingkungan_komitmens   baris matriks RKL (pengelolaan) dan RPL
 *                          (pemantauan): dampak, sumber dampak, tolok ukur,
 *                          bentuk pengelolaan, lokasi, periode, institusi
 *   lingkungan_jadwals     jadwal pengambilan contoh satu parameter di satu
 *                          titik (bulanan, triwulan, semester, tahunan),
 *                          boleh ditautkan ke baris RPL yang dilaksanakannya
 *   lingkungan_realisasis  realisasi satu komitmen pada satu semester
 *   lingkungan_laporans    laporan pelaksanaan semester yang sudah dikirim,
 *                          dengan nomor tanda terima dan salinan ringkasannya
 *
 * Hasil uji yang sudah ada (lingkungan_pantaus) mendapat kolom titik_id.
 * Kolom teks `titik` tetap ada: baris lama dan isian bebas tetap terbaca,
 * dan titik terdaftar yang dipilih ikut menuliskan namanya ke kolom itu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lingkungan_dokumens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('jenis', 20);
            $t->string('judul', 200);
            $t->string('nomor_persetujuan', 120);
            $t->date('tanggal_persetujuan');
            $t->string('penerbit', 150)->nullable();
            $t->string('penerima_laporan', 300)->nullable();
            $t->boolean('aktif')->default(true);
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'aktif']);
        });

        Schema::create('lingkungan_titiks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('dokumen_id')->nullable()->constrained('lingkungan_dokumens')->nullOnDelete();
            $t->string('kode', 40);
            $t->string('nama', 150);
            $t->string('media', 20);
            $t->string('jenis', 20)->default('ambien');
            $t->string('lokasi', 200)->nullable();
            $t->decimal('lintang', 10, 7)->nullable();
            $t->decimal('bujur', 10, 7)->nullable();
            $t->boolean('aktif')->default(true);
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'aktif']);
        });

        Schema::create('lingkungan_komitmens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('dokumen_id')->constrained('lingkungan_dokumens')->cascadeOnDelete();
            $t->string('jenis', 5);
            $t->string('kode', 30);
            $t->string('dampak', 200);
            $t->string('sumber_dampak', 200)->nullable();
            $t->string('tolok_ukur', 300)->nullable();
            $t->text('uraian');
            $t->string('lokasi', 200)->nullable();
            $t->string('periode', 150)->nullable();
            $t->string('pelaksana', 150)->nullable();
            $t->string('pengawas', 150)->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();

            $t->index(['company_id', 'dokumen_id']);
        });

        Schema::create('lingkungan_jadwals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('titik_id')->constrained('lingkungan_titiks')->cascadeOnDelete();
            $t->foreignId('parameter_id')->constrained('lingkungan_parameters')->cascadeOnDelete();
            $t->foreignId('komitmen_id')->nullable()->constrained('lingkungan_komitmens')->nullOnDelete();
            $t->string('frekuensi', 20);
            $t->date('mulai');
            $t->boolean('aktif')->default(true);
            $t->timestamps();

            $t->unique(['titik_id', 'parameter_id']);
            $t->index(['company_id', 'aktif']);
        });

        Schema::create('lingkungan_realisasis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('komitmen_id')->constrained('lingkungan_komitmens')->cascadeOnDelete();
            $t->unsignedSmallInteger('tahun');
            $t->unsignedTinyInteger('semester');
            $t->string('status', 20);
            $t->text('uraian');
            $t->string('bukti', 300)->nullable();
            $t->text('kendala')->nullable();
            $t->json('cakupan')->nullable();
            $t->timestamps();

            $t->unique(['komitmen_id', 'tahun', 'semester']);
            $t->index(['company_id', 'tahun', 'semester']);
        });

        Schema::create('lingkungan_laporans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('dokumen_id')->constrained('lingkungan_dokumens')->cascadeOnDelete();
            $t->unsignedSmallInteger('tahun');
            $t->unsignedTinyInteger('semester');
            $t->date('tanggal_kirim');
            $t->string('nomor_tanda_terima', 80)->nullable();
            $t->json('ringkasan')->nullable();
            $t->string('catatan', 300)->nullable();
            $t->timestamps();

            $t->unique(['dokumen_id', 'tahun', 'semester']);
            $t->index(['company_id', 'tahun', 'semester']);
        });

        Schema::table('lingkungan_pantaus', function (Blueprint $t) {
            $t->foreignId('titik_id')->nullable()->after('lingkungan_parameter_id')
              ->constrained('lingkungan_titiks')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lingkungan_pantaus', function (Blueprint $t) {
            $t->dropConstrainedForeignId('titik_id');
        });

        Schema::dropIfExists('lingkungan_laporans');
        Schema::dropIfExists('lingkungan_realisasis');
        Schema::dropIfExists('lingkungan_jadwals');
        Schema::dropIfExists('lingkungan_komitmens');
        Schema::dropIfExists('lingkungan_titiks');
        Schema::dropIfExists('lingkungan_dokumens');
    }
};
