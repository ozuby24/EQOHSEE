<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Angkutan tahap B (Update 77): register jalan tambang, inspeksi jalan,
 * dan status jalan (buka, terbatas, tutup).
 *
 * Syarat geometri jalan tambang dalam Kepmen ESDM 1827 K/30/MEM/2018
 * diukur terhadap UNIT TERBESAR yang melintas: lebar jalan terhadap
 * lebar unit, tanggul dan separator terhadap diameter roda. Karena itu
 * ukuran unit ditambahkan pada armada, dan tiap ruas jalan menunjuk
 * unit acuannya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('angkut_alats', function (Blueprint $t) {
            $t->decimal('lebar_m', 5, 2)->nullable()->after('faktor_isi');
            $t->decimal('diameter_roda_m', 4, 2)->nullable()->after('lebar_m');
            $t->decimal('lebar_roda_m', 4, 2)->nullable()->after('diameter_roda_m');
        });

        Schema::create('angkut_jalans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kode', 30);
            $t->string('nama', 150);
            $t->string('jenis', 15);
            $t->string('arah', 5);
            $t->foreignId('angkut_alat_id')->nullable()->constrained('angkut_alats')->nullOnDelete();
            $t->decimal('panjang_m', 8, 1)->nullable();
            $t->decimal('lebar_m', 5, 2)->nullable();
            $t->decimal('grade_persen', 4, 1)->nullable();
            $t->boolean('kajian_grade')->default(false);
            $t->decimal('cross_slope_persen', 4, 1)->nullable();
            $t->boolean('box_cut')->default(false);
            $t->decimal('tinggi_tanggul_m', 4, 2)->nullable();
            $t->boolean('ada_simpang')->default(false);
            $t->decimal('tinggi_separator_m', 4, 2)->nullable();
            $t->decimal('lebar_separator_m', 4, 2)->nullable();
            $t->decimal('sudut_simpang_derajat', 4, 1)->nullable();
            $t->unsignedSmallInteger('batas_kecepatan_kmh')->nullable();
            $t->string('status', 10)->default('buka');
            $t->string('status_alasan', 300)->nullable();
            $t->dateTime('status_sejak')->nullable();
            $t->boolean('aktif')->default(true);
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->unique(['company_id', 'kode']);
            $t->index(['company_id', 'status']);
        });

        Schema::create('angkut_jalan_inspeksis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('angkut_jalan_id')->constrained('angkut_jalans')->cascadeOnDelete();
            $t->dateTime('waktu');
            $t->string('pemeriksa', 120);
            $t->string('cuaca', 60)->nullable();
            $t->json('jawaban');
            $t->unsignedTinyInteger('skor');
            $t->decimal('lebar_m', 5, 2)->nullable();
            $t->decimal('grade_persen', 4, 1)->nullable();
            $t->decimal('cross_slope_persen', 4, 1)->nullable();
            $t->decimal('tinggi_tanggul_m', 4, 2)->nullable();
            $t->string('status', 10);
            $t->text('temuan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'waktu']);
            $t->index(['company_id', 'angkut_jalan_id', 'waktu']);
        });

        Schema::create('angkut_jalan_statuses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('angkut_jalan_id')->constrained('angkut_jalans')->cascadeOnDelete();
            $t->foreignId('angkut_jalan_inspeksi_id')->nullable()->constrained('angkut_jalan_inspeksis')->nullOnDelete();
            $t->string('status', 10);
            $t->string('alasan', 300)->nullable();
            $t->string('oleh', 120);
            $t->dateTime('waktu');
            $t->timestamps();

            $t->index(['company_id', 'angkut_jalan_id', 'waktu']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('angkut_jalan_statuses');
        Schema::dropIfExists('angkut_jalan_inspeksis');
        Schema::dropIfExists('angkut_jalans');

        Schema::table('angkut_alats', function (Blueprint $t) {
            $t->dropColumn(['lebar_m', 'diameter_roda_m', 'lebar_roda_m']);
        });
    }
};
