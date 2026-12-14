<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Komite KP & P5M (Update 63): susunan Komite Keselamatan Pertambangan,
 * rapat komite dengan daftar hadir, notulen dan keputusan, serta P5M
 * harian per regu beserta masukan pekerjanya.
 *
 * Dokumen SMKP yang dijawab: No 13 (struktur dan program Komite KP).
 *
 * Status keputusan rapat TIDAK disimpan di sini. Setiap keputusan
 * melahirkan satu tindak lanjut, dan statusnya dibaca dari situ, supaya
 * notulen dan register tindak lanjut tidak dapat saling berselisih.
 *
 * Topik P5M bawaan EQOHSEE tidak disimpan di tabel: ia ditulis di
 * App\Support\Komite\Katalog. Tabel p5m_topik hanya memuat topik milik
 * perusahaan, sehingga setiap barisnya tetap berlingkup perusahaan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('komite_anggota', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pekerja_id')->nullable()->constrained('mnr_pekerja')->nullOnDelete();
            $t->string('nama', 150);
            $t->string('peran', 20);                        // ketua | sekretaris | anggota
            $t->string('unsur', 20);                        // manajemen | pekerja
            $t->string('jabatan', 120)->nullable();
            $t->date('mulai');
            $t->date('selesai')->nullable();
            $t->string('nomor_sk', 80)->nullable();
            $t->timestamps();
            $t->index(['company_id', 'peran']);
        });

        Schema::create('komite_rapat', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kode', 40);
            $t->string('jenis', 20)->default('rutin');      // rutin | khusus
            $t->date('rencana_tanggal');
            $t->date('tanggal')->nullable();
            $t->string('tempat', 160)->nullable();
            $t->json('agenda')->nullable();
            $t->text('pembahasan')->nullable();
            $t->string('status', 30)->default('dijadwalkan'); // dijadwalkan | berlangsung | menunggu_pengesahan | disahkan | batal
            $t->text('catatan_revisi')->nullable();
            $t->foreignId('notulis_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('diajukan_pada')->nullable();
            $t->foreignId('disahkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('disahkan_pada')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'kode']);
            $t->index(['company_id', 'status']);
        });

        Schema::create('komite_hadir', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('rapat_id')->constrained('komite_rapat')->cascadeOnDelete();
            $t->foreignId('anggota_id')->nullable()->constrained('komite_anggota')->nullOnDelete();
            $t->string('nama', 150);
            $t->boolean('hadir')->default(false);
            $t->string('keterangan', 160)->nullable();
            $t->timestamps();
            $t->index(['company_id', 'rapat_id']);
        });

        Schema::create('komite_keputusan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('rapat_id')->constrained('komite_rapat')->cascadeOnDelete();
            $t->text('uraian');
            $t->string('pic', 150);
            $t->date('target');
            $t->foreignId('tindak_lanjut_id')->nullable()->constrained('tindak_lanjut')->nullOnDelete();
            $t->timestamps();
            $t->index(['company_id', 'rapat_id']);
        });

        Schema::create('p5m_topik', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('judul', 160);
            $t->text('isi')->nullable();
            $t->unsignedTinyInteger('bulan')->nullable();
            $t->foreignId('studio_dokumen_id')->nullable()->constrained('studio_dokumen')->nullOnDelete();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
            $t->index(['company_id', 'bulan']);
        });

        Schema::create('p5m', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();   // pemimpin P5M
            $t->string('kode', 40);
            $t->date('tanggal');
            $t->string('shift', 10)->nullable();
            $t->foreignId('regu_id')->nullable()->constrained('hr_regu')->nullOnDelete();
            $t->string('regu_nama', 80)->nullable();
            $t->string('lokasi', 160)->nullable();
            $t->foreignId('topik_id')->nullable()->constrained('p5m_topik')->nullOnDelete();
            $t->string('topik', 200);
            $t->unsignedSmallInteger('jumlah_hadir')->default(0);
            $t->unsignedSmallInteger('jumlah_regu')->nullable();
            $t->text('catatan')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'kode']);
            $t->index(['company_id', 'tanggal']);
        });

        Schema::create('p5m_hadir', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('p5m_id')->constrained('p5m')->cascadeOnDelete();
            $t->foreignId('pekerja_id')->nullable()->constrained('mnr_pekerja')->nullOnDelete();
            $t->string('nama', 150);
            $t->boolean('hadir')->default(true);
            $t->timestamps();
            $t->index(['company_id', 'p5m_id']);
        });

        Schema::create('p5m_masukan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('p5m_id')->constrained('p5m')->cascadeOnDelete();
            $t->text('uraian');
            $t->string('jenis', 20)->default('bahaya');      // bahaya | usulan | pertanyaan
            $t->boolean('perlu_tindakan')->default(false);
            $t->foreignId('tindak_lanjut_id')->nullable()->constrained('tindak_lanjut')->nullOnDelete();
            $t->timestamps();
            $t->index(['company_id', 'p5m_id']);
        });
    }

    public function down(): void
    {
        foreach (['p5m_masukan', 'p5m_hadir', 'p5m', 'p5m_topik', 'komite_keputusan', 'komite_hadir', 'komite_rapat', 'komite_anggota'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};
