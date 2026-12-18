<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bukti per dokumen Rencana Audit (port DBEST 2026_11_29_110000_smkp_bukti_dokumen
 * dan 2026_11_29_120000_smkp_bukti_tautan_pakai).
 *
 *  - dokumen : kunci dokumen/rekaman yang diminta Metode & Sampel ("Dokumen: SOP …")
 *              tempat berkas diunggah; kosong = berkas lain di butir itu.
 *  - tautan  : bukti berupa tautan Google Drive/Docs (path kosong).
 *  - pakai   : slot lain yang dipenuhi bukti ini ("Pakai juga untuk"), JSON.
 *  - sidik   : SHA-256 isi berkas — berkas yang sama persis tidak tersimpan dua kali.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('smkp_bukti', function (Blueprint $t) {
            if (!Schema::hasColumn('smkp_bukti', 'dokumen')) $t->string('dokumen', 500)->nullable();
            if (!Schema::hasColumn('smkp_bukti', 'tautan'))  $t->string('tautan', 1000)->nullable();
            if (!Schema::hasColumn('smkp_bukti', 'pakai'))   $t->text('pakai')->nullable();
            if (!Schema::hasColumn('smkp_bukti', 'sidik'))   $t->string('sidik', 64)->nullable();
        });
        if (!Schema::hasIndex('smkp_bukti', ['audit_id', 'sidik'])) {
            Schema::table('smkp_bukti', fn (Blueprint $t) => $t->index(['audit_id', 'sidik']));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('smkp_bukti', ['audit_id', 'sidik'])) {
            Schema::table('smkp_bukti', fn (Blueprint $t) => $t->dropIndex(['audit_id', 'sidik']));
        }
        foreach (['sidik', 'pakai', 'tautan', 'dokumen'] as $k) {
            if (Schema::hasColumn('smkp_bukti', $k)) Schema::table('smkp_bukti', fn (Blueprint $t) => $t->dropColumn($k));
        }
    }
};
