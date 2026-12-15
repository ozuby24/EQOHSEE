<?php

namespace App\Http\Controllers;

use App\Models\Pjp;
use App\Models\PjpKontrak;
use App\Models\PjpKontrakEvaluasi;
use App\Models\PjpKontrakInspeksi;
use App\Models\PjpKontrakKinerja;
use App\Models\TindakLanjut;
use App\Support\Csms;
use App\Support\CsmsPantau;
use App\Support\PeringatanCsms;
use App\Support\Statistik\Regulasi;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;

/**
 * Dasbor kinerja K3 kontraktor (CSMS tahap B, Update 80): jam kerja,
 * kecelakaan, FR dan SR seluruh kontraktor dalam setahun, hasil inspeksi
 * lapangan, ketepatan laporan bulanan, tindak lanjut temuan, dan evaluasi
 * akhir per PJP.
 *
 * FR dan SR memakai rumus yang sama dengan OHSEC Statistik
 * (App\Support\Statistik\Regulasi), sehingga angkanya dapat dibandingkan
 * langsung dengan angka perusahaan.
 */
class PjpKinerjaController extends Controller
{
    /** Peringatan CSMS yang menyangkut pemantauan selama dan sesudah pekerjaan. */
    private const KODE_PANTAU = ['csms-inspeksi-', 'csms-kinerja-', 'csms-celaka-', 'csms-temuan-', 'csms-evaluasi-', 'csms-rekomendasi-', 'csms-henti-'];

