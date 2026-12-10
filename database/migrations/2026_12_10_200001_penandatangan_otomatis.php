<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penandatangan otomatis: nilai bawaan lama dipindahkan ke yang baru.
 *
 * Surat penawaran dan faktur kini mencetak stempel EQOHSEE dan tanda tangan
 * Eqohsee. Bawaan penandatangannya berubah dari (kosong, "Penjualan") menjadi
 * ("Eqohsee", "Developer"). Bawaan hanya dipakai untuk kunci yang belum pernah
 * disimpan; pemilik yang sudah membuka layar Pengaturan surat penawaran
 * menyimpan SEMUA kuncinya, termasuk nilai bawaan lama itu, jadi tanpa
 * migrasi ini mereka tetap mendapat nama kosong dan jabatan "Penjualan" di
 * bawah tanda tangan Eqohsee.
 *
 * Tiga keadaan yang mungkin tersimpan:
 *
 *   nama kosong atau "Eqohsee"  bawaan lama atau sudah benar. Nama kosong menjadi
 *                               "Eqohsee"; jabatan "Penjualan" menjadi "Developer".
 *   nama orang lain             pemilik mengisinya sendiri. Namanya dibiarkan, dan
 *                               tanda tangan otomatis DIMATIKAN: goresan Eqohsee
 *                               tidak boleh tercetak di atas nama orang lain.
 *                               Pemilik menyalakannya lagi dari layar pengaturan.
 *   tidak ada baris             pemilik belum pernah menyimpan; bawaan baru berlaku
 *                               sendiri. Tidak ada yang ditulis.
 */
return new class extends Migration
{
    private const NAMA = 'penawaran.penandatangan_nama';
    private const JABATAN = 'penawaran.penandatangan_jabatan';
    private const SAKELAR = 'penawaran.ttd_otomatis';

    public function up(): void
    {
        if (!Schema::hasTable('app_settings')) return;

        $nama = $this->nilai(self::NAMA);
        $jabatan = $this->nilai(self::JABATAN);

        $kustom = $nama !== null && trim($nama) !== '' && mb_strtolower(trim($nama)) !== 'eqohsee';

        if ($kustom) {
            $this->tulis(self::SAKELAR, '0');

            return;
        }

        if ($nama !== null && trim($nama) === '') $this->tulis(self::NAMA, 'Eqohsee');
        if ($jabatan !== null && trim($jabatan) === 'Penjualan') $this->tulis(self::JABATAN, 'Developer');
    }

    /**
     * Sengaja kosong: sesudah migrasi ini nilai yang tersimpan tidak dapat
     * dibedakan dari yang diketik pemiliknya, jadi mengembalikannya berarti
     * menebak.
     */
    public function down(): void
    {
        // sengaja kosong, lihat keterangan di atas
    }

    private function nilai(string $kunci): ?string
    {
        $isi = DB::table('app_settings')->where('key', $kunci)->value('value');

        return $isi === null ? null : (string) $isi;
    }

    private function tulis(string $kunci, string $isi): void
    {
        DB::table('app_settings')->updateOrInsert(
            ['key' => $kunci],
            ['value' => $isi, 'updated_at' => now(), 'created_at' => now()],
        );
    }
};
