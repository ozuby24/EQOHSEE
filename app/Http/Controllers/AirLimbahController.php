<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AirLaporan;
use App\Models\AirPelampauan;
use App\Models\AirPenaatan;
use App\Models\AirPenaatanBaku;
use App\Models\LingkunganParameter;
use App\Models\LingkunganPantau;
use App\Models\LingkunganTitik;
use App\Models\WaterLog;
use App\Models\WaterSump;
use App\Rules\BukanMasaDepan;
use App\Rules\DalamPerusahaan;
use App\Support\AirLimbah;
use App\Support\KopDokumen;
use App\Support\LimbahB3;
use App\Support\PeringatanAirLimbah;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Penaatan air limbah (Update 84): titik penaatan dengan persetujuan
 * teknis atau izin pembuangan, masa uji coba dan SLO, baku mutu per titik,
 * pH dan debit harian dari catatan penirisan, uji laboratorium bulanan,
 * beban pencemaran, catatan pelampauan, dan laporan triwulan
 * (Kepmen LH 113/2003 Pasal 3, 8, dan 10; Permen LHK 5/2021).
 *
 * Seluruh pengguna modul dapat membaca. Yang mengubah titik, baku mutu,
 * catatan pelampauan, dan laporan hanya admin, KTT, atau petugas OHSE.
 * Hasil uji laboratorium dicatat lewat rute pemantauan mutu Lingkungan,
 * sehingga tetap melewati alur ajukan dan setujui.
 */
class AirLimbahController extends Controller
{
    /** @return array<string,string> tautan bilah pindah halaman Air */
    public static function tautanNav(): array
    {
        return [
            'dashboard'     => route('air.index'),
            'catatan'       => route('air.catatan'),
            'kolam'         => route('air.kolam'),
            'limbah'        => route('air.limbah'),
            'laporanLimbah' => route('air.limbah.laporan'),
            'papan'         => route('air.papan'),
        ];
    }

    /* ══════════════ halaman ══════════════ */

    public function index(Request $request)
    {
        $hari = LimbahB3::hari(Waktu::kini());
        [$tahun, $tw] = AirLimbah::periode($request->query('tahun'), $request->query('triwulan'), $hari);
        [$awal, $akhir] = AirLimbah::triwulan($tahun, $tw);

        $semua = AirLimbah::titik(null, false);
        $data = AirLimbah::susun($semua->where('aktif', true)->values(), $awal->toDateString(), $akhir->toDateString(), $hari->toDateString());
        $perId = collect($data['titik'])->keyBy('id');
        $dipakai = $semua->pluck('titik_id')->all();

        return Inertia::render('Air/Penaatan', [
            'judul'    => 'Titik Penaatan Air Limbah',
            'subjudul' => 'Persetujuan teknis dan SLO, baku mutu per titik, pH dan debit harian, uji laboratorium bulanan, dan beban pencemaran (Kepmen LH 113/2003)',

            'periode'      => $this->periodeView($tahun, $tw, $awal, $akhir, $hari),
            'triwulanOpsi' => AirLimbah::triwulanOpsi($hari),
            'titik' => $semua->map(fn (AirPenaatan $p) => $p->toView() + [
                'debitMaksLdet' => AirLimbah::literPerDetik($p->debit_maks_m3_hari),
                'izin'     => AirLimbah::statusIzin($p, $hari->toDateString()),
                'baku'     => $p->baku->sortBy(fn (AirPenaatanBaku $b) => $b->parameter?->kode)->map(fn (AirPenaatanBaku $b) => $b->toView())->values(),
                'penaatan' => $perId->get($p->id),
            ])->values(),
            'ringkas' => $data['ringkas'],
            'alerts'  => PeringatanAirLimbah::susun(),

            'pilihanTitik' => LingkunganTitik::query()->where('media', 'air')->where('aktif', true)
                ->whereNotIn('id', $dipakai)->orderBy('kode')->get()
                ->map(fn (LingkunganTitik $t) => ['id' => $t->id, 'label' => $t->label(), 'jenis' => $t->jenis])->values(),
            'kolam' => WaterSump::query()->orderBy('kode')->get()
                ->map(fn (WaterSump $s) => ['id' => $s->id, 'label' => trim($s->kode.' '.$s->nama), 'jenis' => $s->jenis, 'aktif' => $s->status === 'aktif'])->values(),
            'parameter' => LingkunganParameter::query()->where('media', 'air')->where('aktif', true)->orderBy('kode')->get()
                ->map(fn (LingkunganParameter $p) => ['id' => $p->id, 'kode' => $p->kode, 'nama' => $p->nama, 'satuan' => $p->satuan, 'bermassa' => AirLimbah::bermassa($p->satuan)])->values(),

            'opsi' => [
                'kegiatan'  => collect(AirLimbah::KEGIATAN)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'jenisIzin' => collect(AirLimbah::JENIS_IZIN)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'kepmen'    => AirLimbah::BAKU_KEPMEN,
                'kini'      => $hari->toDateString(),
            ],
            'bolehKelola' => AirLimbah::bolehKelola($request->user()),
            'tautan' => self::tautanNav() + [
                'simpanTitik'  => route('air.limbah.simpan'),
                'ubahTitik'    => route('air.limbah.ubah', ['penaatan' => '__ID__']),
                'simpanBaku'   => route('air.limbah.baku.simpan', ['penaatan' => '__ID__']),
                'hapusBaku'    => route('air.limbah.baku.hapus', ['baku' => '__ID__']),
                'bakuKepmen'   => route('air.limbah.baku.kepmen', ['penaatan' => '__ID__']),
                'simpanPantau' => route('lingkungan.pantau.simpan'),
                'pemantauan'   => route('lingkungan.pemantauan'),
                'cetak'        => route('air.limbah.cetak', ['tahun' => $tahun, 'triwulan' => $tw]),
            ],
        ]);
    }

