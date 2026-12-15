<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\LingkunganDokumen;
use App\Models\LingkunganJadwal;
use App\Models\LingkunganKomitmen;
use App\Models\LingkunganLaporan;
use App\Models\LingkunganRealisasi;
use App\Rules\BukanMasaDepan;
use App\Rules\DalamPerusahaan;
use App\Support\KopDokumen;
use App\Support\LimbahB3;
use App\Support\PeringatanRkl;
use App\Support\RklRpl;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * RKL-RPL (Update 83): dokumen persetujuan lingkungan, matriks RKL-RPL
 * atau UKL-UPL, realisasinya per semester, dan laporan pelaksanaan yang
 * wajib disampaikan setiap enam bulan (PP 22/2021 Pasal 49 dan 63).
 *
 * Seluruh pengguna modul dapat membaca. Yang mengubah dokumen, matriks,
 * realisasi, dan laporan hanya admin, KTT, atau petugas OHSE.
 */
class RklRplController extends Controller
{
    /** @return array<string,string> tautan bilah pindah halaman RKL-RPL */
    public static function tautanNav(): array
    {
        return [
            'rkl'        => route('lingkungan.rkl'),
            'titik'      => route('lingkungan.titik'),
            'pemantauan' => route('lingkungan.pemantauan'),
            'baku'       => route('lingkungan.baku'),
        ];
    }

    public function index(Request $request)
    {
        $hari = LimbahB3::hari(Waktu::kini());
        [$tahun, $semester] = RklRpl::periode($request->query('tahun'), $request->query('semester'), $hari);

        $dokumen = LingkunganDokumen::query()
            ->withCount([
                'komitmen as rkl_aktif' => fn ($q) => $q->where('aktif', true)->where('jenis', 'rkl'),
                'komitmen as rpl_aktif' => fn ($q) => $q->where('aktif', true)->where('jenis', 'rpl'),
                'titik as titik_jumlah',
            ])
            ->orderByDesc('aktif')->orderByDesc('tanggal_persetujuan')->orderBy('id')->get();
        $pilih = $dokumen->firstWhere('id', (int) $request->query('dokumen'))
            ?? $dokumen->firstWhere('aktif', true) ?? $dokumen->first();

        $data = $pilih ? RklRpl::susun($pilih, $tahun, $semester, $hari->toDateString()) : null;
        $riwayat = $pilih
            ? LingkunganLaporan::query()->with('pengguna')->where('dokumen_id', $pilih->id)
                ->orderByDesc('tahun')->orderByDesc('semester')->get()
            : collect();
        $kini = $riwayat->first(fn (LingkunganLaporan $l) => $l->tahun === $tahun && $l->semester === $semester);
        [$awal, $akhir] = LimbahB3::semester($tahun, $semester);

        return Inertia::render('Lingkungan/RklRpl', [
            'judul'    => 'RKL-RPL & Laporan Semester',
            'subjudul' => 'Matriks pengelolaan dan pemantauan dari persetujuan lingkungan, realisasinya per semester, dan laporan pelaksanaannya',

            'dokumen' => $dokumen->map(fn (LingkunganDokumen $d) => $d->toView() + [
                'rkl'   => (int) $d->rkl_aktif,
                'rpl'   => (int) $d->rpl_aktif,
                'titik' => (int) $d->titik_jumlah,
            ])->values(),
            'pilihan'  => $pilih?->toView(),
            'periode'  => $data['periode'] ?? [
                'tahun' => $tahun, 'semester' => $semester, 'nama' => LimbahB3::namaSemester($tahun, $semester),
                'awal' => $awal->format('d-m-Y'), 'akhir' => $akhir->format('d-m-Y'), 'berakhir' => $akhir->lt($hari),
            ],
            'semesterOpsi' => RklRpl::semesterOpsi($hari),
            'komitmen' => $data['komitmen'] ?? [],
            'jadwal'   => $data['jadwal'] ?? [],
            'hasil'    => $data['hasil'] ?? [],
            'ringkas'  => $data['ringkas'] ?? null,
            'laporan'  => $kini ? $this->laporanView($kini) : null,
            'riwayat'  => $riwayat->map(fn (LingkunganLaporan $l) => $this->laporanView($l))->values(),
            'alerts'   => PeringatanRkl::susun(),

            'opsi' => [
                'jenisDokumen'  => collect(RklRpl::JENIS_DOKUMEN)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'jenisKomitmen' => collect(RklRpl::JENIS_KOMITMEN)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'status'        => collect(RklRpl::STATUS)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'slotLabel'     => RklRpl::SLOT_LABEL,
                'hariLapor'     => RklRpl::HARI_LAPOR,
                'kini'          => $hari->toDateString(),
            ],
            'bolehKelola' => RklRpl::bolehKelola($request->user()),
            'tautan' => self::tautanNav() + [
                'simpanDokumen'   => route('lingkungan.rkl.dokumen.simpan'),
                'ubahDokumen'     => route('lingkungan.rkl.dokumen.ubah', ['dokumen' => '__ID__']),
                'simpanKomitmen'  => route('lingkungan.rkl.komitmen.simpan'),
                'ubahKomitmen'    => route('lingkungan.rkl.komitmen.ubah', ['komitmen' => '__ID__']),
                'simpanRealisasi' => route('lingkungan.rkl.realisasi.simpan', ['komitmen' => '__ID__']),
                'simpanLaporan'   => route('lingkungan.rkl.laporan.simpan'),
                'cetak'           => $pilih ? route('lingkungan.rkl.cetak', ['dokumen' => $pilih->id, 'tahun' => $tahun, 'semester' => $semester]) : null,
            ],
        ]);
    }

