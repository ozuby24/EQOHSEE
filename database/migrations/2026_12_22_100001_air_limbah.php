<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penaatan air limbah tambang dan papan status penirisan (Update 84).
 *
 *   air_penaatans        titik penaatan (point of compliance) di saluran
 *                        keluar kolam pengendap sebelum masuk badan air
 *                        (Kepmen LH 113/2003 Pasal 8): persetujuan teknis
 *                        atau izin pembuangan, masa uji coba, SLO, debit
 *                        maksimum, dan kolam penirisan yang catatan
 *                        hariannya memberi pH serta debit harian
 *   air_penaatan_bakus   baku mutu per titik: kadar minimum/maksimum dan
 *                        beban pencemaran maksimum per parameter, dari
 *                        Lampiran Kepmen atau dari persetujuan teknisnya
 *   air_pelampauans      catatan pelampauan baku mutu atau debit:
 *                        penyebab, curah hujan, penanggulangan, dan surat
 *                        laporannya (Kepmen LH 113/2003 Pasal 3 ayat (2))
 *   air_laporans         laporan triwulan yang sudah dikirim, dengan
 *                        salinan ringkasannya (Pasal 10 ayat (2) huruf c)
 *   air_papans           papan status penirisan untuk layar ruang kendali,
 *                        dibuka tanpa masuk lewat token acak
 *
 * Setiap titik penaatan menempel pada satu titik pemantauan terdaftar
 * (lingkungan_titiks), sehingga hasil uji laboratorium dicatat sekali
 * dan terbaca oleh RKL-RPL maupun penaatan air limbah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('air_penaatans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('titik_id')->unique()->constrained('lingkungan_titiks')->cascadeOnDelete();
            $t->foreignId('water_sump_id')->nullable()->constrained('water_sumps')->nullOnDelete();
            $t->string('kegiatan', 20)->default('penambangan');
            $t->string('badan_air', 150)->nullable();

            $t->string('jenis_izin', 20)->default('pertek');
            $t->string('izin_nomor', 120)->nullable();
            $t->date('izin_tanggal')->nullable();
            $t->string('izin_penerbit', 150)->nullable();
            $t->date('izin_berlaku_sampai')->nullable();
            $t->date('uji_coba_sampai')->nullable();
            $t->string('slo_nomor', 120)->nullable();
            $t->date('slo_tanggal')->nullable();

            $t->decimal('debit_maks_m3_hari', 14, 2)->nullable();
            $t->string('penerima_laporan', 300)->nullable();
            $t->boolean('aktif')->default(true);
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'aktif']);
        });

        Schema::create('air_penaatan_bakus', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('penaatan_id')->constrained('air_penaatans')->cascadeOnDelete();
            $t->foreignId('parameter_id')->constrained('lingkungan_parameters')->cascadeOnDelete();
            $t->decimal('kadar_min', 12, 4)->nullable();
            $t->decimal('kadar_maks', 12, 4)->nullable();
            $t->decimal('beban_maks_kg_hari', 14, 3)->nullable();
            $t->string('acuan', 200)->nullable();
            $t->timestamps();

            $t->unique(['penaatan_id', 'parameter_id']);
            $t->index(['company_id', 'penaatan_id']);
        });

        Schema::create('air_pelampauans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('penaatan_id')->constrained('air_penaatans')->cascadeOnDelete();
            $t->foreignId('parameter_id')->nullable()->constrained('lingkungan_parameters')->nullOnDelete();
            $t->string('kunci', 60);
            $t->string('jenis', 10);
            $t->date('tanggal');
            $t->decimal('nilai', 16, 4);
            $t->string('batas', 80);
            $t->string('satuan', 20)->nullable();
            $t->string('penyebab', 20);
            $t->decimal('curah_hujan_mm', 8, 2)->nullable();
            $t->text('uraian');
            $t->text('tindakan');
            $t->date('dilaporkan_pada')->nullable();
            $t->string('nomor_surat', 120)->nullable();
            $t->timestamps();

            $t->unique(['penaatan_id', 'kunci']);
            $t->index(['company_id', 'tanggal']);
        });

        Schema::create('air_laporans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('tahun');
            $t->unsignedTinyInteger('triwulan');
            $t->date('tanggal_kirim');
            $t->string('nomor', 120);
            $t->string('penerima', 300)->nullable();
            $t->text('catatan')->nullable();
            $t->json('ringkasan')->nullable();
            $t->timestamps();

            $t->unique(['company_id', 'tahun', 'triwulan']);
        });

        Schema::create('air_papans', function (Blueprint $t) {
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
        Schema::dropIfExists('air_papans');
        Schema::dropIfExists('air_laporans');
        Schema::dropIfExists('air_pelampauans');
        Schema::dropIfExists('air_penaatan_bakus');
        Schema::dropIfExists('air_penaatans');
    }
};
