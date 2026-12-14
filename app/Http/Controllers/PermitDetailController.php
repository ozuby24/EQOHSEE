<?php

namespace App\Http\Controllers;

use App\Models\{ActivityLog, IzinAmbang, IzinAudit, IzinIsolasi, IzinJeda, IzinKerja, IzinPekerja, IzinPenerbit, IzinPerpanjangan, IzinSerahTerima, User};
use App\Support\{Alur, Izin};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Izin Kerja tahap A (Update 67): berkas satu izin, isolasi energi
 * (LOTO), pekerja di bawah izin, register isolasi, dan penerbit
 * berwenang.
 *
 * Aturan yang dijaga di sini, bukan di tampilan:
 * - Verifikasi nol energi oleh orang lain dari pemasang gembok.
 * - Gembok tidak dapat dilepas selama masih ada orang di dalam izin.
 * - Orang hanya dapat masuk ke izin yang sedang berlaku.
 * - Orang tidak dapat masuk ruang terbatas tanpa petugas jaga di luar,
 *   dan petugas jaga tidak dapat keluar selama masih ada orang di dalam.
 */
class PermitDetailController extends Controller
{
    /* ═══════════ berkas satu izin ═══════════ */

    public function detail(IzinKerja $izin)
    {
        $izin->load(['periksa', 'gas', 'penutup', 'isolasi', 'pekerja', 'jeda.penghenti', 'jeda.pelanjut',
            'perpanjangan.pengaju', 'perpanjangan.peninjau', 'serahTerima', 'audit']);
        $ambang = IzinAmbang::berlaku(IzinAmbang::all());
        $wewenang = IzinPenerbit::wewenang(auth()->user(), $izin->jenis);

        // Izin lain yang berbarengan di lokasi yang sama: bahan bagi
        // penerbit untuk menilai pekerjaan simultan (SIMOPS).
        $lain = IzinKerja::query()
            ->whereKeyNot($izin->id)
            ->where('lokasi', $izin->lokasi)
            ->whereNull('ditutup_pada')
            ->where('mulai', '<', $izin->selesai)
            ->where('selesai', '>', $izin->mulai)
            ->orderBy('mulai')->limit(10)->get()
            ->map(fn (IzinKerja $l) => [
                'id' => $l->id, 'nomor' => $l->nomor, 'jenis' => $l->jenis, 'status' => $l->status,
                'mulai' => $l->mulai?->format('d M H:i'), 'selesai' => $l->selesai?->format('d M H:i'),
                'bentrok' => Izin::bentrok($izin->jenis, $l->jenis),
                'alasan' => Izin::bentrok($izin->jenis, $l->jenis) ? Izin::alasanBentrok($izin->jenis, $l->jenis) : null,
                'url' => route('izin.detail', $l->id),
            ])->values();

        return Inertia::render('Izin/Detail', [
            'izin'     => $izin->toView($ambang),
            'wewenang' => $wewenang + ['modeKetat' => IzinPenerbit::modeKetat()],
            'simultan' => $lain,
            'isolasi'  => $izin->isolasi->map(fn (IzinIsolasi $i) => $i->toView())->values(),
            'pekerja'  => $izin->pekerja->map(fn (IzinPekerja $p) => $p->toView())->values(),
            'jeda'     => $izin->jeda->map(fn (IzinJeda $j) => $j->toView())->values(),
            'perpanjangan' => $izin->perpanjangan->map(fn (IzinPerpanjangan $x) => $x->toView() + [
                'bolehTinjau' => $x->status === IzinPerpanjangan::DIAJUKAN && $x->diajukan_oleh !== auth()->id()
                    && \App\Support\Alur::peninjau(auth()->user()),
            ])->values(),
            'serahTerima' => $izin->serahTerima->map(fn (IzinSerahTerima $x) => $x->toView())->values(),
            'audit'    => $izin->audit->map(fn (IzinAudit $x) => $x->toView())->values(),
            'bolehLanjut' => \App\Support\Alur::peninjau(auth()->user()) && $wewenang['boleh'],
            'ambang'   => $ambang,
            'opsi' => [
                'energi' => $this->opsi(Izin::JENIS_ENERGI),
                'metode' => $this->opsi(Izin::METODE_ISOLASI),
                'peran'  => $this->opsi(Izin::PERAN_PEKERJA),
                'batasUjiBawaan' => Izin::USIA_UJI_GAS_MENIT,
                'alasanJeda' => $this->opsi(Izin::ALASAN_JEDA),
                'butirAudit' => $this->opsi(Izin::BUTIR_AUDIT),
                'ambangAudit' => Izin::AMBANG_AUDIT,
                'perpanjanganMaksKali' => Izin::PERPANJANGAN_MAKS_KALI,
                'perpanjanganMaksJam' => Izin::PERPANJANGAN_MAKS_JAM,
            ],
            'tautan' => [
                'daftar'        => route('izin.daftar'),
                'isolasi'       => route('izin.isolasi'),
                'lembar'        => route('izin.lembar', $izin->id),
                'cek'           => $izin->token ? route('izin-publik.cek', $izin->token) : '',
                'keselamatan'   => route('izin.keselamatan', $izin->id),
                'isolasiSimpan' => route('izin.isolasi.simpan', $izin->id),
                'isolasiPasang' => route('izin.isolasi.pasang', ['isolasi' => '__ID__']),
                'isolasiVerifikasi' => route('izin.isolasi.verifikasi', ['isolasi' => '__ID__']),
                'isolasiLepas'  => route('izin.isolasi.lepas', ['isolasi' => '__ID__']),
                'isolasiHapus'  => route('izin.isolasi.hapus', ['isolasi' => '__ID__']),
                'masuk'         => route('izin.pekerja.masuk', $izin->id),
                'keluar'        => route('izin.pekerja.keluar', ['pekerja' => '__ID__']),
                'periksaUbah'   => route('izin.periksa.ubah', ['periksa' => '__ID__']),
                'gasSimpan'     => route('izin.gas.simpan', $izin->id),
                'ajukan'        => route('izin.ajukan', $izin->id),
                'terbitkan'     => route('izin.terbitkan', $izin->id),
                'tolak'         => route('izin.tolak', $izin->id),
                'tutup'         => route('izin.tutup', $izin->id),
                'hentikan'      => route('izin.hentikan', $izin->id),
                'lanjutkan'     => route('izin.lanjutkan', ['jeda' => '__ID__']),
                'perpanjang'    => route('izin.perpanjangan.ajukan', $izin->id),
                'tinjauPerpanjangan' => route('izin.perpanjangan.tinjau', ['perpanjangan' => '__ID__']),
                'serahTerima'   => route('izin.serah-terima', $izin->id),
                'auditSimpan'   => route('izin.audit.simpan', $izin->id),
                'audit'         => route('izin.audit'),
            ],
        ]);
    }

