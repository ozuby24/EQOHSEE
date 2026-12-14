<?php

namespace App\Http\Controllers\Komite;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Hr\Regu;
use App\Models\Komite\{Anggota, Hadir, Keputusan, Masukan, P5m, P5mHadir, Rapat, Topik};
use App\Models\Miners\Pekerja;
use App\Models\Studio\Dokumen as StudioDokumen;
use App\Models\TindakLanjut;
use App\Support\{KopDokumen, Perusahaan};
use App\Support\Komite\{Katalog, Kepatuhan};
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Komite KP & P5M (Update 63).
 *
 * Pemisahan peran dijaga di sini, bukan di tampilan: notulis tidak dapat
 * mengesahkan notulennya sendiri, dan pengesah harus ketua komite yang
 * aktif atau admin. Keputusan rapat dan masukan P5M yang perlu tindakan
 * masing-masing menjadi satu tindak lanjut.
 */
class KomiteController extends Controller
{
    /* ═══════════ dasbor ═══════════ */

    public function index(Request $request)
    {
        $kini = now();

        $berikut = Rapat::query()->whereIn('status', [Rapat::DIJADWALKAN, Rapat::BERLANGSUNG, Rapat::MENUNGGU])
            ->orderBy('rencana_tanggal')->limit(5)->get()
            ->map(fn (Rapat $r) => $this->barisRapat($r))->all();

        $tl = TindakLanjut::query()->where('modul', Katalog::MODUL)->whereIn('status', TindakLanjut::TERBUKA)
            ->orderBy('target_selesai')->limit(10)->get()
            ->map(fn (TindakLanjut $t) => [
                'id' => $t->id, 'judul' => $t->judul, 'pj' => $t->penanggung_jawab, 'kategori' => $t->kategori,
                'target' => $t->target_selesai?->translatedFormat('d M Y'),
                'terlambat' => $t->target_selesai !== null && $t->target_selesai->lt($kini->copy()->startOfDay()),
            ])->all();

        $bahaya = Masukan::query()->with('p5m:id,kode,tanggal,regu_nama')->where('jenis', 'bahaya')
            ->latest('id')->limit(6)->get()
            ->map(fn (Masukan $m) => [
                'id' => $m->id, 'uraian' => $m->uraian, 'regu' => $m->p5m?->regu_nama,
                'tanggal' => $m->p5m?->tanggal?->translatedFormat('d M'), 'url' => $m->p5m ? route('komite.p5m.rincian', $m->p5m_id) : null,
            ])->all();

        return Inertia::render('Komite/Dasbor', [
            'judul'    => 'Komite KP & P5M',
            'subjudul' => 'Rapat komite, keputusan, dan partisipasi pekerja lewat P5M',
            'ringkas'  => Kepatuhan::ringkas($kini),
            'regu'     => Kepatuhan::perRegu($kini),
            'rapat'    => $berikut,
            'tindakLanjut' => $tl,
            'bahaya'   => $bahaya,
            'tautan'   => [
                'anggota' => route('komite.anggota'), 'rapat' => route('komite.rapat'), 'p5m' => route('komite.p5m'),
                'p5mBaru' => route('komite.p5m.baru'), 'topik' => route('komite.topik'), 'cetak' => route('komite.cetak'),
            ],
        ]);
    }

    /* ═══════════ susunan komite ═══════════ */

    public function anggota(Request $request)
    {
        $kini = now();

        return Inertia::render('Komite/Anggota', [
            'judul'    => 'Susunan Komite',
            'subjudul' => 'Ketua, sekretaris, wakil manajemen dan wakil pekerja',
            'anggota'  => Anggota::query()->orderByRaw("case peran when 'ketua' then 0 when 'sekretaris' then 1 else 2 end")->orderBy('nama')->get()
                ->map(fn (Anggota $a) => [
                    'id' => $a->id, 'nama' => $a->nama, 'peran' => $a->peran, 'labelPeran' => Katalog::PERAN[$a->peran] ?? $a->peran,
                    'unsur' => $a->unsur, 'labelUnsur' => Katalog::UNSUR[$a->unsur] ?? $a->unsur, 'jabatan' => $a->jabatan,
                    'user_id' => $a->user_id, 'pekerja_id' => $a->pekerja_id, 'nomor_sk' => $a->nomor_sk,
                    'mulai' => $a->mulai?->toDateString(), 'selesai' => $a->selesai?->toDateString(),
                    'masa' => $a->mulai?->translatedFormat('d M Y').' sampai '.($a->selesai?->translatedFormat('d M Y') ?? 'sekarang'),
                    'aktif' => $a->aktifPada($kini),
                    'urlUbah' => route('komite.anggota.ubah', $a->id), 'urlHapus' => route('komite.anggota.hapus', $a->id),
                ])->all(),
            'opsi' => [
                'peran' => Katalog::opsi(Katalog::PERAN),
                'unsur' => Katalog::opsi(Katalog::UNSUR),
                'pengguna' => \App\Models\User::query()->where('company_id', $this->perusahaanId())->orderBy('name')->limit(500)->get(['id', 'name'])
                    ->map(fn ($u) => ['nilai' => (string) $u->id, 'label' => $u->name])->all(),
                'pekerja' => Pekerja::query()->where('status', 'aktif')->orderBy('nama')->limit(1000)->get(['id', 'nama'])
                    ->map(fn ($p) => ['nilai' => (string) $p->id, 'label' => $p->nama])->all(),
            ],
            'tautan' => ['simpan' => route('komite.anggota.simpan'), 'dasbor' => route('komite.index'), 'cetak' => route('komite.cetak')],
        ]);
    }

