<?php

namespace App\Http\Controllers;

use App\Models\{ActivityLog, AngkutAlat, AngkutKesiapan, AngkutLelah, AngkutRegu, TindakLanjut};
use App\Models\Miners\{Pekerja, Simper};
use App\Rules\{BukanMasaDepan, DalamPerusahaan};
use App\Support\{Kelelahan, PeringatanKelelahan, Waktu};
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Angkutan tahap A (Update 76): kesiapan kerja operator sebelum shift
 * (fit to work) dan kejadian kelelahan selama shift.
 *
 * Seluruh kolom waktu kedua tabel adalah jam setempat (JamSetempat):
 * pemeriksaan sering dicatat sesudahnya dari lembar kertas, jadi jam
 * pemeriksaan diisi, bukan diambil dari jam server.
 */
class AngkutKelelahanController extends Controller
{
    public function index(Request $request)
    {
        $kini = Waktu::kini();
        $tanggal = $this->tanggal($request);

        $periksa = AngkutKesiapan::with('alat')->whereDate('tanggal', $tanggal)->orderByDesc('waktu')->get();
        // Pemeriksaan ulang (sesudah istirahat) menggantikan yang sebelumnya.
        $terkini = $periksa->unique(fn (AngkutKesiapan $k) => $k->kunci.'|'.$k->shift);

        $awal30 = $kini->copy()->subDays(29)->startOfDay();
        $kejadian = AngkutLelah::with(['alat', 'kesiapan'])->where('waktu', '>=', $awal30)->orderByDesc('waktu')->get();
        $periksa30 = AngkutKesiapan::query()->where('tanggal', '>=', $awal30->toDateString())
            ->get(['id', 'kunci', 'nama', 'tanggal', 'shift', 'hasil', 'tidur_24', 'skor']);

        $unit = (int) AngkutRegu::query()->whereDate('tanggal', $tanggal)->where('status', '!=', 'ditolak')
            ->get(['jumlah_truk', 'jumlah_alat_muat'])->sum(fn ($r) => (int) $r->jumlah_truk + (int) $r->jumlah_alat_muat);
        $kejadianHari = $kejadian->filter(fn (AngkutLelah $l) => Kelelahan::tanggalShift($l->waktu) === $tanggal);

        $ketat = self::modeKetat();

        return Inertia::render('Angkutan/Kesiapan', [
            'judul' => 'Kesiapan Kerja & Kelelahan Operator',
            'subjudul' => 'Kelelahan tidak dapat ditanyakan dengan "capek atau tidak". Yang diukur tidurnya: jam tidur 24 dan 48 jam terakhir, dan lama terjaga pada akhir shift nanti.',
            'tanggal' => $tanggal,
            'kini' => $kini->format('d M Y H:i'),
            'ringkas' => [
                'diperiksa' => $terkini->count(),
                'layak' => $terkini->where('hasil', 'layak')->count(),
                'pantau' => $terkini->where('hasil', 'pantau')->count(),
                'tidakLayak' => $terkini->where('hasil', 'tidak-layak')->count(),
                'bolehOperasi' => $terkini->where('boleh_operasi', true)->count(),
                'unit' => $unit > 0 ? $unit : null,
                'kejadian' => $kejadianHari->count(),
            ],
            'alerts' => PeringatanKelelahan::susun(),
            'periksa' => $periksa->map(fn (AngkutKesiapan $k) => $k->toView() + [
                'kunci' => $k->kunci, 'diganti' => !$terkini->contains(fn ($t) => $t->id === $k->id),
            ])->values(),
            'kejadian' => $kejadian->take(80)->map(fn (AngkutLelah $l) => $l->toView() + [
                'kunci' => $l->kunci, 'iso' => $l->waktu?->format('Y-m-d\TH:i'),
            ])->values(),
            'grafik' => $this->grafik($kini, $kejadian, $periksa30),
            'riwayat' => $this->riwayatPeriksa($kini),
            'pekerja' => $ketat ? $this->pekerjaBersimper() : [],
            'namaLalu' => AngkutKesiapan::query()->where('tanggal', '>=', $kini->copy()->subDays(60)->toDateString())
                ->distinct()->orderBy('nama')->limit(300)->pluck('nama')->values(),
            'alat' => AngkutAlat::query()->where('aktif', true)->orderBy('kode')->get(['id', 'kode', 'nama', 'kelas'])
                ->map(fn (AngkutAlat $a) => ['id' => $a->id, 'kode' => $a->kode, 'nama' => $a->nama, 'kelas' => $a->kelas])->values(),
            'opsi' => [
                'ketat' => $ketat,
                'shift' => AngkutRegu::SHIFT,
                'kss' => Kelelahan::KSS,
                'alkohol' => Kelelahan::ALKOHOL,
                'pengendalian' => Kelelahan::PENGENDALIAN,
                'keputusan' => Kelelahan::KEPUTUSAN,
                'hasil' => Kelelahan::HASIL,
                'jenis' => Kelelahan::JENIS_LELAH,
                'jenisBerat' => Kelelahan::JENIS_BERAT,
                'sumber' => Kelelahan::SUMBER,
                'tindakan' => collect(Kelelahan::TINDAKAN)->map(fn ($t, $k) => ['kode' => $k, 'tingkat' => $t[0], 'teks' => $t[1]])->values(),
                'ambang' => [
                    'tidur24' => Kelelahan::TIDUR_24_MIN, 'tidur48' => Kelelahan::TIDUR_48_MIN,
                    'poin24' => Kelelahan::POIN_24, 'poin48' => Kelelahan::POIN_48, 'poinTerjaga' => Kelelahan::POIN_TERJAGA,
                    'skorPantauMaks' => Kelelahan::SKOR_PANTAU_MAKS, 'kssPantau' => Kelelahan::KSS_PANTAU, 'kssTidak' => Kelelahan::KSS_TIDAK_LAYAK,
                    'jendelaUlang' => Kelelahan::JENDELA_ULANG_JAM, 'jendelaPeriksa' => Kelelahan::JENDELA_PERIKSA_JAM,
                    'berulang' => Kelelahan::BERULANG_30_HARI,
                ],
                'zonaMenit' => $kini->utcOffset(),
                'zona' => Waktu::singkatan(),
            ],
            'tautan' => [
                'dashboard' => route('angkutan.index'), 'regu' => route('angkutan.regu'),
                'muatan' => route('angkutan.muatan'), 'armada' => route('angkutan.armada'),
                'kesiapan' => route('angkutan.kesiapan'), 'jalan' => route('angkutan.jalan'),
                'simpanKesiapan' => route('angkutan.kesiapan.simpan'),
                'hapusKesiapan' => route('angkutan.kesiapan.hapus', ['kesiapan' => '__ID__']),
                'simpanLelah' => route('angkutan.lelah.simpan'),
                'hapusLelah' => route('angkutan.lelah.hapus', ['lelah' => '__ID__']),
            ],
        ]);
    }