    public function laporan(Request $request)
    {
        $hari = LimbahB3::hari(Waktu::kini());
        [$tahun, $tw] = AirLimbah::periode($request->query('tahun'), $request->query('triwulan'), $hari);
        [$awal, $akhir] = AirLimbah::triwulan($tahun, $tw);

        $data = AirLimbah::susun(AirLimbah::titik(), $awal->toDateString(), $akhir->toDateString(), $hari->toDateString());
        $temuan = collect($data['titik'])->flatMap(fn (array $t) => $t['temuan'])
            ->sortBy(fn (array $x) => ($x['catatan'] ? '1' : '0').(99999999 - (int) str_replace('-', '', $x['tanggal'])).$x['kunci'])
            ->values();
        $riwayat = AirLaporan::query()->with('pengguna')->orderByDesc('tahun')->orderByDesc('triwulan')->get();
        $kini = $riwayat->first(fn (AirLaporan $l) => $l->tahun === $tahun && $l->triwulan === $tw);

        return Inertia::render('Air/LaporanLimbah', [
            'judul'    => 'Pelampauan & Laporan Air Limbah',
            'subjudul' => 'Pelampauan baku mutu dan debit beserta penyebab dan penanggulangannya, serta laporan triwulan kepada instansi (Kepmen LH 113/2003 Pasal 3 dan 10)',

            'periode'      => $this->periodeView($tahun, $tw, $awal, $akhir, $hari),
            'triwulanOpsi' => AirLimbah::triwulanOpsi($hari),
            'titik'   => array_map(fn (array $t) => array_diff_key($t, ['temuan' => true, 'lab' => true]), $data['titik']),
            'ringkas' => $data['ringkas'],
            'temuan'  => $temuan,
            'laporan' => $kini ? $this->laporanView($kini) : null,
            'riwayat' => $riwayat->map(fn (AirLaporan $l) => $this->laporanView($l))->values(),
            'penerima'=> AirLimbah::titik()->pluck('penerima_laporan')->filter()->first(),

            'opsi' => [
                'penyebab' => collect(AirLimbah::PENYEBAB)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'kini'     => $hari->toDateString(),
            ],
            'bolehKelola' => AirLimbah::bolehKelola($request->user()),
            'tautan' => self::tautanNav() + [
                'simpanPelampauan' => route('air.limbah.pelampauan.simpan'),
                'ubahPelampauan'   => route('air.limbah.pelampauan.ubah', ['pelampauan' => '__ID__']),
                'simpanLaporan'    => route('air.limbah.laporan.simpan'),
                'cetak'            => route('air.limbah.cetak', ['tahun' => $tahun, 'triwulan' => $tw]),
            ],
        ]);
    }

