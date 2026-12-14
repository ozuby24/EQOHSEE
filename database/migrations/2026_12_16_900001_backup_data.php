<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Modul Backup Data (Update 73).
 *
 *   - backup_jalan    satu baris per jalan backup (manual, terjadwal,
 *                     deploy, verifikasi): status, tahap, ukuran, SHA-256.
 *   - backup_tujuan   tempat salinan dikirim: lokal VPS, Google Drive,
 *                     S3/R2. Kredensial disimpan terenkripsi APP_KEY.
 *   - backup_salinan  satu baris per arsip per tujuan, supaya retensi dan
 *                     dashboard tahu salinan mana yang ada di mana.
 *   - backup_jadwal   jadwal berbentuk ekspresi cron, diubah dari layar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_tujuan', function (Blueprint $t) {
            $t->id();
            $t->string('jenis', 20);            // lokal | gdrive | s3
            $t->string('nama', 100);
            $t->boolean('aktif')->default(true);
            $t->text('kredensial')->nullable(); // terenkripsi (cast encrypted:array)
            $t->string('folder', 255)->nullable();
            $t->json('retensi')->nullable();
            $t->string('status_koneksi', 30)->default('belum');
            $t->text('pesan_koneksi')->nullable();
            $t->timestamp('diuji_pada')->nullable();
            $t->string('akun_label', 255)->nullable();
            $t->timestamps();
        });

        Schema::create('backup_jalan', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 40)->unique();
            $t->string('profil', 10);           // penuh | db | berkas
            $t->string('pemicu', 15);           // jadwal | manual | deploy | konsol
            $t->foreignId('dimulai_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 15)->default('antri');
            $t->string('tahap', 120)->nullable();
            $t->unsignedTinyInteger('persen')->default(0);
            $t->timestamp('mulai_pada')->nullable();
            $t->timestamp('selesai_pada')->nullable();
            $t->unsignedInteger('durasi_detik')->nullable();
            $t->unsignedBigInteger('ukuran_byte')->nullable();
            $t->unsignedBigInteger('ukuran_sumber_byte')->nullable();
            $t->unsignedBigInteger('ukuran_db_byte')->nullable();
            $t->unsignedInteger('jumlah_berkas')->nullable();
            $t->char('sha256', 64)->nullable();
            $t->string('nama_arsip', 200)->nullable();
            $t->string('jalur_lokal', 500)->nullable();
            $t->boolean('terenkripsi')->default(false);
            $t->boolean('simpan_permanen')->default(false);
            $t->string('commit_aplikasi', 40)->nullable();
            $t->text('galat')->nullable();
            $t->json('log')->nullable();
            $t->json('manifest_ringkas')->nullable();
            $t->timestamps();

            $t->index(['status', 'created_at']);
            $t->index(['profil', 'status']);
        });

        Schema::create('backup_salinan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('jalan_id')->constrained('backup_jalan')->cascadeOnDelete();
            $t->foreignId('tujuan_id')->constrained('backup_tujuan')->cascadeOnDelete();
            $t->string('status', 15)->default('menunggu'); // menunggu|mengunggah|sukses|gagal|dihapus
            $t->string('id_jarak_jauh', 500)->nullable();
            $t->unsignedBigInteger('ukuran_byte')->nullable();
            $t->boolean('checksum_cocok')->nullable();
            $t->timestamp('mulai_pada')->nullable();
            $t->timestamp('selesai_pada')->nullable();
            $t->timestamp('dihapus_pada')->nullable();
            $t->string('alasan_hapus', 40)->nullable();
            $t->text('galat')->nullable();
            $t->timestamps();

            $t->index(['tujuan_id', 'status']);
        });

        Schema::create('backup_jadwal', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 100);
            $t->string('profil', 10);
            $t->string('ekspresi_cron', 100);
            $t->boolean('aktif')->default(true);
            $t->timestamp('terakhir_pada')->nullable();
            $t->timestamps();
        });

        /* Bawaan (keputusan K5 dan K6 di FSD). Jadwal tidak berjalan sebelum
           sandi arsip diatur: backup tanpa sandi tidak pernah dibuat. */
        $kini = now();
        DB::table('backup_tujuan')->insert([
            'jenis' => 'lokal', 'nama' => 'Lokal VPS', 'aktif' => true,
            'retensi' => json_encode(['harian' => 3, 'mingguan' => 0, 'bulanan' => 0]),
            'status_koneksi' => 'ok', 'created_at' => $kini, 'updated_at' => $kini,
        ]);
        DB::table('backup_jadwal')->insert([
            ['nama' => 'Backup penuh harian', 'profil' => 'penuh', 'ekspresi_cron' => '30 1 * * *', 'aktif' => true, 'created_at' => $kini, 'updated_at' => $kini],
            ['nama' => 'Basis data tiap 6 jam', 'profil' => 'db', 'ekspresi_cron' => '0 */6 * * *', 'aktif' => true, 'created_at' => $kini, 'updated_at' => $kini],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_salinan');
        Schema::dropIfExists('backup_jadwal');
        Schema::dropIfExists('backup_jalan');
        Schema::dropIfExists('backup_tujuan');
    }
};
