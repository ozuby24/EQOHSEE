<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perisai (Update 88): karantina akun dan analisa asal akun.
 *
 * users.karantina_* — akun yang dikarantina superadmin tidak dapat masuk
 * dan tidak dapat diaktifkan lagi dari Kelola Pengguna. karantina_sebelum
 * menyimpan peran dan status sebelum karantina supaya pelepasan
 * mengembalikan keadaan semula, bukan menebak.
 *
 * perisai_lokasi_ip — tembolok lokasi alamat IP (negara, kota, jaringan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            if (! Schema::hasColumn('users', 'karantina_at'))      $t->timestamp('karantina_at')->nullable()->index();
            if (! Schema::hasColumn('users', 'karantina_alasan'))  $t->string('karantina_alasan', 500)->nullable();
            if (! Schema::hasColumn('users', 'karantina_oleh'))    $t->string('karantina_oleh', 191)->nullable();
            if (! Schema::hasColumn('users', 'karantina_sebelum')) $t->text('karantina_sebelum')->nullable();
        });

        if (! Schema::hasTable('perisai_lokasi_ip')) {
            Schema::create('perisai_lokasi_ip', function (Blueprint $t) {
                $t->id();
                $t->string('ip', 45)->unique();
                $t->string('negara', 2)->nullable();
                $t->string('wilayah', 120)->nullable();
                $t->string('kota', 120)->nullable();
                $t->string('jaringan', 191)->nullable();
                $t->string('nama_host', 191)->nullable();
                $t->decimal('lintang', 9, 5)->nullable();
                $t->decimal('bujur', 9, 5)->nullable();
                $t->boolean('pusat_data')->default(false);
                $t->string('sumber', 40)->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('perisai_lokasi_ip');

        // Indeks dibuang lebih dulu: SQLite menolak membuang kolom berindeks.
        if (Schema::hasColumn('users', 'karantina_at')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropIndex(['karantina_at']));
        }

        Schema::table('users', function (Blueprint $t) {
            foreach (['karantina_at', 'karantina_alasan', 'karantina_oleh', 'karantina_sebelum'] as $k) {
                if (Schema::hasColumn('users', $k)) $t->dropColumn($k);
            }
        });
    }
};