    public function index(Request $request)
    {
        $hari = CsmsPantau::hari(Waktu::kini());
        $tahunIni = (int) $hari->format('Y');

        $kontrak = PjpKontrak::query()
            ->with(['pjp', 'subkontraktor:id,nama', 'inspeksis', 'kinerjas', 'evaluasi'])
            ->orderBy('mulai')->orderBy('id')
            ->get();

        $tahunAda = collect([$tahunIni]);
        foreach ($kontrak as $k) {
            foreach ($k->kinerjas as $r) if ($r->periode) $tahunAda->push((int) $r->periode->format('Y'));
            foreach ($k->inspeksis as $i) if ($i->waktu) $tahunAda->push((int) $i->waktu->format('Y'));
        }
        $tahunAda = $tahunAda->unique()->sortDesc()->values();
        $tahun = (int) $request->query('tahun', (string) $tahunIni);
        if (!$tahunAda->contains($tahun)) $tahun = $tahunIni;
        $th = (string) $tahun;

        $diTahun = fn (?Carbon $t) => $t !== null && $t->format('Y') === $th;
        $kinerjaTahun = $kontrak->flatMap(fn (PjpKontrak $k) => $k->kinerjas)->filter(fn (PjpKontrakKinerja $r) => $diTahun($r->periode))->values();
        $inspeksiTahun = $kontrak->flatMap(fn (PjpKontrak $k) => $k->inspeksis)->filter(fn (PjpKontrakInspeksi $i) => $diTahun($i->waktu))->values();

        $idInspeksi = $kontrak->flatMap(fn (PjpKontrak $k) => $k->inspeksis->pluck('id'))->map(fn ($v) => (int) $v)->values()->all();
        $tindak = CsmsPantau::tindakLanjut($idInspeksi)->groupBy('sumber_id');
        $tindakKontrak = fn (PjpKontrak $k): Collection => $k->inspeksis->flatMap(fn (PjpKontrakInspeksi $i) => $tindak->get($i->id, collect()));

        /* Ketepatan laporan bulanan: bulan yang sudah wajib dilaporkan dalam tahun ini. */
        $wajib = 0;
        $tepat = 0;
        $kurang = 0;
        foreach ($kontrak as $k) {
            $ada = $k->kinerjas->keyBy(fn (PjpKontrakKinerja $r) => $r->periode?->format('Y-m-01'));
            foreach (CsmsPantau::bulanWajib($k, $hari) as $b) {
                if (substr($b, 0, 4) !== $th) continue;
                $wajib++;
                $r = $ada->get($b);
                if ($r === null) $kurang++;
                elseif ($r->tepatWaktu()) $tepat++;
            }
        }

        $m = CsmsPantau::metrik($kinerjaTahun);
        $skor = $inspeksiTahun->pluck('skor')->filter(fn ($v) => $v !== null);
        $semuaTindak = $tindak->flatten(1);
        $evaluasiTahun = $kontrak->map(fn (PjpKontrak $k) => $k->evaluasi)->filter()
            ->filter(fn (PjpKontrakEvaluasi $e) => $diTahun($e->tanggal))
            ->sortByDesc(fn (PjpKontrakEvaluasi $e) => $e->tanggal?->format('Y-m-d').sprintf('%010d', $e->id))
            ->values();

        return Inertia::render('Pjp/Kinerja', [
            'judul'    => 'Kinerja K3 kontraktor',
            'subjudul' => "Tahun {$tahun} · inspeksi lapangan, laporan bulanan, dan evaluasi akhir seluruh kontrak PJP",

            'tahun'   => $tahun,
            'ringkas' => [
                'jam'             => $m['jam'],
                'bulan'           => $m['bulan'],
                'kasus'           => $m['kasus'],
                'ringan'          => $m['ringan'],
                'berat'           => $m['berat'],
                'mati'            => $m['mati'],
                'hariHilang'      => $m['hariHilang'],
                'nyaris'          => $m['nyaris'],
                'fr'              => $m['fr'],
                'sr'              => $m['sr'],
                'inspeksi'        => $inspeksiTahun->count(),
                'rataSkor'        => $skor->isEmpty() ? null : (int) round($skor->avg()),
                'henti'           => $inspeksiTahun->where('hentikan', true)->count(),
                'temuanTerbuka'   => $semuaTindak->whereIn('status', TindakLanjut::TERBUKA)->count(),
                'temuanTerlambat' => $semuaTindak->filter(fn (TindakLanjut $t) => CsmsPantau::terlambat($t, $hari))->count(),
                'laporanWajib'    => $wajib,
                'laporanTepat'    => $tepat,
                'laporanKurang'   => $kurang,
                'persenTepat'     => $wajib > 0 ? (int) round($tepat / $wajib * 100) : null,
                'kontrakJalan'    => $kontrak->whereIn('status', ['berjalan', 'dihentikan'])->count(),
                'evaluasi'        => $evaluasiTahun->count(),
            ],
            'tren'     => $this->tren($tahun, $tahun === $tahunIni ? (int) $hari->format('n') : 12, $kinerjaTahun, $inspeksiTahun),
            'perPjp'   => $this->perPjp($kontrak, $diTahun, $tindakKontrak, $hari),
            'pantau'   => $this->pantau($kontrak, $tindakKontrak, $hari),
            'evaluasi' => $evaluasiTahun->map(function (PjpKontrakEvaluasi $e) use ($kontrak) {
                $k = $kontrak->firstWhere('id', $e->pjp_kontrak_id);

                return $e->ringkas() + [
                    'kontrakId' => $k?->id,
                    'nomor'     => $k?->nomor,
                    'judulKontrak' => $k?->judul,
                    'pjp'       => $k?->pjp?->nama_perusahaan,
                ];
            })->all(),
            'alerts' => array_values(array_filter(
                PeringatanCsms::susun(),
                fn (array $p) => collect(self::KODE_PANTAU)->contains(fn (string $awal) => str_starts_with($p['kode'], $awal)),
            )),
            'opsi' => [
                'tahun'       => $tahunAda->all(),
                'aspek'       => collect(CsmsPantau::ASPEK)->map(fn ($a, $kunci) => ['kunci' => $kunci, 'label' => $a[0], 'bobot' => $a[1]])->values(),
                'batasLapor'  => \App\Models\PjpLaporan::BATAS_TANGGAL_LAPORAN,
            ],
            'tautan' => PjpKontrakController::tautanNav() + [
                'pjpDetail'       => route('pjp.detail', ['pjp' => '__ID__']),
                'kontrakDetail'   => route('pjp.kontrak.detail', ['kontrak' => '__ID__']),
                'kontrakInspeksi' => route('pjp.kontrak.inspeksi', ['kontrak' => '__ID__']),
                'kontrakKinerja'  => route('pjp.kontrak.kinerja', ['kontrak' => '__ID__']),
                'kontrakEvaluasi' => route('pjp.kontrak.evaluasi', ['kontrak' => '__ID__']),
            ],
        ]);
    }

    /**
     * Deret bulanan tahun terpilih, sampai bulan ini bila tahun berjalan.
     *
     * @param  Collection<int,PjpKontrakKinerja>  $kinerja
     * @param  Collection<int,PjpKontrakInspeksi>  $inspeksi
     */
    private function tren(int $tahun, int $akhir, Collection $kinerja, Collection $inspeksi): array
    {
        $t = ['label' => [], 'jam' => [], 'ringan' => [], 'berat' => [], 'mati' => [], 'frKumulatif' => [], 'inspeksi' => [], 'skor' => []];
        $kasusKum = 0;
        $jamKum = 0.0;

        for ($b = 1; $b <= $akhir; $b++) {
            $kunci = sprintf('%04d-%02d', $tahun, $b);
            $mb = CsmsPantau::metrik($kinerja->filter(fn (PjpKontrakKinerja $r) => $r->periode?->format('Y-m') === $kunci));
            $ins = $inspeksi->filter(fn (PjpKontrakInspeksi $i) => $i->waktu?->format('Y-m') === $kunci);
            $sb = $ins->pluck('skor')->filter(fn ($v) => $v !== null);
            $ada = $mb['bulan'] > 0;
            $kasusKum += $mb['kasus'];
            $jamKum += $mb['jam'];

            $t['label'][] = Carbon::create($tahun, $b, 1)->translatedFormat('M');
            $t['jam'][] = $ada ? $mb['jam'] : null;
            $t['ringan'][] = $ada ? $mb['ringan'] : null;
            $t['berat'][] = $ada ? $mb['berat'] : null;
            $t['mati'][] = $ada ? $mb['mati'] : null;
            $t['frKumulatif'][] = $jamKum > 0 ? Regulasi::fr($kasusKum, $jamKum) : null;
            $t['inspeksi'][] = $ins->count();
            $t['skor'][] = $sb->isEmpty() ? null : (int) round($sb->avg());
        }

        return $t;
    }

