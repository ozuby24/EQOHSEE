<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tagihan pembelian bisa didiskon admin dan bisa lahir dari surat penawaran
 * (PASANG Update 47).
 *
 * Kolom uang `subtotal`, `diskon`, `dpp`, `ppn` sudah ada sejak membership
 * dan tetap menyimpan HASIL hitung. Yang baru adalah masukannya: jenis dan
 * besar diskon, keterangannya, serta persen PPN. Disimpan di tagihan, bukan
 * dibaca ulang dari pengaturan, supaya hitungUlang() sepuluh bulan kemudian
 * menghasilkan angka yang sama dengan yang dibaca pembeli hari ini.
 *
 * Persen disimpan sebagai basis poin (1100 = 11%), seperti beli_penawaran:
 * rumusnya dipakai bersama, dan hasilnya harus sama persis di surat dan
 * di tagihan.
 *
 * `penawaran_id` menautkan tagihan ke surat asalnya. nullOnDelete: surat
 * hanya dapat dihapus saat masih draf, dan draf tidak pernah ditagih, jadi
 * tautan ini tidak lepas dalam pemakaian biasa; aturannya tetap dijaga di
 * basis data supaya penghapusan lewat jalur lain tidak membuang tagihan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beli_pesanan', function (Blueprint $t) {
            $t->foreignId('penawaran_id')->nullable()->after('company_id')
                ->constrained('beli_penawaran')->nullOnDelete();

            /* persen · nominal. Kosong = tanpa diskon. */
            $t->string('diskon_jenis', 10)->nullable()->after('diskon');
            $t->unsignedInteger('diskon_bp')->default(0)->after('diskon_jenis');
            $t->bigInteger('diskon_nominal')->default(0)->after('diskon_bp');
            $t->string('diskon_label', 100)->nullable()->after('diskon_nominal');
            $t->unsignedInteger('ppn_bp')->default(0)->after('ppn');
        });
    }

    public function down(): void
    {
        Schema::table('beli_pesanan', function (Blueprint $t) {
            $t->dropConstrainedForeignId('penawaran_id');
            $t->dropColumn(['diskon_jenis', 'diskon_bp', 'diskon_nominal', 'diskon_label', 'ppn_bp']);
        });
    }
};
