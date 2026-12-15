<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\ApdDistribusi;
use App\Models\ApdObservasi;
use App\Models\ApdPemusnahan;
use App\Models\Company;
use App\Models\GudangBarang;
use App\Models\GudangMutasi;
use App\Rules\BukanMasaDepan;
use App\Rules\DalamPerusahaan;
use App\Support\Apd;
use App\Support\Gudang;
use App\Support\KopDokumen;
use App\Support\Perusahaan;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * APD pekerja, bagian pengawasan (Update 81): observasi kepatuhan
 * pemakaian di lapangan dan berita acara pemusnahan APD
 * (Permenakertrans PER.08/MEN/VII/2010 Pasal 7 ayat (2) huruf e dan g,
 * Pasal 8).
 */
class ApdPantauController extends Controller
{
    private const PER_HALAMAN = 20;

    /** @return array{kini:int, akhir:int, total:int} */
    private static function halaman(Request $request, int $total): array
    {
        $akhir = max(1, (int) ceil($total / self::PER_HALAMAN));

        return ['kini' => min($akhir, max(1, (int) $request->query('page', 1))), 'akhir' => $akhir, 'total' => $total];
    }

    /* ══════════════ observasi kepatuhan ══════════════ */

    public function kepatuhan(Request $request)
    {
        $u = $request->user();
        $hari = Apd::hari(Waktu::kini());
        $batas30 = $hari->copy()->subDays(Apd::HARI_OBSERVASI)->format('Y-m-d H:i:s');
        $batas90 = $hari->copy()->subDays(90)->format('Y-m-d H:i:s');

        $sembilanPuluh = ApdObservasi::query()->where('waktu', '>=', $batas90)->get();
        $rekap90 = Apd::rekapKepatuhan($sembilanPuluh);
        $rekap30 = Apd::rekapKepatuhan($sembilanPuluh->filter(fn (ApdObservasi $o) => $o->waktu?->format('Y-m-d H:i:s') >= $batas30));

        $perLokasi = $sembilanPuluh->groupBy(fn (ApdObservasi $o) => trim((string) $o->lokasi))
            ->map(function (Collection $o, string $lokasi) {
                $r = Apd::rekapKepatuhan($o);

                return ['lokasi' => $lokasi, 'observasi' => $r['observasi'], 'diamati' => $r['diamati'], 'patuh' => $r['patuh'], 'persen' => $r['persen']];
            })
            ->filter(fn (array $l) => $l['diamati'] > 0)
            ->sortBy(fn (array $l) => $l['persen'] ?? 999)->take(8)->values();

        $total = ApdObservasi::query()->count();
        $halaman = self::halaman($request, $total);
        $daftar = ApdObservasi::query()->orderByDesc('waktu')->orderByDesc('id')
            ->forPage($halaman['kini'], self::PER_HALAMAN)->get()
            ->map(fn (ApdObservasi $o) => $o->toView())->values();

        return Inertia::render('Gudang/ApdKepatuhan', [
            'judul'    => 'Kepatuhan Pemakaian APD',
            'subjudul' => 'Observasi lapangan: berapa pemakaian yang diamati dan berapa yang benar, per jenis APD',

            'ringkas' => [
                'observasi30' => $rekap30['observasi'], 'diamati30' => $rekap30['diamati'], 'patuh30' => $rekap30['patuh'], 'persen30' => $rekap30['persen'],
                'observasi90' => $rekap90['observasi'], 'diamati90' => $rekap90['diamati'], 'patuh90' => $rekap90['patuh'], 'persen90' => $rekap90['persen'],
            ],
            'perJenis'  => $rekap90['perJenis'],
            'perLokasi' => $perLokasi,
            'daftar'    => $daftar,
            'halaman'   => $halaman,
            'jenis'     => array_map(fn (string $k) => ['kunci' => $k, 'nama' => Apd::JENIS[$k][0], 'contoh' => Apd::JENIS[$k][1]], array_keys(Apd::JENIS)),
            'awal'      => [
                'waktu'    => Waktu::kini()->format('Y-m-d\TH:i'),
                'pengamat' => (string) ($u?->name ?? ''),
            ],
            'opsi' => [
                'target'     => Apd::TARGET_KEPATUHAN,
                'batasGawat' => Apd::BATAS_GAWAT,
                'zonaMenit'  => Waktu::kini()->utcOffset(),
                'zona'       => Waktu::singkatan(),
            ],
            'tautan' => ApdController::tautanNav() + [
                'simpan' => route('gudang.apd.kepatuhan.simpan'),
            ],
        ]);
    }