    public function cetak(Request $request)
    {
        $hari = LimbahB3::hari(Waktu::kini());
        [$tahun, $tw] = AirLimbah::periode($request->query('tahun'), $request->query('triwulan'), $hari);
        [$awal, $akhir] = AirLimbah::triwulan($tahun, $tw);

        $titik = AirLimbah::titik();
        $data = AirLimbah::susun($titik, $awal->toDateString(), $akhir->toDateString(), $hari->toDateString());
        $perId = collect($data['titik'])->keyBy('id');
        $lap = AirLaporan::query()->where('tahun', $tahun)->where('triwulan', $tw)->first();

        return Inertia::render('Print/LaporanAirLimbah', [
            'dok'     => KopDokumen::cetak('laporan-air-limbah', $this->perusahaanKop($request)),
            'periode' => $this->periodeView($tahun, $tw, $awal, $akhir, $hari),
            'titik'   => $titik->map(fn (AirPenaatan $p) => $p->toView() + [
                'debitMaksLdet' => AirLimbah::literPerDetik($p->debit_maks_m3_hari),
                'penaatan' => $perId->get($p->id),
            ])->values(),
            'ringkas' => $data['ringkas'],
            'laporan' => $lap ? ['tanggal' => $lap->tanggal_kirim?->format('d-m-Y'), 'nomor' => $lap->nomor, 'penerima' => $lap->penerima] : null,
            'penerima'=> $lap?->penerima ?: $titik->pluck('penerima_laporan')->filter()->first(),
            'dicetak' => Waktu::kini()->format('d-m-Y H:i').' '.Waktu::singkatan(),
            'kembali' => route('air.limbah.laporan', ['tahun' => $tahun, 'triwulan' => $tw]),
        ]);
    }

    /** @return array<string,mixed> */
    private function periodeView(int $tahun, int $tw, Carbon $awal, Carbon $akhir, Carbon $hari): array
    {
        return [
            'tahun' => $tahun, 'triwulan' => $tw, 'nama' => AirLimbah::namaTriwulan($tahun, $tw),
            'awal' => $awal->format('d-m-Y'), 'akhir' => $akhir->format('d-m-Y'), 'berakhir' => $akhir->lt($hari),
        ];
    }

    /** @return array<string,mixed> */
    private function laporanView(AirLaporan $l): array
    {
        return [
            'id'       => $l->id,
            'tahun'    => $l->tahun,
            'triwulan' => $l->triwulan,
            'nama'     => AirLimbah::namaTriwulan($l->tahun, $l->triwulan),
            'tanggal'  => $l->tanggal_kirim?->format('d-m-Y'),
            'nomor'    => $l->nomor,
            'penerima' => $l->penerima,
            'catatan'  => $l->catatan,
            'oleh'     => $l->pengguna?->name,
            'ketaatanHarian' => $l->ringkasan['ringkas']['ketaatanHarian'] ?? null,
            'ketaatanLab'    => $l->ringkasan['ringkas']['ketaatanLab'] ?? null,
            'temuan'         => $l->ringkasan['ringkas']['temuan'] ?? null,
        ];
    }

    /* ══════════════ titik penaatan ══════════════ */

    /** @return array<string,mixed> */
    private function dataPenaatan(Request $request): array
    {
        $data = $request->validate([
            'water_sump_id'       => ['nullable', 'integer', new DalamPerusahaan('water_sumps')],
            'kegiatan'            => ['required', Rule::in(array_keys(AirLimbah::KEGIATAN))],
            'badan_air'           => ['nullable', 'string', 'max:150'],
            'jenis_izin'          => ['required', Rule::in(array_keys(AirLimbah::JENIS_IZIN))],
            'izin_nomor'          => ['nullable', 'string', 'max:120'],
            'izin_tanggal'        => ['nullable', 'date', 'required_with:izin_nomor', new BukanMasaDepan()],
            'izin_penerbit'       => ['nullable', 'string', 'max:150'],
            'izin_berlaku_sampai' => ['nullable', 'date'],
            'uji_coba_sampai'     => ['nullable', 'date'],
            'slo_nomor'           => ['nullable', 'string', 'max:120', 'required_with:slo_tanggal'],
            'slo_tanggal'         => ['nullable', 'date', 'required_with:slo_nomor', new BukanMasaDepan()],
            'debit_maks_m3_hari'  => ['nullable', 'numeric', 'gt:0', 'max:100000000'],
            'penerima_laporan'    => ['nullable', 'string', 'max:300'],
            'aktif'               => ['nullable', 'boolean'],
            'catatan'             => ['nullable', 'string', 'max:2000'],
        ], [], [
            'water_sump_id' => 'kolam sumber', 'izin_nomor' => 'nomor persetujuan', 'izin_tanggal' => 'tanggal persetujuan',
            'izin_berlaku_sampai' => 'tanggal berakhir izin', 'uji_coba_sampai' => 'akhir masa uji coba',
            'slo_nomor' => 'nomor SLO', 'slo_tanggal' => 'tanggal SLO', 'debit_maks_m3_hari' => 'debit maksimum',
        ]);

        foreach (['izin_nomor', 'izin_penerbit', 'slo_nomor', 'badan_air', 'penerima_laporan', 'catatan'] as $k) {
            $data[$k] = filled($data[$k] ?? null) ? trim((string) $data[$k]) : null;
        }
        foreach (['izin_tanggal', 'izin_berlaku_sampai', 'uji_coba_sampai', 'slo_tanggal'] as $k) {
            $data[$k] = filled($data[$k] ?? null) ? LimbahB3::hari($data[$k])->toDateString() : null;
        }
        $data['water_sump_id'] = filled($data['water_sump_id'] ?? null) ? (int) $data['water_sump_id'] : null;
        $data['debit_maks_m3_hari'] = filled($data['debit_maks_m3_hari'] ?? null) ? (float) $data['debit_maks_m3_hari'] : null;
        $data['aktif'] = (bool) ($data['aktif'] ?? true);

        // Uji coba dan SLO hanya dikenal persetujuan teknis; izin lama punya masa berlaku sendiri.
        if ($data['jenis_izin'] === 'izin_lama') {
            $data['uji_coba_sampai'] = null;
            $data['slo_nomor'] = null;
            $data['slo_tanggal'] = null;
        }

        $salah = [];
        $mulai = $data['izin_tanggal'];
        foreach (['izin_berlaku_sampai' => 'Izin tidak dapat berakhir sebelum tanggal terbitnya.',
                  'uji_coba_sampai'     => 'Masa uji coba tidak dapat berakhir sebelum persetujuan teknis terbit.',
                  'slo_tanggal'         => 'SLO tidak dapat terbit sebelum persetujuan teknisnya.'] as $k => $pesan) {
            if ($data[$k] !== null && ($mulai === null || $data[$k] < $mulai)) {
                $salah[$k] = $mulai === null ? 'Isi nomor dan tanggal persetujuan lebih dulu.' : $pesan;
            }
        }
        if ($salah) throw ValidationException::withMessages($salah);

        return $data;
    }

