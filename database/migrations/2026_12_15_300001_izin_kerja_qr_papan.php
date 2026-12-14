<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;

/**
 * Izin Kerja tahap C (Update 69): QR di lembar izin dan papan izin aktif.
 *
 * Token acak, bukan nomor izin yang berurutan: alamat cek dan papan
 * dibuka tanpa masuk, dan nomor urut dapat ditebak.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('izin_kerjas', function (Blueprint $t) {
            $t->string('token', 32)->nullable()->unique()->after('nomor');
        });

        DB::table('izin_kerjas')->whereNull('token')->orderBy('id')->select('id')->chunkById(500, function ($baris) {
            foreach ($baris as $b) {
                DB::table('izin_kerjas')->where('id', $b->id)->update(['token' => Str::lower(Str::random(32))]);
            }
        });

        Schema::create('izin_papans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nama');
            $t->string('token', 32)->unique();
            // Saring lokasi: hanya izin yang lokasinya memuat teks ini.
            $t->string('lokasi')->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();

            $t->index(['company_id', 'aktif']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('izin_papans');

        Schema::table('izin_kerjas', function (Blueprint $t) {
            $t->dropUnique(['token']);
            $t->dropColumn('token');
        });
    }
};
