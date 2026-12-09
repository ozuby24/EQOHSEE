<?php

use App\Support\Energi\SegelSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Laporan energi/GRK terbit yang tampil "TIDAK COCOK" di MySQL.
 *
 * Kolom JSON asli MySQL tidak menyimpan teks yang ditulis: kunci objek
 * diurutkan ulang, dan angka desimal panjang ditulis ulang pada digit
 * terakhirnya (sekitar 15% angka hasil hitungan berubah, mis.
 * 15014.810863999997 menjadi 15014.810863999995). Hash yang dihitung saat
 * terbit tidak pernah cocok lagi dengan snapshot yang dibaca kembali.
 *
 * Hanya MySQL sungguhan yang disentuh. SQLite, PostgreSQL (tipe json), dan
 * MariaDB sudah menyimpan teksnya apa adanya: di sana hash yang tidak cocok
 * berarti isi snapshot benar-benar berubah, dan itu tidak boleh ditutupi.
 *
 * Dua langkah:
 *
 *  1. Kolom snapshot diubah dari JSON menjadi LONGTEXT. Teks disimpan apa
 *     adanya, jadi snapshot yang dibekukan benar-benar utuh.
 *  2. Laporan lama yang hash-nya sudah tidak dapat dicocokkan disegel ulang
 *     (lihat SegelSnapshot::segelUlang) dan dicatat di jejak aktivitas.
 *     Langkah ini berjalan walau kolomnya sudah teks (mis. migrasi diulang
 *     sesudah gagal di tengah), asalkan mesinnya MySQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('energi_laporan') || !SegelSnapshot::mesinMenormalkanJson()) {
            return;
        }

        $this->snapshotSebagaiTeks();

        SegelSnapshot::segelUlang();
    }

    public function down(): void
    {
        // Tidak dibalik: kolom teks tetap benar, dan hash lama memang tidak dapat dipulihkan.
    }

    private function snapshotSebagaiTeks(): void
    {
        $kolom = DB::selectOne(
            'select data_type as tipe from information_schema.columns
              where table_schema = database() and table_name = ? and column_name = ?',
            ['energi_laporan', 'snapshot'],
        );

        if (strtolower((string) ($kolom->tipe ?? '')) !== 'json') {
            return;
        }

        Schema::table('energi_laporan', fn (Blueprint $t) => $t->longText('snapshot')->nullable()->change());
    }
};
