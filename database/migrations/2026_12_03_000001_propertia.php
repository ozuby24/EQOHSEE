<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PROPERTIA — Property Management System developer perumahan.
 *
 * Aplikasi Laravel/Blade PROPERTIA dipindahkan ke EQOHSEE: setiap modul
 * mendapat tabelnya sendiri dengan company_id, mengikuti
 * App\Support\Propertia\Katalog. Kolomnya ditulis di sini sebagai salinan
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
            'propertia_proyek' => ['nama' => 's:150', 'kode' => 's:30', 'kota' => 's:100', 'alamat' => 's:300', 'luas_lahan' => 'i', 'jumlah_kavling' => 'i', 'status' => 's:40', 'tanggal_peluncuran' => 'dt', 'keterangan' => 't'],
            'propertia_tipe_rumah' => ['nama' => 's:100', 'proyek' => 's:150', 'luas_tanah' => 'i', 'luas_bangunan' => 'i', 'kamar_tidur' => 'i', 'kamar_mandi' => 'i', 'lantai' => 'i', 'harga_dasar' => 'b', 'spesifikasi' => 't', 'status' => 's:40'],
            'propertia_kavling' => ['kode' => 's:40', 'proyek' => 's:150', 'blok' => 's:40', 'nomor' => 'i', 'tipe' => 's:100', 'luas_tanah' => 'i', 'luas_bangunan' => 'i', 'harga' => 'b', 'hadap' => 's:40', 'hook' => 's:40', 'status' => 's:40', 'customer' => 's:150', 'anggaran_bangun' => 'b', 'mulai_bangun' => 'dt', 'target_selesai' => 'dt', 'tahap_bangun' => 's:100', 'progres' => 'i', 'keterangan' => 't'],
            'propertia_lead' => ['nama' => 's:150', 'tanggal' => 'dt', 'telepon' => 's:30', 'email' => 's:150', 'sumber' => 's:40', 'campaign' => 's:150', 'proyek' => 's:150', 'tipe_minat' => 's:100', 'anggaran' => 'b', 'tahap' => 's:40', 'marketing' => 's:100', 'tindak_lanjut' => 'dt', 'alasan_batal' => 's:300', 'catatan' => 't'],
            'propertia_customer' => ['nama' => 's:150', 'kode' => 's:30', 'nik' => 's:32', 'telepon' => 's:30', 'email' => 's:150', 'pekerjaan' => 's:150', 'penghasilan' => 'b', 'status_nikah' => 's:40', 'nama_pasangan' => 's:150', 'penghasilan_pasangan' => 'b', 'alamat' => 't', 'catatan' => 't'],
            'propertia_booking' => ['kode' => 's:40', 'tanggal' => 'dt', 'kavling' => 's:40', 'customer' => 's:150', 'booking_fee' => 'b', 'skema' => 's:40', 'kedaluwarsa' => 'dt', 'status' => 's:40', 'marketing' => 's:100', 'catatan' => 't'],
            'propertia_penjualan' => ['kode' => 's:40', 'tanggal' => 'dt', 'kavling' => 's:40', 'customer' => 's:150', 'harga' => 'b', 'diskon' => 'b', 'biaya_tambahan' => 'b', 'total' => 'b', 'uang_muka' => 'b', 'nilai_kpr' => 'b', 'skema' => 's:40', 'status' => 's:40', 'tanggal_akad' => 'dt', 'tanggal_serah_terima' => 'dt', 'marketing' => 's:100', 'catatan' => 't'],
            'propertia_kpr' => ['kode' => 's:40', 'customer' => 's:150', 'kavling' => 's:40', 'bank' => 's:100', 'plafon' => 'b', 'disetujui' => 'b', 'tenor' => 'i', 'bunga' => 'd2', 'angsuran' => 'b', 'status' => 's:40', 'tanggal_ajuan' => 'dt', 'no_sp3k' => 's:80', 'tanggal_sp3k' => 'dt', 'alasan_tolak' => 's:300', 'catatan' => 't'],
            'propertia_legal' => ['kavling' => 's:40', 'customer' => 's:150', 'tahap' => 's:40', 'notaris' => 's:150', 'status' => 's:40', 'jadwal' => 'dt', 'tenggat' => 'dt', 'selesai' => 'dt', 'biaya' => 'b', 'nomor_dokumen' => 's:100', 'catatan' => 't'],
            'propertia_berkas' => ['customer' => 's:150', 'jenis' => 's:40', 'status' => 's:40', 'tanggal_terima' => 'dt', 'berlaku_sampai' => 'dt', 'tautan' => 's:500', 'catatan' => 's:300'],
            'propertia_notaris' => ['nama' => 's:150', 'kantor' => 's:150', 'telepon' => 's:30', 'email' => 's:150', 'alamat' => 's:300', 'status' => 's:40'],
            'propertia_bank' => ['nama' => 's:100', 'pic' => 's:150', 'telepon' => 's:30', 'bunga' => 'd2', 'status' => 's:40'],
            'propertia_pembayaran' => ['kode' => 's:40', 'customer' => 's:150', 'kavling' => 's:40', 'jenis' => 's:40', 'jumlah' => 'b', 'jatuh_tempo' => 'dt', 'tanggal_bayar' => 'dt', 'metode' => 's:40', 'referensi' => 's:100', 'status' => 's:40', 'bukti' => 's:500', 'catatan' => 's:300'],
            'propertia_biaya' => ['tanggal' => 'dt', 'proyek' => 's:150', 'kavling' => 's:40', 'kategori' => 's:40', 'uraian' => 's:300', 'jumlah' => 'b', 'referensi' => 's:100', 'bukti' => 's:500'],
            'propertia_progres' => ['kavling' => 's:40', 'tahap' => 's:40', 'status' => 's:40', 'persen' => 'i', 'mulai' => 'dt', 'target' => 'dt', 'selesai' => 'dt', 'foto' => 's:500', 'catatan' => 's:300'],
            'propertia_material' => ['nama' => 's:150', 'satuan' => 's:20', 'kategori' => 's:40', 'harga_standar' => 'b', 'pemakaian_standar' => 'd2'],
            'propertia_material_masuk' => ['tanggal' => 'dt', 'proyek' => 's:150', 'kavling' => 's:40', 'material' => 's:150', 'supplier' => 's:150', 'jumlah' => 'd2', 'harga_satuan' => 'b', 'total' => 'b', 'no_faktur' => 's:100', 'catatan' => 's:300'],
            'propertia_material_pakai' => ['tanggal' => 'dt', 'kavling' => 's:40', 'material' => 's:150', 'jumlah' => 'd2', 'tahap' => 's:40', 'catatan' => 's:300'],
            'propertia_supplier' => ['nama' => 's:150', 'kategori' => 's:40', 'kontak' => 's:150', 'telepon' => 's:30', 'alamat' => 's:300', 'status' => 's:40'],
            'propertia_tukang' => ['nama' => 's:150', 'telepon' => 's:30', 'peran' => 's:40', 'keahlian' => 's:40', 'upah_harian' => 'b', 'mulai_kerja' => 'dt', 'status' => 's:40'],
            'propertia_kasbon' => ['tanggal' => 'dt', 'tukang' => 's:150', 'kavling' => 's:40', 'jumlah' => 'b', 'keperluan' => 's:300', 'status' => 's:40', 'disetujui_oleh' => 's:100', 'dilunasi' => 'b', 'catatan' => 's:300'],
            'propertia_campaign' => ['nama' => 's:150', 'proyek' => 's:150', 'kanal' => 's:40', 'anggaran' => 'b', 'mulai' => 'dt', 'selesai' => 'dt', 'target_lead' => 'i', 'target_booking' => 'i', 'status' => 's:40'],
            'propertia_template_wa' => ['nama' => 's:100', 'pemicu' => 's:40', 'isi' => 't', 'status' => 's:40'],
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
                foreach (['kavling', 'status', 'customer'] as $k) {
                    if (isset($kolom[$k]) && array_key_first($kolom) !== $k) $t->index(['company_id', $k]);
                }
            });
        }

        if (!Schema::hasColumn('users', 'propertia_role')) {
            Schema::table('users', function (Blueprint $t) {
                $t->string('propertia_role', 20)->nullable()->after('meranti_role');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'propertia_role')) {
            Schema::table('users', function (Blueprint $t) {
                $t->dropColumn('propertia_role');
            });
        }

        foreach (array_reverse(array_keys($this->tabel())) as $nama) {
            Schema::dropIfExists($nama);
        }
    }
};