    public function simpanObservasi(Request $request)
    {
        $u = $request->user();
        $data = $request->validate([
            'waktu'           => ['required', 'date', new BukanMasaDepan()],
            'lokasi'          => ['required', 'string', 'max:150'],
            'pekerjaan'       => ['nullable', 'string', 'max:150'],
            'pengamat'        => ['required', 'string', 'max:120'],
            'jumlah_pekerja'  => ['required', 'integer', 'min:1', 'max:500'],
            'hasil'           => ['required', 'array'],
            'hasil.*.diamati' => ['nullable', 'integer', 'min:0', 'max:500'],
            'hasil.*.patuh'   => ['nullable', 'integer', 'min:0', 'max:500'],
            'temuan'          => ['nullable', 'string', 'max:1000'],
            'tindakan'        => ['nullable', 'string', 'max:1000'],
        ], [], ['jumlah_pekerja' => 'jumlah pekerja diamati']);

        $hasil = [];
        $langgar = false;
        foreach (array_keys(Apd::JENIS) as $j) {
            $diamati = (int) ($data['hasil'][$j]['diamati'] ?? 0);
            $patuh = (int) ($data['hasil'][$j]['patuh'] ?? 0);
            if ($diamati === 0 && $patuh === 0) continue;
            $nama = mb_strtolower(Apd::namaJenis($j));
            if ($diamati > $data['jumlah_pekerja']) {
                throw ValidationException::withMessages(["hasil.{$j}.diamati" => "Pemakaian {$nama} yang diamati melebihi jumlah pekerja ({$data['jumlah_pekerja']})."]);
            }
            if ($patuh > $diamati) {
                throw ValidationException::withMessages(["hasil.{$j}.patuh" => "Yang memakai {$nama} dengan benar tidak boleh melebihi yang diamati ({$diamati})."]);
            }
            $hasil[$j] = ['diamati' => $diamati, 'patuh' => $patuh];
            $langgar = $langgar || $patuh < $diamati;
        }

        if ($hasil === []) {
            throw ValidationException::withMessages(['hasil' => 'Isi sedikitnya satu jenis APD yang diamati.']);
        }
        if ($langgar && blank($data['tindakan'] ?? null)) {
            throw ValidationException::withMessages(['tindakan' => 'Ada pemakaian yang tidak benar: tulis tindakan yang diambil di tempat, mis. pekerja dihentikan dan diberi APD pengganti.']);
        }

        $o = ApdObservasi::query()->create([
            'company_id'     => Perusahaan::terpilih($u) ?? $u->company_id,
            'user_id'        => $u->id,
            'waktu'          => Waktu::isian($data['waktu']),
            'lokasi'         => trim($data['lokasi']),
            'pekerjaan'      => $data['pekerjaan'] ?? null,
            'pengamat'       => trim($data['pengamat']),
            'jumlah_pekerja' => $data['jumlah_pekerja'],
            'hasil'          => $hasil,
            'temuan'         => $data['temuan'] ?? null,
            'tindakan'       => $data['tindakan'] ?? null,
        ]);

        $r = Apd::rekapKepatuhan([$o]);
        ActivityLog::write('Observasi APD', "{$o->lokasi}: {$r['patuh']}/{$r['diamati']} patuh", 'gudang');

        return back()->with('sukses', "Observasi tersimpan: {$r['patuh']} dari {$r['diamati']} pemakaian benar ("
            .Apd::angka((float) $r['persen'], 1).'%).');
    }

    /* ══════════════ pemusnahan ══════════════ */

