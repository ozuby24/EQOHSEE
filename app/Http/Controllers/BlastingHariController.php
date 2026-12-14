<?php

namespace App\Http\Controllers;

use App\Models\{ActivityLog, LedakJuru, LedakMisfire, LedakPengamanan, LedakPosJaga, LedakRencana, LedakUkur};
use App\Rules\{BukanMasaDepan, DalamPerusahaan};
use App\Support\{Alur, GudangHandak, Peledakan, Waktu};
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Peledakan tahap B (Update 71): pengamanan hari peledakan dan register
 * misfire.
 *
 * Urutannya dipaksakan: sirene awal, semua pos jaga melapor siap, area
 * terkunci, tembak, tunggu, periksa, baru aman. Tidak ada langkah yang
 * dapat dilewati, dan area tidak dapat dinyatakan aman selama masih ada
 * misfire yang belum ditangani.
 */
class BlastingHariController extends Controller
{
    public function hari()
    {
        // Jam setempat: tanggal rencana adalah tanggal setempat dan jam
        // misfire ditemukan disimpan sebagai jam setempat (JamSetempat).
        $kini = Waktu::kini();
        $rencana = LedakRencana::with(['pengamanan.pos', 'misfire.juru', 'juru', 'hasil'])
            ->whereIn('status', Alur::terhitung())
            ->where(function ($q) use ($kini) {
                $q->whereBetween('tanggal_rencana', [$kini->copy()->subDays(7)->toDateString(), $kini->copy()->addDays(7)->toDateString()])
                    ->orWhereHas('pengamanan', fn ($p) => $p->whereIn('status', ['persiapan', 'terkunci', 'ditembak']))
                    ->orWhereHas('misfire', fn ($m) => $m->whereNull('ditangani_pada'));
            })
            ->orderBy('tanggal_rencana')->get();

        $misfire = LedakMisfire::with(['rencana', 'juru'])
            ->where(fn ($q) => $q->whereNull('ditangani_pada')->orWhere('ditemukan_pada', '>=', $kini->copy()->subDays(180)))
            ->orderByRaw('ditangani_pada is null desc')->orderByDesc('ditemukan_pada')->get();

        return Inertia::render('Peledakan/Hari', [
            'rencana' => $rencana->map(fn (LedakRencana $r) => [
                'id' => $r->id, 'kode' => $r->kode, 'lokasi' => $r->lokasi, 'tanggal' => $r->tanggal_rencana?->toDateString(),
                'lubang' => $r->jumlah_lubang, 'juru' => $r->juru?->nama, 'radiusLemparan' => $r->radiusLemparan(),
                'radiusOrangMin' => $r->radiusOrangMin(), 'sudahHasil' => $r->hasil !== null,
                'pengamanan' => $r->pengamanan?->toView(),
                'misfireTerbuka' => $r->misfire->filter->terbuka()->count(),
            ])->values(),
            'misfire' => $misfire->map->toView()->values(),
            'grafik' => self::grafik(),
            'peringatan' => self::peringatan(),
            'juru' => LedakJuru::query()->where('aktif', true)->orderBy('nama')->get()
                ->map(fn (LedakJuru $j) => ['id' => $j->id, 'nama' => $j->nama, 'berlaku' => $j->berlakuPada()])->values(),
            'opsi' => [
                'radiusAlatMin' => GudangHandak::RADIUS_ALAT_MIN, 'tungguPasca' => GudangHandak::TUNGGU_PASCA_MENIT,
                'tungguMisfire' => GudangHandak::TUNGGU_MISFIRE_MENIT, 'cara' => GudangHandak::CARA_MISFIRE,
            ],
            'tautan' => [
                'dashboard' => route('peledakan.index'), 'rencana' => route('peledakan.rencana'),
                'gudang' => route('peledakan.gudang'), 'juru' => route('peledakan.juru'),
                'pengamananSimpan' => route('peledakan.pengamanan.simpan', ['rencana' => '__ID__']),
                'posSimpan' => route('peledakan.pos.simpan', ['pengamanan' => '__ID__']),
                'posSiap' => route('peledakan.pos.siap', ['pos' => '__ID__']),
                'posHapus' => route('peledakan.pos.hapus', ['pos' => '__ID__']),
                'langkah' => route('peledakan.pengamanan.langkah', ['pengamanan' => '__ID__']),
                'misfireSimpan' => route('peledakan.misfire.simpan', ['rencana' => '__ID__']),
                'misfireTangani' => route('peledakan.misfire.tangani', ['misfire' => '__ID__']),
            ],
        ]);
    }

    /* ═══════════ pengamanan ═══════════ */

