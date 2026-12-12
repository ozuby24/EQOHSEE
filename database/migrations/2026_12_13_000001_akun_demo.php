<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Akun demo lewat tautan pendaftaran sekali pakai (PASANG Update 52).
 *
 *  - demo_tautan: tautan yang dibuat admin. Yang disimpan hanya sidik
 *    SHA-256 tokennya — tabel yang bocor tidak memberi tautan yang dapat
 *    dipakai. Berlaku 24 jam, sekali pakai, dapat dicabut.
 *  - demo_akun: satu baris per pendaftar — data prospeknya (perusahaan,
 *    bidang usaha, PIC, kontak, modul yang diminati, kebutuhan) beserta
 *    akun dan perusahaan sandbox-nya. Baris ini TETAP ADA sesudah
 *    sandbox-nya dibersihkan, supaya prospeknya masih dapat dihubungi.
 *  - users.demo_berakhir_at: kapan akun demo berhenti dapat masuk.
 *    Dibaca di pintu masuk, di setiap permintaan (PastikanAktif), dan
 *    oleh mesin hak (Hak) — satu kolom, tanpa join.
 *  - companies.sandbox_demo: perusahaan sandbox milik satu akun demo.
 *    Sengaja BUKAN kolom `demo`: perusahaan `demo` adalah data contoh
 *    bersama seluruh akun Bronze, dan sandbox tidak boleh terlihat oleh
 *    prospek lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_tautan', function (Blueprint $t) {
            $t->id();
            $t->string('token_hash', 64)->unique();
            $t->string('catatan', 150)->nullable();
            $t->unsignedSmallInteger('lama_hari')->default(3);
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('kedaluwarsa_pada');
            $t->timestamp('dipakai_pada')->nullable();
            $t->timestamp('dicabut_pada')->nullable();
            $t->timestamps();
        });

        Schema::create('demo_akun', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tautan_id')->nullable()->constrained('demo_tautan')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();

            // Data prospek — diisi pendaftar sendiri.
            $t->string('nama_perusahaan', 150);
            $t->string('bidang_usaha', 100);
            $t->string('nama_pic', 150);
            $t->string('jabatan', 100);
            $t->string('email', 150);
            $t->string('kontak', 30);
            $t->json('modul_diminati')->nullable();
            $t->text('kebutuhan')->nullable();

            $t->timestamp('berakhir_pada');
            $t->timestamp('dinonaktifkan_pada')->nullable();
            $t->timestamp('dibersihkan_pada')->nullable();
            $t->string('status_contoh', 20)->nullable(); // dimuat | gagal | mati
            $t->timestamps();
            $t->index('berakhir_pada');
            // Batas perusahaan (MilikPerusahaan) memindai menurut company_id.
            $t->index('company_id');
        });

        Schema::table('users', function (Blueprint $t) {
            $t->timestamp('demo_berakhir_at')->nullable();
        });

        Schema::table('companies', function (Blueprint $t) {
            $t->boolean('sandbox_demo')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->dropColumn('sandbox_demo');
        });
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('demo_berakhir_at');
        });
        Schema::dropIfExists('demo_akun');
        Schema::dropIfExists('demo_tautan');
    }
};