    /** Petugas jaga, rencana penyelamatan, dan penanda isolasi — selama izin masih draf. */
    public function simpanKeselamatan(Request $request, IzinKerja $izin)
    {
        if (!$izin->dapatDiubah()) {
            return back()->withErrors(['alur' => 'Izin yang sudah diajukan atau diterbitkan tidak dapat diubah.']);
        }

        $data = $request->validate([
            'perlu_isolasi'        => ['nullable', 'boolean'],
            'penjaga_siaga'        => ['nullable', 'string', 'max:150'],
            'rencana_penyelamatan' => ['nullable', 'string', 'max:3000'],
        ]);
        $data['perlu_isolasi'] = (bool) ($data['perlu_isolasi'] ?? false);

        $izin->update($data);

        return back()->with('ok', 'Pengaturan keselamatan izin tersimpan.');
    }

    /* ═══════════ isolasi energi ═══════════ */

    public function simpanIsolasi(Request $request, IzinKerja $izin)
    {
        if ($izin->sudahDitutup()) {
            return back()->withErrors(['isolasi' => 'Izin sudah ditutup.']);
        }

        $data = $request->validate([
            'peralatan'    => ['required', 'string', 'max:150'],
            'titik'        => ['required', 'string', 'max:150'],
            'jenis_energi' => ['required', Rule::in(array_keys(Izin::JENIS_ENERGI))],
            'metode'       => ['required', Rule::in(array_keys(Izin::METODE_ISOLASI))],
            'nomor_gembok' => ['nullable', 'string', 'max:40'],
            'nomor_tag'    => ['nullable', 'string', 'max:40'],
            'catatan'      => ['nullable', 'string', 'max:1000'],
        ]);

        $data['company_id'] = $izin->company_id;
        $data['izin_kerja_id'] = $izin->id;
        $data['urutan'] = (int) IzinIsolasi::query()->where('izin_kerja_id', $izin->id)->max('urutan') + 1;

        IzinIsolasi::create($data);
        ActivityLog::write('Tambah titik isolasi', $izin->nomor.' — '.$data['peralatan'], 'izin');

        return back()->with('ok', 'Titik isolasi ditambahkan sebagai rencana.');
    }

