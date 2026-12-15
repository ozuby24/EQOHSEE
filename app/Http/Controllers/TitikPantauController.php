<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\LingkunganDokumen;
use App\Models\LingkunganJadwal;
use App\Models\LingkunganKomitmen;
use App\Models\LingkunganPantau;
use App\Models\LingkunganParameter;
use App\Models\LingkunganTitik;
use App\Rules\DalamPerusahaan;
use App\Support\Alur;
use App\Support\LimbahB3;
use App\Support\RklRpl;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Titik dan jadwal pemantauan (Update 83).
 *
 * Titik pemantauan menggantikan isian teks bebas: hasil uji yang dicatat
 * pada titik terdaftar dapat dihitung terhadap jadwalnya, sehingga slot
 * yang terlewat terlihat sebelum laporan semester disusun. Hasil uji
 * tetap dicatat lewat rute pemantauan mutu yang sudah ada, dengan alur
 * tinjauannya.
 */
class TitikPantauController extends Controller
{
    public function index(Request $request)
    {
        $hari = LimbahB3::hari(Waktu::kini());
        $hariTeks = $hari->toDateString();
        [$tahun, $semester] = RklRpl::periode($request->query('tahun'), $request->query('semester'), $hari);
        [$awal, $akhir] = LimbahB3::semester($tahun, $semester);

        $titik = LingkunganTitik::query()->with('dokumen')->orderByDesc('aktif')->orderBy('kode')->get();
        $jadwal = LingkunganJadwal::query()->with(['titik', 'parameter', 'komitmen'])
            ->whereIn('titik_id', $titik->pluck('id'))->get();
        $berlaku = $jadwal->filter(fn (LingkunganJadwal $j) => $j->aktif && $j->titik?->aktif)->values();
        $cakupan = RklRpl::cakupanSemester($berlaku, $tahun, $semester, $hariTeks);

        /* Hasil uji terakhir tiap titik dan parameter, dua tahun terakhir,
           kecuali yang ditolak: cukup untuk "kapan terakhir diambil" tanpa
           memuat seluruh riwayat. */
        $terakhir = LingkunganPantau::query()->with('parameter')
            ->whereIn('titik_id', $titik->pluck('id'))
            ->where('status', '!=', Alur::DITOLAK)
            ->where('tanggal', '>=', $hari->copy()->subYears(2)->toDateString())
            ->orderByDesc('tanggal')->orderByDesc('id')->get()
            ->unique(fn (LingkunganPantau $x) => $x->titik_id.'|'.$x->lingkungan_parameter_id)
            ->keyBy(fn (LingkunganPantau $x) => $x->titik_id.'|'.$x->lingkungan_parameter_id);

        $baris = $titik->map(fn (LingkunganTitik $t) => $t->toView() + [
            'jadwal' => $jadwal->where('titik_id', $t->id)
                ->sortBy(fn (LingkunganJadwal $j) => ($j->aktif ? '0' : '1').($j->parameter?->kode ?? ''))
                ->map(function (LingkunganJadwal $j) use ($cakupan, $terakhir, $hari, $hariTeks) {
                    $x = $terakhir->get($j->titik_id.'|'.$j->parameter_id);
                    $slot = RklRpl::slot($j->frekuensi, $hari);
                    $sudah = $x && $x->tanggal && $x->tanggal->toDateString() >= $slot['awal'];
                    // Slot berikutnya yang perlu diisi: slot berjalan, atau sesudahnya bila sudah ada contohnya.
                    $berikut = $sudah ? RklRpl::slot($j->frekuensi, LimbahB3::hari($slot['akhir'])->addDay()) : $slot;

                    return $j->toView() + [
                        'cakupan'  => $cakupan->get($j->id),
                        'terakhir' => $x ? [
                            'tanggal'     => $x->tanggal?->format('d-m-Y'),
                            'nilai'       => $x->nilai,
                            'satuan'      => $x->parameter?->satuan,
                            'melanggar'   => $x->melanggar(),
                            'status'      => $x->status,
                            'statusLabel' => Alur::LABEL[$x->status] ?? $x->status,
                        ] : null,
                        'berikut' => $j->aktif ? [
                            'label' => RklRpl::labelSlot($j->frekuensi, $berikut['awal']),
                            'akhir' => LimbahB3::hari($berikut['akhir'])->format('d-m-Y'),
                            'sisa'  => (int) round(LimbahB3::hari($hariTeks)->diffInDays(LimbahB3::hari($berikut['akhir']))),
                        ] : null,
                    ];
                })->values(),
        ])->values();

        $titikAktif = $titik->where('aktif', true);

        return Inertia::render('Lingkungan/TitikPantau', [
            'judul'    => 'Titik & Jadwal Pemantauan',
            'subjudul' => 'Titik pengambilan contoh, jadwal tiap parameter, dan cakupannya per semester',

            'titik'   => $baris,
            'periode' => [
                'tahun' => $tahun, 'semester' => $semester, 'nama' => LimbahB3::namaSemester($tahun, $semester),
                'awal' => $awal->format('d-m-Y'), 'akhir' => $akhir->format('d-m-Y'),
            ],
            'semesterOpsi' => RklRpl::semesterOpsi($hari),
            'ringkas' => RklRpl::gabung($cakupan->values()) + [
                'titikAktif'  => $titikAktif->count(),
                'tanpaJadwal' => $titikAktif->filter(fn (LingkunganTitik $t) => !$berlaku->contains('titik_id', $t->id))->pluck('kode')->values(),
            ],
            'parameter' => LingkunganParameter::query()->where('aktif', true)->orderBy('media')->orderBy('kode')->get()
                ->map(fn (LingkunganParameter $p) => [
                    'id' => $p->id, 'kode' => $p->kode, 'nama' => $p->nama, 'media' => $p->media,
                    'satuan' => $p->satuan, 'rentang' => $p->rentangLabel(),
                ])->values(),
            'dokumen' => LingkunganDokumen::query()->where('aktif', true)->orderBy('id')->get()
                ->map(fn (LingkunganDokumen $d) => ['id' => $d->id, 'label' => $d->label()])->values(),
            'komitmenRpl' => LingkunganKomitmen::query()->where('aktif', true)->where('jenis', 'rpl')->orderBy('kode')->get()
                ->map(fn (LingkunganKomitmen $k) => ['id' => $k->id, 'label' => $k->kode.' '.$k->dampak])->values(),

            'opsi' => [
                'media'      => LingkunganParameter::MEDIA,
                'jenisTitik' => collect(RklRpl::JENIS_TITIK)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'frekuensi'  => collect(RklRpl::FREKUENSI)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'slotLabel'  => RklRpl::SLOT_LABEL,
                'kini'       => $hariTeks,
                'awalBulan'  => $hari->copy()->startOfMonth()->toDateString(),
            ],
            'bolehKelola' => RklRpl::bolehKelola($request->user()),
            'tautan' => RklRplController::tautanNav() + [
                'simpanTitik'  => route('lingkungan.titik.simpan'),
                'ubahTitik'    => route('lingkungan.titik.ubah', ['titik' => '__ID__']),
                'simpanJadwal' => route('lingkungan.titik.jadwal.simpan', ['titik' => '__ID__']),
                'simpanPantau' => route('lingkungan.pantau.simpan'),
            ],
        ]);
    }

