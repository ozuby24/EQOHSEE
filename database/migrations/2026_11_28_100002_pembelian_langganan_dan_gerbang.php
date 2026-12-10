<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pembelian menjadi jalur uang membership juga (FSD §3.9): produk paket
 * dan tambahan, tagihan berjenis (langganan baru, perpanjangan, upgrade,
 * tambahan), rincian pajak, gateway pembayaran, dan catatan webhook.
 *
 * Semua kolom baru nullable atau berbawaan: tagihan lama tetap terbaca
 * dan tetap berjenis 'beli' (perilaku lama, menerbitkan lisensi).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beli_produk', function (Blueprint $t) {
            $t->string('paket_kode', 20)->nullable()->after('modul_kunci');
            $t->string('siklus', 10)->nullable()->after('paket_kode');
            $t->string('kode_tambahan', 30)->nullable()->after('siklus');
        });

        Schema::table('beli_pesanan', function (Blueprint $t) {
            /* beli (lama) · langganan_baru · perpanjangan · upgrade · tambahan */
            $t->string('jenis_tagihan', 20)->default('beli')->after('status');
            $t->foreignId('langganan_id')->nullable()->after('jenis_tagihan')
                ->constrained('anggota_langganan')->nullOnDelete();
            $t->date('periode_mulai')->nullable()->after('langganan_id');
            $t->date('periode_akhir')->nullable()->after('periode_mulai');
            /* Data rencana yang diaktifkan saat lunas: paket, siklus, modul
               pilihan, tambahan. Disimpan di tagihan supaya aktivasinya
               tidak pernah membaca ulang pilihan dari layar. */
            $t->json('rencana')->nullable()->after('periode_akhir');
            $t->bigInteger('subtotal')->nullable()->after('total');
            $t->bigInteger('diskon')->default(0)->after('subtotal');
            $t->bigInteger('dpp')->nullable()->after('diskon');
            $t->bigInteger('ppn')->default(0)->after('dpp');
            $t->string('gerbang', 15)->nullable()->after('ppn');
            $t->string('ref_gerbang', 80)->nullable()->unique()->after('gerbang');
            $t->string('url_bayar', 500)->nullable()->after('ref_gerbang');
            $t->foreignId('user_id')->nullable()->after('company_id')->constrained()->nullOnDelete();
            $t->index(['langganan_id', 'jenis_tagihan', 'periode_mulai']);
        });

        Schema::table('beli_pembayaran', function (Blueprint $t) {
            $t->string('gerbang', 15)->nullable()->after('metode');
            $t->string('ref_gerbang', 80)->nullable()->after('gerbang');
            $t->string('kanal', 30)->nullable()->after('ref_gerbang');
            $t->bigInteger('biaya_gerbang')->nullable()->after('jumlah');
            $t->timestamp('dibayar_pada')->nullable()->after('tanggal_bayar');
            $t->json('mentah')->nullable()->after('catatan');
        });

        Schema::create('beli_webhook', function (Blueprint $t) {
            $t->id();
            $t->string('gerbang', 15);
            $t->string('id_event', 120);
            $t->string('ref_gerbang', 80)->nullable();
            $t->json('payload');
            $t->boolean('tanda_tangan_sah')->default(false);
            $t->string('status_proses', 15)->default('diterima'); // diterima · diproses · diabaikan · galat
            $t->string('hasil', 255)->nullable();
            $t->timestamp('diterima_pada')->nullable();
            $t->timestamp('diproses_pada')->nullable();
            $t->unique(['gerbang', 'id_event']);
            $t->index('ref_gerbang');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beli_webhook');

        Schema::table('beli_pembayaran', function (Blueprint $t) {
            $t->dropColumn(['gerbang', 'ref_gerbang', 'kanal', 'biaya_gerbang', 'dibayar_pada', 'mentah']);
        });

        Schema::table('beli_pesanan', function (Blueprint $t) {
            /* MySQL memakai indeks gabungan (langganan_id, ...) sebagai
               indeks kunci asing langganan_id, jadi indeks itu tidak dapat
               dibuang selama kuncinya masih ada. Kunci dibuang dulu, baru
               indeks, baru kolomnya. */
            $t->dropForeign(['langganan_id']);
            $t->dropIndex(['langganan_id', 'jenis_tagihan', 'periode_mulai']);
            $t->dropUnique(['ref_gerbang']);
            $t->dropConstrainedForeignId('user_id');
            $t->dropColumn(['langganan_id', 'jenis_tagihan', 'periode_mulai', 'periode_akhir', 'rencana', 'subtotal',
                'diskon', 'dpp', 'ppn', 'gerbang', 'ref_gerbang', 'url_bayar']);
        });

        Schema::table('beli_produk', function (Blueprint $t) {
            $t->dropColumn(['paket_kode', 'siklus', 'kode_tambahan']);
        });
    }
};
