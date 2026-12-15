<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CSMS kontraktor tahap B (Update 80): pemantauan selama pekerjaan dan
 * evaluasi sesudahnya.
 *
 *   pjp_kontrak_inspeksis  inspeksi lapangan pemberi kerja atas pekerjaan
 *                          kontraktor: jawaban per butir, skor, temuan,
 *                          koreksi di tempat, dan apakah pekerjaan
 *                          dihentikan karenanya
 *   pjp_kontrak_kinerjas   laporan kinerja K3 bulanan per kontrak: jam
 *                          kerja, kecelakaan, hari hilang, dan indikator
 *                          pendahulu (inspeksi, observasi, toolbox,
 *                          pelatihan); satu baris per kontrak per bulan
 *   pjp_kontrak_evaluasis  evaluasi akhir kontrak: nilai lima aspek,
 *                          rekomendasi, dan catatannya; satu per kontrak
 *
 * Butir inspeksi, bobot aspek, dan ambangnya ada di App\Support\CsmsPantau.
 * Total evaluasi dihitung dari kelima nilainya, tidak disimpan, supaya
 * tidak dapat berselisih dengan angka penyusunnya (sama seperti
 * PjpEvaluasi).
 *
 * `waktu` inspeksi adalah jam isian formulir (cast JamSetempat);
 * `dilaporkan_pada` adalah saat yang dicatat sistem (UTC, cast SaatUtc).
 *
 * pjp_kontraks.mulai_kerja_pada  saat pekerjaan PERTAMA KALI diizinkan
 *                          mulai. izin_mulai_pada berganti setiap kali
 *                          pekerjaan yang dihentikan dilanjutkan; kolom
 *                          ini tidak, sehingga bulan masa kerja yang wajib
 *                          dilaporkan tetap dihitung dari awal pekerjaan.
 *                          Diisi dari izin_mulai_pada untuk kontrak yang
 *                          sudah berjalan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pjp_kontraks', function (Blueprint $t) {
            $t->dateTime('mulai_kerja_pada')->nullable();
        });
        DB::table('pjp_kontraks')->whereNotNull('izin_mulai_pada')
            ->update(['mulai_kerja_pada' => DB::raw('izin_mulai_pada')]);

        Schema::create('pjp_kontrak_inspeksis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pjp_kontrak_id')->constrained('pjp_kontraks')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->dateTime('waktu');
            $t->string('pemeriksa', 120);
            $t->string('lokasi', 150)->nullable();
            $t->unsignedSmallInteger('jumlah_pekerja')->nullable();
            $t->json('jawaban');
            // Persen butir yang baik dari butir yang berlaku; null bila tidak ada yang berlaku.
            $t->unsignedTinyInteger('skor')->nullable();
            $t->unsignedTinyInteger('jumlah_temuan')->default(0);
            $t->boolean('kritis')->default(false);
            $t->text('temuan')->nullable();
            $t->text('koreksi')->nullable();
            $t->boolean('hentikan')->default(false);
            $t->timestamps();

            $t->index(['company_id', 'pjp_kontrak_id']);
            $t->index(['company_id', 'waktu']);
        });

        Schema::create('pjp_kontrak_kinerjas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pjp_kontrak_id')->constrained('pjp_kontraks')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Hari pertama bulan yang dilaporkan.
            $t->date('periode');
            $t->unsignedSmallInteger('jumlah_pekerja')->default(0);
            $t->decimal('jam_kerja', 12, 2)->default(0);
            $t->unsignedSmallInteger('kecelakaan_ringan')->default(0);
            $t->unsignedSmallInteger('kecelakaan_berat')->default(0);
            $t->unsignedSmallInteger('kecelakaan_mati')->default(0);
            // Hari hilang aktual ditambah pembebanan cacat; kematian ditambahkan otomatis.
            $t->unsignedInteger('hari_hilang')->default(0);
            $t->unsignedSmallInteger('p3k')->default(0);
            $t->unsignedSmallInteger('nyaris')->default(0);
            $t->unsignedSmallInteger('kerusakan')->default(0);
            $t->unsignedSmallInteger('inspeksi_rencana')->default(0);
            $t->unsignedSmallInteger('inspeksi_realisasi')->default(0);
            $t->unsignedSmallInteger('observasi')->default(0);
            $t->unsignedSmallInteger('toolbox')->default(0);
            $t->decimal('pelatihan_jam', 8, 1)->default(0);
            $t->text('catatan')->nullable();
            $t->dateTime('dilaporkan_pada')->nullable();
            $t->timestamps();

            $t->unique(['pjp_kontrak_id', 'periode']);
            $t->index(['company_id', 'periode']);
        });

        Schema::create('pjp_kontrak_evaluasis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pjp_kontrak_id')->unique()->constrained('pjp_kontraks')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->date('tanggal');
            $t->string('evaluator', 120);
            $t->unsignedTinyInteger('skor_kecelakaan');
            $t->unsignedTinyInteger('skor_inspeksi');
            $t->unsignedTinyInteger('skor_temuan');
            $t->unsignedTinyInteger('skor_pelaporan');
            $t->unsignedTinyInteger('skor_kepatuhan');
            $t->string('rekomendasi', 15);
            $t->text('kekuatan')->nullable();
            $t->text('perbaikan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'tanggal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pjp_kontrak_evaluasis');
        Schema::dropIfExists('pjp_kontrak_kinerjas');
        Schema::dropIfExists('pjp_kontrak_inspeksis');

        Schema::table('pjp_kontraks', function (Blueprint $t) {
            $t->dropColumn('mulai_kerja_pada');
        });
    }
};
