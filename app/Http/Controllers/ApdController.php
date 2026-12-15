<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\ApdDistribusi;
use App\Models\ApdKebutuhan;
use App\Models\ApdObservasi;
use App\Models\Company;
use App\Models\GudangBarang;
use App\Models\GudangMutasi;
use App\Models\Miners\Jabatan;
use App\Models\Miners\Pekerja;
use App\Models\User;
use App\Rules\BukanMasaDepan;
use App\Rules\DalamPerusahaan;
use App\Support\Apd;
use App\Support\Gudang;
use App\Support\KopDokumen;
use App\Support\PeringatanApd;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * APD pekerja (Update 81): dasbor, matriks kebutuhan per jabatan, keadaan
 * APD tiap pekerja, dan penyerahan APD dari stok Gudang beserta
 * pengembaliannya. Observasi kepatuhan dan pemusnahan ada di
 * ApdPantauController.
 *
 * Seluruh angka dihitung di App\Support\Apd, sama untuk dasbor, daftar
 * pekerja, kartu pekerja, dan peringatan.
 */
class ApdController extends Controller
{
    /** @return array<string,string> */
    public static function tautanNav(): array
    {
        return [
            'dasbor'     => route('gudang.apd'),
            'matriks'    => route('gudang.apd.matriks'),
            'pekerja'    => route('gudang.apd.pekerja'),
            'kepatuhan'  => route('gudang.apd.kepatuhan'),
            'pemusnahan' => route('gudang.apd.pemusnahan'),
            'barang'     => route('gudang.barang', ['kategori' => 'apd']),
            'kartu'      => route('gudang.apd.kartu', ['pekerja' => '__ID__']),
        ];
    }

    /**
     * Satu baris pekerja untuk daftar dan dasbor.
     *
     * @param  array{pekerja:Pekerja, keadaan:array}  $s
     * @return array<string,mixed>
     */
    public static function barisPekerja(array $s): array
    {
        $p = $s['pekerja'];
        $k = $s['keadaan'];
        $berikut = collect($k['baris'])->filter(fn (array $b) => $b['sisa'] !== null)->sortBy('sisa')->first();

        return [
            'id'           => $p->id,
            'nama'         => $p->nama,
            'induk'        => $p->no_induk,
            'jabatan'      => $p->jabatan?->nama,
            'departemen'   => $p->departemen?->nama,
            'mitra'        => $p->subkontraktor?->nama,
            'keadaan'      => $k['keadaan'],
            'keadaanLabel' => Apd::KEADAAN[$k['keadaan']] ?? $k['keadaan'],
            'kurang'       => $k['kurang'],
            'tempo'        => $k['tempo'],
            'segera'       => $k['segera'],
            'berikut'      => $berikut ? ['jenis' => $berikut['nama'], 'tanggal' => $berikut['jatuhTempo'], 'sisa' => $berikut['sisa']] : null,
            'jenis'        => array_map(fn (array $b) => [
                'jenis' => $b['jenis'], 'nama' => $b['nama'], 'status' => $b['status'], 'sifat' => $b['sifat'],
            ], array_values(array_filter($k['baris'], fn (array $b) => $b['status'] !== 'opsional'))),
        ];
    }

    /** Urutan kedesakan keadaan pekerja. */
    private static function urutKeadaan(string $k): int
    {
        return array_search($k, array_keys(Apd::KEADAAN), true) ?: 0;
    }

    /* ══════════════ dasbor ══════════════ */