    /* ══════════════ titik ══════════════ */

    /** @return array<string,mixed> */
    private function dataTitik(Request $request): array
    {
        $data = $request->validate([
            'kode'       => ['required', 'string', 'max:40'],
            'nama'       => ['required', 'string', 'max:150'],
            'media'      => ['required', Rule::in(LingkunganParameter::MEDIA)],
            'jenis'      => ['required', Rule::in(array_keys(RklRpl::JENIS_TITIK))],
            'dokumen_id' => ['nullable', 'integer', new DalamPerusahaan('lingkungan_dokumens')],
            'lokasi'     => ['nullable', 'string', 'max:200'],
            'lintang'    => ['nullable', 'numeric', 'between:-90,90', 'required_with:bujur'],
            'bujur'      => ['nullable', 'numeric', 'between:-180,180', 'required_with:lintang'],
            'aktif'      => ['nullable', 'boolean'],
            'catatan'    => ['nullable', 'string', 'max:2000'],
        ], [], ['dokumen_id' => 'dokumen']);

        $data['kode'] = trim($data['kode']);
        $data['nama'] = trim($data['nama']);
        $data['aktif'] = (bool) ($data['aktif'] ?? true);
        $data['dokumen_id'] = filled($data['dokumen_id'] ?? null) ? (int) $data['dokumen_id'] : null;
        foreach (['lintang', 'bujur'] as $k) $data[$k] = filled($data[$k] ?? null) ? (float) $data[$k] : null;

        return $data;
    }