    public function simpanKesiapan(Request $request)
    {
        $ketat = self::modeKetat();
        $data = $request->validate([
            'mnr_pekerja_id' => [$ketat ? 'required' : 'nullable', new DalamPerusahaan('mnr_pekerja')],
            'nama' => [$ketat ? 'nullable' : 'required_without:mnr_pekerja_id', 'nullable', 'string', 'max:150'],
            'angkut_alat_id' => ['nullable', new DalamPerusahaan('angkut_alats')],
            'shift' => ['required', Rule::in(AngkutRegu::SHIFT)],
            'waktu' => ['required', 'date', new BukanMasaDepan()],
            'tidur_24' => ['required', 'numeric', 'min:0', 'max:24'],
            'tidur_48' => ['required', 'numeric', 'min:0', 'max:48', 'gte:tidur_24'],
            'bangun_pada' => ['required', 'date', 'before_or_equal:waktu'],
            'lama_shift_jam' => ['required', 'numeric', 'min:1', 'max:16'],
            'kss' => ['required', 'integer', 'between:1,9'],
            'obat' => ['nullable', 'boolean'],
            'keluhan' => ['nullable', 'string', 'max:300'],
            'alkohol' => ['required', Rule::in(array_keys(Kelelahan::ALKOHOL))],
            'pengendalian' => ['nullable', 'array'],
            'pengendalian.*' => [Rule::in(array_keys(Kelelahan::PENGENDALIAN))],
            'keputusan' => ['nullable', Rule::in(array_keys(Kelelahan::KEPUTUSAN))],
            'pemeriksa' => ['required', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ], [
            'mnr_pekerja_id.required' => 'Pilih operator dari daftar pemegang SIMPER.',
            'nama.required_without' => 'Isi nama operator.',
            'tidur_48.gte' => 'Tidur 48 jam terakhir tidak mungkin lebih sedikit dari tidur 24 jam terakhir.',
            'bangun_pada.before_or_equal' => 'Jam bangun harus sebelum jam pemeriksaan.',
        ]);

        $waktu = Waktu::isian($data['waktu']);
        $bangun = Waktu::isian($data['bangun_pada']);
        if ($bangun->lt($waktu->copy()->subHours(48))) {
            return back()->withErrors(['bangun_pada' => 'Jam bangun lebih dari 48 jam sebelum pemeriksaan. Periksa kembali isiannya.']);
        }

        $pekerja = filled($data['mnr_pekerja_id'] ?? null) ? Pekerja::query()->find($data['mnr_pekerja_id']) : null;
        $nama = trim((string) ($pekerja?->nama ?? $data['nama']));
        $simperOk = $ketat ? ($pekerja !== null && self::simperBerlaku($pekerja->id)) : null;

        $n = Kelelahan::nilai([
            'tidur_24' => $data['tidur_24'], 'tidur_48' => $data['tidur_48'], 'bangun_pada' => $bangun,
            'lama_shift_jam' => $data['lama_shift_jam'], 'kss' => $data['kss'], 'obat' => (bool) ($data['obat'] ?? false),
            'keluhan' => $data['keluhan'] ?? null, 'alkohol' => $data['alkohol'],
        ], $waktu);

        $alasan = $n['alasan'];
        if ($simperOk === false) $alasan[] = 'SIMPER tidak berlaku atau belum terbit.';
        $boleh = $n['hasil'] !== 'tidak-layak' && $simperOk !== false;

        $pengendalian = array_values(array_unique($data['pengendalian'] ?? []));
        if ($n['hasil'] === 'pantau' && $boleh && $pengendalian === []) {
            return back()->withErrors(['pengendalian' => 'Hasilnya layak dengan pengendalian: pilih paling sedikit satu pengendalian.']);
        }
        if (!$boleh && blank($data['keputusan'] ?? null)) {
            return back()->withErrors(['keputusan' => 'Operator ini tidak boleh mengoperasikan unit: tetapkan keputusannya.']);
        }

        $k = AngkutKesiapan::create([
            'user_id' => auth()->id(), 'mnr_pekerja_id' => $pekerja?->id, 'nama' => $nama, 'kunci' => Kelelahan::kunci($nama),
            'angkut_alat_id' => $data['angkut_alat_id'] ?? null,
            'tanggal' => Kelelahan::tanggalShift($waktu), 'shift' => $data['shift'], 'waktu' => $waktu,
            'tidur_24' => $data['tidur_24'], 'tidur_48' => $data['tidur_48'], 'bangun_pada' => $bangun,
            'lama_shift_jam' => $data['lama_shift_jam'], 'kss' => $data['kss'], 'obat' => (bool) ($data['obat'] ?? false),
            'keluhan' => $data['keluhan'] ?? null, 'alkohol' => $data['alkohol'],
            'skor' => $n['skor'], 'terjaga_jam' => $n['terjaga'], 'hasil' => $n['hasil'], 'alasan' => $alasan,
            'pengendalian' => $pengendalian, 'keputusan' => $boleh ? null : $data['keputusan'],
            'simper_ok' => $simperOk, 'boleh_operasi' => $boleh,
            'pemeriksa' => $data['pemeriksa'], 'catatan' => $data['catatan'] ?? null,
        ]);

        if ($data['alkohol'] === 'positif') {
            TindakLanjut::create([
                'company_id' => $k->company_id, 'user_id' => auth()->id(), 'modul' => 'angkutan',
                'kode_pemicu' => 'alkohol-positif-'.$k->id,
                'judul' => "Uji alkohol positif: {$nama}",
                'prioritas' => 'tinggi', 'penanggung_jawab' => $data['pemeriksa'],
                'target_selesai' => Waktu::kini()->addDay()->toDateString(),
                'uraian' => 'Pemeriksaan kesiapan kerja '.$waktu->format('d M Y H:i').'. Jalankan prosedur alkohol dan obat perusahaan.',
            ]);
        }
        ActivityLog::write('Pemeriksaan kesiapan kerja', $nama.' ('.$n['hasil'].')', 'angkutan');

        $pesan = match (true) {
            !$boleh => "{$nama} TIDAK BOLEH mengoperasikan unit. Keputusan: ".mb_strtolower(Kelelahan::KEPUTUSAN[$data['keputusan']]).'.',
            $n['hasil'] === 'pantau' => "{$nama} boleh bekerja dengan pengendalian (skor {$n['skor']}).",
            default => "{$nama} layak bekerja.",
        };

        return back()->with('ok', $pesan);
    }

    public function hapusKesiapan(AngkutKesiapan $kesiapan)
    {
        $kesiapan->delete();
        ActivityLog::write('Hapus pemeriksaan kesiapan kerja', $kesiapan->nama, 'angkutan');

        return back()->with('ok', 'Pemeriksaan dihapus.');
    }

    public function simpanLelah(Request $request)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'angkut_alat_id' => ['nullable', new DalamPerusahaan('angkut_alats')],
            'waktu' => ['required', 'date', new BukanMasaDepan()],
            'jenis' => ['required', Rule::in(array_keys(Kelelahan::JENIS_LELAH))],
            'sumber' => ['required', Rule::in(array_keys(Kelelahan::SUMBER))],
            'tindakan' => ['required', Rule::in(array_keys(Kelelahan::TINDAKAN))],
            'lokasi' => ['nullable', 'string', 'max:150'],
            'pencatat' => ['required', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ]);