    public function pemusnahan(Request $request)
    {
        $u = $request->user();
        $hari = Apd::hari(Waktu::kini());

        $antre = ApdDistribusi::query()
            ->with(['pekerja:id,nama,no_induk', 'barang:id,kode,nama,satuan'])
            ->where('status', 'kembali')->whereNull('pemusnahan_id')
            ->orderBy('kembali_pada')->orderBy('id')->get()
            ->map(fn (ApdDistribusi $d) => [
                'id'          => $d->id,
                'pekerja'     => $d->pekerja?->nama,
                'induk'       => $d->pekerja?->no_induk,
                'jenisLabel'  => Apd::namaJenis($d->jenis),
                'barang'      => $d->barang?->nama,
                'kode'        => $d->barang?->kode,
                'satuan'      => $d->barang?->satuan,
                'jumlah'      => (int) $d->jumlah,
                'kembali'     => $d->kembali_pada?->format('d-m-Y'),
                'kembaliIsi'  => $d->kembali_pada?->format('Y-m-d'),
                'tunggu'      => $d->kembali_pada ? (int) Apd::hari($d->kembali_pada)->diffInDays($hari) : null,
                'kondisi'     => $d->kondisi,
                'kondisiLabel'=> $d->kondisi ? (Apd::KONDISI[$d->kondisi] ?? $d->kondisi) : null,
                'b3'          => $d->kondisi === 'terkontaminasi',
            ])->values();

        $stok = Apd::barangApd()->map(fn (GudangBarang $b) => [
            'id' => $b->id, 'kode' => $b->kode, 'nama' => $b->nama, 'satuan' => $b->satuan, 'stok' => Gudang::stok($b),
        ])->filter(fn (array $b) => $b['stok'] > 0)->values();

        $total = ApdPemusnahan::query()->count();
        $halaman = self::halaman($request, $total);
        $ba = ApdPemusnahan::query()->withSum('distribusis', 'jumlah')
            ->orderByDesc('tanggal')->orderByDesc('id')
            ->forPage($halaman['kini'], self::PER_HALAMAN)->get()
            ->map(fn (ApdPemusnahan $p) => $p->toView())->values();

        return Inertia::render('Gudang/ApdPemusnahan', [
            'judul'    => 'Pemusnahan APD',
            'subjudul' => 'APD rusak, aus, atau terkontaminasi dimusnahkan dengan berita acara, Permenakertrans PER.08/MEN/VII/2010 Pasal 8',

            'antre'   => $antre,
            'stok'    => $stok,
            'ba'      => $ba,
            'halaman' => $halaman,
            'awal'    => ['tanggal' => $hari->toDateString(), 'pelaksana' => (string) ($u?->name ?? '')],
            'opsi'    => [
                'metode'     => array_map(fn ($k, $v) => ['nilai' => $k, 'label' => $v], array_keys(Apd::METODE), Apd::METODE),
                'hariTunggu' => Apd::HARI_TUNGGU_MUSNAH,
            ],
            'bolehKelola' => Apd::bolehKelola($u),
            'tautan' => ApdController::tautanNav() + [
                'simpan'  => route('gudang.apd.pemusnahan.simpan'),
                'manifes' => route('gudang.apd.pemusnahan.manifes', ['pemusnahan' => '__ID__']),
                'cetak'   => route('gudang.apd.pemusnahan.cetak', ['pemusnahan' => '__ID__']),
            ],
        ]);
    }