    public function index()
    {
        $hari = Apd::hari(Waktu::kini());
        $barisMatriks = ApdKebutuhan::query()->orderBy('id')->get();
        $semua = Apd::keadaanSemua($hari, $barisMatriks);
        $barang = Apd::barangApd();
        $stok = Apd::stokPerJenis($barang);
        $perkiraan = Apd::perkiraan($semua, $stok, $hari);

        $dihitung = $semua->filter(fn (array $s) => !in_array($s['keadaan']['keadaan'], ['tanpa_matriks', 'tanpa_jabatan'], true));
        $lengkap = $dihitung->filter(fn (array $s) => in_array($s['keadaan']['keadaan'], ['lengkap', 'segera'], true))->count();

        // Penyerahan dan kepatuhan 12 bulan terakhir.
        $awal = $hari->copy()->startOfMonth()->subMonthsNoOverflow(11);
        $bulan = [];
        for ($b = $awal->copy(); $b->lte($hari); $b->addMonthNoOverflow()) {
            $bulan[$b->format('Y-m')] = $b->translatedFormat('M y');
        }
        $serah = ApdDistribusi::query()->where('tanggal', '>=', $awal->toDateString())->get(['tanggal', 'alasan', 'jumlah']);
        $kelompok = fn (string $alasan) => match ($alasan) {
            'baru' => 'baru', 'tambahan' => 'tambahan', default => 'ganti',
        };
        $tren = ['label' => array_values($bulan), 'baru' => [], 'ganti' => [], 'tambahan' => [], 'kepatuhan' => [], 'observasi' => []];
        $obs = ApdObservasi::query()->where('waktu', '>=', $awal->format('Y-m-d H:i:s'))->get();
        foreach (array_keys($bulan) as $ym) {
            $di = $serah->filter(fn (ApdDistribusi $d) => $d->tanggal?->format('Y-m') === $ym);
            foreach (['baru', 'ganti', 'tambahan'] as $g) {
                $tren[$g][] = (int) $di->filter(fn (ApdDistribusi $d) => $kelompok($d->alasan) === $g)->sum('jumlah');
            }
            $o = $obs->filter(fn (ApdObservasi $x) => $x->waktu?->format('Y-m') === $ym);
            $tren['kepatuhan'][] = Apd::rekapKepatuhan($o)['persen'];
            $tren['observasi'][] = $o->count();
        }

        $tigaPuluh = $hari->copy()->subDays(Apd::HARI_OBSERVASI)->format('Y-m-d H:i:s');
        $sembilanPuluh = $hari->copy()->subDays(90)->format('Y-m-d H:i:s');
        $rekap30 = Apd::rekapKepatuhan($obs->filter(fn (ApdObservasi $x) => $x->waktu?->format('Y-m-d H:i:s') >= $tigaPuluh));
        $rekap90 = Apd::rekapKepatuhan(ApdObservasi::query()->where('waktu', '>=', $sembilanPuluh)->get());

        $tunggu = ApdDistribusi::query()->where('status', 'kembali')->whereNull('pemusnahan_id')->where('kondisi', '!=', 'baik')->get(['jumlah', 'kondisi']);

        $perlu = $semua->filter(fn (array $s) => in_array($s['keadaan']['keadaan'], ['kurang', 'tempo', 'segera'], true))
            ->sortBy(fn (array $s) => sprintf('%d-%05d', self::urutKeadaan($s['keadaan']['keadaan']), 50000 + (int) (collect($s['keadaan']['baris'])->min('sisa') ?? 49999)))
            ->take(12)->map(fn (array $s) => self::barisPekerja($s))->values();

        return Inertia::render('Gudang/Apd', [
            'judul'    => 'APD Pekerja',
            'subjudul' => 'Kebutuhan per jabatan, penyerahan dari gudang, masa pakai, kepatuhan, dan pemusnahan',

            'ringkas' => [
                'pekerja'        => $semua->count(),
                'dihitung'       => $dihitung->count(),
                'lengkap'        => $lengkap,
                'persenLengkap'  => Apd::persen($lengkap, $dihitung->count()),
                'kurang'         => $semua->filter(fn (array $s) => $s['keadaan']['keadaan'] === 'kurang')->count(),
                'tanpaMatriks'   => $semua->filter(fn (array $s) => in_array($s['keadaan']['keadaan'], ['tanpa_matriks', 'tanpa_jabatan'], true))->count(),
                'tempo'          => (int) $semua->sum(fn (array $s) => $s['keadaan']['tempo']),
                'segera'         => (int) $semua->sum(fn (array $s) => $s['keadaan']['segera']),
                'kepatuhan30'    => $rekap30['persen'],
                'observasi30'    => $rekap30['observasi'],
                'diamati30'      => $rekap30['diamati'],
                'tunggu'         => (int) $tunggu->sum('jumlah'),
                'tungguB3'       => (int) $tunggu->where('kondisi', 'terkontaminasi')->sum('jumlah'),
                'serahBulanIni'  => (int) end($tren['baru']) + (int) end($tren['ganti']) + (int) end($tren['tambahan']),
                'jabatanMatriks' => Apd::matriks(Apd::perusahaanKini(), $barisMatriks)->count(),
            ],
            'perkiraan' => $perkiraan,
            'tren'      => $tren,
            'perJenis'  => $rekap90['perJenis'],
            'perlu'     => $perlu,
            'alerts'    => PeringatanApd::susun(null, $semua, $perkiraan),
            'opsi'      => [
                'target'        => Apd::TARGET_KEPATUHAN,
                'batasGawat'    => Apd::BATAS_GAWAT,
                'hariSegera'    => Apd::HARI_SEGERA,
                'hariPerkiraan' => Apd::HARI_PERKIRAAN,
            ],
            'tautan' => self::tautanNav(),
        ]);
    }

