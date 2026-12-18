<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Update 90: Respon Manajemen audit SMKP (port DBEST #24). Kolom menyimpan
 * hanya bagian surat yang diubah dari teks bawaan; bagian kosong mengikuti
 * teks bawaan yang disusun dari data audit (App\Support\SmkpRespon).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('smkp_audits', function (Blueprint $t) {
            $t->json('respon')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('smkp_audits', function (Blueprint $t) {
            $t->dropColumn('respon');
        });
    }
};
