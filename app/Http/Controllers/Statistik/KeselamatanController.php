<?php

namespace App\Http\Controllers\Statistik;

use App\Models\Statistik\{Jejak, Kejadian, Korban};
use App\Support\Statistik\{Lingkup, Mesin, Regulasi};
use App\Models\Investigasi\Insiden as InvInsiden;
use App\Support\Investigasi\Triase;
use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\{Rule, ValidationException};
use Inertia\Inertia;

/**
 * Kecelakaan, buku besar hari hilang, dan analisis akar masalah.
 *
 * Insidennya tetap di modul Investigasi; halaman ini menambah yang
 * dibutuhkan statistik: verifikasi kategori piramida, biaya (Form IX-i),
 * HIPO, area, serta tanggal hilang/kembali dan pembebanan cacat per
 * korban. FR dan SR bulanan dihitung ulang dari buku besar itu, termasuk
 * carry-over hari hilang lintas bulan.
 */
class KeselamatanController extends BasisStatistik
{
    public function index(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        $m = Mesin::untuk($c);
        $bulan = $this->bulanDiminta($request);
        $tahun = substr($bulan, 0, 4);
        [$awal] = Regulasi::bulan($tahun.'-01');
        [, $akhir] = Regulasi::bulan($bulan);
        $seri = $m->rentang($tahun.'-01', $bulan);

        $insiden = $m->insiden($awal->toDateString(), $akhir->toDateString());
        $korban = $m->korban($akhir->toDateString());
        // Buku besar: korban dengan hari hilang di tahun ini (termasuk carry-over dari tahun lalu).
        $bulanTahun = array_keys($seri);
        $buku = $korban->filter(fn ($k) => $k->bulan >= $tahun.'-01' || array_intersect(array_keys($k->per_bulan), $bulanTahun))
            ->sortByDesc('tanggal')->values();

        return Inertia::render('Statistik/Kecelakaan', $this->bersama($request, $c) + [
            'judul' => 'Kecelakaan & Hari Hilang', 'subjudul' => 'Lima kriteria, keparahan per korban, hari hilang lintas bulan, dan FR/SR.',
            'bulan' => $bulan, 'bulanTahun' => $bulanTahun,
            'ringkas' => ['kini' => $seri[$bulan], 'ytd' => Mesin::akumulasi($seri)],
            'seri' => collect($seri)->map(fn ($b, $ym) => ['bulan' => $ym, 'jam' => $b['jam'], 'kasus' => $b['kasus'], 'hari' => $b['hari_aktual'],
                'carry' => $b['carry_over'], 'beban' => $b['beban'], 'fr' => $b['fr'], 'sr' => $b['sr'], 'dikunci' => $b['dikunci'] ?? false])->values()->all(),
            'insiden' => $insiden->map(fn ($i) => [
                'id' => $i->id, 'no' => $i->no_insiden, 'judul' => $i->judul, 'tanggal' => $i->tanggal, 'perusahaan' => $i->perusahaan,
                'lokasi' => $i->lokasi ?: $i->lokasi_rinci, 'status' => $i->status, 'kt' => $i->kt, 'kategori' => $i->kategori,
                'kategori_tetap' => $i->kategori_tetap, 'jenis' => $i->jenis_nama, 'cedera' => $i->cedera_nama, 'regulasi' => $i->regulasi_nama,
                'kurang' => array_values(array_map(fn ($k) => Triase::KRITERIA[$k], array_filter(array_keys(Triase::KRITERIA), fn ($k) => !$i->{$k}))),
                'hipo' => (bool) $i->hipo, 'area' => $i->s_area, 's_perusahaan' => $i->s_perusahaan,
                'lat' => $i->lat !== null ? (float) $i->lat : null, 'lng' => $i->lng !== null ? (float) $i->lng : null,
                'biaya_langsung' => $i->biaya_langsung !== null ? (float) $i->biaya_langsung : null,
                'biaya_tidak_langsung' => $i->biaya_tidak_langsung !== null ? (float) $i->biaya_tidak_langsung : null,
                'diverifikasi' => $i->diverifikasi_pada !== null,
                'wajib_lapor' => (bool) $i->wajib_lapor_kait || $i->kt, 'dilaporkan' => $i->dilaporkan_kait_pada ? substr((string) $i->dilaporkan_kait_pada, 0, 16) : null,
                'korban' => $i->korban->map(fn ($k) => self::korbanHalaman($k))->values()->all(),
            ])->values()->all(),
            'buku' => $buku->map(fn ($k) => self::korbanHalaman($k))->all(),
            'kategori' => Mesin::KATEGORI,
            'cacat' => collect(Regulasi::CACAT)->map(fn ($v, $k) => ['kode' => $k, 'label' => $v[0], 'hari' => $v[1]])->values()->all(),
            'kondisi' => Regulasi::KONDISI_BERAT,
            'izin' => $this->hak(),
        ]);
    }

