<?php

namespace App\Http\Controllers\Statistik;

use App\Models\Statistik\{AbsenSakit, Jejak, Kaptk, Kompetensi, Mcu, Pak, Spell};
use App\Support\Statistik\{Katalog, Lingkup, Mesin, MesinSpell, Regulasi};
use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\{Rule, ValidationException};
use Inertia\Inertia;

/**
 * Kesehatan kerja pertambangan: absensi sakit beserta spell, PAK, KAPTK,
 * dan enam indikator Kepdirjen 185/2019 — Rasio Kelayakan Kerja, CMR,
 * MFR, SSR, ASR, FR PAK.
 *
 * Diagnosis dan uraian medis terenkripsi dan hanya dikirim ke halaman
 * bagi pemegang hak `medis` (dokter perusahaan, KTT). Yang lain membaca
 * golongan ICD-10 saja.
 */
class KesehatanController extends BasisStatistik
{
    public const ICD10 = [
        'A00-B99' => 'Infeksi & parasit', 'C00-D48' => 'Neoplasma', 'D50-D89' => 'Darah & imun', 'E00-E90' => 'Endokrin & metabolik',
        'F00-F99' => 'Mental & perilaku', 'G00-G99' => 'Sistem saraf', 'H00-H59' => 'Mata', 'H60-H95' => 'Telinga',
        'I00-I99' => 'Sirkulasi', 'J00-J99' => 'Pernapasan', 'K00-K93' => 'Pencernaan', 'L00-L99' => 'Kulit',
        'M00-M99' => 'Muskuloskeletal', 'N00-N99' => 'Genitourinaria', 'R00-R99' => 'Gejala & tanda', 'S00-T98' => 'Cedera & keracunan',
        'Z00-Z99' => 'Faktor kesehatan lain',
    ];

