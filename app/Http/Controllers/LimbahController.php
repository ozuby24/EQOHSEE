<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\LimbahAlokasi;
use App\Models\LimbahInspeksi;
use App\Models\LimbahJenis;
use App\Models\LimbahKeluar;
use App\Models\LimbahLaporan;
use App\Models\LimbahMasuk;
use App\Models\LimbahPihak;
use App\Models\LimbahTps;
use App\Models\User;
use App\Rules\BukanMasaDepan;
use App\Rules\DalamPerusahaan;
use App\Support\KopDokumen;
use App\Support\LimbahB3;
use App\Support\PeringatanLimbah;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Limbah B3 (Update 82): dasbor, logbook masuk dan keluar TPS, dan
 * cetak logbook. Data jenis, TPS, dan pihak berizin ada di
 * LimbahDaftarController; inspeksi TPS dan neraca semester di
 * LimbahPantauController.
 *
 * Aturan masa simpan, sisa per kelompok, dan neraca dihitung di
 * App\Support\LimbahB3, sama untuk seluruh halaman dan peringatan.
 */
class LimbahController extends Controller
{
    /** @return array<string,string> */
    public static function tautanNav(): array
    {
        return [
            'dasbor'  => route('lingkungan.limbah'),
            'logbook' => route('lingkungan.limbah.logbook'),
            'tps'     => route('lingkungan.limbah.tps'),
            'neraca'  => route('lingkungan.limbah.neraca'),
            'daftar'  => route('lingkungan.limbah.daftar'),
        ];
    }

    /* ══════════════ dasbor ══════════════ */