    /* ══════════════ matriks per jabatan ══════════════ */

    public function matriks()
    {
        $matriks = Apd::matriks(Apd::perusahaanKini());
        $pekerja = Pekerja::query()->aktif()->whereNotNull('jabatan_id')
            ->selectRaw('jabatan_id, count(*) as n')->groupBy('jabatan_id')->pluck('n', 'jabatan_id');

        $jabatan = Jabatan::query()->terpakai()->get()->map(function (Jabatan $j) use ($matriks, $pekerja) {
            $baris = $matriks->get((int) $j->id, collect());

            return [
                'id'      => $j->id,
                'nama'    => $j->nama,
                'pekerja' => (int) ($pekerja[$j->id] ?? 0),
                'sumber'  => $baris->isEmpty() ? null : ($baris->first()->company_id === null ? 'bersama' : 'sendiri'),
                'sel'     => $baris->mapWithKeys(fn (ApdKebutuhan $k) => [$k->jenis => [
                    'sifat' => $k->sifat, 'jumlah' => (int) $k->jumlah, 'keterangan' => $k->keterangan,
                ]])->all(),
            ];
        })->sortBy(fn (array $j) => [$j['pekerja'] > 0 ? 0 : 1, $j['sel'] === [] ? 1 : 0])->values();

        return Inertia::render('Gudang/ApdMatriks', [
            'judul'    => 'Matriks APD per Jabatan',
            'subjudul' => 'Identifikasi kebutuhan APD, Permenakertrans PER.08/MEN/VII/2010 Pasal 7 ayat (2) huruf a',

            'jabatan'  => $jabatan,
            'jenis'    => array_map(fn (string $k) => ['kunci' => $k, 'nama' => Apd::JENIS[$k][0], 'contoh' => Apd::JENIS[$k][1]], array_keys(Apd::JENIS)),
            'stok'     => Apd::stokPerJenis(),
            'opsi'     => ['sifat' => array_map(fn ($k, $v) => ['nilai' => $k, 'label' => $v], array_keys(Apd::SIFAT), Apd::SIFAT)],
            'bolehUbah' => Apd::bolehKelola(auth()->user()),
            'tautan'   => self::tautanNav() + [
                'simpan' => route('gudang.apd.matriks.simpan', ['jabatan' => '__ID__']),
            ],
        ]);
    }

