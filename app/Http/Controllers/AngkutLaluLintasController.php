<?php

namespace App\Http\Controllers;

use App\Models\{ActivityLog, AngkutAlat, AngkutJalan, AngkutJalanInspeksi, AngkutPapan, AngkutPelanggaran, AngkutSurvei, AngkutSurveiUkur, Company};
use App\Models\Miners\{Pekerja, Pelanggaran};
use App\Rules\{BukanMasaDepan, DalamPerusahaan};
use App\Support\{Alur, LaluLintas, PeringatanLaluLintas, Waktu};
use App\Support\Miners\RiwayatKaryawan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Angkutan tahap C (Update 78): lalu lintas tambang.
 *
 * Survei kecepatan per ruas (V85 terhadap batas), pelanggaran lalu
 * lintas dengan saran tindakan yang naik untuk pelanggar berulang,
 * pengajuan ke Riwayat Karyawan (Miners), dan papan status jalan untuk
 * layar pos yang dibuka tanpa masuk.
 */
class AngkutLaluLintasController extends Controller
{
    /* ═══════════ survei kecepatan ═══════════ */

    public function kecepatan()
    {
        $kini = Waktu::kini();
        $batas30 = $kini->copy()->subDays(LaluLintas::SURVEI_MAKS_HARI);
        $jalan = AngkutJalan::query()->where('aktif', true)->orderBy('kode')->get();
        // Jam setempat: waktu survei disimpan sebagai jam setempat (JamSetempat).
        $survei = AngkutSurvei::query()->with(['jalan', 'ukur.alat'])
            ->where('waktu', '>=', $kini->copy()->subDays(LaluLintas::JENDELA_HARI))
            ->orderByDesc('waktu')->orderByDesc('id')->get();
        $terakhir = $survei->unique('angkut_jalan_id')->keyBy('angkut_jalan_id');
        $baru = $survei->filter(fn (AngkutSurvei $s) => $s->waktu->gte($batas30));
        $jumlah = $baru->sum('jumlah');

        $ruas = $jalan->map(function (AngkutJalan $j) use ($terakhir, $batas30) {
            $s = $terakhir->get($j->id);

            return [
                'id' => $j->id, 'kode' => $j->kode, 'nama' => $j->nama, 'status' => $j->status, 'batas' => $j->batas_kecepatan_kmh,
                'survei' => $s ? [
                    'waktu' => $s->waktu?->format('d M H:i'), 'batas' => $s->batas_kmh, 'v85' => $s->v85_kmh, 'rata' => $s->rata_kmh,
                    'maks' => $s->maks_kmh, 'jumlah' => $s->jumlah, 'persenLebih' => $s->persenLebih(), 'usang' => $s->waktu->lt($batas30),
                ] : null,
            ];
        })->values();

        return Inertia::render('Angkutan/Kecepatan', [
            'judul' => 'Survei Kecepatan',
            'subjudul' => 'Kecepatan nyata unit di tiap ruas, dinilai dengan V85 terhadap batas kecepatan ruasnya.',
            'ruas' => $ruas,
            'survei' => $survei->take(40)->map(fn (AngkutSurvei $s) => $s->toView())->values(),
            'ringkas' => [
                'survei' => $baru->count(), 'pembacaan' => $jumlah,
                'persenLebih' => $jumlah ? (int) round($baru->sum('jumlah_lebih') / $jumlah * 100) : null,
                'v85Lebih' => $ruas->filter(fn ($r) => $r['survei'] && !$r['survei']['usang'] && $r['survei']['v85'] > $r['survei']['batas'])->count(),
                'belum' => $ruas->filter(fn ($r) => $r['batas'] && $r['status'] !== 'tutup' && (!$r['survei'] || $r['survei']['usang']))->count(),
            ],
            'tren' => $this->trenMingguan($survei, $kini, fn (Collection $g) => [
                'jumlah' => $g->sum('jumlah'), 'lebih' => $g->sum('jumlah_lebih'),
                'persen' => $g->sum('jumlah') ? (int) round($g->sum('jumlah_lebih') / $g->sum('jumlah') * 100) : null,
            ]),
            'alerts' => PeringatanLaluLintas::susun(),
            'alat' => $this->alat(),
            'namaPekerja' => $this->namaPekerja(),
            'opsi' => $this->opsi($kini),
            'tautan' => $this->tautan(),
        ]);
    }

