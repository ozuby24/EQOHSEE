<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\LimbahInspeksi;
use App\Models\LimbahLaporan;
use App\Models\LimbahMasuk;
use App\Models\LimbahTps;
use App\Models\TindakLanjut;
use App\Rules\BukanMasaDepan;
use App\Support\KopDokumen;
use App\Support\LimbahB3;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Limbah B3 (Update 82): isi dan inspeksi TPS, serta neraca dan laporan
 * semester (Permen LHK 6/2021 Pasal 80).
 */
class LimbahPantauController extends Controller
{
    /* ══════════════ TPS dan inspeksi ══════════════ */

    public function tps()
    {
        $hari = LimbahB3::hari(Waktu::kini());
        $bersisa = LimbahB3::bersisa()->with(['jenis', 'tps'])->get();
        $isi = LimbahB3::isiTps($bersisa, $hari);
        $tps = LimbahTps::query()->orderBy('kode')->get();

        $awal = $hari->copy()->startOfMonth()->subMonthsNoOverflow(11);
        $inspeksi = LimbahInspeksi::query()->with('tps')
            ->where('waktu', '>=', $awal->format('Y-m-d H:i:s'))
            ->orderByDesc('waktu')->orderByDesc('id')->get();
        /* Inspeksi terakhir menurut WAKTUNYA, sama dengan peringatan: inspeksi
           yang dicatat belakangan untuk tanggal lampau tidak boleh tampak
           sebagai yang terbaru. Satu kueri per TPS; TPS jarang lebih dari
           beberapa. */
        $terakhir = $tps->mapWithKeys(fn (LimbahTps $t) => [$t->id => LimbahInspeksi::query()
            ->where('tps_id', $t->id)->orderByDesc('waktu')->orderByDesc('id')->first()?->setRelation('tps', $t)]);

        $bulan = [];
        for ($b = $awal->copy(); $b->lte($hari); $b->addMonthNoOverflow()) {
            $bulan[$b->format('Y-m')] = $b->translatedFormat('M y');
        }
        $tren = ['label' => array_values($bulan), 'skor' => [], 'jumlah' => []];
        foreach (array_keys($bulan) as $ym) {
            $di = $inspeksi->filter(fn (LimbahInspeksi $i) => $i->waktu?->format('Y-m') === $ym);
            $tren['jumlah'][] = $di->count();
            $tren['skor'][] = $di->whereNotNull('skor')->isNotEmpty() ? round((float) $di->whereNotNull('skor')->avg('skor'), 1) : null;
        }

        $hitung = [];
        foreach ($inspeksi as $i) {
            foreach ((array) $i->hasil as $b => $v) {
                if ($v === 'temuan') $hitung[$b] = ($hitung[$b] ?? 0) + 1;
            }
        }
        arsort($hitung);

        $tindak = TindakLanjut::query()->modul('lingkungan')->where('kategori', 'Limbah B3')->terbukaSaja()
            ->orderBy('target_selesai')->limit(12)->get();

        return Inertia::render('Lingkungan/LimbahTps', [
            'judul'    => 'TPS & Inspeksi Limbah B3',
            'subjudul' => 'Isi tiap TPS terhadap kapasitasnya dan inspeksi berkala bangunan, kemasan, label, dan kesiapan darurat',

            'tps' => $tps->map(function (LimbahTps $t) use ($isi, $terakhir, $hari) {
                $akhir = $terakhir->get($t->id);
                $sejak = $akhir?->waktu ? (int) LimbahB3::hari($akhir->waktu)->diffInDays($hari) : null;

                return $t->toView() + [
                    'kg'        => $isi[$t->id]['kg'] ?? 0.0,
                    'persen'    => LimbahB3::persenIsi($isi[$t->id]['kg'] ?? 0.0, $t->kapasitas_kg),
                    'kelompok'  => $isi[$t->id]['kelompok'] ?? 0,
                    'jenis'     => $isi[$t->id]['jenis'] ?? [],
                    'terakhir'  => $akhir?->toView(),
                    'sejakHari' => $sejak,
                    'perluInspeksi' => ($isi[$t->id]['kelompok'] ?? 0) > 0 && ($sejak === null || $sejak > LimbahB3::HARI_INSPEKSI),
                ];
            })->values(),
            'butir' => collect(LimbahB3::BUTIR)->map(fn (array $b, string $k) => [
                'kunci' => $k, 'butir' => $b[0], 'uraian' => $b[1], 'kritis' => in_array($k, LimbahB3::BUTIR_KRITIS, true),
            ])->values(),
            'riwayat'     => $inspeksi->take(30)->map(fn (LimbahInspeksi $i) => $i->toView())->values(),
            'tren'        => $tren,
            'butirSering' => collect($hitung)->take(6)->map(fn (int $n, string $k) => ['label' => LimbahB3::BUTIR[$k][0] ?? $k, 'nilai' => $n])->values(),
            'tindak'      => $tindak->map(fn (TindakLanjut $t) => [
                'id' => $t->id, 'judul' => $t->judul, 'prioritas' => $t->prioritas, 'status' => $t->label(),
                'target' => $t->target_selesai?->format('d-m-Y'), 'terlambat' => $t->terlambat(),
            ])->values(),
            'opsi' => [
                'hariInspeksi' => LimbahB3::HARI_INSPEKSI,
                'tpsIngat'     => LimbahB3::TPS_INGAT,
                'tpsGawat'     => LimbahB3::TPS_GAWAT,
                'kini'         => Waktu::kini()->format('Y-m-d\TH:i'),
            ],
            'bolehKelola' => LimbahB3::bolehKelola(auth()->user()),
            'tautan' => LimbahController::tautanNav() + [
                'inspeksi' => route('lingkungan.limbah.tps.inspeksi', ['tps' => '__ID__']),
                'tindak'   => route('lingkungan.index'),
            ],
        ]);
    }