        $waktu = Waktu::isian($data['waktu']);
        $nama = trim($data['nama']);
        $kunci = Kelelahan::kunci($nama);

        $sebelum = AngkutLelah::query()->where('kunci', $kunci)
            ->where('waktu', '>=', $waktu->copy()->subHours(Kelelahan::JENDELA_ULANG_JAM))->where('waktu', '<=', $waktu)->count();
        $periksa = AngkutKesiapan::query()->where('kunci', $kunci)
            ->where('waktu', '>=', $waktu->copy()->subHours(Kelelahan::JENDELA_PERIKSA_JAM))->where('waktu', '<=', $waktu)
            ->orderByDesc('waktu')->first();
        $tidakBoleh = $periksa !== null && !$periksa->boleh_operasi;
        $min = Kelelahan::tingkatMinimum($sebelum, $data['jenis'], $tidakBoleh);

        if (Kelelahan::tingkat($data['tindakan']) < $min) {
            $sebab = match (true) {
                $tidakBoleh => 'pemeriksaan kesiapannya menyatakan ia tidak boleh mengoperasikan unit',
                $sebelum > 0 => 'ini kejadian ke-'.($sebelum + 1).' dalam '.Kelelahan::JENDELA_ULANG_JAM.' jam',
                default => mb_strtolower(Kelelahan::JENIS_LELAH[$data['jenis']]).' tidak cukup ditegur lewat radio',
            };

            return back()->withErrors(['tindakan' => 'Tindakan terlalu ringan karena '.$sebab.'. Paling ringan: '
                .mb_strtolower(Kelelahan::TINDAKAN[Kelelahan::tindakanUntuk($min)][1]).'.']);
        }

