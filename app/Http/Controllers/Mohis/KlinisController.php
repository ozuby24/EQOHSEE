<?php

namespace App\Http\Controllers\Mohis;

use App\Models\Mohis\{Jejak, Keputusan, Observasi as Obs, Pak, Pekerja, Pemeriksaan, Setelan, Skor, TindakLanjut};
use App\Support\Mohis\{Hasil, Klinis, Observasi, Pemberitahuan, Penilai, Prioritas, Registri};
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Rekam klinis individu: antrean tindak lanjut, profil pekerja dengan
 * riwayat longitudinal, input pemeriksaan, koreksi observasi, dan hitung
 * ulang skor. Seluruhnya untuk pemegang hak klinis; setiap pembukaan
 * rekam tercatat di jejak audit beserta tujuannya.
 */
class KlinisController extends BasisMohis
{
    /** Tujuan pembukaan rekam yang dicatat di jejak audit. */
    public const TUJUAN = [
        'review_klinis' => 'Review klinis',
        'tindak_lanjut' => 'Tindak lanjut antrean',
        'kelayakan' => 'Penilaian kelayakan kerja',
        'pak' => 'Diagnosis PAK',
        'koreksi' => 'Koreksi data',
    ];

    /* ═══════════ antrean tindak lanjut ═══════════ */

    public function antrean(Request $request)
    {
        $this->wajib($request, 'klinis');
        $c = $this->perusahaanAktif($request);
        $s = Setelan::untuk($c);
        $kini = now();

        $tugas = TindakLanjut::query()->when($c, fn ($q) => $q->where('company_id', $c))
            ->with(['pekerja:id,kode,nama,departemen,jabatan,kritis', 'penutup:id,name'])
            ->where(fn ($q) => $q->whereIn('status', TindakLanjut::BERJALAN)->orWhere('updated_at', '>=', $kini->copy()->subDays(30)))
            ->orderByDesc('id')->limit(2000)->get();

        $baris = $tugas->map(fn (TindakLanjut $t) => [
            'id' => $t->id, 'prioritas' => $t->prioritas, 'label' => Prioritas::LABEL[$t->prioritas] ?? $t->prioritas,
            'peringkat' => Prioritas::peringkat($t->prioritas), 'jenis' => $t->jenis, 'pemicu' => $t->pemicu,
            'tenggat' => $t->tenggat?->toIso8601String(),
            'sisa_jam' => $t->tenggat ? round(($t->tenggat->getTimestamp() - $kini->getTimestamp()) / 3600, 1) : null,
            'status' => $t->status, 'status_label' => TindakLanjut::STATUS[$t->status] ?? $t->status, 'berjalan' => $t->berjalan(),
            'catatan' => $t->catatan, 'dibuat' => $t->created_at?->toIso8601String(),
            'selesai_pada' => $t->selesai_pada?->toIso8601String(), 'penutup' => $t->penutup?->name,
            'tepat' => $t->status === TindakLanjut::SELESAI && $t->selesai_pada && $t->tenggat ? $t->selesai_pada->lessThanOrEqualTo($t->tenggat) : null,
            'pemeriksaan_id' => $t->pemeriksaan_id,
            'boleh_tutup' => $this->boleh('tinjau') || !in_array($t->prioritas, [Prioritas::URGENT, Prioritas::TINGGI], true),
            'pekerja' => $t->pekerja ? ['id' => $t->pekerja->id, 'kode' => $t->pekerja->kode, 'nama' => $t->pekerja->nama,
                'departemen' => $t->pekerja->departemen, 'jabatan' => $t->pekerja->jabatan, 'kritis' => $t->pekerja->kritis()] : null,
        ])->sort(function ($a, $b) {
            // Yang berjalan dahulu: prioritas tertinggi, lalu tenggat terdekat. Yang selesai: terbaru dahulu.
            if ($a['berjalan'] !== $b['berjalan']) return $a['berjalan'] ? -1 : 1;
            if ($a['berjalan']) return [$b['peringkat'], $a['tenggat']] <=> [$a['peringkat'], $b['tenggat']];

            return strcmp((string) $b['selesai_pada'], (string) $a['selesai_pada']);
        })->values();

        $ringkas = [];
        foreach ([Prioritas::URGENT, Prioritas::TINGGI, Prioritas::TINJAU] as $p) {
            $g = $baris->where('berjalan', true)->where('prioritas', $p);
            $ringkas[] = ['prioritas' => $p, 'label' => Prioritas::LABEL[$p], 'terbuka' => $g->count(),
                'lewat' => $g->filter(fn ($t) => $t['sisa_jam'] !== null && $t['sisa_jam'] < 0)->count()];
        }
        $ditutup = $baris->where('status', TindakLanjut::SELESAI)->whereNotNull('tepat');

        return Inertia::render('Mohis/Antrean', $this->bersama($request, $c) + [
            'tugas' => $baris,
            'ringkas' => $ringkas,
            'kepatuhan' => ['selesai' => $ditutup->count(), 'tepat' => $ditutup->where('tepat', true)->count()],
            'labelStatus' => TindakLanjut::STATUS,
            'sla' => ['urgent' => $s->sla_urgent_jam, 'tinggi' => $s->sla_tinggi_hari, 'tinjau' => $s->sla_tinjau_hari],
        ]);
    }

