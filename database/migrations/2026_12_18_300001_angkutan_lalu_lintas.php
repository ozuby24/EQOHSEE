<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Angkutan tahap C (Update 78): lalu lintas tambang.
 *
 *   angkut_surveis         satu survei kecepatan pada satu ruas, beserta
 *                          ringkasannya (rata-rata, V85, maksimum, jumlah
 *                          di atas batas) yang dihitung saat disimpan
 *   angkut_survei_ukurs    tiap pembacaan kecepatan dalam survei
 *   angkut_pelanggarans    pelanggaran lalu lintas, dari survei atau temuan
 *                          pengawas; dapat diajukan ke Riwayat Karyawan
 *                          (mnr_pelanggaran) bila pelanggarnya pekerja
 *   angkut_papans          papan status jalan untuk layar pos dan dispatch,
 *                          dibuka tanpa masuk lewat token acak
 *
 * Kolom `waktu` adalah jam isian formulir, disimpan sebagai jam setempat
 * (cast JamSetempat).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('angkut_surveis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('angkut_jalan_id')->constrained('angkut_jalans')->cascadeOnDelete();
            $t->dateTime('waktu');
            $t->string('petugas', 120);
            $t->string('alat', 20);
            $t->string('lokasi', 150)->nullable();
            $t->string('cuaca', 60)->nullable();
            $t->unsignedSmallInteger('batas_kmh');
            $t->unsignedSmallInteger('jumlah')->default(0);
            $t->decimal('rata_kmh', 5, 1)->nullable();
            $t->decimal('v85_kmh', 5, 1)->nullable();
            $t->decimal('maks_kmh', 5, 1)->nullable();
            $t->unsignedSmallInteger('jumlah_lebih')->default(0);
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'waktu']);
            $t->index(['company_id', 'angkut_jalan_id', 'waktu']);
        });

        Schema::create('angkut_survei_ukurs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('angkut_survei_id')->constrained('angkut_surveis')->cascadeOnDelete();
            $t->foreignId('angkut_alat_id')->nullable()->constrained('angkut_alats')->nullOnDelete();
            // Unit yang tidak terdaftar di Armada, mis. kendaraan ringan.
            $t->string('unit', 40)->nullable();
            $t->string('muatan', 10)->nullable();
            $t->decimal('kecepatan_kmh', 5, 1);
            $t->string('nama', 150)->nullable();
            $t->foreignId('mnr_pekerja_id')->nullable()->constrained('mnr_pekerja')->nullOnDelete();
            $t->timestamps();

            $t->index(['company_id', 'angkut_survei_id']);
        });

        Schema::create('angkut_pelanggarans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->dateTime('waktu');
            $t->foreignId('angkut_jalan_id')->nullable()->constrained('angkut_jalans')->nullOnDelete();
            $t->foreignId('angkut_survei_ukur_id')->nullable()->constrained('angkut_survei_ukurs')->nullOnDelete();
            $t->foreignId('angkut_alat_id')->nullable()->constrained('angkut_alats')->nullOnDelete();
            $t->foreignId('mnr_pekerja_id')->nullable()->constrained('mnr_pekerja')->nullOnDelete();
            $t->string('nama', 150);
            $t->string('kunci', 150);
            $t->string('jenis', 30);
            $t->decimal('kecepatan_kmh', 5, 1)->nullable();
            $t->unsignedSmallInteger('batas_kmh')->nullable();
            $t->string('tingkat', 10);
            $t->string('tindakan', 20);
            $t->string('tindakan_saran', 20);
            // Pelanggaran orang yang sama dalam jendela berulang sebelum yang ini.
            $t->unsignedSmallInteger('sebelumnya')->default(0);
            $t->string('sumber', 20);
            $t->string('lokasi', 150)->nullable();
            $t->string('pencatat', 120);
            $t->text('catatan')->nullable();
            $t->foreignId('mnr_pelanggaran_id')->nullable()->constrained('mnr_pelanggaran')->nullOnDelete();
            $t->timestamps();

            $t->index(['company_id', 'waktu']);
            $t->index(['company_id', 'kunci', 'waktu']);
        });

        Schema::create('angkut_papans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nama', 120);
            $t->string('token', 32)->unique();
            $t->boolean('aktif')->default(true);
            $t->timestamps();

            $t->index(['company_id', 'aktif']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('angkut_papans');
        Schema::dropIfExists('angkut_pelanggarans');
        Schema::dropIfExists('angkut_survei_ukurs');
        Schema::dropIfExists('angkut_surveis');
    }
};