    public function simpanInspeksi(Request $request, LimbahTps $tps)
    {
        $data = $request->validate([
            'waktu'     => ['required', 'date', new BukanMasaDepan()],
            'pemeriksa' => ['required', 'string', 'max:120'],
            'hasil'     => ['required', 'array'],
            'hasil.*'   => ['required', Rule::in(['baik', 'temuan', 'na'])],
            'temuan'    => ['nullable', 'string', 'max:2000'],
        ], [], ['waktu' => 'waktu inspeksi']);

        $hasil = array_intersect_key($data['hasil'], LimbahB3::BUTIR);
        if (count($hasil) !== count(LimbahB3::BUTIR)) {
            throw ValidationException::withMessages(['hasil' => 'Isi seluruh '.count(LimbahB3::BUTIR).' butir: baik, temuan, atau tidak berlaku.']);
        }
        $temuan = array_keys(array_filter($hasil, fn ($v) => $v === 'temuan'));
        if ($temuan !== [] && blank($data['temuan'] ?? null)) {
            throw ValidationException::withMessages(['temuan' => 'Uraikan temuannya: letak, kemasan atau bagian yang bermasalah, dan perbaikan di tempat.']);
        }
        $kritis = array_values(array_intersect($temuan, LimbahB3::BUTIR_KRITIS));

        $i = LimbahInspeksi::query()->create([
            'company_id' => $tps->company_id ?? $request->user()?->company_id,
            'user_id'    => $request->user()?->id,
            'tps_id'     => $tps->id,
            'waktu'      => $data['waktu'],
            'pemeriksa'  => $data['pemeriksa'],
            'hasil'      => $hasil,
            'skor'       => LimbahB3::skorInspeksi($hasil),
            'temuan'     => $data['temuan'] ?? null,
        ]);

        $pesan = 'Inspeksi '.$tps->kode.' tercatat'.($i->skor !== null ? ' dengan skor '.LimbahB3::angka($i->skor, 1) : '').'.';
        if ($temuan !== []) {
            $nama = array_map(fn ($b) => LimbahB3::BUTIR[$b][0], $temuan);
            TindakLanjut::create([
                'company_id'       => $i->company_id,
                'user_id'          => $request->user()?->id,
                'modul'            => 'lingkungan',
                'sumber_type'      => LimbahInspeksi::class,
                'sumber_id'        => $i->id,
                'kode_pemicu'      => 'limbah-inspeksi-'.$i->id,
                'judul'            => mb_strimwidth("Temuan inspeksi TPS {$tps->kode}: ".implode('; ', $nama), 0, 200, '…'),
                'kategori'         => 'Limbah B3',
                'prioritas'        => $kritis !== [] ? 'tinggi' : 'sedang',
                'status'           => 'rencana',
                'penanggung_jawab' => 'Pengelola TPS '.$tps->kode,
                'target_selesai'   => Waktu::kini()->addDays($kritis !== [] ? LimbahB3::TENGGAT_KRITIS : LimbahB3::TENGGAT_BIASA)->toDateString(),
                'uraian'           => $data['temuan'],
            ]);
            $pesan .= ' Temuannya dibuatkan tindak lanjut'.($kritis !== [] ? ' berprioritas tinggi.' : '.');
        }

        ActivityLog::write('Inspeksi TPS limbah B3', $tps->kode.': skor '.($i->skor ?? '-'), 'lingkungan');

        return back()->with('ok', $pesan);
    }