    public function simpanTitik(Request $request)
    {
        abort_unless(RklRpl::bolehKelola($request->user()), 403, 'Titik pemantauan dikelola admin, KTT, atau petugas OHSE.');
        $data = $this->dataTitik($request);
        if (LingkunganTitik::query()->where('kode', $data['kode'])->exists()) {
            throw ValidationException::withMessages(['kode' => "Kode titik {$data['kode']} sudah dipakai."]);
        }

        $perusahaan = $data['dokumen_id']
            ? LingkunganDokumen::query()->find($data['dokumen_id'])?->company_id
            : LimbahB3::perusahaanKini($request->user());
        $t = LingkunganTitik::query()->create($data + ['company_id' => $perusahaan, 'user_id' => $request->user()?->id]);

        /* Hasil uji lama yang dicatat dengan teks titik yang sama (kode,
           nama, atau keduanya) dan parameter bermedia sama ikut ditautkan,
           supaya riwayatnya tidak tertinggal di luar jadwal. Medianya ikut
           diperiksa karena dua titik dapat bernama sama (udara dan
           kebisingan di permukiman yang sama). */
        $nama = array_values(array_unique(array_map(fn (string $s) => mb_strtolower(trim($s)), [$t->kode, $t->nama, $t->kode.' '.$t->nama])));
        $tertaut = LingkunganPantau::query()
            ->whereNull('titik_id')
            ->when($t->company_id, fn ($q) => $q->where('company_id', $t->company_id), fn ($q) => $q->whereNull('company_id'))
            ->whereIn(DB::raw('LOWER(TRIM(titik))'), $nama)
            ->whereIn('lingkungan_parameter_id', LingkunganParameter::withoutGlobalScopes()->where('media', $t->media)->select('id'))
            ->update(['titik_id' => $t->id]);

        ActivityLog::write('Tambah titik pemantauan', $t->label(), 'lingkungan');

        return back()->with('ok', "Titik {$t->kode} ditambahkan."
            .($tertaut > 0 ? " {$tertaut} hasil uji lama dengan nama titik yang sama ikut ditautkan." : ''));
    }

    public function ubahTitik(Request $request, LingkunganTitik $titik)
    {
        abort_unless(RklRpl::bolehKelola($request->user()), 403, 'Titik pemantauan dikelola admin, KTT, atau petugas OHSE.');
        $data = $this->dataTitik($request);
        if (LingkunganTitik::query()->where('kode', $data['kode'])->whereKeyNot($titik->id)->exists()) {
            throw ValidationException::withMessages(['kode' => "Kode titik {$data['kode']} sudah dipakai."]);
        }

        /* Media menentukan parameter yang boleh dijadwalkan; mengubahnya
           sesudah ada jadwal membuat jadwal lama tidak lagi masuk akal. */
        if ($data['media'] !== $titik->media && LingkunganJadwal::query()->where('titik_id', $titik->id)->exists()) {
            throw ValidationException::withMessages(['media' => 'Media titik ini tidak dapat diubah karena sudah berjadwal. Daftarkan titik baru bila medianya memang lain.']);
        }

        $titik->update($data);
        ActivityLog::write('Ubah titik pemantauan', $titik->label(), 'lingkungan');

        return back()->with('ok', "Titik {$titik->kode} diperbarui.");
    }

    /* ══════════════ jadwal ══════════════ */

    public function simpanJadwal(Request $request, LingkunganTitik $titik)
    {
        abort_unless(RklRpl::bolehKelola($request->user()), 403, 'Jadwal pemantauan dikelola admin, KTT, atau petugas OHSE.');

        $data = $request->validate([
            'parameter_id' => ['required', 'integer', new DalamPerusahaan('lingkungan_parameters')],
            'frekuensi'    => ['required', Rule::in(array_keys(RklRpl::FREKUENSI))],
            'komitmen_id'  => ['nullable', 'integer', new DalamPerusahaan('lingkungan_komitmens')],
            'mulai'        => ['required', 'date'],
            'aktif'        => ['nullable', 'boolean'],
        ], [], ['parameter_id' => 'parameter', 'komitmen_id' => 'baris RPL', 'mulai' => 'tanggal mulai']);

        $par = LingkunganParameter::query()->findOrFail($data['parameter_id']);
        if ($par->media !== $titik->media) {
            throw ValidationException::withMessages(['parameter_id' => "Parameter {$par->kode} bermedia {$par->media}, sedangkan titik {$titik->kode} bermedia {$titik->media}."]);
        }

        $komitmenId = filled($data['komitmen_id'] ?? null) ? (int) $data['komitmen_id'] : null;
        if ($komitmenId !== null && LingkunganKomitmen::query()->findOrFail($komitmenId)->jenis !== 'rpl') {
            throw ValidationException::withMessages(['komitmen_id' => 'Jadwal hanya ditautkan ke baris pemantauan (RPL atau UPL).']);
        }

        $j = LingkunganJadwal::query()->updateOrCreate(
            ['titik_id' => $titik->id, 'parameter_id' => $par->id],
            [
                'company_id'  => $titik->company_id,
                'komitmen_id' => $komitmenId,
                'frekuensi'   => $data['frekuensi'],
                'mulai'       => Waktu::tanggal($data['mulai'])->toDateString(),
                'aktif'       => (bool) ($data['aktif'] ?? true),
            ],
        );

        $apa = $j->wasRecentlyCreated ? 'ditambahkan' : 'diperbarui';
        ActivityLog::write('Jadwal pemantauan '.$apa, $titik->kode.' '.$par->kode.' '.(RklRpl::FREKUENSI[$j->frekuensi] ?? $j->frekuensi), 'lingkungan');

        return back()->with('ok', "Jadwal {$par->kode} di {$titik->kode} {$apa}.");
    }
}
