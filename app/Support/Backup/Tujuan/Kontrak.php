<?php

namespace App\Support\Backup\Tujuan;

use App\Models\Backup\Jalan;

interface Kontrak
{
    /**
     * Kirim arsip. Melempar pengecualian bila gagal.
     *
     * @param  callable(int,int):void|null  $kemajuan  (byte terkirim, total)
     * @return array{id:string, ukuran:int, checksum_cocok:?bool}
     */
    public function kirim(Jalan $jalan, string $berkas, ?callable $kemajuan = null): array;

    /** Hapus satu salinan; salinan yang sudah tidak ada dianggap berhasil. */
    public function hapus(string $id): void;

    /** Uji koneksi: tulis lalu hapus sesuatu yang kecil. Mengembalikan pesan singkat. */
    public function uji(): string;

    /** @return array{terpakai:int, batas:?int}|null */
    public function kuota(): ?array;
}
