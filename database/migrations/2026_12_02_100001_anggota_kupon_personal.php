<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kupon personal satu workspace (PASANG Update 33).
 *
 * Penawaran "lanjutkan dengan diskon" yang terbit otomatis saat uji coba
 * Gold berakhir tanpa pembayaran hanya berlaku untuk workspace itu — kode
 * yang tersebar ke grup pesan tidak dapat dipakai workspace lain. Kosong =
 * kupon umum buatan admin (perilaku Update 30). `asal` membedakan penawaran
 * otomatis dari kupon admin untuk laporan konversi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anggota_kupon', function (Blueprint $t) {
            $t->foreignId('company_id')->nullable()->after('catatan')->constrained('companies')->cascadeOnDelete();
            $t->string('asal', 20)->default('admin')->after('company_id');   // admin · lanjut
            $t->index(['company_id', 'berakhir']);
        });
    }

    public function down(): void
    {
        Schema::table('anggota_kupon', function (Blueprint $t) {
            $t->dropIndex(['company_id', 'berakhir']);
            $t->dropConstrainedForeignId('company_id');
            $t->dropColumn('asal');
        });
    }
};