    public function simpanSurvei(Request $request)
    {
        $data = $request->validate([
            'angkut_jalan_id' => ['required', new DalamPerusahaan('angkut_jalans')],
            'waktu' => ['required', 'date', new BukanMasaDepan()],
            'petugas' => ['required', 'string', 'max:120'],
            'alat' => ['required', Rule::in(array_keys(LaluLintas::ALAT))],
            'lokasi' => ['nullable', 'string', 'max:150'],
            'cuaca' => ['nullable', 'string', 'max:60'],
            'batas_kmh' => ['nullable', 'integer', 'min:5', 'max:80'],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'catat_pelanggaran' => ['nullable', 'boolean'],
            'ukur' => ['required', 'array', 'min:1', 'max:300'],
            'ukur.*.kecepatan_kmh' => ['required', 'numeric', 'min:1', 'max:150'],
            'ukur.*.angkut_alat_id' => ['nullable', new DalamPerusahaan('angkut_alats')],
            'ukur.*.unit' => ['nullable', 'string', 'max:40'],
            'ukur.*.muatan' => ['nullable', Rule::in(array_keys(LaluLintas::MUATAN))],
            'ukur.*.nama' => ['nullable', 'string', 'max:150'],
        ], [
            'ukur.required' => 'Masukkan paling sedikit satu pembacaan kecepatan.',
            'ukur.*.kecepatan_kmh.required' => 'Setiap baris pembacaan perlu angka kecepatan.',
        ]);

        $j = AngkutJalan::query()->findOrFail($data['angkut_jalan_id']);
        $batas = (int) ($data['batas_kmh'] ?? $j->batas_kecepatan_kmh ?? 0);
        if ($batas <= 0) {
            return back()->withErrors(['batas_kmh' => "Ruas {$j->kode} belum punya batas kecepatan. Isi batas yang berlaku saat survei."]);
        }

        $waktu = Waktu::isian($data['waktu']);
        $stat = LaluLintas::statistik(array_map(fn ($u) => (float) $u['kecepatan_kmh'], $data['ukur']), $batas);
        $s = AngkutSurvei::create([
            'company_id' => $j->company_id, 'user_id' => auth()->id(), 'angkut_jalan_id' => $j->id, 'waktu' => $waktu,
            'petugas' => $data['petugas'], 'alat' => $data['alat'], 'lokasi' => $data['lokasi'] ?? null, 'cuaca' => $data['cuaca'] ?? null,
            'batas_kmh' => $batas, 'jumlah' => $stat['jumlah'], 'rata_kmh' => $stat['rata'], 'v85_kmh' => $stat['v85'],
            'maks_kmh' => $stat['maks'], 'jumlah_lebih' => $stat['lebih'], 'catatan' => $data['catatan'] ?? null,
        ]);

        $catat = (bool) ($data['catat_pelanggaran'] ?? true);
        $dicatat = 0;
        foreach ($data['ukur'] as $u) {
            $nama = trim((string) ($u['nama'] ?? ''));
            $pekerja = $nama !== '' ? $this->cocokkanPekerja($nama) : null;
            $baris = AngkutSurveiUkur::create([
                'company_id' => $j->company_id, 'angkut_survei_id' => $s->id, 'angkut_alat_id' => $u['angkut_alat_id'] ?? null,
                'unit' => filled($u['unit'] ?? null) ? trim($u['unit']) : null, 'muatan' => $u['muatan'] ?? null,
                'kecepatan_kmh' => (float) $u['kecepatan_kmh'], 'nama' => $nama !== '' ? $nama : null, 'mnr_pekerja_id' => $pekerja?->id,
            ]);

            $tingkat = LaluLintas::tingkatKecepatan((float) $u['kecepatan_kmh'], $batas);
            if (!$catat || $tingkat === null || $nama === '') continue;

            $namaTetap = $pekerja?->nama ?? $nama;
            [$kunci, $sebelum, $saran] = $this->saranUntuk($namaTetap, $tingkat, $waktu);
            AngkutPelanggaran::create([
                'company_id' => $j->company_id, 'user_id' => auth()->id(), 'waktu' => $waktu, 'angkut_jalan_id' => $j->id,
                'angkut_survei_ukur_id' => $baris->id, 'angkut_alat_id' => $baris->angkut_alat_id, 'mnr_pekerja_id' => $pekerja?->id,
                'nama' => $namaTetap, 'kunci' => $kunci, 'jenis' => 'kecepatan', 'kecepatan_kmh' => $baris->kecepatan_kmh,
                'batas_kmh' => $batas, 'tingkat' => $tingkat, 'tindakan' => $saran, 'tindakan_saran' => $saran, 'sebelumnya' => $sebelum,
                'sumber' => 'survei', 'lokasi' => $data['lokasi'] ?? null, 'pencatat' => $data['petugas'],
            ]);
            $dicatat++;
        }
        ActivityLog::write('Survei kecepatan', "{$j->kode}: {$stat['jumlah']} pembacaan, V85 {$stat['v85']}", 'angkutan');

        return back()->with('ok', "Survei {$j->kode} tersimpan: {$stat['jumlah']} pembacaan, V85 ".str_replace('.', ',', (string) $stat['v85'])
            .' km/jam, '.$stat['lebih'].' di atas batas.'.($dicatat ? " {$dicatat} pelanggaran dicatat untuk pengemudi yang namanya diisi." : ''));
    }