        $l = AngkutLelah::create([
            'user_id' => auth()->id(), 'nama' => $nama, 'kunci' => $kunci,
            'angkut_alat_id' => $data['angkut_alat_id'] ?? $periksa?->angkut_alat_id, 'angkut_kesiapan_id' => $periksa?->id,
            'waktu' => $waktu, 'jenis' => $data['jenis'], 'sumber' => $data['sumber'],
            'tindakan' => $data['tindakan'], 'tingkat' => Kelelahan::tingkat($data['tindakan']), 'tingkat_minimum' => $min,
            'lokasi' => $data['lokasi'] ?? null, 'pencatat' => $data['pencatat'], 'catatan' => $data['catatan'] ?? null,
        ]);

        if ($data['tindakan'] === 'berhenti') {
            TindakLanjut::create([
                'company_id' => $l->company_id, 'user_id' => auth()->id(), 'modul' => 'angkutan',
                'kode_pemicu' => 'lelah-berhenti-'.$l->id,
                'judul' => "{$nama} dihentikan karena lelah: tinjau tidur, roster, dan kesehatannya",
                'prioritas' => 'tinggi', 'penanggung_jawab' => $data['pencatat'],
                'target_selesai' => Waktu::kini()->addDays(3)->toDateString(),
                'uraian' => Kelelahan::JENIS_LELAH[$data['jenis']].' pada '.$waktu->format('d M Y H:i').(filled($data['lokasi'] ?? null) ? ' di '.$data['lokasi'] : '').'.',
            ]);
        }
        ActivityLog::write('Catat kejadian kelelahan', $nama.' ('.$data['jenis'].')', 'angkutan');

