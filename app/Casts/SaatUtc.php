<?php

namespace App\Casts;

use App\Support\Waktu;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Kolom waktu yang DISIMPAN UTC dan DIBACA dalam zona setempat.
 *
 * Untuk waktu yang dicatat sistem: jam pekerja masuk area, gembok
 * dipasang, sirene dibunyikan, kejadian TARP diakui. Kode mengisinya
 * dengan now(), yang UTC, dan itu memang konvensi penyimpanan aplikasi
 * ini (lihat Waktu). Masalahnya ada pada tampilan: dengan cast
 * `datetime`, format('H:i') menampilkan jam UTC, sehingga sirene pukul
 * 11.45 WITA tampil sebagai 03.45.
 *
 * Cast ini mengembalikan nilainya dalam zona setempat, sehingga format()
 * menampilkan jam WITA. Perbandingan dengan now() tidak berubah, sebab
 * Carbon membandingkan saat, bukan angka jam.
 *
 * Saat ditulis, objek waktu dipindah ke UTC (Waktu::kini() pun tersimpan
 * benar), dan untaian tanpa zona dibaca sebagai jam setempat, sama
 * dengan JamSetempat: waktu yang ditulis orang adalah jam setempat.
 *
 * Perhatian untuk kueri: Eloquent mengikat Carbon sebagai angka jam
 * dindingnya tanpa memindah zona. Batas kueri atas kolom ini harus UTC:
 * now(), atau ->copy()->utc() atas nilai yang dibaca dari model.
 */
final class SaatUtc implements CastsAttributes
{
    /** Lihat JamSetempat::$withoutObjectCaching. */
    public bool $withoutObjectCaching = true;

    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        if ($value === null || $value === '') return null;

        return Carbon::parse($value, 'UTC')->setTimezone(Waktu::zona());
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') return null;

        return Waktu::dariIsian($value)->format('Y-m-d H:i:s');
    }
}
