<?php

namespace App\Http\Controllers\Mohis;

use App\Models\Mohis\{Observasi as Obs, Pajanan, Pekerja, Pemeriksaan, Setelan, Skor};
use App\Support\Mohis\{Hasil, Katalog, Privasi, Registri};
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;

/**
 * Surveilans pajanan — dari hasil ukur lingkungan kerja ke program
 * pemeriksaan kesehatan.
 *
 * Matriks SEG × agen memakai hasil ukur TERAKHIR tiap pasangan; rasio
 * ≥ 0,5 NAB (action level) mendaftarkan SEG ke program surveilansnya.
 * Cakupan dihitung dari uji yang benar-benar tercatat di MOHIS dalam
 * interval MCU. Jumlah temuan klinis per SEG mengikuti dua lapis
 * supresi App\Support\Mohis\Privasi: SEG kecil disembunyikan untuk
 * semua orang, sel kecil disamarkan bagi peran non-klinis.
 */
class SurveilansController extends BasisMohis
{
    public const ACTION = 0.5;

    /** Hasil ukur mewakili SEG-nya selama 12 bulan (lazimnya pengukuran ulang tahunan). */
    public const BERLAKU_UKUR = 12;

    public const KELAS = [
        'aman' => 'Di bawah action level (< 50 % NAB)',
        'waspada' => 'Action level (50–100 % NAB)',
        'lampau' => 'Melampaui NAB (> 100 %)',
    ];

    /**
     * Program surveilans: agen pemicu (null = berdasarkan jabatan
     * safety-critical), uji yang dihitung, dan kriteria temuan.
     */
    public const PROGRAM = [
        'pendengaran' => ['label' => 'Konservasi pendengaran', 'agen' => ['Bising'], 'uji' => 'Audiometri',
            'kriteria' => 'STS OSHA, peringatan dini NIOSH, notch 4 kHz, atau ambang 4 kHz > 25 dB HL'],
        'pernapasan' => ['label' => 'Surveilans pernapasan', 'agen' => ['Debu respirabel', 'Silika kristalin'], 'uji' => 'Spirometri',
            'kriteria' => 'Obstruksi, PRISm, atau FVC rendah menurut z-score (ATS/ERS 2022)'],
        'kelelahan' => ['label' => 'Kelelahan & gangguan tidur', 'agen' => null, 'uji' => 'STOP-BANG / ESS',
            'kriteria' => 'STOP-BANG ≥ 5 atau ESS ≥ 11 pada jabatan safety-critical'],
    ];