    public function index(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        $m = Mesin::untuk($c);
        $l = $m->l;
        $bulan = $this->bulanDiminta($request);
        $tahun = substr($bulan, 0, 4);
        [$a, $z] = Regulasi::bulan($bulan);
        $medis = $this->boleh('medis');
        $seri = $m->rentang($tahun.'-01', $bulan);

        $absen = $l->model(AbsenSakit::class)->with('spell')
            ->whereDate('mulai', '<=', $z->toDateString())->whereDate('selesai', '>=', $a->toDateString())
            ->orderByDesc('mulai')->limit(1000)->get();

        return Inertia::render('Statistik/Kesehatan', $this->bersama($request, $c) + [
            'judul' => 'Kesehatan Kerja', 'subjudul' => 'Absensi sakit, spell, PAK, KAPTK, dan enam indikator kesehatan Kepdirjen 185/2019.',
            'bulan' => $bulan, 'tab' => in_array($request->query('tab'), ['absen', 'pak', 'kaptk'], true) ? $request->query('tab') : 'absen',
            'indikator' => ['kini' => $seri[$bulan]['kesehatan'], 'ytd' => Mesin::akumulasi($seri)['kesehatan'], 'jam' => $seri[$bulan]['jam']],
            'seri' => collect($seri)->map(fn ($b, $ym) => ['bulan' => $ym] + $b['kesehatan'])->values()->all(),
            'absen' => $absen->map(fn (AbsenSakit $x) => [
                'id' => $x->id, 'pekerja' => $x->pekerja, 'nrp' => $x->nrp, 'perusahaan' => $l->namaEfektif($x->perusahaan, $x->company_id),
                'tertulis' => $x->perusahaan, 'mulai' => $x->mulai?->toDateString(), 'selesai' => $x->selesai?->toDateString(), 'hari' => $x->hari,
                'asal' => $x->asal, 'golongan_icd' => $x->golongan_icd, 'diagnosis' => $medis ? $x->diagnosis : null,
                'no_surat' => $x->no_surat, 'dokter' => $x->dokter, 'spell_id' => $x->spell_id,
                'spell' => $x->spell ? ['id' => $x->spell->id, 'absen' => $x->spell->jumlah_absen, 'hari' => $x->spell->hari_hilang,
                    'mulai' => $x->spell->mulai?->toDateString(), 'selesai' => $x->spell->selesai?->toDateString(), 'digabung' => $x->spell->digabung_pada !== null,
                    'alasan' => $medis ? $x->spell->alasan_gabung : null] : null,
                'riwayat' => $x->asal === AbsenSakit::PENYAKIT ? MesinSpell::riwayat($x)->map(fn (Spell $s) => [
                    'id' => $s->id, 'mulai' => $s->mulai?->toDateString(), 'selesai' => $s->selesai?->toDateString(), 'hari' => $s->hari_hilang,
                    'golongan_icd' => $s->golongan_icd])->values()->all() : [],
                'milik' => $l->memuat($x->company_id) && ($x->company_id === $request->user()->company_id || $request->user()->isAdmin()),
            ])->values()->all(),
            'pak' => $l->model(Pak::class)->whereYear('tanggal', (int) $tahun)->orderByDesc('tanggal')->limit(500)->get()
                ->map(fn (Pak $p) => ['id' => $p->id, 'pekerja' => $p->pekerja, 'nrp' => $p->nrp, 'perusahaan' => $l->namaEfektif($p->perusahaan, $p->company_id),
                    'tertulis' => $p->perusahaan, 'tanggal' => $p->tanggal?->toDateString(), 'golongan_icd' => $p->golongan_icd, 'diagnosis' => $medis ? $p->diagnosis : null,
                    'paparan' => $p->paparan, 'dokter' => $p->dokter, 'status' => $p->status, 'dilaporkan_pada' => Waktu::lokal($p->dilaporkan_pada)?->format('Y-m-d H:i')])->all(),
            'kaptk' => $l->model(Kaptk::class)->whereYear('waktu', (int) $tahun)->orderByDesc('waktu')->limit(500)->get()
                ->map(fn (Kaptk $k) => ['id' => $k->id, 'waktu' => $k->waktu ? Waktu::lokal($k->waktu)?->format('Y-m-d H:i') : null, 'pekerja' => $k->pekerja,
                    'nrp' => $k->nrp, 'perusahaan' => $l->namaEfektif($k->perusahaan, $k->company_id), 'tertulis' => $k->perusahaan, 'area' => $k->area,
                    'uraian' => $medis ? $k->uraian : null, 'tindakan' => $k->tindakan,
                    'dilaporkan_pada' => $k->dilaporkan_pada ? Waktu::lokal($k->dilaporkan_pada)?->format('Y-m-d H:i') : null,
                    'jam' => $k->waktu ? round(((($k->dilaporkan_pada ?? now())->getTimestamp()) - $k->waktu->getTimestamp()) / 3600, 1) : null])->all(),
            'pekerja' => $l->model(Mcu::class)->orderBy('pekerja')->get(['pekerja', 'nrp', 'perusahaan', 'company_id'])
                ->unique(fn ($r) => mb_strtoupper((string) $r->nrp))->map(fn ($r) => ['nama' => $r->pekerja, 'nrp' => $r->nrp,
                    'perusahaan' => $r->perusahaan])->values()->all(),
            'perusahaanSaran' => StatistikController::namaPerusahaan_($c)->all(),
            'icd' => self::ICD10, 'medis' => $medis,
            'izin' => $this->hak(),
        ]);
    }

    /* ═══════════ absensi sakit & spell ═══════════ */

    private function aturanAbsen(): array
    {
        return [
            'pekerja' => ['required', 'string', 'max:150'], 'nrp' => ['required', 'string', 'max:40'],
            'perusahaan' => ['nullable', 'string', 'max:150'],
            'mulai' => ['required', 'date'], 'selesai' => ['required', 'date', 'after_or_equal:mulai'],
            'asal' => ['required', Rule::in([AbsenSakit::PENYAKIT, AbsenSakit::KECELAKAAN])],
            'golongan_icd' => ['nullable', Rule::in(array_keys(self::ICD10))],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'no_surat' => ['nullable', 'string', 'max:100'], 'dokter' => ['nullable', 'string', 'max:150'],
        ];
    }

    private function isiAbsen(array $data): array
    {
        $isi = [
            'pekerja' => trim($data['pekerja']), 'nrp' => mb_strtoupper(trim($data['nrp'])), 'perusahaan' => trim((string) ($data['perusahaan'] ?? '')) ?: null,
            'mulai' => $data['mulai'], 'selesai' => $data['selesai'], 'hari' => MesinSpell::hari($data['mulai'], $data['selesai']),
            'asal' => $data['asal'], 'golongan_icd' => $data['golongan_icd'] ?? null,
            'no_surat' => $data['no_surat'] ?? null, 'dokter' => $data['dokter'] ?? null,
        ];
        // Diagnosis hanya ditulis oleh pemegang hak medis; yang lain tidak dapat menimpanya.
        if ($this->boleh('medis')) $isi['diagnosis'] = $data['diagnosis'] ?? null;

        return $isi;
    }