    public function simpanMatriks(Request $request, Jabatan $jabatan)
    {
        $u = $request->user();
        abort_unless(Apd::bolehKelola($u), 403, 'Matriks APD diatur admin, KTT, atau petugas OHSE.');

        $data = $request->validate([
            'sel'              => ['nullable', 'array'],
            'sel.*.sifat'      => ['nullable', Rule::in(array_keys(Apd::SIFAT))],
            'sel.*.jumlah'     => ['nullable', 'integer', 'min:1', 'max:20'],
            'sel.*.keterangan' => ['nullable', 'string', 'max:200'],
        ]);

        $sel = [];
        foreach (array_keys(Apd::JENIS) as $j) {
            $isi = $data['sel'][$j] ?? null;
            if (!is_array($isi) || blank($isi['sifat'] ?? null)) continue;
            if ($isi['sifat'] === 'kondisional' && blank($isi['keterangan'] ?? null)) {
                throw ValidationException::withMessages(["sel.{$j}.keterangan" => 'Sebutkan kapan '.mb_strtolower(Apd::namaJenis($j)).' dipakai, mis. "bekerja di ketinggian lebih dari 1,8 m".']);
            }
            $sel[$j] = $isi;
        }

        $milik = Apd::perusahaanKini($u);
        DB::transaction(function () use ($jabatan, $sel, $milik) {
            ApdKebutuhan::query()->where('jabatan_id', $jabatan->id)->where('company_id', $milik)->delete();
            foreach ($sel as $j => $isi) {
                ApdKebutuhan::query()->create([
                    'company_id' => $milik,
                    'jabatan_id' => $jabatan->id,
                    'jenis'      => $j,
                    'sifat'      => $isi['sifat'],
                    'jumlah'     => (int) ($isi['jumlah'] ?? 1) ?: 1,
                    'keterangan' => filled($isi['keterangan'] ?? null) ? trim((string) $isi['keterangan']) : null,
                ]);
            }
        });

        ActivityLog::write('Matriks APD', "{$jabatan->nama}: ".count($sel).' jenis', 'gudang');

        return back()->with('sukses', "Matriks APD {$jabatan->nama} tersimpan: ".count($sel).' jenis.');
    }

    /* ══════════════ daftar pekerja ══════════════ */

    public function pekerja(Request $request)
    {
        $hari = Apd::hari(Waktu::kini());
        $semua = Apd::keadaanSemua($hari);

        $cari = mb_strtolower(trim((string) $request->query('q', '')));
        $jabatan = (int) $request->query('jabatan', 0);
        $keadaan = (string) $request->query('keadaan', '');
        if (!isset(Apd::KEADAAN[$keadaan])) $keadaan = '';

        $saring = $semua->filter(function (array $s) use ($cari, $jabatan, $keadaan) {
            $p = $s['pekerja'];
            if ($jabatan && (int) $p->jabatan_id !== $jabatan) return false;
            if ($keadaan !== '' && $s['keadaan']['keadaan'] !== $keadaan) return false;
            if ($cari !== '') {
                $teks = mb_strtolower(implode(' ', [$p->nama, $p->no_induk, $p->nik, $p->subkontraktor?->nama]));
                if (!str_contains($teks, $cari)) return false;
            }

            return true;
        })->sortBy(fn (array $s) => sprintf('%d-%s', self::urutKeadaan($s['keadaan']['keadaan']), mb_strtolower((string) $s['pekerja']->nama)))->values();

        $per = 25;
        $akhir = max(1, (int) ceil($saring->count() / $per));
        $kini = min($akhir, max(1, (int) $request->query('page', 1)));

        $hitung = [];
        foreach (array_keys(Apd::KEADAAN) as $k) {
            $hitung[$k] = $semua->filter(fn (array $s) => $s['keadaan']['keadaan'] === $k)->count();
        }

        return Inertia::render('Gudang/ApdPekerja', [
            'judul'    => 'APD per Pekerja',
            'subjudul' => 'Kelengkapan dan masa pakai APD tiap pekerja aktif',

            'pekerja' => $saring->forPage($kini, $per)->map(fn (array $s) => self::barisPekerja($s))->values(),
            'halaman' => ['kini' => $kini, 'akhir' => $akhir, 'total' => $saring->count()],
            'hitung'  => $hitung,
            'f'       => ['q' => (string) $request->query('q', ''), 'jabatan' => $jabatan ?: '', 'keadaan' => $keadaan],
            'opsi'    => [
                'jabatan' => $semua->map(fn (array $s) => $s['pekerja']->jabatan)->filter()->unique('id')->sortBy('nama')
                    ->map(fn (Jabatan $j) => ['nilai' => (string) $j->id, 'label' => $j->nama])->values(),
                'keadaan' => array_map(fn ($k, $v) => ['nilai' => $k, 'label' => $v], array_keys(Apd::KEADAAN), Apd::KEADAAN),
                'hariSegera' => Apd::HARI_SEGERA,
            ],
            'tautan' => self::tautanNav(),
        ]);
    }

    /* ══════════════ kartu APD seorang pekerja ══════════════ */