    /** @return array<string,mixed> */
    private function laporanView(LingkunganLaporan $l): array
    {
        return [
            'id'      => $l->id,
            'tahun'   => $l->tahun,
            'semester'=> $l->semester,
            'nama'    => LimbahB3::namaSemester($l->tahun, $l->semester),
            'tanggal' => $l->tanggal_kirim?->format('d-m-Y'),
            'nomor'   => $l->nomor_tanda_terima,
            'catatan' => $l->catatan,
            'oleh'    => $l->pengguna?->name,
            'ketaatan'=> $l->ringkasan['ringkas']['semua']['persen'] ?? null,
            'cakupan' => $l->ringkasan['ringkas']['pemantauan']['persen'] ?? null,
        ];
    }

    /* ══════════════ dokumen ══════════════ */

    /** @return array<string,mixed> */
    private function dataDokumen(Request $request): array
    {
        $data = $request->validate([
            'jenis'               => ['required', Rule::in(array_keys(RklRpl::JENIS_DOKUMEN))],
            'judul'               => ['required', 'string', 'max:200'],
            'nomor_persetujuan'   => ['required', 'string', 'max:120'],
            'tanggal_persetujuan' => ['required', 'date', new BukanMasaDepan()],
            'penerbit'            => ['nullable', 'string', 'max:150'],
            'penerima_laporan'    => ['nullable', 'string', 'max:300'],
            'aktif'               => ['nullable', 'boolean'],
            'catatan'             => ['nullable', 'string', 'max:2000'],
        ], [], [
            'nomor_persetujuan'   => 'nomor keputusan persetujuan',
            'tanggal_persetujuan' => 'tanggal persetujuan',
            'penerima_laporan'    => 'instansi penerima laporan',
        ]);

        $data['nomor_persetujuan'] = trim($data['nomor_persetujuan']);
        $data['tanggal_persetujuan'] = Waktu::tanggal($data['tanggal_persetujuan'])->toDateString();
        $data['aktif'] = (bool) ($data['aktif'] ?? true);

        return $data;
    }

