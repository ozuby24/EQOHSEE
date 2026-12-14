<?php

namespace App\Casts;

use App\Support\Waktu;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Kolom waktu yang menyimpan JAM DINDING SETEMPAT, seperti diisi orang.
 *
 * Kolom seperti jam mulai dan selesai izin kerja diisi dari formulir
 * `datetime-local`, yang mengirim "2026-12-14T08:00" tanpa zona: pukul
 * delapan WITA. Sejak awal untaian itu tersimpan apa adanya. Masalahnya
 * ada pada cara membacanya: cast `datetime` membacanya sebagai pukul
 * 08.00 UTC, yaitu pukul 16.00 WITA. Tidak ada galat; yang meleset
 * adalah setiap perbandingan dengan jam sekarang. Izin yang habis pukul
 * 17.00 WITA masih dinyatakan berlaku sampai pukul 01.00 malam, dan uji
 * gas yang baru diambil tampak berumur minus delapan jam.
 *
 * Cast ini membaca kolomnya sebagai jam dinding setempat, sehingga
 * perbandingan dengan now() membandingkan saat yang benar dan format()
 * tetap menampilkan jam yang diisi. Datanya TIDAK dipindah ke UTC:
 * seluruh baris lama memang jam setempat, dan memindahnya berarti
 * menggeser data produksi.
 *
 * Saat ditulis, untaian tanpa zona dibaca sebagai jam setempat; objek
 * waktu (now(), Carbon dari kode) dipindah ke zona setempat dulu.
 *
 * Perhatian untuk kueri: Eloquent mengikat Carbon sebagai angka jam
 * dindingnya tanpa memindah zona. Batas kueri atas kolom ini harus jam
 * setempat: Waktu::kini(), atau nilai yang dibaca dari kolom ini.
 * now() yang UTC meleset delapan jam.
 */
final class JamSetempat implements CastsAttributes
{
    /**
     * Setiap pembacaan memberi objek baru, seperti cast `datetime`.
     * Tanpa ini Eloquent menyimpan objeknya, sehingga `->subHours()`
     * tanpa copy() ikut tersimpan saat modelnya disimpan.
     */
    public bool $withoutObjectCaching = true;

    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        if ($value === null || $value === '') return null;

        return Carbon::parse($value, Waktu::zona());
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') return null;

        return Waktu::isian($value)->format('Y-m-d H:i:s');
    }
}
