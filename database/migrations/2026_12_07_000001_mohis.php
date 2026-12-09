<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MOHIS — Mining Occupational Health Intelligence System.
 *
 * Rekam kesehatan kerja pekerja tambang: pemeriksaan (MCU) dengan nilai
 * mentah dan nilai baku per observasi, hasil skor terversi (RAHMA 3×3,
 * CKD-EPI 2021, FIB-4, STOP-BANG, ESS, spirometri, audiometri STS),
 * keputusan kelayakan kerja yang ditandatangani dokter, antrean tindak
 * lanjut ber-SLA, kasus PAK tujuh langkah, pengukuran pajanan, setelan
 * modul, dan jejak audit berantai hash.
 *
 * Dua tambahan di luar tabel mohis_*: kolom peran users.mohis_role, dan
 * stat_pak.asal_ref — rujukan kasus PAK yang dikirim MOHIS ke OHSEC
 * Statistik, supaya pengiriman ulang memperbarui baris yang sama alih-alih
 * menambah kasus kedua untuk satu orang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('mohis_role', 20)->nullable();
        });

        Schema::table('stat_pak', function (Blueprint $t) {
            $t->string('asal_ref', 80)->nullable()->index();
        });

        Schema::create('mohis_pekerja', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kode', 40);
            $t->string('nama', 150);
            $t->string('jenis_kelamin', 10)->nullable();
            $t->date('tanggal_lahir')->nullable();
            $t->string('perusahaan', 150)->nullable();
            $t->string('site', 100)->nullable();
            $t->string('departemen', 100)->nullable();
            $t->string('jabatan', 120)->nullable();
            $t->string('seg', 60)->nullable();
            $t->string('kritis', 5)->nullable();
            $t->date('mulai_kerja')->nullable();
            $t->string('status', 20)->default('Aktif');
            $t->text('keterangan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'kode']);
            $t->index(['company_id', 'departemen']);
        });

        Schema::create('mohis_impor', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nama_berkas', 190);
            $t->char('sidik', 64)->nullable();
            $t->unsignedInteger('baris')->default(0);
            $t->unsignedInteger('diterima')->default(0);
            $t->unsignedInteger('ditolak')->default(0);
            $t->string('status', 16)->default('pratinjau');
            $t->json('ringkasan')->nullable();
            $t->longText('data')->nullable();
            $t->dateTime('diterapkan_pada')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'status']);
        });

        Schema::create('mohis_pemeriksaan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pekerja_id')->constrained('mohis_pekerja')->cascadeOnDelete();
            $t->foreignId('impor_id')->nullable()->constrained('mohis_impor')->nullOnDelete();
            $t->date('tanggal');
            $t->string('jenis', 20)->default('Berkala');
            $t->string('klinik', 150)->nullable();
            $t->string('sumber', 12)->default('manual');
            $t->unsignedTinyInteger('usia')->nullable();
            $t->string('prioritas', 30)->nullable();
            $t->dateTime('dihitung_pada')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'tanggal']);
            $t->index(['pekerja_id', 'tanggal']);
        });

        Schema::create('mohis_observasi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pemeriksaan_id')->constrained('mohis_pemeriksaan')->cascadeOnDelete();
            $t->string('kode', 40);
            $t->decimal('nilai', 12, 4)->nullable();
            $t->string('teks', 40)->nullable();
            $t->string('nilai_mentah', 60)->nullable();
            $t->string('satuan_mentah', 20)->nullable();
            $t->string('satuan', 20)->nullable();
            $t->boolean('aktif')->default(true);
            // Menunjuk ke observasi yang dikoreksinya. nullOnDelete, bukan kaskade:
            // pembuangan data contoh menghitung baris yang terhapus, dan kaskade
            // di dalam satu tabel tidak ikut terhitung.
            $t->foreignId('koreksi_dari')->nullable()->constrained('mohis_observasi')->nullOnDelete();
            $t->string('alasan_koreksi', 300)->nullable();
            $t->timestamps();

            $t->index(['pemeriksaan_id', 'kode', 'aktif']);
            $t->index(['company_id', 'kode']);
        });

        Schema::create('mohis_skor', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pemeriksaan_id')->constrained('mohis_pemeriksaan')->cascadeOnDelete();
            $t->string('kode', 30);
            $t->string('versi', 20);
            $t->string('status', 20);
            $t->decimal('nilai', 10, 3)->nullable();
            $t->string('kategori', 60)->nullable();
            $t->unsignedTinyInteger('tingkat')->nullable();
            $t->unsignedTinyInteger('sumbu_x')->nullable();
            $t->unsignedTinyInteger('sumbu_y')->nullable();
            $t->string('prioritas', 30)->nullable();
            $t->json('rincian')->nullable();
            $t->timestamps();

            $t->unique(['pemeriksaan_id', 'kode', 'versi']);
            $t->index(['company_id', 'kode', 'status']);
        });

        Schema::create('mohis_keputusan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pekerja_id')->constrained('mohis_pekerja')->cascadeOnDelete();
            $t->foreignId('pemeriksaan_id')->nullable()->constrained('mohis_pemeriksaan')->nullOnDelete();
            $t->unsignedSmallInteger('versi')->default(1);
            $t->string('status', 30);
            $t->string('pembatasan', 300)->nullable();
            $t->date('berlaku_sampai')->nullable();
            $t->text('catatan_klinis')->nullable();
            $t->foreignId('menggantikan_id')->nullable()->constrained('mohis_keputusan')->nullOnDelete();
            $t->string('alasan_amandemen', 300)->nullable();
            $t->string('penanda_tangan', 150)->nullable();
            $t->dateTime('ditandatangani_pada')->nullable();
            $t->boolean('aktif')->default(true);
            $t->string('sinkron', 16)->nullable();
            $t->string('sinkron_pesan', 200)->nullable();
            $t->timestamps();

            $t->index(['company_id', 'aktif', 'status']);
            $t->index(['pekerja_id', 'aktif']);
        });

        Schema::create('mohis_tindak_lanjut', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pekerja_id')->constrained('mohis_pekerja')->cascadeOnDelete();
            $t->foreignId('pemeriksaan_id')->nullable()->constrained('mohis_pemeriksaan')->nullOnDelete();
            $t->string('prioritas', 30);
            $t->string('jenis', 60);
            $t->string('pemicu', 300)->nullable();
            $t->dateTime('tenggat');
            $t->string('status', 16)->default('terbuka');
            $t->dateTime('selesai_pada')->nullable();
            $t->foreignId('selesai_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'status', 'tenggat']);
        });

        Schema::create('mohis_pak', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pekerja_id')->constrained('mohis_pekerja')->cascadeOnDelete();
            $t->string('nomor', 40);
            $t->date('tanggal');
            $t->text('diagnosis')->nullable();
            $t->string('icd10', 10)->nullable();
            $t->string('kelompok', 80)->nullable();
            $t->json('pajanan')->nullable();
            $t->text('langkah')->nullable();
            $t->string('pajanan_cukup', 10)->nullable();
            $t->unsignedTinyInteger('langkah_selesai')->default(0);
            $t->string('keputusan', 40)->nullable();
            $t->string('status', 16)->default('draf');
            $t->foreignId('ditetapkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->string('penetap', 150)->nullable();
            $t->dateTime('ditetapkan_pada')->nullable();
            $t->string('sinkron', 16)->nullable();
            $t->string('sinkron_pesan', 200)->nullable();
            $t->timestamps();

            $t->index(['company_id', 'status']);
        });

        Schema::create('mohis_pajanan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->date('tanggal')->nullable();
            $t->string('seg', 60)->nullable();
            $t->string('departemen', 100)->nullable();
            $t->string('lokasi', 150)->nullable();
            $t->string('agen', 60)->nullable();
            $t->decimal('nilai', 12, 3)->nullable();
            $t->string('satuan', 20)->nullable();
            $t->decimal('nab', 12, 3)->nullable();
            $t->decimal('rasio', 8, 3)->nullable();
            $t->string('metode', 150)->nullable();
            $t->text('keterangan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'agen', 'tanggal']);
        });

        Schema::create('mohis_setelan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->unique()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kebijakan_rentang', 20)->default('tidak_dihitung');
            $t->foreignId('kebijakan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->string('kebijakan_penetap', 150)->nullable();
            $t->dateTime('kebijakan_pada')->nullable();
            $t->unsignedSmallInteger('sla_urgent_jam')->default(48);
            $t->unsignedSmallInteger('sla_tinggi_hari')->default(7);
            $t->unsignedSmallInteger('sla_tinjau_hari')->default(30);
            $t->unsignedSmallInteger('ambang_supresi')->default(5);
            $t->unsignedSmallInteger('interval_mcu_bulan')->default(12);
            $t->unsignedSmallInteger('pengingat_hari')->default(30);
            $t->boolean('sinkron_statistik')->default(true);
            $t->string('satuan_tampil', 10)->default('mg/dL');
            $t->timestamps();
        });

        Schema::create('mohis_jejak', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('pengguna', 150)->nullable();
            $t->string('peran', 40)->nullable();
            $t->string('aksi', 40);
            $t->string('objek', 40)->nullable();
            $t->unsignedBigInteger('objek_id')->nullable();
            $t->string('tujuan', 60)->nullable();
            $t->string('ringkasan', 500)->nullable();
            $t->string('ip', 45)->nullable();
            $t->char('hash_sebelum', 64)->nullable();
            $t->char('hash', 64);
            $t->timestamp('created_at')->nullable();

            $t->index(['company_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['mohis_jejak', 'mohis_setelan', 'mohis_pajanan', 'mohis_pak', 'mohis_tindak_lanjut', 'mohis_keputusan',
            'mohis_skor', 'mohis_observasi', 'mohis_pemeriksaan', 'mohis_impor', 'mohis_pekerja'] as $tabel) {
            Schema::dropIfExists($tabel);
        }

        Schema::table('stat_pak', function (Blueprint $t) {
            $t->dropIndex(['asal_ref']);
            $t->dropColumn('asal_ref');
        });

        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('mohis_role');
        });
    }
};