    public function simpanTitik(Request $request)
    {
        abort_unless(AirLimbah::bolehKelola($request->user()), 403, 'Titik penaatan dikelola admin, KTT, atau petugas OHSE.');
        $data = $this->dataPenaatan($request);
        $isi = $request->validate([
            'titik_id'   => ['nullable', 'integer', new DalamPerusahaan('lingkungan_titiks')],
            'kode'       => ['nullable', 'required_without:titik_id', 'string', 'max:40'],
            'nama'       => ['nullable', 'required_without:titik_id', 'string', 'max:150'],
            'lokasi'     => ['nullable', 'string', 'max:200'],
            'lintang'    => ['nullable', 'numeric', 'between:-90,90', 'required_with:bujur'],
            'bujur'      => ['nullable', 'numeric', 'between:-180,180', 'required_with:lintang'],
            'isi_kepmen' => ['nullable', 'boolean'],
        ], [], ['titik_id' => 'titik pemantauan', 'kode' => 'kode titik', 'nama' => 'nama titik']);

        [$p, $pesan] = DB::transaction(function () use ($request, $data, $isi) {
            $tertaut = 0;
            if (filled($isi['titik_id'] ?? null)) {
                $t = LingkunganTitik::query()->findOrFail((int) $isi['titik_id']);
                if ($t->media !== 'air') {
                    throw ValidationException::withMessages(['titik_id' => "Titik {$t->kode} bermedia {$t->media}; titik penaatan air limbah harus bermedia air."]);
                }
                if (AirPenaatan::withoutGlobalScopes()->where('titik_id', $t->id)->exists()) {
                    throw ValidationException::withMessages(['titik_id' => "Titik {$t->kode} sudah menjadi titik penaatan."]);
                }
                if ($t->jenis !== 'penaatan') $t->update(['jenis' => 'penaatan']);
            } else {
                $kode = trim((string) $isi['kode']);
                if (LingkunganTitik::query()->where('kode', $kode)->exists()) {
                    throw ValidationException::withMessages(['kode' => "Kode titik {$kode} sudah dipakai titik pemantauan lain. Pilih titik itu dari daftar."]);
                }
                $t = LingkunganTitik::query()->create([
                    'company_id' => LimbahB3::perusahaanKini($request->user()),
                    'user_id'    => $request->user()?->id,
                    'kode'       => $kode,
                    'nama'       => trim((string) $isi['nama']),
                    'media'      => 'air',
                    'jenis'      => 'penaatan',
                    'lokasi'     => filled($isi['lokasi'] ?? null) ? trim((string) $isi['lokasi']) : null,
                    'lintang'    => filled($isi['lintang'] ?? null) ? (float) $isi['lintang'] : null,
                    'bujur'      => filled($isi['bujur'] ?? null) ? (float) $isi['bujur'] : null,
                    'aktif'      => true,
                ]);
                $tertaut = $t->tautkanHasilLama();
            }

            $this->kolamSeperusahaan($data['water_sump_id'], $t->company_id);
            $p = AirPenaatan::query()->create($data + [
                'titik_id' => $t->id, 'company_id' => $t->company_id, 'user_id' => $request->user()?->id,
            ]);
            $baku = ($isi['isi_kepmen'] ?? false) ? $this->isiKepmen($p) : 0;

            return [$p, "Titik penaatan {$t->kode} didaftarkan."
                .($baku > 0 ? " {$baku} baku mutu diisi dari ".AirLimbah::ACUAN_KEPMEN[$p->kegiatan].'.' : '')
                .($tertaut > 0 ? " {$tertaut} hasil uji lama dengan nama titik yang sama ikut ditautkan." : '')];
        });

        ActivityLog::write('Tambah titik penaatan air limbah', $p->label(), 'air');

        return back()->with('ok', $pesan);
    }

