<?php

namespace App\Http\Controllers;

use App\Models\{ActivityLog, LedakBarang, LedakGudang, LedakJuru, LedakMutasi, LedakOpname, LedakRencana, TindakLanjut};
use App\Rules\DalamPerusahaan;
use App\Support\{Alur, GudangHandak, Waktu};
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Peledakan tahap A (Update 70): juru ledak berwenang dan gudang bahan
 * peledak.
 *
 * Mengelola daftar juru ledak, gudang, dan jenis barang adalah wewenang
 * KTT atau admin. Mencatat mutasi dan hitung fisik terbuka bagi pengguna
 * perusahaan, karena yang melakukannya adalah petugas gudang; setiap
 * baris mencatat siapa yang menulisnya.
 */
class BlastingGudangController extends Controller
{
    /* ═══════════ juru ledak ═══════════ */

    public function juru()
    {
        $juru = LedakJuru::query()->orderByDesc('aktif')->orderBy('nama')->get();

        return Inertia::render('Peledakan/Juru', [
            'juru' => $juru->map->toView()->values(),
            'modeKetat' => $juru->contains('aktif', true),
            'bolehKelola' => Alur::peninjau(auth()->user()),
            'opsi' => ['kelas' => GudangHandak::KELAS_JURU, 'segeraHari' => GudangHandak::SEGERA_HARI],
            'tautan' => $this->tautan() + [
                'simpan' => route('peledakan.juru.simpan'),
                'ubah' => route('peledakan.juru.ubah', ['juru' => '__ID__']),
                'hapus' => route('peledakan.juru.hapus', ['juru' => '__ID__']),
            ],
        ]);
    }