    /** Penyerahan yang masih boleh dibatalkan pengguna ini: hari yang sama, oleh pencatatnya atau admin. */
    public static function bolehBatal(ApdDistribusi $d, ?User $u, ?Carbon $hari = null): bool
    {
        if (!Apd::bolehKelola($u) || $d->status !== 'dipakai' || $d->pemusnahan_id !== null) return false;
        if (!$u->isAdmin() && (int) $d->user_id !== (int) $u->id) return false;
        $hari = Apd::hari($hari ?? Waktu::kini());
        if (Apd::hari(Waktu::lokal($d->created_at))?->toDateString() !== $hari->toDateString()) return false;
        if ($d->menggantikan_id !== null && $d->menggantikan?->pemusnahan_id !== null) return false;

        return true;
    }

    /** @return array<string,mixed> */
    private function dataKartu(Pekerja $pekerja, Carbon $hari): array
    {
        $pekerja->load(['jabatan:id,nama', 'departemen:id,nama', 'subkontraktor:id,nama']);
        $kebutuhan = Apd::kebutuhanPekerja($pekerja);
        $riwayat = ApdDistribusi::query()
            ->with(['barang:id,kode,nama,satuan', 'mutasi:id,nomor', 'pemusnahan:id,nomor', 'menggantikan:id,pemusnahan_id'])
            ->where('pekerja_id', $pekerja->id)->orderByDesc('tanggal')->orderByDesc('id')->get();
        $dipakai = $riwayat->where('status', 'dipakai')->values();
        $keadaan = Apd::keadaan($pekerja, $kebutuhan, $dipakai, $hari);

        return [$pekerja, $kebutuhan, $riwayat, $dipakai, $keadaan];
    }

    public function kartu(Request $request, Pekerja $pekerja)
    {
        $u = $request->user();
        $hari = Apd::hari(Waktu::kini());
        [$pekerja, , $riwayat, $dipakai, $keadaan] = $this->dataKartu($pekerja, $hari);

        return Inertia::render('Gudang/ApdKartu', [
            'judul'    => 'APD · '.$pekerja->nama,
            'subjudul' => implode(' · ', array_filter([$pekerja->no_induk, $pekerja->jabatan?->nama, $pekerja->subkontraktor?->nama])) ?: 'Kartu APD pekerja',

            'pekerja' => [
                'id'          => $pekerja->id,
                'nama'        => $pekerja->nama,
                'induk'       => $pekerja->no_induk,
                'jabatan'     => $pekerja->jabatan?->nama,
                'departemen'  => $pekerja->departemen?->nama,
                'mitra'       => $pekerja->subkontraktor?->nama,
                'aktif'       => $pekerja->aktif(),
                'statusLabel' => Pekerja::STATUS[$pekerja->status] ?? $pekerja->status,
            ],
            'keadaan' => $keadaan + ['label' => Apd::KEADAAN[$keadaan['keadaan']] ?? $keadaan['keadaan']],
            'dipakai' => $dipakai->map(fn (ApdDistribusi $d) => $d->toView($hari) + ['bolehBatal' => self::bolehBatal($d, $u, $hari)])->values(),
            'riwayat' => $riwayat->map(fn (ApdDistribusi $d) => $d->toView($hari))->values(),
            'barang'  => Apd::barangApd()->filter(fn (GudangBarang $b) => filled($b->jenis_apd))->map(fn (GudangBarang $b) => [
                'id'         => $b->id,
                'kode'       => $b->kode,
                'nama'       => $b->nama,
                'jenis'      => $b->jenis_apd,
                'jenisLabel' => Apd::namaJenis($b->jenis_apd),
                'satuan'     => $b->satuan,
                'ukuran'     => $b->ukuran,
                'masaPakai'  => $b->masa_pakai_bulan,
                'stok'       => Gudang::stok($b),
            ])->values(),
            'opsi' => [
                'alasan'      => array_map(fn ($k, $v) => ['nilai' => $k, 'label' => $v], array_keys(Apd::ALASAN), Apd::ALASAN),
                'alasanGanti' => Apd::ALASAN_GANTI,
                'kondisi'     => array_map(fn ($k, $v) => ['nilai' => $k, 'label' => $v], array_keys(Apd::KONDISI), Apd::KONDISI),
                'hariIni'     => $hari->toDateString(),
                'hariSegera'  => Apd::HARI_SEGERA,
            ],
            'bolehSerah'   => Apd::bolehKelola($u) && $pekerja->aktif(),
            'bolehKembali' => Apd::bolehKelola($u),
            'tautan' => self::tautanNav() + [
                'simpan'  => route('gudang.apd.distribusi.simpan', $pekerja),
                'kembali' => route('gudang.apd.distribusi.kembali', ['distribusi' => '__ID__']),
                'batal'   => route('gudang.apd.distribusi.batal', ['distribusi' => '__ID__']),
                'cetak'   => route('gudang.apd.kartu.cetak', $pekerja),
            ],
        ]);
    }