    public function ubahTitik(Request $request, AirPenaatan $penaatan)
    {
        abort_unless(AirLimbah::bolehKelola($request->user()), 403, 'Titik penaatan dikelola admin, KTT, atau petugas OHSE.');
        $data = $this->dataPenaatan($request);
        $this->kolamSeperusahaan($data['water_sump_id'], $penaatan->company_id);
        $penaatan->update($data);
        ActivityLog::write('Ubah titik penaatan air limbah', $penaatan->label(), 'air');

        return back()->with('ok', "Titik penaatan {$penaatan->kode()} diperbarui.");
    }

    /** Kolam sumber harus milik perusahaan titiknya, bukan sekadar terlihat oleh administrator. */
    private function kolamSeperusahaan(?int $kolam, ?int $perusahaan): void
    {
        if ($kolam === null) return;
        $milik = WaterSump::withoutGlobalScopes()->whereKey($kolam)->value('company_id');
        if ($perusahaan !== null && $milik !== null && (int) $milik !== $perusahaan) {
            throw ValidationException::withMessages(['water_sump_id' => 'Kolam itu milik perusahaan lain.']);
        }
    }

    /* ══════════════ baku mutu ══════════════ */

    public function simpanBaku(Request $request, AirPenaatan $penaatan)
    {
        abort_unless(AirLimbah::bolehKelola($request->user()), 403, 'Baku mutu titik penaatan dikelola admin, KTT, atau petugas OHSE.');
        $data = $request->validate([
            'parameter_id'       => ['required', 'integer', new DalamPerusahaan('lingkungan_parameters')],
            'kadar_min'          => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'kadar_maks'         => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'beban_maks_kg_hari' => ['nullable', 'numeric', 'gt:0', 'max:100000000'],
            'acuan'              => ['nullable', 'string', 'max:200'],
        ], [], ['parameter_id' => 'parameter', 'kadar_min' => 'kadar minimum', 'kadar_maks' => 'kadar maksimum', 'beban_maks_kg_hari' => 'beban maksimum']);

        $par = LingkunganParameter::query()->findOrFail((int) $data['parameter_id']);
        $min = filled($data['kadar_min'] ?? null) ? (float) $data['kadar_min'] : null;
        $maks = filled($data['kadar_maks'] ?? null) ? (float) $data['kadar_maks'] : null;
        $beban = filled($data['beban_maks_kg_hari'] ?? null) ? (float) $data['beban_maks_kg_hari'] : null;

        $salah = match (true) {
            $par->media !== 'air' => ['parameter_id' => "Parameter {$par->kode} bermedia {$par->media}, bukan air."],
            $par->company_id !== null && (int) $par->company_id !== (int) $penaatan->company_id
                => ['parameter_id' => "Parameter {$par->kode} milik perusahaan lain."],
            $min === null && $maks === null && $beban === null => ['kadar_maks' => 'Isi kadar minimum, kadar maksimum, atau beban maksimum.'],
            $min !== null && $maks !== null && $min > $maks => ['kadar_min' => 'Kadar minimum melebihi kadar maksimum.'],
            $beban !== null && !AirLimbah::bermassa($par->satuan) => ['beban_maks_kg_hari' => "Beban pencemaran hanya untuk parameter bersatuan mg/L; {$par->kode} bersatuan ".($par->satuan ?: 'kosong').'.'],
            default => null,
        };
        if ($salah) throw ValidationException::withMessages($salah);

        AirPenaatanBaku::query()->updateOrCreate(
            ['penaatan_id' => $penaatan->id, 'parameter_id' => $par->id],
            ['company_id' => $penaatan->company_id, 'kadar_min' => $min, 'kadar_maks' => $maks, 'beban_maks_kg_hari' => $beban,
             'acuan' => filled($data['acuan'] ?? null) ? trim((string) $data['acuan']) : null],
        );
        ActivityLog::write('Simpan baku mutu titik penaatan', $penaatan->label().' · '.$par->kode, 'air');

        return back()->with('ok', "Baku mutu {$par->kode} pada {$penaatan->kode()} tersimpan.");
    }