    public function index(Request $request)
    {
        $this->wajib($request, 'pajanan');
        $c = $this->perusahaanAktif($request);
        $s = Setelan::untuk($c);
        $klinis = $this->boleh('klinis');
        $ambang = Privasi::ambang($s);
        $bulan = in_array((int) $request->query('bulan'), [12, 24, 36], true) ? (int) $request->query('bulan') : 24;
        $dept = $this->teksKueri($request, 'departemen');

        /* toImmutable(): Waktu::kini() mengembalikan Carbon yang dapat
           berubah — tanpa ini pengurangan pertama ikut menggeser batas
           uji, dan uji 36 bulan lalu terhitung masih dalam interval. */
        $hari = Waktu::kini()->toImmutable();
        $batasUkur = $hari->subMonthsNoOverflow($bulan)->toDateString();
        $batasUji = $hari->subMonthsNoOverflow($s->interval_mcu_bulan)->toDateString();

        /* Tren membutuhkan BERLAKU_UKUR bulan sebelum periode supaya bulan
           pertamanya sudah memuat hasil ukur terakhir setiap SEG. Diambil
           dari yang TERBARU agar batas baris tidak membuang data terkini. */
        $batasTren = $hari->subMonthsNoOverflow($bulan + self::BERLAKU_UKUR)->toDateString();
        $ukurLuas = Pajanan::query()->when($c, fn ($q) => $q->where('company_id', $c))->where('tanggal', '>=', $batasTren)
            ->when($dept, fn ($q) => $q->where('departemen', $dept))
            ->orderByDesc('tanggal')->orderByDesc('id')->limit(30000)
            ->get(['id', 'tanggal', 'seg', 'departemen', 'lokasi', 'agen', 'nilai', 'satuan', 'nab', 'rasio'])
            ->reverse()->values();
        $ukur = $ukurLuas->filter(fn ($u) => $u->tanggal !== null && $u->tanggal->toDateString() >= $batasUkur)->values();

        $pekerja = Pekerja::query()->when($c, fn ($q) => $q->where('company_id', $c))->where('status', 'Aktif')
            ->when($dept, fn ($q) => $q->where('departemen', $dept))
            ->get(['id', 'kode', 'nama', 'seg', 'departemen', 'kritis']);

        $matriks = $this->matriks($ukur, $pekerja);
        $program = $this->program($matriks, $pekerja, $batasUji, $ambang, $klinis);
        $terdaftar = collect($program)->flatMap(fn ($p) => $p['_id'])->unique()->count();
        $program = array_map(fn ($p) => array_diff_key($p, ['_id' => true]), $program);

        $sel = collect($matriks)->flatMap(fn ($r) => array_values($r['agen']));

        return Inertia::render('Mohis/Surveilans', $this->bersama($request, $c) + [
            'matriks' => $matriks,
            'program' => $program,
            'tren' => $this->tren($ukurLuas, $hari->subMonthsNoOverflow($bulan - 1)->startOfMonth(), $hari),
            'ringkas' => [
                'ukur' => $ukur->count(),
                'seg' => count($matriks),
                'lampau' => $sel->where('kelas', 'lampau')->count(),
                'waspada' => $sel->where('kelas', 'waspada')->count(),
                'pekerja' => $pekerja->count(),
                'tanpa_seg' => $pekerja->filter(fn ($w) => trim((string) $w->seg) === '')->count(),
                'terdaftar' => $terdaftar,
            ],
            'agen' => Katalog::AGEN,
            'labelKelas' => self::KELAS,
            'saring' => ['bulan' => $bulan, 'departemen' => $dept],
            'departemenOpsi' => Pekerja::query()->when($c, fn ($q) => $q->where('company_id', $c))->whereNotNull('departemen')
                ->distinct()->orderBy('departemen')->limit(200)->pluck('departemen'),
            'batasUji' => $batasUji,
            'interval' => $s->interval_mcu_bulan,
            'ambang' => $ambang,
            'klinis' => $klinis,
        ]);
    }

    private static function kunciSeg(?string $seg): string
    {
        return mb_strtolower(trim((string) $seg));
    }

    public static function kelas(?float $rasio): ?string
    {
        if ($rasio === null) return null;

        return $rasio > 1 ? 'lampau' : ($rasio >= self::ACTION ? 'waspada' : 'aman');
    }

    /** SEG × agen dari hasil ukur terakhir tiap pasangan. */
    private function matriks(Collection $ukur, Collection $pekerja): array
    {
        $anggota = $pekerja->groupBy(fn ($w) => self::kunciSeg($w->seg));
        $hasil = [];

        foreach ($ukur->filter(fn ($u) => self::kunciSeg($u->seg) !== '')->groupBy(fn ($u) => self::kunciSeg($u->seg)) as $kunci => $daftar) {
            $akhir = $daftar->last();
            $agen = [];
            foreach ($daftar->groupBy('agen') as $a => $baris) {
                // Terakhir menurut tanggal; bila satu tanggal punya beberapa titik ukur, yang tertinggi.
                $tgl = $baris->max(fn ($u) => $u->tanggal?->toDateString());
                $kini = $baris->filter(fn ($u) => $u->tanggal?->toDateString() === $tgl)->sortByDesc('rasio')->first();
                $agen[$a] = [
                    'rasio' => $kini->rasio, 'nilai' => $kini->nilai, 'satuan' => $kini->satuan, 'nab' => $kini->nab,
                    'tanggal' => $tgl, 'lokasi' => $kini->lokasi, 'n' => $baris->count(),
                    'maks' => $baris->max('rasio'), 'kelas' => self::kelas($kini->rasio),
                    'seri' => $baris->map(fn ($u) => ['t' => $u->tanggal?->toDateString(), 'r' => $u->rasio])->values()->all(),
                ];
            }
            $w = $anggota->get($kunci, collect());
            $hasil[] = [
                'kunci' => $kunci, 'seg' => trim((string) $akhir->seg),
                'departemen' => $daftar->pluck('departemen')->filter()->unique()->values()->all(),
                'pekerja' => $w->count(), 'agen' => $agen,
                'terburuk' => collect($agen)->max('rasio'),
            ];
        }

        usort($hasil, fn ($a, $b) => [$b['terburuk'] ?? -1, $a['seg']] <=> [$a['terburuk'] ?? -1, $b['seg']]);

        return $hasil;
    }