    public function simpanAbsen(Request $request)
    {
        Gate::authorize('statistik.tambah');
        $c = $this->perusahaanSimpan($request);
        $data = $request->validate($this->aturanAbsen());
        $this->pastikanTerbuka($c, $data['mulai'], 'mulai');

        $a = DB::transaction(function () use ($data, $c, $request) {
            $a = AbsenSakit::create($this->isiAbsen($data) + ['company_id' => $c, 'user_id' => $request->user()->id]);
            MesinSpell::pasang($a->refresh());

            return $a->refresh();
        });
        $this->catat($c, 'Tambah', 'Absensi Sakit', $a->nrp.' · '.$a->mulai->toDateString().' s.d. '.$a->selesai->toDateString());

        $riwayat = $a->asal === AbsenSakit::PENYAKIT ? MesinSpell::riwayat($a) : collect();

        return back()->with('ok', 'Absensi sakit '.$a->pekerja.' tersimpan ('.$a->hari.' hari).'
            .($riwayat->isNotEmpty() ? ' Ada '.$riwayat->count().' spell lain dalam 30 hari terakhir — dokter dapat menautkannya bila episode penyakitnya sama.' : ''));
    }

    public function ubahAbsen(Request $request, int $id)
    {
        Gate::authorize('statistik.ubah');
        $a = AbsenSakit::query()->whereKey($id)->firstOrFail();
        $data = $request->validate($this->aturanAbsen());
        $this->pastikanTerbuka($a->company_id, $a->mulai->toDateString(), 'mulai');
        $this->pastikanTerbuka($a->company_id, $data['mulai'], 'mulai');

        DB::transaction(function () use ($a, $data) {
            $a->fill($this->isiAbsen($data))->save();
            MesinSpell::pasang($a->refresh());
        });
        $this->catat($a->company_id, 'Ubah', 'Absensi Sakit', $a->nrp.' · '.$a->mulai->toDateString());

        return back()->with('ok', 'Absensi sakit '.$a->pekerja.' diperbarui.');
    }

    public function hapusAbsen(Request $request, int $id)
    {
        Gate::authorize('statistik.hapus');
        $a = AbsenSakit::query()->whereKey($id)->firstOrFail();
        $this->pastikanTerbuka($a->company_id, $a->mulai->toDateString(), 'mulai');

        DB::transaction(function () use ($a) {
            $spell = $a->spell_id;
            $a->delete();
            MesinSpell::segarkan($spell);
        });
        $this->catat($a->company_id, 'Hapus', 'Absensi Sakit', $a->nrp.' · '.$a->mulai->toDateString());

        return back()->with('ok', 'Absensi sakit dihapus.');
    }

    /** Dokter menautkan absensi ke spell sebelumnya (episode penyakit yang sama). */
    public function gabung(Request $request, int $id)
    {
        Gate::authorize('statistik.medis');
        $a = AbsenSakit::query()->whereKey($id)->firstOrFail();
        $data = $request->validate(['spell_id' => ['required', 'integer'], 'alasan' => ['required', 'string', 'min:10', 'max:1000']],
            [], ['alasan' => 'alasan medis']);
        if ($a->asal !== AbsenSakit::PENYAKIT) throw ValidationException::withMessages(['spell_id' => 'Absensi asal kecelakaan tidak memiliki spell.']);

        $induk = MesinSpell::riwayat($a)->firstWhere('id', (int) $data['spell_id'])
            ?? throw ValidationException::withMessages(['spell_id' => 'Hanya spell pekerja yang sama dalam 30 hari terakhir yang dapat ditautkan.']);
        $this->pastikanTerbuka($a->company_id, $a->mulai->toDateString(), 'spell_id');

        DB::transaction(fn () => MesinSpell::gabung($a, $induk, $data['alasan'], $request->user()));
        $this->catat($a->company_id, 'Gabung', 'Spell Sakit', $a->nrp.' · absensi '.$a->mulai->toDateString().' → spell #'.$induk->id);

        return back()->with('ok', 'Absensi ditautkan ke spell sebelumnya — terhitung satu spell.');
    }

