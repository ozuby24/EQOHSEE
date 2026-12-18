<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Update 98: penerima dan saklar email pengingat per temuan SMKP (port DBEST #54).
 *
 *  - penerima_pengingat: daftar email yang dipilih auditor pada temuan. Kosong
 *    berarti penerima mengikuti aturan pengingat (akun auditi perusahaan).
 *  - pengingat_aktif: false berarti temuan ini tidak dikirimi email pengingat,
 *    baik terjadwal maupun "Kirim pengingat" per penanggung jawab.
 *
 * Hanya menambah kolom; isi temuan yang ada tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('smkp_findings', 'penerima_pengingat')) return;
        Schema::table('smkp_findings', function (Blueprint $t) {
            $t->json('penerima_pengingat')->nullable()->after('penanggung_jawab');
            $t->boolean('pengingat_aktif')->default(true)->after('penerima_pengingat');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('smkp_findings', 'penerima_pengingat')) return;
        Schema::table('smkp_findings', function (Blueprint $t) {
            $t->dropColumn(['penerima_pengingat', 'pengingat_aktif']);
        });
    }
};
