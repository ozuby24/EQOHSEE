<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kupon promo di checkout EQOHSEE Cloud (PASANG Update 30).
 *
 * Potongan sekali pada tagihan langganan baru / upgrade — tidak pernah pada
 * perpanjangan, supaya harga yang dijanjikan kupon tidak diam-diam menjadi
 * harga langganan selamanya. Pemakaian dicatat per tagihan (unik), dan yang
 * dihitung terhadap batas hanya tagihan yang masih hidup atau sudah lunas:
 * tagihan yang dibatalkan atau kedaluwarsa mengembalikan kuotanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anggota_kupon', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 30)->unique();
            $t->string('jenis', 10)->default('persen');        // persen · nominal
            $t->unsignedInteger('nilai');                       // 1–100 (persen) atau rupiah
            $t->unsignedBigInteger('maks_potongan')->nullable(); // batas rupiah untuk kupon persen
            $t->json('paket')->nullable();                      // null = semua paket berbayar
            $t->string('siklus', 10)->nullable();               // null = bulanan & tahunan
            $t->unsignedInteger('maks_pakai')->nullable();      // null = tanpa batas
            $t->unsignedSmallInteger('maks_per_workspace')->default(1);
            $t->date('mulai')->nullable();
            $t->date('berakhir')->nullable();
            $t->boolean('aktif')->default(true);
            $t->string('catatan', 150)->nullable();             // kampanye, mitra, dsb.
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('anggota_kupon_pakai', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kupon_id')->constrained('anggota_kupon')->cascadeOnDelete();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('pesanan_id')->unique();
            $t->unsignedBigInteger('potongan');
            $t->timestamps();
            $t->index(['company_id', 'kupon_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anggota_kupon_pakai');
        Schema::dropIfExists('anggota_kupon');
    }
};
