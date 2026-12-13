<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Studio Dokumen (Update 58): penyusun SOP, Instruksi Kerja, IBPR, dan
 * JSEA berbantuan AI, sampai terbit ke register ISO & Dokumen.
 *
 * Draf disimpan terpisah dari register `documents`. Register menjawab
 * dokumen apa yang BERLAKU; draf yang belum diperiksa tidak boleh ikut
 * terbaca di sana sebagai dokumen. Baru saat disahkan, satu baris
 * `documents` (dan satu baris `document_revisions`) ditulis.
 *
 * Isi dokumen dipecah per bagian, satu baris per bagian, karena bagian
 * itulah satuan kerja AI maupun pemeriksa: saran AI selalu untuk satu
 * bagian, dan "lengkap atau belum" juga dinilai per bagian.
 *
 * `ai_kredit_pakai` adalah meteran kredit AI bersama. Kuota
 * `ai.kredit_bulanan` sudah lama tercantum di daftar harga tetapi belum
 * pernah dihitung; Studio adalah pemakai pertamanya, dan modul lain
 * dapat mencatat ke tabel yang sama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('studio_dokumen', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $t->string('jenis', 12);                       // sop | ik | ibpr | jsea
            $t->string('kode', 60);
            $t->string('judul', 200);
            $t->string('departemen', 120)->nullable();
            $t->string('area', 160)->nullable();
            $t->unsignedInteger('revisi')->default(0);
            $t->string('status', 16)->default('draf');      // draf | diajukan | diperiksa | terbit | ditarik
            $t->json('bekal')->nullable();                  // isian singkat untuk AI
            $t->unsignedTinyInteger('skor_lengkap')->nullable();

            // Dokumen induk (SOP untuk JSEA/IK turunannya) dan baris
            // register setelah terbit.
            $t->foreignId('induk_id')->nullable()->constrained('studio_dokumen')->nullOnDelete();
            $t->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();

            // Berkas asal (unggahan) dan hasil analisanya.
            $t->string('berkas_asal')->nullable();
            $t->string('nama_berkas_asal', 200)->nullable();
            $t->text('analisa_ringkasan')->nullable();
            $t->json('analisa_temuan')->nullable();

            // Alur persetujuan.
            $t->text('catatan_revisi')->nullable();
            $t->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('diajukan_pada')->nullable();
            $t->foreignId('diperiksa_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('diperiksa_pada')->nullable();
            $t->foreignId('disahkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('disahkan_pada')->nullable();
            $t->date('tanggal_tinjau')->nullable();

            $t->timestamps();

            $t->index(['company_id', 'status']);
            $t->index(['company_id', 'jenis']);
        });

        Schema::create('studio_bagian', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('dokumen_id')->constrained('studio_dokumen')->cascadeOnDelete();
            $t->string('kunci', 40);
            $t->unsignedSmallInteger('urutan')->default(0);
            $t->longText('teks')->nullable();               // bagian berbentuk teks
            $t->json('baris')->nullable();                  // bagian berbentuk tabel
            $t->string('asal', 12)->default('manual');      // manual | ai | impor
            $t->foreignId('diubah_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->unique(['dokumen_id', 'kunci']);
            $t->index(['company_id', 'dokumen_id']);
        });

        Schema::create('studio_saran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('dokumen_id')->constrained('studio_dokumen')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('bagian_kunci', 40);
            $t->string('aksi', 20);                         // kerangka | lengkapi | perjelas | definisi | referensi | perintah | analisa
            $t->longText('usulan_teks')->nullable();
            $t->json('usulan_baris')->nullable();
            $t->text('alasan')->nullable();
            $t->json('perlu_cek')->nullable();
            $t->string('status', 12)->default('baru');      // baru | diterima | ditolak
            $t->unsignedSmallInteger('kredit')->default(0);
            $t->string('penyedia', 20)->nullable();
            $t->string('model', 80)->nullable();
            $t->timestamps();

            $t->index(['company_id', 'dokumen_id', 'status']);
        });

        Schema::create('ai_kredit_pakai', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('modul', 30);
            $t->string('aksi', 30);
            $t->unsignedSmallInteger('kredit');
            $t->string('periode', 7);                       // YYYY-MM
            $t->nullableMorphs('sumber');
            $t->timestamps();

            $t->index(['company_id', 'periode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_kredit_pakai');
        Schema::dropIfExists('studio_saran');
        Schema::dropIfExists('studio_bagian');
        Schema::dropIfExists('studio_dokumen');
    }
};