        $pesan = 'Kejadian kelelahan tercatat.';
        if ($data['jenis'] === 'keluar-jalur') $pesan .= ' Keluar jalur adalah kejadian hampir celaka: laporkan juga sebagai insiden.';
        if ($data['tindakan'] === 'berhenti') $pesan .= ' Tindak lanjut peninjauan operator dibuat.';

        return back()->with('ok', $pesan);
    }

    public function hapusLelah(AngkutLelah $lelah)
    {
        $lelah->delete();
        ActivityLog::write('Hapus kejadian kelelahan', $lelah->nama, 'angkutan');

        return back()->with('ok', 'Kejadian dihapus.');
    }

    /* ═══════════ bantu ═══════════ */

    /**
     * Mode ketat SIMPER: begitu perusahaan punya satu saja SIMPER terbit,
     * operator wajib dipilih dari daftar pekerja dan SIMPER-nya harus
     * berlaku. Perusahaan yang belum memakai modul SIMPER tetap dapat
     * mengetik nama operator.
     */
    public static function modeKetat(): bool
    {
        return Simper::query()->where('status', 'terbit')->exists();
    }

    public static function simperBerlaku(int $pekerjaId): bool
    {
        return Simper::query()->where('pekerja_id', $pekerjaId)->where('status', 'terbit')->get()
            ->contains(fn (Simper $s) => $s->berlaku());
    }

    /** @return list<array{id:int,nama:string,induk:?string,berlaku:bool}> */
    private function pekerjaBersimper(): array
    {
        return Simper::query()->with('pekerja:id,nama,no_induk')->where('status', 'terbit')->get()
            ->filter(fn (Simper $s) => $s->pekerja !== null)
            ->groupBy('pekerja_id')
            ->map(fn (Collection $g) => [
                'id' => $g->first()->pekerja->id, 'nama' => $g->first()->pekerja->nama,
                'induk' => $g->first()->pekerja->no_induk, 'berlaku' => $g->contains(fn (Simper $s) => $s->berlaku()),
            ])
            ->sortBy('nama')->values()->take(1000)->all();
    }

    private function tanggal(Request $request): string
    {
        try {
            $t = Waktu::tanggal($request->input('tanggal'));
        } catch (\Throwable) {
            $t = null;
        }

        return $t?->toDateString() ?? Kelelahan::tanggalShift();
    }

    /**
     * @param Collection<int,AngkutLelah>    $kejadian  30 hari terakhir
     * @param Collection<int,AngkutKesiapan> $periksa   30 hari terakhir
     */
    private function grafik(Carbon $kini, Collection $kejadian, Collection $periksa): array
    {
        $perJam = array_fill(0, 24, 0);
        foreach ($kejadian as $l) {
            if ($l->waktu) $perJam[(int) $l->waktu->format('G')]++;
        }

        $periksaPerTanggal = $periksa->groupBy(fn ($k) => $k->tanggal?->toDateString());
        $kejadianPerTanggal = $kejadian->countBy(fn ($l) => Kelelahan::tanggalShift($l->waktu));
        $tren = [];
        for ($i = 29; $i >= 0; $i--) {
            $t = $kini->copy()->subDays($i)->toDateString();
            $hari = $periksaPerTanggal->get($t, collect());
            $tren[] = [
                'tanggal' => Carbon::parse($t)->format('d/m'),
                'periksa' => $hari->count(),
                'pantau' => $hari->where('hasil', 'pantau')->count(),
                'tidak' => $hari->where('hasil', 'tidak-layak')->count(),
                'kejadian' => (int) $kejadianPerTanggal->get($t, 0),
            ];
        }

        $berulang = $kejadian->groupBy('kunci')->filter(fn ($g) => $g->count() >= Kelelahan::BERULANG_30_HARI)
            ->map(fn ($g) => [
                'nama' => $g->first()->nama, 'n' => $g->count(),
                'berat' => $g->whereIn('jenis', Kelelahan::JENIS_BERAT)->count(),
                'terakhir' => $g->first()->waktu?->format('d M H:i'),
            ])->sortByDesc('n')->values()->all();

        $tidurShift = $periksa->groupBy('shift')->sortKeys()->map(fn ($g, $s) => [
            'shift' => (string) $s, 'n' => $g->count(), 'rata' => round((float) $g->avg('tidur_24'), 1),
            'kurang' => $g->filter(fn ($k) => $k->tidur_24 < Kelelahan::TIDUR_24_MIN)->count(),
        ])->values()->all();

        return [
            'perJam' => $perJam,
            'tren' => $tren,
            'hasil' => [
                'layak' => $periksa->where('hasil', 'layak')->count(),
                'pantau' => $periksa->where('hasil', 'pantau')->count(),
                'tidak' => $periksa->where('hasil', 'tidak-layak')->count(),
            ],
            'jenis' => $kejadian->countBy('jenis')->sortDesc()->map(fn ($n, $k) => ['teks' => Kelelahan::JENIS_LELAH[$k] ?? $k, 'n' => $n])->values()->all(),
            'berulang' => $berulang,
            'tidurShift' => $tidurShift,
        ];
    }

    /** Pemeriksaan tujuh hari terakhir di luar tanggal yang dibuka, untuk dibandingkan. */
    private function riwayatPeriksa(Carbon $kini): array
    {
        return AngkutKesiapan::query()->where('tanggal', '>=', $kini->copy()->subDays(6)->toDateString())
            ->get(['tanggal', 'hasil'])->groupBy(fn ($k) => $k->tanggal?->toDateString())
            ->sortKeysDesc()
            ->map(fn ($g, $t) => [
                'tanggal' => $t, 'label' => Carbon::parse($t)->format('d M'), 'n' => $g->count(),
                'tidak' => $g->where('hasil', 'tidak-layak')->count(), 'pantau' => $g->where('hasil', 'pantau')->count(),
            ])->values()->all();
    }
}
