<?php

namespace App\Http\Controllers\Statistik;

use App\Models\Statistik\{Area, Jejak, Manpower, Setelan};
use App\Support\Ekspor;
use App\Support\Statistik\{Katalog, Lingkup, Regulasi};
use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\{Rule, ValidationException};
use Inertia\Inertia;

/**
 * Manpower & jam kerja harian (FSD §2.1) — pembagi FR, SR, MFR, dan ASR.
 *
 * Alur: Admin HSE IUJP menginput per (tanggal, area, golongan, shift) →
 * diajukan → diverifikasi HSE IUP → disetujui PJO/KTT. Hanya yang
 * disetujui masuk statistik. Setiap perubahan angka setelah diajukan
 * tercatat di jejak append-only. Pagar kelelahan: rata-rata jam per orang
 * per shift di atas batas ditolak kecuali ada alasan darurat; total
 * mingguan per orang di atas batas diberi peringatan.
 */
class ManpowerController extends BasisStatistik
{
    private const AKSI = ['verifikasi', 'setujui', 'tolak', 'buka'];

    public function index(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        $l = Lingkup::untuk($c);
        $setelan = Setelan::untuk($c);
        $kemarin = Waktu::kini()->subDay()->toDateString();
        $tanggal = $request->date('tanggal')?->toDateString() ?? $kemarin;
        $bulan = substr($tanggal, 0, 7);
        [$a, $z] = Regulasi::bulan($bulan);

        $baris = $l->model(Manpower::class)->whereDate('tanggal', $tanggal)
            ->orderBy('perusahaan')->orderBy('area')->orderBy('kategori')->orderBy('shift')->get()
            ->map(fn (Manpower $b) => $this->barisManpower($b, $l));

        $antrean = $l->model(Manpower::class)->whereIn('status', [Manpower::DIAJUKAN, Manpower::DIVERIFIKASI])
            ->orderBy('tanggal')->orderBy('perusahaan')->limit(500)->get()
            ->map(fn (Manpower $b) => $this->barisManpower($b, $l));

        // Kalender bulan: status input per perusahaan per tanggal.
        $kalender = $l->tabel('stat_manpower', 'm')->whereBetween('m.tanggal', [$a->toDateString(), $z->toDateString().' 23:59:59'])
            ->groupBy('m.tanggal', 'm.perusahaan', 'm.company_id', 'm.status')
            ->selectRaw('m.tanggal, m.perusahaan, m.company_id, m.status, SUM(m.jam_total) as jam, SUM(m.hadir) as hadir')->get()
            ->groupBy(fn ($r) => $l->namaEfektif($r->perusahaan, $r->company_id))
            ->map(fn ($g) => $g->groupBy(fn ($r) => substr((string) $r->tanggal, 0, 10))->map(fn ($h) => [
                'status' => self::statusTerendah($h->pluck('status')->all()), 'jam' => round((float) $h->sum('jam'), 1), 'hadir' => (int) $h->sum('hadir'),
            ]));

        return Inertia::render('Statistik/Manpower', $this->bersama($request, $c) + [
            'judul' => 'Jam Kerja Harian', 'subjudul' => 'Manpower dan jam kerja per area, golongan, dan shift — pembagi FR dan SR.',
            'tanggal' => $tanggal, 'kemarin' => $kemarin, 'bulan' => $bulan,
            'baris' => $baris->values()->all(), 'antrean' => $antrean->values()->all(),
            'kalender' => $kalender, 'hariBulan' => (int) $z->format('j'),
            'kelelahan' => $this->kelelahan($l, $tanggal, (float) $setelan->batas_jam_minggu),
            'pilihan' => [
                'perusahaan' => StatistikController::namaPerusahaan_($c)->all(),
                'area' => $this->kueri(Area::class, $c)->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'Aktif'))
                    ->orderBy('kode')->get(['kode', 'nama'])->map(fn ($a) => ['kode' => $a->kode, 'nama' => $a->nama])->all(),
                'kategori' => Katalog::GOLONGAN_PEKERJA,
                'shift' => array_keys($setelan->durasi()),
            ],
            'setelan' => ['durasi' => $setelan->durasi(), 'batas_jam_shift' => (float) $setelan->batas_jam_shift,
                'batas_jam_minggu' => (float) $setelan->batas_jam_minggu, 'jam_tenggat' => $setelan->jam_tenggat],
            'izin' => $this->hak(),
        ]);
    }

    private function barisManpower(Manpower $b, Lingkup $l): array
    {
        return [
            'id' => $b->id, 'tanggal' => $b->tanggal?->toDateString(), 'perusahaan' => $l->namaEfektif($b->perusahaan, $b->company_id),
            'tertulis' => $b->perusahaan, 'area' => $b->area, 'kategori' => $b->kategori, 'shift' => $b->shift, 'hadir' => $b->hadir,
            'durasi_shift' => $b->durasi_shift, 'jam_lembur' => $b->jam_lembur, 'jam_izin' => $b->jam_izin, 'jam_total' => $b->jam_total,
            'per_orang' => Regulasi::jamPerOrang($b->hadir, $b->jam_total), 'alasan_darurat' => $b->alasan_darurat, 'catatan' => $b->catatan,
            'status' => $b->status, 'milik' => $b->company_id === auth()->user()?->company_id || auth()->user()?->isAdmin(),
            'diajukan_pada' => Waktu::lokal($b->diajukan_pada)?->format('Y-m-d H:i'),
        ];
    }

    /** Status paling awal dari sekumpulan baris satu hari — satu hari baru dianggap disetujui bila semuanya disetujui. */
    private static function statusTerendah(array $status): string
    {
        foreach ([Manpower::DITOLAK, Manpower::DRAF, Manpower::DIAJUKAN, Manpower::DIVERIFIKASI, Manpower::DISETUJUI] as $s) {
            if (in_array($s, $status, true)) return $s;
        }

        return Manpower::DRAF;
    }

    /**
     * Peringatan kelelahan mingguan: rata-rata jam per orang dalam tujuh
     * hari sampai tanggal itu, per (perusahaan, area, golongan).
     *
     * Dihitung PER HARI dulu — jam semua shift ÷ orang semua shift — lalu
     * dijumlah. Orang shift siang tidak ikut bekerja di shift malam; membagi
     * jam kedua shift dengan rata-rata orang per baris (satu shift) membuat
     * kru 12 jam tampak bekerja 168 jam seminggu.
     */
    private function kelelahan(Lingkup $l, string $tanggal, float $batas): array
    {
        $dari = CarbonImmutable::parse($tanggal)->subDays(6)->toDateString();

        return $l->tabel('stat_manpower', 'm')->whereBetween('m.tanggal', [$dari, $tanggal.' 23:59:59'])->where('m.status', '!=', Manpower::DITOLAK)
            ->groupBy('m.perusahaan', 'm.company_id', 'm.area', 'm.kategori', 'm.tanggal')
            ->selectRaw('m.perusahaan, m.company_id, m.area, m.kategori, m.tanggal, SUM(m.jam_total) as jam, SUM(m.hadir) as hadir')
            ->get()
            ->groupBy(fn ($r) => implode("\x1F", [$r->perusahaan, $r->company_id, $r->area, $r->kategori]))
            ->map(function ($perHari) use ($l) {
                $r = $perHari->first();

                return ['perusahaan' => $l->namaEfektif($r->perusahaan, $r->company_id), 'area' => $r->area, 'kategori' => $r->kategori,
                    'jam_orang' => round($perHari->sum(fn ($h) => $h->hadir > 0 ? $h->jam / $h->hadir : 0), 1), 'hari' => $perHari->count()];
            })
            ->filter(fn ($r) => $r['jam_orang'] > $batas)->sortByDesc('jam_orang')->values()->all();
    }

    /* ═══════════ input ═══════════ */

    public function simpanHarian(Request $request)
    {
        Gate::authorize('statistik.tambah');
        $c = $this->perusahaanSimpan($request);
        $setelan = Setelan::untuk($c);
        $shift = array_keys($setelan->durasi());

        $data = $request->validate([
            'tanggal' => ['required', 'date', 'before_or_equal:'.Waktu::kini()->toDateString()],
            'perusahaan' => ['nullable', 'string', 'max:150'],
            'ajukan' => ['boolean'],
            'baris' => ['required', 'array', 'min:1', 'max:200'],
            'baris.*.area' => ['nullable', 'string', 'max:120'],
            'baris.*.kategori' => ['required', Rule::in(Katalog::GOLONGAN_PEKERJA)],
            'baris.*.shift' => ['required', Rule::in($shift)],
            'baris.*.hadir' => ['required', 'integer', 'min:0', 'max:100000'],
            'baris.*.durasi_shift' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'baris.*.jam_lembur' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'baris.*.jam_izin' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'baris.*.alasan_darurat' => ['nullable', 'string', 'max:300'],
            'baris.*.catatan' => ['nullable', 'string', 'max:500'],
        ], [], ['baris.*.hadir' => 'jumlah hadir', 'baris.*.shift' => 'shift', 'baris.*.kategori' => 'golongan']);

        $tanggal = CarbonImmutable::parse($data['tanggal'])->toDateString();
        $this->pastikanTerbuka($c, $tanggal);
        $perusahaan = trim((string) ($data['perusahaan'] ?? ''));
        $durasi = $setelan->durasi();
        $batas = (float) $setelan->batas_jam_shift;
        $u = $request->user();
        $ajukan = (bool) ($data['ajukan'] ?? false);

        $kunciDipakai = [];
        foreach ($data['baris'] as $i => $b) {
            $k = trim((string) ($b['area'] ?? '')).'|'.$b['kategori'].'|'.$b['shift'];
            if (isset($kunciDipakai[$k])) {
                throw ValidationException::withMessages(["baris.$i.area" => 'Area, golongan, dan shift yang sama ditulis dua kali.']);
            }
            $kunciDipakai[$k] = true;
        }

        $jumlah = DB::transaction(function () use ($data, $c, $tanggal, $perusahaan, $durasi, $batas, $u, $ajukan) {
            $n = 0;
            foreach ($data['baris'] as $i => $b) {
                $d = (float) ($b['durasi_shift'] ?? 0) ?: ($durasi[$b['shift']] ?? 0);
                $jam = Regulasi::jamKerja((int) $b['hadir'], $d, (float) ($b['jam_lembur'] ?? 0), (float) ($b['jam_izin'] ?? 0));
                $perOrang = Regulasi::jamPerOrang((int) $b['hadir'], $jam['total']);
                $alasan = trim((string) ($b['alasan_darurat'] ?? '')) ?: null;
                if ($perOrang > $batas && !$alasan) {
                    throw ValidationException::withMessages(["baris.$i.alasan_darurat" =>
                        "Rata-rata {$perOrang} jam per orang melebihi batas {$batas} jam per shift — isi alasan darurat atau periksa angkanya."]);
                }

                $kunci = ['company_id' => $c, 'tanggal' => $tanggal, 'perusahaan' => $perusahaan,
                    'area' => trim((string) ($b['area'] ?? '')), 'kategori' => $b['kategori'], 'shift' => $b['shift']];
                $ada = self::cari($kunci);
                if ($ada && !$ada->bolehDisunting()) {
                    throw ValidationException::withMessages(["baris.$i.hadir" => "Baris {$b['kategori']} · {$b['shift']}".($kunci['area'] ? " · {$kunci['area']}" : '')
                        ." sudah {$ada->status} — minta penyetuju membukanya kembali bila angkanya perlu dikoreksi."]);
                }

                $isi = [
                    'hadir' => (int) $b['hadir'], 'durasi_shift' => $d, 'jam_reguler' => $jam['reguler'], 'jam_lembur' => (float) ($b['jam_lembur'] ?? 0),
                    'jam_izin' => (float) ($b['jam_izin'] ?? 0), 'jam_total' => $jam['total'], 'alasan_darurat' => $alasan,
                    'catatan' => trim((string) ($b['catatan'] ?? '')) ?: null,
                ];
                if ($ajukan) $isi += ['status' => Manpower::DIAJUKAN, 'diajukan_pada' => now(), 'diajukan_oleh' => $u->id];
                elseif ($ada?->status === Manpower::DITOLAK) $isi['status'] = Manpower::DRAF;

                $sebelum = $ada?->only(['hadir', 'jam_total', 'status']);
                if ($ada) {
                    $ada->fill($isi)->save();
                    $baris = $ada;
                } else {
                    $baris = Manpower::create($kunci + $isi + ['user_id' => $u->id, 'status' => $isi['status'] ?? Manpower::DRAF]);
                }
                if ($ajukan || $ada) Jejak::catat($c, 'manpower', $baris->id, $ajukan ? 'ajukan' : 'ubah', $sebelum, $baris->only(['hadir', 'jam_total', 'status']));
                $n++;
            }

            return $n;
        });

        $this->catat($c, $ajukan ? 'Ajukan' : 'Simpan', 'Jam Kerja Harian', $tanggal.' · '.($perusahaan ?: $this->namaPerusahaan($c)).' · '.$jumlah.' baris');

        return back()->with('ok', $jumlah.' baris jam kerja '.$tanggal.($ajukan ? ' diajukan untuk diverifikasi.' : ' tersimpan sebagai draf.'));
    }

    /**
     * Baris dengan kunci unik yang sama. Tanggal dicocokkan sebagai TANGGAL:
     * kolom bercast date tersimpan berjam di SQLite, dan pencocokan teks
     * "2026-03-01" tidak akan menemukan "2026-03-01 00:00:00".
     */
    private static function cari(array $kunci): ?Manpower
    {
        $tgl = $kunci['tanggal'];
        unset($kunci['tanggal']);

        return Manpower::withoutGlobalScopes()->where($kunci)->whereDate('tanggal', $tgl)->first();
    }

    /** Verifikasi, setujui, tolak, atau buka kembali sekumpulan baris. */
    public function putuskan(Request $request)
    {
        $data = $request->validate([
            'id' => ['required', 'array', 'min:1', 'max:1000'], 'id.*' => ['integer'],
            'aksi' => ['required', Rule::in(self::AKSI)],
            'catatan' => [Rule::requiredIf(in_array($request->input('aksi'), ['tolak', 'buka'], true)), 'nullable', 'string', 'max:500'],
        ], [], ['catatan' => 'alasan']);

        $aksi = $data['aksi'];
        Gate::authorize(match ($aksi) {
            'verifikasi' => 'statistik.verifikasi',
            'setujui', 'buka' => 'statistik.setujui',
            'tolak' => $this->boleh('setujui') ? 'statistik.setujui' : 'statistik.verifikasi',
        });

        $l = Lingkup::untuk($this->perusahaanAktif($request));
        $baris = $l->model(Manpower::class)->whereIn('id', $data['id'])->get();
        abort_if($baris->isEmpty(), 404);
        $u = $request->user();

        $dari = match ($aksi) {
            'verifikasi' => [Manpower::DIAJUKAN],
            'setujui' => [Manpower::DIAJUKAN, Manpower::DIVERIFIKASI],
            'tolak' => [Manpower::DIAJUKAN, Manpower::DIVERIFIKASI],
            'buka' => [Manpower::DISETUJUI],
        };

        $n = DB::transaction(function () use ($baris, $aksi, $dari, $u, $data) {
            $n = 0;
            foreach ($baris as $b) {
                if (!in_array($b->status, $dari, true)) continue;
                $this->pastikanTerbuka($b->company_id, $b->tanggal->toDateString(), 'id');
                $sebelum = $b->only(['status', 'hadir', 'jam_total']);
                $isi = match ($aksi) {
                    'verifikasi' => ['status' => Manpower::DIVERIFIKASI, 'diverifikasi_pada' => now(), 'diverifikasi_oleh' => $u->id],
                    'setujui' => ['status' => Manpower::DISETUJUI, 'disetujui_pada' => now(), 'disetujui_oleh' => $u->id],
                    'tolak' => ['status' => Manpower::DITOLAK, 'catatan' => $data['catatan']],
                    'buka' => ['status' => Manpower::DIAJUKAN, 'disetujui_pada' => null, 'disetujui_oleh' => null],
                };
                $b->forceFill($isi)->save();
                Jejak::catat($b->company_id, 'manpower', $b->id, $aksi, $sebelum, $b->only(['status', 'hadir', 'jam_total']), $data['catatan'] ?? null);
                $n++;
            }

            return $n;
        });

        $this->catat($l->pusat, ucfirst($aksi), 'Jam Kerja Harian', $n.' baris');

        return back()->with($n ? 'ok' : 'galat', $n ? $n.' baris jam kerja '.['verifikasi' => 'diverifikasi', 'setujui' => 'disetujui', 'tolak' => 'ditolak', 'buka' => 'dibuka kembali'][$aksi].'.'
            : 'Tidak ada baris yang statusnya dapat diproses dengan aksi itu.');
    }

    public function hapusBaris(Request $request, int $id)
    {
        Gate::authorize('statistik.tambah');
        $b = Manpower::query()->whereKey($id)->firstOrFail();
        if (!$b->bolehDisunting()) return back()->with('galat', 'Baris yang sudah diajukan tidak dapat dihapus.');
        $this->pastikanTerbuka($b->company_id, $b->tanggal->toDateString(), 'id');
        $b->delete();
        $this->catat($b->company_id, 'Hapus', 'Jam Kerja Harian', $b->tanggal->toDateString().' · '.$b->kategori.' · '.$b->shift);

        return back()->with('ok', 'Baris jam kerja dihapus.');
    }

    /**
     * Impor CSV jam kerja — kolom: tanggal, perusahaan, area, golongan,
     * shift, hadir, durasi, lembur, izin, alasan_darurat. Masuk sebagai
     * draf; baris yang sudah diajukan tidak ditimpa.
     */
    public function impor(Request $request)
    {
        Gate::authorize('statistik.tambah');
        $request->validate(['berkas' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $c = $this->perusahaanSimpan($request);
        $setelan = Setelan::untuk($c);
        $durasi = $setelan->durasi();

        $f = new \SplFileObject($request->file('berkas')->getRealPath());
        $f->setFlags(\SplFileObject::READ_CSV | \SplFileObject::SKIP_EMPTY | \SplFileObject::READ_AHEAD);
        $kepala = null; $masuk = 0; $lewat = [];
        foreach ($f as $no => $r) {
            if (!is_array($r) || $r === [null]) continue;
            if (count($r) === 1 && str_contains((string) $r[0], ';')) $r = str_getcsv((string) $r[0], ';');
            if ($kepala === null) { $kepala = array_map(fn ($v) => mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $v))), $r); continue; }
            $x = array_combine($kepala, array_pad(array_slice($r, 0, count($kepala)), count($kepala), null)) ?: [];
            $tgl = rescue(fn () => CarbonImmutable::parse((string) ($x['tanggal'] ?? ''))->toDateString(), null, false);
            $gol = collect(Katalog::GOLONGAN_PEKERJA)->first(fn ($g) => mb_strtolower($g) === mb_strtolower(trim((string) ($x['golongan'] ?? $x['kategori'] ?? ''))));
            $sh = collect(array_keys($durasi))->first(fn ($s) => mb_strtolower($s) === mb_strtolower(trim((string) ($x['shift'] ?? ''))));
            $hadir = filter_var($x['hadir'] ?? null, FILTER_VALIDATE_INT);
            if (!$tgl || !$gol || !$sh || $hadir === false || $hadir < 0 || $tgl > Waktu::kini()->toDateString()) { $lewat[] = $no + 1; continue; }

            $kunci = ['company_id' => $c, 'tanggal' => $tgl, 'perusahaan' => trim((string) ($x['perusahaan'] ?? '')),
                'area' => trim((string) ($x['area'] ?? '')), 'kategori' => $gol, 'shift' => $sh];
            $ada = self::cari($kunci);
            if ($ada && !$ada->bolehDisunting()) { $lewat[] = $no + 1; continue; }
            try { $this->pastikanTerbuka($c, $tgl); } catch (ValidationException) { $lewat[] = $no + 1; continue; }

            $d = (float) str_replace(',', '.', (string) ($x['durasi'] ?? '')) ?: ($durasi[$sh] ?? 0);
            $lembur = (float) str_replace(',', '.', (string) ($x['lembur'] ?? 0));
            $izin = (float) str_replace(',', '.', (string) ($x['izin'] ?? 0));
            $jam = Regulasi::jamKerja($hadir, $d, $lembur, $izin);
            $alasan = trim((string) ($x['alasan_darurat'] ?? '')) ?: null;
            if (Regulasi::jamPerOrang($hadir, $jam['total']) > (float) $setelan->batas_jam_shift && !$alasan) { $lewat[] = $no + 1; continue; }

            $isi = ['hadir' => $hadir, 'durasi_shift' => $d, 'jam_reguler' => $jam['reguler'], 'jam_lembur' => $lembur, 'jam_izin' => $izin,
                'jam_total' => $jam['total'], 'alasan_darurat' => $alasan, 'status' => Manpower::DRAF];
            $ada ? $ada->fill($isi)->save() : Manpower::create($kunci + $isi + ['user_id' => $request->user()->id]);
            $masuk++;
        }

        $this->catat($c, 'Impor', 'Jam Kerja Harian', $masuk.' baris'.($lewat ? ' · dilewati baris '.implode(', ', array_slice($lewat, 0, 20)) : ''));

        return back()->with($masuk ? 'ok' : 'galat', $masuk.' baris diimpor sebagai draf.'.($lewat ? ' Dilewati: baris '.implode(', ', array_slice($lewat, 0, 20)).(count($lewat) > 20 ? '…' : '').' (tanggal/golongan/shift tidak dikenal, sudah diajukan, periode terkunci, atau melebihi batas jam tanpa alasan).' : ''));
    }

    public function unduh(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        $l = Lingkup::untuk($c);
        $bulan = $this->bulanDiminta($request);
        [$a, $z] = Regulasi::bulan($bulan);

        $baris = $l->model(Manpower::class)->whereBetween('tanggal', [$a->toDateString(), $z->toDateString().' 23:59:59'])
            ->orderBy('tanggal')->orderBy('perusahaan')->lazy()
            ->map(fn (Manpower $b) => [$b->tanggal?->toDateString(), self::selAman($l->namaEfektif($b->perusahaan, $b->company_id)), self::selAman($b->area),
                $b->kategori, $b->shift, $b->hadir, $b->durasi_shift, $b->jam_lembur, $b->jam_izin, $b->jam_total, self::selAman($b->alasan_darurat), $b->status]);

        return Ekspor::csv('statistik-jam-kerja-'.$bulan, ['tanggal', 'perusahaan', 'area', 'golongan', 'shift', 'hadir', 'durasi', 'lembur', 'izin',
            'jam_total', 'alasan_darurat', 'status'], $baris);
    }

    public function setelan(Request $request)
    {
        Gate::authorize('statistik.master');
        $c = $this->perusahaanSimpan($request);
        $data = $request->validate([
            'durasi' => ['required', 'array', 'min:1', 'max:6'],
            'durasi.*' => ['required', 'numeric', 'min:1', 'max:24'],
            'batas_jam_shift' => ['required', 'numeric', 'min:4', 'max:24'],
            'batas_jam_minggu' => ['required', 'numeric', 'min:20', 'max:168'],
            'jam_tenggat' => ['required', 'date_format:H:i'],
        ]);
        $durasi = [];
        foreach ($data['durasi'] as $nama => $jam) {
            $nama = mb_substr(trim((string) $nama), 0, 10);
            if ($nama !== '') $durasi[$nama] = (float) $jam;
        }

        Setelan::withoutGlobalScopes()->updateOrCreate(['company_id' => $c], [
            'durasi_shift' => $durasi, 'batas_jam_shift' => $data['batas_jam_shift'], 'batas_jam_minggu' => $data['batas_jam_minggu'],
            'jam_tenggat' => $data['jam_tenggat'],
        ]);
        $this->catat($c, 'Ubah', 'Setelan', 'shift '.implode(', ', array_map(fn ($k, $v) => "$k {$v} jam", array_keys($durasi), $durasi)));

        return back()->with('ok', 'Setelan jam kerja disimpan.');
    }
}
