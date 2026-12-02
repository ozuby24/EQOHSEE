<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Crocolie Garage — toko thrift preloved satu-penjual.
 *
 * Panel admin aplikasi Next.js Crocolie dipindahkan ke EQOHSEE: barang,
 * drop, sumber barang, kategori, pesanan, komplain, voucher, pelanggan —
 * masing-masing tabelnya sendiri dengan company_id, mengikuti
 * App\Support\Crocolie\Katalog. Kolomnya ditulis di sini sebagai salinan
 * beku — migrasi yang sudah berjalan tidak boleh berubah bentuk hanya
 * karena katalognya kelak berubah.
 *
 * Singkatan: s:n string(n), t text, i integer, b bigInteger (rupiah),
 * d2 decimal(15,2), dt date, w dateTime. Semua kolom boleh kosong;
 * kolom wajib dijaga validasi katalog.
 */
return new class extends Migration
{
    /** @return array<string, array<string, string>> */
    private function tabel(): array
    {
        return [
            'crocolie_produk' => ['sku' => 's:40', 'nama' => 's:150', 'kategori' => 's:60', 'subtipe' => 's:40', 'merek' => 's:80', 'era' => 's:40', 'ukuran_label' => 's:40', 'ukuran_cm' => 's:300', 'fit' => 's:40', 'warna' => 's:40', 'bahan' => 's:80', 'grade' => 's:40', 'catatan_cacat' => 't', 'harga' => 'b', 'harga_asli' => 'b', 'berat_g' => 'i', 'foto_depan' => 's:500', 'foto_cacat' => 's:500', 'drop' => 's:150', 'batch' => 's:40', 'status' => 's:40', 'pesanan' => 's:100', 'terbit' => 'w', 'terjual' => 'w'],
            'crocolie_drop' => ['nama' => 's:150', 'nomor' => 'i', 'tagline' => 's:200', 'rilis' => 'w', 'tayang' => 's:40', 'keterangan' => 't'],
            'crocolie_sumber' => ['kode' => 's:40', 'asal' => 's:200', 'tanggal' => 'dt', 'jenis' => 's:40', 'jumlah_barang' => 'i', 'biaya' => 'b', 'bukti' => 's:500', 'catatan' => 's:300'],
            'crocolie_kategori' => ['nama' => 's:60', 'keterangan' => 's:300', 'urutan' => 'i'],
            'crocolie_pesanan' => ['kode' => 's:40', 'tanggal' => 'w', 'pelanggan' => 's:150', 'barang' => 's:500', 'subtotal' => 'b', 'ongkir' => 'b', 'asuransi' => 'b', 'voucher' => 's:32', 'diskon' => 'b', 'total' => 'b', 'metode_bayar' => 's:40', 'kurir' => 's:40', 'layanan' => 's:40', 'resi' => 's:60', 'status' => 's:40', 'alamat' => 't', 'catatan' => 's:300', 'dibayar' => 'w', 'dikirim' => 'w', 'diterima' => 'w'],
            'crocolie_komplain' => ['kode' => 's:40', 'tanggal' => 'w', 'pesanan' => 's:40', 'alasan' => 's:40', 'uraian' => 't', 'video' => 's:500', 'status' => 's:40', 'penyelesaian' => 's:40', 'nominal' => 'b', 'keputusan' => 't'],
            'crocolie_voucher' => ['kode' => 's:32', 'keterangan' => 's:200', 'jenis' => 's:40', 'nilai' => 'i', 'maks_diskon' => 'b', 'min_belanja' => 'b', 'kuota' => 'i', 'batas_pelanggan' => 'i', 'mulai' => 'dt', 'berakhir' => 'dt', 'status' => 's:40'],
            'crocolie_pelanggan' => ['nama' => 's:150', 'email' => 's:150', 'telepon' => 's:30', 'kota' => 's:100', 'ukuran_saya' => 's:300', 'setuju_wa' => 's:40', 'status' => 's:40', 'catatan' => 's:300'],
        ];
    }

    public function up(): void
    {
        foreach ($this->tabel() as $nama => $kolom) {
            Schema::create($nama, function (Blueprint $t) use ($kolom) {
                $t->id();
                $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                foreach ($kolom as $k => $jenis) {
                    $c = match (true) {
                        str_starts_with($jenis, 's:') => $t->string($k, (int) substr($jenis, 2)),
                        $jenis === 't' => $t->text($k),
                        $jenis === 'i' => $t->integer($k),
                        $jenis === 'b' => $t->bigInteger($k),
                        $jenis === 'd2' => $t->decimal($k, 15, 2),
                        $jenis === 'dt' => $t->date($k),
                        $jenis === 'w' => $t->dateTime($k),
                    };
                    $c->nullable();
                }
                $t->timestamps();
                $t->index(['company_id', array_key_first($kolom)]);
                foreach (['status', 'sku', 'pesanan', 'pelanggan'] as $k) {
                    if (isset($kolom[$k]) && array_key_first($kolom) !== $k) $t->index(['company_id', $k]);
                }
            });
        }

        if (!Schema::hasColumn('users', 'crocolie_role')) {
            Schema::table('users', function (Blueprint $t) {
                $t->string('crocolie_role', 20)->nullable()->after('propertia_role');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'crocolie_role')) {
            Schema::table('users', function (Blueprint $t) {
                $t->dropColumn('crocolie_role');
            });
        }

        foreach (array_reverse(array_keys($this->tabel())) as $nama) {
            Schema::dropIfExists($nama);
        }
    }
};
