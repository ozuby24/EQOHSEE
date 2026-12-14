<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Izin Kerja tahap A (Update 67): isolasi energi (LOTO), pekerja di
 * bawah izin, dan penerbit berwenang.
 *
 * Tiga hal yang membuat izin kerja di tambang benar-benar mengikat,
 * bukan sekadar lembar bertanda tangan:
 *
 * - Isolasi energi dicatat per titik, dengan pemasang dan pemverifikasi
 *   yang berbeda orang. Izin yang menuntut isolasi tidak dapat terbit
 *   sebelum semua titiknya terverifikasi nol energi, dan tidak dapat
 *   ditutup selama masih ada gembok terpasang.
 *
 * - Pekerja masuk dan keluar dari izin (sign on / sign off). Izin tidak
 *   dapat ditutup selama masih ada orang tercatat di dalamnya.
 *
 * - Penerbit berwenang per jenis izin, dengan masa berlaku. Begitu satu
 *   penerbit didaftarkan, hanya yang terdaftar yang dapat menerbitkan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('izin_kerjas', function (Blueprint $t) {
            // Jenis listrik selalu menuntut isolasi; jenis lain dapat
            // ditandai bila pekerjaannya menyentuh sumber energi.
            $t->boolean('perlu_isolasi')->default(false)->after('batas_uji_menit');
            // Ruang terbatas: petugas jaga lubang masuk dan rencana
            // penyelamatan wajib terisi sebelum izin terbit.
            $t->string('penjaga_siaga')->nullable()->after('perlu_isolasi');
            $t->text('rencana_penyelamatan')->nullable()->after('penjaga_siaga');
        });

        Schema::create('izin_isolasis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('izin_kerja_id')->constrained()->cascadeOnDelete();

            $t->unsignedSmallInteger('urutan')->default(0);
            $t->string('peralatan');            // peralatan atau nomor tag
            $t->string('titik');                // titik isolasi: pemutus, katup, dsb.
            $t->string('jenis_energi');
            $t->string('metode');
            $t->string('nomor_gembok')->nullable();
            $t->string('nomor_tag')->nullable();

            $t->string('dipasang_oleh')->nullable();
            $t->dateTime('dipasang_pada')->nullable();
            // Uji coba nol energi oleh orang lain dari pemasangnya.
            $t->string('diverifikasi_oleh')->nullable();
            $t->dateTime('diverifikasi_pada')->nullable();
            $t->string('dilepas_oleh')->nullable();
            $t->dateTime('dilepas_pada')->nullable();

            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'izin_kerja_id']);
            $t->index(['company_id', 'dilepas_pada']);
        });

        Schema::create('izin_pekerjas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('izin_kerja_id')->constrained()->cascadeOnDelete();

            $t->string('nama');
            $t->string('nomor_induk')->nullable();
            $t->string('perusahaan')->nullable();
            $t->string('peran');
            $t->string('gembok_pribadi')->nullable();
            $t->dateTime('masuk_pada');
            $t->dateTime('keluar_pada')->nullable();
            $t->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['company_id', 'izin_kerja_id']);
            $t->index(['company_id', 'keluar_pada']);
        });

        Schema::create('izin_penerbits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Daftar jenis izin yang boleh diterbitkannya; kosong berarti semua.
            $t->json('jenis')->nullable();
            $t->string('dasar')->nullable();    // nomor SK, sertifikat, atau pelatihan
            $t->date('berlaku_sampai')->nullable();
            $t->boolean('aktif')->default(true);
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->unique(['company_id', 'user_id']);
            $t->index(['company_id', 'aktif']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('izin_penerbits');
        Schema::dropIfExists('izin_pekerjas');
        Schema::dropIfExists('izin_isolasis');

        Schema::table('izin_kerjas', function (Blueprint $t) {
            $t->dropColumn(['perlu_isolasi', 'penjaga_siaga', 'rencana_penyelamatan']);
        });
    }
};