    /**
     * Tren bulanan per agen: keadaan pajanan yang DIKETAHUI pada akhir
     * tiap bulan — hasil ukur terakhir setiap SEG yang belum lewat
     * BERLAKU_UKUR bulan (aturan pilihnya sama dengan matriks: tanggal
     * terakhir, lalu titik tertinggi pada tanggal itu). `maks` = SEG
     * terburuk, `rata` = rata-rata antar-SEG, `n` = SEG yang terwakili,
     * `baru` = titik ukur yang diambil pada bulan itu.
     *
     * Bukan maks dari ukuran yang kebetulan diambil bulan itu: jadwal
     * ukur bergilir (crusher bulan pertama kuartal, workshop bulan
     * kedua, dst.) membuat deret semacam itu naik-turun seperti gergaji,
     * dan bulan tanpa ukur di area bising tampak "aman".
     */
    private function tren(Collection $ukur, \Carbon\CarbonImmutable $dari, \Carbon\CarbonImmutable $sampai): array
    {
        $bulan = [];
        for ($b = $dari->startOfMonth(); $b->lessThanOrEqualTo($sampai); $b = $b->addMonthNoOverflow()) {
            $bulan[] = $b;
        }

        $hasil = [];
        $sah = $ukur->filter(fn ($u) => $u->tanggal !== null && $u->rasio !== null && self::kunciSeg($u->seg) !== '');
        foreach ($sah->groupBy('agen') as $a => $baris) {
            // Per SEG: [tanggal => rasio tertinggi pada tanggal itu], urut naik.
            $seg = $baris->groupBy(fn ($u) => self::kunciSeg($u->seg))->map(function ($g) {
                $t = [];
                foreach ($g as $u) {
                    $k = $u->tanggal->toDateString();
                    $t[$k] = max($t[$k] ?? -INF, (float) $u->rasio);
                }
                ksort($t);

                return $t;
            });
            $baruPerBulan = $baris->countBy(fn ($u) => $u->tanggal->format('Y-m'));

            $titik = [];
            foreach ($bulan as $b) {
                $akhir = $b->endOfMonth()->toDateString();
                $kedaluwarsa = $b->endOfMonth()->subMonthsNoOverflow(self::BERLAKU_UKUR)->toDateString();
                $nilai = [];
                foreach ($seg as $t) {
                    $kini = null;
                    foreach ($t as $tgl => $r) {
                        if ($tgl > $akhir) break;
                        $kini = $tgl > $kedaluwarsa ? $r : null;
                    }
                    if ($kini !== null) $nilai[] = $kini;
                }
                if (!$nilai) continue;
                $kode = $b->format('Y-m');
                $titik[] = ['bulan' => $kode, 'maks' => round(max($nilai), 3), 'rata' => round(array_sum($nilai) / count($nilai), 3),
                    'n' => count($nilai), 'baru' => (int) ($baruPerBulan[$kode] ?? 0)];
            }
            if ($titik) $hasil[] = ['agen' => $a, 'titik' => $titik];
        }

        return $hasil;
    }

