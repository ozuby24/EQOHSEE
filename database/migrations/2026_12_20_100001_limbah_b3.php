<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Limbah B3 (Update 82): penyimpanan sementara limbah B3 oleh penghasil
 * menurut PP 22/2021 dan Permen LHK 6/2021, dari pencatatan di TPS sampai
 * penyerahan berizin dan neraca per semester.
 *
 *   limbah_jenis          daftar limbah B3 yang dihasilkan perusahaan:
 *                         kode limbah, kategori 1/2, sumber, karakteristik,
 *                         satuan catat dan faktor ke kilogram, perkiraan
 *                         laju harian dari rincian teknis, dan masa simpan
 *                         bila persetujuannya menetapkan lain
 *   limbah_tps            tempat penyimpanan sementara (TPS) beserta
 *                         persetujuan/rincian teknisnya dan kapasitasnya
 *   limbah_pihaks         pengangkut, pengumpul, pemanfaat, pengolah, dan
 *                         penimbun berizin beserta masa berlaku izinnya
 *   limbah_masuks         logbook masuk TPS: satu baris satu kelompok
 *                         limbah sejenis yang dihasilkan pada tanggal yang
 *                         sama; batas simpannya dihitung saat dicatat
 *                         (Permen LHK 6/2021 Pasal 79) dan disimpan
 *   limbah_keluars        logbook keluar: penyerahan kepada pengangkut dan
 *                         penerima berizin, dengan nomor manifes elektronik
 *   limbah_alokasis       kelompok masuk mana yang dikeluarkan oleh sebuah
 *                         penyerahan (yang tertua lebih dulu)
 *   limbah_inspeksis      inspeksi TPS berkala, per butir
 *   limbah_laporans       laporan neraca per semester yang sudah
 *                         disampaikan (Pasal 80 ayat (8)), dengan nomor
 *                         tanda terima elektroniknya dan salinan neracanya
 *
 * `tanggal_*` adalah tanggal setempat tanpa jam; `waktu` inspeksi adalah
 * jam isian formulir (cast JamSetempat).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('limbah_jenis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kode', 20);
            $t->string('nama', 150);
            $t->unsignedTinyInteger('kategori')->default(2);
            $t->string('sumber', 20)->default('tidak_spesifik');
            $t->json('karakteristik')->nullable();
            $t->string('wujud', 10)->default('padat');
            $t->string('satuan', 10)->default('kg');
            $t->decimal('kg_per_satuan', 10, 3)->default(1);
            $t->decimal('laju_kg_hari', 10, 2)->nullable();
            $t->unsignedSmallInteger('masa_simpan_hari')->nullable();
            $t->boolean('aktif')->default(true);
            $t->text('keterangan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'aktif']);
        });

        Schema::create('limbah_tps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kode', 30);
            $t->string('nama', 150);
            $t->string('fasilitas', 20)->default('bangunan');
            $t->string('lokasi', 150)->nullable();
            $t->string('koordinat', 60)->nullable();
            $t->string('nomor_persetujuan', 120)->nullable();
            $t->date('tanggal_persetujuan')->nullable();
            $t->decimal('kapasitas_kg', 12, 2)->nullable();
            $t->boolean('aktif')->default(true);
            $t->text('keterangan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'aktif']);
        });

        Schema::create('limbah_pihaks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nama', 150);
            $t->string('peran', 15);
            $t->string('nomor_izin', 120)->nullable();
            $t->date('izin_berlaku_sampai')->nullable();
            $t->string('alamat', 200)->nullable();
            $t->string('kontak', 100)->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();

            $t->index(['company_id', 'peran']);
        });

        Schema::create('limbah_masuks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('tps_id')->constrained('limbah_tps')->cascadeOnDelete();
            $t->foreignId('jenis_id')->constrained('limbah_jenis')->cascadeOnDelete();
            $t->string('nomor', 40);
            $t->date('tanggal_dihasilkan');
            $t->date('tanggal_masuk');
            $t->string('sumber_kegiatan', 150)->nullable();
            $t->decimal('jumlah', 12, 2);
            $t->string('kemasan', 15)->default('drum');
            $t->unsignedSmallInteger('jumlah_kemasan')->nullable();
            $t->boolean('berlabel')->default(false);
            $t->unsignedSmallInteger('masa_simpan_hari');
            $t->string('dasar_masa', 120);
            $t->date('batas_simpan');
            $t->string('catatan', 300)->nullable();
            $t->timestamps();

            $t->index(['company_id', 'tanggal_dihasilkan']);
            $t->index(['company_id', 'jenis_id']);
        });

        Schema::create('limbah_keluars', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('tps_id')->constrained('limbah_tps')->cascadeOnDelete();
            $t->foreignId('jenis_id')->constrained('limbah_jenis')->cascadeOnDelete();
            $t->foreignId('pengangkut_id')->nullable()->constrained('limbah_pihaks')->nullOnDelete();
            $t->foreignId('penerima_id')->nullable()->constrained('limbah_pihaks')->nullOnDelete();
            $t->string('nomor', 40);
            $t->date('tanggal');
            $t->decimal('jumlah', 12, 2);
            $t->string('tujuan', 15);
            $t->string('nomor_manifes', 60)->nullable();
            $t->string('kendaraan', 40)->nullable();
            $t->string('catatan', 300)->nullable();
            $t->timestamps();

            $t->index(['company_id', 'tanggal']);
            $t->index(['company_id', 'jenis_id']);
        });

        Schema::create('limbah_alokasis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('keluar_id')->constrained('limbah_keluars')->cascadeOnDelete();
            $t->foreignId('masuk_id')->constrained('limbah_masuks')->cascadeOnDelete();
            $t->decimal('jumlah', 12, 2);

            $t->index('masuk_id');
        });

        Schema::create('limbah_inspeksis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('tps_id')->constrained('limbah_tps')->cascadeOnDelete();
            $t->dateTime('waktu');
            $t->string('pemeriksa', 120);
            $t->json('hasil');
            $t->decimal('skor', 5, 1)->nullable();
            $t->text('temuan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'waktu']);
        });

        Schema::create('limbah_laporans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('tahun');
            $t->unsignedTinyInteger('semester');
            $t->date('tanggal_lapor');
            $t->string('nomor_tanda_terima', 80)->nullable();
            $t->json('neraca')->nullable();
            $t->string('catatan', 300)->nullable();
            $t->timestamps();

            $t->unique(['company_id', 'tahun', 'semester']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('limbah_laporans');
        Schema::dropIfExists('limbah_inspeksis');
        Schema::dropIfExists('limbah_alokasis');
        Schema::dropIfExists('limbah_keluars');
        Schema::dropIfExists('limbah_masuks');
        Schema::dropIfExists('limbah_pihaks');
        Schema::dropIfExists('limbah_tps');
        Schema::dropIfExists('limbah_jenis');
    }
};