    public function ubahTugas(Request $request, int $id)
    {
        $this->wajib($request, 'klinis');
        $t = TindakLanjut::query()->whereKey($id)->firstOrFail();
        $data = $request->validate([
            'status' => ['required', Rule::in([TindakLanjut::DIJADWALKAN, TindakLanjut::SELESAI, TindakLanjut::BATAL])],
            'catatan' => [Rule::requiredIf($request->input('status') === TindakLanjut::BATAL), 'nullable', 'string', 'max:1000'],
        ], ['catatan.required' => 'Tuliskan alasan pembatalan.'], ['status' => 'status', 'catatan' => 'catatan']);

        if (!$t->berjalan()) {
            throw ValidationException::withMessages(['status' => 'Tugas ini sudah ditutup.']);
        }
        $tutup = in_array($data['status'], [TindakLanjut::SELESAI, TindakLanjut::BATAL], true);
        if ($tutup && in_array($t->prioritas, [Prioritas::URGENT, Prioritas::TINGGI], true)) {
            // Review prioritas tinggi dan segera hanya ditutup dokter perusahaan.
            $this->wajib($request, 'tinjau');
        }

        $catatan = trim((string) ($data['catatan'] ?? ''));
        $t->forceFill([
            'status' => $data['status'],
            'catatan' => $catatan !== '' ? $catatan : $t->catatan,
            'selesai_pada' => $tutup ? now() : null,
            'selesai_oleh' => $tutup ? $request->user()->id : null,
        ])->save();

        $w = Pekerja::withoutGlobalScopes()->find($t->pekerja_id);
        Jejak::catat($t->company_id, 'tindak_lanjut', 'tindak_lanjut', $t->id,
            'Tugas #'.$t->id.' ('.(Prioritas::LABEL[$t->prioritas] ?? $t->prioritas).') · '.($w?->kode ?? '-').' → '.TindakLanjut::STATUS[$t->status], 'tindak_lanjut');

        return back()->with('ok', 'Tugas '.($w?->kode ?? '').' diperbarui: '.TindakLanjut::STATUS[$t->status].'.');
    }

    /* ═══════════ profil pekerja ═══════════ */