    /* ══════════════ neraca dan laporan semester ══════════════ */

    /** Tahun dan semester dari kueri; yang belum dimulai atau tidak sah jatuh ke semester berjalan. */
    private function periode(Request $request, Carbon $hari): array
    {
        [$tahunKini, $semKini] = LimbahB3::semesterDari($hari);
        $tahun = (int) $request->query('tahun') ?: $tahunKini;
        $semester = (int) $request->query('semester');
        if (!in_array($semester, [1, 2], true)) $semester = $tahun === $tahunKini ? $semKini : 2;
        if ($tahun < 2000 || $tahun > $tahunKini || ($tahun === $tahunKini && $semester > $semKini)) {
            [$tahun, $semester] = [$tahunKini, $semKini];
        }

        return [$tahun, $semester];
    }

    /** @return array<string,mixed> */
    private function dataNeraca(int $tahun, int $semester, Carbon $hari): array
    {
        [$awal, $akhir] = LimbahB3::semester($tahun, $semester);
        $berjalan = $akhir->gte($hari);
        $sampai = $berjalan ? $hari->copy() : $akhir;

        return [
            'periode' => [
                'tahun'    => $tahun,
                'semester' => $semester,
                'nama'     => LimbahB3::namaSemester($tahun, $semester),
                'awal'     => $awal->format('d-m-Y'),
                'akhir'    => $akhir->format('d-m-Y'),
                'sampai'   => $sampai->format('d-m-Y'),
                'berjalan' => $berjalan,
            ],
            'neraca' => LimbahB3::neraca($awal, $sampai),
        ];
    }

    public function neraca(Request $request)
    {
        $hari = LimbahB3::hari(Waktu::kini());
        [$tahun, $semester] = $this->periode($request, $hari);
        $data = $this->dataNeraca($tahun, $semester, $hari);
        $laporan = LimbahLaporan::query()->orderByDesc('tahun')->orderByDesc('semester')->get();

        // Pilihan semester: sejak limbah pertama tercatat, paling banyak sepuluh.
        $pertama = LimbahMasuk::query()->min('tanggal_masuk');
        [$tahunKini, $semKini] = LimbahB3::semesterDari($hari);
        $pilihan = [];
        [$t, $s] = [$tahunKini, $semKini];
        $mulai = $pertama ? LimbahB3::semesterDari($pertama) : [$tahunKini, $semKini];
        while (count($pilihan) < 10) {
            $pilihan[] = ['tahun' => $t, 'semester' => $s, 'label' => LimbahB3::namaSemester($t, $s)];
            if ([$t, $s] === $mulai || $t < $mulai[0]) break;
            [$t, $s] = $s === 1 ? [$t - 1, 2] : [$t, 1];
        }

        $ini = $laporan->first(fn (LimbahLaporan $l) => (int) $l->tahun === $tahun && (int) $l->semester === $semester);

        return Inertia::render('Lingkungan/LimbahNeraca', $data + [
            'judul'    => 'Neraca & Laporan Limbah B3',
            'subjudul' => 'Neraca per jenis dari logbook TPS dan catatan laporan semester (Permen LHK 6/2021 Pasal 80)',

            'laporan' => $ini ? [
                'tanggal' => $ini->tanggal_lapor?->format('d-m-Y'), 'tanggalIsi' => $ini->tanggal_lapor?->format('Y-m-d'),
                'nomor' => $ini->nomor_tanda_terima, 'catatan' => $ini->catatan,
            ] : null,
            'riwayatLaporan' => $laporan->map(fn (LimbahLaporan $l) => [
                'id'      => $l->id,
                'nama'    => LimbahB3::namaSemester((int) $l->tahun, (int) $l->semester),
                'tahun'   => (int) $l->tahun,
                'semester' => (int) $l->semester,
                'tanggal' => $l->tanggal_lapor?->format('d-m-Y'),
                'nomor'   => $l->nomor_tanda_terima,
                'masukTon' => $l->neraca['total']['masukTon'] ?? null,
                'keluarTon' => $l->neraca['total']['keluarTon'] ?? null,
                'kinerja' => $l->neraca['total']['kinerja'] ?? null,
            ])->values(),
            'pilihan' => $pilihan,
            'tujuan'  => collect(LimbahB3::TUJUAN)->map(fn ($l, $k) => ['kunci' => $k, 'label' => $l])->values(),
            'opsi'    => ['hari' => $hari->toDateString()],
            'bolehKelola' => LimbahB3::bolehKelola(auth()->user()),
            'tautan' => LimbahController::tautanNav() + [
                'simpanLaporan' => route('lingkungan.limbah.neraca.laporan'),
                'cetak'         => route('lingkungan.limbah.neraca.cetak', ['tahun' => $tahun, 'semester' => $semester]),
            ],
        ]);
    }

