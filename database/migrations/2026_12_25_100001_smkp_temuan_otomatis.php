<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Update 94: penanda temuan SMKP yang dibuat otomatis dari nilai Minor/Mayor
 * (port DBEST #37). Isinya sidik isian saat dibuat, atau "disunting" setelah
 * auditor menyimpan temuan itu. Temuan lama tetap kosong (dianggap manual) dan
 * tidak ada temuan yang dibuat oleh migrasi ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('smkp_findings', 'sidik_otomatis')) return;
        Schema::table('smkp_findings', function (Blueprint $t) {
            $t->string('sidik_otomatis', 40)->nullable()->after('nomor_tindak_lanjut');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('smkp_findings', 'sidik_otomatis')) return;
        Schema::table('smkp_findings', function (Blueprint $t) {
            $t->dropColumn('sidik_otomatis');
        });
    }
};