    public function profil(Request $request, int $id)
    {
        $this->wajib($request, 'klinis');
        $w = $this->pekerja($request, $id);
        $c = $w->company_id;
        $s = Setelan::untuk($c);
        $tujuan = array_key_exists((string) $request->query('tujuan'), self::TUJUAN) ? (string) $request->query('tujuan') : 'review_klinis';

        $periksa = Pemeriksaan::query()->where('pekerja_id', $w->id)->withCount(['observasi' => fn ($q) => $q->where('aktif', true)])
            ->orderBy('tanggal')->orderBy('id')->get();
        $pilihId = $request->integer('periksa');
        $pilih = $periksa->firstWhere('id', $pilihId) ?? $periksa->last();

        // Skor versi berjalan seluruh pemeriksaan — untuk seri longitudinal dan lencana linimasa.
        $skor = Skor::query()->whereIn('pemeriksaan_id', $periksa->pluck('id')->all() ?: [0])->get()
            ->groupBy('pemeriksaan_id');
        $obs = Obs::query()->whereIn('pemeriksaan_id', $periksa->pluck('id')->all() ?: [0])->where('aktif', true)
            ->get(['pemeriksaan_id', 'kode', 'nilai', 'teks'])->groupBy('pemeriksaan_id')
            ->map(fn ($g) => $g->mapWithKeys(fn ($o) => [$o->kode => $o->nilaiBaku()]));

        $berjalan = fn ($g, string $kode) => ($g ?? collect())->first(fn ($r) => $r->kode === $kode && $r->versi === Registri::versi($kode));

        $seri = $periksa->map(function (Pemeriksaan $p) use ($skor, $obs, $berjalan) {
            $o = $obs->get($p->id, collect());
            $g = $skor->get($p->id);
            $rahma = $berjalan($g, 'RAHMA');
            $bmi = $berjalan($g, 'BMI');
            $ckd = $berjalan($g, 'CKD_EPI');
            $aud = array_filter([$o->get('AUD_K_4000'), $o->get('AUD_L_4000')], fn ($v) => $v !== null);

            return [
                'id' => $p->id, 'tanggal' => $p->tanggal->toDateString(),
                'td_sis' => $o->get('TD_SIS'), 'td_dia' => $o->get('TD_DIA'), 'lp' => $o->get('LP'),
                'gdp' => $o->get('GDP'), 'tg' => $o->get('TG'), 'hdl' => $o->get('HDL'),
                'bmi' => $bmi && $bmi->status === Hasil::DIHITUNG ? $bmi->nilai : null,
                'egfr' => $ckd && $ckd->status === Hasil::DIHITUNG ? $ckd->nilai : null,
                'rahma' => $rahma && $rahma->status === Hasil::DIHITUNG ? $rahma->kategori : null,
                'rahma_x' => $rahma?->sumbu_x, 'rahma_y' => $rahma?->sumbu_y,
                'fev1_z' => $o->get('FEV1_Z'), 'aud_4k' => $aud ? max($aud) : ($o->get('AUD_4K_MAKS') ?? null),
            ];
        })->values();

        Jejak::catat($c, 'lihat_rekam', 'pekerja', $w->id, 'Rekam '.$w->kode.($pilih ? ' · pemeriksaan #'.$pilih->id : ''), $tujuan);

        return Inertia::render('Mohis/Profil', $this->bersama($request, $this->perusahaanAktif($request)) + [
            'pekerja' => [
                'id' => $w->id, 'kode' => $w->kode, 'nama' => $w->nama, 'jenis_kelamin' => $w->jenis_kelamin,
                'tanggal_lahir' => $w->tanggal_lahir?->toDateString(),
                'usia' => $w->tanggal_lahir ? Klinis::usia($w->tanggal_lahir, Waktu::kini()) : $periksa->last()?->usia,
                'perusahaan' => $w->perusahaan, 'site' => $w->site, 'departemen' => $w->departemen, 'jabatan' => $w->jabatan,
                'seg' => $w->seg, 'kritis' => $w->kritis(), 'status' => $w->status, 'mulai_kerja' => $w->mulai_kerja?->toDateString(),
            ],
            'tujuan' => $tujuan, 'tujuanOpsi' => self::TUJUAN,
            'periksa' => $periksa->reverse()->values()->map(fn (Pemeriksaan $p) => [
                'id' => $p->id, 'tanggal' => $p->tanggal->toDateString(), 'jenis' => $p->jenis, 'klinik' => $p->klinik, 'sumber' => $p->sumber,
                'usia' => $p->usia, 'prioritas' => $p->prioritas, 'observasi' => $p->observasi_count,
                'rahma' => ($r = $berjalan($skor->get($p->id), 'RAHMA')) && $r->status === Hasil::DIHITUNG ? $r->kategori : null,
            ]),
            'pilih' => $pilih ? $this->rincianPemeriksaan($pilih, $s) : null,
            'seri' => $seri,
            'kelayakan' => Keputusan::query()->where('pekerja_id', $w->id)->orderByDesc('id')->get()->map(fn (Keputusan $k) => [
                'id' => $k->id, 'versi' => $k->versi, 'status' => $k->status, 'status_label' => Keputusan::STATUS[$k->status] ?? $k->status,
                'pembatasan' => $k->pembatasan, 'berlaku_sampai' => $k->berlaku_sampai?->toDateString(), 'catatan_klinis' => $k->catatan_klinis,
                'penanda_tangan' => $k->penanda_tangan, 'ditandatangani_pada' => $k->ditandatangani_pada?->toIso8601String(),
                'aktif' => $k->aktif, 'alasan_amandemen' => $k->alasan_amandemen, 'pemeriksaan_id' => $k->pemeriksaan_id,
                'sinkron' => $k->sinkron, 'sinkron_pesan' => $k->sinkron_pesan,
            ]),
            'tugas' => TindakLanjut::query()->where('pekerja_id', $w->id)->with('penutup:id,name')->orderByDesc('id')->limit(50)->get()
                ->map(fn (TindakLanjut $t) => [
                    'id' => $t->id, 'prioritas' => $t->prioritas, 'label' => Prioritas::LABEL[$t->prioritas] ?? $t->prioritas, 'jenis' => $t->jenis,
                    'pemicu' => $t->pemicu, 'tenggat' => $t->tenggat?->toIso8601String(), 'status' => $t->status,
                    'status_label' => TindakLanjut::STATUS[$t->status] ?? $t->status, 'selesai_pada' => $t->selesai_pada?->toIso8601String(),
                    'penutup' => $t->penutup?->name, 'catatan' => $t->catatan, 'pemeriksaan_id' => $t->pemeriksaan_id,
                    'lewat' => $t->berjalan() && $t->tenggat?->isPast(),
                ]),
            'pak' => Pak::query()->where('pekerja_id', $w->id)->orderByDesc('tanggal')->get(['id', 'nomor', 'tanggal', 'status', 'keputusan', 'langkah_selesai'])
                ->map(fn (Pak $p) => ['id' => $p->id, 'nomor' => $p->nomor, 'tanggal' => $p->tanggal?->toDateString(), 'status' => $p->status,
                    'keputusan' => $p->keputusan, 'keputusan_label' => Pak::KEPUTUSAN[$p->keputusan] ?? null, 'langkah' => $p->langkah_selesai]),
            'kamus' => MohisController::kamusObservasi(),
            'matriks' => MohisController::matriksRahma(),
            'labelPrioritas' => Prioritas::LABEL,
            'labelStatus' => Hasil::LABEL_STATUS,
            'labelKelayakan' => Keputusan::STATUS,
            'satuanTampil' => $s->satuan_tampil,
        ]);
    }

