<?php

namespace App\Models\Mohis\Concerns;

use Illuminate\Support\Carbon;

/**
 * Kolom DATE MOHIS selalu tersimpan sebagai 'Y-m-d'.
 *
 * Cast 'date:Y-m-d' hanya mengatur BACAAN. Objek Carbon yang diisikan
 * tersimpan apa adanya oleh SQLite sebagai '2026-11-11 00:00:00' —
 * bahkan beserta jamnya bila berasal dari now() — sehingga
 * where('tanggal', '2026-11-11') dan perbandingan "pemeriksaan
 * sebelumnya" diam-diam meleset. Di sini setiap isian, teks atau
 * Carbon, dirapikan menjadi tanggal murni sebelum disimpan.
 *
 * Kelas pemakai menyebut kolomnya di konstanta TANGGAL.
 */
trait TanggalMurni
{
    public function setAttribute($key, $value)
    {
        if ($value !== null && $value !== '' && in_array($key, static::TANGGAL, true)) {
            $value = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : Carbon::parse((string) $value)->toDateString();
        }

        return parent::setAttribute($key, $value);
    }
}