    private static function korbanHalaman(object $k): array
    {
        return [
            'orang_id' => $k->orang_id, 'insiden_id' => $k->insiden_id, 'no' => $k->no, 'tanggal' => $k->tanggal, 'nama' => $k->nama,
            'jabatan' => $k->jabatan, 'perusahaan' => $k->perusahaan, 'bagian_tubuh' => $k->bagian_tubuh, 'kt' => $k->kt,
            'keparahan' => $k->keparahan, 'label' => Regulasi::LABEL_KEPARAHAN[$k->keparahan] ?? $k->keparahan, 'hari' => $k->hari,
            'per_bulan' => $k->per_bulan, 'beban' => $k->beban, 'mulai' => $k->mulai, 'kembali' => $k->kembali, 'berjalan' => $k->berjalan,
            'meninggal' => $k->meninggal, 'cacat' => $k->cacat, 'kode_cacat' => $k->kode_cacat, 'lapisan' => $k->lapisan,
            'kondisi' => array_keys(array_filter($k->kondisi ?? [])),
        ];
    }

    /** Insiden dalam lingkup, atau 404 — juga milik IUJP anak yang dibaca IUP. */
    private function insiden(Request $request, int $id): object
    {
        $l = Lingkup::untuk($this->perusahaanAktif($request));

        return $l->tabel('inv_insiden')->where('id', $id)->whereNull('deleted_at')->first(['id', 'company_id', 'tanggal_kejadian', 'no_insiden'])
            ?? abort(404);
    }

