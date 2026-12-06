<?php

namespace App\Http\Controllers;

use App\Models\{Company, HazardReport, Inspection, InspectionItem};
use App\Support\{Db, DeretBulan, EvaluasiBahaya, KopDokumen, TemuanBerulang, Waktu};
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Evaluasi Temuan — penilaian menyeluruh atas hazard report dan temuan
 * inspeksi satu periode.
 *
 * Bukan sekadar "berapa banyak dan di mana": halaman ini menilai apakah
 * bahaya yang ditemukan benar-benar DIKENDALIKAN — ditutup, tepat
 * tenggat, dengan pengendalian yang kuat, berbukti, dan dari data yang
 * dapat dipercaya — lalu membandingkannya dengan periode sebelumnya dan
 * menuliskan kesimpulan serta rekomendasinya. Seluruh angkanya dihitung
 * Support\EvaluasiBahaya; layar dan lembar cetaknya memakai data yang
 * sama persis dari data() di bawah.
 */
class EvaluasiTemuanController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('Hazard/Evaluasi', $this->data($request));
    }

    /**
     * Lembar cetak evaluasi — dibawa ke rapat P2K3 / tinjauan manajemen.
     * Saringannya sama dengan layar; kopnya milik perusahaan yang
     * disaring, atau perusahaan pengguna bila seluruhnya ditampilkan.
     */
    public function cetak(Request $request)
    {
        $data = $this->data($request);

        $perusahaan = $data['saring']['perusahaan']
            ? Company::query()->terlihat()->find($data['saring']['perusahaan'])
            : null;

        return Inertia::render('Print/HazardEvaluasi', $data + [
            'dok'     => KopDokumen::untuk('evaluasi-hazard', $perusahaan ?: auth()->user()?->company),
            'lingkup' => $perusahaan?->name ?: 'Seluruh perusahaan',
            'dicetak' => Waktu::kini()->translatedFormat('j F Y, H.i').' '.Waktu::singkatan(),
            'kembali' => route('hazard.evaluasi', array_filter($data['saring'])),
        ]);
    }

    /** @return array<string,mixed> */
    private function data(Request $request): array
    {
        $kini    = Waktu::kini();
        $hariIni = $kini->toDateString();

        $id = (string) $request->get('perusahaan');
        $perusahaan = ctype_digit($id) && (int) $id > 0 ? (int) $id : null;

        /* `bulan` adalah parameter lama halaman ini (satu bulan,
           'YYYY-MM'); tautan yang sudah tersimpan tetap berlaku. */
        $periode = EvaluasiBahaya::periode($request->get('periode') ?: $request->get('bulan'), $kini);

        [$hz, $ins, $butir] = $this->muat($periode['awal'], $periode['akhir'], $perusahaan);
        $mesin = new EvaluasiBahaya($hz, $ins, $butir, $hariIni);

        $lalu = null;
        if ($periode['lalu']) {
            [$hzL, $insL, $butirL] = $this->muat($periode['lalu']['awal'], $periode['lalu']['akhir'], $perusahaan);
            $lalu = new EvaluasiBahaya($hzL, $insL, $butirL, $hariIni);
        }

        $ringkas     = $mesin->ringkas();
        $ringkasLalu = $lalu?->ringkas();
        $berulang    = $this->ringkasBerulang($perusahaan);

        $saring = ['periode' => $periode['nilai'], 'perusahaan' => $perusahaan];

        return [
            'judul'    => 'Evaluasi Temuan',
            'subjudul' => 'Penilaian menyeluruh pengendalian bahaya — hazard report dan temuan inspeksi',

            'saring' => $saring,
            'opsi'   => [
                'periode' => array_map(fn ($k, $v) => ['nilai' => $k, 'label' => $v],
                    array_keys(EvaluasiBahaya::PERIODE), array_values(EvaluasiBahaya::PERIODE)),
                'bulan' => HazardReport::selectRaw(Db::ym('tanggal').' as b')
                    ->whereNotNull('tanggal')->distinct()->orderByDesc('b')->pluck('b')
                    ->filter()
                    ->map(fn ($b) => ['nilai' => $b, 'label' => Carbon::parse($b.'-01')->translatedFormat('F Y')])
                    ->values()->all(),
                'perusahaan' => Company::query()->terlihat()->orderBy('name')->get(['id', 'name'])
                    ->map(fn ($c) => ['id' => $c->id, 'nama' => $c->name])->all(),
            ],

            'periode' => [
                'label'   => $periode['label'],
                'rentang' => EvaluasiBahaya::rentang($periode['awal'], $periode['akhir']),
                'lalu'    => $periode['lalu']['label'] ?? null,
                'hariIni' => $kini->translatedFormat('j F Y'),
            ],

            'kartu'        => EvaluasiBahaya::kartu($ringkas, $ringkasLalu),
            'indeks'       => $mesin->indeks() + ['lalu' => $lalu?->indeks()['skor']],
            'kesimpulan'   => $mesin->kesimpulan($ringkasLalu, $berulang),
            'sla'          => $mesin->sla(),
            'umur'         => $mesin->umur(),
            'prioritas'    => $mesin->prioritas(8),
            'tren'         => $this->arus($periode, $kini, $perusahaan),
            'matriks'      => $mesin->matriks(),
            'pareto'       => $mesin->pareto(10),
            'lokasi'       => $mesin->lokasi(8),
            'rapor'        => $mesin->rapor(),
            'partisipasi'  => $mesin->partisipasi(),
            'waktu'        => $mesin->waktu(),
            'pengendalian' => $mesin->pengendalian(),
            'kualitas'     => $mesin->kualitas(),
            'inspeksi'     => $mesin->inspeksiRingkas(),
            'berulang'     => $berulang,

            'tautan' => [
                'cetak'    => route('hazard.evaluasi.cetak', array_filter($saring)),
                'monitor'  => route('hazard.index'),
                'analitik' => route('hazard.analytics'),
                'berulang' => $berulang['tautan'],
            ],
        ];
    }

    /**
     * Laporan, inspeksi, dan butir inspeksi satu rentang tanggal.
     *
     * Batas atasnya "< hari sesudahnya", bukan "<= akhir": SQLite
     * menyimpan kolom DATE berikut jamnya ('Y-m-d 00:00:00'), dan
     * perbandingan untaian dengan 'Y-m-d' saja membuang hari terakhir.
     *
     * @return array{0:Collection<int,HazardReport>,1:Collection<int,Inspection>,2:Collection<int,InspectionItem>}
     */
    private function muat(?string $awal, ?string $akhir, ?int $perusahaan): array
    {
        $besok = $akhir ? Carbon::parse($akhir)->addDay()->toDateString() : null;

        $hz = HazardReport::with(['company', 'user'])
            ->when($perusahaan, fn ($q) => $q->where('company_id', $perusahaan))
            ->when($awal, fn ($q) => $q->where('tanggal', '>=', $awal))
            ->when($besok, fn ($q) => $q->where('tanggal', '<', $besok))
            ->get();

        $insQ = Inspection::query()
            ->when($perusahaan, fn ($q) => $q->where('company_id', $perusahaan))
            ->when($awal, fn ($q) => $q->where('tanggal', '>=', $awal))
            ->when($besok, fn ($q) => $q->where('tanggal', '<', $besok));

        $ins = (clone $insQ)->get(['id', 'company_id', 'jenis', 'lokasi', 'tanggal']);

        /* Subkueri, bukan daftar id: setahun inspeksi dapat melampaui
           batas jumlah parameter SQLite. Relasi inspeksinya dipasang dari
           yang sudah dimuat — tanpa kueri kedua untuk baris yang sama. */
        $butir = InspectionItem::query()
            ->whereIn('inspection_id', $insQ->select('id'))
            ->get(['id', 'inspection_id', 'uraian', 'kondisi', 'risiko', 'hazard_report_id']);

        $perId = $ins->keyBy('id');
        $butir->each(fn ($b) => $b->setRelation('inspection', $perId->get($b->inspection_id)));

        return [$hz, $ins, $butir];
    }

    /**
     * Arus 12 bulan yang berakhir pada bulan terakhir periode: masuk,
     * ditutup, sisa terbuka, dan temuan inspeksi. Laporan lama yang
     * masih terbuka (atau baru ditutup di dalam jendela) ikut dimuat —
     * tanpanya sisa terbuka di bulan-bulan awal terbaca terlalu kecil.
     *
     * @param array<string,mixed> $periode
     * @return array<int,array<string,mixed>>
     */
    private function arus(array $periode, Carbon $kini, ?int $perusahaan): array
    {
        $ujung = $periode['akhir'] ? Carbon::parse($periode['akhir'], $kini->getTimezone()) : $kini;
        $kunci = DeretBulan::kunciMundur($ujung, 12);

        $mulai = $kunci[0].'-01';
        $besok = Carbon::parse(end($kunci).'-01')->endOfMonth()->addDay()->toDateString();

        $hz = HazardReport::query()
            ->select(['id', 'company_id', 'tanggal', 'status', 'closed_at'])
            ->when($perusahaan, fn ($q) => $q->where('company_id', $perusahaan))
            ->whereNotNull('tanggal')
            ->where('tanggal', '<', $besok)
            ->where(fn ($q) => $q->where('tanggal', '>=', $mulai)
                ->orWhere('status', '<>', 'Closed')
                ->orWhereNull('status')
                ->orWhere('closed_at', '>=', Carbon::parse($mulai)->subDay()))
            ->get();

        $insQ = Inspection::query()
            ->when($perusahaan, fn ($q) => $q->where('company_id', $perusahaan))
            ->whereNotNull('tanggal')
            ->where('tanggal', '>=', $mulai)
            ->where('tanggal', '<', $besok);

        $bulanIns = (clone $insQ)->get(['id', 'tanggal'])
            ->mapWithKeys(fn ($i) => [$i->id => $i->tanggal?->format('Y-m')]);

        $ts = InspectionItem::query()
            ->where('kondisi', 'Tidak Sesuai')
            ->whereIn('inspection_id', $insQ->select('id'))
            ->selectRaw('inspection_id, count(*) as n')
            ->groupBy('inspection_id')
            ->pluck('n', 'inspection_id');

        $perBulan = [];
        foreach ($ts as $idIns => $n) {
            $k = $bulanIns[$idIns] ?? null;
            if ($k) $perBulan[$k] = ($perBulan[$k] ?? 0) + (int) $n;
        }

        return EvaluasiBahaya::arus($hz, $perBulan, $kunci);
    }

    /**
     * Ringkasan temuan berulang 12 bulan — jendela dan aturannya sama
     * persis dengan halaman Temuan Berulang yang ditautkannya, sehingga
     * angka "kambuh" di sini tidak pernah berbeda dari yang di sana.
     *
     * @return array<string,mixed>
     */
    private function ringkasBerulang(?int $perusahaan): array
    {
        $sejak = now()->copy()->startOfMonth()->subMonths(TemuanBerulang::BULAN - 1)->toDateString();

        $hazard = HazardReport::with('company')
            ->whereNotNull('tanggal')->where('tanggal', '>=', $sejak)
            ->when($perusahaan, fn ($b) => $b->where('company_id', $perusahaan))
            ->get();

        $item = InspectionItem::with('inspection.company')
            ->where('kondisi', 'Tidak Sesuai')
            ->whereHas('inspection', fn ($q) => $q
                ->whereNotNull('tanggal')->where('tanggal', '>=', $sejak)
                ->when($perusahaan, fn ($b) => $b->where('company_id', $perusahaan)))
            ->get();

        $kelompok = (new TemuanBerulang($hazard, $item))->kelompok();

        return [
            'bulan'    => TemuanBerulang::BULAN,
            'kelompok' => count($kelompok),
            'terlibat' => array_sum(array_column($kelompok, 'jumlah')),
            'kambuh'   => array_sum(array_column($kelompok, 'kambuh')),
            'menahun'  => count(array_filter($kelompok, fn ($g) => $g['bulan'] >= 3)),
            'teratas'  => array_map(
                fn ($g) => Arr::only($g, ['sumber', 'perusahaan', 'lokasi', 'perihal', 'jumlah', 'bulan', 'kambuh', 'tinggi']),
                array_slice($kelompok, 0, 3)),
            'tautan'   => route('hazard.berulang', array_filter(['perusahaan' => $perusahaan])),
        ];
    }

    /**
     * Analisa kecenderungan temuan berulang.
     *
     * Halaman Evaluasi di atas menjawab "berapa banyak dan di mana".
     * Yang di sini menjawab pertanyaan yang berbeda dan lebih tajam:
     * temuan mana yang TERUS KEMBALI di tempat yang sama, dan apakah
     * tindakan perbaikannya bertahan. Daftar temuan sepanjang apa pun
     * tidak dapat menjawabnya — yang terlihat di sana hanya baris-baris
     * yang masing-masing tampak baru.
     *
     * Jendela peninjauannya dua belas bulan dan TIDAK mengikuti
     * saringan bulan: pengulangan hanya terlihat pada rentang panjang,
     * dan menyaringnya ke satu bulan menghapus justru yang dicari.
     */
    public function berulang(Request $request)
    {
        $perusahaan = $request->get('perusahaan');
        $sumber     = in_array($request->get('sumber'), ['Hazard', 'Inspeksi'], true)
            ? $request->get('sumber') : null;

        $sejak = now()->copy()->startOfMonth()->subMonths(TemuanBerulang::BULAN - 1)->toDateString();

        $hazard = $sumber === 'Inspeksi' ? collect() : HazardReport::with('company')
            ->whereNotNull('tanggal')->where('tanggal', '>=', $sejak)
            ->when($perusahaan, fn ($b) => $b->where('company_id', $perusahaan))
            ->get();

        $item = $sumber === 'Hazard' ? collect() : InspectionItem::with('inspection.company')
            ->where('kondisi', 'Tidak Sesuai')
            ->whereHas('inspection', fn ($q) => $q
                ->whereNotNull('tanggal')->where('tanggal', '>=', $sejak)
                ->when($perusahaan, fn ($b) => $b->where('company_id', $perusahaan)))
            ->get();

        $mesin    = new TemuanBerulang($hazard, $item);
        $kelompok = $mesin->kelompok();
        $hirarki  = $mesin->hirarki($kelompok);

        return Inertia::render('Hazard/Berulang', [
            'judul'    => 'Temuan Berulang',
            'subjudul' => 'Temuan yang kembali di lokasi dan perihal yang sama',

            'saring' => compact('perusahaan', 'sumber'),
            'opsi'   => [
                'sumber'     => ['Hazard', 'Inspeksi'],
                'perusahaan' => Company::query()->terlihat()->orderBy('name')->get(['id', 'name'])
                    ->map(fn ($c) => ['id' => $c->id, 'nama' => $c->name])->all(),
            ],

            'bulanTinjau' => TemuanBerulang::BULAN,

            'kartu'    => $mesin->kartu($kelompok),
            'sorotan'  => $mesin->insight($kelompok, $hirarki),
            'hirarki'  => $hirarki,
            'kelompok' => $kelompok,
        ]);
    }
}