    /** Observasi (aktif dan riwayat koreksinya), skor, dan audiogram satu pemeriksaan. */
    private function rincianPemeriksaan(Pemeriksaan $p, Setelan $s): array
    {
        $obs = Obs::query()->where('pemeriksaan_id', $p->id)->with('user:id,name')->orderBy('id')->get();
        $aktif = $obs->where('aktif', true)->mapWithKeys(fn ($o) => [$o->kode => $o->nilaiBaku()])->all();

        $observasi = $obs->map(function (Obs $o) use ($s) {
            $d = Observasi::definisi($o->kode) ?? ['l' => $o->kode, 'g' => 'Lainnya'];
            [$v, $satuan] = Observasi::tampil($o->kode, $o->nilai, $s->satuan_tampil);

            return [
                'id' => $o->id, 'kode' => $o->kode, 'l' => $d['l'], 'g' => $d['g'],
                // mmol/L butuh dua desimal (5,4 mmol/L), satuan baku memakai desimal katalognya.
                'tampil' => $o->teks !== null ? (($d['opsi'] ?? [])[$o->teks] ?? $o->teks) : Observasi::format($v, ['des' => $satuan === 'mmol/L' ? 2 : ($d['des'] ?? 1)] + $d),
                'satuan' => $o->teks !== null ? null : $satuan,
                'mentah' => $o->nilai_mentah, 'satuan_mentah' => $o->satuan_mentah,
                'dikonversi' => $o->satuan_mentah !== null && $o->satuan !== null && $o->satuan_mentah !== $o->satuan,
                'aktif' => $o->aktif, 'koreksi_dari' => $o->koreksi_dari, 'alasan' => $o->alasan_koreksi,
                'oleh' => $o->user?->name, 'waktu' => $o->created_at?->toIso8601String(),
            ];
        })->values();

        $skor = Skor::query()->where('pemeriksaan_id', $p->id)->orderBy('id')->get();
        $kini = $skor->filter(fn ($r) => $r->versi === Registri::versi($r->kode));
        $urut = array_flip(array_keys(Registri::SKOR));

        $dasar = Penilai::audioDasar($p);

        return [
            'id' => $p->id, 'tanggal' => $p->tanggal->toDateString(), 'jenis' => $p->jenis, 'klinik' => $p->klinik, 'sumber' => $p->sumber,
            'usia' => $p->usia, 'prioritas' => $p->prioritas, 'dihitung_pada' => $p->dihitung_pada?->toIso8601String(),
            'observasi' => $observasi,
            'skor' => $kini->sortBy(fn ($r) => $urut[$r->kode] ?? 99)->values()->map(fn (Skor $r) => [
                'kode' => $r->kode, 'nama' => Registri::nama($r->kode), 'versi' => $r->versi, 'domain' => Registri::SKOR[$r->kode]['domain'] ?? null,
                'status' => $r->status, 'nilai' => $r->nilai, 'kategori' => $r->kategori, 'tingkat' => $r->tingkat,
                'sumbu_x' => $r->sumbu_x, 'sumbu_y' => $r->sumbu_y, 'prioritas' => $r->prioritas, 'rincian' => $r->rincian ?? [],
            ]),
            'skor_lama' => $skor->reject(fn ($r) => $r->versi === Registri::versi($r->kode))->values()->map(fn (Skor $r) => [
                'kode' => $r->kode, 'nama' => Registri::nama($r->kode), 'versi' => $r->versi, 'status' => $r->status, 'kategori' => $r->kategori,
                'dihitung' => $r->updated_at?->toIso8601String(),
            ]),
            'audiogram' => [
                'kini' => ['K' => Klinis::ambang($aktif, 'K'), 'L' => Klinis::ambang($aktif, 'L'), 'kalibrasi' => $aktif['AUD_KALIBRASI'] ?? null],
                'dasar' => $dasar,
            ],
        ];
    }