    public function anggotaSimpan(Request $request)
    {
        $a = Anggota::create($this->validasiAnggota($request) + ['company_id' => $this->perusahaanId()]);
        ActivityLog::write('Tambah anggota komite', $a->nama, Katalog::MODUL);

        return back(303)->with('ok', $a->nama.' masuk susunan komite.');
    }

    public function anggotaUbah(Request $request, int $anggota)
    {
        $a = Anggota::query()->findOrFail($anggota);
        $a->update($this->validasiAnggota($request));

        return back(303)->with('ok', 'Data '.$a->nama.' diperbarui.');
    }

    public function anggotaHapus(int $anggota)
    {
        $a = Anggota::query()->findOrFail($anggota);
        ActivityLog::write('Hapus anggota komite', $a->nama, Katalog::MODUL);
        $a->delete();

        return back(303)->with('ok', $a->nama.' dikeluarkan dari susunan komite.');
    }

    private function validasiAnggota(Request $request): array
    {
        $v = $request->validate([
            'user_id'    => ['nullable', 'integer'],
            'pekerja_id' => ['nullable', 'integer'],
            'nama'       => ['nullable', 'string', 'max:150'],
            'peran'      => ['required', Rule::in(array_keys(Katalog::PERAN))],
            'unsur'      => ['required', Rule::in(array_keys(Katalog::UNSUR))],
            'jabatan'    => ['nullable', 'string', 'max:120'],
            'mulai'      => ['required', 'date'],
            'selesai'    => ['nullable', 'date', 'after_or_equal:mulai'],
            'nomor_sk'   => ['nullable', 'string', 'max:80'],
        ]);

        $user = !empty($v['user_id']) ? \App\Models\User::query()->where('company_id', $this->perusahaanId())->find($v['user_id']) : null;
        $p = !empty($v['pekerja_id']) ? Pekerja::query()->find($v['pekerja_id']) : null;
        $v['user_id'] = $user?->id;
        $v['pekerja_id'] = $p?->id;
        $v['nama'] = trim((string) ($v['nama'] ?? '')) ?: ((string) ($user?->name ?? $p?->nama ?? ''));

        if ($v['nama'] === '') {
            throw ValidationException::withMessages(['nama' => 'Isi nama, atau pilih dari akun pengguna atau data pekerja.']);
        }

        return $v;
    }

    /* ═══════════ program rapat ═══════════ */

    public function rapat(Request $request)
    {
        $tahun = max(2000, min(2100, (int) $request->integer('tahun', now()->year)));

        return Inertia::render('Komite/Rapat', [
            'judul'    => 'Program Rapat',
            'subjudul' => 'Jadwal rapat komite setahun dan notulennya',
            'tahun'    => $tahun,
            'rapat'    => Rapat::query()->whereYear('rencana_tanggal', $tahun)->orderBy('rencana_tanggal')->get()
                ->map(fn (Rapat $r) => $this->barisRapat($r) + [
                    'bolehBatal' => $r->status === Rapat::DIJADWALKAN,
                    'urlBatal'   => route('komite.rapat.batal', $r->id),
                ])->all(),
            'opsi'     => ['jenis' => Katalog::opsi(Katalog::JENIS_RAPAT)],
            'tautan'   => [
                'simpan' => route('komite.rapat.simpan'), 'program' => route('komite.rapat.program'),
                'daftar' => route('komite.rapat'), 'dasbor' => route('komite.index'),
            ],
        ]);
    }

    public function rapatSimpan(Request $request)
    {
        $v = $request->validate([
            'jenis'           => ['required', Rule::in(array_keys(Katalog::JENIS_RAPAT))],
            'rencana_tanggal' => ['required', 'date'],
            'tempat'          => ['nullable', 'string', 'max:160'],
        ]);

        $r = $this->buatRapat($request, $v['jenis'], Carbon::parse($v['rencana_tanggal']), $v['tempat'] ?? null);

        return back(303)->with('ok', 'Rapat '.$r->kode.' dijadwalkan.');
    }

    /** Dua belas rapat rutin bulanan; bulan yang sudah punya rapat rutin dilewati. */
    public function rapatProgram(Request $request)
    {
        $v = $request->validate([
            'tahun'   => ['required', 'integer', 'min:2000', 'max:2100'],
            'tanggal' => ['required', 'integer', 'min:1', 'max:28'],
            'tempat'  => ['nullable', 'string', 'max:160'],
        ]);

        $ada = Rapat::query()->where('jenis', 'rutin')->whereYear('rencana_tanggal', $v['tahun'])
            ->where('status', '!=', Rapat::BATAL)->get(['rencana_tanggal'])
            ->map(fn ($r) => $r->rencana_tanggal->month)->unique()->all();

        $n = 0;
        DB::transaction(function () use ($request, $v, $ada, &$n) {
            for ($bulan = 1; $bulan <= 12; $bulan++) {
                if (in_array($bulan, $ada, true)) continue;
                $this->buatRapat($request, 'rutin', Carbon::create($v['tahun'], $bulan, $v['tanggal']), $v['tempat'] ?? null);
                $n++;
            }
        });

        return back(303)->with('ok', $n ? "{$n} rapat rutin {$v['tahun']} dijadwalkan." : 'Semua bulan sudah punya rapat rutin.');
    }

