<?php

namespace App\Support;

/**
 * Identitas penjual yang dicetak di kop dokumen: kwitansi dan surat penawaran.
 *
 * Satu sumber supaya kedua dokumen menampilkan kontak yang sama persis.
 * Kop kwitansi yang menyebut nomor WhatsApp berbeda dari kop surat
 * penawaran membuat pembeli bertanya mana yang benar.
 *
 * Kontak datang dari konfigurasi server (config/pembelian.php, dapat ditimpa
 * lewat .env); alamat dari Pengaturan surat penawaran dan kosong sampai
 * pemiliknya mengisi. Yang kosong tidak dicetak, bukan dicetak sebagai
 * baris kosong.
 */
final class KopSurat
{
    /**
     * @return array{nama:string, situs:string, email:?string, whatsapp:?string, alamat:?string}
     */
    public static function penjual(): array
    {
        $kontak = (array) config('pembelian.kontak', []);
        $alamat = trim((string) (PengaturanPenawaran::semua()['alamat'] ?? ''));

        return [
            'nama'     => 'EQOHSEE',
            'situs'    => preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/')),
            'email'    => filled($kontak['email'] ?? null) ? (string) $kontak['email'] : null,
            'whatsapp' => Ekspor::nomorWa($kontak['whatsapp'] ?? null),
            /* Beberapa baris alamat menjadi satu baris: kop punya tinggi pasti. */
            'alamat'   => $alamat !== '' ? trim((string) preg_replace('/\s*\R\s*/', ', ', $alamat)) : null,
        ];
    }

    /**
     * Penandatangan dokumen EQOHSEE: surat penawaran dan faktur, dari satu sumber.
     *
     * Nama dan jabatan dibaca dari Pengaturan surat penawaran; bawaannya
     * "Eqohsee" dan "Developer", pemilik tanda tangan yang dibubuhkan sistem.
     * `otomatis` menyalakan stempel dan tanda tangan itu. Dimatikan, surat
     * mencetak ruang kosong untuk tanda tangan basah, dan faktur kembali
     * tanpa tanda tangan.
     *
     * `gambar` adalah alamat gambar tanda tangan untuk dokumen ini, atau null
     * bila tanda tangan otomatis mati atau berkasnya belum ada di server. Berkas
     * tanda tangan tidak lagi berada di public/: ia disajikan lewat rute yang
     * memeriksa hak pembacanya (lihat TandaTanganController).
     *
     * @return array{nama:?string, jabatan:?string, otomatis:bool, gambar:?string}
     */
    public static function penandatangan(?string $gambarUrl = null): array
    {
        $set = PengaturanPenawaran::semua();
        $nama = trim($set['penandatangan_nama']);
        $jabatan = trim($set['penandatangan_jabatan']);

        $otomatis = PengaturanPenawaran::aktif($set, 'ttd_otomatis');

        return [
            'nama'     => $nama !== '' ? $nama : null,
            'jabatan'  => $jabatan !== '' ? $jabatan : null,
            'otomatis' => $otomatis,
            'gambar'   => $otomatis && $gambarUrl !== null && is_file(self::berkasTandaTangan()) ? $gambarUrl : null,
        ];
    }

    /**
     * Letak berkas gambar tanda tangan di server.
     *
     * Di storage/app/private, bukan public/: tanda tangan tidak boleh dapat
     * diunduh siapa pun dari alamat tetap, dan folder ini tidak ikut ke git
     * (storage/app/private/.gitignore). Berkasnya diletakkan sekali di server
     * dengan tangan; lihat PASANG.md.
     */
    public static function berkasTandaTangan(): string
    {
        /* Dapat ditimpa lewat konfigurasi, terutama untuk uji: uji tidak boleh menyentuh berkas asli. */
        return (string) (config('pembelian.berkas_ttd') ?: storage_path('app/private/tanda-tangan/ttd-eqohsee.png'));
    }

    /**
     * Satu baris kecil di kaki setiap halaman. Null bila pemiliknya tidak
     * menulisnya: halaman cetak lalu memakai baris kontak.
     */
    public static function catatanKaki(): ?string
    {
        $teks = trim((string) (PengaturanPenawaran::semua()['catatan_kaki'] ?? ''));

        return $teks !== '' ? $teks : null;
    }
}