    /* ═══════════ input pemeriksaan ═══════════ */

    public function formPeriksa(Request $request)
    {
        $this->wajib($request, 'periksa');
        $c = $this->perusahaanAktif($request);

        $pekerja = Pekerja::query()->when($c, fn ($q) => $q->where('company_id', $c))->where('status', 'Aktif')
            ->orderBy('nama')->limit(5000)->get(['id', 'kode', 'nama', 'jenis_kelamin', 'tanggal_lahir', 'departemen', 'jabatan', 'kritis'])
            ->map(fn (Pekerja $w) => ['id' => $w->id, 'kode' => $w->kode, 'nama' => $w->nama, 'jk' => $w->jk(), 'departemen' => $w->departemen,
                'jabatan' => $w->jabatan, 'kritis' => $w->kritis(), 'lahir' => $w->tanggal_lahir !== null]);

        return Inertia::render('Mohis/Periksa', $this->bersama($request, $c) + [
            'pekerja' => $pekerja,
            'pilih' => $request->integer('pekerja') ?: null,
            'kamus' => MohisController::kamusObservasi(),
            'jenis' => Pemeriksaan::JENIS,
        ]);
    }

    public function simpanPeriksa(Request $request)
    {
        $this->wajib($request, 'periksa');
        $hari = Waktu::kini()->toDateString();
        $data = $request->validate([
            'pekerja_id' => ['required', 'integer'],
            'tanggal' => ['required', 'date_format:Y-m-d', 'after_or_equal:1990-01-01', 'before_or_equal:'.$hari],
            'jenis' => ['required', Rule::in(Pemeriksaan::JENIS)],
            'klinik' => ['nullable', 'string', 'max:150'],
            'usia' => ['nullable', 'integer', 'min:15', 'max:80'],
            'observasi' => ['required', 'array'],
            'observasi.*' => ['array'],
            /* `nilai` WAJIB punya aturan: begitu ada aturan bersarang
               (observasi.*.satuan), validated() membuang kunci larik yang
               tidak diatur — tanpa baris ini setiap nilai hilang dan
               formulir selalu ditolak "isi minimal satu observasi".
               Bentuk nilainya diperiksa per kode di bakukan(). */
            'observasi.*.nilai' => ['nullable'],
            'observasi.*.satuan' => ['nullable', 'string', 'max:20'],
        ], ['tanggal.before_or_equal' => 'Tanggal pemeriksaan tidak boleh di masa depan.'],
            ['pekerja_id' => 'pekerja', 'tanggal' => 'tanggal pemeriksaan', 'jenis' => 'jenis pemeriksaan', 'usia' => 'usia']);

        $w = Pekerja::query()->whereKey($data['pekerja_id'])->when($this->perusahaanAktif($request), fn ($q, $c) => $q->where('company_id', $c))->first();
        if (!$w) throw ValidationException::withMessages(['pekerja_id' => 'Pekerja tidak ditemukan di perusahaan ini.']);
        if (!$w->company_id) throw ValidationException::withMessages(['pekerja_id' => 'Pekerja ini belum ditempatkan di perusahaan mana pun.']);

        $baku = $this->bakukan($data['observasi']);

        $ganda = Pemeriksaan::query()->where('pekerja_id', $w->id)->where('tanggal', $data['tanggal'])->where('jenis', $data['jenis'])->exists();
        if ($ganda) {
            throw ValidationException::withMessages(['tanggal' => "Pemeriksaan {$data['jenis']} {$w->kode} pada tanggal itu sudah ada — buka profilnya untuk menambah atau mengoreksi observasi."]);
        }

        [$p, $r] = DB::transaction(function () use ($w, $data, $baku, $request) {
            $p = Pemeriksaan::create([
                'company_id' => $w->company_id, 'user_id' => $request->user()->id, 'pekerja_id' => $w->id,
                'tanggal' => $data['tanggal'], 'jenis' => $data['jenis'], 'klinik' => $data['klinik'] ?? null, 'sumber' => 'manual',
                'usia' => $data['usia'] ?? null,
            ]);
            foreach ($baku as $kode => $b) {
                Obs::create($b + ['company_id' => $w->company_id, 'user_id' => $request->user()->id, 'pemeriksaan_id' => $p->id, 'kode' => $kode, 'aktif' => true]);
            }

            return [$p, Penilai::hitung($p)];
        });

        if ($r['naik'] && $r['tugas']) Pemberitahuan::kirim($r['tugas']);
        Jejak::catat($w->company_id, 'periksa', 'pemeriksaan', $p->id, 'Pemeriksaan '.$p->jenis.' '.$w->kode.' · '.$p->tanggal->toDateString().' · '.count($baku).' observasi');

        return redirect()->route('mohis.profil', ['id' => $w->id, 'periksa' => $p->id] + $request->only('perusahaan'))
            ->with('ok', $this->pesanHitung('Pemeriksaan '.$w->kode.' tersimpan ('.count($baku).' observasi).', $r));
    }

