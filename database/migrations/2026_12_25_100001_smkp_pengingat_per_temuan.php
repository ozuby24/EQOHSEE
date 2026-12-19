<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email pengingat per temuan SMKP (port DBEST 2026_12_07_110000_smkp_penerima_pengingat_temuan).
 *
 *  - penerima_pengingat : JSON [{email, nama, users_id}] — akun auditi atau email yang
 *                         dipilih auditor pada formulir temuan / baris PIC. Kosong =
 *                         penerima mengikuti aturan (akun auditi perusahaan).
 *  - pengingat_aktif    : false = temuan ini tidak dikirimi email pengingat, baik
 *                         terjadwal maupun lewat "Kirim pengingat" per PIC. Bawaan true.
 *
 * Hanya menambah kolom; isi temuan yang ada tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('smkp_findings', function (Blueprint $t) {
            if (!Schema::hasColumn('smkp_findings', 'penerima_pengingat')) $t->text('penerima_pengingat')->nullable();
            if (!Schema::hasColumn('smkp_findings', 'pengingat_aktif'))    $t->boolean('pengingat_aktif')->default(true);
        });
    }

    public function down(): void
    {
        foreach (['pengingat_aktif', 'penerima_pengingat'] as $k) {
            if (Schema::hasColumn('smkp_findings', $k)) Schema::table('smkp_findings', fn (Blueprint $t) => $t->dropColumn($k));
        }
    }
};
