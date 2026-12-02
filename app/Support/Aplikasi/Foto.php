<?php

namespace App\Support\Aplikasi;

use App\Support\Berkas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

/**
 * Foto unggahan aplikasi berkatalog — foto kegiatan PROPERTIA dan foto
 * produk Crocolie.
 *
 * Berkasnya di disk TERTUTUP dan dibuka lewat berkas.sajikan, sehingga
 * batas perusahaannya sama dengan barisnya: foto serah terima kunci
 * menampilkan wajah customer, dan tidak boleh terbaca oleh siapa pun
 * yang sekadar menebak alamatnya.
 *
 * Satu pengecualian: data contoh memakai gambar statis di public/contoh/
 * dengan jalur berawalan "contoh/". Jalur itu hanya ditulis pengisi data
 * contoh — kolom foto bertanda `sembunyi`, tidak ada di formulir mana
 * pun — dan tetap dicocokkan dengan pola sempit sebelum menjadi alamat.
 */
final class Foto
{
    /**
     * Aturan unggahan. Batasnya 10 MB, lebih longgar daripada
     * Berkas::ATURAN_GAMBAR: foto kamera ponsel yang belum diperkecil
     * (peramban lama, atau unggahan lewat API) dapat melewati 4 MB.
     * Halaman unggah memperkecilnya dahulu ke sisi terpanjang 2.400 px,
     * yang sekaligus membuang EXIF — termasuk koordinat GPS rumah
     * customer yang tersimpan di foto serah terima kunci.
     *
     * SVG tidak diterima (lihat Berkas::ATURAN_GAMBAR).
     */
    public const ATURAN = ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:min_width=200,min_height=200,max_width=9000,max_height=9000'];

    /** Banyaknya foto sekali unggah. */
    public const MAKS_SEKALI = 12;

    private const CONTOH = '#^contoh/(propertia|crocolie)/[a-z0-9-]+\.(jpg|png|webp)$#';

    /**
     * Simpan satu unggahan ke disk tertutup.
     *
     * @return array{foto: string, lebar: ?int, tinggi: ?int}|null
     */
    public static function simpan(UploadedFile $f, string $folder): ?array
    {
        $ukuran = @getimagesize($f->getRealPath()) ?: [null, null];
        $jalur = Berkas::simpan($f, $folder);

        return $jalur === null ? null : ['foto' => $jalur, 'lebar' => $ukuran[0], 'tinggi' => $ukuran[1]];
    }

    /** Alamat foto satu baris; null bila barisnya tidak berfoto. */
    public static function url(Model $baris, string $jenis): ?string
    {
        $jalur = (string) $baris->getAttribute('foto');
        if ($jalur === '') return null;
        if (str_starts_with($jalur, 'contoh/')) return preg_match(self::CONTOH, $jalur) ? asset($jalur) : null;

        return Berkas::url($baris, $jenis);
    }

    /** Buang berkas foto; gambar contoh statis tidak pernah dihapus. */
    public static function buang(?string $jalur): void
    {
        if ($jalur && !str_starts_with($jalur, 'contoh/')) Berkas::buang($jalur);
    }

    public static function contoh(string $aplikasi, string $nama): string
    {
        return "contoh/$aplikasi/$nama";
    }
}