    public function cetakKartu(Pekerja $pekerja)
    {
        $hari = Apd::hari(Waktu::kini());
        [$pekerja, , $riwayat, , $keadaan] = $this->dataKartu($pekerja, $hari);
        $c = $pekerja->company_id ? Company::query()->find($pekerja->company_id) : null;

        return Inertia::render('Print/ApdKartu', [
            'dok'     => KopDokumen::cetak('apd-kartu', $c ?? $this->perusahaanKop()),
            'pekerja' => [
                'nama'       => $pekerja->nama,
                'induk'      => $pekerja->no_induk,
                'jabatan'    => $pekerja->jabatan?->nama,
                'departemen' => $pekerja->departemen?->nama,
                'mitra'      => $pekerja->subkontraktor?->nama,
            ],
            'keadaan' => $keadaan['baris'],
            'riwayat' => $riwayat->sortBy(fn (ApdDistribusi $d) => sprintf('%s-%08d', $d->tanggal?->format('Y-m-d'), $d->id))
                ->map(fn (ApdDistribusi $d) => $d->toView($hari))->values(),
            'dicetak' => Waktu::kini()->format('d-m-Y H:i').' '.Waktu::singkatan(),
            'kembali' => route('gudang.apd.kartu', $pekerja),
        ]);
    }

    /* ══════════════ penyerahan dan pengembalian ══════════════ */