    public function pasangIsolasi(Request $request, IzinIsolasi $isolasi)
    {
        $oleh = $request->validate(['oleh' => ['required', 'string', 'max:150']])['oleh'];

        return $this->jalankan(fn () => $isolasi->pasang($oleh),
            'Pasang isolasi', $isolasi, 'Gembok tercatat terpasang. Lanjutkan dengan uji nol energi oleh orang lain.');
    }

    public function verifikasiIsolasi(Request $request, IzinIsolasi $isolasi)
    {
        $oleh = $request->validate(['oleh' => ['required', 'string', 'max:150']])['oleh'];

        return $this->jalankan(fn () => $isolasi->verifikasi($oleh),
            'Verifikasi isolasi', $isolasi, 'Nol energi terverifikasi.');
    }

    public function lepasIsolasi(Request $request, IzinIsolasi $isolasi)
    {
        $oleh = $request->validate(['oleh' => ['required', 'string', 'max:150']])['oleh'];

        $diDalam = IzinPekerja::query()->where('izin_kerja_id', $isolasi->izin_kerja_id)->whereNull('keluar_pada')->count();
        if ($diDalam > 0) {
            return back()->withErrors(['isolasi' => "Masih ada {$diDalam} orang tercatat di dalam izin. Gembok tidak boleh dilepas sebelum semuanya keluar."]);
        }

        return $this->jalankan(fn () => $isolasi->lepas($oleh),
            'Lepas isolasi', $isolasi, 'Gembok tercatat dilepas.');
    }

    public function hapusIsolasi(IzinIsolasi $isolasi)
    {
        if ($isolasi->keadaan() !== IzinIsolasi::RENCANA) {
            return back()->withErrors(['isolasi' => 'Titik yang sudah dipasang tidak dapat dihapus; lepas dan catat saja.']);
        }

        $isolasi->delete();

        return back()->with('ok', 'Rencana titik isolasi dihapus.');
    }

    /* ═══════════ pekerja di bawah izin ═══════════ */

    public function masuk(Request $request, IzinKerja $izin)
    {
        $data = $request->validate([
            'nama'           => ['required', 'string', 'max:150'],
            'nomor_induk'    => ['nullable', 'string', 'max:40'],
            'perusahaan'     => ['nullable', 'string', 'max:150'],
            'peran'          => ['required', Rule::in(array_keys(Izin::PERAN_PEKERJA))],
            'gembok_pribadi' => ['nullable', 'string', 'max:40'],
        ]);

        if (!$izin->sedangBerlaku()) {
            return back()->withErrors(['pekerja' => 'Orang hanya dapat masuk ke izin yang sudah diterbitkan, belum ditutup, dan sedang dalam masa berlakunya.']);
        }

        $izin->load('pekerja');

        $sudah = $izin->pekerjaDiDalam()->first(fn (IzinPekerja $p) => Izin::orangSama($p->nama, $data['nama']));
        if ($sudah) {
            return back()->withErrors(['pekerja' => $data['nama'].' sudah tercatat di dalam izin ini.']);
        }

        if ($data['peran'] === 'entrant' && $izin->perluPenjaga()
            && !$izin->pekerjaDiDalam()->contains(fn (IzinPekerja $p) => $p->peran === 'penjaga-siaga')) {
            return back()->withErrors(['pekerja' => 'Catat petugas jaga lubang masuk lebih dulu. Tidak ada yang boleh masuk ruang terbatas tanpa petugas jaga di luar.']);
        }

        IzinPekerja::create($data + [
            'company_id' => $izin->company_id, 'izin_kerja_id' => $izin->id,
            'masuk_pada' => now(), 'dicatat_oleh' => auth()->id(),
        ]);

        ActivityLog::write('Pekerja masuk izin', $izin->nomor.' — '.$data['nama'], 'izin');

        $jumlah = $izin->pekerjaDiDalam()->count() + 1;
        $pesan = $data['nama'].' tercatat masuk.';
        if ($izin->jumlah_pekerja && $jumlah > $izin->jumlah_pekerja) {
            $pesan .= " Sekarang {$jumlah} orang di dalam, melebihi {$izin->jumlah_pekerja} orang yang tertulis di izin.";
        }

        return back()->with('ok', $pesan);
    }

