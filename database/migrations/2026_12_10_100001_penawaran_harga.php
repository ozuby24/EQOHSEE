<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Surat penawaran harga (PASANG Update 45).
 *
 * Penawaran bukan tagihan. Tagihan (`beli_pesanan`) adalah permintaan
 * uang yang sudah disepakati, dibayar lewat tautan, dan menerbitkan
 * lisensi saat lunas. Penawaran adalah tawaran yang masih boleh
 * dirundingkan: harganya dapat disesuaikan penjual, diskonnya bebas, dan
 * tidak ada uang maupun lisensi yang bergerak karenanya. Menyatukan
 * keduanya di satu tabel memaksa tagihan membawa kolom "boleh ditawar"
 * yang tidak boleh ada pada surat penagihan.
 *
 * ── UANG DAN PERSEN SAMA-SAMA BILANGAN BULAT ──
 *
 * Rupiah disimpan bulat seperti di tabel pembelian. Persen disimpan
 * sebagai basis poin (1100 = 11%), bukan desimal: 12,35% × Rp 1.234.567
 * dihitung dengan bilangan bulat dan hasilnya sama di SQLite, MySQL, dan
 * PostgreSQL, sedangkan pecahan biner menggeser pembulatan satu rupiah
 * pada tagihan yang sudah dikirim.
 *
 * ── NOMOR SURAT BERURUT PER TAHUN ──
 *
 * Surat resmi bernomor 014/EQO/PNW/XII/2026: nomor urut, kode, bulan
 * Romawi, tahun. Urutnya dihitung per tahun dan dijaga indeks unik
 * (tahun, urut); dua admin yang menyimpan pada detik yang sama tidak
 * dapat memperoleh nomor kembar, yang kalah mencoba lagi.
 *
 * ── ISI SURAT DISALIN KE BARISNYA ──
 *
 * Nama butir, harga, dan keterangan disalin saat penawaran disusun,
 * seperti `beli_item`: menaikkan harga daftar bulan depan tidak boleh
 * mengubah isi surat yang sudah terkirim kepada calon pembeli.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('beli_penawaran', function (Blueprint $t) {
            $t->id();

            $t->string('nomor', 60)->nullable()->unique();
            $t->unsignedSmallInteger('tahun');
            $t->unsignedInteger('urut');
            $t->unique(['tahun', 'urut']);

            /* draf · terkirim · disetujui · ditolak. "Kedaluwarsa" tidak
               disimpan: ia turunan dari berlaku_sampai dan status. */
            $t->string('status', 20)->default('draf');
            $t->date('tanggal');
            $t->date('berlaku_sampai');
            $t->timestamp('dikirim_pada')->nullable();

            $t->string('penerima_nama', 150);
            $t->string('penerima_jabatan', 150)->nullable();
            $t->string('perusahaan', 150)->nullable();
            $t->text('alamat')->nullable();
            $t->string('email', 150)->nullable();
            $t->string('telepon', 40)->nullable();

            $t->string('perihal', 200);
            $t->text('pembuka')->nullable();
            $t->text('penutup')->nullable();
            $t->text('catatan')->nullable();

            /* persen · nominal. Hanya satu yang berlaku, sesuai jenisnya. */
            $t->string('diskon_jenis', 10)->default('persen');
            $t->unsignedInteger('diskon_bp')->default(0);
            $t->bigInteger('diskon_nominal')->default(0);
            $t->string('diskon_label', 100)->nullable();
            $t->unsignedInteger('ppn_bp')->default(0);

            /* Pemeliharaan tahun pertama ditambahkan sendiri oleh peladen
               dari modul yang dipilih, sama dengan tagihan. Penjual dapat
               mematikannya untuk satu penawaran. */
            $t->boolean('sertakan_pemeliharaan')->default(true);

            /* [{label, bp}]: pembagian pembayaran, opsional. */
            $t->json('termin')->nullable();

            $t->bigInteger('subtotal')->default(0);
            $t->bigInteger('diskon')->default(0);
            $t->bigInteger('dpp')->default(0);
            $t->bigInteger('ppn')->default(0);
            $t->bigInteger('total')->default(0);

            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['status', 'tanggal']);
        });

        Schema::create('beli_penawaran_item', function (Blueprint $t) {
            $t->id();
            $t->foreignId('penawaran_id')->constrained('beli_penawaran')->cascadeOnDelete();
            $t->foreignId('produk_id')->nullable()->constrained('beli_produk')->nullOnDelete();
            $t->unsignedSmallInteger('urutan')->default(0);

            /* Jenis produk saat disusun, atau 'khusus' untuk baris yang
               diketik penjual sendiri. */
            $t->string('jenis', 20)->default('khusus');
            $t->string('nama', 200);
            $t->text('keterangan')->nullable();

            $t->bigInteger('harga')->default(0);
            $t->bigInteger('harga_tambahan')->nullable();
            $t->unsignedSmallInteger('cpu')->nullable();
            $t->unsignedSmallInteger('ram')->nullable();
            $t->integer('masa_bulan')->default(12);

            $t->integer('jumlah')->default(1);
            $t->bigInteger('subtotal')->default(0);

            /* Harga katalog ditimpa penjual untuk penawaran ini. */
            $t->boolean('harga_disesuaikan')->default(false);
            /* Baris pemeliharaan yang ditambahkan peladen, bukan dipilih. */
            $t->boolean('otomatis')->default(false);

            $t->timestamps();

            $t->index(['penawaran_id', 'urutan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beli_penawaran_item');
        Schema::dropIfExists('beli_penawaran');
    }
};