    public function hapusBaku(Request $request, AirPenaatanBaku $baku)
    {
        abort_unless(AirLimbah::bolehKelola($request->user()), 403, 'Baku mutu titik penaatan dikelola admin, KTT, atau petugas OHSE.');
        $label = $baku->penaatan?->label().' · '.$baku->parameter?->kode;
        $baku->delete();
        ActivityLog::write('Hapus baku mutu titik penaatan', $label, 'air');

        return back()->with('ok', 'Baku mutu dihapus.');
    }

    public function bakuKepmen(Request $request, AirPenaatan $penaatan)
    {
        abort_unless(AirLimbah::bolehKelola($request->user()), 403, 'Baku mutu titik penaatan dikelola admin, KTT, atau petugas OHSE.');
        $n = DB::transaction(fn () => $this->isiKepmen($penaatan));

        return back()->with('ok', $n > 0
            ? "{$n} baku mutu diisi dari ".AirLimbah::ACUAN_KEPMEN[$penaatan->kegiatan].'. Baris yang sudah ada tidak diubah.'
            : 'Seluruh parameter Lampiran sudah ada pada titik ini; tidak ada yang diubah.');
    }

    /**
     * Isi baku mutu dari Lampiran Kepmen sesuai kegiatan titik. Parameter
     * yang belum ada dibuat; baku yang sudah ada pada titik tidak diubah,
     * karena angka persetujuan teknis boleh lebih ketat daripada Lampiran.
     */
    private function isiKepmen(AirPenaatan $p): int
    {
        $n = 0;
        $acuan = AirLimbah::ACUAN_KEPMEN[$p->kegiatan] ?? 'Kepmen LH 113/2003';
        foreach (AirLimbah::BAKU_KEPMEN[$p->kegiatan] ?? [] as $kode => [$nama, $satuan, $min, $maks]) {
            /* Parameter perusahaan titik ini lebih dulu, lalu parameter bersama;
               tidak pernah parameter perusahaan lain, juga bagi administrator. */
            $par = LingkunganParameter::withoutGlobalScopes()->where('media', 'air')->whereRaw('UPPER(kode) = ?', [$kode])
                ->where(fn ($q) => $p->company_id === null
                    ? $q->whereNull('company_id')
                    : $q->where('company_id', $p->company_id)->orWhereNull('company_id'))
                ->orderByRaw('CASE WHEN company_id IS NULL THEN 1 ELSE 0 END')->orderBy('id')->first()
                ?? LingkunganParameter::query()->create([
                    'company_id' => $p->company_id, 'kode' => $kode, 'nama' => $nama, 'media' => 'air', 'satuan' => $satuan,
                    'batas_min' => $min, 'batas_maks' => $maks, 'acuan' => $acuan, 'aktif' => true,
                ]);
            $baku = AirPenaatanBaku::query()->firstOrCreate(
                ['penaatan_id' => $p->id, 'parameter_id' => $par->id],
                ['company_id' => $p->company_id, 'kadar_min' => $min, 'kadar_maks' => $maks, 'acuan' => $acuan],
            );
            if ($baku->wasRecentlyCreated) $n++;
        }

        return $n;
    }

    /* ══════════════ pelampauan ══════════════ */

