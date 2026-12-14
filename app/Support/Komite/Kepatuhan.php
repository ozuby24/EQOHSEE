<?php

namespace App\Support\Komite;

use App\Models\Hr\Regu;
use App\Models\Komite\{Anggota, Hadir, Keputusan, P5m, Rapat};
use App\Models\TindakLanjut;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Hitungan partisipasi Komite KP & P5M.
 *
 * Kepatuhan P5M satu regu = hari kerjanya yang punya P5M dibagi hari
 * kerjanya. Hari kerja dibaca dari pola roster HRIS bila regu punya pola;
 * tanpa pola, Senin sampai Sabtu. Hari yang belum lewat tidak dihitung.
 */
final class Kepatuhan
{
    /** Satu tindak lanjut untuk keputusan rapat atau masukan P5M. */
    public static function tindakLanjut(?int $companyId, ?User $u, string $judul, ?string $uraian, string $prioritas, ?string $pj, ?Carbon $target, $sumber): TindakLanjut
    {
        return TindakLanjut::create([
            'company_id' => $companyId, 'user_id' => $u?->id,
            'sumber_type' => $sumber ? $sumber::class : null, 'sumber_id' => $sumber?->id,
            'modul' => Katalog::MODUL, 'judul' => mb_substr($judul, 0, 250),
            'kategori' => $sumber instanceof Keputusan ? 'Keputusan rapat komite' : 'Masukan P5M',
            'prioritas' => in_array($prioritas, TindakLanjut::PRIORITAS, true) ? $prioritas : 'sedang',
            'status' => 'rencana', 'penanggung_jawab' => $pj,
            'target_selesai' => ($target ?? now()->addDays(14))->toDateString(),
            'uraian' => $uraian,
        ]);
    }

    /** Lebih dari separuh anggota komite aktif hadir. */
    public static function kuorum(Rapat $r): ?bool
    {
        $aktif = Anggota::query()->aktif()->count();
        if ($aktif === 0) return null;

        $hadir = Hadir::query()->where('rapat_id', $r->id)->where('hadir', true)->whereNotNull('anggota_id')->count();

        return $hadir * 2 > $aktif;
    }

    /** Hari kerja regu dalam rentang, sampai hari ini. @return list<string> tanggal Y-m-d */
    public static function hariKerja(?Regu $regu, Carbon $dari, Carbon $sampai): array
    {
        $akhir = $sampai->copy()->min(now()->startOfDay());
        $hari = [];

        for ($d = $dari->copy()->startOfDay(); $d->lte($akhir); $d->addDay()) {
            $kerja = $regu && $regu->pola ? $regu->bekerjaPada($d->copy()) : $d->dayOfWeekIso <= 6;
            if ($kerja) $hari[] = $d->toDateString();
        }

        return $hari;
    }

    /**
     * Kepatuhan P5M per regu aktif pada satu bulan.
     *
     * @return list<array{id:int,nama:string,hariKerja:int,hariP5m:int,persen:?int}>
     */
    public static function perRegu(Carbon $bulan): array
    {
        $dari = $bulan->copy()->startOfMonth();
        $sampai = $bulan->copy()->endOfMonth();

        $p5m = P5m::query()->whereNotNull('regu_id')
            ->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->get(['regu_id', 'tanggal'])
            ->groupBy('regu_id')
            ->map(fn ($g) => $g->map(fn ($p) => $p->tanggal->toDateString())->unique()->values()->all());

        $keluar = [];
        foreach (Regu::query()->with('pola')->where('aktif', true)->orderBy('nama')->get() as $regu) {
            $kerja = self::hariKerja($regu, $dari, $sampai);
            $ada = array_values(array_intersect($kerja, $p5m[$regu->id] ?? []));
            $keluar[] = [
                'id' => $regu->id, 'nama' => $regu->nama,
                'hariKerja' => count($kerja), 'hariP5m' => count($ada),
                'persen' => count($kerja) ? (int) round(count($ada) / count($kerja) * 100) : null,
            ];
        }

        return $keluar;
    }

    /** Angka dasbor. @return array<string,mixed> */
    public static function ringkas(?Carbon $kini = null): array
    {
        $kini ??= now();

        $rapatTahun = Rapat::query()->whereYear('rencana_tanggal', $kini->year)->where('status', '!=', Rapat::BATAL)->get();
        $jatuhTempo = $rapatTahun->filter(fn (Rapat $r) => $r->rencana_tanggal->lte($kini));
        $terlaksana = $rapatTahun->whereIn('status', [Rapat::BERLANGSUNG, Rapat::MENUNGGU, Rapat::DISAHKAN])->count();

        $p5mBulan = P5m::query()->whereYear('tanggal', $kini->year)->whereMonth('tanggal', $kini->month)->get(['id', 'jumlah_hadir']);

        $tl = TindakLanjut::query()->where('modul', Katalog::MODUL)->whereIn('status', TindakLanjut::TERBUKA)->get(['id', 'target_selesai']);

        return [
            'rapat' => ['terlaksana' => $terlaksana, 'jatuhTempo' => $jatuhTempo->count(), 'program' => $rapatTahun->count(), 'tahun' => $kini->year],
            'p5m' => ['jumlah' => $p5mBulan->count(), 'hadir' => (int) $p5mBulan->sum('jumlah_hadir')],
            'masukan' => \App\Models\Komite\Masukan::query()->whereHas('p5m', fn ($q) => $q->whereYear('tanggal', $kini->year)->whereMonth('tanggal', $kini->month))->count(),
            'tindakLanjut' => [
                'terbuka' => $tl->count(),
                'terlambat' => $tl->filter(fn ($t) => $t->target_selesai && $t->target_selesai->lt($kini->copy()->startOfDay()))->count(),
            ],
            'anggota' => Anggota::query()->aktif()->count(),
        ];
    }
}