    public function keluar(IzinPekerja $pekerja)
    {
        if (!$pekerja->diDalam()) {
            return back()->withErrors(['pekerja' => 'Orang ini sudah tercatat keluar.']);
        }

        if ($pekerja->peran === 'penjaga-siaga') {
            $lain = IzinPekerja::query()->where('izin_kerja_id', $pekerja->izin_kerja_id)
                ->whereNull('keluar_pada')->whereKeyNot($pekerja->id)->get();

            $masihMasuk = $lain->contains(fn (IzinPekerja $p) => $p->peran === 'entrant');
            $adaPengganti = $lain->contains(fn (IzinPekerja $p) => $p->peran === 'penjaga-siaga');

            if ($masihMasuk && !$adaPengganti) {
                return back()->withErrors(['pekerja' => 'Masih ada orang di dalam ruang terbatas. Petugas jaga tidak boleh meninggalkan pos sebelum mereka keluar atau penggantinya tercatat.']);
            }
        }

        $pekerja->forceFill(['keluar_pada' => now()])->save();
        ActivityLog::write('Pekerja keluar izin', $pekerja->nama, 'izin');

        return back()->with('ok', $pekerja->nama.' tercatat keluar.');
    }

    /* ═══════════ register isolasi ═══════════ */

    public function isolasi(Request $request)
    {
        $kini = now();

        $baris = IzinIsolasi::query()->with('izin.pekerja')
            ->where(fn ($q) => $q->whereNull('dilepas_pada')->orWhere('dilepas_pada', '>=', $kini->copy()->subDays(30)))
            ->orderByRaw('dilepas_pada is null desc')->orderByDesc('id')->limit(300)->get();

        $isi = $baris->map(function (IzinIsolasi $i) use ($kini) {
            $izin = $i->izin;
            $tertinggal = $i->masihTerpasang() && $izin && ($izin->sudahDitutup() || $izin->keadaanWaktu($kini)['kelas'] === 'lewat');

            return $i->toView() + [
                'izinId' => $izin?->id, 'nomor' => $izin?->nomor, 'jenisIzin' => $izin?->jenis,
                'lokasi' => $izin?->lokasi, 'izinBerlaku' => (bool) $izin?->sedangBerlaku($kini),
                'orangDiDalam' => $izin ? $izin->pekerjaDiDalam()->count() : 0,
                'tertinggal' => $tertinggal,
                'url' => $izin ? route('izin.detail', $izin->id) : null,
            ];
        })->values();

        $aktif = $isi->filter(fn ($x) => in_array($x['keadaan'], [IzinIsolasi::TERPASANG, IzinIsolasi::TERVERIFIKASI], true));

        return Inertia::render('Izin/Isolasi', [
            'baris' => $isi,
            'ringkas' => [
                'terpasang'    => $aktif->count(),
                'belumVerifikasi' => $aktif->where('keadaan', IzinIsolasi::TERPASANG)->count(),
                'tertinggal'   => $aktif->where('tertinggal', true)->count(),
                'dilepas30'    => $isi->where('keadaan', IzinIsolasi::DILEPAS)->count(),
                'perEnergi'    => $aktif->groupBy('jenisEnergi')->map->count(),
            ],
            'opsi' => ['energi' => $this->opsi(Izin::JENIS_ENERGI)],
            'tautan' => ['daftar' => route('izin.daftar'), 'dasbor' => route('izin.index')],
        ]);
    }