    public function pisah(Request $request, int $id)
    {
        Gate::authorize('statistik.medis');
        $a = AbsenSakit::query()->whereKey($id)->firstOrFail();
        $data = $request->validate(['alasan' => ['required', 'string', 'min:10', 'max:1000']], [], ['alasan' => 'alasan medis']);
        $jumlah = $a->spell_id ? AbsenSakit::withoutGlobalScopes()->where('spell_id', $a->spell_id)->count() : 0;
        if ($jumlah < 2) return back()->with('galat', 'Absensi ini sudah berdiri sebagai spell sendiri.');
        $this->pastikanTerbuka($a->company_id, $a->mulai->toDateString(), 'alasan');

        DB::transaction(fn () => MesinSpell::pisah($a, $data['alasan']));
        $this->catat($a->company_id, 'Pisah', 'Spell Sakit', $a->nrp.' · '.$a->mulai->toDateString());

        return back()->with('ok', 'Absensi dilepas menjadi spell sendiri.');
    }

    /* ═══════════ PAK ═══════════ */

    private function aturanPak(): array
    {
        return [
            'pekerja' => ['required', 'string', 'max:150'], 'nrp' => ['nullable', 'string', 'max:40'], 'perusahaan' => ['nullable', 'string', 'max:150'],
            'tanggal' => ['required', 'date', 'before_or_equal:'.Waktu::kini()->toDateString()],
            'golongan_icd' => ['nullable', Rule::in(array_keys(self::ICD10))], 'diagnosis' => ['nullable', 'string', 'max:2000'],
            'paparan' => ['nullable', 'string', 'max:200'], 'dokter' => ['nullable', 'string', 'max:150'],
            'status' => ['required', Rule::in(Pak::STATUS)], 'dilaporkan' => ['boolean'],
        ];
    }

    public function simpanPak(Request $request)
    {
        Gate::authorize('statistik.medis');
        $c = $this->perusahaanSimpan($request);
        $data = $request->validate($this->aturanPak());
        $this->pastikanTerbuka($c, $data['tanggal']);
        $p = Pak::create(self::isiPak($data) + ['company_id' => $c, 'user_id' => $request->user()->id]);
        Jejak::catat($c, 'pak', $p->id, 'tambah', null, ['status' => $p->status]);
        $this->catat($c, 'Tambah', 'PAK', $p->pekerja);

        return back()->with('ok', 'Kasus PAK '.$p->pekerja.' tercatat.');
    }

    public function ubahPak(Request $request, int $id)
    {
        Gate::authorize('statistik.medis');
        $p = Pak::query()->whereKey($id)->firstOrFail();
        $data = $request->validate($this->aturanPak());
        $this->pastikanTerbuka($p->company_id, $p->tanggal->toDateString());
        $sebelum = $p->only(['status', 'tanggal']);
        $p->fill(self::isiPak($data, $p))->save();
        Jejak::catat($p->company_id, 'pak', $p->id, 'ubah', $sebelum, $p->only(['status', 'tanggal']));
        $this->catat($p->company_id, 'Ubah', 'PAK', $p->pekerja);

        return back()->with('ok', 'Kasus PAK '.$p->pekerja.' diperbarui.');
    }

    private static function isiPak(array $d, ?Pak $lama = null): array
    {
        return [
            'pekerja' => trim($d['pekerja']), 'nrp' => isset($d['nrp']) ? mb_strtoupper(trim($d['nrp'])) : null,
            'perusahaan' => trim((string) ($d['perusahaan'] ?? '')) ?: null, 'tanggal' => $d['tanggal'],
            'golongan_icd' => $d['golongan_icd'] ?? null, 'diagnosis' => $d['diagnosis'] ?? null, 'paparan' => $d['paparan'] ?? null,
            'dokter' => $d['dokter'] ?? null, 'status' => $d['status'],
            'dilaporkan_pada' => ($d['dilaporkan'] ?? false) ? ($lama?->dilaporkan_pada ?? now()) : null,
        ];
    }

