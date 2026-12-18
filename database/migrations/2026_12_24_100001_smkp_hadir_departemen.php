<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Update 92: kolom departemen peserta rapat pembukaan dan penutupan audit
 * SMKP (port DBEST #34), dicetak di Daftar Hadir. Boleh kosong; data lama
 * tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('smkp_attendees', 'departemen')) return;
        Schema::table('smkp_attendees', function (Blueprint $t) {
            $t->string('departemen', 150)->nullable()->after('jabatan');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('smkp_attendees', 'departemen')) return;
        Schema::table('smkp_attendees', function (Blueprint $t) {
            $t->dropColumn('departemen');
        });
    }
};
