<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Undangan tim membawa peran dan perusahaan tujuan (PASANG Update 31).
 *
 * Pemilik workspace IUP mengundang auditornya sendiri ke perusahaan IUP,
 * dan perwakilan kontraktor (auditi) langsung ke IUJP terhubung — tanpa
 * admin platform menetapkan peran sesudahnya. Kosong = perusahaan
 * workspace, tanpa peran audit (perilaku Update 30).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anggota_undangan', function (Blueprint $t) {
            $t->string('peran', 20)->nullable()->after('email');
            $t->foreignId('tujuan_company_id')->nullable()->after('peran')->constrained('companies')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('anggota_undangan', function (Blueprint $t) {
            $t->dropConstrainedForeignId('tujuan_company_id');
            $t->dropColumn('peran');
        });
    }
};
