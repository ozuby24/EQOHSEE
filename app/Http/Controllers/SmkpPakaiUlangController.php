<?php

namespace App\Http\Controllers;

use App\Models\SmkpAudit;
use App\Support\SmkpPakaiUlang;
use Illuminate\Http\{JsonResponse, Request};

/**
 * Pakai audit lain sebagai acuan Tahap I (port DBEST #27). Tidak ada yang
 * tersimpan di sini: isian diterapkan ke formulir Tahap I, diperiksa
 * auditor, lalu tersimpan lewat simpan otomatis seperti isian biasa. Audit
 * sumber dibatasi global scope MilikPerusahaan, jadi audit di luar jangkauan
 * pengguna tidak terdaftar dan dijawab 404.
 */
class SmkpPakaiUlangController extends SmkpController
{
    /* ---------- Daftar audit lain yang Tahap I-nya dapat disalin ---------- */
    public function sumber(Request $request, SmkpAudit $smkp): JsonResponse
    {
        $daftar = SmkpAudit::query()
            ->whereKeyNot($smkp->id)
            ->whereNotNull('permulaan')
            ->orderByRaw('CASE WHEN company_id = ? THEN 0 ELSE 1 END', [$smkp->company_id])
            ->orderByDesc('tahun')->orderByDesc('id')
            ->limit(200)
            ->with('company:id,name')
            ->get()
            ->filter(fn (SmkpAudit $a) => SmkpPakaiUlang::adaIsi($a))
            ->take(50)
            ->values();

        return response()->json([
            'sumber' => $daftar->map(fn (SmkpAudit $a) => $this->ringkas($a, $smkp))->values(),
            'saran'  => SmkpPakaiUlang::terakhir($smkp)?->id,
            'bagian' => $this->bagian(),
        ]);
    }

    /* ---------- Isian Tahap I audit lain, siap diterapkan ---------- */
    public function salin(Request $request, SmkpAudit $smkp, SmkpAudit $sumber): JsonResponse
    {
        abort_if($sumber->is($smkp), 404);
        $sumber->load('company:id,name');

        return response()->json([
            'sumber' => $this->ringkas($sumber, $smkp),
            'isi'    => (object) SmkpPakaiUlang::isiTahap1($sumber, (int) $smkp->tahun),
        ]);
    }

    private function ringkas(SmkpAudit $a, SmkpAudit $tujuan): array
    {
        return [
            'id'             => $a->id,
            'judul'          => $a->namaTampil(),
            'perusahaan'     => $a->company?->name ?? '—',
            'tahun'          => (int) $a->tahun,
            'labelStatus'    => SmkpAudit::STATUS[$a->status] ?? $a->status,
            'samaPerusahaan' => $a->company_id === $tujuan->company_id,
            'isi'            => SmkpPakaiUlang::ringkas($a),
        ];
    }

    private function bagian(): array
    {
        return array_map(fn ($kode, $b) => ['kode' => $kode, 'huruf' => $b[0], 'judul' => $b[1], 'ket' => $b[2]], array_keys(SmkpPakaiUlang::BAGIAN), SmkpPakaiUlang::BAGIAN);
    }
}
