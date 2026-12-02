<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Iklan & media PROPERTIA dan Crocolie (Update 37).
 *
 * - propertia_peta: batas kavling, jalan, taman, dan fasum dari KMZ/KML/
 *   GeoJSON; geometrinya GeoJSON utuh di `geojson`.
 * - propertia_foto, crocolie_foto: foto kegiatan dan foto produk; berkasnya
 *   di disk tertutup, kolom `foto` hanya menyimpan jalurnya.
 * - propertia_iklan, crocolie_iklan: konten iklan beserta caption dan
 *   hasilnya.
 *
 * Bentuk kolomnya salinan beku dari katalog masing-masing, seperti
 * migrasi Update 36. Singkatan: s:n string(n), t text, lt longText,
 * i integer, b bigInteger, d2 decimal(15,2), dt date.
 */
return new class extends Migration
{
    /** @return array<string, array<string, string>> */
    private function tabel(): array
    {
        return [
            'propertia_peta' => ['nama' => 's:150', 'kategori' => 's:40', 'kavling' => 's:40', 'proyek' => 's:150', 'luas' => 'i', 'sumber' => 's:190', 'keterangan' => 't', 'geojson' => 'lt'],
            'propertia_foto' => ['tanggal' => 'dt', 'judul' => 's:150', 'kategori' => 's:40', 'jenis' => 's:40', 'proyek' => 's:150', 'kavling' => 's:40', 'publikasi' => 's:20', 'keterangan' => 't', 'foto' => 's:500', 'lebar' => 'i', 'tinggi' => 'i'],
            'propertia_iklan' => ['tanggal' => 'dt', 'judul' => 's:150', 'saluran' => 's:40', 'templat' => 's:40', 'proyek' => 's:150', 'campaign' => 's:150', 'caption' => 't', 'tautan' => 's:500', 'status' => 's:40', 'tayangan' => 'i', 'klik' => 'i', 'lead' => 'i', 'biaya' => 'b', 'ctr' => 'd2'],
            'crocolie_foto' => ['produk' => 's:40', 'jenis' => 's:40', 'urutan' => 'i', 'keterangan' => 's:300', 'foto' => 's:500', 'lebar' => 'i', 'tinggi' => 'i'],
            'crocolie_iklan' => ['tanggal' => 'dt', 'judul' => 's:150', 'saluran' => 's:40', 'templat' => 's:40', 'drop' => 's:150', 'caption' => 't', 'tautan' => 's:500', 'status' => 's:40', 'tayangan' => 'i', 'klik' => 'i', 'pesanan' => 'i', 'biaya' => 'b', 'ctr' => 'd2'],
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
                        $jenis === 'lt' => $t->longText($k),
                        $jenis === 'i' => $t->integer($k),
                        $jenis === 'b' => $t->bigInteger($k),
                        $jenis === 'd2' => $t->decimal($k, 15, 2),
                        $jenis === 'dt' => $t->date($k),
                    };
                    $c->nullable();
                }
                $t->timestamps();
                $t->index(['company_id', array_key_first($kolom)]);
                foreach (['kavling', 'status', 'proyek', 'kategori'] as $k) {
                    if (isset($kolom[$k]) && array_key_first($kolom) !== $k) $t->index(['company_id', $k]);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(array_keys($this->tabel())) as $nama) {
            Schema::dropIfExists($nama);
        }
    }
};
