<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Peledakan tahap A (Update 70): juru ledak berwenang (KIM) dan gudang
 * bahan peledak.
 *
 * Buku gudang disimpan sebagai MUTASI, bukan sebagai angka stok. Stok
 * adalah jumlah mutasinya, sehingga setiap kilogram dapat ditelusuri ke
 * dokumen, orang, dan peledakan yang memakainya. Angka stok yang
 * disunting langsung tidak meninggalkan jejak, dan jejak itulah yang
 * diminta pemeriksa ketika ada selisih.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledak_jurus', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nama');
            $t->string('nomor_kim');                       // Kartu Izin Meledakkan
            $t->string('kelas')->default('kelas-1');
            $t->string('perusahaan')->nullable();          // pemegang IUP atau kontraktor
            $t->string('diterbitkan_oleh')->nullable();
            $t->date('berlaku_sampai')->nullable();
            $t->boolean('aktif')->default(true);
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'aktif']);
        });

        Schema::create('ledak_gudangs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kode');
            $t->string('nama');
            $t->string('jenis')->default('utama');         // utama, sementara, mmu
            $t->string('lokasi')->nullable();
            $t->string('nomor_izin')->nullable();
            $t->date('izin_berlaku_sampai')->nullable();
            $t->decimal('kapasitas_kg', 12, 2)->nullable();
            $t->unsignedInteger('kapasitas_detonator')->nullable();
            $t->boolean('aktif')->default(true);
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->unique(['company_id', 'kode']);
        });

        Schema::create('ledak_barangs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kode');
            $t->string('nama');
            $t->string('golongan')->default('bahan-peledak'); // bahan-peledak, penguat, detonator, sumbu, lain
            $t->string('satuan')->default('kg');               // kg, buah, m
            // Isi bahan peledak bersih per satuan, untuk barang yang
            // dihitung per buah (penguat): dipakai menghitung kapasitas.
            $t->decimal('isi_bersih_kg', 10, 3)->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();

            $t->unique(['company_id', 'kode']);
        });

        Schema::create('ledak_mutasis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('ledak_gudang_id')->constrained('ledak_gudangs')->cascadeOnDelete();
            $t->foreignId('ledak_barang_id')->constrained('ledak_barangs')->cascadeOnDelete();
            $t->string('jenis');                              // masuk, keluar, kembali, musnah, koreksi
            $t->decimal('jumlah', 14, 3);                     // koreksi boleh negatif
            $t->dateTime('waktu');
            $t->foreignId('ledak_rencana_id')->nullable()->constrained('ledak_rencanas')->nullOnDelete();
            $t->foreignId('ledak_juru_id')->nullable()->constrained('ledak_jurus')->nullOnDelete();
            $t->string('nomor_dokumen')->nullable();
            $t->string('pihak')->nullable();                  // pemasok atau penerima
            $t->string('petugas')->nullable();                // petugas gudang
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'ledak_gudang_id', 'ledak_barang_id']);
            $t->index(['company_id', 'ledak_rencana_id']);
        });

        Schema::create('ledak_opnames', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('ledak_gudang_id')->constrained('ledak_gudangs')->cascadeOnDelete();
            $t->foreignId('ledak_barang_id')->constrained('ledak_barangs')->cascadeOnDelete();
            $t->date('tanggal');
            $t->decimal('stok_buku', 14, 3);
            $t->decimal('stok_fisik', 14, 3);
            $t->decimal('selisih', 14, 3);
            $t->string('petugas')->nullable();
            $t->string('saksi')->nullable();
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'tanggal']);
        });

        Schema::table('ledak_rencanas', function (Blueprint $t) {
            $t->foreignId('ledak_juru_id')->nullable()->after('user_id')->constrained('ledak_jurus')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ledak_rencanas', function (Blueprint $t) {
            $t->dropConstrainedForeignId('ledak_juru_id');
        });
        Schema::dropIfExists('ledak_opnames');
        Schema::dropIfExists('ledak_mutasis');
        Schema::dropIfExists('ledak_barangs');
        Schema::dropIfExists('ledak_gudangs');
        Schema::dropIfExists('ledak_jurus');
    }
};