    /** Lapisan statistik sebuah insiden: kategori terverifikasi, HIPO, biaya, perusahaan, area, koordinat. */
    public function kejadian(Request $request, int $insiden)
    {
        Gate::authorize('statistik.ubah');
        $i = $this->insiden($request, $insiden);
        $data = $request->validate([
            'kategori' => ['nullable', Rule::in(array_keys(Mesin::KATEGORI))],
            'hipo' => ['boolean'],
            'perusahaan' => ['nullable', 'string', 'max:150'],
            'area' => ['nullable', 'string', 'max:120'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'biaya_langsung' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
            'biaya_tidak_langsung' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'verifikasi' => ['boolean'],
        ]);
        $this->pastikanTerbuka($i->company_id, substr((string) $i->tanggal_kejadian, 0, 10), 'kategori');

        $k = Kejadian::withoutGlobalScopes()->firstOrNew(['insiden_id' => $i->id]);
        // Menetapkan atau MENGUBAH kategori dan menandai verifikasi adalah keputusan HSE;
        // menyimpan ulang kategori yang sudah ditetapkan tidak.
        if (($data['verifikasi'] ?? false) || ($data['kategori'] ?? null) !== ($k->kategori ?? null)) Gate::authorize('statistik.verifikasi');
        $sebelum = $k->exists ? $k->only(['kategori', 'hipo', 'biaya_langsung', 'biaya_tidak_langsung', 'perusahaan', 'area']) : null;
        $k->fill([
            'company_id' => $i->company_id, 'kategori' => $data['kategori'] ?? null, 'hipo' => (bool) ($data['hipo'] ?? false),
            'perusahaan' => trim((string) ($data['perusahaan'] ?? '')) ?: null, 'area' => trim((string) ($data['area'] ?? '')) ?: null,
            'lat' => $data['lat'] ?? null, 'lng' => $data['lng'] ?? null,
            'biaya_langsung' => $data['biaya_langsung'] ?? null, 'biaya_tidak_langsung' => $data['biaya_tidak_langsung'] ?? null,
            'catatan' => $data['catatan'] ?? null,
        ]);
        if (!$k->exists) $k->user_id = $request->user()->id;
        if ($data['verifikasi'] ?? false) $k->forceFill(['diverifikasi_pada' => now(), 'diverifikasi_oleh' => $request->user()->id]);
        $k->save();

        Jejak::catat($i->company_id, 'kejadian', $i->id, ($data['verifikasi'] ?? false) ? 'verifikasi' : 'ubah', $sebelum,
            $k->only(['kategori', 'hipo', 'biaya_langsung', 'biaya_tidak_langsung', 'perusahaan', 'area']));
        $this->catat($i->company_id, 'Ubah', 'Kecelakaan', $i->no_insiden);

        return back()->with('ok', 'Data statistik insiden '.$i->no_insiden.' disimpan.');
    }

    /**
     * Saat pemberitahuan ke KaIT (Form III-i / X-i) — menutup tenggat SLA
     * 2 × 24 jam di Command Center. Keputusan HSE atau KTT; boleh dikosongkan
     * bila salah catat, dan setiap perubahan masuk jejak.
     *
     * Kolomnya milik Investigasi (inv_insiden.dilaporkan_kait_pada) dan,
     * seperti tenggat_lapor yang ditulis Triase, menyimpan JAM DINDING
     * tambang apa adanya — bukan UTC. Tanpa layar ini kolom itu tidak
     * pernah terisi, sehingga setiap kecelakaan tambang tetap "belum
     * lapor" selamanya dan formulir MINERS menulis BELUM.
     */
    public function laporKait(Request $request, int $insiden)
    {
        abort_unless(Gate::any(['statistik.verifikasi', 'statistik.setujui']), 403);
        $i = $this->insiden($request, $insiden);
        $data = $request->validate(['dilaporkan_kait_pada' => ['nullable', 'date']]);

        $saat = filled($data['dilaporkan_kait_pada'] ?? null)
            ? CarbonImmutable::parse($data['dilaporkan_kait_pada'], Waktu::zona())->setTimezone(Waktu::zona()) : null;
        if ($saat && $saat->greaterThan(Waktu::kini()->addMinutes(5))) {
            throw ValidationException::withMessages(['dilaporkan_kait_pada' => 'Waktu lapor belum terjadi.']);
        }
        if ($saat && $saat->toDateString() < substr((string) $i->tanggal_kejadian, 0, 10)) {
            throw ValidationException::withMessages(['dilaporkan_kait_pada' => 'Waktu lapor tidak boleh sebelum tanggal kejadian.']);
        }

        $model = InvInsiden::withoutGlobalScopes()->findOrFail($i->id);
        $sebelum = $model->getRawOriginal('dilaporkan_kait_pada');
        $model->dilaporkan_kait_pada = $saat?->format('Y-m-d H:i:s');
        $model->save();

        Jejak::catat($i->company_id, 'kejadian', $i->id, 'lapor_kait', ['dilaporkan_kait_pada' => $sebelum],
            ['dilaporkan_kait_pada' => $model->getRawOriginal('dilaporkan_kait_pada')]);
        $this->catat($i->company_id, 'Ubah', 'Kecelakaan', $i->no_insiden.' · lapor KaIT');

        return back()->with('ok', $saat
            ? 'Pemberitahuan KaIT '.$i->no_insiden.' dicatat '.$saat->format('d/m/Y H:i').' '.Waktu::singkatan().'.'
            : 'Catatan lapor KaIT '.$i->no_insiden.' dikosongkan.');
    }

    /** Buku besar hari hilang seorang korban. */
    public function korban(Request $request, int $orang)
    {
        Gate::authorize('statistik.ubah');
        $o = DB::table('inv_insiden_orang')->where('id', $orang)->first(['id', 'insiden_id', 'nama']) ?? abort(404);
        $i = $this->insiden($request, (int) $o->insiden_id);

        $data = $request->validate([
            'mulai_hilang' => ['nullable', 'date'],
            'kembali_bertugas' => ['nullable', 'date'],
            'meninggal' => ['boolean'], 'cacat_tetap' => ['boolean'],
            'beban_cacat' => ['nullable', 'array', 'max:20'], 'beban_cacat.*' => [Rule::in(array_keys(Regulasi::CACAT))],
            'patah_tulang_kritis' => ['boolean'], 'pendarahan_dalam' => ['boolean'], 'luka_berat' => ['boolean'], 'sendi_lepas' => ['boolean'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $tgl = CarbonImmutable::parse(substr((string) $i->tanggal_kejadian, 0, 10));
        $mulai = isset($data['mulai_hilang']) ? CarbonImmutable::parse($data['mulai_hilang']) : $tgl->addDay();
        if ($mulai->lessThan($tgl)) throw ValidationException::withMessages(['mulai_hilang' => 'Hari pertama hilang tidak boleh sebelum tanggal kejadian.']);
        if (!empty($data['kembali_bertugas']) && CarbonImmutable::parse($data['kembali_bertugas'])->lessThan($mulai)) {
            throw ValidationException::withMessages(['kembali_bertugas' => 'Tanggal kembali bertugas tidak boleh sebelum hari pertama hilang.']);
        }
        if (($data['cacat_tetap'] ?? false) && empty($data['beban_cacat'])) {
            throw ValidationException::withMessages(['beban_cacat' => 'Pilih jenis cacat tetap — pembebanan hari hilang diambil dari tabel Lampiran III.']);
        }
        // Hari hilang yang dibukukan pada bulan berkunci keras tidak boleh berubah.
        $this->pastikanTerbuka($i->company_id, $tgl->toDateString(), 'mulai_hilang');

        $k = Korban::withoutGlobalScopes()->firstOrNew(['orang_id' => $o->id]);
        $sebelum = $k->exists ? $k->only(['mulai_hilang', 'kembali_bertugas', 'meninggal', 'cacat_tetap', 'beban_cacat']) : null;
        $k->fill([
            'company_id' => $i->company_id, 'insiden_id' => $i->id,
            'mulai_hilang' => $mulai->toDateString(), 'kembali_bertugas' => $data['kembali_bertugas'] ?? null,
            'meninggal' => (bool) ($data['meninggal'] ?? false), 'cacat_tetap' => (bool) ($data['cacat_tetap'] ?? false),
            'beban_cacat' => ($data['cacat_tetap'] ?? false) ? array_values(array_unique($data['beban_cacat'] ?? [])) : null,
            'patah_tulang_kritis' => (bool) ($data['patah_tulang_kritis'] ?? false), 'pendarahan_dalam' => (bool) ($data['pendarahan_dalam'] ?? false),
            'luka_berat' => (bool) ($data['luka_berat'] ?? false), 'sendi_lepas' => (bool) ($data['sendi_lepas'] ?? false),
            'catatan' => $data['catatan'] ?? null,
        ]);
        if (!$k->exists) $k->user_id = $request->user()->id;
        $k->save();

        Jejak::catat($i->company_id, 'korban', $o->id, 'ubah', $sebelum, $k->only(['mulai_hilang', 'kembali_bertugas', 'meninggal', 'cacat_tetap', 'beban_cacat']));
        $this->catat($i->company_id, 'Ubah', 'Hari Hilang', $i->no_insiden.' · '.$o->nama);

        return back()->with('ok', 'Buku besar hari hilang '.$o->nama.' diperbarui.');
    }

    /* ═══════════ akar masalah & CAPA ═══════════ */

    public function akar(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        $m = Mesin::untuk($c);
        $bulan = $this->bulanDiminta($request);
        $tahun = substr($bulan, 0, 4);
        [$awal] = Regulasi::bulan($tahun.'-01');
        [, $akhir] = Regulasi::bulan($bulan);
        $capa = $m->capa();
        $pareto = $m->pareto($awal->toDateString(), $akhir->toDateString());
        $insiden = $m->insiden($awal->toDateString(), $akhir->toDateString());

        $investigasi = $m->l->tabel('inv_insiden', 'i')->join('inv_investigasi as v', 'v.insiden_id', '=', 'i.id')
            ->leftJoin('inv_analisis as a', 'a.investigasi_id', '=', 'v.id')
            ->whereNull('i.deleted_at')->whereBetween('i.tanggal_kejadian', [$awal->toDateString(), $akhir->toDateString().' 23:59:59'])
            ->groupBy('v.id', 'v.no_investigasi', 'v.tahap', 'v.status', 'i.id', 'i.no_insiden', 'i.judul', 'i.level_investigasi')
            ->selectRaw('v.id, v.no_investigasi, v.tahap, v.status, i.id as insiden_id, i.no_insiden, i.judul, i.level_investigasi, COUNT(a.id) as analisis')
            ->orderByDesc('v.id')->get();

        return Inertia::render('Statistik/AkarMasalah', $this->bersama($request, $c) + [
            'judul' => 'Akar Masalah & CAPA', 'subjudul' => 'Pareto penyebab SCAT/ICAM dan efektivitas tindakan perbaikan dari modul Investigasi.',
            'bulan' => $bulan,
            'pareto' => $pareto->take(30)->values()->all(),
            'metode' => $pareto->groupBy('metode')->map->sum('insiden')->all(),
            'cakupan' => [
                'kt' => $insiden->where('kt', true)->count(),
                'diselidiki' => $investigasi->pluck('insiden_id')->unique()->count(),
                'dianalisis' => $investigasi->where('analisis', '>', 0)->pluck('insiden_id')->unique()->count(),
                'insiden' => $insiden->count(),
            ],
            'investigasi' => $investigasi->take(50)->map(fn ($v) => (array) $v)->values()->all(),
            'capa' => $capa->map(fn ($d) => [
                'id' => $d->id, 'no' => $d->no_tindakan, 'uraian' => $d->uraian, 'pic' => $d->pic_nama, 'tenggat' => $d->tenggat ? substr((string) $d->tenggat, 0, 10) : null,
                'status' => $d->status, 'selesai' => $d->selesai, 'terlambat' => $d->terlambat, 'lewat' => $d->lewat_hari, 'kritis' => $d->kritis,
                'hierarki' => $d->hierarki, 'tingkat' => $d->hierarki_tingkat, 'efektif' => $d->efektif === null ? null : (bool) $d->efektif,
                'insiden' => $d->no_insiden, 'investigasi_id' => $d->investigasi_id, 'perusahaan' => $d->perusahaan,
            ])->values()->all(),
            'hierarki' => $capa->groupBy(fn ($d) => $d->hierarki ?: 'Belum ditentukan')->map->count()->all(),
            'izin' => $this->hak(),
        ]);
    }
}