    public function simpanPelampauan(Request $request)
    {
        abort_unless(AirLimbah::bolehKelola($request->user()), 403, 'Pelampauan dicatat admin, KTT, atau petugas OHSE.');
        $data = $this->dataPelampauan($request, true);
        $p = AirLimbah::titik(null, false)->firstWhere('id', (int) $data['penaatan_id']);
        abort_unless($p, 404);

        $temuan = $this->temukan($p, (string) $data['kunci']);
        if ($temuan === null) {
            throw ValidationException::withMessages(['kunci' => 'Data ini tidak (lagi) melampaui baku mutu atau belum disetujui.']);
        }
        if ($temuan['catatan'] !== null) {
            throw ValidationException::withMessages(['kunci' => 'Pelampauan ini sudah dicatat; ubah catatannya.']);
        }
        $this->periksaTanggalLapor($data, $temuan['tanggal']);

        $c = AirPelampauan::query()->create([
            'company_id' => $p->company_id, 'user_id' => $request->user()?->id, 'penaatan_id' => $p->id,
            'parameter_id' => $temuan['parameterId'], 'kunci' => $temuan['kunci'], 'jenis' => $temuan['jenis'],
            'tanggal' => $temuan['tanggal'], 'nilai' => $temuan['nilai'], 'batas' => $temuan['batas'], 'satuan' => $temuan['satuan'],
        ] + $this->isianPelampauan($data, $temuan['curahHujan']));
        ActivityLog::write('Catat pelampauan air limbah', $p->kode().' · '.$temuan['parameter'].' '.$c->tanggal->format('d-m-Y'), 'air');

        return back()->with('ok', "Pelampauan {$temuan['parameter']} {$temuan['tanggalLabel']} di {$p->kode()} dicatat.");
    }

    public function ubahPelampauan(Request $request, AirPelampauan $pelampauan)
    {
        abort_unless(AirLimbah::bolehKelola($request->user()), 403, 'Pelampauan dicatat admin, KTT, atau petugas OHSE.');
        $data = $this->dataPelampauan($request, false);
        $this->periksaTanggalLapor($data, $pelampauan->tanggal->toDateString());
        $pelampauan->update($this->isianPelampauan($data, $pelampauan->curah_hujan_mm));
        ActivityLog::write('Ubah catatan pelampauan air limbah', $pelampauan->penaatan?->kode().' · '.$pelampauan->tanggal->format('d-m-Y'), 'air');

        return back()->with('ok', 'Catatan pelampauan diperbarui.');
    }

    /** @return array<string,mixed> */
    private function dataPelampauan(Request $request, bool $baru): array
    {
        return $request->validate(($baru ? [
            'penaatan_id' => ['required', 'integer', new DalamPerusahaan('air_penaatans')],
            'kunci'       => ['required', 'string', 'max:60'],
        ] : []) + [
            'penyebab'        => ['required', Rule::in(array_keys(AirLimbah::PENYEBAB))],
            'curah_hujan_mm'  => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'uraian'          => ['required', 'string', 'min:10', 'max:3000'],
            'tindakan'        => ['required', 'string', 'min:10', 'max:3000'],
            'dilaporkan_pada' => ['nullable', 'date', new BukanMasaDepan()],
            'nomor_surat'     => ['nullable', 'string', 'max:120', 'required_with:dilaporkan_pada'],
        ], [], [
            'penaatan_id' => 'titik penaatan', 'curah_hujan_mm' => 'curah hujan', 'uraian' => 'kronologi',
            'tindakan' => 'penanggulangan', 'dilaporkan_pada' => 'tanggal lapor', 'nomor_surat' => 'nomor surat',
        ]);
    }

    /** @return array<string,mixed> */
    private function isianPelampauan(array $data, ?float $hujanData): array
    {
        return [
            'penyebab'        => $data['penyebab'],
            'curah_hujan_mm'  => filled($data['curah_hujan_mm'] ?? null) ? (float) $data['curah_hujan_mm'] : $hujanData,
            'uraian'          => trim((string) $data['uraian']),
            'tindakan'        => trim((string) $data['tindakan']),
            'dilaporkan_pada' => filled($data['dilaporkan_pada'] ?? null) ? LimbahB3::hari($data['dilaporkan_pada'])->toDateString() : null,
            'nomor_surat'     => filled($data['nomor_surat'] ?? null) ? trim((string) $data['nomor_surat']) : null,
        ];
    }

    private function periksaTanggalLapor(array $data, string $tanggal): void
    {
        if (filled($data['dilaporkan_pada'] ?? null) && LimbahB3::hari($data['dilaporkan_pada'])->toDateString() < $tanggal) {
            throw ValidationException::withMessages(['dilaporkan_pada' => 'Tanggal lapor tidak dapat mendahului tanggal pelampauan.']);
        }
    }

