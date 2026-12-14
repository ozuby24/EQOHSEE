<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Izin Kerja tahap B (Update 68): penangguhan dan kelanjutan,
 * perpanjangan masa berlaku, serah terima antar-shift, dan audit
 * lapangan izin.
 *
 * Izin yang ditangguhkan tidak berlaku sampai dilanjutkan, walau jamnya
 * masih di dalam masa berlaku. Perpanjangan menyimpan jam selesai lama
 * supaya jejaknya tidak hilang ketika jam selesai izin digeser.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('izin_jedas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('izin_kerja_id')->constrained()->cascadeOnDelete();

            $t->string('alasan');
            $t->text('keterangan')->nullable();
            $t->dateTime('mulai');
            $t->foreignId('dihentikan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedSmallInteger('orang_dikeluarkan')->default(0);

            $t->dateTime('selesai')->nullable();
            $t->foreignId('dilanjutkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->text('catatan_lanjut')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'izin_kerja_id']);
            $t->index(['company_id', 'selesai']);
        });

        Schema::create('izin_perpanjangans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('izin_kerja_id')->constrained()->cascadeOnDelete();

            $t->dateTime('selesai_lama');
            $t->dateTime('selesai_baru');
            $t->text('alasan');
            $t->string('status')->default('diajukan');   // diajukan, disetujui, ditolak
            $t->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('ditinjau_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('ditinjau_pada')->nullable();
            $t->text('catatan_tinjau')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'izin_kerja_id']);
            $t->index(['company_id', 'status']);
        });

        Schema::create('izin_serah_terimas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('izin_kerja_id')->constrained()->cascadeOnDelete();

            $t->dateTime('waktu');
            $t->string('dari_pengawas');
            $t->string('ke_pengawas');
            $t->text('keadaan_pekerjaan');
            $t->text('bahaya_tersisa')->nullable();
            $t->boolean('isolasi_diperiksa')->default(false);
            $t->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['company_id', 'izin_kerja_id']);
        });

        Schema::create('izin_audits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('izin_kerja_id')->constrained()->cascadeOnDelete();

            $t->dateTime('waktu');
            $t->string('auditor');
            $t->json('jawaban');                  // kode butir => ya / tidak / na
            $t->unsignedTinyInteger('skor');       // persen dari butir yang berlaku
            $t->text('temuan')->nullable();
            $t->boolean('hentikan')->default(false); // audit memutuskan pekerjaan dihentikan
            $t->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['company_id', 'waktu']);
            $t->index(['company_id', 'izin_kerja_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('izin_audits');
        Schema::dropIfExists('izin_serah_terimas');
        Schema::dropIfExists('izin_perpanjangans');
        Schema::dropIfExists('izin_jedas');
    }
};