    private function buatRapat(Request $request, string $jenis, Carbon $tanggal, ?string $tempat): Rapat
    {
        $cid = $this->perusahaanId();

        $r = Rapat::create([
            'company_id' => $cid, 'user_id' => $request->user()->id, 'jenis' => $jenis,
            'kode' => $this->kodeBerikut(Rapat::class, 'RPT/'.$tanggal->year.'/', $cid, 3),
            'rencana_tanggal' => $tanggal->toDateString(), 'tempat' => $tempat,
            'agenda' => Katalog::AGENDA_BAWAAN, 'status' => Rapat::DIJADWALKAN,
        ]);
        ActivityLog::write('Jadwalkan rapat komite', $r->kode, Katalog::MODUL);

        return $r;
    }

    public function rapatBatal(int $rapat)
    {
        $r = Rapat::query()->findOrFail($rapat);
        abort_unless($r->status === Rapat::DIJADWALKAN, 409, 'Rapat yang sudah berlangsung tidak dapat dibatalkan.');
        $r->update(['status' => Rapat::BATAL]);

        return back(303)->with('ok', 'Rapat '.$r->kode.' dibatalkan.');
    }

    /* ═══════════ notulen ═══════════ */

    public function notulen(Request $request, int $rapat)
    {
        $r = Rapat::query()->with(['hadir', 'keputusan.tindakLanjut', 'notulis:id,name', 'pengesah:id,name'])->findOrFail($rapat);
        $u = $request->user();

        /* Daftar hadir yang belum pernah disimpan berisi anggota aktif. */
        $hadir = $r->hadir->isNotEmpty()
            ? $r->hadir->map(fn (Hadir $h) => ['anggota_id' => $h->anggota_id, 'nama' => $h->nama, 'hadir' => $h->hadir, 'keterangan' => $h->keterangan])->all()
            : Anggota::query()->aktif()->orderBy('nama')->get()->map(fn (Anggota $a) => [
                'anggota_id' => $a->id, 'nama' => $a->nama.' ('.(Katalog::PERAN[$a->peran] ?? $a->peran).')', 'hadir' => false, 'keterangan' => null,
            ])->all();

        /* Keputusan rapat-rapat sebelumnya yang belum selesai: bahan agenda pertama. */
        $terbuka = Keputusan::query()->with(['rapat:id,kode', 'tindakLanjut'])
            ->where('rapat_id', '!=', $r->id)
            ->whereHas('tindakLanjut', fn ($q) => $q->whereIn('status', TindakLanjut::TERBUKA))
            ->latest('id')->limit(20)->get()
            ->map(fn (Keputusan $k) => $this->barisKeputusan($k))->all();

        return Inertia::render('Komite/Notulen', [
            'judul'    => $r->kode,
            'subjudul' => (Katalog::JENIS_RAPAT[$r->jenis] ?? $r->jenis).' · rencana '.$r->rencana_tanggal->translatedFormat('d M Y'),
            'r' => [
                'id' => $r->id, 'kode' => $r->kode, 'status' => $r->status, 'labelStatus' => Rapat::LABEL_STATUS[$r->status] ?? $r->status,
                'tanggal' => ($r->tanggal ?? $r->rencana_tanggal)->toDateString(), 'tempat' => $r->tempat,
                'agenda' => array_values((array) $r->agenda), 'pembahasan' => $r->pembahasan, 'catatanRevisi' => $r->catatan_revisi,
                'notulis' => $r->notulis?->name, 'pengesah' => $r->pengesah?->name,
                'kuorum' => Kepatuhan::kuorum($r),
            ],
            'hadir' => $hadir,
            'keputusan' => $r->keputusan->map(fn (Keputusan $k) => $this->barisKeputusan($k) + [
                'urlHapus' => $r->dapatDisunting() ? route('komite.keputusan.hapus', $k->id) : null,
            ])->all(),
            'terbuka' => $terbuka,
            'boleh' => [
                'sunting' => $r->dapatDisunting(),
                'ajukan'  => $r->status === Rapat::BERLANGSUNG,
                'sahkan'  => $r->status === Rapat::MENUNGGU && $this->bolehSahkan($r, $u),
                'revisi'  => $r->status === Rapat::MENUNGGU && $this->bolehSahkan($r, $u),
            ],
            'tautan' => [
                'simpan' => route('komite.rapat.notulen.simpan', $r->id), 'hadir' => route('komite.rapat.hadir', $r->id),
                'keputusan' => route('komite.rapat.keputusan', $r->id), 'ajukan' => route('komite.rapat.ajukan', $r->id),
                'sahkan' => route('komite.rapat.sahkan', $r->id), 'revisi' => route('komite.rapat.revisi', $r->id),
                'cetak' => route('komite.rapat.cetak', $r->id), 'daftar' => route('komite.rapat'),
            ],
        ]);
    }

    public function notulenSimpan(Request $request, int $rapat)
    {
        $r = Rapat::query()->findOrFail($rapat);
        abort_unless($r->dapatDisunting(), 423, 'Notulen ini sudah diajukan atau disahkan.');

        $v = $request->validate([
            'tanggal'    => ['required', 'date'],
            'tempat'     => ['nullable', 'string', 'max:160'],
            'agenda'     => ['array', 'max:20'],
            'agenda.*'   => ['string', 'max:300'],
            'pembahasan' => ['nullable', 'string', 'max:20000'],
        ]);

        $r->update([
            'tanggal' => $v['tanggal'], 'tempat' => $v['tempat'] ?? null,
            'agenda' => array_values(array_filter(array_map('trim', $v['agenda'] ?? []), 'strlen')),
            'pembahasan' => $v['pembahasan'] ?? null,
            'status' => Rapat::BERLANGSUNG, 'notulis_id' => $r->notulis_id ?? $request->user()->id,
        ]);

        return back(303)->with('ok', 'Notulen '.$r->kode.' tersimpan.');
    }