    public function simpanPengamanan(Request $request, LedakRencana $rencana)
    {
        if (!$rencana->sudahDisetujui()) {
            return back()->withErrors(['pengamanan' => 'Pengamanan hanya disusun untuk rencana yang sudah disetujui.']);
        }
        $p = $rencana->pengamanan;
        if ($p && $p->status !== 'persiapan') {
            return back()->withErrors(['pengamanan' => 'Pengamanan yang sudah berjalan tidak dapat diubah.']);
        }

        $data = $request->validate([
            'radius_orang_m' => ['required', 'integer', 'min:'.$rencana->radiusOrangMin(), 'max:5000'],
            'radius_alat_m' => ['required', 'integer', 'min:'.GudangHandak::RADIUS_ALAT_MIN, 'max:5000'],
            'rencana_tembak' => ['nullable', 'date'],
            'pengawas' => ['required', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ], [
            'radius_orang_m.min' => 'Radius pengamanan orang paling kecil :min m (radius lemparan rencana ini atau batas minimum).',
            'radius_alat_m.min' => 'Radius pengamanan alat paling kecil :min m.',
        ]);

        if ($p) {
            $p->update($data);
        } else {
            LedakPengamanan::create($data + ['company_id' => $rencana->company_id, 'ledak_rencana_id' => $rencana->id, 'status' => 'persiapan']);
        }
        ActivityLog::write('Susun pengamanan peledakan', $rencana->kode, 'peledakan');

        return back()->with('ok', 'Pengamanan tersimpan. Tambahkan pos jaga di batas radius.');
    }

    public function simpanPos(Request $request, LedakPengamanan $pengamanan)
    {
        if ($pengamanan->status !== 'persiapan') {
            return back()->withErrors(['pos' => 'Pos jaga hanya dapat ditambah selama persiapan.']);
        }
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:80'],
            'lokasi' => ['nullable', 'string', 'max:150'],
            'penjaga' => ['required', 'string', 'max:120'],
            'radio' => ['nullable', 'string', 'max:40'],
        ]);
        LedakPosJaga::create($data + ['company_id' => $pengamanan->company_id, 'ledak_pengamanan_id' => $pengamanan->id]);