    /**
     * Pendaftaran, cakupan uji dalam interval MCU, dan temuan per SEG
     * untuk tiap program.
     */
    private function program(array $matriks, Collection $pekerja, string $batasUji, int $ambang, bool $klinis): array
    {
        $daftar = [];
        foreach (self::PROGRAM as $kunci => $def) {
            if ($def['agen'] === null) {
                $w = $pekerja->filter(fn ($p) => $p->kritis === 'Ya');
                $daftar[$kunci] = ['seg' => $w->groupBy(fn ($p) => trim((string) $p->seg) !== '' ? self::kunciSeg($p->seg) : '—')
                    ->map(fn ($g, $k) => ['kunci' => $k, 'seg' => $k === '—' ? 'Tanpa SEG' : trim((string) $g->first()->seg), 'pemicu' => 'Safety-critical', 'rasio' => null, 'anggota' => $g])->values()];
                continue;
            }
            $seg = collect($matriks)->map(function ($r) use ($def, $pekerja) {
                $pemicu = collect($def['agen'])->map(fn ($a) => isset($r['agen'][$a]) ? ['agen' => $a, 'rasio' => $r['agen'][$a]['rasio']] : null)
                    ->filter(fn ($x) => $x && $x['rasio'] !== null && $x['rasio'] >= self::ACTION)->sortByDesc('rasio')->first();
                if (!$pemicu) return null;

                return ['kunci' => $r['kunci'], 'seg' => $r['seg'], 'pemicu' => $pemicu['agen'], 'rasio' => $pemicu['rasio'],
                    'anggota' => $pekerja->filter(fn ($p) => self::kunciSeg($p->seg) === $r['kunci'])];
            })->filter()->values();
            $daftar[$kunci] = ['seg' => $seg];
        }

        // Uji dalam interval untuk semua pekerja terdaftar, sekali jalan.
        $id = collect($daftar)->flatMap(fn ($d) => $d['seg']->flatMap(fn ($s) => $s['anggota']->pluck('id')))->unique()->values()->all();
        $uji = $this->uji($id, $batasUji);

        $hasil = [];
        foreach (self::PROGRAM as $kunci => $def) {
            $baris = [];
            $semuaId = [];
            $belum = [];
            foreach ($daftar[$kunci]['seg'] as $s) {
                $n = $s['anggota']->count();
                $diuji = 0;
                $temuan = 0;
                foreach ($s['anggota'] as $w) {
                    $semuaId[] = $w->id;
                    $u = $uji[$w->id][$kunci] ?? null;
                    if ($u) {
                        $diuji++;
                        if ($u['temuan']) $temuan++;
                    } else {
                        $belum[] = ['id' => $w->id, 'kode' => $w->kode, 'nama' => $w->nama, 'seg' => $s['seg'], 'departemen' => $w->departemen];
                    }
                }
                $baris[] = ['kunci' => $s['kunci'], 'seg' => $s['seg'], 'pemicu' => $s['pemicu'], 'rasio' => $s['rasio'],
                    'pekerja' => $n, 'diuji' => $diuji, '_temuan' => $temuan];
            }

            // Lapis 1: SEG kecil (dan supresi sekundernya) disembunyikan untuk siapa pun.
            // Lapis 2: sel temuan kecil disamarkan bagi peran non-klinis, lalu supresi
            // sekunder partisi — total temuan program tampil di sebelahnya.
            $sup = Privasi::kelompok(array_column($baris, 'pekerja', 'kunci'), $ambang);
            $asli = array_column($baris, '_temuan', 'kunci');
            $primer = [];
            foreach ($asli as $k => $v) $primer[$k] = ($sup[$k] ?? false) ? null : Privasi::sel($v, $ambang, $klinis);
            [$temuan, $totalBoleh] = Privasi::partisi($primer, $asli);

            $totalN = array_sum(array_column($baris, 'pekerja'));
            $totalDiuji = array_sum(array_column($baris, 'diuji'));
            $totalTemuan = array_sum($asli);
            foreach ($baris as &$b) {
                $t = $temuan[$b['kunci']] ?? null;
                $b += ['tersupresi' => $sup[$b['kunci']] ?? false, 'temuan' => $t,
                    'temuan_persen' => $t !== null && $b['diuji'] > 0 ? round($t / $b['diuji'] * 100, 1) : null,
                    'cakupan' => $b['pekerja'] > 0 ? round($b['diuji'] / $b['pekerja'] * 100, 1) : null];
                unset($b['_temuan']);
            }
            unset($b);

            $tTotal = ($totalN > 0 && $totalN < $ambang) || !$totalBoleh ? null : Privasi::sel($totalTemuan, $ambang, $klinis);
            usort($belum, fn ($a, $b) => [$a['seg'], $a['nama']] <=> [$b['seg'], $b['nama']]);

            $hasil[] = [
                'kunci' => $kunci, 'label' => $def['label'], 'uji' => $def['uji'], 'kriteria' => $def['kriteria'],
                'agen' => $def['agen'], 'seg' => $baris,
                'terdaftar' => $totalN, 'diuji' => $totalDiuji,
                'cakupan' => $totalN > 0 ? round($totalDiuji / $totalN * 100, 1) : null,
                'temuan' => $tTotal, 'temuan_persen' => $tTotal !== null && $totalDiuji > 0 ? round($tTotal / $totalDiuji * 100, 1) : null,
                'belum' => array_slice($belum, 0, 300), 'belum_n' => count($belum),
                '_id' => array_values(array_unique($semuaId)),
            ];
        }

        return $hasil;
    }