    public function hadir(Request $request, int $rapat)
    {
        $r = Rapat::query()->findOrFail($rapat);
        abort_unless($r->dapatDisunting(), 423);

        $v = $request->validate([
            'hadir'              => ['array', 'max:200'],
            'hadir.*.anggota_id' => ['nullable', 'integer'],
            'hadir.*.nama'       => ['required', 'string', 'max:150'],
            'hadir.*.hadir'      => ['boolean'],
            'hadir.*.keterangan' => ['nullable', 'string', 'max:160'],
        ]);

        $anggota = Anggota::query()->pluck('id')->all();

        DB::transaction(function () use ($r, $v, $anggota, $request) {
            Hadir::query()->where('rapat_id', $r->id)->delete();
            foreach ($v['hadir'] ?? [] as $h) {
                Hadir::create([
                    'company_id' => $r->company_id, 'rapat_id' => $r->id,
                    'anggota_id' => in_array((int) ($h['anggota_id'] ?? 0), $anggota, true) ? (int) $h['anggota_id'] : null,
                    'nama' => $h['nama'], 'hadir' => (bool) ($h['hadir'] ?? false), 'keterangan' => $h['keterangan'] ?? null,
                ]);
            }
            $r->update(['status' => Rapat::BERLANGSUNG, 'tanggal' => $r->tanggal ?? $r->rencana_tanggal, 'notulis_id' => $r->notulis_id ?? $request->user()->id]);
        });

        return back(303)->with('ok', 'Daftar hadir tersimpan.');
    }

    public function keputusan(Request $request, int $rapat)
    {
        $r = Rapat::query()->findOrFail($rapat);
        abort_unless($r->dapatDisunting(), 423);

        $v = $request->validate([
            'uraian' => ['required', 'string', 'max:2000'],
            'pic'    => ['required', 'string', 'max:150'],
            'target' => ['required', 'date'],
        ]);

        DB::transaction(function () use ($r, $v, $request) {
            $k = Keputusan::create($v + ['company_id' => $r->company_id, 'rapat_id' => $r->id]);
            $tl = Kepatuhan::tindakLanjut($r->company_id, $request->user(), 'Keputusan rapat '.$r->kode.': '.Str::limit($v['uraian'], 150),
                $v['uraian'], 'sedang', $v['pic'], Carbon::parse($v['target']), $k);
            $k->update(['tindak_lanjut_id' => $tl->id]);
            $r->update(['status' => Rapat::BERLANGSUNG, 'tanggal' => $r->tanggal ?? $r->rencana_tanggal, 'notulis_id' => $r->notulis_id ?? $request->user()->id]);
        });

        return back(303)->with('ok', 'Keputusan tersimpan dan menjadi tindak lanjut.');
    }

    public function keputusanHapus(int $keputusan)
    {
        $k = Keputusan::query()->with(['rapat', 'tindakLanjut'])->findOrFail($keputusan);
        abort_unless($k->rapat && $k->rapat->dapatDisunting(), 423);

        if ($k->tindakLanjut && $k->tindakLanjut->status === 'rencana') $k->tindakLanjut->delete();
        $k->delete();

        return back(303)->with('ok', 'Keputusan dihapus.');
    }

    public function ajukan(Request $request, int $rapat)
    {
        $r = Rapat::query()->findOrFail($rapat);
        abort_unless($r->status === Rapat::BERLANGSUNG, 409, 'Hanya notulen rapat yang sedang berlangsung yang dapat diajukan.');

        $kurang = [];
        if (!Hadir::query()->where('rapat_id', $r->id)->where('hadir', true)->exists()) $kurang[] = 'minimal satu peserta hadir';
        if (blank($r->pembahasan)) $kurang[] = 'pembahasan';

        if ($kurang) {
            return back(303)->with('galat', 'Belum dapat diajukan. Lengkapi: '.implode(', ', $kurang).'.');
        }

        $r->update(['status' => Rapat::MENUNGGU, 'diajukan_pada' => now(), 'catatan_revisi' => null, 'notulis_id' => $r->notulis_id ?? $request->user()->id]);
        ActivityLog::write('Ajukan notulen rapat komite', $r->kode, Katalog::MODUL);

        return back(303)->with('ok', 'Notulen '.$r->kode.' diajukan untuk disahkan ketua komite.');
    }

    public function sahkan(Request $request, int $rapat)
    {
        $r = Rapat::query()->findOrFail($rapat);
        abort_unless($r->status === Rapat::MENUNGGU, 409, 'Notulen ini tidak sedang menunggu pengesahan.');
        abort_unless($this->bolehSahkan($r, $request->user()), 403, 'Notulen disahkan oleh ketua komite yang aktif, dan bukan oleh notulisnya.');

        $r->update(['status' => Rapat::DISAHKAN, 'disahkan_oleh' => $request->user()->id, 'disahkan_pada' => now()]);
        ActivityLog::write('Sahkan notulen rapat komite', $r->kode, Katalog::MODUL);

        return back(303)->with('ok', 'Notulen '.$r->kode.' disahkan.');
    }