    /* ═══════════ penerbit berwenang ═══════════ */

    public function penerbit(Request $request)
    {
        $kini = now();
        $daftar = IzinPenerbit::query()->with('user:id,name')->orderByDesc('aktif')->orderBy('berlaku_sampai')->get();

        $pengguna = User::query()
            ->when(!auth()->user()?->isAdmin(), fn ($q) => $q->where('company_id', auth()->user()?->company_id))
            ->orderBy('name')->limit(500)->get(['id', 'name'])
            ->map(fn (User $u) => ['nilai' => (string) $u->id, 'label' => $u->name])->values();

        return Inertia::render('Izin/Penerbit', [
            'penerbit' => $daftar->map(fn (IzinPenerbit $p) => $p->toView($kini))->values(),
            'modeKetat' => IzinPenerbit::modeKetat(),
            'saya' => IzinPenerbit::query()->where('user_id', auth()->id())->first()?->toView($kini),
            'bolehKelola' => Alur::peninjau(auth()->user()),
            'opsi' => [
                'jenis' => Izin::JENIS,
                'pengguna' => $pengguna,
            ],
            'tautan' => [
                'simpan' => route('izin.penerbit.simpan'),
                'hapus'  => route('izin.penerbit.hapus', ['penerbit' => '__ID__']),
                'daftar' => route('izin.daftar'),
            ],
        ]);
    }

    public function simpanPenerbit(Request $request)
    {
        // Wewenang menerbitkan izin ditetapkan oleh KTT atau admin.
        abort_unless(Alur::peninjau(auth()->user()), 403);

        $data = $request->validate([
            'user_id'        => ['required', 'integer', 'exists:users,id'],
            'jenis'          => ['nullable', 'array'],
            'jenis.*'        => [Rule::in(Izin::JENIS)],
            'dasar'          => ['nullable', 'string', 'max:200'],
            'berlaku_sampai' => ['nullable', 'date'],
            'aktif'          => ['nullable', 'boolean'],
            'catatan'        => ['nullable', 'string', 'max:1000'],
        ]);

        $u = User::query()->findOrFail($data['user_id']);
        if (!auth()->user()?->isAdmin() && $u->company_id !== auth()->user()?->company_id) {
            abort(403);
        }

        $data['jenis'] = array_values(array_unique($data['jenis'] ?? []));
        $data['aktif'] = (bool) ($data['aktif'] ?? true);

        IzinPenerbit::updateOrCreate(
            ['company_id' => $u->company_id, 'user_id' => $u->id],
            $data + ['company_id' => $u->company_id],
        );

        ActivityLog::write('Tetapkan penerbit izin', $u->name, 'izin');

        return back()->with('ok', $u->name.' tercatat sebagai penerbit izin berwenang.');
    }

    public function hapusPenerbit(IzinPenerbit $penerbit)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);

        $penerbit->delete();

        return back()->with('ok', 'Penerbit dihapus dari daftar.');
    }

    /* ═══════════ perkakas ═══════════ */

    private function jalankan(callable $aksi, string $peristiwa, IzinIsolasi $i, string $pesan)
    {
        try {
            $aksi();
        } catch (\RuntimeException $e) {
            return back()->withErrors(['isolasi' => $e->getMessage()]);
        }

        ActivityLog::write($peristiwa, $i->peralatan.' · '.$i->titik, 'izin');

        return back()->with('ok', $pesan);
    }

    /** @param array<string,string> $peta */
    private function opsi(array $peta): array
    {
        return collect($peta)->map(fn ($label, $nilai) => ['nilai' => $nilai, 'label' => $label])->values()->all();
    }
}