    public function hapusPak(Request $request, int $id)
    {
        Gate::authorize('statistik.medis');
        Gate::authorize('statistik.hapus');
        $p = Pak::query()->whereKey($id)->firstOrFail();
        $this->pastikanTerbuka($p->company_id, $p->tanggal->toDateString());
        $p->delete();
        $this->catat($p->company_id, 'Hapus', 'PAK', $p->pekerja);

        return back()->with('ok', 'Kasus PAK dihapus.');
    }

    /* ═══════════ KAPTK ═══════════ */

    private function aturanKaptk(): array
    {
        return [
            'waktu' => ['required', 'date'], 'pekerja' => ['required', 'string', 'max:150'], 'nrp' => ['nullable', 'string', 'max:40'],
            'perusahaan' => ['nullable', 'string', 'max:150'], 'area' => ['nullable', 'string', 'max:120'],
            'uraian' => ['nullable', 'string', 'max:3000'], 'tindakan' => ['nullable', 'string', 'max:500'], 'dilaporkan' => ['boolean'],
        ];
    }

    private function isiKaptk(array $d, ?Kaptk $lama = null): array
    {
        $isi = [
            'waktu' => Waktu::simpan(Carbon::parse($d['waktu'], Waktu::zona())), 'pekerja' => trim($d['pekerja']), 'nrp' => isset($d['nrp']) ? mb_strtoupper(trim($d['nrp'])) : null,
            'perusahaan' => trim((string) ($d['perusahaan'] ?? '')) ?: null, 'area' => $d['area'] ?? null, 'tindakan' => $d['tindakan'] ?? null,
            'dilaporkan_pada' => ($d['dilaporkan'] ?? false) ? ($lama?->dilaporkan_pada ?? now()) : null,
        ];
        // Paramedis lapangan boleh menulis uraian awal; menimpa uraian yang sudah ada hanya hak medis.
        if (!$lama || $this->boleh('medis')) $isi['uraian'] = $d['uraian'] ?? null;

        return $isi;
    }

    public function simpanKaptk(Request $request)
    {
        Gate::authorize('statistik.tambah');
        $c = $this->perusahaanSimpan($request);
        $data = $request->validate($this->aturanKaptk());
        $k = Kaptk::create($this->isiKaptk($data) + ['company_id' => $c, 'user_id' => $request->user()->id]);
        Jejak::catat($c, 'kaptk', $k->id, 'tambah', null, ['waktu' => $k->waktu?->toIso8601String()]);
        $this->catat($c, 'Tambah', 'KAPTK', $k->pekerja);

        return back()->with('ok', 'KAPTK '.$k->pekerja.' tercatat — alert dikirim ke dokter, HSE, dan KTT oleh pemantau SLA.');
    }

    public function ubahKaptk(Request $request, int $id)
    {
        Gate::authorize('statistik.ubah');
        $k = Kaptk::query()->whereKey($id)->firstOrFail();
        $data = $request->validate($this->aturanKaptk());
        $sebelum = ['dilaporkan_pada' => $k->dilaporkan_pada?->toIso8601String()];
        $k->fill($this->isiKaptk($data, $k))->save();
        Jejak::catat($k->company_id, 'kaptk', $k->id, 'ubah', $sebelum, ['dilaporkan_pada' => $k->dilaporkan_pada?->toIso8601String()]);
        $this->catat($k->company_id, 'Ubah', 'KAPTK', $k->pekerja);

        return back()->with('ok', 'KAPTK '.$k->pekerja.' diperbarui.');
    }

    public function hapusKaptk(Request $request, int $id)
    {
        Gate::authorize('statistik.hapus');
        $k = Kaptk::query()->whereKey($id)->firstOrFail();
        $k->delete();
        $this->catat($k->company_id, 'Hapus', 'KAPTK', $k->pekerja);

        return back()->with('ok', 'KAPTK dihapus.');
    }

    /* ═══════════ impor dari Miners ═══════════ */