    public function hapusSurvei(AngkutSurvei $survei)
    {
        $survei->delete();
        ActivityLog::write('Hapus survei kecepatan', (string) $survei->jalan?->kode, 'angkutan');

        return back()->with('ok', 'Survei dihapus. Pelanggaran yang dicatat darinya tetap tersimpan.');
    }

    /* ═══════════ pelanggaran ═══════════ */

    public function pelanggaran()
    {
        $kini = Waktu::kini();
        $u = auth()->user();
        $semua = AngkutPelanggaran::query()->with(['jalan', 'alat', 'catatanMiners', 'pekerja'])
            ->where('waktu', '>=', $kini->copy()->subDays(LaluLintas::JENDELA_HARI))
            ->orderByDesc('waktu')->orderByDesc('id')->get();
        $tigaPuluh = $semua->filter(fn (AngkutPelanggaran $x) => $x->waktu->gte($kini->copy()->subDays(30)));
        $berulang = $semua->groupBy('kunci')->filter(fn (Collection $g) => $g->count() >= LaluLintas::BERULANG);

        $perJam = array_fill(0, 24, 0);
        foreach ($semua as $x) $perJam[(int) $x->waktu->format('G')]++;

        return Inertia::render('Angkutan/Pelanggaran', [
            'judul' => 'Pelanggaran Lalu Lintas',
            'subjudul' => 'Pelanggaran lalu lintas tambang, saran tindakan untuk pelanggar berulang, dan pengajuan ke Riwayat Karyawan.',
            'pelanggaran' => $semua->map(fn (AngkutPelanggaran $x) => $x->toView() + [
                'bolehAjukan' => $x->pekerja !== null && $x->mnr_pelanggaran_id === null && RiwayatKaryawan::bolehKelola($x->pekerja, $u),
            ])->values(),
            'ringkas' => [
                'jumlah' => $tigaPuluh->count(), 'berat' => $tigaPuluh->where('tingkat', 'berat')->count(),
                'kecepatan' => $tigaPuluh->where('jenis', 'kecepatan')->count(), 'berulang' => $berulang->count(),
                'keMiners' => $semua->whereNotNull('mnr_pelanggaran_id')->count(),
                'belumMiners' => $semua->where('tingkat', 'berat')->whereNotNull('mnr_pekerja_id')->whereNull('mnr_pelanggaran_id')->count(),
            ],
            'grafik' => [
                'jenis' => $semua->countBy('jenis')->sortDesc()->map(fn ($n, $k) => ['teks' => LaluLintas::JENIS[$k][0] ?? $k, 'n' => $n])->values(),
                'perJam' => $perJam,
                'tren' => $this->trenMingguan($semua, $kini, fn (Collection $g) => [
                    'ringan' => $g->where('tingkat', 'ringan')->count(), 'sedang' => $g->where('tingkat', 'sedang')->count(),
                    'berat' => $g->where('tingkat', 'berat')->count(),
                ]),
                'berulang' => $berulang->map(fn (Collection $g) => [
                    'nama' => $g->first()->nama, 'n' => $g->count(), 'berat' => $g->where('tingkat', 'berat')->count(),
                    'terakhir' => $g->first()->waktu?->format('d M'),
                ])->sortByDesc('n')->values()->take(8),
            ],
            'riwayatNama' => $semua->groupBy('kunci')->map(fn (Collection $g) => $g->map(fn (AngkutPelanggaran $x) => $x->waktu->format('Y-m-d\TH:i'))->values()),
            'alerts' => PeringatanLaluLintas::susun(),
            'jalan' => AngkutJalan::query()->where('aktif', true)->orderBy('kode')->get()
                ->map(fn (AngkutJalan $j) => ['id' => $j->id, 'kode' => $j->kode, 'nama' => $j->nama, 'batas' => $j->batas_kecepatan_kmh])->values(),
            'alat' => $this->alat(),
            'namaPekerja' => $this->namaPekerja(),
            'opsi' => $this->opsi($kini),
            'tautan' => $this->tautan(),
        ]);
    }

