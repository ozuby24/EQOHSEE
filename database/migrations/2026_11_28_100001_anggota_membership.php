<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Membership EQOHSEE Cloud — paket, fitur, langganan per workspace,
 * modul pilihan, tambahan, riwayat, dan relasi IUP ↔ IUJP
 * (FSD-Monetisasi-Membership §3.2–3.8).
 *
 * Hanya MENAMBAH tabel dan satu kolom nullable di companies. Tidak ada
 * yang dibaca di mode dedicated (bawaan), jadi server pelanggan lama
 * tidak berubah perilakunya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anggota_paket', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 20)->unique();          // BRONZE · SILVER · GOLD · DIAMOND · VVIP
            $t->string('nama', 60);
            $t->string('lencana', 20);                 // perunggu · perak · emas · berlian · vvip
            $t->bigInteger('harga_bulanan')->nullable(); // null = kontrak (VVIP)
            $t->bigInteger('harga_tahunan')->nullable(); // null = tidak dijual tahunan
            $t->unsignedSmallInteger('uji_coba_hari')->default(0);
            $t->boolean('dapat_dibeli_sendiri')->default(true);
            $t->boolean('aktif')->default(true);
            $t->integer('urutan')->default(0);
            $t->timestamps();
        });

        Schema::create('anggota_fitur', function (Blueprint $t) {
            $t->id();
            $t->foreignId('paket_id')->constrained('anggota_paket')->cascadeOnDelete();
            $t->string('kunci', 60);
            /* '1'/'0' sakelar; angka untuk kuota; '-1' tak terbatas;
               'demo' (hanya-baca di perusahaan demo); 'tanda_air'; 'ringkas'. */
            $t->string('nilai', 40);
            /* Diubah admin lewat Monetization Center: anggota:paket tidak
               menimpanya lagi. */
            $t->boolean('diubah_admin')->default(false);
            $t->timestamps();
            $t->unique(['paket_id', 'kunci']);
        });

        Schema::create('anggota_langganan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('paket_id')->constrained('anggota_paket');
            $t->string('siklus', 10)->default('bulanan');   // bulanan · tahunan · kontrak
            $t->string('status', 15);                        // uji_coba · aktif · tenggang · terbatas · berhenti
            $t->date('mulai');
            $t->date('berakhir');
            $t->date('tenggang_sampai')->nullable();
            $t->date('terbatas_sampai')->nullable();
            $t->boolean('perpanjang_otomatis')->default(true);
            $t->foreignId('paket_berikutnya_id')->nullable()->constrained('anggota_paket')->nullOnDelete();
            $t->string('siklus_berikutnya', 10)->nullable();
            $t->unsignedBigInteger('pesanan_terakhir_id')->nullable();
            $t->bigInteger('harga_terkunci')->nullable();
            $t->date('harga_terkunci_sampai')->nullable();
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            /* Satu langganan hidup per workspace ditegakkan di kode
               (Langganan::hidupUntuk) — indeks unik bersyarat tidak
               portabel antara SQLite, MySQL, dan PostgreSQL. */
            $t->index(['company_id', 'status']);
            $t->index(['status', 'berakhir']);
        });

        Schema::create('anggota_langganan_modul', function (Blueprint $t) {
            $t->id();
            $t->foreignId('langganan_id')->constrained('anggota_langganan')->cascadeOnDelete();
            $t->string('modul', 40);                 // kunci hak, mis. audit.smkp
            $t->string('sumber', 15)->default('pilihan'); // pilihan · tambahan
            $t->date('mulai');
            $t->date('berakhir')->nullable();
            $t->date('dikunci_sampai')->nullable();
            $t->timestamps();
            $t->index(['langganan_id', 'modul']);
        });

        Schema::create('anggota_tambahan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('langganan_id')->constrained('anggota_langganan')->cascadeOnDelete();
            $t->string('kode', 30);   // PENGGUNA · SLOT_IUJP · PENYIMPANAN_10GB · PAKET_SAFETY · PAKET_ESG · ERP_PEOPLE · ERP_OPERATIONS
            $t->integer('jumlah')->default(1);
            $t->bigInteger('harga_satuan')->default(0);
            $t->bigInteger('minimum')->nullable();
            $t->date('mulai');
            $t->date('berakhir')->nullable();
            $t->unsignedBigInteger('item_id')->nullable();
            $t->timestamps();
            $t->index(['langganan_id', 'kode']);
        });

        Schema::create('anggota_riwayat', function (Blueprint $t) {
            $t->id();
            $t->foreignId('langganan_id')->nullable()->constrained('anggota_langganan')->nullOnDelete();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            /* beli · uji_coba · perpanjang · upgrade · downgrade_dijadwalkan ·
               downgrade · tenggang · terbatas · berhenti · pulih · ubah_admin ·
               modul · tambahan */
            $t->string('peristiwa', 30);
            $t->unsignedBigInteger('paket_lama_id')->nullable();
            $t->unsignedBigInteger('paket_baru_id')->nullable();
            $t->json('data')->nullable();
            $t->string('oleh', 15)->default('sistem');   // user · sistem · webhook · admin
            $t->unsignedBigInteger('pesanan_id')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['company_id', 'created_at']);
            $t->index(['user_id', 'peristiwa']);
        });

        Schema::create('anggota_mitra', function (Blueprint $t) {
            $t->id();
            $t->foreignId('induk_company_id')->constrained('companies')->cascadeOnDelete();
            $t->foreignId('mitra_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('surel_undangan', 150);
            $t->string('token', 64)->unique();
            $t->string('status', 15)->default('diundang'); // diundang · disetujui · ditolak · dicabut · kedaluwarsa
            $t->json('cakupan')->nullable();
            $t->timestamp('berlaku_sampai')->nullable();
            $t->foreignId('disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('disetujui_pada')->nullable();
            $t->foreignId('dicabut_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('dicabut_pada')->nullable();
            $t->timestamps();
            $t->index(['induk_company_id', 'status']);
        });

        /* Pemilik workspace Cloud: yang membuat workspace dan yang mengurus
           langganannya. Bukan admin platform (users.is_admin). */
        Schema::table('companies', function (Blueprint $t) {
            $t->foreignId('pemilik_user_id')->nullable()->after('parent_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->dropConstrainedForeignId('pemilik_user_id');
        });

        Schema::dropIfExists('anggota_mitra');
        Schema::dropIfExists('anggota_riwayat');
        Schema::dropIfExists('anggota_tambahan');
        Schema::dropIfExists('anggota_langganan_modul');
        Schema::dropIfExists('anggota_langganan');
        Schema::dropIfExists('anggota_fitur');
        Schema::dropIfExists('anggota_paket');
    }
};