        return back()->with('ok', 'Pos jaga ditambahkan.');
    }

    public function siapPos(LedakPosJaga $pos)
    {
        $p = LedakPengamanan::query()->findOrFail($pos->ledak_pengamanan_id);
        if ($p->status !== 'persiapan') {
            return back()->withErrors(['pos' => 'Laporan siap hanya diterima selama persiapan.']);
        }
        $pos->update(['siap_pada' => now()]);

        return back()->with('ok', "Pos {$pos->nama} siap: area di sisinya kosong dan jalan masuk ditutup.");
    }

    public function hapusPos(LedakPosJaga $pos)
    {
        $p = LedakPengamanan::query()->findOrFail($pos->ledak_pengamanan_id);
        if ($p->status !== 'persiapan') {
            return back()->withErrors(['pos' => 'Pos jaga tidak dapat dihapus setelah area terkunci.']);
        }
        $pos->delete();

        return back()->with('ok', 'Pos jaga dihapus.');
    }

    /** Satu langkah urutan: sirene, kunci, tembak, aman, atau batal. */
    public function langkah(Request $request, LedakPengamanan $pengamanan)
    {
        $data = $request->validate([
            'langkah' => ['required', Rule::in(['sirene', 'kunci', 'tembak', 'aman', 'batal'])],
            'pemeriksaan_pasca' => ['nullable', 'required_if:langkah,aman', 'string', 'max:2000'],
            'catatan' => ['nullable', 'required_if:langkah,batal', 'string', 'max:1000'],
        ], [
            'pemeriksaan_pasca.required_if' => 'Tuliskan hasil pemeriksaan pasca-peledakan sebelum menyatakan aman.',
            'catatan.required_if' => 'Tuliskan alasan pembatalan.',
        ]);

        $p = $pengamanan->load(['pos', 'rencana.juru', 'rencana.misfire']);
        $kini = now();
        $galat = fn (string $pesan) => back()->withErrors(['langkah' => $pesan]);

        switch ($data['langkah']) {
            case 'sirene':
                if ($p->status !== 'persiapan') return $galat('Sirene awal hanya pada tahap persiapan.');
                if ($p->pos->isEmpty()) return $galat('Tetapkan sedikitnya satu pos jaga sebelum sirene awal.');
                $p->update(['sirene_pada' => $kini]);
                $pesan = 'Sirene awal tercatat. Pos jaga melapor siap setelah area di sisinya kosong.';
                break;

            case 'kunci':
                if ($p->status !== 'persiapan') return $galat('Area hanya dapat dikunci dari tahap persiapan.');
                if (!$p->sirene_pada) return $galat('Bunyikan sirene awal lebih dulu.');
                if (!$p->semuaPosSiap()) {
                    $belum = $p->pos->whereNull('siap_pada')->pluck('nama')->implode(', ');

                    return $galat("Pos jaga belum melapor siap: {$belum}.");
                }
                $p->update(['status' => 'terkunci', 'terkunci_pada' => $kini]);
                $pesan = 'Area terkunci. Peledakan boleh ditembak.';
                break;

            case 'tembak':
                if ($p->status !== 'terkunci') return $galat('Tembak hanya setelah area terkunci.');
                $r = $p->rencana;
                if (!$r->sudahDisetujui()) return $galat('Rencana peledakan belum disetujui.');
                if (LedakJuru::modeKetat() && (!$r->juru || !$r->juru->berlakuPada($kini))) {
                    return $galat('Juru ledak rencana ini tidak ditunjuk atau KIM-nya tidak berlaku.');
                }
                $p->update(['status' => 'ditembak', 'ditembak_pada' => $kini]);
                $pesan = 'Tembak tercatat. Tunggu '.GudangHandak::TUNGGU_PASCA_MENIT.' menit sebelum pemeriksaan; pos jaga tetap di tempat.';
                break;

            case 'aman':
                if ($p->status !== 'ditembak') return $galat('Area hanya dinyatakan aman sesudah ditembak.');
                if ($p->ditembak_pada && $kini->lt($p->ditembak_pada->copy()->addMinutes(GudangHandak::TUNGGU_PASCA_MENIT))) {
                    return $galat('Waktu tunggu pasca-peledakan '.GudangHandak::TUNGGU_PASCA_MENIT.' menit belum lewat.');
                }
                if ($p->rencana->misfire->contains(fn (LedakMisfire $m) => $m->terbuka())) {
                    return $galat('Masih ada misfire yang belum ditangani. Area tetap terkunci.');
                }
                $p->update(['status' => 'aman', 'aman_pada' => $kini, 'aman_oleh' => auth()->user()?->name, 'pemeriksaan_pasca' => $data['pemeriksaan_pasca']]);
                $pesan = 'Area dinyatakan aman. Pos jaga boleh dibuka.';
                break;

            default: // batal
                if (!in_array($p->status, ['persiapan', 'terkunci'], true)) return $galat('Pengamanan yang sudah ditembak tidak dapat dibatalkan.');
                $p->update(['status' => 'batal', 'catatan' => $data['catatan']]);
                $pesan = 'Peledakan dibatalkan. Bahan peledak yang sudah keluar wajib dikembalikan ke gudang.';
        }

        ActivityLog::write('Pengamanan peledakan: '.$data['langkah'], $p->rencana?->kode ?? (string) $p->id, 'peledakan');

        return back()->with('ok', $pesan);
    }

    /* ═══════════ misfire ═══════════ */

    public function simpanMisfire(Request $request, LedakRencana $rencana)
    {
        $data = $request->validate([
            'ditemukan_pada' => ['required', 'date', new BukanMasaDepan()],
            'jumlah_lubang' => ['required', 'integer', 'min:1', 'max:'.max(1, $rencana->jumlah_lubang)],
            'lokasi_lubang' => ['nullable', 'string', 'max:150'],
            'dugaan_penyebab' => ['nullable', 'string', 'max:200'],
            'ditemukan_oleh' => ['required', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        LedakMisfire::create($data + ['company_id' => $rencana->company_id, 'ledak_rencana_id' => $rencana->id]);
        ActivityLog::write('Catat misfire', $rencana->kode, 'peledakan');

        return back()->with('ok', 'Misfire tercatat. Area tetap terkunci; lubang baru boleh didekati juru ledak setelah '.GudangHandak::TUNGGU_MISFIRE_MENIT.' menit.');
    }

    public function tanganiMisfire(Request $request, LedakMisfire $misfire)
    {
        if (!$misfire->terbuka()) {
            return back()->withErrors(['misfire' => 'Misfire ini sudah ditangani.']);
        }
        $data = $request->validate([
            'cara_penanganan' => ['required', Rule::in(array_keys(GudangHandak::CARA_MISFIRE))],
            'ledak_juru_id' => ['nullable', new DalamPerusahaan('ledak_jurus')],
            'catatan' => ['required', 'string', 'max:1000'],
        ], ['catatan.required' => 'Tuliskan bagaimana misfire ditangani dan hasil pemeriksaannya.']);

        $kini = now();
        if ($kini->lt($misfire->ditemukan_pada->copy()->addMinutes(GudangHandak::TUNGGU_MISFIRE_MENIT))) {
            return back()->withErrors(['misfire' => 'Waktu tunggu '.GudangHandak::TUNGGU_MISFIRE_MENIT.' menit sejak misfire ditemukan belum lewat.']);
        }
        $juru = !empty($data['ledak_juru_id']) ? LedakJuru::query()->find($data['ledak_juru_id']) : null;
        if (LedakJuru::modeKetat() && (!$juru || !$juru->berlakuPada($kini))) {
            return back()->withErrors(['ledak_juru_id' => 'Misfire hanya ditangani juru ledak dengan KIM berlaku.']);
        }

        $catatan = trim(($misfire->catatan ? $misfire->catatan."\n" : '').'Penanganan: '.$data['catatan']);
        $misfire->update(['catatan' => $catatan] + $data + ['ditangani_pada' => $kini]);
        ActivityLog::write('Tangani misfire', (string) $misfire->id, 'peledakan');

        return back()->with('ok', 'Misfire ditangani. Bila tidak ada misfire lain, area dapat dinyatakan aman.');
    }

    /* ═══════════ dipakai juga oleh dasbor ═══════════ */

    /** @return list<array{kode:string,level:string,judul:string,ket:string,saran:string}> */
    public static function peringatan(): array
    {
        $p = [];
        $kini = now();

        foreach (LedakMisfire::with('rencana')->whereNull('ditangani_pada')->get() as $m) {
            $p[] = ['kode' => 'misfire-terbuka-'.$m->id, 'level' => 'tinggi',
                'judul' => "Misfire belum ditangani: {$m->rencana?->kode}, {$m->jumlah_lubang} lubang",
                'ket' => 'Ditemukan '.$m->ditemukan_pada?->format('d M H:i').'. Bahan peledak masih di dalam lubang.',
                'saran' => 'Area tetap terkunci, larang penggalian, dan tangani oleh juru ledak berwenang.'];
        }

        foreach (LedakPengamanan::with('rencana')->where('status', 'ditembak')->where('ditembak_pada', '<', $kini->copy()->subHour())->get() as $g) {
            $p[] = ['kode' => 'belum-aman-'.$g->id, 'level' => 'tinggi',
                'judul' => "{$g->rencana?->kode}: ditembak lebih dari sejam tanpa pernyataan aman",
                'ket' => 'Ditembak '.$g->ditembak_pada?->format('d M H:i').'. Pos jaga tertahan atau pemeriksaan pasca belum dicatat.',
                'saran' => 'Selesaikan pemeriksaan pasca-peledakan dan nyatakan aman, atau catat misfire bila ada.'];
        }

        return $p;
    }

    /** Tren 12 bulan: peledakan terlaksana, misfire, flyrock, dan getaran di atas ambang. */
    public static function grafik(): array
    {
        // Bulan menurut jam setempat; lihat hari().
        $kini = Waktu::kini();
        $awal = $kini->copy()->subMonths(11)->startOfMonth();
        $rencana = LedakRencana::with('hasil')->where('tanggal_rencana', '>=', $awal->toDateString())->get();
        $misfire = LedakMisfire::query()->where('ditemukan_pada', '>=', $awal)->get(['ditemukan_pada', 'jumlah_lubang']);
        $ukur = LedakUkur::with(['rencana', 'titik'])->get()->filter(fn (LedakUkur $u) => $u->rencana?->tanggal_rencana?->gte($awal));

        $baris = [];
        for ($b = $awal->copy(); $b->lte($kini); $b->addMonth()) {
            $kunci = $b->format('Y-m');
            $bulan = $rencana->filter(fn (LedakRencana $r) => $r->tanggal_rencana?->format('Y-m') === $kunci && $r->hasil);
            $bahan = $bulan->sum(fn (LedakRencana $r) => $r->totalBahanPeledak());
            $vol = $bulan->sum(fn (LedakRencana $r) => (float) $r->hasil->volume_bcm);
            $baris[] = [
                'bulan' => $b->translatedFormat('M'),
                'peledakan' => $bulan->count(),
                'pf' => $vol > 0 ? Peledakan::powderFactor((float) $bahan, (float) $vol) : null,
                'misfire' => $misfire->filter(fn ($m) => $m->ditemukan_pada?->format('Y-m') === $kunci)->sum('jumlah_lubang'),
                'flyrock' => $bulan->filter(fn (LedakRencana $r) => $r->hasil->ada_flyrock)->count(),
                'getaranLewat' => $ukur->filter(fn (LedakUkur $u) => $u->rencana?->tanggal_rencana?->format('Y-m') === $kunci && $u->melampaui())->count(),
            ];
        }

        return $baris;
    }
}