    /**
     * Baku-kan isian observasi formulir. Satuan tanpa aturan konversi dan
     * nilai di luar rentang ditolak per kolom, tidak pernah dianggap
     * satuan baku (ST-06).
     *
     * @param array<string, array{nilai?: mixed, satuan?: ?string}> $isian
     * @return array<string, array<string, mixed>>
     */
    private function bakukan(array $isian): array
    {
        $baku = [];
        $galat = [];
        foreach ($isian as $kode => $o) {
            $kode = (string) $kode;
            $nilai = is_array($o) ? ($o['nilai'] ?? null) : null;
            if ($nilai === null || (is_string($nilai) && trim($nilai) === '')) continue;
            if (!is_scalar($nilai)) {
                $galat["observasi.{$kode}.nilai"] = 'Nilai tidak sah.';
                continue;
            }
            if (!Observasi::definisi($kode)) {
                $galat["observasi.{$kode}.nilai"] = "Kode observasi {$kode} tidak dikenal.";
                continue;
            }
            $satuan = is_string($o['satuan'] ?? null) && trim($o['satuan']) !== '' ? trim($o['satuan']) : null;
            $b = Observasi::baku($kode, $nilai, $satuan);
            if (!$b['ok']) {
                $galat["observasi.{$kode}.nilai"] = $b['galat'];
                continue;
            }
            $def = Observasi::definisi($kode);
            $baku[$kode] = [
                'nilai' => $b['nilai'], 'teks' => $b['teks'], 'satuan' => $b['satuan'],
                'nilai_mentah' => mb_substr(trim((string) $nilai), 0, 60),
                'satuan_mentah' => isset($def['opsi']) ? null : ($satuan !== null ? Observasi::cocokSatuan($kode, $satuan) ?? $satuan : $def['s']),
            ];
        }

        if ($galat !== []) throw ValidationException::withMessages($galat);
        if ($baku === []) throw ValidationException::withMessages(['observasi' => 'Isi minimal satu observasi.']);

        // Diastolik tidak mungkin lebih tinggi daripada sistolik pada pengukuran yang sama.
        if (isset($baku['TD_SIS'], $baku['TD_DIA']) && $baku['TD_DIA']['nilai'] >= $baku['TD_SIS']['nilai']) {
            throw ValidationException::withMessages(['observasi.TD_DIA.nilai' => 'Diastolik harus lebih rendah daripada sistolik.']);
        }

        return $baku;
    }