    /**
     * Temuan pelampauan menurut kuncinya, dihitung ulang dari data yang
     * sudah disetujui. Isian klien hanya menunjuk; nilai, batas, dan
     * tanggalnya selalu diambil dari data.
     *
     * @return array<string,mixed>|null
     */
    private function temukan(AirPenaatan $p, string $kunci): ?array
    {
        $bagian = explode(':', $kunci);
        $id = (int) ($bagian[1] ?? 0);
        $tanggal = match ($bagian[0]) {
            'lab', 'beban'    => LingkunganPantau::query()->whereKey($id)->where('titik_id', $p->titik_id)->first()?->tanggal,
            'harian', 'debit' => WaterLog::query()->whereKey($id)->where('water_sump_id', $p->water_sump_id)->first()?->tanggal,
            default           => null,
        };
        if ($tanggal === null) return null;

        $hari = $tanggal->toDateString();
        $data = AirLimbah::susun(collect([$p]), $hari, $hari, LimbahB3::hari(Waktu::kini())->toDateString());

        return collect($data['titik'][0]['temuan'] ?? [])->firstWhere('kunci', $kunci);
    }

    /* ══════════════ laporan triwulan ══════════════ */

    public function simpanLaporan(Request $request)
    {
        abort_unless(AirLimbah::bolehKelola($request->user()), 403, 'Laporan triwulan dicatat admin, KTT, atau petugas OHSE.');
        $data = $request->validate([
            'tahun'         => ['required', 'integer', 'min:2000', 'max:2100'],
            'triwulan'      => ['required', 'integer', 'between:1,4'],
            'tanggal_kirim' => ['required', 'date', new BukanMasaDepan()],
            'nomor'         => ['required', 'string', 'max:120'],
            'penerima'      => ['nullable', 'string', 'max:300'],
            'catatan'       => ['nullable', 'string', 'max:2000'],
        ], [], ['tanggal_kirim' => 'tanggal kirim', 'nomor' => 'nomor surat atau tanda terima']);

        $hari = LimbahB3::hari(Waktu::kini());
        [$tahun, $tw] = [(int) $data['tahun'], (int) $data['triwulan']];
        [$awal, $akhir] = AirLimbah::triwulan($tahun, $tw);
        $kirim = LimbahB3::hari($data['tanggal_kirim']);

        if (!$akhir->lt($hari)) {
            throw ValidationException::withMessages(['triwulan' => AirLimbah::namaTriwulan($tahun, $tw).' belum berakhir.']);
        }
        if ($kirim->lt($akhir)) {
            throw ValidationException::withMessages(['tanggal_kirim' => 'Laporan triwulan dikirim sesudah triwulannya berakhir ('.$akhir->format('d-m-Y').').']);
        }

        $perusahaan = LimbahB3::perusahaanKini($request->user());
        $ada = AirLaporan::query()->where('tahun', $tahun)->where('triwulan', $tw)
            ->when($perusahaan, fn ($q) => $q->where('company_id', $perusahaan), fn ($q) => $q->whereNull('company_id'))->exists();
        if ($ada) {
            throw ValidationException::withMessages(['triwulan' => 'Laporan '.AirLimbah::namaTriwulan($tahun, $tw).' sudah tercatat.']);
        }

        /* Administrator tanpa perusahaan terpilih melapor untuk baris tanpa
           perusahaan saja; laporan tidak boleh mencampur perusahaan. */
        $titik = AirLimbah::titik($perusahaan);
        if ($perusahaan === null) $titik = $titik->whereNull('company_id')->values();
        if ($titik->isEmpty()) {
            throw ValidationException::withMessages(['triwulan' => 'Belum ada titik penaatan aktif untuk dilaporkan.']);
        }
        $isi = AirLimbah::susun($titik, $awal->toDateString(), $akhir->toDateString(), $hari->toDateString(), $perusahaan);
        $belum = $isi['ringkas']['temuan'] - $isi['ringkas']['dicatat'];
        if ($belum > 0) {
            throw ValidationException::withMessages(['triwulan' => "Masih ada {$belum} pelampauan pada triwulan ini yang belum dicatat penyebab dan penanggulangannya."]);
        }

        $l = AirLaporan::query()->create([
            'company_id'    => $perusahaan,
            'user_id'       => $request->user()?->id,
            'tahun'         => $tahun,
            'triwulan'      => $tw,
            'tanggal_kirim' => $kirim->toDateString(),
            'nomor'         => trim((string) $data['nomor']),
            'penerima'      => filled($data['penerima'] ?? null) ? trim((string) $data['penerima']) : null,
            'catatan'       => filled($data['catatan'] ?? null) ? trim((string) $data['catatan']) : null,
            'ringkasan'     => AirLimbah::salinan($isi),
        ]);
        ActivityLog::write('Catat laporan triwulan air limbah', AirLimbah::namaTriwulan($tahun, $tw).' · '.$l->nomor, 'air');

        return back()->with('ok', 'Laporan '.AirLimbah::namaTriwulan($tahun, $tw).' tercatat beserta salinan ringkasannya.');
    }
}