    public function simpanDistribusi(Request $request, Pekerja $pekerja)
    {
        $u = $request->user();
        abort_unless(Apd::bolehKelola($u), 403, 'APD diserahkan dari gudang oleh admin, KTT, atau petugas OHSE.');

        $data = $request->validate([
            'barang_id'       => ['required', 'integer', new DalamPerusahaan('gudang_barang')],
            'tanggal'         => ['required', 'date', new BukanMasaDepan()],
            'jumlah'          => ['required', 'integer', 'min:1', 'max:50'],
            'ukuran'          => ['nullable', 'string', 'max:20'],
            'alasan'          => ['required', Rule::in(array_keys(Apd::ALASAN))],
            'menggantikan_id' => ['nullable', 'integer'],
            'kondisi'         => ['nullable', Rule::in(array_keys(Apd::KONDISI))],
            'catatan'         => ['nullable', 'string', 'max:300'],
            'awal'            => ['nullable', 'boolean'],
        ], [], ['barang_id' => 'barang APD', 'menggantikan_id' => 'APD lama']);

        /* Pencatatan awal: APD yang sudah dipegang pekerja sebelum modul ini
           dipakai, dan keluarnya sudah tercatat di Gudang. Tidak membuat
           mutasi keluar lagi, supaya stoknya tidak terpotong dua kali. */
        $awal = (bool) ($data['awal'] ?? false);
        if ($awal && in_array($data['alasan'], Apd::ALASAN_GANTI, true)) {
            throw ValidationException::withMessages(['awal' => 'Pencatatan awal hanya untuk APD yang sudah dipegang pekerja: pilih alasan pembagian pertama atau tambahan.']);
        }

        if (!$pekerja->aktif()) {
            throw ValidationException::withMessages(['barang_id' => 'Pekerja ini tidak aktif; APD hanya diserahkan kepada pekerja aktif.']);
        }

        $barang = GudangBarang::query()->with('mutasi')->find($data['barang_id']);
        if (!$barang || $barang->kategori !== 'apd' || !$barang->aktif || blank($barang->jenis_apd)) {
            throw ValidationException::withMessages(['barang_id' => 'Pilih barang APD aktif yang sudah diberi jenis di Gudang.']);
        }

        $tanggal = Waktu::tanggal($data['tanggal']);
        if ($pekerja->tanggal_masuk && $tanggal->lt(Apd::hari($pekerja->tanggal_masuk))) {
            throw ValidationException::withMessages(['tanggal' => 'Tanggal serah tidak boleh sebelum pekerja masuk ('.$pekerja->tanggal_masuk->format('d-m-Y').').']);
        }

        $stok = Gudang::stok($barang);
        if (!$awal && $data['jumlah'] > $stok) {
            throw ValidationException::withMessages(['jumlah' => 'Stok '.$barang->nama.' tersedia hanya '.Apd::angka($stok).' '.$barang->satuan.'. Catat penerimaannya di Gudang lebih dulu.']);
        }

        $jenis = (string) $barang->jenis_apd;
        $lama = null;
        if (in_array($data['alasan'], Apd::ALASAN_GANTI, true)) {
            $lama = filled($data['menggantikan_id'] ?? null)
                ? ApdDistribusi::query()->where('pekerja_id', $pekerja->id)->where('status', 'dipakai')->find($data['menggantikan_id'])
                : null;
            if (!$lama) {
                throw ValidationException::withMessages(['menggantikan_id' => 'Pilih APD lama yang digantikan.']);
            }
            if ($lama->jenis !== $jenis) {
                throw ValidationException::withMessages(['menggantikan_id' => 'APD lama harus sejenis dengan yang baru ('.mb_strtolower(Apd::namaJenis($jenis)).').']);
            }
            if ($lama->tanggal && $tanggal->lt(Apd::hari($lama->tanggal))) {
                throw ValidationException::withMessages(['tanggal' => 'Tanggal ganti tidak boleh sebelum APD lamanya diserahkan ('.$lama->tanggal->format('d-m-Y').').']);
            }
            if ($data['alasan'] !== 'ganti_hilang' && (blank($data['kondisi'] ?? null) || $data['kondisi'] === 'baik')) {
                throw ValidationException::withMessages(['kondisi' => 'Pilih keadaan APD lama yang dikembalikan: aus, rusak, atau terkontaminasi B3.']);
            }
        } elseif ($data['alasan'] === 'baru'
            && ApdDistribusi::query()->where('pekerja_id', $pekerja->id)->where('status', 'dipakai')->where('jenis', $jenis)->exists()) {
            throw ValidationException::withMessages(['alasan' => 'Pekerja ini sudah memegang '.mb_strtolower(Apd::namaJenis($jenis)).'. Pilih salah satu alasan ganti, atau tambahan.']);
        }

        $d = DB::transaction(function () use ($pekerja, $barang, $data, $tanggal, $lama, $jenis, $u, $awal) {
            $mutasi = $awal ? null : GudangMutasi::query()->create([
                'company_id'  => $barang->company_id,
                'barang_id'   => $barang->id,
                'jenis'       => 'keluar',
                'tanggal'     => $tanggal->toDateString(),
                'nomor'       => Gudang::nomorBerikut('keluar'),
                'jumlah'      => $data['jumlah'],
                'pihak'       => mb_strimwidth($pekerja->nama.($pekerja->no_induk ? " ({$pekerja->no_induk})" : ''), 0, 160),
                'penerima_id' => $pekerja->user_id,
                'keterangan'  => 'APD pekerja: '.Apd::ALASAN[$data['alasan']].($lama ? ', menggantikan serah '.$lama->tanggal?->format('d-m-Y') : ''),
                'user_id'     => $u->id,
            ]);

            $d = ApdDistribusi::query()->create([
                'company_id'       => $pekerja->company_id ?? $barang->company_id ?? $u->company_id,
                'pekerja_id'       => $pekerja->id,
                'barang_id'        => $barang->id,
                'gudang_mutasi_id' => $mutasi?->id,
                'menggantikan_id'  => $lama?->id,
                'user_id'          => $u->id,
                'jenis'            => $jenis,
                'tanggal'          => $tanggal->toDateString(),
                'jumlah'           => $data['jumlah'],
                'ukuran'           => filled($data['ukuran'] ?? null) ? $data['ukuran'] : $barang->ukuran,
                'alasan'           => $data['alasan'],
                'jatuh_tempo'      => Apd::jatuhTempo($tanggal, $barang->masa_pakai_bulan)?->toDateString(),
                'status'           => 'dipakai',
                'catatan'          => $data['catatan'] ?? null,
            ]);

            $lama?->update([
                'status'       => $data['alasan'] === 'ganti_hilang' ? 'hilang' : 'kembali',
                'kembali_pada' => $tanggal->toDateString(),
                'kondisi'      => $data['alasan'] === 'ganti_hilang' ? null : $data['kondisi'],
            ]);

            return $d;
        });

        ActivityLog::write('Serah APD', "{$pekerja->nama}: {$barang->nama} × {$d->jumlah} ({$d->alasan})"
            .($awal ? ', pencatatan awal tanpa mutasi gudang' : ''), 'gudang');

        return back()->with('sukses', "{$barang->nama} × {$d->jumlah} ".($awal ? 'tercatat dipegang' : 'diserahkan kepada')." {$pekerja->nama}"
            .($d->jatuh_tempo ? ', masa pakai sampai '.$d->jatuh_tempo->format('d-m-Y') : '').'.');
    }

