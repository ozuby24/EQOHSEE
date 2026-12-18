<?php

namespace App\Support;

use App\Models\{SmkpAudit, SmkpFinding};

/**
 * Temuan audit tahun sebelumnya sebagai pengingat (port DBEST #51).
 *
 * Temuan audit perusahaan yang sama pada tahun sebelumnya yang terdekat
 * ditampilkan di halaman Temuan (daftar di atas dan kartu temuan berkode
 * sama) dan di penilaian butir. Hanya pengingat: tidak mengubah nilai,
 * temuan, maupun isian apa pun.
 */
class SmkpTemuanLalu
{
    /**
     * Audit perusahaan yang sama dengan tahun terdekat sebelum audit ini:
     * lingkup sama; audit grup menurut nama perusahaannya, selain itu
     * menurut company_id. null bila tidak ada.
     */
    public static function sebelumnya(SmkpAudit $a): ?SmkpAudit
    {
        $tahun = (int) $a->tahun;
        if ($tahun <= 0) return null;

        $q = SmkpAudit::query()->whereKeyNot($a->getKey())->where('tahun', '<', $tahun)
            ->where('company_id', $a->company_id);
        if ($a->grup()) {
            $q->where('lingkup', SmkpAudit::LINGKUP_GRUP)->where('perusahaan_luar', (string) $a->perusahaan_luar);
        } else {
            $q->where(fn ($w) => $w->whereNull('lingkup')->orWhere('lingkup', '<>', SmkpAudit::LINGKUP_GRUP));
        }

        return $q->orderByDesc('tahun')->orderByDesc('id')->first();
    }

    /**
     * @return array{tahun: ?int, semua: list<array{nomor:string, kode:string, jenis:string, label:string, status:string, deskripsi:string}>}
     */
    public static function peta(SmkpAudit $a): array
    {
        $lalu = self::sebelumnya($a);
        if (!$lalu) return ['tahun' => null, 'semua' => []];

        $daftar = $lalu->findings()->get()->sort([SmkpFinding::class, 'banding'])->values();
        $semua = $daftar->map(function (SmkpFinding $t, int $i) {
            $kode = (string) $t->kode_kriteria;
            $ds = trim($t->deskripsiTersimpan()) ?: Smkp::deskripsiTemuan($kode, $t->uraian, $t->bukti, $t->lokasi);

            return [
                'nomor'     => $t->nomorTampil($i + 1),
                'kode'      => $kode,
                'jenis'     => (string) $t->jenis,
                'label'     => $t->labelKategori(),
                'status'    => (string) $t->status,
                'deskripsi' => mb_substr(trim($ds), 0, 600),
            ];
        })->values()->all();

        return ['tahun' => (int) $lalu->tahun, 'semua' => $semua];
    }
}