    public function simpanPelanggaran(Request $request)
    {
        $data = $request->validate([
            'waktu' => ['required', 'date', new BukanMasaDepan()],
            'nama' => ['required', 'string', 'max:150'],
            'angkut_alat_id' => ['nullable', new DalamPerusahaan('angkut_alats')],
            'angkut_jalan_id' => ['nullable', new DalamPerusahaan('angkut_jalans')],
            'jenis' => ['required', Rule::in(array_keys(LaluLintas::JENIS))],
            'kecepatan_kmh' => ['nullable', 'required_if:jenis,kecepatan', 'numeric', 'min:1', 'max:150'],
            'batas_kmh' => ['nullable', 'integer', 'min:5', 'max:80'],
            'tingkat' => ['nullable', Rule::in(array_keys(LaluLintas::TINGKAT))],
            'sumber' => ['required', Rule::in(array_keys(LaluLintas::SUMBER))],
            'tindakan' => ['required', Rule::in(LaluLintas::TINDAKAN)],
            'lokasi' => ['nullable', 'string', 'max:150'],
            'pencatat' => ['required', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ], ['kecepatan_kmh.required_if' => 'Isi kecepatan terukur untuk pelanggaran batas kecepatan.']);

        $jalan = filled($data['angkut_jalan_id'] ?? null) ? AngkutJalan::query()->find($data['angkut_jalan_id']) : null;
        $waktu = Waktu::isian($data['waktu']);
        $kecepatan = null;
        $batas = null;

        if ($data['jenis'] === 'kecepatan') {
            $batas = (int) ($data['batas_kmh'] ?? $jalan?->batas_kecepatan_kmh ?? 0);
            if ($batas <= 0) return back()->withErrors(['batas_kmh' => 'Isi batas kecepatan yang berlaku di tempat itu.']);
            $kecepatan = (float) $data['kecepatan_kmh'];
            $tingkat = LaluLintas::tingkatKecepatan($kecepatan, $batas);
            if ($tingkat === null) {
                return back()->withErrors(['kecepatan_kmh' => 'Kecepatan ini masih dalam toleransi alat ukur (batas + '.LaluLintas::TOLERANSI_KMH.' km/jam), jadi bukan pelanggaran.']);
            }
        } else {
            $minimum = LaluLintas::JENIS[$data['jenis']][1];
            $tingkat = $data['tingkat'] ?? $minimum;
            if (LaluLintas::urutanTingkat($tingkat) < LaluLintas::urutanTingkat($minimum)) {
                return back()->withErrors(['tingkat' => LaluLintas::JENIS[$data['jenis']][0].' paling ringan bertingkat '.mb_strtolower(LaluLintas::TINGKAT[$minimum]).'.']);
            }
        }

        $pekerja = $this->cocokkanPekerja($data['nama']);
        $nama = $pekerja?->nama ?? trim($data['nama']);
        [$kunci, $sebelum, $saran] = $this->saranUntuk($nama, $tingkat, $waktu);
        if (LaluLintas::berat($data['tindakan']) < LaluLintas::berat($saran) && blank($data['catatan'] ?? null)) {
            return back()->withErrors(['catatan' => 'Tindakan lebih ringan dari saran ('.LaluLintas::labelTindakan($saran).'). Tuliskan alasannya di catatan.']);
        }

        $x = AngkutPelanggaran::create([
            'user_id' => auth()->id(), 'waktu' => $waktu, 'angkut_jalan_id' => $jalan?->id, 'angkut_alat_id' => $data['angkut_alat_id'] ?? null,
            'mnr_pekerja_id' => $pekerja?->id, 'nama' => $nama, 'kunci' => $kunci, 'jenis' => $data['jenis'],
            'kecepatan_kmh' => $kecepatan, 'batas_kmh' => $batas, 'tingkat' => $tingkat, 'tindakan' => $data['tindakan'],
            'tindakan_saran' => $saran, 'sebelumnya' => $sebelum, 'sumber' => $data['sumber'], 'lokasi' => $data['lokasi'] ?? null,
            'pencatat' => $data['pencatat'], 'catatan' => $data['catatan'] ?? null,
        ] + ($jalan ? ['company_id' => $jalan->company_id] : []));
        ActivityLog::write('Catat pelanggaran lalu lintas', "{$nama} ({$data['jenis']})", 'angkutan');

        $ke = $sebelum + 1;

        return back()->with('ok', "Pelanggaran {$nama} tercatat, tingkat {$tingkat}".($sebelum ? ", pelanggaran ke-{$ke} dalam ".LaluLintas::JENDELA_HARI.' hari' : '').'.'
            .($pekerja ? '' : ' Nama ini tidak cocok dengan satu pekerja di Miners, jadi belum dapat diajukan ke Riwayat Karyawan.'));
    }

    public function hapusPelanggaran(AngkutPelanggaran $pelanggaran)
    {
        $pelanggaran->delete();
        ActivityLog::write('Hapus pelanggaran lalu lintas', $pelanggaran->nama, 'angkutan');

        return back()->with('ok', 'Pelanggaran dihapus. Catatan yang sudah diajukan ke Riwayat Karyawan tidak ikut terhapus.');
    }

    /** Ajukan ke Riwayat Karyawan (Miners), kategori lalu lintas. */
    public function ajukanMiners(AngkutPelanggaran $pelanggaran)
    {
        $u = auth()->user();
        $pekerja = $pelanggaran->mnr_pekerja_id ? Pekerja::query()->find($pelanggaran->mnr_pekerja_id) : null;
        if (!$pekerja) {
            return back()->withErrors(['miners' => 'Pelanggar belum terhubung ke data pekerja Miners. Pastikan namanya sama dengan nama di Miners.']);
        }
        if ($pelanggaran->mnr_pelanggaran_id) {
            return back()->withErrors(['miners' => 'Pelanggaran ini sudah diajukan ke Riwayat Karyawan.']);
        }
        if (!RiwayatKaryawan::bolehKelola($pekerja, $u)) {
            return back()->withErrors(['miners' => 'Pengajuan ke Riwayat Karyawan hanya oleh OHSE perusahaan pemilik data pekerja atau pengelola Miners.']);
        }

        $lokasi = $pelanggaran->jalan?->kode ?? $pelanggaran->lokasi;
        $c = new Pelanggaran([
            'company_id' => $pekerja->company_id, 'pekerja_id' => $pekerja->id,
            'tanggal' => $pelanggaran->waktu->toDateString(), 'kategori' => 'lalu_lintas', 'tingkat' => $pelanggaran->tingkat,
            'sanksi' => array_key_exists($pelanggaran->tindakan, Pelanggaran::SANKSI) ? $pelanggaran->tindakan : 'lainnya',
            'uraian' => mb_strimwidth($pelanggaran->uraian(), 0, 2000), 'lokasi' => $lokasi ? mb_strimwidth($lokasi, 0, 150) : null,
            'no_dokumen' => 'ANGKUT-PL-'.$pelanggaran->id, 'status' => RiwayatKaryawan::statusAwal($u), 'dibuat_oleh' => $u?->id,
        ]);
        if ($c->status === Pelanggaran::DIVERIFIKASI) {
            $c->forceFill(['diverifikasi_oleh' => $u->id, 'diverifikasi_pada' => now()]);
        }
        $c->save();
        $pelanggaran->update(['mnr_pelanggaran_id' => $c->id]);
        ActivityLog::write('Ajukan pelanggaran lalu lintas ke Riwayat Karyawan', $pekerja->nama, 'angkutan');

        return back()->with('ok', $c->status === Pelanggaran::DIVERIFIKASI
            ? "Tercatat dan terverifikasi di Riwayat Karyawan {$pekerja->nama}."
            : "Diajukan ke Riwayat Karyawan {$pekerja->nama}; menunggu verifikasi OHSE.");
    }

    /* ═══════════ papan status jalan ═══════════ */

    public function papan()
    {
        return Inertia::render('Angkutan/Papan', [
            'judul' => 'Papan Status Jalan',
            'subjudul' => 'Layar di pos, dispatch, atau ruang kendali yang menampilkan status setiap ruas jalan. Dibuka tanpa masuk lewat alamat acak dan QR.',
            'papan' => AngkutPapan::query()->orderBy('nama')->get()->map(fn (AngkutPapan $p) => [
                'id' => $p->id, 'nama' => $p->nama, 'aktif' => $p->aktif, 'url' => route('jalan-publik.papan', $p->token),
            ])->values(),
            'bolehKelola' => Alur::peninjau(auth()->user()),
            'tautan' => $this->tautan(),
        ]);
    }

    public function simpanPapan(Request $request)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);
        AngkutPapan::create($request->validate(['nama' => ['required', 'string', 'max:120']]) + ['aktif' => true]);

