<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanggap Darurat tahap A (Update 64): organisasi ERT yang lengkap.
 *
 * Yang ditambahkan di atas Update 62:
 *
 *   - Struktur komando bertingkat (ERMC/KTT, wakil, ERC, ECC/ERT Leader,
 *     lalu fungsi Rescue, First Aider, Fire Fighter, Evacuation Warden,
 *     dan seterusnya) beserta tugas tiap jabatan, dan kontraktor mitra
 *     yang ikut siaga.
 *   - Roster jaga ERT per rentang tanggal dan shift, untuk menjawab
 *     "siapa yang siaga sekarang" tanpa membuka grup pesan.
 *   - Zona operasi per kilometer dengan Pos FAR, ambulans, dan PIC-nya,
 *     serta jarak tiap zona ke fasilitas kesehatan rujukan. Waktu tempuh
 *     dihitung dari jarak dan kecepatan, tidak diketik.
 *   - Kompetensi anggota (banyak sertifikat per orang), pelatihan beserta
 *     pesertanya, dan kesiapan fisik (MCU dan fit test).
 *   - Tanggal kalibrasi dan zona untuk sarana, supaya gas detector dan
 *     peralatan rescue lain dapat dihitung tidak siap bila kalibrasinya
 *     lewat.
 *
 * Masa berlaku sertifikat dan kompetensi wajib per regu diisi
 * perusahaan; aplikasi tidak memberi angka bawaan yang dapat terbaca
 * sebagai ketentuan peraturan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('darurat_mitra', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nama', 160);
            $t->string('singkatan', 20)->nullable();
            $t->string('pic', 150)->nullable();
            $t->string('jabatan_pic', 120)->nullable();
            $t->string('telepon', 30)->nullable();
            $t->unsignedSmallInteger('jumlah_personel')->nullable();
            $t->text('sumber_daya')->nullable();            // ambulans, fire truck, alat berat yang dapat dikerahkan
            $t->string('nomor_perjanjian', 80)->nullable(); // perjanjian bantuan (mutual aid)
            $t->date('berlaku_sampai')->nullable();
            $t->boolean('aktif')->default(true);
            $t->unsignedSmallInteger('urutan')->default(0);
            $t->timestamps();
            $t->index(['company_id', 'aktif']);
        });

        Schema::create('darurat_posisi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('induk_id')->nullable()->constrained('darurat_posisi')->nullOnDelete();
            $t->foreignId('mitra_id')->nullable()->constrained('darurat_mitra')->nullOnDelete();
            $t->foreignId('pekerja_id')->nullable()->constrained('mnr_pekerja')->nullOnDelete();
            $t->string('lapis', 20);                        // komando | koordinasi | pelaksana | fungsi | pendukung
            $t->string('jabatan', 160);
            $t->string('singkatan', 20)->nullable();        // ERMC, ERC, ECC
            $t->string('fungsi', 20)->nullable();           // kunci peran regu yang dipimpinnya
            $t->string('nama', 150)->nullable();
            $t->string('telepon', 30)->nullable();
            $t->json('tugas')->nullable();                  // daftar kalimat tugas dan tanggung jawab
            $t->unsignedSmallInteger('urutan')->default(0);
            $t->timestamps();
            $t->index(['company_id', 'induk_id']);
        });

        Schema::create('darurat_zona', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kode', 20);
            $t->string('nama', 120);
            $t->decimal('km_awal', 6, 1);
            $t->decimal('km_akhir', 6, 1);
            $t->string('pos_far', 160)->nullable();         // pos First Aid & Rescue yang menjaga zona ini
            $t->string('cakupan', 300)->nullable();
            $t->string('ambulans', 300)->nullable();
            $t->string('pic', 300)->nullable();
            $t->string('telepon', 60)->nullable();
            $t->string('warna', 12)->default('emerald');
            $t->unsignedSmallInteger('urutan')->default(0);
            $t->timestamps();
            $t->unique(['company_id', 'kode']);
        });

        Schema::table('darurat_kontak', function (Blueprint $t) {
            $t->string('rujukan', 10)->nullable()->after('waktu_tempuh_menit'); // ringan | berat | semua (hanya untuk faskes)
        });

        Schema::create('darurat_jarak', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('zona_id')->constrained('darurat_zona')->cascadeOnDelete();
            $t->foreignId('kontak_id')->constrained('darurat_kontak')->cascadeOnDelete();
            $t->decimal('jarak_km', 6, 1);
            $t->timestamps();
            $t->unique(['company_id', 'zona_id', 'kontak_id']);
        });

        Schema::table('darurat_sarana', function (Blueprint $t) {
            $t->date('kalibrasi_sampai')->nullable()->after('kedaluwarsa');
            $t->foreignId('zona_id')->nullable()->after('lokasi')->constrained('darurat_zona')->nullOnDelete();
        });

        Schema::table('darurat_tim', function (Blueprint $t) {
            $t->json('kompetensi_wajib')->nullable()->after('tugas');
        });

        Schema::table('darurat_anggota', function (Blueprint $t) {
            $t->foreignId('mitra_id')->nullable()->after('pekerja_id')->constrained('darurat_mitra')->nullOnDelete();
            $t->string('golongan_darah', 4)->nullable()->after('telepon');
            $t->date('mcu_tanggal')->nullable();
            $t->string('mcu_hasil', 20)->nullable();        // fit | fit_catatan | unfit_sementara | unfit
            $t->date('mcu_berlaku_sampai')->nullable();
            $t->date('fit_test_tanggal')->nullable();       // uji kecocokan masker / alat bantu napas
            $t->string('fit_test_hasil', 10)->nullable();   // lulus | gagal
            $t->date('fit_test_berlaku_sampai')->nullable();
        });

        Schema::create('darurat_roster', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('anggota_id')->nullable()->constrained('darurat_anggota')->nullOnDelete();
            $t->foreignId('mitra_id')->nullable()->constrained('darurat_mitra')->nullOnDelete();
            $t->foreignId('zona_id')->nullable()->constrained('darurat_zona')->nullOnDelete();
            $t->string('nama', 150);
            $t->string('posisi', 20);                       // leader | anggota | paramedis | pengemudi | operator
            $t->string('telepon', 30)->nullable();
            $t->date('mulai');
            $t->date('selesai');
            $t->string('shift', 10);                        // siang | malam | off
            $t->string('catatan', 300)->nullable();
            $t->timestamps();
            $t->index(['company_id', 'mulai']);
        });

        Schema::create('darurat_pelatihan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kode', 40);
            $t->string('judul', 200);
            $t->string('kompetensi', 30)->nullable();       // kunci kompetensi yang diberikan bila lulus
            $t->date('tanggal');
            $t->decimal('jam', 5, 1)->nullable();
            $t->string('penyelenggara', 160)->nullable();
            $t->string('lokasi', 160)->nullable();
            $t->unsignedSmallInteger('masa_berlaku_bulan')->nullable();
            $t->text('catatan')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'kode']);
            $t->index(['company_id', 'tanggal']);
        });

        Schema::create('darurat_kompetensi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('anggota_id')->constrained('darurat_anggota')->cascadeOnDelete();
            $t->foreignId('pelatihan_id')->nullable()->constrained('darurat_pelatihan')->nullOnDelete();
            $t->string('kompetensi', 30);
            $t->string('nama_lain', 160)->nullable();       // bila kompetensi = lainnya
            $t->string('nomor', 80)->nullable();
            $t->string('lembaga', 160)->nullable();
            $t->date('terbit')->nullable();
            $t->date('berlaku_sampai')->nullable();         // kosong = tidak berbatas waktu
            $t->timestamps();
            $t->index(['company_id', 'anggota_id']);
        });

        Schema::create('darurat_pelatihan_peserta', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pelatihan_id')->constrained('darurat_pelatihan')->cascadeOnDelete();
            $t->foreignId('anggota_id')->constrained('darurat_anggota')->cascadeOnDelete();
            $t->boolean('hadir')->default(true);
            $t->boolean('lulus')->nullable();               // kosong = belum dinilai
            $t->unsignedTinyInteger('nilai')->nullable();
            $t->foreignId('kompetensi_id')->nullable()->constrained('darurat_kompetensi')->nullOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'pelatihan_id', 'anggota_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('darurat_pelatihan_peserta');
        Schema::dropIfExists('darurat_kompetensi');
        Schema::dropIfExists('darurat_pelatihan');
        Schema::dropIfExists('darurat_roster');

        Schema::table('darurat_anggota', function (Blueprint $t) {
            $t->dropConstrainedForeignId('mitra_id');
            $t->dropColumn(['golongan_darah', 'mcu_tanggal', 'mcu_hasil', 'mcu_berlaku_sampai', 'fit_test_tanggal', 'fit_test_hasil', 'fit_test_berlaku_sampai']);
        });
        Schema::table('darurat_tim', function (Blueprint $t) {
            $t->dropColumn('kompetensi_wajib');
        });
        Schema::table('darurat_sarana', function (Blueprint $t) {
            $t->dropConstrainedForeignId('zona_id');
            $t->dropColumn('kalibrasi_sampai');
        });

        Schema::dropIfExists('darurat_jarak');
        Schema::table('darurat_kontak', function (Blueprint $t) {
            $t->dropColumn('rujukan');
        });
        Schema::dropIfExists('darurat_zona');
        Schema::dropIfExists('darurat_posisi');
        Schema::dropIfExists('darurat_mitra');
    }
};