    public function revisi(Request $request, int $rapat)
    {
        $r = Rapat::query()->findOrFail($rapat);
        abort_unless($r->status === Rapat::MENUNGGU, 409);
        abort_unless($this->bolehSahkan($r, $request->user()), 403);

        $v = $request->validate(['catatan' => ['required', 'string', 'max:3000']]);
        $r->update(['status' => Rapat::BERLANGSUNG, 'catatan_revisi' => $v['catatan']]);

        return back(303)->with('ok', 'Notulen dikembalikan ke notulis dengan catatan.');
    }

    /** Ketua komite yang aktif, atau admin; dalam dua kasus itu tetap bukan notulisnya. */
    private function bolehSahkan(Rapat $r, $u): bool
    {
        if (!$u || $u->id === $r->notulis_id) return false;
        if ($u->isAdmin()) return true;

        return Anggota::query()->aktif()->where('peran', 'ketua')->where('user_id', $u->id)->exists();
    }

    /* ═══════════ P5M ═══════════ */

    public function p5m(Request $request)
    {
        $bulan = $this->bulan($request);

        $daftar = P5m::query()->with('pemimpin:id,name')->withCount(['masukan'])
            ->whereBetween('tanggal', [$bulan->copy()->startOfMonth()->toDateString(), $bulan->copy()->endOfMonth()->toDateString()])
            ->orderByDesc('tanggal')->orderByDesc('id')->get();

        return Inertia::render('Komite/P5m', [
            'judul'    => 'P5M',
            'subjudul' => 'Pertemuan lima menit sebelum shift, per regu',
            'bulan'    => $bulan->format('Y-m'),
            'labelBulan' => $bulan->translatedFormat('F Y'),
            'regu'     => Kepatuhan::perRegu($bulan),
            'p5m'      => $daftar->map(fn (P5m $p) => [
                'id' => $p->id, 'kode' => $p->kode, 'tanggal' => $p->tanggal->translatedFormat('d M Y'),
                'shift' => Katalog::SHIFT[$p->shift] ?? $p->shift, 'regu' => $p->regu_nama, 'topik' => $p->topik,
                'hadir' => $p->jumlah_hadir, 'dariRegu' => $p->jumlah_regu, 'pemimpin' => $p->pemimpin?->name,
                'masukan' => $p->masukan_count, 'url' => route('komite.p5m.rincian', $p->id),
            ])->all(),
            'tautan'   => [
                'daftar' => route('komite.p5m'), 'baru' => route('komite.p5m.baru'),
                'cetak' => route('komite.p5m.cetak', ['bulan' => $bulan->format('Y-m')]), 'dasbor' => route('komite.index'),
            ],
        ]);
    }

    public function p5mBaru(Request $request)
    {
        $hari = now();

        $regu = Regu::query()->with('pola')->where('aktif', true)->orderBy('nama')->get()->map(function (Regu $r) use ($hari) {
            $anggota = $r->anggotaPada($hari->copy())->with('pekerja:id,nama')->get()
                ->map(fn ($a) => ['pekerja_id' => $a->pekerja_id, 'nama' => (string) ($a->pekerja?->nama ?? '')])
                ->filter(fn ($a) => $a['nama'] !== '')->values()->all();

            return ['nilai' => (string) $r->id, 'label' => $r->nama, 'shift' => $r->pola ? $r->shiftPada($hari->copy()) : null, 'anggota' => $anggota];
        })->all();

        $topik = array_merge(
            Topik::query()->where('aktif', true)->where(fn ($q) => $q->whereNull('bulan')->orWhere('bulan', $hari->month))->orderBy('judul')->get()
                ->map(fn (Topik $t) => ['nilai' => (string) $t->id, 'label' => $t->judul, 'isi' => $t->isi])->all(),
            array_map(fn ($j) => ['nilai' => '', 'label' => $j, 'isi' => null], Katalog::topikBulan($hari->month)),
        );

        return Inertia::render('Komite/P5mBaru', [
            'judul'    => 'P5M Baru',
            'subjudul' => 'Isi sebelum shift dimulai, cukup satu menit',
            'awal'     => ['tanggal' => $hari->toDateString()],
            'regu'     => $regu,
            'topik'    => $topik,
            'opsi'     => ['shift' => Katalog::opsi(Katalog::SHIFT), 'jenis' => Katalog::opsi(Katalog::JENIS_MASUKAN)],
            'tautan'   => ['simpan' => route('komite.p5m.simpan'), 'daftar' => route('komite.p5m')],
        ]);
    }

