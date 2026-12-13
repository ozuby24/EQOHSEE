<?php

namespace App\Support\Studio;

use App\Models\Company;
use App\Support\Nomor;
use Illuminate\Support\Facades\DB;

/**
 * Nomor dokumen Studio: JENIS/PERUSAHAAN/DEPARTEMEN/URUT, mis.
 * SOP/CAM/OHSE/004 — bentuk yang sama dengan App\Support\Nomor, dengan
 * singkatan jenis Studio (SOP, IK, IBPR, JSEA).
 *
 * Urutannya dihitung dari draf Studio DAN register dokumen perusahaan,
 * supaya SOP yang didaftarkan manual di register tidak mendapat nomor
 * kembar dari Studio. Revisi memakai nomor yang sama dengan terbitan
 * sebelumnya; nomor baru hanya untuk dokumen baru.
 */
final class Penomoran
{
    public static function berikut(string $jenis, ?Company $c): string
    {
        $pt = Nomor::perusahaan($c) ?: (trim((string) ($c?->code ?? '')) ?: 'DOK');
        $awalan = sprintf('%s/%s/%s/', Template::jenis($jenis)['kode'], strtoupper($pt), Nomor::departemen($c));

        $terpakai = DB::table('studio_dokumen')->where('company_id', $c?->id)->where('kode', 'like', $awalan.'%')->pluck('kode')
            ->merge(DB::table('documents')->where('company_id', $c?->id)->where('kode', 'like', $awalan.'%')->pluck('kode'));

        $tertinggi = 0;
        foreach ($terpakai as $n) {
            if (preg_match('#/(\d+)$#', (string) $n, $m)) $tertinggi = max($tertinggi, (int) $m[1]);
        }

        return $awalan.sprintf('%03d', $tertinggi + 1);
    }
}
