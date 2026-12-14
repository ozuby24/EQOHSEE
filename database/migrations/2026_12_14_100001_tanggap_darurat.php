<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanggap Darurat (Update 62): skenario, Tim Tanggap Darurat, sarana
 * darurat beserta pemeriksaannya, program dan laporan latihan, dan
 * kontak darurat.
 *
 * Dua dokumen SMKP yang dijawab modul ini: No 14 (susunan dan program
 * Tim Tanggap Darurat) dan No 21 (prosedur kesiapsiagaan dan tanggap
 * darurat beserta rekaman simulasinya).
 *
 * Durasi latihan TIDAK disimpan. Yang disimpan tiga cap waktu (alarm,
 * tiba di titik kumpul, hitung orang selesai); durasinya dihitung dari
 * situ, sehingga angka di laporan tidak dapat berbeda dari waktu yang
 * dicatat di lapangan.
 *
 * Target waktu evakuasi dan frekuensi latihan diisi perusahaan per
 * skenario, tanpa angka bawaan: angka yang tampak seperti ketentuan
 * peraturan padahal karangan aplikasi lebih berbahaya daripada kolom
 * kosong.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('darurat_sarana', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kode', 40);
            $t->string('jenis', 20);                        // apar | hydrant | p3k | ambulans | tandu | alarm | titik_kumpul | eyewash | spill_kit | lainnya
            $t->string('nama', 160);
            $t->string('lokasi', 160)->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->json('spesifikasi')->nullable();            // kapasitas, media, merek
            $t->date('isi_ulang_terakhir')->nullable();
            $t->date('kedaluwarsa')->nullable();
            $t->unsignedSmallInteger('jadwal_cek_hari')->default(30);
            $t->string('status', 20)->default('siap');      // siap | perlu_perbaikan | tidak_siap
            $t->date('cek_terakhir')->nullable();
            $t->string('token_qr', 40)->nullable()->unique();
            $t->string('kode_barang', 60)->nullable();      // tautan ke Gudang, bila ada
            $t->text('catatan')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'kode']);
            $t->index(['company_id', 'jenis']);
        });

        Schema::create('darurat_skenario', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kode', 40);
            $t->string('nama', 160);
            $t->string('jenis', 30);                        // kebakaran | longsor | banjir | kecelakaan_unit | tumpahan_b3 | tenggelam | medis | cuaca | ledakan | lainnya
            $t->unsignedTinyInteger('tingkat')->default(1); // 1 lokal · 2 site · 3 butuh bantuan luar
            $t->string('lokasi', 160)->nullable();
            $t->text('pemicu')->nullable();
            $t->text('dampak')->nullable();
            $t->text('tindakan_awal')->nullable();
            $t->foreignId('titik_kumpul_id')->nullable()->constrained('darurat_sarana')->nullOnDelete();
            $t->unsignedSmallInteger('target_evakuasi_menit')->nullable();
            $t->unsignedSmallInteger('frekuensi_latihan_bulan')->nullable();
            $t->foreignId('studio_dokumen_id')->nullable()->constrained('studio_dokumen')->nullOnDelete();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'kode']);
            $t->index(['company_id', 'tingkat']);
        });

        Schema::create('darurat_tim', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nama', 120);
            $t->string('peran', 20);                        // ketua | wakil | pemadam | p3k | evakuasi | komunikasi | keamanan | logistik
            $t->string('shift', 40)->nullable();
            $t->text('tugas')->nullable();
            $t->unsignedSmallInteger('urutan')->default(0);
            $t->timestamps();
            $t->index(['company_id', 'peran']);
        });

        Schema::create('darurat_anggota', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('tim_id')->constrained('darurat_tim')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pekerja_id')->nullable()->constrained('mnr_pekerja')->nullOnDelete();
            $t->string('nama', 150);
            $t->string('jabatan', 120)->nullable();
            $t->string('telepon', 30)->nullable();
            $t->boolean('pimpinan_regu')->default(false);
            $t->string('sertifikat', 160)->nullable();
            $t->date('berlaku_sampai')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'tim_id']);
        });

        Schema::create('darurat_cek', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('sarana_id')->constrained('darurat_sarana')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->date('tanggal');
            $t->json('hasil');                              // [{butir, sesuai: bool, catatan}]
            $t->string('status', 20);                       // siap | perlu_perbaikan | tidak_siap
            $t->text('catatan')->nullable();
            $t->string('foto', 500)->nullable();
            $t->timestamps();
            $t->index(['company_id', 'sarana_id']);
        });

        Schema::create('darurat_latihan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('skenario_id')->nullable()->constrained('darurat_skenario')->nullOnDelete();
            $t->string('kode', 40);
            $t->string('jenis', 20);                        // tabletop | parsial | penuh
            $t->date('rencana_tanggal');
            $t->string('status', 20)->default('rencana');   // rencana | disetujui | dilaksanakan | diajukan | disahkan | batal
            $t->date('tanggal_pelaksanaan')->nullable();
            $t->string('lokasi', 160)->nullable();
            $t->unsignedInteger('jumlah_peserta')->nullable();
            $t->unsignedInteger('jumlah_hadir')->nullable();
            $t->timestamp('alarm_pada')->nullable();
            $t->timestamp('kumpul_pada')->nullable();
            $t->timestamp('hitung_selesai_pada')->nullable();
            $t->string('pengamat', 300)->nullable();
            $t->text('ringkasan')->nullable();
            $t->text('ringkasan_ai')->nullable();           // usulan AI, menunggu diterima atau ditolak
            $t->unsignedTinyInteger('nilai')->nullable();   // 0–100
            $t->string('foto', 500)->nullable();
            $t->text('catatan_revisi')->nullable();
            $t->foreignId('disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('disetujui_pada')->nullable();
            $t->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('diajukan_pada')->nullable();
            $t->foreignId('disahkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('disahkan_pada')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'kode']);
            $t->index(['company_id', 'status']);
        });

        Schema::create('darurat_temuan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('latihan_id')->constrained('darurat_latihan')->cascadeOnDelete();
            $t->text('uraian');
            $t->string('tingkat', 12)->default('sedang');   // rendah | sedang | tinggi
            $t->boolean('otomatis')->default(false);        // dibuat sistem (durasi melebihi target)
            $t->foreignId('tindak_lanjut_id')->nullable()->constrained('tindak_lanjut')->nullOnDelete();
            $t->timestamps();
            $t->index(['company_id', 'latihan_id']);
        });

        Schema::create('darurat_kontak', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nama', 160);
            $t->string('jenis', 20);                        // rumah_sakit | pemadam | polisi | bpbd | inspektur | internal | lainnya
            $t->string('instansi', 160)->nullable();
            $t->string('telepon', 40);
            $t->unsignedSmallInteger('waktu_tempuh_menit')->nullable();
            $t->string('catatan', 300)->nullable();
            $t->unsignedSmallInteger('urutan')->default(0);
            $t->timestamps();
            $t->index(['company_id', 'jenis']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('darurat_kontak');
        Schema::dropIfExists('darurat_temuan');
        Schema::dropIfExists('darurat_latihan');
        Schema::dropIfExists('darurat_cek');
        Schema::dropIfExists('darurat_anggota');
        Schema::dropIfExists('darurat_tim');
        Schema::dropIfExists('darurat_skenario');
        Schema::dropIfExists('darurat_sarana');
    }
};