    public function kembalikan(Request $request, ApdDistribusi $distribusi)
    {
        abort_unless(Apd::bolehKelola($request->user()), 403, 'Pengembalian APD dicatat admin, KTT, atau petugas OHSE.');

        $data = $request->validate([
            'status'  => ['required', Rule::in(['kembali', 'hilang'])],
            'tanggal' => ['required', 'date', new BukanMasaDepan()],
            'kondisi' => ['nullable', Rule::in(array_keys(Apd::KONDISI))],
        ]);

        if ($distribusi->status !== 'dipakai') {
            throw ValidationException::withMessages(['status' => 'APD ini sudah tidak tercatat dipakai.']);
        }
        $tanggal = Waktu::tanggal($data['tanggal']);
        if ($distribusi->tanggal && $tanggal->lt(Apd::hari($distribusi->tanggal))) {
            throw ValidationException::withMessages(['tanggal' => 'Tanggal kembali tidak boleh sebelum APD-nya diserahkan ('.$distribusi->tanggal->format('d-m-Y').').']);
        }
        if ($data['status'] === 'kembali' && blank($data['kondisi'] ?? null)) {
            throw ValidationException::withMessages(['kondisi' => 'Pilih keadaan APD yang dikembalikan.']);
        }

        $distribusi->update([
            'status'       => $data['status'],
            'kembali_pada' => $tanggal->toDateString(),
            'kondisi'      => $data['status'] === 'hilang' ? null : $data['kondisi'],
        ]);

        $nama = $distribusi->pekerja?->nama;
        ActivityLog::write('Pengembalian APD', "{$nama}: ".Apd::namaJenis($distribusi->jenis)." ({$data['status']})", 'gudang');

        return back()->with('sukses', $data['status'] === 'hilang' ? 'APD tercatat hilang.' : 'APD tercatat kembali dan menunggu pemusnahan.');
    }

    public function batal(Request $request, ApdDistribusi $distribusi)
    {
        $u = $request->user();
        abort_unless(self::bolehBatal($distribusi, $u), 403, 'Penyerahan hanya dapat dibatalkan pada hari yang sama, oleh pencatatnya atau admin, selama APD-nya belum diganti atau dimusnahkan.');

        DB::transaction(function () use ($distribusi) {
            $lama = $distribusi->menggantikan;
            $lama?->update(['status' => 'dipakai', 'kembali_pada' => null, 'kondisi' => null]);

            $mutasi = $distribusi->mutasi;
            $distribusi->delete();
            $mutasi?->delete();
        });

        ActivityLog::write('Batal serah APD', ($distribusi->pekerja?->nama ?? '-').': '.Apd::namaJenis($distribusi->jenis), 'gudang');

        return back()->with('sukses', 'Penyerahan dibatalkan; stok gudang dan APD lamanya dipulihkan.');
    }
}