    public function simpanPemusnahan(Request $request)
    {
        $u = $request->user();
        abort_unless(Apd::bolehKelola($u), 403, 'Pemusnahan APD dicatat admin, KTT, atau petugas OHSE.');

        $data = $request->validate([
            'tanggal'          => ['required', 'date', new BukanMasaDepan()],
            'lokasi'           => ['required', 'string', 'max:150'],
            'metode'           => ['required', Rule::in(array_keys(Apd::METODE))],
            'b3'               => ['nullable', 'boolean'],
            'penerima'         => ['nullable', 'string', 'max:150'],
            'manifes'          => ['nullable', 'string', 'max:60'],
            'pelaksana'        => ['required', 'string', 'max:120'],
            'saksi_1'          => ['nullable', 'string', 'max:120'],
            'saksi_2'          => ['nullable', 'string', 'max:120'],
            'distribusi'       => ['nullable', 'array', 'max:500'],
            'distribusi.*'     => ['integer', 'distinct'],
            'stok'             => ['nullable', 'array', 'max:50'],
            'stok.*.barang_id' => ['required', 'integer', new DalamPerusahaan('gudang_barang')],
            'stok.*.jumlah'    => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'catatan'          => ['nullable', 'string', 'max:1000'],
        ], [], ['saksi_1' => 'saksi pertama', 'saksi_2' => 'saksi kedua']);

        // APD kembalian pekerja yang dipilih: harus masih menunggu pemusnahan.
        $ids = array_values(array_unique(array_map('intval', $data['distribusi'] ?? [])));
        $kembali = $ids === [] ? collect() : ApdDistribusi::query()->with('pekerja:id,nama')
            ->whereIn('id', $ids)->where('status', 'kembali')->whereNull('pemusnahan_id')->get();
        if ($kembali->count() !== count($ids)) {
            throw ValidationException::withMessages(['distribusi' => 'Sebagian APD yang dipilih sudah dimusnahkan atau tidak tercatat kembali. Muat ulang halaman.']);
        }

        // Barang dari stok gudang, dijumlahkan per barang sebelum dibandingkan dengan stoknya.
        $perBarang = [];
        foreach ($data['stok'] ?? [] as $i => $s) {
            $perBarang[(int) $s['barang_id']] = ($perBarang[(int) $s['barang_id']] ?? 0) + (float) $s['jumlah'];
        }
        $barang = $perBarang === [] ? collect() : GudangBarang::query()->with('mutasi')->whereIn('id', array_keys($perBarang))->get()->keyBy('id');
        foreach ($perBarang as $id => $jumlah) {
            $b = $barang->get($id);
            if (!$b || $b->kategori !== 'apd') {
                throw ValidationException::withMessages(['stok' => 'Barang dari stok harus barang kategori APD.']);
            }
            $ada = Gudang::stok($b);
            if ($jumlah > $ada) {
                throw ValidationException::withMessages(['stok' => "Stok {$b->nama} hanya ".Apd::angka($ada).' '.$b->satuan.'.']);
            }
        }

        if ($kembali->isEmpty() && $perBarang === []) {
            throw ValidationException::withMessages(['distribusi' => 'Pilih sedikitnya satu APD kembalian atau barang dari stok yang dimusnahkan.']);
        }

        $tanggal = Waktu::tanggal($data['tanggal']);
        $terakhir = $kembali->max(fn (ApdDistribusi $d) => $d->kembali_pada?->format('Y-m-d'));
        if ($terakhir && $tanggal->toDateString() < $terakhir) {
            throw ValidationException::withMessages(['tanggal' => 'Tanggal pemusnahan tidak boleh sebelum APD terakhir dikembalikan ('.Apd::hari($terakhir)->format('d-m-Y').').']);
        }

        // Pasal 8 ayat (3): APD yang mengandung bahan berbahaya dimusnahkan dengan berita acara.
        $b3 = (bool) ($data['b3'] ?? false) || $kembali->contains(fn (ApdDistribusi $d) => $d->kondisi === 'terkontaminasi');
        $galat = [];
        if ($b3 && $data['metode'] !== 'limbah_b3') {
            $galat['metode'] = 'APD terkontaminasi bahan berbahaya hanya diserahkan ke pengangkut atau pengolah limbah B3 berizin.';
        }
        if (($b3 || $data['metode'] === 'limbah_b3') && blank($data['penerima'] ?? null)) {
            $galat['penerima'] = 'Sebutkan badan usaha pengangkut atau pengolah limbah B3 yang menerimanya.';
        }
        if (blank($data['saksi_1'] ?? null)) {
            $galat['saksi_1'] = 'Berita acara pemusnahan memerlukan sedikitnya satu saksi.';
        }
        if ($b3 && blank($data['saksi_2'] ?? null)) {
            $galat['saksi_2'] = 'Pemusnahan APD terkontaminasi B3 memerlukan dua saksi.';
        }
        if ($galat !== []) {
            throw ValidationException::withMessages($galat);
        }

        $milik = Perusahaan::terpilih($u) ?? $u->company_id;
        $p = DB::transaction(function () use ($data, $kembali, $perBarang, $barang, $tanggal, $b3, $u, $milik) {
            $nomor = Apd::nomorBa($tanggal);

            $stok = [];
            foreach ($perBarang as $id => $jumlah) {
                $b = $barang->get($id);
                $m = GudangMutasi::query()->create([
                    'company_id' => $b->company_id,
                    'barang_id'  => $b->id,
                    'jenis'      => 'rusak',
                    'tanggal'    => $tanggal->toDateString(),
                    'nomor'      => Gudang::nomorBerikut('rusak'),
                    'jumlah'     => $jumlah,
                    'pihak'      => mb_strimwidth((string) ($data['penerima'] ?? $data['pelaksana']), 0, 160),
                    'keterangan' => "Pemusnahan APD {$nomor}",
                    'user_id'    => $u->id,
                ]);
                $stok[] = ['barang_id' => $b->id, 'kode' => $b->kode, 'nama' => $b->nama, 'satuan' => $b->satuan, 'jumlah' => $jumlah, 'mutasi_id' => $m->id, 'nomor_mutasi' => $m->nomor];
            }

            $p = ApdPemusnahan::query()->create([
                'company_id' => $milik,
                'user_id'    => $u->id,
                'nomor'      => $nomor,
                'tanggal'    => $tanggal->toDateString(),
                'lokasi'     => trim($data['lokasi']),
                'metode'     => $data['metode'],
                'b3'         => $b3,
                'penerima'   => $data['penerima'] ?? null,
                'manifes'    => $data['manifes'] ?? null,
                'pelaksana'  => trim($data['pelaksana']),
                'saksi_1'    => $data['saksi_1'] ?? null,
                'saksi_2'    => $data['saksi_2'] ?? null,
                'stok'       => $stok ?: null,
                'catatan'    => $data['catatan'] ?? null,
            ]);

            if ($kembali->isNotEmpty()) {
                ApdDistribusi::query()->whereIn('id', $kembali->modelKeys())->update(['pemusnahan_id' => $p->id]);
            }

            return $p;
        });

        $jumlah = $p->jumlahSatuan();
        ActivityLog::write('Pemusnahan APD', "{$p->nomor}: {$jumlah} satuan".($b3 ? ' (B3)' : ''), 'gudang');

        return redirect()->route('gudang.apd.pemusnahan')->with('sukses', "Berita acara {$p->nomor} tersimpan: {$jumlah} satuan APD dimusnahkan."
            .($b3 && blank($p->manifes) ? ' Lengkapi nomor manifes limbah B3 setelah diterima dari pengangkut.' : ''));
    }