    public function index()
    {
        $hari = LimbahB3::hari(Waktu::kini());
        $bersisa = LimbahB3::bersisa()->with(['jenis', 'tps'])->get();
        $isi = LimbahB3::isiTps($bersisa, $hari);
        $tps = LimbahTps::query()->orderBy('kode')->get();
        $jenis = LimbahJenis::query()->orderBy('kode')->get()->keyBy('id');

        // Masuk dan keluar 12 bulan terakhir, dalam kilogram.
        $awal = $hari->copy()->startOfMonth()->subMonthsNoOverflow(11);
        $bulan = [];
        for ($b = $awal->copy(); $b->lte($hari); $b->addMonthNoOverflow()) {
            $bulan[$b->format('Y-m')] = $b->translatedFormat('M y');
        }
        $masuk = LimbahMasuk::query()->where('tanggal_masuk', '>=', $awal->toDateString())->get(['jenis_id', 'tanggal_masuk', 'jumlah']);
        $keluar = LimbahKeluar::query()->where('tanggal', '>=', $awal->toDateString())->get(['jenis_id', 'tanggal', 'jumlah', 'tujuan']);
        $kg = fn ($baris) => (float) ($jenis->get($baris->jenis_id)?->keKg((float) $baris->jumlah) ?? $baris->jumlah);
        $tren = ['label' => array_values($bulan), 'masuk' => [], 'keluar' => []];
        foreach (array_keys($bulan) as $ym) {
            $tren['masuk'][] = round($masuk->filter(fn (LimbahMasuk $m) => $m->tanggal_masuk?->format('Y-m') === $ym)->sum($kg), 1);
            $tren['keluar'][] = round($keluar->filter(fn (LimbahKeluar $k) => $k->tanggal?->format('Y-m') === $ym)->sum($kg), 1);
        }

        // Isi TPS per jenis, seluruh TPS.
        $perJenis = [];
        foreach ($isi as $t) {
            foreach ($t['jenis'] as $j) {
                $perJenis[$j['jenisId']] ??= ['label' => $j['label'], 'kg' => 0.0, 'terdekat' => null];
                $perJenis[$j['jenisId']]['kg'] += $j['kg'];
                if ($j['terdekat'] !== null) {
                    $perJenis[$j['jenisId']]['terdekat'] = min($perJenis[$j['jenisId']]['terdekat'] ?? PHP_INT_MAX, $j['terdekat']);
                }
            }
        }
        $stokJenis = collect($perJenis)->sortByDesc('kg')->map(fn (array $j) => [
            'label'   => $j['label'],
            'nilai'   => round($j['kg'], 1),
            'keadaan' => $j['terdekat'] === null ? 'netral' : ($j['terdekat'] < 0 ? 'gawat' : ($j['terdekat'] <= LimbahB3::HARI_SEGERA ? 'ingat' : 'baik')),
        ])->values();

        // Penyerahan 12 bulan per tujuan.
        $perTujuan = collect(LimbahB3::TUJUAN)->map(fn (string $nama, string $t) => [
            'label' => $nama,
            'nilai' => round($keluar->where('tujuan', $t)->sum($kg), 1),
        ])->filter(fn (array $x) => $x['nilai'] > 0)->values();

        $lewat = $bersisa->filter(fn (LimbahMasuk $m) => Waktu::sisaHari($m->batas_simpan, $hari) < 0);
        $segera = $bersisa->filter(function (LimbahMasuk $m) use ($hari) {
            $s = Waktu::sisaHari($m->batas_simpan, $hari);

            return $s !== null && $s >= 0 && $s <= LimbahB3::HARI_SEGERA;
        });
        $kgKelompok = fn (LimbahMasuk $m) => (float) $m->jenis?->keKg($m->sisa());

        $bulanIni = $hari->format('Y-m');
        [$tahunLalu, $semLalu] = LimbahB3::semesterLalu($hari);
        $laporanLalu = LimbahLaporan::query()->where('tahun', $tahunLalu)->where('semester', $semLalu)->first();
        $inspeksi30 = LimbahInspeksi::query()->where('waktu', '>=', $hari->copy()->subDays(30)->format('Y-m-d H:i:s'))->get(['skor']);

        return Inertia::render('Lingkungan/Limbah', [
            'judul'    => 'Limbah B3',
            'subjudul' => 'Penyimpanan sementara, masa simpan, penyerahan bermanifes, dan neraca semester (PP 22/2021, Permen LHK 6/2021)',

            'ringkas' => [
                'tersimpanKg'   => round($bersisa->sum($kgKelompok), 1),
                'kelompok'      => $bersisa->count(),
                'lewat'         => $lewat->count(),
                'lewatKg'       => round($lewat->sum($kgKelompok), 1),
                'segera'        => $segera->count(),
                'masukBulanIni' => round($masuk->filter(fn (LimbahMasuk $m) => $m->tanggal_masuk?->format('Y-m') === $bulanIni)->sum($kg), 1),
                'keluarBulanIni' => round($keluar->filter(fn (LimbahKeluar $k) => $k->tanggal?->format('Y-m') === $bulanIni)->sum($kg), 1),
                'tanpaManifes'  => LimbahKeluar::query()->where(fn ($q) => $q->whereNull('nomor_manifes')->orWhere('nomor_manifes', ''))->count(),
                'tanpaLabel'    => $bersisa->filter(fn (LimbahMasuk $m) => !$m->berlabel)->count(),
                'inspeksi30'    => $inspeksi30->count(),
                'skor30'        => $inspeksi30->whereNotNull('skor')->isNotEmpty() ? round((float) $inspeksi30->whereNotNull('skor')->avg('skor'), 1) : null,
                'semesterLalu'  => LimbahB3::namaSemester($tahunLalu, $semLalu),
                'dilaporkan'    => $laporanLalu?->tanggal_lapor?->format('d-m-Y'),
                'jenisAktif'    => $jenis->where('aktif', true)->count(),
            ],
            'tren'      => $tren,
            'stokJenis' => $stokJenis,
            'perTujuan' => $perTujuan,
            'tps'       => $tps->where('aktif', true)->map(fn (LimbahTps $t) => [
                'id'        => $t->id,
                'kode'      => $t->kode,
                'nama'      => $t->nama,
                'kapasitas' => $t->kapasitas_kg,
                'kg'        => $isi[$t->id]['kg'] ?? 0.0,
                'persen'    => LimbahB3::persenIsi($isi[$t->id]['kg'] ?? 0.0, $t->kapasitas_kg),
                'kelompok'  => $isi[$t->id]['kelompok'] ?? 0,
                'jenis'     => $isi[$t->id]['jenis'] ?? [],
            ])->values(),
            'terdekat' => $bersisa->sortBy(fn (LimbahMasuk $m) => $m->batas_simpan?->format('Y-m-d').sprintf('-%08d', $m->id))
                ->take(10)->map(fn (LimbahMasuk $m) => $m->toView($hari))->values(),
            'alerts' => PeringatanLimbah::susun(null, $bersisa),
            'opsi'   => [
                'hariSegera' => LimbahB3::HARI_SEGERA,
                'tpsIngat'   => LimbahB3::TPS_INGAT,
                'tpsGawat'   => LimbahB3::TPS_GAWAT,
            ],
            'bolehKelola' => LimbahB3::bolehKelola(auth()->user()),
            'tautan'      => self::tautanNav(),
        ]);
    }

