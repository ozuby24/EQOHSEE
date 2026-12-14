<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanggap Darurat tahap C (Update 66): bank soal dan ujian ERT, serta
 * papan siaga publik lewat QR.
 *
 *   - Bank soal per bab, diimpor perusahaan dari berkas XLSX atau CSV
 *     (pertanyaan dwibahasa, empat pilihan, satu jawaban). Aplikasi tidak
 *     membawa soal bawaan.
 *   - Paket ujian memilih bab, jumlah soal, durasi, dan ambang lulus yang
 *     ditetapkan perusahaan. Tiap sesi menyimpan urutan soal dan
 *     jawabannya, sehingga nilai dapat diperiksa ulang. Lulus ujian dapat
 *     menerbitkan kompetensi anggota.
 *   - Papan siaga: halaman tanpa login lewat token acak untuk ditempel
 *     di pos atau ditampilkan di layar (nomor darurat, siaga, Pos FAR,
 *     titik kumpul, ETHANE, triase, dan kuis singkat).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('darurat_bab', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kode', 10);
            $t->string('nama', 250);
            $t->unsignedSmallInteger('urutan')->default(0);
            $t->timestamps();

            $t->unique(['company_id', 'kode']);
        });

        Schema::create('darurat_soal', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('bab_id')->constrained('darurat_bab')->cascadeOnDelete();
            $t->unsignedInteger('nomor')->nullable();
            $t->text('pertanyaan');
            $t->text('pertanyaan_en')->nullable();
            $t->json('opsi');
            $t->char('jawaban', 1);
            $t->text('penjelasan')->nullable();
            $t->boolean('aktif')->default(true);
            $t->boolean('publik')->default(false);
            $t->timestamps();

            $t->index(['company_id', 'bab_id']);
        });

        Schema::create('darurat_ujian', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kode', 30);
            $t->string('judul', 200);
            $t->json('bab')->nullable();
            $t->unsignedSmallInteger('jumlah_soal');
            $t->unsignedSmallInteger('durasi_menit')->nullable();
            $t->unsignedTinyInteger('ambang_lulus');
            $t->string('kompetensi', 30)->nullable();
            $t->unsignedSmallInteger('masa_berlaku_bulan')->nullable();
            $t->boolean('buka')->default(true);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();

            $t->unique(['company_id', 'kode']);
        });

        Schema::create('darurat_ujian_sesi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('ujian_id')->constrained('darurat_ujian')->cascadeOnDelete();
            $t->foreignId('anggota_id')->nullable()->constrained('darurat_anggota')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nama', 150);
            $t->json('soal');
            $t->json('jawaban')->nullable();
            $t->dateTime('mulai');
            $t->dateTime('selesai')->nullable();
            $t->unsignedSmallInteger('benar')->nullable();
            $t->decimal('skor', 5, 1)->nullable();
            $t->boolean('lulus')->nullable();
            $t->foreignId('kompetensi_id')->nullable()->constrained('darurat_kompetensi')->nullOnDelete();
            $t->timestamps();

            $t->index(['company_id', 'ujian_id']);
        });

        Schema::create('darurat_papan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nama', 150);
            $t->string('token', 40)->unique();
            $t->foreignId('zona_id')->nullable()->constrained('darurat_zona')->nullOnDelete();
            $t->boolean('tampil_siaga')->default(true);
            $t->boolean('tampil_kuis')->default(true);
            $t->boolean('aktif')->default(true);
            $t->timestamps();

            $t->index(['company_id', 'aktif']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('darurat_papan');
        Schema::dropIfExists('darurat_ujian_sesi');
        Schema::dropIfExists('darurat_ujian');
        Schema::dropIfExists('darurat_soal');
        Schema::dropIfExists('darurat_bab');
    }
};