    /** Ringkas hasil hitung untuk pesan kilat — kategori dan prioritas, tanpa nilai lab. */
    private function pesanHitung(string $awal, array $r): string
    {
        $bagian = [$awal, count($r['hasil']).' skor dihitung.'];
        if ($r['prioritas'] && Prioritas::perluTugas($r['prioritas'])) {
            $bagian[] = 'Prioritas: '.Prioritas::LABEL[$r['prioritas']].'.';
        }
        if ($r['tugas']) {
            $bagian[] = 'Tugas tindak lanjut tenggat '.$r['tugas']->tenggat->copy()->setTimezone(Waktu::zona())->format('d/m/Y H:i T').'.';
        }

        return implode(' ', $bagian);
    }

    /* ═══════════ koreksi & hitung ulang ═══════════ */

    /**
     * Koreksi observasi: baris lama dinonaktifkan dan tetap tersimpan,
     * baris baru menunjuk ke baris lama beserta alasannya, lalu skor
     * dihitung ulang (ST-05).
     */
    public function koreksi(Request $request, int $id)
    {
        $this->wajib($request, 'periksa');
        $o = Obs::query()->whereKey($id)->firstOrFail();
        $data = $request->validate([
            'nilai' => ['required', 'max:40'],
            'satuan' => ['nullable', 'string', 'max:20'],
            'alasan' => ['required', 'string', 'min:5', 'max:300'],
        ], [], ['nilai' => 'nilai koreksi', 'alasan' => 'alasan koreksi']);

        if (!$o->aktif) throw ValidationException::withMessages(['nilai' => 'Observasi ini sudah dikoreksi — koreksi baris terbarunya.']);
        if (!is_scalar($data['nilai'])) throw ValidationException::withMessages(['nilai' => 'Nilai tidak sah.']);

        $b = Observasi::baku($o->kode, $data['nilai'], $data['satuan'] ?? null);
        if (!$b['ok']) throw ValidationException::withMessages(['nilai' => $b['galat']]);
        if ($b['teks'] === $o->teks && ($b['nilai'] === null ? $o->nilai === null : ($o->nilai !== null && abs($b['nilai'] - $o->nilai) < 0.00005))) {
            throw ValidationException::withMessages(['nilai' => 'Nilai koreksi sama dengan nilai sekarang.']);
        }
        $this->pastikanSilang($o->pemeriksaan_id, $o->kode, $b);

        $p = Pemeriksaan::withoutGlobalScopes()->findOrFail($o->pemeriksaan_id);
        $def = Observasi::definisi($o->kode);
        $satuan = isset($data['satuan']) && trim($data['satuan']) !== '' ? trim($data['satuan']) : null;

        $r = DB::transaction(function () use ($o, $b, $p, $def, $satuan, $data, $request) {
            $o->forceFill(['aktif' => false])->save();
            Obs::create([
                'company_id' => $o->company_id, 'user_id' => $request->user()->id, 'pemeriksaan_id' => $o->pemeriksaan_id, 'kode' => $o->kode,
                'nilai' => $b['nilai'], 'teks' => $b['teks'], 'satuan' => $b['satuan'],
                'nilai_mentah' => mb_substr(trim((string) $data['nilai']), 0, 60),
                'satuan_mentah' => isset($def['opsi']) ? null : ($satuan !== null ? Observasi::cocokSatuan($o->kode, $satuan) ?? $satuan : $def['s']),
                'aktif' => true, 'koreksi_dari' => $o->id, 'alasan_koreksi' => mb_substr(trim($data['alasan']), 0, 300),
            ]);

            return Penilai::hitung($p);
        });

        if ($r['naik'] && $r['tugas']) Pemberitahuan::kirim($r['tugas']);
        Jejak::catat($p->company_id, 'koreksi', 'observasi', $o->id, 'Koreksi '.($def['l'] ?? $o->kode).' pada pemeriksaan #'.$p->id, 'koreksi');

        return back()->with('ok', $this->pesanHitung(($def['l'] ?? $o->kode).' dikoreksi; nilai lama tetap tersimpan di riwayat.', $r));
    }