    public function simpanJuru(Request $request)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);
        $j = LedakJuru::create($this->dataJuru($request) + ['aktif' => true]);
        ActivityLog::write('Daftarkan juru ledak', $j->nama, 'peledakan');

        return back()->with('ok', 'Juru ledak terdaftar.');
    }

    public function ubahJuru(Request $request, LedakJuru $juru)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);
        $juru->update($request->has('nama') ? $this->dataJuru($request) : $request->validate(['aktif' => ['required', 'boolean']]));

        return back()->with('ok', 'Data juru ledak diperbarui.');
    }

    public function hapusJuru(LedakJuru $juru)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);

        if (LedakRencana::query()->where('ledak_juru_id', $juru->id)->exists() || LedakMutasi::query()->where('ledak_juru_id', $juru->id)->exists()) {
            return back()->withErrors(['juru' => 'Juru ledak ini sudah tercatat pada rencana atau buku gudang. Nonaktifkan saja.']);
        }
        $juru->delete();

        return back()->with('ok', 'Juru ledak dihapus.');
    }

    private function dataJuru(Request $request): array
    {
        return $request->validate([
            'nama' => ['required', 'string', 'max:120'],
            'nomor_kim' => ['required', 'string', 'max:60'],
            'kelas' => ['required', Rule::in(array_keys(GudangHandak::KELAS_JURU))],
            'perusahaan' => ['nullable', 'string', 'max:120'],
            'diterbitkan_oleh' => ['nullable', 'string', 'max:150'],
            'berlaku_sampai' => ['nullable', 'date'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    /* ═══════════ gudang ═══════════ */

    public function gudang()
    {
        $gudang = LedakGudang::query()->orderByDesc('aktif')->orderBy('kode')->get();
        $barang = LedakBarang::query()->orderBy('golongan')->orderBy('nama')->get();
        $mutasi = LedakMutasi::query()->with(['gudang', 'barang', 'rencana', 'juru'])->orderByDesc('waktu')->orderByDesc('id')->get();

        $stok = [];
        foreach ($mutasi as $m) {
            $k = $m->ledak_gudang_id.'-'.$m->ledak_barang_id;
            $stok[$k] = round(($stok[$k] ?? 0) + GudangHandak::arah($m->jenis, $m->jumlah), 3);
        }

        $kini = now();

        return Inertia::render('Peledakan/Gudang', [
            'gudang' => $gudang->map->toView()->values(),
            'barang' => $barang->map->toView()->values(),
            'stok' => $stok,
            'mutasi' => $mutasi->take(150)->map->toView()->values(),
            'opname' => LedakOpname::query()->with(['gudang', 'barang'])->orderByDesc('tanggal')->orderByDesc('id')->limit(60)->get()->map->toView()->values(),
            'rekonsiliasi' => $this->rekonsiliasi($mutasi),
            'rencana' => LedakRencana::query()->whereIn('status', Alur::terhitung())
                ->where('tanggal_rencana', '>=', $kini->copy()->subDays(14)->toDateString())
                ->orderByDesc('tanggal_rencana')->get(['id', 'kode', 'tanggal_rencana', 'ledak_juru_id'])
                ->map(fn (LedakRencana $r) => ['id' => $r->id, 'kode' => $r->kode, 'tanggal' => $r->tanggal_rencana?->toDateString(), 'juru' => $r->ledak_juru_id])->values(),
            'juru' => LedakJuru::query()->where('aktif', true)->orderBy('nama')->get()
                ->map(fn (LedakJuru $j) => ['id' => $j->id, 'nama' => $j->nama, 'berlaku' => $j->berlakuPada($kini)])->values(),
            'peringatan' => $this->peringatan($gudang, $mutasi),
            'bolehKelola' => Alur::peninjau(auth()->user()),
            'opsi' => [
                'jenisGudang' => GudangHandak::JENIS_GUDANG, 'golongan' => GudangHandak::GOLONGAN,
                'satuan' => GudangHandak::SATUAN, 'jenisMutasi' => GudangHandak::JENIS_MUTASI,
            ],
            'tautan' => $this->tautan() + [
                'gudangSimpan' => route('peledakan.gudang.simpan'),
                'gudangUbah' => route('peledakan.gudang.ubah', ['gudang' => '__ID__']),
                'barangSimpan' => route('peledakan.barang.simpan'),
                'mutasiSimpan' => route('peledakan.mutasi.simpan'),
                'mutasiHapus' => route('peledakan.mutasi.hapus', ['mutasi' => '__ID__']),
                'opnameSimpan' => route('peledakan.opname.simpan'),
            ],
        ]);
    }

    public function simpanGudang(Request $request)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);
        $data = $this->dataGudang($request);
        if (LedakGudang::query()->where('kode', $data['kode'])->exists()) {
            return back()->withErrors(['kode' => 'Kode gudang sudah dipakai.']);
        }
        LedakGudang::create($data + ['aktif' => true]);

        return back()->with('ok', 'Gudang ditambahkan.');
    }

    public function ubahGudang(Request $request, LedakGudang $gudang)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);
        $gudang->update($request->has('kode') ? $this->dataGudang($request) : $request->validate(['aktif' => ['required', 'boolean']]));

        return back()->with('ok', 'Gudang diperbarui.');
    }

    private function dataGudang(Request $request): array
    {
        return $request->validate([
            'kode' => ['required', 'string', 'max:30'],
            'nama' => ['required', 'string', 'max:120'],
            'jenis' => ['required', Rule::in(array_keys(GudangHandak::JENIS_GUDANG))],
            'lokasi' => ['nullable', 'string', 'max:150'],
            'nomor_izin' => ['nullable', 'string', 'max:80'],
            'izin_berlaku_sampai' => ['nullable', 'date'],
            'kapasitas_kg' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'kapasitas_detonator' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    public function simpanBarang(Request $request)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30'],
            'nama' => ['required', 'string', 'max:120'],
            'golongan' => ['required', Rule::in(array_keys(GudangHandak::GOLONGAN))],
            'satuan' => ['required', Rule::in(GudangHandak::SATUAN)],
            'isi_bersih_kg' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);
        if (LedakBarang::query()->where('kode', $data['kode'])->exists()) {
            return back()->withErrors(['kode' => 'Kode barang sudah dipakai.']);
        }
        LedakBarang::create($data + ['aktif' => true]);

        return back()->with('ok', 'Jenis barang ditambahkan.');
    }

    /* ═══════════ buku gudang ═══════════ */

    public function simpanMutasi(Request $request)
    {
        $data = $request->validate([
            'ledak_gudang_id' => ['required', new DalamPerusahaan('ledak_gudangs')],
            'ledak_barang_id' => ['required', new DalamPerusahaan('ledak_barangs')],
            'jenis' => ['required', Rule::in(array_keys(GudangHandak::JENIS_MUTASI))],
            'jumlah' => ['required', 'numeric', 'not_in:0', 'min:-10000000', 'max:10000000'],
            'waktu' => ['required', 'date'],
            'ledak_rencana_id' => ['nullable', 'required_if:jenis,keluar,kembali', new DalamPerusahaan('ledak_rencanas')],
            'ledak_juru_id' => ['nullable', new DalamPerusahaan('ledak_jurus')],
            'nomor_dokumen' => ['nullable', 'string', 'max:80'],
            'pihak' => ['nullable', 'string', 'max:150'],
            'petugas' => ['nullable', 'string', 'max:120'],
            'catatan' => ['nullable', 'required_if:jenis,koreksi,musnah', 'string', 'max:1000'],
        ], [
            'ledak_rencana_id.required_if' => 'Pengeluaran dan pengembalian harus menyebut rencana peledakannya.',
            'catatan.required_if' => 'Koreksi dan pemusnahan wajib diberi alasan.',
        ]);

        $gudang = LedakGudang::query()->findOrFail($data['ledak_gudang_id']);
        $barang = LedakBarang::query()->findOrFail($data['ledak_barang_id']);
        $jenis = $data['jenis'];
        $jumlah = $jenis === 'koreksi' ? (float) $data['jumlah'] : abs((float) $data['jumlah']);
        // Jam setempat, seperti kolomnya (JamSetempat).
        $waktu = Waktu::isian($data['waktu']);
        $stok = $gudang->stok($barang->id);

        if (in_array($jenis, ['keluar', 'musnah'], true) || ($jenis === 'koreksi' && $jumlah < 0)) {
            if (abs($jumlah) > $stok + 0.0005) {
                return back()->withErrors(['jumlah' => "Stok {$barang->nama} di {$gudang->kode} hanya ".rtrim(rtrim(number_format($stok, 3, ',', '.'), '0'), ',')." {$barang->satuan}."]);
            }
        }

        if ($jenis === 'masuk') {
            if (!$gudang->izinBerlaku($waktu)) {
                return back()->withErrors(['ledak_gudang_id' => "Izin gudang {$gudang->kode} sudah habis. Gudang tidak boleh menerima bahan peledak."]);
            }
            $isi = $gudang->isi();
            if ($barang->golongan === 'detonator' && $gudang->kapasitas_detonator && $isi['detonator'] + $jumlah > $gudang->kapasitas_detonator) {
                return back()->withErrors(['jumlah' => "Melebihi kapasitas detonator gudang ({$gudang->kapasitas_detonator} buah; kini berisi {$isi['detonator']})."]);
            }
            if (GudangHandak::hitungKg($barang->golongan) && $gudang->kapasitas_kg && $isi['kg'] + $barang->kgPer($jumlah) > $gudang->kapasitas_kg + 0.0005) {
                return back()->withErrors(['jumlah' => 'Melebihi kapasitas bahan peledak gudang ('.number_format($gudang->kapasitas_kg, 0, ',', '.')." kg; kini berisi {$isi['kg']} kg)."]);
            }
        }

        $rencana = !empty($data['ledak_rencana_id']) ? LedakRencana::query()->findOrFail($data['ledak_rencana_id']) : null;

        if ($jenis === 'keluar') {
            if (!$rencana->sudahDisetujui()) {
                return back()->withErrors(['ledak_rencana_id' => "Rencana {$rencana->kode} belum disetujui. Bahan peledak hanya dikeluarkan untuk peledakan yang disetujui."]);
            }
            $juru = !empty($data['ledak_juru_id']) ? LedakJuru::query()->find($data['ledak_juru_id']) : null;
            if (LedakJuru::modeKetat()) {
                if (!$juru) {
                    return back()->withErrors(['ledak_juru_id' => 'Sebutkan juru ledak penerima bahan peledak.']);
                }
                if (!$juru->berlakuPada($waktu)) {
                    return back()->withErrors(['ledak_juru_id' => "KIM {$juru->nama} tidak berlaku. Bahan peledak tidak boleh diserahkan kepadanya."]);
                }
            }
        }

        if ($jenis === 'kembali') {
            $terambil = LedakMutasi::query()->where('ledak_rencana_id', $rencana->id)->where('ledak_gudang_id', $gudang->id)
                ->where('ledak_barang_id', $barang->id)->get(['jenis', 'jumlah'])
                ->sum(fn (LedakMutasi $m) => $m->jenis === 'keluar' ? $m->jumlah : ($m->jenis === 'kembali' ? -$m->jumlah : 0));
            if ($jumlah > $terambil + 0.0005) {
                return back()->withErrors(['jumlah' => "Pengembalian melebihi yang dikeluarkan untuk {$rencana->kode} dari gudang ini ({$terambil} {$barang->satuan})."]);
            }
        }

        $m = LedakMutasi::create([
            'company_id' => $gudang->company_id, 'user_id' => auth()->id(),
            'ledak_gudang_id' => $gudang->id, 'ledak_barang_id' => $barang->id,
            'jenis' => $jenis, 'jumlah' => $jumlah, 'waktu' => $waktu,
            'ledak_rencana_id' => $rencana?->id, 'ledak_juru_id' => $data['ledak_juru_id'] ?? null,
            'nomor_dokumen' => $data['nomor_dokumen'] ?? null, 'pihak' => $data['pihak'] ?? null,
            'petugas' => $data['petugas'] ?? null, 'catatan' => $data['catatan'] ?? null,
        ]);
        ActivityLog::write('Buku gudang bahan peledak: '.GudangHandak::JENIS_MUTASI[$jenis], "{$gudang->kode} {$barang->kode} {$jumlah}", 'peledakan');

        return back()->with('ok', GudangHandak::JENIS_MUTASI[$jenis].' tercatat.');
    }

    /** Hanya baris hari ini yang dapat dihapus, dan hanya oleh KTT atau admin. */
    public function hapusMutasi(LedakMutasi $mutasi)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);

        if ($mutasi->created_at && $mutasi->created_at->lt(now()->subDay())) {
            return back()->withErrors(['mutasi' => 'Baris buku gudang yang lebih dari sehari tidak dapat dihapus. Pakai mutasi koreksi beralasan.']);
        }
        $gudang = $mutasi->gudang;
        if (in_array($mutasi->jenis, ['masuk', 'kembali'], true) && $gudang && $gudang->stok($mutasi->ledak_barang_id) < $mutasi->jumlah - 0.0005) {
            return back()->withErrors(['mutasi' => 'Menghapus baris ini membuat stok negatif.']);
        }
        ActivityLog::write('Hapus baris buku gudang bahan peledak', (string) $mutasi->id, 'peledakan');
        $mutasi->delete();

        return back()->with('ok', 'Baris buku gudang dihapus.');
    }

    public function simpanOpname(Request $request)
    {
        $data = $request->validate([
            'ledak_gudang_id' => ['required', new DalamPerusahaan('ledak_gudangs')],
            'ledak_barang_id' => ['required', new DalamPerusahaan('ledak_barangs')],
            // Hari ini menurut tanggal setempat; 'today' bawaan memakai
            // tanggal UTC, yang sebelum pukul 08.00 WITA masih kemarin.
            'tanggal' => ['required', 'date', 'before_or_equal:'.Waktu::kini()->toDateString()],
            'stok_fisik' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'petugas' => ['required', 'string', 'max:120'],
            'saksi' => ['nullable', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $gudang = LedakGudang::query()->findOrFail($data['ledak_gudang_id']);
        $barang = LedakBarang::query()->findOrFail($data['ledak_barang_id']);
        $buku = $gudang->stok($barang->id);
        $selisih = round((float) $data['stok_fisik'] - $buku, 3);

        $o = LedakOpname::create($data + [
            'company_id' => $gudang->company_id, 'user_id' => auth()->id(), 'stok_buku' => $buku, 'selisih' => $selisih,
        ]);

        if (abs($selisih) > 0.0005) {
            TindakLanjut::create([
                'company_id' => $gudang->company_id, 'user_id' => auth()->id(), 'modul' => 'peledakan',
                'kode_pemicu' => 'opname-handak-'.$o->id,
                'judul' => "Selisih stok {$barang->nama} di {$gudang->kode}: {$selisih} {$barang->satuan}",
                'prioritas' => 'tinggi',
                'penanggung_jawab' => $data['petugas'],
                'target_selesai' => now()->addDay()->toDateString(),
                'uraian' => "Buku {$buku}, fisik {$data['stok_fisik']}. Selisih bahan peledak wajib ditelusuri dan dilaporkan sesuai ketentuan pengawasan bahan peledak.",
            ]);

            return back()->with('ok', 'Hitung fisik tercatat. Ada selisih dengan buku; tindak lanjut prioritas tinggi dibuat.');
        }

        return back()->with('ok', 'Hitung fisik tercatat dan cocok dengan buku.');
    }

    /* ═══════════ bantu ═══════════ */

    /**
     * Rekonsiliasi per peledakan: bahan yang keluar dikurangi yang kembali
     * dibandingkan dengan isi rencana.
     *
     * @param Collection<int,LedakMutasi> $mutasi
     */
    private function rekonsiliasi(Collection $mutasi): array
    {
        return $mutasi->filter(fn (LedakMutasi $m) => $m->rencana && in_array($m->jenis, ['keluar', 'kembali'], true))
            ->groupBy('ledak_rencana_id')
            ->map(function (Collection $baris) {
                $r = $baris->first()->rencana;
                $kg = 0.0;
                $det = 0.0;
                foreach ($baris as $m) {
                    $n = $m->jenis === 'keluar' ? $m->jumlah : -$m->jumlah;
                    $b = $m->barang;
                    if (!$b) continue;
                    if ($b->golongan === 'detonator') $det += $n;
                    elseif (GudangHandak::hitungKg($b->golongan)) $kg += $b->kgPer($n);
                }
                $rencanaKg = $r->totalBahanPeledak();
                $selisih = $rencanaKg > 0 ? round(($kg - $rencanaKg) / $rencanaKg * 100) : null;

                return [
                    'rencana' => $r->kode, 'tanggal' => $r->tanggal_rencana?->toDateString(),
                    'terpakaiKg' => round($kg, 2), 'rencanaKg' => $rencanaKg, 'selisihPersen' => $selisih,
                    'detonator' => (int) round($det), 'lubang' => $r->jumlah_lubang,
                    'lewatAmbang' => $selisih !== null && abs($selisih) > GudangHandak::AMBANG_SELISIH_PERSEN,
                    'detonatorKurang' => $det > 0 && $det < $r->jumlah_lubang,
                ];
            })->sortByDesc('tanggal')->values()->all();
    }

    /**
     * @param Collection<int,LedakGudang> $gudang
     * @param Collection<int,LedakMutasi> $mutasi
     */
    private function peringatan(Collection $gudang, Collection $mutasi): array
    {
        return self::susunPeringatan($gudang, LedakJuru::query()->get(), LedakOpname::query()->with(['gudang', 'barang'])
            ->where('tanggal', '>=', now()->subDays(90)->toDateString())->get());
    }

    /**
     * Dipakai juga oleh dasbor peledakan.
     *
     * @return list<array{kode:string,level:string,judul:string,ket:string,saran:string}>
     */
    public static function susunPeringatan(Collection $gudang, Collection $juru, Collection $opname): array
    {
        $p = [];
        $kini = now();

        foreach ($juru->where('aktif', true) as $j) {
            if (!$j->berlakuPada($kini)) {
                $p[] = ['kode' => 'kim-habis-'.$j->id, 'level' => 'tinggi', 'judul' => "KIM {$j->nama} sudah habis",
                    'ket' => 'Juru ledak tanpa KIM berlaku tidak boleh meledakkan atau menerima bahan peledak.',
                    'saran' => 'Perpanjang KIM-nya, atau nonaktifkan dari daftar juru ledak.'];
            } elseif ($j->segeraHabis($kini)) {
                $p[] = ['kode' => 'kim-segera-'.$j->id, 'level' => 'sedang', 'judul' => "KIM {$j->nama} habis {$j->berlaku_sampai->toDateString()}",
                    'ket' => 'Masa berlaku tinggal kurang dari '.GudangHandak::SEGERA_HARI.' hari.', 'saran' => 'Ajukan perpanjangan KIM sekarang.'];
            }
        }

        foreach ($gudang->where('aktif', true) as $g) {
            if (!$g->izinBerlaku($kini)) {
                $p[] = ['kode' => 'izin-gudang-'.$g->id, 'level' => 'tinggi', 'judul' => "Izin gudang {$g->kode} sudah habis",
                    'ket' => 'Gudang tanpa izin berlaku tidak boleh menyimpan bahan peledak.', 'saran' => 'Perpanjang izin gudang ke instansi berwenang.'];
            } elseif ($g->izinSegeraHabis($kini)) {
                $p[] = ['kode' => 'izin-gudang-segera-'.$g->id, 'level' => 'sedang', 'judul' => "Izin gudang {$g->kode} habis {$g->izin_berlaku_sampai->toDateString()}",
                    'ket' => 'Masa berlaku tinggal kurang dari '.GudangHandak::SEGERA_HARI.' hari.', 'saran' => 'Ajukan perpanjangan izin gudang.'];
            }
            $isi = $g->isi();
            if (($g->kapasitas_kg && $isi['kg'] > $g->kapasitas_kg) || ($g->kapasitas_detonator && $isi['detonator'] > $g->kapasitas_detonator)) {
                $p[] = ['kode' => 'gudang-penuh-'.$g->id, 'level' => 'tinggi', 'judul' => "Isi gudang {$g->kode} melebihi kapasitas izinnya",
                    'ket' => "Berisi {$isi['kg']} kg dan {$isi['detonator']} detonator.", 'saran' => 'Pindahkan kelebihannya ke gudang lain yang berizin.'];
            }
        }

        foreach ($opname->filter(fn (LedakOpname $o) => abs($o->selisih) > 0.0005) as $o) {
            $p[] = ['kode' => 'opname-handak-'.$o->id, 'level' => 'tinggi',
                'judul' => "Selisih hitung fisik {$o->barang?->nama} di {$o->gudang?->kode}: {$o->selisih} {$o->barang?->satuan}",
                'ket' => "Dihitung {$o->tanggal?->toDateString()}: buku {$o->stok_buku}, fisik {$o->stok_fisik}.",
                'saran' => 'Telusuri mutasinya, laporkan selisih bahan peledak sesuai ketentuan, lalu catat koreksi beralasan.'];
        }

        return $p;
    }

    private function tautan(): array
    {
        return [
            'dashboard' => route('peledakan.index'),
            'rencana' => route('peledakan.rencana'),
            'juru' => route('peledakan.juru'),
            'gudang' => route('peledakan.gudang'),
        ];
    }
}
