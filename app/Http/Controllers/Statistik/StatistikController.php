<?php

namespace App\Http\Controllers\Statistik;

use App\Models\Statistik as S;
use App\Support\Statistik\{Kepatuhan, Mesin, Regulasi};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;

/**
 * OHSEC Statistik — dasbor eksekutif dan register katalog (perusahaan,
 * area, target RKAB, program leading, MCU, kompetensi).
 *
 * Halaman bernalar lain dipisah per kelompok: ManpowerController,
 * KeselamatanController, KesehatanController, KepatuhanController.
 */
class StatistikController extends BasisStatistik
{
    protected function olah(string $modul, array $data, ?Model $lama, ?int $c): array
    {
        return match ($modul) {
            'program' => [...$data, 'capaian' => ($data['rencana'] ?? 0) > 0 ? (int) round(($data['realisasi'] ?? 0) / $data['rencana'] * 100) : null],
            'mcu' => [...$data, 'berlaku_sampai' => ($data['berlaku_sampai'] ?? null)
                ?: CarbonImmutable::parse($data['tanggal'])->addYear()->subDay()->toDateString()],
            default => $data,
        };
    }

    protected function saran(string $nama, ?int $c): Collection
    {
        return match ($nama) {
            'perusahaan' => self::namaPerusahaan_($c),
            'site' => $this->kueri(S\Area::class, $c)->whereNotNull('site')->distinct()->pluck('site'),
            default => collect(),
        };
    }

    /** Nama perusahaan yang dikenal: register, akun perusahaan, dan pelapor jam kerja. */
    public static function namaPerusahaan_(?int $c): Collection
    {
        $l = \App\Support\Statistik\Lingkup::untuk($c);

        return $l->model(S\Perusahaan::class)->pluck('nama')
            ->merge($l->tabel('stat_manpower')->where('perusahaan', '!=', '')->distinct()->pluck('perusahaan'))
            ->merge(array_values($l->ids === null ? [] : $l->namaAkun()))
            ->map(fn ($v) => trim((string) $v))->filter()->unique()->sort()->values();
    }

    /* ═══════════ dasbor ═══════════ */