        return back()->with('ok', 'Papan status jalan dibuat.');
    }

    public function ubahPapan(Request $request, AngkutPapan $papan)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);
        $papan->update($request->validate(['aktif' => ['required', 'boolean']]));

        return back()->with('ok', $papan->aktif ? 'Papan diaktifkan.' : 'Papan dinonaktifkan; alamatnya tidak lagi terbuka.');
    }

    public function hapusPapan(AngkutPapan $papan)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);
        $papan->delete();

        return back()->with('ok', 'Papan dihapus; alamat QR-nya mati.');
    }

    /** Halaman publik: status setiap ruas aktif, yang ditutup dan dibatasi di atas. */
    public function papanPublik(string $token)
    {
        $p = AngkutPapan::withoutGlobalScopes()->where('token', $token)->where('aktif', true)->first();
        abort_unless($p, 404);

        $cid = $p->company_id;
        $c = Company::query()->find($cid);
        $kini = Waktu::kini();
        $jalan = AngkutJalan::withoutGlobalScopes()->where('company_id', $cid)->where('aktif', true)->orderBy('kode')->get();
        $ids = $jalan->pluck('id');
        $inspeksi = AngkutJalanInspeksi::withoutGlobalScopes()->whereIn('angkut_jalan_id', $ids)
            ->orderByDesc('waktu')->get(['angkut_jalan_id', 'waktu'])->unique('angkut_jalan_id')->keyBy('angkut_jalan_id');
        $survei = AngkutSurvei::withoutGlobalScopes()->whereIn('angkut_jalan_id', $ids)
            ->where('waktu', '>=', $kini->copy()->subDays(LaluLintas::SURVEI_MAKS_HARI))
            ->orderByDesc('waktu')->get(['angkut_jalan_id', 'waktu', 'v85_kmh', 'batas_kmh'])->unique('angkut_jalan_id')->keyBy('angkut_jalan_id');
        $urut = ['tutup' => 0, 'terbatas' => 1, 'buka' => 2];

        $baris = $jalan->map(fn (AngkutJalan $j) => [
            'kode' => $j->kode, 'nama' => $j->nama, 'status' => $j->status,
            'alasan' => $j->status !== 'buka' ? $j->status_alasan : null, 'sejak' => $j->status_sejak?->format('d M H:i'),
            'batas' => $j->batas_kecepatan_kmh, 'inspeksi' => $inspeksi->get($j->id)?->waktu?->format('d M H:i'),
            'v85' => $survei->get($j->id)?->v85_kmh,
        ])->sortBy(fn ($b) => ($urut[$b['status']] ?? 3).'-'.$b['kode'])->values();

        return Inertia::render('Angkutan/PapanPublik', [
            'papan' => ['nama' => $p->nama, 'perusahaan' => $c?->nama_pendek ?: $c?->name],
            'baris' => $baris,
            'diperbarui' => $kini->format('H:i'),
        ]);
    }

    /* ═══════════ bantu ═══════════ */

    /**
     * Pekerja Miners yang namanya persis sama, tanpa beda huruf besar-kecil.
     * Null bila tidak ada atau lebih dari satu: menghubungkan ke orang yang
     * salah lebih buruk daripada tidak menghubungkan.
     */
    private function cocokkanPekerja(string $nama): ?Pekerja
    {
        $kunci = LaluLintas::kunci($nama);
        if ($kunci === '') return null;
        $calon = Pekerja::query()->whereRaw('LOWER(nama) = ?', [$kunci])->limit(2)->get();

        return $calon->count() === 1 ? $calon->first() : null;
    }

    /** @return array{0:string,1:int,2:string} kunci, jumlah pelanggaran sebelumnya, saran tindakan */
    private function saranUntuk(string $nama, string $tingkat, Carbon $waktu): array
    {
        $kunci = LaluLintas::kunci($nama);
        $sebelum = AngkutPelanggaran::query()->where('kunci', $kunci)
            ->where('waktu', '>=', $waktu->copy()->subDays(LaluLintas::JENDELA_HARI))->where('waktu', '<=', $waktu)->count();

        return [$kunci, $sebelum, LaluLintas::saran($tingkat, $sebelum)];
    }

    /**
     * Dua belas minggu terakhir, dari Senin.
     *
     * @param  Collection<int,AngkutSurvei|AngkutPelanggaran>  $baris
     */
    private function trenMingguan(Collection $baris, Carbon $kini, \Closure $isi): array
    {
        $awal = $kini->copy()->startOfWeek(Carbon::MONDAY)->subWeeks(11);
        $hasil = [];
        for ($i = 0; $i < 12; $i++) {
            $dari = $awal->copy()->addWeeks($i);
            $sampai = $dari->copy()->addWeek();
            $g = $baris->filter(fn ($x) => $x->waktu->gte($dari) && $x->waktu->lt($sampai));
            $hasil[] = ['label' => $dari->format('d M')] + $isi($g);
        }

        return $hasil;
    }

    private function alat(): array
    {
        return AngkutAlat::query()->where('aktif', true)->orderBy('kode')->get()
            ->map(fn (AngkutAlat $a) => ['id' => $a->id, 'kode' => $a->kode, 'nama' => $a->nama])->values()->all();
    }

    /** @return list<string> */
    private function namaPekerja(): array
    {
        return Pekerja::query()->where('status', 'aktif')->orderBy('nama')->limit(2000)->pluck('nama')->unique()->values()->all();
    }

    private function opsi(Carbon $kini): array
    {
        return [
            'alat' => LaluLintas::ALAT, 'muatan' => LaluLintas::MUATAN, 'sumber' => LaluLintas::SUMBER, 'tingkat' => LaluLintas::TINGKAT,
            'jenis' => collect(LaluLintas::JENIS)->map(fn ($j, $k) => ['kode' => $k, 'teks' => $j[0], 'minimum' => $j[1]])->values()->all(),
            'tindakan' => collect(LaluLintas::TINDAKAN)->map(fn ($k) => ['kode' => $k, 'teks' => LaluLintas::labelTindakan($k), 'berat' => LaluLintas::berat($k)])->all(),
            'tangga' => LaluLintas::TANGGA,
            'ambang' => [
                'toleransi' => LaluLintas::TOLERANSI_KMH, 'lebihRingan' => LaluLintas::LEBIH_RINGAN, 'lebihSedang' => LaluLintas::LEBIH_SEDANG,
                'jendela' => LaluLintas::JENDELA_HARI, 'berulang' => LaluLintas::BERULANG, 'surveiHari' => LaluLintas::SURVEI_MAKS_HARI,
            ],
            'zonaMenit' => $kini->utcOffset(), 'zona' => Waktu::singkatan(),
        ];
    }

    private function tautan(): array
    {
        return AngkutJalanController::tautanNav() + [
            'simpanSurvei' => route('angkutan.kecepatan.simpan'), 'hapusSurvei' => route('angkutan.kecepatan.hapus', ['survei' => '__ID__']),
            'simpanPelanggaran' => route('angkutan.pelanggaran.simpan'),
            'hapusPelanggaran' => route('angkutan.pelanggaran.hapus', ['pelanggaran' => '__ID__']),
            'ajukanMiners' => route('angkutan.pelanggaran.miners', ['pelanggaran' => '__ID__']),
            'simpanPapan' => route('angkutan.papan.simpan'), 'ubahPapan' => route('angkutan.papan.ubah', ['papan' => '__ID__']),
            'hapusPapan' => route('angkutan.papan.hapus', ['papan' => '__ID__']),
        ];
    }
}
