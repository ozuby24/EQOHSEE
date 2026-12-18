<?php

namespace App\Support;

use App\Models\{SmkpAudit, SmkpFinding};

/**
 * Temuan audit tahun sebelumnya sebagai pengingat (port App\Services\Smkp\TemuanLalu
 * DBEST, Desember 2026).
 *
 * Deskripsi temuan audit perusahaan yang sama pada tahun terdekat sebelumnya
 * (SmkpAudit::sebelumnya) ditampilkan di penilaian butir/sub-elemen dan kartu
 * temuan berkode sama pada audit tahun berikutnya — hanya pengingat: tidak
 * mengubah nilai, temuan, maupun isian apa pun. Deskripsi = yang tersimpan,
 * atau deskripsi otomatis PLOR menurut Rencana Audit tahun itu.
 */
final class SmkpTemuanLalu
{
    /**
     * @return array{tahun:?int, judul:string, kode:array<string,list<array>>, semua:list<array>}
     *         item: nomor, kode, jenis, label, status, deskripsi
     */
    public static function peta(SmkpAudit $a): array
    {
        $kosong = ['tahun' => null, 'judul' => '', 'kode' => [], 'semua' => []];
        $lalu = $a->sebelumnya();
        if (!$lalu) return $kosong;
        $daftar = SmkpFinding::withoutGlobalScopes()->where('audit_id', $lalu->id)->get()->sort([SmkpFinding::class, 'banding'])->values();
        $out = ['tahun' => (int) $lalu->tahun, 'judul' => $lalu->namaTampil(), 'kode' => [], 'semua' => []];
        if ($daftar->isEmpty()) return $out;

        $ks = SmkpPlor::konteks($lalu);
        foreach ($daftar as $i => $t) {
            $kode = (string) $t->kode_kriteria;
            $ds = trim((string) $t->deskripsi);
            if ($ds === '') $ds = $t->deskripsiOtomatis(SmkpPlor::frasaLokasi($ks, $kode), SmkpPlor::frasaMetode($ks, $kode));
            $x = [
                'nomor'     => $t->nomorTampil($i + 1),
                'kode'      => $kode,
                'jenis'     => (string) $t->jenis,
                'label'     => $t->labelKategori(),
                'status'    => (string) $t->status,
                'deskripsi' => $ds,
            ];
            $out['kode'][$kode][] = $x;
            $out['semua'][] = $x;
        }

        return $out;
    }
}
