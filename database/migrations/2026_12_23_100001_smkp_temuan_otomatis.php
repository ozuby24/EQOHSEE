<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Temuan otomatis dari penilaian (port DBEST 2026_11_29_100000_smkp_temuan_otomatis).
 *
 * Hanya menambah kolom `smkp_findings.sidik_otomatis`: sidik isi temuan yang
 * dibuat dari nilai (App\Support\SmkpTemuanOtomatis). Selama sidiknya sama —
 * belum disunting auditor, belum Closed, belum ada tindak lanjut — temuan itu
 * mengikuti nilai butirnya. Temuan lama tetap apa adanya (kolom kosong =
 * temuan manual); audit yang sedang berjalan mendapat temuan otomatisnya
 * begitu elemennya disimpan lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('smkp_findings', 'sidik_otomatis')) {
            Schema::table('smkp_findings', fn (Blueprint $t) => $t->string('sidik_otomatis', 64)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('smkp_findings', 'sidik_otomatis')) {
            Schema::table('smkp_findings', fn (Blueprint $t) => $t->dropColumn('sidik_otomatis'));
        }
    }
};