    public function p5mSimpan(Request $request)
    {
        $v = $request->validate([
            'tanggal'                  => ['required', 'date', 'before_or_equal:today'],
            'shift'                    => ['nullable', Rule::in(array_keys(Katalog::SHIFT))],
            'regu_id'                  => ['nullable', 'integer'],
            'regu_nama'                => ['nullable', 'string', 'max:80'],
            'lokasi'                   => ['nullable', 'string', 'max:160'],
            'topik_id'                 => ['nullable', 'integer'],
            'topik'                    => ['required', 'string', 'max:200'],
            'catatan'                  => ['nullable', 'string', 'max:2000'],
            'jumlah_hadir'             => ['nullable', 'integer', 'min:0', 'max:2000'],
            'hadir'                    => ['array', 'max:300'],
            'hadir.*.pekerja_id'       => ['nullable', 'integer'],
            'hadir.*.nama'             => ['required', 'string', 'max:150'],
            'hadir.*.hadir'            => ['boolean'],
            'masukan'                  => ['array', 'max:30'],
            'masukan.*.uraian'         => ['required', 'string', 'max:2000'],
            'masukan.*.jenis'          => ['required', Rule::in(array_keys(Katalog::JENIS_MASUKAN))],
            'masukan.*.perlu_tindakan' => ['boolean'],
        ]);

        $regu = !empty($v['regu_id']) ? Regu::query()->find($v['regu_id']) : null;
        $topik = !empty($v['topik_id']) ? Topik::query()->find($v['topik_id']) : null;
        $hadir = $v['hadir'] ?? [];
        $jumlahHadir = $hadir ? count(array_filter($hadir, fn ($h) => (bool) ($h['hadir'] ?? false))) : (int) ($v['jumlah_hadir'] ?? 0);

        if ($jumlahHadir < 1) {
            throw ValidationException::withMessages(['jumlah_hadir' => 'Isi jumlah yang hadir, atau centang peserta dari daftar regu.']);
        }

        $cid = $this->perusahaanId();
        $tanggal = Carbon::parse($v['tanggal']);
        $u = $request->user();

        $p = DB::transaction(function () use ($v, $regu, $topik, $hadir, $jumlahHadir, $cid, $tanggal, $u) {
            $p = P5m::create([
                'company_id' => $cid, 'user_id' => $u->id,
                'kode' => $this->kodeBerikut(P5m::class, 'P5M/'.$tanggal->year.'/', $cid, 4),
                'tanggal' => $tanggal->toDateString(), 'shift' => $v['shift'] ?? null,
                'regu_id' => $regu?->id, 'regu_nama' => $regu?->nama ?? (trim((string) ($v['regu_nama'] ?? '')) ?: null),
                'lokasi' => $v['lokasi'] ?? null, 'topik_id' => $topik?->id, 'topik' => $v['topik'],
                'jumlah_hadir' => $jumlahHadir, 'jumlah_regu' => $hadir ? count($hadir) : null, 'catatan' => $v['catatan'] ?? null,
            ]);

            $pekerja = $hadir ? Pekerja::query()->whereIn('id', array_filter(array_column($hadir, 'pekerja_id')))->pluck('id')->all() : [];
            foreach ($hadir as $h) {
                P5mHadir::create([
                    'company_id' => $cid, 'p5m_id' => $p->id,
                    'pekerja_id' => in_array((int) ($h['pekerja_id'] ?? 0), $pekerja, true) ? (int) $h['pekerja_id'] : null,
                    'nama' => $h['nama'], 'hadir' => (bool) ($h['hadir'] ?? false),
                ]);
            }

            foreach ($v['masukan'] ?? [] as $m) {
                $mk = Masukan::create([
                    'company_id' => $cid, 'p5m_id' => $p->id, 'uraian' => $m['uraian'], 'jenis' => $m['jenis'],
                    'perlu_tindakan' => (bool) ($m['perlu_tindakan'] ?? false),
                ]);
                if ($mk->perlu_tindakan) {
                    $tl = Kepatuhan::tindakLanjut($cid, $u, 'Masukan P5M '.$p->kode.': '.Str::limit($m['uraian'], 150), $m['uraian'],
                        $m['jenis'] === 'bahaya' ? 'tinggi' : 'sedang', $p->regu_nama, now()->addDays($m['jenis'] === 'bahaya' ? 3 : 14), $mk);
                    $mk->update(['tindak_lanjut_id' => $tl->id]);
                }
            }

            return $p;
        });

        ActivityLog::write('Catat P5M', $p->kode, Katalog::MODUL);

        return redirect()->route('komite.p5m.rincian', $p->id)->with('ok', 'P5M '.$p->kode.' tersimpan.');
    }

    public function p5mRincian(Request $request, int $p5m)
    {
        $p = P5m::query()->with(['pemimpin:id,name', 'hadir', 'masukan.tindakLanjut'])->findOrFail($p5m);
        $u = $request->user();

        return Inertia::render('Komite/P5mRincian', [
            'judul'    => $p->kode,
            'subjudul' => $p->tanggal->translatedFormat('d F Y').($p->regu_nama ? ' · '.$p->regu_nama : ''),
            'p' => [
                'kode' => $p->kode, 'tanggal' => $p->tanggal->translatedFormat('d F Y'), 'shift' => Katalog::SHIFT[$p->shift] ?? $p->shift,
                'regu' => $p->regu_nama, 'lokasi' => $p->lokasi, 'topik' => $p->topik, 'catatan' => $p->catatan,
                'hadir' => $p->jumlah_hadir, 'dariRegu' => $p->jumlah_regu, 'pemimpin' => $p->pemimpin?->name,
            ],
            'peserta' => $p->hadir->map(fn (P5mHadir $h) => ['nama' => $h->nama, 'hadir' => $h->hadir])->all(),
            'masukan' => $p->masukan->map(fn (Masukan $m) => [
                'id' => $m->id, 'uraian' => $m->uraian, 'jenis' => $m->jenis, 'labelJenis' => Katalog::JENIS_MASUKAN[$m->jenis] ?? $m->jenis,
                'tindakLanjut' => $m->tindakLanjut ? ['status' => $m->tindakLanjut->status, 'target' => $m->tindakLanjut->target_selesai?->translatedFormat('d M Y')] : null,
                'urlHazard' => $m->jenis === 'bahaya' ? route('hazard.create', ['deskripsi' => Str::limit($m->uraian, 1500)]) : null,
            ])->all(),
            'bolehHapus' => $u->isAdmin() || ($u->id === $p->user_id && $p->created_at?->gt(now()->subDay())),
            'tautan'   => ['daftar' => route('komite.p5m'), 'hapus' => route('komite.p5m.hapus', $p->id), 'baru' => route('komite.p5m.baru')],
        ]);
    }