    /**
     * Salin rekam MCU dan kompetensi dari modul Miners perusahaan sendiri.
     * Aman diulang: setiap baris Miners dikenali dari asal_ref-nya, jadi
     * impor kedua memperbarui, tidak menggandakan.
     */
    public function imporMiners(Request $request)
    {
        Gate::authorize('statistik.tambah');
        $c = $this->perusahaanSimpan($request);
        $hasil = ['Fit' => 'Fit', 'Fit With Note' => 'Fit dengan Catatan', 'Temporary Unfit' => 'Unfit Sementara', 'Unfit' => 'Unfit', 'Rujukan' => 'Unfit Sementara'];
        $mcu = 0; $komp = 0;

        DB::transaction(function () use ($c, $hasil, $request, &$mcu, &$komp) {
            $rows = DB::table('mnr_mcu_orang as o')->join('mnr_mcu as m', 'm.id', '=', 'o.mcu_id')
                ->leftJoin('mnr_pekerja as p', 'p.id', '=', 'o.pekerja_id')
                ->leftJoin('mnr_subkontraktor as s', 's.id', '=', 'p.subkontraktor_id')
                ->leftJoin('mnr_hasil_mcu as h', 'h.id', '=', 'o.hasil_id')
                ->where('m.company_id', $c)->whereNotNull('o.tanggal_periksa')
                ->get(['o.id', 'o.nama', 'o.nik', 'o.jabatan', 'o.tanggal_periksa', 'o.berlaku_sampai', 'p.no_induk', 'p.nik as p_nik', 's.nama as sub', 'h.nama as hasil']);
            foreach ($rows as $r) {
                $h = $hasil[$r->hasil] ?? null;
                $nrp = mb_strtoupper(trim((string) ($r->no_induk ?: ($r->nik ?: $r->p_nik))));
                if (!$h || $nrp === '') continue;
                Mcu::withoutGlobalScopes()->updateOrCreate(['company_id' => $c, 'asal_ref' => 'mnr_mcu_orang:'.$r->id], [
                    'user_id' => $request->user()->id, 'pekerja' => $r->nama, 'nrp' => $nrp, 'perusahaan' => $r->sub, 'jabatan' => $r->jabatan,
                    'jenis' => 'Berkala', 'tanggal' => substr((string) $r->tanggal_periksa, 0, 10), 'hasil' => $h,
                    'berlaku_sampai' => $r->berlaku_sampai ? substr((string) $r->berlaku_sampai, 0, 10)
                        : CarbonImmutable::parse($r->tanggal_periksa)->addYear()->subDay()->toDateString(),
                ]);
                $mcu++;
            }

            $rows = DB::table('mnr_kompetensi as k')->join('mnr_pekerja as p', 'p.id', '=', 'k.pekerja_id')
                ->leftJoin('mnr_subkontraktor as s', 's.id', '=', 'p.subkontraktor_id')
                ->where('k.company_id', $c)->whereNotNull('k.berlaku_sampai')
                ->get(['k.id', 'k.nama as sertifikat', 'k.lembaga', 'k.nomor', 'k.tanggal_terbit', 'k.berlaku_sampai', 'p.nama', 'p.no_induk', 'p.nik', 's.nama as sub']);
            foreach ($rows as $r) {
                $nrp = mb_strtoupper(trim((string) ($r->no_induk ?: $r->nik)));
                if ($nrp === '') continue;
                $teks = mb_strtoupper((string) $r->sertifikat);
                $jenis = collect(Katalog::JENIS_KOMPETENSI)->first(fn ($j) => $j !== 'Lainnya' && str_contains($teks, mb_strtoupper(explode('/', $j)[0]))) ?? 'Lainnya';
                Kompetensi::withoutGlobalScopes()->updateOrCreate(['company_id' => $c, 'asal_ref' => 'mnr_kompetensi:'.$r->id], [
                    'user_id' => $request->user()->id, 'pekerja' => $r->nama, 'nrp' => $nrp, 'perusahaan' => $r->sub, 'jenis' => $jenis,
                    'nomor' => $r->nomor, 'terbit' => $r->tanggal_terbit ? substr((string) $r->tanggal_terbit, 0, 10) : null,
                    'berlaku_sampai' => substr((string) $r->berlaku_sampai, 0, 10), 'penerbit' => $r->lembaga,
                    'keterangan' => mb_substr((string) $r->sertifikat, 0, 300),
                ]);
                $komp++;
            }
        });
        $this->catat($c, 'Impor', 'MCU & Kompetensi', "dari Miners: {$mcu} MCU, {$komp} kompetensi");

        return back()->with($mcu + $komp ? 'ok' : 'galat', $mcu + $komp
            ? "Disalin dari Miners: {$mcu} rekam MCU dan {$komp} kompetensi."
            : 'Belum ada rekam MCU atau kompetensi di modul Miners perusahaan ini.');
    }
}