    /**
     * Satu baris per PJP yang pernah berkontrak: angka tahun terpilih dan
     * evaluasi akhir terbarunya.
     *
     * @param  Collection<int,PjpKontrak>  $kontrak
     */
    private function perPjp(Collection $kontrak, \Closure $diTahun, \Closure $tindakKontrak, Carbon $hari): array
    {
        return $kontrak->groupBy('pjp_id')->map(function (Collection $ks) use ($diTahun, $tindakKontrak, $hari) {
            $pjp = $ks->first()->pjp;
            $m = CsmsPantau::metrik($ks->flatMap(fn (PjpKontrak $k) => $k->kinerjas)->filter(fn (PjpKontrakKinerja $r) => $diTahun($r->periode)));
            $ins = $ks->flatMap(fn (PjpKontrak $k) => $k->inspeksis)->filter(fn (PjpKontrakInspeksi $i) => $diTahun($i->waktu));
            $s = $ins->pluck('skor')->filter(fn ($v) => $v !== null);
            $tl = $ks->flatMap(fn (PjpKontrak $k) => $tindakKontrak($k));
            $ev = $ks->map(fn (PjpKontrak $k) => $k->evaluasi)->filter()
                ->sortByDesc(fn (PjpKontrakEvaluasi $e) => $e->tanggal?->format('Y-m-d').sprintf('%010d', $e->id))
                ->first();

            return [
                'id'              => $pjp?->id,
                'nama'            => $pjp?->nama_perusahaan ?? 'PJP',
                'status'          => $pjp?->status,
                'statusLabel'     => Pjp::STATUS[$pjp?->status ?? ''] ?? $pjp?->status,
                'kontrak'         => $ks->count(),
                'jalan'           => $ks->whereIn('status', ['berjalan', 'dihentikan'])->count(),
                'jam'             => $m['jam'],
                'kasus'           => $m['kasus'],
                'mati'            => $m['mati'],
                'fr'              => $m['fr'],
                'sr'              => $m['sr'],
                'inspeksi'        => $ins->count(),
                'rataSkor'        => $s->isEmpty() ? null : (int) round($s->avg()),
                'temuanTerbuka'   => $tl->whereIn('status', TindakLanjut::TERBUKA)->count(),
                'temuanTerlambat' => $tl->filter(fn (TindakLanjut $t) => CsmsPantau::terlambat($t, $hari))->count(),
                'evaluasi'        => $ev ? $ev->ringkas() + ['nomor' => $ks->firstWhere('id', $ev->pjp_kontrak_id)?->nomor] : null,
            ];
        })->sortByDesc('jam')->values()->all();
    }

    /**
     * Kontrak yang sedang menuntut pemantauan: sejak mobilisasi sampai
     * ditutup, ditambah kontrak selesai yang belum dievaluasi.
     *
     * @param  Collection<int,PjpKontrak>  $kontrak
     */
    private function pantau(Collection $kontrak, \Closure $tindakKontrak, Carbon $hari): array
    {
        $baris = [];

        foreach ($kontrak as $k) {
            $selesaiTanpaNilai = $k->status === 'selesai' && $k->evaluasi === null;
            if (!in_array($k->status, CsmsPantau::STATUS_INSPEKSI, true) && !$selesaiTanpaNilai) continue;

            $baris[] = PjpKontrakController::ringkasKontrak($k)
                + PjpKontrakController::ringkasPantau(CsmsPantau::keadaan($k, $tindakKontrak($k), $hari), $hari)
                + ['perluEvaluasi' => $selesaiTanpaNilai];
        }

        // Yang paling menuntut perhatian lebih dulu: dihentikan, lalu yang punya tunggakan.
        usort($baris, function (array $a, array $b) {
            $bobot = fn (array $r) => ($r['status'] === 'dihentikan' ? 100 : 0) + $r['temuanTerlambat'] * 10
                + (($r['sisaInspeksi'] ?? 0) < 0 ? 5 : 0) + $r['laporanKurang'] * 3 + ($r['perluEvaluasi'] ? 2 : 0);

            return $bobot($b) <=> $bobot($a) ?: strcmp((string) $a['nomor'], (string) $b['nomor']);
        });

        return $baris;
    }
}