    public function p5mHapus(Request $request, int $p5m)
    {
        $p = P5m::query()->with('masukan.tindakLanjut')->findOrFail($p5m);
        $u = $request->user();
        abort_unless($u->isAdmin() || ($u->id === $p->user_id && $p->created_at?->gt(now()->subDay())), 403, 'P5M hanya dapat dihapus pembuatnya dalam 24 jam, atau oleh admin.');

        DB::transaction(function () use ($p) {
            foreach ($p->masukan as $m) {
                if ($m->tindakLanjut && $m->tindakLanjut->status === 'rencana') $m->tindakLanjut->delete();
            }
            $p->delete();
        });
        ActivityLog::write('Hapus P5M', $p->kode, Katalog::MODUL);

        return redirect()->route('komite.p5m')->with('ok', 'P5M '.$p->kode.' dihapus.');
    }

    /* ═══════════ pustaka topik ═══════════ */

    public function topik(Request $request)
    {
        $bawaan = [];
        foreach (Katalog::TOPIK_BAWAAN as $bulan => $judul) {
            foreach ($judul as $j) $bawaan[] = ['bulan' => $bulan, 'judul' => $j];
        }

        return Inertia::render('Komite/Topik', [
            'judul'    => 'Pustaka Topik P5M',
            'subjudul' => 'Topik bawaan EQOHSEE dan topik milik perusahaan',
            'topik'    => Topik::query()->with('prosedur:id,kode,judul')->orderByRaw('bulan is null, bulan')->orderBy('judul')->get()
                ->map(fn (Topik $t) => [
                    'id' => $t->id, 'judul' => $t->judul, 'isi' => $t->isi, 'bulan' => $t->bulan, 'aktif' => $t->aktif,
                    'studio_dokumen_id' => $t->studio_dokumen_id, 'prosedur' => $t->prosedur ? $t->prosedur->kode.' · '.$t->prosedur->judul : null,
                    'urlUbah' => route('komite.topik.ubah', $t->id), 'urlHapus' => route('komite.topik.hapus', $t->id),
                ])->all(),
            'bawaan'   => $bawaan,
            'opsi'     => [
                'prosedur' => StudioDokumen::query()->where('status', StudioDokumen::TERBIT)->orderBy('kode')->get(['id', 'kode', 'judul'])
                    ->map(fn ($d) => ['nilai' => (string) $d->id, 'label' => $d->kode.' · '.$d->judul])->all(),
            ],
            'tautan'   => ['simpan' => route('komite.topik.simpan'), 'dasbor' => route('komite.index')],
        ]);
    }

    public function topikSimpan(Request $request)
    {
        Topik::create($this->validasiTopik($request) + ['company_id' => $this->perusahaanId()]);

        return back(303)->with('ok', 'Topik tersimpan.');
    }

    public function topikUbah(Request $request, int $topik)
    {
        Topik::query()->findOrFail($topik)->update($this->validasiTopik($request));

        return back(303)->with('ok', 'Topik diperbarui.');
    }

    public function topikHapus(int $topik)
    {
        Topik::query()->findOrFail($topik)->delete();

        return back(303)->with('ok', 'Topik dihapus.');
    }

    private function validasiTopik(Request $request): array
    {
        $v = $request->validate([
            'judul'             => ['required', 'string', 'max:160'],
            'isi'               => ['nullable', 'string', 'max:3000'],
            'bulan'             => ['nullable', 'integer', 'min:1', 'max:12'],
            'studio_dokumen_id' => ['nullable', 'integer'],
            'aktif'             => ['boolean'],
        ]);
        $v['studio_dokumen_id'] = !empty($v['studio_dokumen_id']) ? StudioDokumen::query()->find($v['studio_dokumen_id'])?->id : null;
        $v['aktif'] = $request->boolean('aktif', true);

        return $v;
    }

    /* ═══════════ cetak ═══════════ */

    /** Dokumen SMKP No 13: struktur dan program Komite Keselamatan Pertambangan. */
    public function cetak(Request $request)
    {
        $kini = now();
        $c = $this->perusahaanKop($request);

        return Inertia::render('Print/KomiteSusunan', [
            'dok'     => KopDokumen::cetak('komite-susunan', $c),
            'tahun'   => $kini->year,
            'anggota' => Anggota::query()->aktif()->orderByRaw("case peran when 'ketua' then 0 when 'sekretaris' then 1 else 2 end")->orderBy('nama')->get()
                ->map(fn (Anggota $a) => [
                    'nama' => $a->nama, 'peran' => Katalog::PERAN[$a->peran] ?? $a->peran, 'unsur' => Katalog::UNSUR[$a->unsur] ?? $a->unsur,
                    'jabatan' => $a->jabatan, 'sk' => $a->nomor_sk,
                    'masa' => $a->mulai?->translatedFormat('d M Y').' sampai '.($a->selesai?->translatedFormat('d M Y') ?? 'sekarang'),
                ])->all(),
            'program' => Rapat::query()->whereYear('rencana_tanggal', $kini->year)->where('status', '!=', Rapat::BATAL)->orderBy('rencana_tanggal')->get()
                ->map(fn (Rapat $r) => $this->barisRapat($r))->all(),
            'kembali' => route('komite.anggota'),
        ]);
    }