    public function manifes(Request $request, ApdPemusnahan $pemusnahan)
    {
        abort_unless(Apd::bolehKelola($request->user()), 403, 'Nomor manifes dicatat admin, KTT, atau petugas OHSE.');
        $data = $request->validate(['manifes' => ['required', 'string', 'max:60']]);

        $pemusnahan->update(['manifes' => trim($data['manifes'])]);
        ActivityLog::write('Manifes pemusnahan APD', "{$pemusnahan->nomor}: {$pemusnahan->manifes}", 'gudang');

        return back()->with('sukses', "Nomor manifes {$pemusnahan->nomor} tersimpan.");
    }

    public function cetakPemusnahan(ApdPemusnahan $pemusnahan)
    {
        $pemusnahan->load(['distribusis' => fn ($q) => $q->with(['pekerja:id,nama,no_induk', 'barang:id,kode,nama,satuan'])->orderBy('id')]);
        $c = $pemusnahan->company_id ? Company::query()->find($pemusnahan->company_id) : null;

        return Inertia::render('Print/ApdPemusnahan', [
            'dok' => KopDokumen::cetak('apd-pemusnahan', $c ?? $this->perusahaanKop()),
            'ba'  => $pemusnahan->toView(),
            'kembalian' => $pemusnahan->distribusis->map(fn (ApdDistribusi $d) => [
                'pekerja'      => $d->pekerja?->nama,
                'induk'        => $d->pekerja?->no_induk,
                'jenisLabel'   => Apd::namaJenis($d->jenis),
                'barang'       => $d->barang?->nama,
                'kode'         => $d->barang?->kode,
                'satuan'       => $d->barang?->satuan,
                'jumlah'       => (int) $d->jumlah,
                'serah'        => $d->tanggal?->format('d-m-Y'),
                'kembali'      => $d->kembali_pada?->format('d-m-Y'),
                'kondisiLabel' => $d->kondisi ? (Apd::KONDISI[$d->kondisi] ?? $d->kondisi) : null,
            ])->values(),
            'stok' => array_values(array_map(fn (array $s) => [
                'kode' => $s['kode'] ?? null, 'nama' => $s['nama'] ?? null, 'satuan' => $s['satuan'] ?? null,
                'jumlah' => (float) ($s['jumlah'] ?? 0), 'nomorMutasi' => $s['nomor_mutasi'] ?? null,
            ], $pemusnahan->stok ?: [])),
            'dicetak' => Waktu::kini()->format('d-m-Y H:i').' '.Waktu::singkatan(),
            'kembali' => route('gudang.apd.pemusnahan'),
        ]);
    }
}