    public function index(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        $m = Mesin::untuk($c);
        $bulan = $this->bulanDiminta($request);
        $tahun = substr($bulan, 0, 4);
        $seri = $m->rentang($tahun.'-01', $bulan);
        $ytd = Mesin::akumulasi($seri);
        $kini = $seri[$bulan];

        // FR/SR kumulatif tahun berjalan per bulan.
        $jam = 0; $kasus = 0; $hari = 0; $frKum = []; $srKum = [];
        foreach ($seri as $b) {
            $jam += $b['jam']; $kasus += $b['jumlah_kasus']; $hari += $b['hari_sr'];
            $frKum[] = Regulasi::fr($kasus, $jam);
            $srKum[] = Regulasi::sr($hari, $jam);
        }

        $target = $this->kueri(S\Target::class, $c)->where('tahun', (int) $tahun)
            ->orderByRaw("CASE WHEN perusahaan IS NULL OR perusahaan = '' THEN 0 ELSE 1 END")->first();

        // Per perusahaan, tahun berjalan.
        $per = [];
        foreach ($seri as $b) {
            foreach ($b['per_perusahaan'] ?? [] as $n => $p) {
                $per[$n] ??= ['nama' => $n, 'jam' => 0, 'kasus' => 0, 'hari' => 0];
                $per[$n]['jam'] += $p['jam']; $per[$n]['kasus'] += $p['kasus']; $per[$n]['hari'] += $p['hari'];
            }
        }
        $per = collect($per)->map(fn ($p) => $p + ['fr' => Regulasi::fr($p['kasus'], $p['jam']), 'sr' => Regulasi::sr($p['hari'], $p['jam'])])
            ->sortByDesc('jam')->values()->all();

        $capa = $m->capa();
        $sla = Kepatuhan::untuk($c);
        $butir = $sla->butir();
        $rapor = $sla->rapor($bulan);
        [$awalTahun] = Regulasi::bulan($tahun.'-01');
        [, $akhirBulan] = Regulasi::bulan($bulan);
        $insiden = $m->insiden($awalTahun->toDateString(), $akhirBulan->toDateString());

        return Inertia::render('Statistik/Dasbor', $this->bersama($request, $c) + [
            'judul' => 'OHSEC Statistik', 'subjudul' => 'Statistik keselamatan, kesehatan kerja, dan kepatuhan pertambangan.',
            'bulan' => $bulan,
            'dasbor' => [
                'aman' => $m->aman(),
                'kini' => $kini, 'ytd' => $ytd, 'gabungan' => $m->l->gabungan(),
                'seri' => [
                    'label' => array_map(fn ($b) => CarbonImmutable::createFromFormat('!Y-m', $b)->translatedFormat('M'), array_keys($seri)),
                    'fr' => array_column($seri, 'fr'), 'sr' => array_column($seri, 'sr'), 'fr_kum' => $frKum, 'sr_kum' => $srKum,
                    'jam' => array_column($seri, 'jam'), 'kasus' => array_column($seri, 'jumlah_kasus'),
                    // array_map menjaga kunci 'YYYY-MM' → terkirim sebagai objek, bukan larik; grafik butuh larik.
                    ...collect(['cmr', 'mfr', 'ssr', 'asr', 'fr_pak'])->mapWithKeys(fn ($k) => [$k => array_values(array_map(fn ($b) => $b['kesehatan'][$k], $seri))])->all(),
                ],
                'target' => $target ? ['fr' => $target->fr_maks, 'sr' => $target->sr_maks, 'kecelakaan' => $target->kecelakaan_maks,
                    'jam' => $target->jam_kerja, 'anggaran' => $target->anggaran_kp, 'realisasi' => $target->realisasi_kp] : null,
                'piramida' => collect(Mesin::KATEGORI)->map(fn ($l, $k) => ['kunci' => $k, 'label' => $l, 'nilai' => $ytd['piramida'][$k] ?? 0])->values()->all(),
                'pareto' => $m->pareto($awalTahun->toDateString(), $akhirBulan->toDateString())->take(8)->values()->all(),
                'capa' => [
                    'total' => $capa->count(), 'terbuka' => $capa->where('selesai', false)->count(),
                    'terlambat' => $capa->filter(fn ($d) => !$d->selesai && $d->lewat_hari > 0)->count(),
                    'kritis' => $capa->filter(fn ($d) => $d->kritis && $d->lewat_hari > Regulasi::CAPA_KRITIS_HARI)->count(),
                    'tepat' => ($dinilai = $capa->filter(fn ($d) => $d->selesai || $d->terlambat))->count()
                        ? round($dinilai->filter(fn ($d) => $d->selesai && !$d->terlambat)->count() / $dinilai->count() * 100, 1) : null,
                ],
                'sla' => [
                    'merah' => collect($butir)->where('nada', 'merah')->count(), 'emas' => collect($butir)->where('nada', 'emas')->count(),
                    'biru' => collect($butir)->where('nada', 'biru')->count(), 'butir' => array_slice($butir, 0, 6),
                ],
                'rapor' => array_slice($rapor, 0, 6),
                'perusahaan' => $per,
                'area' => $insiden->groupBy(fn ($i) => $i->s_area ?: ($i->lokasi_area ?: ($i->lokasi ?: 'Tanpa area')))
                    ->map(fn ($g, $a) => ['label' => (string) $a, 'nilai' => $g->count()])->sortByDesc('nilai')->take(8)->values()->all(),
                'menunggu' => $m->l->tabel('stat_manpower')->whereIn('status', [S\Manpower::DIAJUKAN, S\Manpower::DIVERIFIKASI])->count(),
            ],
            'izin' => $this->hak(),
        ]);
    }
}