    /** Observasi yang belum ada pada pemeriksaan — HDL yang menyusul, misalnya. */
    public function tambahObservasi(Request $request, int $id)
    {
        $this->wajib($request, 'periksa');
        $p = Pemeriksaan::query()->whereKey($id)->firstOrFail();
        $data = $request->validate([
            'kode' => ['required', 'string', Rule::in(array_keys(Observasi::semua()))],
            'nilai' => ['required', 'max:40'],
            'satuan' => ['nullable', 'string', 'max:20'],
            'alasan' => ['required', 'string', 'min:5', 'max:300'],
        ], [], ['kode' => 'observasi', 'nilai' => 'nilai', 'alasan' => 'keterangan']);

        if (Obs::query()->where('pemeriksaan_id', $p->id)->where('kode', $data['kode'])->where('aktif', true)->exists()) {
            throw ValidationException::withMessages(['kode' => 'Observasi ini sudah ada pada pemeriksaan — gunakan Koreksi.']);
        }
        if (!is_scalar($data['nilai'])) throw ValidationException::withMessages(['nilai' => 'Nilai tidak sah.']);
        $b = Observasi::baku($data['kode'], $data['nilai'], $data['satuan'] ?? null);
        if (!$b['ok']) throw ValidationException::withMessages(['nilai' => $b['galat']]);
        $this->pastikanSilang($p->id, $data['kode'], $b);

        $def = Observasi::definisi($data['kode']);
        $satuan = isset($data['satuan']) && trim($data['satuan']) !== '' ? trim($data['satuan']) : null;
        $r = DB::transaction(function () use ($p, $b, $def, $satuan, $data, $request) {
            Obs::create([
                'company_id' => $p->company_id, 'user_id' => $request->user()->id, 'pemeriksaan_id' => $p->id, 'kode' => $data['kode'],
                'nilai' => $b['nilai'], 'teks' => $b['teks'], 'satuan' => $b['satuan'],
                'nilai_mentah' => mb_substr(trim((string) $data['nilai']), 0, 60),
                'satuan_mentah' => isset($def['opsi']) ? null : ($satuan !== null ? Observasi::cocokSatuan($data['kode'], $satuan) ?? $satuan : $def['s']),
                'aktif' => true, 'alasan_koreksi' => mb_substr('Ditambahkan: '.trim($data['alasan']), 0, 300),
            ]);

            return Penilai::hitung($p);
        });

        if ($r['naik'] && $r['tugas']) Pemberitahuan::kirim($r['tugas']);
        Jejak::catat($p->company_id, 'koreksi', 'pemeriksaan', $p->id, ($def['l'] ?? $data['kode']).' ditambahkan ke pemeriksaan #'.$p->id, 'koreksi');

        return back()->with('ok', $this->pesanHitung(($def['l'] ?? $data['kode']).' ditambahkan.', $r));
    }

    /** Sistolik/diastolik yang dikoreksi sendiri-sendiri tetap harus masuk akal berpasangan. */
    private function pastikanSilang(int $pemeriksaanId, string $kode, array $b): void
    {
        if (!in_array($kode, ['TD_SIS', 'TD_DIA'], true)) return;
        $lawan = Obs::withoutGlobalScopes()->where('pemeriksaan_id', $pemeriksaanId)->where('aktif', true)
            ->where('kode', $kode === 'TD_SIS' ? 'TD_DIA' : 'TD_SIS')->value('nilai');
        if ($lawan === null) return;
        $sis = $kode === 'TD_SIS' ? $b['nilai'] : (float) $lawan;
        $dia = $kode === 'TD_DIA' ? $b['nilai'] : (float) $lawan;
        if ($dia >= $sis) throw ValidationException::withMessages(['nilai' => 'Diastolik harus lebih rendah daripada sistolik.']);
    }

    public function hitungUlang(Request $request, int $id)
    {
        $this->wajib($request, 'periksa');
        $p = Pemeriksaan::query()->whereKey($id)->firstOrFail();
        $r = Penilai::hitung($p);

        if ($r['naik'] && $r['tugas']) Pemberitahuan::kirim($r['tugas']);
        Jejak::catat($p->company_id, 'hitung', 'pemeriksaan', $p->id, 'Hitung ulang skor pemeriksaan #'.$p->id);

        return back()->with('ok', $this->pesanHitung('Skor dihitung ulang dengan versi berjalan.', $r));
    }
}