    public function simpanLaporan(Request $request)
    {
        abort_unless(LimbahB3::bolehKelola($request->user()), 403, 'Laporan neraca dicatat admin, KTT, atau petugas OHSE.');

        $data = $request->validate([
            'tahun'              => ['required', 'integer', 'min:2000', 'max:2100'],
            'semester'           => ['required', 'integer', Rule::in([1, 2])],
            'tanggal_lapor'      => ['required', 'date', new BukanMasaDepan()],
            'nomor_tanda_terima' => ['nullable', 'string', 'max:80'],
            'catatan'            => ['nullable', 'string', 'max:300'],
        ], [], ['tanggal_lapor' => 'tanggal lapor', 'nomor_tanda_terima' => 'nomor tanda terima']);

        $hari = LimbahB3::hari(Waktu::kini());
        $tahun = (int) $data['tahun'];
        $semester = (int) $data['semester'];
        [$awal, $akhir] = LimbahB3::semester($tahun, $semester);
        if ($awal->gt($hari)) {
            throw ValidationException::withMessages(['semester' => 'Semester itu belum dimulai.']);
        }
        $tanggal = Waktu::tanggal($data['tanggal_lapor']);
        if ($tanggal->lt($awal)) {
            throw ValidationException::withMessages(['tanggal_lapor' => 'Tanggal lapor tidak boleh sebelum semesternya dimulai ('.$awal->format('d-m-Y').').']);
        }

        $perusahaan = LimbahB3::perusahaanKini($request->user());
        $neraca = LimbahB3::neraca($awal, $akhir->gte($hari) ? $hari : $akhir, $perusahaan);
        $lap = LimbahLaporan::query()
            ->when($perusahaan, fn ($q) => $q->where('company_id', $perusahaan), fn ($q) => $q->whereNull('company_id'))
            ->where('tahun', $tahun)->where('semester', $semester)->first();

        $isi = [
            'user_id'            => $request->user()?->id,
            'tanggal_lapor'      => $tanggal->toDateString(),
            'nomor_tanda_terima' => $data['nomor_tanda_terima'] ?? null,
            'neraca'             => $neraca,
            'catatan'            => $data['catatan'] ?? null,
        ];
        if ($lap) {
            $lap->update($isi);
        } else {
            LimbahLaporan::query()->create($isi + ['company_id' => $perusahaan, 'tahun' => $tahun, 'semester' => $semester]);
        }

        ActivityLog::write('Laporan neraca limbah B3', LimbahB3::namaSemester($tahun, $semester).' dilaporkan '.$tanggal->format('d-m-Y'), 'lingkungan');

        return back()->with('ok', 'Laporan '.LimbahB3::namaSemester($tahun, $semester).' tercatat, beserta salinan neracanya.');
    }

    public function cetakNeraca(Request $request)
    {
        $hari = LimbahB3::hari(Waktu::kini());
        [$tahun, $semester] = $this->periode($request, $hari);
        $data = $this->dataNeraca($tahun, $semester, $hari);
        $lap = LimbahLaporan::query()->where('tahun', $tahun)->where('semester', $semester)->first();

        return Inertia::render('Print/LimbahNeraca', $data + [
            'dok'     => KopDokumen::cetak('limbah-neraca', $this->perusahaanKop($request)),
            'tujuan'  => collect(LimbahB3::TUJUAN)->map(fn ($l, $k) => ['kunci' => $k, 'label' => $l])->values(),
            'laporan' => $lap ? ['tanggal' => $lap->tanggal_lapor?->format('d-m-Y'), 'nomor' => $lap->nomor_tanda_terima] : null,
            'dicetak' => Waktu::kini()->format('d-m-Y H:i').' '.Waktu::singkatan(),
            'kembali' => route('lingkungan.limbah.neraca', ['tahun' => $tahun, 'semester' => $semester]),
        ]);
    }
}