    private function pastikanNomorUnik(string $nomor, ?int $kecuali = null): void
    {
        $ada = LingkunganDokumen::query()->where('nomor_persetujuan', $nomor)->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali))->exists();
        if ($ada) throw ValidationException::withMessages(['nomor_persetujuan' => "Nomor {$nomor} sudah terdaftar pada dokumen lain."]);
    }

    public function simpanDokumen(Request $request)
    {
        abort_unless(RklRpl::bolehKelola($request->user()), 403, 'Dokumen lingkungan dikelola admin, KTT, atau petugas OHSE.');
        $data = $this->dataDokumen($request);
        $this->pastikanNomorUnik($data['nomor_persetujuan']);

        $d = LingkunganDokumen::query()->create($data + [
            'company_id' => LimbahB3::perusahaanKini($request->user()),
            'user_id'    => $request->user()?->id,
        ]);
        ActivityLog::write('Tambah dokumen lingkungan', $d->label(), 'lingkungan');

        return redirect()->route('lingkungan.rkl', ['dokumen' => $d->id])
            ->with('ok', "Dokumen {$d->label()} terdaftar. Lanjutkan dengan mengisi matriks RKL-RPL-nya.");
    }

    public function ubahDokumen(Request $request, LingkunganDokumen $dokumen)
    {
        abort_unless(RklRpl::bolehKelola($request->user()), 403, 'Dokumen lingkungan dikelola admin, KTT, atau petugas OHSE.');
        $data = $this->dataDokumen($request);
        $this->pastikanNomorUnik($data['nomor_persetujuan'], $dokumen->id);

        $dokumen->update($data);
        ActivityLog::write('Ubah dokumen lingkungan', $dokumen->label(), 'lingkungan');

        return back()->with('ok', "Dokumen {$dokumen->label()} diperbarui.");
    }

    /* ══════════════ matriks RKL-RPL ══════════════ */

    /** @return array<string,mixed> */
    private function dataKomitmen(Request $request, bool $baru): array
    {
        $aturan = [
            'jenis'         => ['required', Rule::in(array_keys(RklRpl::JENIS_KOMITMEN))],
            'kode'          => ['required', 'string', 'max:30'],
            'dampak'        => ['required', 'string', 'max:200'],
            'sumber_dampak' => ['nullable', 'string', 'max:200'],
            'tolok_ukur'    => ['nullable', 'string', 'max:300'],
            'uraian'        => ['required', 'string', 'max:3000'],
            'lokasi'        => ['nullable', 'string', 'max:200'],
            'periode'       => ['nullable', 'string', 'max:150'],
            'pelaksana'     => ['nullable', 'string', 'max:150'],
            'pengawas'      => ['nullable', 'string', 'max:150'],
            'aktif'         => ['nullable', 'boolean'],
        ];
        if ($baru) $aturan['dokumen_id'] = ['required', 'integer', new DalamPerusahaan('lingkungan_dokumens')];

        $data = $request->validate($aturan, [], [
            'dampak'        => 'dampak lingkungan',
            'sumber_dampak' => 'sumber dampak',
            'tolok_ukur'    => 'tolok ukur',
            'uraian'        => 'bentuk pengelolaan atau pemantauan',
            'dokumen_id'    => 'dokumen',
        ]);
        $data['kode'] = trim($data['kode']);
        $data['aktif'] = (bool) ($data['aktif'] ?? true);

        return $data;
    }

    private function pastikanKodeKomitmen(int $dokumen, string $kode, ?int $kecuali = null): void
    {
        $ada = LingkunganKomitmen::query()->where('dokumen_id', $dokumen)->where('kode', $kode)
            ->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali))->exists();
        if ($ada) throw ValidationException::withMessages(['kode' => "Kode {$kode} sudah dipakai baris lain pada dokumen ini."]);
    }

    public function simpanKomitmen(Request $request)
    {
        abort_unless(RklRpl::bolehKelola($request->user()), 403, 'Matriks RKL-RPL dikelola admin, KTT, atau petugas OHSE.');
        $data = $this->dataKomitmen($request, true);
        $d = LingkunganDokumen::query()->findOrFail($data['dokumen_id']);
        $this->pastikanKodeKomitmen($d->id, $data['kode']);

        $k = LingkunganKomitmen::query()->create($data + ['company_id' => $d->company_id, 'user_id' => $request->user()?->id]);
        ActivityLog::write('Tambah baris RKL-RPL', $k->kode.' pada '.$d->label(), 'lingkungan');

        return back()->with('ok', "Baris {$k->kode} ditambahkan ke matriks.");
    }

    public function ubahKomitmen(Request $request, LingkunganKomitmen $komitmen)
    {
        abort_unless(RklRpl::bolehKelola($request->user()), 403, 'Matriks RKL-RPL dikelola admin, KTT, atau petugas OHSE.');
        $data = $this->dataKomitmen($request, false);
        $this->pastikanKodeKomitmen($komitmen->dokumen_id, $data['kode'], $komitmen->id);

        if ($komitmen->jenis === 'rpl' && $data['jenis'] !== 'rpl'
            && LingkunganJadwal::query()->where('komitmen_id', $komitmen->id)->exists()) {
            throw ValidationException::withMessages(['jenis' => 'Baris ini masih menjadi acuan jadwal pemantauan. Lepaskan tautan jadwalnya di halaman Titik & Jadwal Pantau lebih dulu.']);
        }

        $komitmen->update($data);
        ActivityLog::write('Ubah baris RKL-RPL', $komitmen->kode, 'lingkungan');

        return back()->with('ok', "Baris {$komitmen->kode} diperbarui.");
    }

    /* ══════════════ realisasi per semester ══════════════ */

    public function simpanRealisasi(Request $request, LingkunganKomitmen $komitmen)
    {
        abort_unless(RklRpl::bolehKelola($request->user()), 403, 'Realisasi diisi admin, KTT, atau petugas OHSE.');

        $data = $request->validate([
            'tahun'    => ['required', 'integer', 'min:2000', 'max:2100'],
            'semester' => ['required', 'integer', Rule::in([1, 2])],
            'status'   => ['required', Rule::in(array_keys(RklRpl::STATUS))],
            'uraian'   => ['required', 'string', 'min:5', 'max:3000'],
            'bukti'    => ['nullable', 'string', 'max:300'],
            'kendala'  => ['nullable', 'string', 'max:3000', Rule::requiredIf(fn () => in_array($request->input('status'), ['sebagian', 'tidak'], true))],
        ], [
            'kendala.required' => 'Tuliskan kendalanya: realisasi yang tidak penuh perlu alasan dan rencana perbaikannya.',
        ], ['uraian' => 'uraian realisasi']);

        if (!$komitmen->aktif) {
            throw ValidationException::withMessages(['status' => "Baris {$komitmen->kode} tidak aktif lagi; realisasinya tidak dicatat."]);
        }

        $hari = LimbahB3::hari(Waktu::kini());
        $tahun = (int) $data['tahun'];
        $semester = (int) $data['semester'];
        [$awal] = LimbahB3::semester($tahun, $semester);
        if ($awal->gt($hari)) {
            throw ValidationException::withMessages(['semester' => 'Semester itu belum dimulai.']);
        }

        /* Yang sudah dilaporkan tidak diubah diam-diam: angka di laporan
           yang terkirim dan angka di aplikasi akan berbeda tanpa jejak. */
        if (LingkunganLaporan::query()->where('dokumen_id', $komitmen->dokumen_id)->where('tahun', $tahun)->where('semester', $semester)->exists()) {
            throw ValidationException::withMessages(['status' => 'Laporan '.LimbahB3::namaSemester($tahun, $semester)
                .' sudah tercatat terkirim, jadi realisasinya terkunci. Catat perbaikannya pada semester berikutnya.']);
        }

        $cakupan = null;
        if ($komitmen->jenis === 'rpl') {
            $jadwal = LingkunganJadwal::query()->with(['titik', 'parameter'])
                ->where('komitmen_id', $komitmen->id)->where('aktif', true)
                ->whereHas('titik', fn ($q) => $q->where('aktif', true))->get();

            if ($jadwal->isNotEmpty()) {
                $cakupan = RklRpl::gabung(RklRpl::cakupanSemester($jadwal, $tahun, $semester, $hari->toDateString())->values());

                /* Klaim terlaksana pada baris pemantauan diperiksa terhadap
                   hasil uji: setiap slot yang jatuh tempo di semester itu
                   harus berisi hasil uji yang sudah disetujui. */
                if ($data['status'] === 'terlaksana' && !$cakupan['lengkap']) {
                    throw ValidationException::withMessages(['status' => "Jadwal pemantauan {$komitmen->kode} belum terpenuhi: "
                        .$cakupan['terpenuhi'].' dari '.$cakupan['jumlah'].' slot berisi hasil uji yang disetujui. '
                        .'Catat dan setujui hasil ujinya lebih dulu, atau pilih terlaksana sebagian beserta kendalanya.']);
                }
            }
        }

        // Bukti wajib untuk klaim terlaksana, kecuali baris RPL berjadwal yang buktinya hasil uji itu sendiri.
        if (in_array($data['status'], ['terlaksana', 'sebagian'], true) && $cakupan === null && blank($data['bukti'] ?? null)) {
            throw ValidationException::withMessages(['bukti' => 'Sebutkan buktinya: nomor dokumen, foto, laporan pelaksana, atau catatan lapangan.']);
        }

        LingkunganRealisasi::query()->updateOrCreate(
            ['komitmen_id' => $komitmen->id, 'tahun' => $tahun, 'semester' => $semester],
            [
                'company_id' => $komitmen->company_id,
                'user_id'    => $request->user()?->id,
                'status'     => $data['status'],
                'uraian'     => trim($data['uraian']),
                'bukti'      => filled($data['bukti'] ?? null) ? trim($data['bukti']) : null,
                'kendala'    => filled($data['kendala'] ?? null) ? trim($data['kendala']) : null,
                'cakupan'    => $cakupan,
            ],
        );

        $nama = LimbahB3::namaSemester($tahun, $semester);
        ActivityLog::write('Realisasi RKL-RPL', $komitmen->kode.', '.$nama.': '.RklRpl::STATUS[$data['status']], 'lingkungan');

        return back()->with('ok', "Realisasi {$komitmen->kode} untuk {$nama} tersimpan.");
    }

    /* ══════════════ laporan semester ══════════════ */

    public function simpanLaporan(Request $request)
    {
        abort_unless(RklRpl::bolehKelola($request->user()), 403, 'Laporan semester dicatat admin, KTT, atau petugas OHSE.');

        $data = $request->validate([
            'dokumen_id'         => ['required', 'integer', new DalamPerusahaan('lingkungan_dokumens')],
            'tahun'              => ['required', 'integer', 'min:2000', 'max:2100'],
            'semester'           => ['required', 'integer', Rule::in([1, 2])],
            'tanggal_kirim'      => ['required', 'date', new BukanMasaDepan()],
            'nomor_tanda_terima' => ['nullable', 'string', 'max:80'],
            'catatan'            => ['nullable', 'string', 'max:300'],
        ], [], ['dokumen_id' => 'dokumen', 'tanggal_kirim' => 'tanggal kirim', 'nomor_tanda_terima' => 'nomor tanda terima']);

        $d = LingkunganDokumen::query()->findOrFail($data['dokumen_id']);
        $hari = LimbahB3::hari(Waktu::kini());
        $tahun = (int) $data['tahun'];
        $semester = (int) $data['semester'];
        [$awal] = LimbahB3::semester($tahun, $semester);
        $nama = LimbahB3::namaSemester($tahun, $semester);

        if ($awal->gt($hari)) {
            throw ValidationException::withMessages(['semester' => 'Semester itu belum dimulai.']);
        }
        $tanggal = Waktu::tanggal($data['tanggal_kirim']);
        if ($tanggal->lt($awal)) {
            throw ValidationException::withMessages(['tanggal_kirim' => 'Tanggal kirim tidak boleh sebelum semesternya dimulai ('.$awal->format('d-m-Y').').']);
        }

        $aktif = LingkunganKomitmen::query()->where('dokumen_id', $d->id)->where('aktif', true)->orderBy('kode')->get(['id', 'kode']);
        if ($aktif->isEmpty()) {
            throw ValidationException::withMessages(['dokumen_id' => 'Dokumen ini belum memiliki baris RKL-RPL aktif.']);
        }
        $terisi = LingkunganRealisasi::query()->whereIn('komitmen_id', $aktif->pluck('id'))
            ->where('tahun', $tahun)->where('semester', $semester)->pluck('komitmen_id')->all();
        $kosong = $aktif->whereNotIn('id', $terisi);
        if ($kosong->isNotEmpty()) {
            throw ValidationException::withMessages(['semester' => "Realisasi {$nama} belum diisi untuk ".$kosong->count().' baris: '
                .$kosong->pluck('kode')->take(8)->implode(', ').'. Laporan pelaksanaan memuat seluruh komitmen.']);
        }

        LingkunganLaporan::query()->updateOrCreate(
            ['dokumen_id' => $d->id, 'tahun' => $tahun, 'semester' => $semester],
            [
                'company_id'         => $d->company_id,
                'user_id'            => $request->user()?->id,
                'tanggal_kirim'      => $tanggal->toDateString(),
                'nomor_tanda_terima' => filled($data['nomor_tanda_terima'] ?? null) ? trim($data['nomor_tanda_terima']) : null,
                'ringkasan'          => RklRpl::salinan(RklRpl::susun($d, $tahun, $semester, $hari->toDateString())),
                'catatan'            => $data['catatan'] ?? null,
            ],
        );

        ActivityLog::write('Laporan RKL-RPL', $d->label().', '.$nama.' dikirim '.$tanggal->format('d-m-Y'), 'lingkungan');

        return back()->with('ok', "Laporan {$nama} tercatat terkirim. Realisasi semester itu kini terkunci.");
    }

    /* ══════════════ cetak ══════════════ */

    public function cetak(Request $request)
    {
        $hari = LimbahB3::hari(Waktu::kini());
        [$tahun, $semester] = RklRpl::periode($request->query('tahun'), $request->query('semester'), $hari);
        $d = $request->filled('dokumen')
            ? LingkunganDokumen::query()->findOrFail((int) $request->query('dokumen'))
            : LingkunganDokumen::query()->orderByDesc('aktif')->orderBy('id')->first();
        $lap = $d ? LingkunganLaporan::query()->where('dokumen_id', $d->id)->where('tahun', $tahun)->where('semester', $semester)->first() : null;

        // Kop milik perusahaan pemegang dokumen, bukan perusahaan yang kebetulan sedang dipilih.
        $kop = $d?->company_id ? Company::query()->find($d->company_id) : $this->perusahaanKop($request);
        [$awal, $akhir] = LimbahB3::semester($tahun, $semester);
        $data = $d ? RklRpl::susun($d, $tahun, $semester, $hari->toDateString()) : [
            'periode'  => [
                'tahun' => $tahun, 'semester' => $semester, 'nama' => LimbahB3::namaSemester($tahun, $semester),
                'awal' => $awal->format('d-m-Y'), 'akhir' => $akhir->format('d-m-Y'), 'berakhir' => $akhir->lt($hari),
            ],
            'komitmen' => [], 'jadwal' => [], 'hasil' => [], 'ringkas' => null,
        ];

        return Inertia::render('Print/LaporanRklRpl', $data + [
            'dok'     => KopDokumen::cetak('laporan-rkl-rpl', $kop),
            'dokumen' => $d?->toView(),
            'laporan' => $lap ? ['tanggal' => $lap->tanggal_kirim?->format('d-m-Y'), 'nomor' => $lap->nomor_tanda_terima] : null,
            'dicetak' => Waktu::kini()->format('d-m-Y H:i').' '.Waktu::singkatan(),
            'kembali' => route('lingkungan.rkl', array_filter(['dokumen' => $d?->id, 'tahun' => $tahun, 'semester' => $semester])),
        ]);
    }
}
