<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanggap Darurat tahap B (Update 65): aktivasi darurat nyata dan ECC.
 *
 * Satu aktivasi adalah satu keadaan darurat yang sedang atau pernah
 * ditangani, dari laporan pertama sampai ditutup:
 *
 *   - laporan awal berformat ETHANE (lokasi, jenis kejadian, bahaya,
 *     akses, jumlah korban, kebutuhan) beserta kilometer dan zonanya;
 *   - log ECC berurut waktu, sebagian ditulis otomatis setiap kali
 *     regu dikirim, tiba, korban dicatat, atau status berubah;
 *   - pengerahan regu, sarana, mitra, dan bantuan luar dengan jam
 *     berangkat, tiba, dan kembali;
 *   - daftar korban dengan triase P1–P4, kesadaran AVPU, kondisi medis,
 *     jam ditemukan dan ditangani, serta rujukan ke faskes.
 *
 * Aktivasi nyata yang ditutup dapat diteruskan menjadi insiden di modul
 * Investigasi. Aktivasi simulasi (latihan memakai layar ECC) tidak
 * pernah diteruskan dan tidak dihitung di statistik kejadian.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('darurat_aktivasi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nomor', 30);
            $t->boolean('simulasi')->default(false);
            $t->string('judul', 200);
            $t->string('jenis', 30);
            $t->foreignId('skenario_id')->nullable()->constrained('darurat_skenario')->nullOnDelete();
            $t->unsignedTinyInteger('tingkat')->default(1);
            $t->string('status', 20)->default('aktif');

            /* ETHANE */
            $t->string('lokasi', 200);
            $t->decimal('km', 6, 1)->nullable();
            $t->foreignId('zona_id')->nullable()->constrained('darurat_zona')->nullOnDelete();
            $t->string('kejadian', 300)->nullable();
            $t->text('bahaya')->nullable();
            $t->string('akses', 300)->nullable();
            $t->unsignedSmallInteger('jumlah_korban')->default(0);
            $t->string('kebutuhan', 300)->nullable();

            $t->string('pelapor', 150)->nullable();
            $t->string('kanal', 20)->default('radio');
            $t->string('komandan', 150)->nullable();

            $t->dateTime('waktu_lapor');
            $t->dateTime('waktu_dispatch')->nullable();
            $t->dateTime('waktu_tiba')->nullable();
            $t->dateTime('waktu_terkendali')->nullable();
            $t->dateTime('waktu_ditutup')->nullable();

            $t->text('ringkasan')->nullable();
            $t->text('pelajaran')->nullable();
            $t->foreignId('insiden_id')->nullable()->constrained('inv_insiden')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();

            $t->unique(['company_id', 'nomor']);
            $t->index(['company_id', 'status']);
            $t->index(['company_id', 'waktu_lapor']);
        });

        Schema::create('darurat_aktivasi_log', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('aktivasi_id')->constrained('darurat_aktivasi')->cascadeOnDelete();
            $t->dateTime('waktu');
            $t->string('jenis', 20)->default('catatan');
            $t->text('isi');
            $t->string('oleh', 150)->nullable();
            $t->boolean('otomatis')->default(false);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();

            $t->index(['company_id', 'aktivasi_id', 'waktu']);
        });

        Schema::create('darurat_dispatch', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('aktivasi_id')->constrained('darurat_aktivasi')->cascadeOnDelete();
            $t->string('jenis', 20);
            $t->foreignId('tim_id')->nullable()->constrained('darurat_tim')->nullOnDelete();
            $t->foreignId('sarana_id')->nullable()->constrained('darurat_sarana')->nullOnDelete();
            $t->foreignId('mitra_id')->nullable()->constrained('darurat_mitra')->nullOnDelete();
            $t->foreignId('kontak_id')->nullable()->constrained('darurat_kontak')->nullOnDelete();
            $t->string('nama', 150);
            $t->string('pic', 150)->nullable();
            $t->dateTime('dikirim');
            $t->dateTime('tiba')->nullable();
            $t->dateTime('kembali')->nullable();
            $t->string('catatan', 300)->nullable();
            $t->timestamps();

            $t->index(['company_id', 'aktivasi_id']);
        });

        Schema::create('darurat_korban', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('aktivasi_id')->constrained('darurat_aktivasi')->cascadeOnDelete();
            $t->string('nama', 150);
            $t->string('perusahaan', 150)->nullable();
            $t->string('jabatan', 150)->nullable();
            $t->string('triase', 2);
            $t->string('kesadaran', 1)->nullable();
            $t->json('kondisi')->nullable();
            $t->text('keluhan')->nullable();
            $t->text('tindakan')->nullable();
            $t->dateTime('ditemukan')->nullable();
            $t->dateTime('ditangani')->nullable();
            $t->string('status', 20)->default('di_tkp');
            $t->foreignId('kontak_id')->nullable()->constrained('darurat_kontak')->nullOnDelete();
            $t->dateTime('berangkat')->nullable();
            $t->dateTime('tiba_faskes')->nullable();
            $t->string('catatan', 300)->nullable();
            $t->timestamps();

            $t->index(['company_id', 'aktivasi_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('darurat_korban');
        Schema::dropIfExists('darurat_dispatch');
        Schema::dropIfExists('darurat_aktivasi_log');
        Schema::dropIfExists('darurat_aktivasi');
    }
};