    public function cetakNotulen(Request $request, int $rapat)
    {
        $r = Rapat::query()->with(['hadir', 'keputusan.tindakLanjut', 'notulis:id,name,position', 'pengesah:id,name,position', 'company'])->findOrFail($rapat);

        return Inertia::render('Print/KomiteNotulen', [
            'dok'  => KopDokumen::cetak('komite-notulen', $r->company ?? $this->perusahaanKop($request)),
            'draf' => $r->status !== Rapat::DISAHKAN,
            'r' => [
                'kode' => $r->kode, 'jenis' => Katalog::JENIS_RAPAT[$r->jenis] ?? $r->jenis,
                'tanggal' => ($r->tanggal ?? $r->rencana_tanggal)->translatedFormat('d F Y'), 'tempat' => $r->tempat,
                'agenda' => array_values((array) $r->agenda), 'pembahasan' => $r->pembahasan, 'kuorum' => Kepatuhan::kuorum($r),
            ],
            'hadir' => $r->hadir->map(fn (Hadir $h) => ['nama' => $h->nama, 'hadir' => $h->hadir, 'keterangan' => $h->keterangan])->all(),
            'keputusan' => $r->keputusan->map(fn (Keputusan $k) => $this->barisKeputusan($k))->all(),
            'pengesahan' => [
                ['peran' => 'Notulis', 'nama' => $r->notulis?->name, 'jabatan' => $r->notulis?->position, 'tanggal' => $r->diajukan_pada?->translatedFormat('d M Y')],
                ['peran' => 'Disahkan oleh', 'nama' => $r->pengesah?->name, 'jabatan' => $r->pengesah?->position, 'tanggal' => $r->disahkan_pada?->translatedFormat('d M Y')],
            ],
            'kembali' => route('komite.rapat.notulen', $r->id),
        ]);
    }

    /** Rekap P5M per regu untuk satu bulan. */
    public function cetakP5m(Request $request)
    {
        $bulan = $this->bulan($request);

        return Inertia::render('Print/P5mRekap', [
            'dok'   => KopDokumen::cetak('komite-p5m', $this->perusahaanKop($request)),
            'labelBulan' => $bulan->translatedFormat('F Y'),
            'regu'  => Kepatuhan::perRegu($bulan),
            'p5m'   => P5m::query()->whereBetween('tanggal', [$bulan->copy()->startOfMonth()->toDateString(), $bulan->copy()->endOfMonth()->toDateString()])
                ->withCount('masukan')->orderBy('tanggal')->orderBy('id')->get()
                ->map(fn (P5m $p) => [
                    'kode' => $p->kode, 'tanggal' => $p->tanggal->translatedFormat('d M'), 'regu' => $p->regu_nama ?? '—',
                    'topik' => $p->topik, 'hadir' => $p->jumlah_hadir, 'masukan' => $p->masukan_count,
                ])->all(),
            'kembali' => route('komite.p5m', ['bulan' => $bulan->format('Y-m')]),
        ]);
    }

    /* ═══════════ bantu ═══════════ */

    private function barisRapat(Rapat $r): array
    {
        return [
            'id' => $r->id, 'kode' => $r->kode, 'jenis' => Katalog::JENIS_RAPAT[$r->jenis] ?? $r->jenis,
            'rencana' => $r->rencana_tanggal->translatedFormat('d M Y'), 'tempat' => $r->tempat,
            'status' => $r->status, 'labelStatus' => Rapat::LABEL_STATUS[$r->status] ?? $r->status,
            'terlambat' => $r->status === Rapat::DIJADWALKAN && $r->rencana_tanggal->lt(now()->startOfDay()),
            'url' => route('komite.rapat.notulen', $r->id),
        ];
    }

    private function barisKeputusan(Keputusan $k): array
    {
        $tl = $k->tindakLanjut;

        return [
            'id' => $k->id, 'uraian' => $k->uraian, 'pic' => $k->pic, 'target' => $k->target?->translatedFormat('d M Y'),
            'rapat' => $k->relationLoaded('rapat') ? $k->rapat?->kode : null,
            'status' => $tl?->status ?? 'rencana',
            'terlambat' => $tl && in_array($tl->status, TindakLanjut::TERBUKA, true) && $k->target?->lt(now()->startOfDay()),
        ];
    }

    private function bulan(Request $request): Carbon
    {
        $b = (string) $request->query('bulan', '');

        return preg_match('/^\d{4}-\d{2}$/', $b) ? Carbon::createFromFormat('Y-m-d', $b.'-01')->startOfDay() : now()->startOfMonth();
    }

    private function perusahaanId(): ?int
    {
        $u = auth()->user();

        return $u?->isAdmin() ? (Perusahaan::terpilih($u) ?? $u->company_id) : $u?->company_id;
    }

    /** Kode berurut per perusahaan: RPT/2026/001, P5M/2026/0001. */
    private function kodeBerikut(string $kelas, string $awalan, ?int $companyId, int $lebar): string
    {
        $tertinggi = 0;
        foreach ($kelas::withoutGlobalScopes()->where('company_id', $companyId)->where('kode', 'like', $awalan.'%')->pluck('kode') as $k) {
            if (preg_match('/(\d+)$/', (string) $k, $m)) $tertinggi = max($tertinggi, (int) $m[1]);
        }

        return $awalan.str_pad((string) ($tertinggi + 1), $lebar, '0', STR_PAD_LEFT);
    }
}
