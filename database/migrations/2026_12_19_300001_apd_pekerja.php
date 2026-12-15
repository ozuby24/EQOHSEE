<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * APD pekerja (Update 81): manajemen APD menurut Permenakertrans
 * PER.08/MEN/VII/2010 Pasal 7, dari kebutuhan per jabatan sampai
 * pemusnahan.
 *
 *   gudang_barang.jenis_apd  jenis APD menurut Pasal 3 (kepala, mata,
 *                            telinga, pernapasan, tangan, kaki, pakaian,
 *                            jatuh, pelampung) bagi barang kategori apd;
 *                            barang APD tanpa jenis tidak dapat dibagikan
 *   apd_kebutuhans           matriks APD per jabatan Miners: jenis yang
 *                            wajib atau dipakai bila bahayanya ada, dan
 *                            jumlahnya
 *   apd_pemusnahans          berita acara pemusnahan APD (Pasal 8):
 *                            metode, B3 atau bukan, penerima limbah B3
 *                            dan nomor manifesnya, pelaksana dan saksi;
 *                            `stok` mencatat barang APD dari stok gudang
 *                            yang ikut dimusnahkan
 *   apd_distribusis          APD yang diserahkan kepada seorang pekerja
 *                            dari stok Gudang (satu mutasi keluar per
 *                            penyerahan), batas masa pakainya, APD lama
 *                            yang digantikannya, pengembalian, dan berita
 *                            acara yang memusnahkannya
 *   apd_observasis           observasi kepatuhan pemakaian APD di lapangan:
 *                            per jenis, pemakaian yang diamati dan yang
 *                            benar
 *
 * `tanggal`, `jatuh_tempo`, dan `kembali_pada` adalah tanggal setempat
 * tanpa jam. `waktu` observasi adalah jam isian formulir (cast
 * JamSetempat).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gudang_barang', function (Blueprint $t) {
            $t->string('jenis_apd', 20)->nullable();
        });

        Schema::create('apd_kebutuhans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('jabatan_id')->constrained('mnr_jabatan')->cascadeOnDelete();
            $t->string('jenis', 20);
            $t->string('sifat', 15)->default('wajib');
            $t->unsignedTinyInteger('jumlah')->default(1);
            $t->string('keterangan', 200)->nullable();
            $t->timestamps();

            $t->index(['company_id', 'jabatan_id']);
        });

        Schema::create('apd_pemusnahans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nomor', 40);
            $t->date('tanggal');
            $t->string('lokasi', 150)->nullable();
            $t->string('metode', 20);
            $t->boolean('b3')->default(false);
            $t->string('penerima', 150)->nullable();
            $t->string('manifes', 60)->nullable();
            $t->string('pelaksana', 120);
            $t->string('saksi_1', 120)->nullable();
            $t->string('saksi_2', 120)->nullable();
            $t->json('stok')->nullable();
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'tanggal']);
        });

        Schema::create('apd_distribusis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pekerja_id')->constrained('mnr_pekerja')->cascadeOnDelete();
            $t->foreignId('barang_id')->constrained('gudang_barang')->cascadeOnDelete();
            $t->foreignId('gudang_mutasi_id')->nullable()->constrained('gudang_mutasi')->nullOnDelete();
            $t->foreignId('menggantikan_id')->nullable()->constrained('apd_distribusis')->nullOnDelete();
            $t->foreignId('pemusnahan_id')->nullable()->constrained('apd_pemusnahans')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('jenis', 20);
            $t->date('tanggal');
            $t->unsignedSmallInteger('jumlah')->default(1);
            $t->string('ukuran', 20)->nullable();
            $t->string('alasan', 15);
            $t->date('jatuh_tempo')->nullable();
            $t->string('status', 10)->default('dipakai');
            $t->date('kembali_pada')->nullable();
            $t->string('kondisi', 15)->nullable();
            $t->string('catatan', 300)->nullable();
            $t->timestamps();

            $t->index(['company_id', 'pekerja_id']);
            $t->index(['company_id', 'tanggal']);
            $t->index(['company_id', 'status']);
        });

        Schema::create('apd_observasis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->dateTime('waktu');
            $t->string('lokasi', 150);
            $t->string('pekerjaan', 150)->nullable();
            $t->string('pengamat', 120);
            $t->unsignedSmallInteger('jumlah_pekerja');
            $t->json('hasil');
            $t->text('temuan')->nullable();
            $t->text('tindakan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'waktu']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apd_observasis');
        Schema::dropIfExists('apd_distribusis');
        Schema::dropIfExists('apd_pemusnahans');
        Schema::dropIfExists('apd_kebutuhans');

        Schema::table('gudang_barang', function (Blueprint $t) {
            $t->dropColumn('jenis_apd');
        });
    }
};