    /* ══════════════ logbook ══════════════ */

    /** Rentang dan TPS yang disaring dari kueri; isian yang bukan tanggal diabaikan. */
    private function saring(Request $request, Carbon $hari): array
    {
        $tanggal = function (?string $v, Carbon $bawaan): Carbon {
            return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))
                ? LimbahB3::hari($v)
                : $bawaan;
        };
        $dari = $tanggal($request->query('dari'), $hari->copy()->startOfMonth()->subMonthsNoOverflow(2));
        $sampai = $tanggal($request->query('sampai'), $hari->copy());
        if ($sampai->lt($dari)) [$dari, $sampai] = [$sampai, $dari];
        $tps = (int) $request->query('tps') ?: null;
        if ($tps !== null && !LimbahTps::query()->whereKey($tps)->exists()) $tps = null;

        return [$dari, $sampai, $tps];
    }

    public function logbook(Request $request)
    {
        $u = $request->user();
        $hari = LimbahB3::hari(Waktu::kini());
        [$dari, $sampai, $tpsId] = $this->saring($request, $hari);
        $sesudah = $sampai->copy()->addDay()->toDateString();

        $tps = LimbahTps::query()->orderBy('kode')->get();
        $jenis = LimbahJenis::query()->orderBy('kode')->get();
        $pihak = LimbahPihak::query()->orderBy('nama')->get();
        $bersisa = LimbahB3::bersisa()->with(['jenis', 'tps'])->when($tpsId, fn ($q) => $q->where('tps_id', $tpsId))->get();

        $masuk = LimbahMasuk::query()->with(['jenis', 'tps'])->withSum('alokasis', 'jumlah')
            ->when($tpsId, fn ($q) => $q->where('tps_id', $tpsId))
            ->where('tanggal_masuk', '>=', $dari->toDateString())->where('tanggal_masuk', '<', $sesudah)
            ->orderByDesc('tanggal_masuk')->orderByDesc('id')->limit(300)->get();
        $keluar = LimbahKeluar::query()->with(['jenis', 'tps', 'pengangkut', 'penerima'])
            ->when($tpsId, fn ($q) => $q->where('tps_id', $tpsId))
            ->where('tanggal', '>=', $dari->toDateString())->where('tanggal', '<', $sesudah)
            ->orderByDesc('tanggal')->orderByDesc('id')->limit(300)->get();

        // Sisa per TPS dan jenis untuk isian penyerahan.
        $sisa = [];
        foreach (LimbahB3::isiTps($tpsId ? LimbahB3::bersisa()->with('jenis')->get() : $bersisa, $hari) as $t => $isi) {
            foreach ($isi['jenis'] as $j) $sisa[] = ['tpsId' => $t, 'jenisId' => $j['jenisId'], 'sisa' => $j['sisa'], 'satuan' => $j['satuan']];
        }

        return Inertia::render('Lingkungan/LimbahLogbook', [
            'judul'    => 'Logbook TPS Limbah B3',
            'subjudul' => 'Limbah masuk TPS dengan batas simpannya, dan penyerahan kepada pihak berizin',

            'saring'  => ['dari' => $dari->toDateString(), 'sampai' => $sampai->toDateString(), 'tps' => $tpsId],
            'bersisa' => $bersisa->map(fn (LimbahMasuk $m) => $m->toView($hari) + [
                'bolehBatal' => self::bolehBatalMasuk($m, $u, $hari),
                'bolehLabel' => !$m->berlabel && (LimbahB3::bolehKelola($u) || (int) $m->user_id === (int) $u?->id),
            ])->values(),
            'masuk'  => $masuk->map(fn (LimbahMasuk $m) => $m->toView($hari) + ['bolehBatal' => self::bolehBatalMasuk($m, $u, $hari)])->values(),
            'keluar' => $keluar->map(fn (LimbahKeluar $k) => $k->toView() + ['bolehBatal' => self::bolehBatalKeluar($k, $u, $hari)])->values(),
            'sisa'   => $sisa,
            'opsi'   => [
                'tps'   => $tps->where('aktif', true)->map(fn (LimbahTps $t) => ['id' => $t->id, 'label' => trim($t->kode.' · '.$t->nama, ' ·')])->values(),
                'semuaTps' => $tps->map(fn (LimbahTps $t) => ['id' => $t->id, 'label' => trim($t->kode.' · '.$t->nama, ' ·')])->values(),
                'jenis' => $jenis->where('aktif', true)->map(function (LimbahJenis $j) use ($hari) {
                    $masa = LimbahB3::masaSimpan($j, LimbahB3::laju($j, $hari));

                    return ['id' => $j->id, 'label' => $j->label(), 'satuan' => $j->satuan, 'masaHari' => $masa['hari'], 'masaDasar' => $masa['dasar']];
                })->values(),
                'pengangkut' => self::pilihanPihak($pihak, 'pengangkut', $hari),
                'penerima'   => collect(LimbahB3::PERAN_TUJUAN)->map(fn (string $peran) => self::pilihanPihak($pihak, $peran, $hari))->all(),
                'kemasan' => collect(LimbahB3::KEMASAN)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'tujuan'  => collect(LimbahB3::TUJUAN)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'hari'    => $hari->toDateString(),
            ],
            'bolehKelola' => LimbahB3::bolehKelola($u),
            'tautan' => self::tautanNav() + [
                'simpanMasuk'  => route('lingkungan.limbah.masuk.simpan'),
                'labelMasuk'   => route('lingkungan.limbah.masuk.label', ['masuk' => '__ID__']),
                'batalMasuk'   => route('lingkungan.limbah.masuk.batal', ['masuk' => '__ID__']),
                'simpanKeluar' => route('lingkungan.limbah.keluar.simpan'),
                'manifes'      => route('lingkungan.limbah.keluar.manifes', ['keluar' => '__ID__']),
                'batalKeluar'  => route('lingkungan.limbah.keluar.batal', ['keluar' => '__ID__']),
                'cetak'        => route('lingkungan.limbah.logbook.cetak'),
            ],
        ]);
    }

    /** Pihak aktif berperan itu yang izinnya berlaku hari ini. */
    private static function pilihanPihak(Collection $pihak, string $peran, Carbon $hari): array
    {
        return $pihak->filter(fn (LimbahPihak $p) => $p->aktif && $p->peran === $peran && $p->izinBerlakuPada($hari))
            ->map(fn (LimbahPihak $p) => ['id' => $p->id, 'label' => $p->nama.($p->nomor_izin ? ' · '.$p->nomor_izin : '')])
            ->values()->all();
    }

    public function cetakLogbook(Request $request)
    {
        $hari = LimbahB3::hari(Waktu::kini());
        [$dari, $sampai, $tpsId] = $this->saring($request, $hari);
        $sesudah = $sampai->copy()->addDay()->toDateString();
        $tps = $tpsId ? LimbahTps::query()->find($tpsId) : null;

        $masuk = LimbahMasuk::query()->with(['jenis', 'tps', 'alokasis.keluar'])
            ->when($tpsId, fn ($q) => $q->where('tps_id', $tpsId))
            ->where('tanggal_masuk', '>=', $dari->toDateString())->where('tanggal_masuk', '<', $sesudah)
            ->orderBy('tanggal_masuk')->orderBy('id')->get();
        $keluar = LimbahKeluar::query()->with(['jenis', 'tps', 'pengangkut', 'penerima'])
            ->when($tpsId, fn ($q) => $q->where('tps_id', $tpsId))
            ->where('tanggal', '>=', $dari->toDateString())->where('tanggal', '<', $sesudah)
            ->orderBy('tanggal')->orderBy('id')->get();
        $c = $tps?->company_id ? Company::query()->find($tps->company_id) : null;

        return Inertia::render('Print/LimbahLogbook', [
            'dok'     => KopDokumen::cetak('limbah-logbook', $c ?? $this->perusahaanKop($request)),
            'periode' => $dari->translatedFormat('j F Y').' sampai '.$sampai->translatedFormat('j F Y'),
            'tps'     => $tps ? trim($tps->kode.' · '.$tps->nama, ' ·') : 'Seluruh TPS',
            'masuk'   => $masuk->map(fn (LimbahMasuk $m) => $m->toView($hari) + [
                'keluarTanggal' => $m->alokasis->map(fn (LimbahAlokasi $a) => $a->keluar?->tanggal?->format('d-m-Y'))->filter()->unique()->implode(', '),
            ])->values(),
            'keluar'  => $keluar->map(fn (LimbahKeluar $k) => $k->toView())->values(),
            'dicetak' => Waktu::kini()->format('d-m-Y H:i').' '.Waktu::singkatan(),
            'kembali' => route('lingkungan.limbah.logbook', array_filter(['tps' => $tpsId, 'dari' => $dari->toDateString(), 'sampai' => $sampai->toDateString()])),
        ]);
    }

    /* ══════════════ logbook masuk ══════════════ */

    public function simpanMasuk(Request $request)
    {
        $data = $request->validate([
            'tps_id'             => ['required', 'integer', new DalamPerusahaan('limbah_tps')],
            'jenis_id'           => ['required', 'integer', new DalamPerusahaan('limbah_jenis')],
            'tanggal_dihasilkan' => ['required', 'date', new BukanMasaDepan()],
            'tanggal_masuk'      => ['required', 'date', 'after_or_equal:tanggal_dihasilkan', new BukanMasaDepan()],
            'sumber_kegiatan'    => ['nullable', 'string', 'max:150'],
            'jumlah'             => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'kemasan'            => ['required', Rule::in(array_keys(LimbahB3::KEMASAN))],
            'jumlah_kemasan'     => ['nullable', 'integer', 'min:0', 'max:60000'],
            'berlabel'           => ['nullable', 'boolean'],
            'catatan'            => ['nullable', 'string', 'max:300'],
        ], [], [
            'tps_id' => 'TPS', 'jenis_id' => 'jenis limbah', 'tanggal_dihasilkan' => 'tanggal dihasilkan', 'tanggal_masuk' => 'tanggal masuk TPS',
        ]);

        $tps = LimbahTps::query()->find($data['tps_id']);
        $jenis = LimbahJenis::query()->find($data['jenis_id']);
        if (!$tps || !$tps->aktif) throw ValidationException::withMessages(['tps_id' => 'Pilih TPS yang aktif.']);
        if (!$jenis || !$jenis->aktif) throw ValidationException::withMessages(['jenis_id' => 'Pilih jenis limbah yang aktif.']);
        if ($jenis->company_id !== null && $tps->company_id !== null && (int) $jenis->company_id !== (int) $tps->company_id) {
            throw ValidationException::withMessages(['jenis_id' => 'Jenis limbah ini milik perusahaan lain dari TPS-nya.']);
        }

        $dihasilkan = Waktu::tanggal($data['tanggal_dihasilkan']);
        $tanggalMasuk = Waktu::tanggal($data['tanggal_masuk']);
        $jumlah = round((float) $data['jumlah'], 2);
        $masa = LimbahB3::masaSimpan($jenis, LimbahB3::laju($jenis, $dihasilkan, $jenis->keKg($jumlah)));
        $batas = LimbahB3::batasSimpan($dihasilkan, $masa['hari']);
        $perusahaan = $tps->company_id ?? $request->user()?->company_id;

        $m = LimbahMasuk::query()->create([
            'company_id'         => $perusahaan,
            'user_id'            => $request->user()?->id,
            'tps_id'             => $tps->id,
            'jenis_id'           => $jenis->id,
            'nomor'              => LimbahB3::nomor('masuk', $tanggalMasuk, $perusahaan ? (int) $perusahaan : null),
            'tanggal_dihasilkan' => $dihasilkan->toDateString(),
            'tanggal_masuk'      => $tanggalMasuk->toDateString(),
            'sumber_kegiatan'    => $data['sumber_kegiatan'] ?? null,
            'jumlah'             => $jumlah,
            'kemasan'            => $data['kemasan'],
            'jumlah_kemasan'     => $data['jumlah_kemasan'] ?? null,
            'berlabel'           => (bool) ($data['berlabel'] ?? false),
            'masa_simpan_hari'   => $masa['hari'],
            'dasar_masa'         => mb_strimwidth($masa['dasar'], 0, 120, ''),
            'batas_simpan'       => $batas->toDateString(),
            'catatan'            => $data['catatan'] ?? null,
        ]);

        ActivityLog::write('Limbah B3 masuk TPS', "{$m->nomor}: {$jenis->kode} ".LimbahB3::angka($jumlah)." {$jenis->satuan} ke {$tps->kode}", 'lingkungan');

        $sisa = Waktu::sisaHari($batas, LimbahB3::hari(Waktu::kini()));
        $pesan = "Tercatat {$m->nomor}. Batas simpan ".$batas->format('d-m-Y')." ({$masa['hari']} hari sejak dihasilkan).";
        if ($sisa !== null && $sisa < 0) $pesan .= ' Batas itu SUDAH LEWAT: serahkan secepatnya.';

        return back()->with('ok', $pesan);
    }

    public function labelMasuk(Request $request, LimbahMasuk $masuk)
    {
        $u = $request->user();
        abort_unless(LimbahB3::bolehKelola($u) || (int) $masuk->user_id === (int) $u?->id, 403);
        $masuk->update(['berlabel' => true]);

        return back()->with('ok', "Kemasan {$masuk->nomor} ditandai berlabel.");
    }

    /** Baris masuk yang boleh dibatalkan: hari pencatatannya, oleh pencatatnya atau pengelola, dan belum ada yang diserahkan. */
    public static function bolehBatalMasuk(LimbahMasuk $m, ?User $u, ?Carbon $hari = null): bool
    {
        if (!$u) return false;
        if (!LimbahB3::bolehKelola($u) && (int) $m->user_id !== (int) $u->id) return false;
        if (LimbahB3::hari(Waktu::lokal($m->created_at))?->toDateString() !== LimbahB3::hari($hari ?? Waktu::kini())->toDateString()) return false;

        return $m->keluarJumlah() <= 0;
    }

    public function batalMasuk(Request $request, LimbahMasuk $masuk)
    {
        abort_unless(self::bolehBatalMasuk($masuk, $request->user()), 403, 'Baris masuk hanya dapat dibatalkan pada hari pencatatannya dan bila belum ada yang diserahkan.');
        $nomor = $masuk->nomor;
        $masuk->delete();
        ActivityLog::write('Batalkan limbah B3 masuk', $nomor, 'lingkungan');

        return back()->with('ok', "Baris {$nomor} dibatalkan.");
    }

    /* ══════════════ logbook keluar ══════════════ */

    public function simpanKeluar(Request $request)
    {
        abort_unless(LimbahB3::bolehKelola($request->user()), 403, 'Penyerahan limbah B3 dicatat admin, KTT, atau petugas OHSE.');

        $data = $request->validate([
            'tps_id'        => ['required', 'integer', new DalamPerusahaan('limbah_tps')],
            'jenis_id'      => ['required', 'integer', new DalamPerusahaan('limbah_jenis')],
            'tanggal'       => ['required', 'date', new BukanMasaDepan()],
            'jumlah'        => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'tujuan'        => ['required', Rule::in(array_keys(LimbahB3::TUJUAN))],
            'pengangkut_id' => ['required', 'integer', new DalamPerusahaan('limbah_pihaks')],
            'penerima_id'   => ['required', 'integer', new DalamPerusahaan('limbah_pihaks')],
            'nomor_manifes' => ['nullable', 'string', 'max:60'],
            'kendaraan'     => ['nullable', 'string', 'max:40'],
            'catatan'       => ['nullable', 'string', 'max:300'],
        ], [], [
            'tps_id' => 'TPS', 'jenis_id' => 'jenis limbah', 'pengangkut_id' => 'pengangkut', 'penerima_id' => 'penerima', 'nomor_manifes' => 'nomor manifes',
        ]);

        $tanggal = Waktu::tanggal($data['tanggal']);
        $tps = LimbahTps::query()->findOrFail($data['tps_id']);
        $jenis = LimbahJenis::query()->findOrFail($data['jenis_id']);
        $pengangkut = LimbahPihak::query()->findOrFail($data['pengangkut_id']);
        $penerima = LimbahPihak::query()->findOrFail($data['penerima_id']);

        if ($pengangkut->peran !== 'pengangkut' || !$pengangkut->aktif) {
            throw ValidationException::withMessages(['pengangkut_id' => 'Pilih pihak aktif yang terdaftar sebagai pengangkut limbah B3.']);
        }
        if (!$pengangkut->izinBerlakuPada($tanggal)) {
            throw ValidationException::withMessages(['pengangkut_id' => "Izin {$pengangkut->nama} tidak berlaku pada tanggal itu (berlaku sampai ".$pengangkut->izin_berlaku_sampai?->format('d-m-Y').').']);
        }
        $peranPerlu = LimbahB3::PERAN_TUJUAN[$data['tujuan']];
        if ($penerima->peran !== $peranPerlu || !$penerima->aktif) {
            throw ValidationException::withMessages(['penerima_id' => 'Untuk '.mb_strtolower(LimbahB3::TUJUAN[$data['tujuan']]).', pilih pihak aktif yang terdaftar sebagai '.mb_strtolower(LimbahB3::PERAN[$peranPerlu]).'.']);
        }
        if (!$penerima->izinBerlakuPada($tanggal)) {
            throw ValidationException::withMessages(['penerima_id' => "Izin {$penerima->nama} tidak berlaku pada tanggal itu (berlaku sampai ".$penerima->izin_berlaku_sampai?->format('d-m-Y').').']);
        }

        $jumlah = round((float) $data['jumlah'], 2);
        $rencana = LimbahB3::rencanaAlokasi($tps->id, $jenis->id, $jumlah, $tanggal);
        if ($rencana === null) {
            $ada = LimbahB3::sisaDi($tps->id, $jenis->id, $tanggal);
            throw ValidationException::withMessages(['jumlah' => "Sisa {$jenis->kode} di {$tps->kode} yang sudah masuk pada tanggal itu hanya ".LimbahB3::angka($ada)." {$jenis->satuan}."]);
        }

        $perusahaan = $tps->company_id ?? $request->user()?->company_id;
        $k = DB::transaction(function () use ($request, $tps, $jenis, $pengangkut, $penerima, $tanggal, $jumlah, $data, $rencana, $perusahaan) {
            $k = LimbahKeluar::query()->create([
                'company_id'    => $perusahaan,
                'user_id'       => $request->user()?->id,
                'tps_id'        => $tps->id,
                'jenis_id'      => $jenis->id,
                'pengangkut_id' => $pengangkut->id,
                'penerima_id'   => $penerima->id,
                'nomor'         => LimbahB3::nomor('keluar', $tanggal, $perusahaan ? (int) $perusahaan : null),
                'tanggal'       => $tanggal->toDateString(),
                'jumlah'        => $jumlah,
                'tujuan'        => $data['tujuan'],
                'nomor_manifes' => filled($data['nomor_manifes'] ?? null) ? trim($data['nomor_manifes']) : null,
                'kendaraan'     => $data['kendaraan'] ?? null,
                'catatan'       => $data['catatan'] ?? null,
            ]);
            foreach ($rencana as $r) {
                LimbahAlokasi::query()->create(['keluar_id' => $k->id, 'masuk_id' => $r['masuk']->id, 'jumlah' => $r['jumlah']]);
            }

            return $k;
        });

        ActivityLog::write('Limbah B3 diserahkan', "{$k->nomor}: {$jenis->kode} ".LimbahB3::angka($jumlah)." {$jenis->satuan} kepada {$penerima->nama}", 'lingkungan');

        $pesan = "Penyerahan {$k->nomor} tercatat, mengeluarkan ".count($rencana).' kelompok tertua.';
        if (blank($k->nomor_manifes)) $pesan .= ' Lengkapi nomor manifesnya setelah diterima dari pengangkut.';

        return back()->with('ok', $pesan);
    }

    public function manifes(Request $request, LimbahKeluar $keluar)
    {
        abort_unless(LimbahB3::bolehKelola($request->user()), 403);
        $data = $request->validate(['nomor_manifes' => ['required', 'string', 'max:60']], [], ['nomor_manifes' => 'nomor manifes']);
        $keluar->update(['nomor_manifes' => trim($data['nomor_manifes'])]);
        ActivityLog::write('Nomor manifes limbah B3', "{$keluar->nomor}: {$keluar->nomor_manifes}", 'lingkungan');

        return back()->with('ok', "Nomor manifes {$keluar->nomor} tersimpan.");
    }

    /** Penyerahan yang boleh dibatalkan: hari pencatatannya, oleh pengelola. */
    public static function bolehBatalKeluar(LimbahKeluar $k, ?User $u, ?Carbon $hari = null): bool
    {
        if (!LimbahB3::bolehKelola($u)) return false;

        return LimbahB3::hari(Waktu::lokal($k->created_at))?->toDateString() === LimbahB3::hari($hari ?? Waktu::kini())->toDateString();
    }

    public function batalKeluar(Request $request, LimbahKeluar $keluar)
    {
        abort_unless(self::bolehBatalKeluar($keluar, $request->user()), 403, 'Penyerahan hanya dapat dibatalkan pada hari pencatatannya.');
        $nomor = $keluar->nomor;
        DB::transaction(function () use ($keluar) {
            $keluar->alokasis()->delete();
            $keluar->delete();
        });
        ActivityLog::write('Batalkan penyerahan limbah B3', $nomor, 'lingkungan');

        return back()->with('ok', "Penyerahan {$nomor} dibatalkan; limbahnya kembali tercatat di TPS.");
    }
}