    /**
     * Uji surveilans terakhir per pekerja dalam interval MCU.
     *
     * @return array<int, array<string, array{tanggal: string, temuan: bool}>>
     */
    private function uji(array $idPekerja, string $batas): array
    {
        if ($idPekerja === []) return [];

        $periksa = collect();
        foreach (array_chunk($idPekerja, 500) as $p) {
            $periksa = $periksa->concat(Pemeriksaan::withoutGlobalScopes()->whereIn('pekerja_id', $p)->where('tanggal', '>=', $batas)
                ->get(['id', 'pekerja_id', 'tanggal']));
        }
        if ($periksa->isEmpty()) return [];
        $idPeriksa = $periksa->pluck('id')->all();

        $obs = collect();
        $skor = collect();
        $kodeSkor = ['AUDIO_STS', 'SPIRO', 'STOP_BANG', 'ESS'];
        foreach (array_chunk($idPeriksa, 500) as $p) {
            $obs = $obs->concat(Obs::withoutGlobalScopes()->whereIn('pemeriksaan_id', $p)->where('aktif', true)
                ->where(fn ($q) => $q->where('kode', 'like', 'AUD%')->orWhereIn('kode', ['FEV1_PRED', 'FEV1_Z', 'RASIO_Z', 'FVC_Z', 'FEV1', 'STOP_BANG', 'ESS']))
                ->get(['pemeriksaan_id', 'kode', 'nilai']));
            $skor = $skor->concat(Skor::withoutGlobalScopes()->whereIn('pemeriksaan_id', $p)->whereIn('kode', $kodeSkor)->get(['pemeriksaan_id', 'kode', 'versi', 'status', 'tingkat']));
        }
        $obs = $obs->groupBy('pemeriksaan_id');
        $skor = $skor->filter(fn ($s) => $s->versi === Registri::versi($s->kode))->groupBy('pemeriksaan_id')->map(fn ($g) => $g->keyBy('kode'));

        $hasil = [];
        // Terbaru dahulu: uji yang dihitung adalah yang paling akhir.
        foreach ($periksa->sortBy([['tanggal', 'desc'], ['id', 'desc']]) as $p) {
            $o = $obs->get($p->id, collect())->keyBy('kode');
            $k = $skor->get($p->id, collect());
            $tgl = $p->tanggal->toDateString();

            if (!isset($hasil[$p->pekerja_id]['pendengaran'])
                && $o->keys()->contains(fn ($kode) => $kode !== 'AUD_KALIBRASI' && str_starts_with($kode, 'AUD'))) {
                $sts = $k->get('AUDIO_STS');
                $temuan = ($sts && in_array($sts->status, [Hasil::DIHITUNG, Hasil::BASELINE], true) && (int) $sts->tingkat >= 2)
                    || (($o->get('AUD_4K_MAKS')?->nilai ?? -99) > 25);
                $hasil[$p->pekerja_id]['pendengaran'] = ['tanggal' => $tgl, 'temuan' => $temuan];
            }

            if (!isset($hasil[$p->pekerja_id]['pernapasan']) && $o->keys()->intersect(['FEV1_PRED', 'FEV1_Z', 'RASIO_Z', 'FVC_Z', 'FEV1'])->isNotEmpty()) {
                $sp = $k->get('SPIRO');
                $hasil[$p->pekerja_id]['pernapasan'] = ['tanggal' => $tgl,
                    'temuan' => $sp && $sp->status === Hasil::DIHITUNG && (int) $sp->tingkat >= 2];
            }

            if (!isset($hasil[$p->pekerja_id]['kelelahan']) && ($o->has('STOP_BANG') || $o->has('ESS'))) {
                $sb = $k->get('STOP_BANG');
                $es = $k->get('ESS');
                $hasil[$p->pekerja_id]['kelelahan'] = ['tanggal' => $tgl,
                    'temuan' => ($sb && $sb->status === Hasil::DIHITUNG && (int) $sb->tingkat >= 3) || ($es && $es->status === Hasil::DIHITUNG && (int) $es->tingkat >= 2)];
            }
        }

        return $hasil;
    }
}
