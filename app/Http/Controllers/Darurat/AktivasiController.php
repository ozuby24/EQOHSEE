<?php

namespace App\Http\Controllers\Darurat;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Darurat\{Aktivasi, Kontak, Korban, LogEcc, Mitra, Pengerahan, Sarana, Skenario, Tim, Zona};
use App\Models\Investigasi\{Insiden, InsidenOrang, Jejak};
use App\Support\Darurat\{Katalog, Kesiapan, Respon};
use App\Support\Investigasi\NomorInvestigasi;
use App\Support\{KopDokumen, Perusahaan};
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Tanggap Darurat tahap B (Update 65): aktivasi darurat dan ECC.
 *
 * Satu layar ECC per aktivasi: laporan ETHANE, rekomendasi zona dan
 * faskes, pengerahan regu, daftar korban dengan triase, dan log yang
 * sebagian ditulis otomatis. Aktivasi nyata yang ditutup dapat
 * diteruskan menjadi insiden di modul Investigasi.
 *
 * Semua rujukan ke baris lain (skenario, zona, regu, sarana, mitra,
 * faskes) dibaca lewat scope perusahaan.
 */
class AktivasiController extends Controller
{
    /* ═══════════ daftar ═══════════ */

    public function index(Request $request)
    {
        $f = $request->validate([
            'tahun'  => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'status' => ['nullable', Rule::in(array_keys(Katalog::STATUS_AKTIVASI))],
            'mode'   => ['nullable', Rule::in(['nyata', 'simulasi'])],
        ]);
        $tahun = (int) ($f['tahun'] ?? now()->year);

        $daftar = Aktivasi::query()->withCount('korban')
            ->whereYear('waktu_lapor', $tahun)
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when(($f['mode'] ?? null) === 'nyata', fn ($q) => $q->where('simulasi', false))
            ->when(($f['mode'] ?? null) === 'simulasi', fn ($q) => $q->where('simulasi', true))
            ->orderByRaw("case status when 'aktif' then 0 when 'terkendali' then 1 else 2 end")
            ->orderByDesc('waktu_lapor')->get();

        return Inertia::render('Darurat/Aktivasi', [
            'judul'    => 'Aktivasi Darurat',
            'subjudul' => 'Laporan ETHANE, layar ECC, dan riwayat keadaan darurat',
            'f' => ['tahun' => $tahun, 'status' => $f['status'] ?? '', 'mode' => $f['mode'] ?? ''],
            'aktivasi' => $daftar->map(fn (Aktivasi $a) => [
                'id' => $a->id, 'nomor' => $a->nomor, 'judul' => $a->judul, 'simulasi' => $a->simulasi,
                'jenis' => Katalog::JENIS_SKENARIO[$a->jenis] ?? $a->jenis, 'tingkat' => $a->tingkat,
                'status' => $a->status, 'labelStatus' => Katalog::STATUS_AKTIVASI[$a->status] ?? $a->status,
                'lokasi' => $a->lokasi, 'km' => $a->km, 'waktu' => $a->waktu_lapor->translatedFormat('d M Y H:i'),
                'korban' => (int) $a->korban_count, 'respon' => Respon::durasi($a->detikRespon()),
                'url' => route('darurat.aktivasi.ecc', $a->id),
            ])->all(),
            'ringkas' => Respon::ringkas(),
            'ethane' => Katalog::ETHANE,
            'opsi' => $this->opsiLaporan(),
            'tautan' => [
                'daftar' => route('darurat.aktivasi'), 'simpan' => route('darurat.aktivasi.simpan'),
                'dasbor' => route('darurat.index'), 'medis' => route('darurat.medis'),
            ],
        ]);
    }

    public function simpan(Request $request)
    {
        $v = $this->validasiLaporan($request);
        $cid = $this->perusahaanId();
        $simulasi = (bool) ($v['simulasi'] ?? false);
        $lapor = isset($v['waktu_lapor']) ? Carbon::parse($v['waktu_lapor']) : now();

        $a = DB::transaction(function () use ($v, $cid, $simulasi, $lapor) {
            $a = Aktivasi::create(array_merge($v, [
                'company_id' => $cid, 'simulasi' => $simulasi, 'status' => Aktivasi::AKTIF,
                'nomor' => Respon::nomor($simulasi, $cid, $lapor), 'waktu_lapor' => $lapor, 'user_id' => auth()->id(),
            ]));
            if ($a->zona_id === null && $a->km !== null) {
                $a->update(['zona_id' => Respon::zona($a)?->id]);
            }
            Respon::catat($a, 'status', 'Aktivasi '.($simulasi ? 'simulasi ' : '').'dibuka. '.Katalog::TINGKAT[$a->tingkat].'. Laporan dari '
                .($a->pelapor ?: 'pelapor').' lewat '.(Katalog::KANAL[$a->kanal] ?? $a->kanal).'.', true, $lapor);

            return $a;
        });
        ActivityLog::write('Aktivasi darurat', $a->nomor.' — '.$a->judul, 'darurat');

        return redirect()->route('darurat.aktivasi.ecc', $a->id)->with('ok', 'Aktivasi '.$a->nomor.' dibuka.');
    }

    /* ═══════════ layar ECC ═══════════ */

    public function ecc(Request $request, int $aktivasi)
    {
        $a = Aktivasi::query()->with(['skenario:id,kode,nama', 'zona', 'insiden:id,no_insiden'])->findOrFail($aktivasi);
        $kec = (int) $request->integer('kecepatan') ?: null;
        if ($kec !== null && !in_array($kec, Katalog::KECEPATAN, true)) $kec = null;
        $kini = now();

        $log = LogEcc::query()->where('aktivasi_id', $a->id)->orderByDesc('waktu')->orderByDesc('id')->get();
        $peng = Pengerahan::query()->where('aktivasi_id', $a->id)->orderBy('dikirim')->orderBy('id')->get();
        $korban = Korban::query()->with('faskes:id,nama')->where('aktivasi_id', $a->id)
            ->orderByRaw("case triase when 'P1' then 0 when 'P2' then 1 when 'P3' then 2 else 3 end")->orderBy('id')->get();

        return Inertia::render('Darurat/Ecc', [
            'judul'    => 'ECC · '.$a->nomor,
            'subjudul' => $a->judul,
            'aktivasi' => $this->barisAktivasi($a) + [
                'naskah' => Respon::naskah($a),
                'berjalan' => (int) $a->waktu_lapor->diffInSeconds($a->waktu_ditutup ?? $kini),
                'insiden' => $a->insiden ? ['nomor' => $a->insiden->no_insiden, 'url' => route('investigasi.insiden.detail', $a->insiden->id)] : null,
            ],
            'rekomendasi' => Respon::rekomendasi($a, $kec, $kini),
            'log' => $log->map(fn (LogEcc $l) => [
                'id' => $l->id, 'jam' => $l->waktu->format('H:i:s'), 'tanggal' => $l->waktu->translatedFormat('d M'),
                'jenis' => $l->jenis, 'labelJenis' => Katalog::JENIS_LOG[$l->jenis] ?? $l->jenis,
                'isi' => $l->isi, 'oleh' => $l->oleh, 'otomatis' => $l->otomatis,
            ])->all(),
            'pengerahan' => $peng->map(fn (Pengerahan $p) => [
                'id' => $p->id, 'jenis' => $p->jenis, 'labelJenis' => Katalog::JENIS_PENGERAHAN[$p->jenis] ?? $p->jenis,
                'nama' => $p->nama, 'pic' => $p->pic, 'catatan' => $p->catatan,
                'dikirim' => $p->dikirim->format('H:i'), 'tiba' => $p->tiba?->format('H:i'), 'kembali' => $p->kembali?->format('H:i'),
                'tempuh' => $p->tiba ? Respon::durasi((int) $p->dikirim->diffInSeconds($p->tiba)) : null,
                'urlTiba' => route('darurat.pengerahan.waktu', [$p->id, 'tiba']),
                'urlKembali' => route('darurat.pengerahan.waktu', [$p->id, 'kembali']),
                'urlHapus' => route('darurat.pengerahan.hapus', $p->id),
            ])->all(),
            'korban' => $korban->map(fn (Korban $k) => $this->barisKorban($k, $a))->all(),
            'opsi' => $this->opsiLaporan() + [
                'jenisPengerahan' => Katalog::opsi(Katalog::JENIS_PENGERAHAN),
                'tim' => Tim::query()->orderBy('urutan')->orderBy('nama')->get(['id', 'nama'])->map(fn ($t) => ['nilai' => (string) $t->id, 'label' => $t->nama])->all(),
                'sarana' => Sarana::query()->whereIn('jenis', Respon::SARANA_RESPON)->orderBy('kode')->get(['id', 'kode', 'nama'])
                    ->map(fn ($s) => ['nilai' => (string) $s->id, 'label' => $s->kode.' · '.$s->nama])->all(),
                'mitra' => Mitra::query()->where('aktif', true)->orderBy('urutan')->orderBy('nama')->get(['id', 'nama'])
                    ->map(fn ($m) => ['nilai' => (string) $m->id, 'label' => $m->nama])->all(),
                'kontak' => Kontak::query()->orderBy('urutan')->orderBy('nama')->get(['id', 'nama', 'jenis'])
                    ->map(fn ($k) => ['nilai' => (string) $k->id, 'label' => $k->nama, 'jenis' => $k->jenis])->all(),
                'triase' => collect(Katalog::TRIASE)->map(fn ($t, $k) => ['nilai' => $k, 'label' => $k.' · '.$t['label'], 'warna' => $t['warna']])->values()->all(),
                'kesadaran' => Katalog::opsi(Katalog::KESADARAN),
                'statusKorban' => Katalog::opsi(Katalog::STATUS_KORBAN),
                'kondisi' => collect(Katalog::KONDISI_MEDIS)->map(fn ($k, $no) => ['nilai' => (string) $no, 'label' => $no.'. '.$k['nama']])->values()->all(),
                'jenisLog' => Katalog::opsi(array_intersect_key(Katalog::JENIS_LOG, array_flip(['catatan', 'komunikasi', 'tindakan', 'eskalasi']))),
                'kecepatan' => Katalog::KECEPATAN,
            ],
            'kondisiMedis' => Katalog::KONDISI_MEDIS,
            'triase' => Katalog::TRIASE,
            'tautan' => [
                'daftar' => route('darurat.aktivasi'), 'ubah' => route('darurat.aktivasi.ubah', $a->id),
                'log' => route('darurat.aktivasi.log', $a->id), 'pengerahan' => route('darurat.pengerahan.simpan', $a->id),
                'korban' => route('darurat.korban.simpan', $a->id), 'terkendali' => route('darurat.aktivasi.terkendali', $a->id),
                'tutup' => route('darurat.aktivasi.tutup', $a->id), 'hapus' => route('darurat.aktivasi.hapus', $a->id),
                'cetak' => route('darurat.aktivasi.cetak', $a->id), 'medis' => route('darurat.medis'),
                'ini' => route('darurat.aktivasi.ecc', $a->id),
            ],
        ]);
    }

    public function ubah(Request $request, int $aktivasi)
    {
        $a = $this->terbuka($aktivasi);
        $v = $this->validasiLaporan($request, $a);
        unset($v['simulasi'], $v['waktu_lapor']);

        $lamaTingkat = $a->tingkat;
        $a->fill($v);
        $a->unsetRelation('zona');
        if ($a->zona_id === null && $a->km !== null) {
            $a->zona_id = Kesiapan::zonaUntuk((float) $a->km)?->id;
        }
        $ubah = array_keys($a->getDirty());
        $a->save();

        if ($a->tingkat !== $lamaTingkat) {
            Respon::catat($a, 'eskalasi', ($a->tingkat > $lamaTingkat ? 'Eskalasi' : 'Penurunan').' ke '.Katalog::TINGKAT[$a->tingkat].'.');
        } elseif ($ubah) {
            Respon::catat($a, 'catatan', 'Laporan ETHANE diperbarui.');
        }

        return back(303)->with('ok', 'Laporan '.$a->nomor.' diperbarui.');
    }

    public function log(Request $request, int $aktivasi)
    {
        $a = $this->terbuka($aktivasi);
        $v = $request->validate([
            'jenis' => ['required', Rule::in(['catatan', 'komunikasi', 'tindakan', 'eskalasi'])],
            'isi'   => ['required', 'string', 'max:2000'],
            'jam'   => ['nullable', 'date_format:H:i'],
        ]);
        $waktu = null;
        if (!empty($v['jam'])) {
            $waktu = now()->setTimeFromTimeString($v['jam']);
            if ($waktu->gt(now())) $waktu->subDay();
            if ($waktu->lt($a->waktu_lapor)) $waktu = $a->waktu_lapor->copy();
        }
        Respon::catat($a, $v['jenis'], $v['isi'], false, $waktu);

        return back(303);
    }

    public function terkendali(int $aktivasi)
    {
        $a = $this->terbuka($aktivasi);
        if ($a->status !== Aktivasi::AKTIF) {
            throw ValidationException::withMessages(['status' => 'Aktivasi ini sudah ditandai terkendali.']);
        }
        $a->update(['status' => Aktivasi::TERKENDALI, 'waktu_terkendali' => now()]);
        Respon::catat($a, 'status', 'Keadaan darurat dinyatakan terkendali.');

        return back(303)->with('ok', $a->nomor.' terkendali.');
    }

    /**
     * Menutup aktivasi. Ditolak selama masih ada korban di lokasi:
     * menutup kejadian dengan korban yang belum dievakuasi atau
     * dinyatakan selesai berarti kehilangan jejak orang itu. Regu yang
     * belum tercatat kembali ditandai kembali saat penutupan.
     */
    public function tutup(Request $request, int $aktivasi)
    {
        $a = $this->terbuka($aktivasi);
        $v = $request->validate([
            'ringkasan'    => ['required', 'string', 'max:5000'],
            'pelajaran'    => ['nullable', 'string', 'max:5000'],
            'buat_insiden' => ['nullable', 'boolean'],
        ]);

        $tertinggal = Korban::query()->where('aktivasi_id', $a->id)->whereIn('status', Korban::DI_LOKASI)->pluck('nama');
        if ($tertinggal->isNotEmpty()) {
            throw ValidationException::withMessages(['ringkasan' => 'Masih ada korban di lokasi: '.$tertinggal->join(', ').'. Perbarui statusnya dahulu.']);
        }

        $kini = now();
        $insiden = DB::transaction(function () use ($a, $v, $kini) {
            Pengerahan::query()->where('aktivasi_id', $a->id)->whereNull('kembali')->update(['kembali' => $kini]);
            $a->update([
                'status' => Aktivasi::DITUTUP, 'waktu_ditutup' => $kini,
                'waktu_terkendali' => $a->waktu_terkendali ?? $kini,
                'ringkasan' => $v['ringkasan'], 'pelajaran' => $v['pelajaran'] ?? null,
            ]);
            Respon::catat($a, 'status', 'Aktivasi ditutup.', true, $kini);

            if (!empty($v['buat_insiden']) && !$a->simulasi && $a->insiden_id === null) {
                return $this->teruskanKeInvestigasi($a);
            }

            return null;
        });

        ActivityLog::write('Tutup aktivasi darurat', $a->nomor, 'darurat');

        return back(303)->with('ok', $a->nomor.' ditutup.'.($insiden ? ' Insiden '.$insiden->no_insiden.' tercatat di Investigasi.' : ''));
    }

    /** Hanya simulasi yang dapat dihapus; aktivasi nyata adalah rekaman. */
    public function hapus(int $aktivasi)
    {
        $a = Aktivasi::query()->findOrFail($aktivasi);
        abort_unless($a->simulasi, 403, 'Aktivasi nyata tidak dapat dihapus.');
        ActivityLog::write('Hapus simulasi aktivasi', $a->nomor, 'darurat');
        $a->delete();

        return redirect()->route('darurat.aktivasi')->with('ok', 'Simulasi '.$a->nomor.' dihapus.');
    }

    /* ═══════════ pengerahan ═══════════ */

    public function pengerahanSimpan(Request $request, int $aktivasi)
    {
        $a = $this->terbuka($aktivasi);
        $v = $request->validate([
            'jenis'     => ['required', Rule::in(array_keys(Katalog::JENIS_PENGERAHAN))],
            'tim_id'    => ['nullable', 'integer'],
            'sarana_id' => ['nullable', 'integer'],
            'mitra_id'  => ['nullable', 'integer'],
            'kontak_id' => ['nullable', 'integer'],
            'nama'      => ['nullable', 'string', 'max:150'],
            'pic'       => ['nullable', 'string', 'max:150'],
            'catatan'   => ['nullable', 'string', 'max:300'],
        ]);

        $rujukan = ['regu' => ['tim_id', Tim::class, 'nama'], 'sarana' => ['sarana_id', Sarana::class, 'nama'],
            'mitra' => ['mitra_id', Mitra::class, 'nama'], 'luar' => ['kontak_id', Kontak::class, 'nama']][$v['jenis']];
        [$kolom, $kelas, $medan] = $rujukan;
        $baris = !empty($v[$kolom]) ? $kelas::query()->find($v[$kolom]) : null;
        if (!empty($v[$kolom]) && !$baris) {
            throw ValidationException::withMessages([$kolom => 'Pilihan tidak ditemukan.']);
        }
        $nama = $baris ? ($baris instanceof Sarana ? $baris->kode.' · '.$baris->nama : $baris->{$medan}) : trim((string) ($v['nama'] ?? ''));
        if ($nama === '') {
            throw ValidationException::withMessages(['nama' => 'Pilih dari daftar atau isi nama yang dikerahkan.']);
        }

        $kini = now();
        DB::transaction(function () use ($a, $v, $kolom, $baris, $nama, $kini) {
            Pengerahan::create([
                'company_id' => $a->company_id, 'aktivasi_id' => $a->id, 'jenis' => $v['jenis'],
                'tim_id' => null, 'sarana_id' => null, 'mitra_id' => null, 'kontak_id' => null,
                $kolom => $baris?->id, 'nama' => $nama, 'pic' => $v['pic'] ?? null, 'catatan' => $v['catatan'] ?? null, 'dikirim' => $kini,
            ]);
            if ($a->waktu_dispatch === null) $a->update(['waktu_dispatch' => $kini]);
            Respon::catat($a, 'pengerahan', 'Dikerahkan: '.$nama.' ('.Katalog::JENIS_PENGERAHAN[$v['jenis']].')'.(!empty($v['pic']) ? ', PIC '.$v['pic'] : '').'.', true, $kini);
        });

        return back(303);
    }

    public function pengerahanWaktu(int $pengerahan, string $titik)
    {
        $p = Pengerahan::query()->findOrFail($pengerahan);
        $a = $this->terbuka($p->aktivasi_id);
        if ($p->{$titik} !== null) {
            throw ValidationException::withMessages([$titik => 'Jam '.$titik.' sudah tercatat.']);
        }
        if ($titik === 'kembali' && $p->tiba === null) {
            throw ValidationException::withMessages(['kembali' => 'Catat jam tiba lebih dahulu.']);
        }

        $kini = now();
        DB::transaction(function () use ($p, $a, $titik, $kini) {
            $p->update([$titik => $kini]);
            if ($titik === 'tiba' && $a->waktu_tiba === null) $a->update(['waktu_tiba' => $kini]);
            Respon::catat($a, 'pengerahan', $p->nama.($titik === 'tiba' ? ' tiba di lokasi.' : ' kembali ke pos.'), true, $kini);
        });

        return back(303);
    }

    public function pengerahanHapus(int $pengerahan)
    {
        $p = Pengerahan::query()->findOrFail($pengerahan);
        $a = $this->terbuka($p->aktivasi_id);
        Respon::catat($a, 'pengerahan', 'Pengerahan '.$p->nama.' dibatalkan.');
        $p->delete();

        return back(303);
    }

    /* ═══════════ korban ═══════════ */

    public function korbanSimpan(Request $request, int $aktivasi)
    {
        $a = $this->terbuka($aktivasi);
        $v = $this->validasiKorban($request);
        $kini = now();

        DB::transaction(function () use ($a, $v, $kini) {
            $k = Korban::create($v + ['company_id' => $a->company_id, 'aktivasi_id' => $a->id, 'ditemukan' => $kini]);
            $this->stempelKorban($k, null, $kini);
            $jumlah = Korban::query()->where('aktivasi_id', $a->id)->count();
            if ($jumlah > $a->jumlah_korban) $a->update(['jumlah_korban' => $jumlah]);
            Respon::catat($a, 'korban', 'Korban dicatat: '.$k->nama.', triase '.$k->triase.'.', true, $kini);
        });

        return back(303);
    }

    public function korbanUbah(Request $request, int $korban)
    {
        $k = Korban::query()->findOrFail($korban);
        $a = $this->terbuka($k->aktivasi_id);
        $v = $this->validasiKorban($request);
        $lama = ['triase' => $k->triase, 'status' => $k->status, 'kontak_id' => $k->kontak_id];
        $kini = now();

        DB::transaction(function () use ($k, $a, $v, $lama, $kini) {
            $k->update($v);
            $this->stempelKorban($k, $lama['status'], $kini);

            $ubah = [];
            if ($k->triase !== $lama['triase']) $ubah[] = 'triase '.$lama['triase'].' menjadi '.$k->triase;
            if ($k->status !== $lama['status']) $ubah[] = 'status '.(Katalog::STATUS_KORBAN[$k->status] ?? $k->status);
            if ($k->kontak_id !== $lama['kontak_id'] && $k->kontak_id) $ubah[] = 'rujukan ke '.$k->faskes?->nama;
            if ($ubah) Respon::catat($a, 'korban', $k->nama.': '.implode(', ', $ubah).'.', true, $kini);
        });

        return back(303);
    }

    public function korbanHapus(int $korban)
    {
        $k = Korban::query()->findOrFail($korban);
        $a = $this->terbuka($k->aktivasi_id);
        Respon::catat($a, 'korban', 'Catatan korban '.$k->nama.' dihapus.');
        $k->delete();

        return back(303);
    }

    /* ═══════════ cetak ═══════════ */

    public function cetak(Request $request, int $aktivasi)
    {
        $a = Aktivasi::query()->with(['zona', 'skenario:id,kode,nama', 'insiden:id,no_insiden'])->findOrFail($aktivasi);
        $c = $this->perusahaanKop($request);

        return Inertia::render('Print/DaruratAktivasi', [
            'dok' => KopDokumen::cetak('darurat-aktivasi', $c),
            'aktivasi' => $this->barisAktivasi($a) + ['insiden' => $a->insiden?->no_insiden],
            'log' => LogEcc::query()->where('aktivasi_id', $a->id)->orderBy('waktu')->orderBy('id')->get()
                ->map(fn (LogEcc $l) => ['jam' => $l->waktu->format('d/m H:i'), 'jenis' => Katalog::JENIS_LOG[$l->jenis] ?? $l->jenis, 'isi' => $l->isi, 'oleh' => $l->oleh])->all(),
            'pengerahan' => Pengerahan::query()->where('aktivasi_id', $a->id)->orderBy('dikirim')->get()
                ->map(fn (Pengerahan $p) => [
                    'nama' => $p->nama, 'jenis' => Katalog::JENIS_PENGERAHAN[$p->jenis] ?? $p->jenis, 'pic' => $p->pic,
                    'dikirim' => $p->dikirim->format('H:i'), 'tiba' => $p->tiba?->format('H:i'), 'kembali' => $p->kembali?->format('H:i'),
                ])->all(),
            'korban' => Korban::query()->with('faskes:id,nama')->where('aktivasi_id', $a->id)->orderBy('triase')->orderBy('id')->get()
                ->map(fn (Korban $k) => $this->barisKorban($k, $a))->all(),
            'kembali' => route('darurat.aktivasi.ecc', $a->id),
        ]);
    }

    /* ═══════════ panduan medis ═══════════ */

    public function medis()
    {
        return Inertia::render('Darurat/Medis', [
            'judul'    => 'Panduan Medis Golden Time',
            'subjudul' => 'Triase P1 sampai P4, kondisi darurat dan tindakan awalnya, alur respon, dan ETHANE',
            'triase' => Katalog::TRIASE,
            'kondisi' => collect(Katalog::KONDISI_MEDIS)->map(fn ($k, $no) => $k + ['no' => $no])->values()->all(),
            'ethane' => Katalog::ETHANE,
            'alur' => Katalog::ALUR_RESPON,
            'prinsip' => Katalog::PRINSIP_3A,
            'kriteria' => Katalog::KRITERIA_RUJUKAN,
            'kesadaran' => Katalog::KESADARAN,
            'tautan' => ['dasbor' => route('darurat.index'), 'aktivasi' => route('darurat.aktivasi'), 'zona' => route('darurat.zona')],
        ]);
    }

    /* ═══════════ bantuan ═══════════ */

    private function terbuka(int $id): Aktivasi
    {
        $a = Aktivasi::query()->findOrFail($id);
        if (!$a->terbuka()) {
            throw ValidationException::withMessages(['status' => 'Aktivasi '.$a->nomor.' sudah ditutup.']);
        }

        return $a;
    }

    /** @return array<string,mixed> */
    private function validasiLaporan(Request $request, ?Aktivasi $diri = null): array
    {
        $v = $request->validate([
            'simulasi'      => ['nullable', 'boolean'],
            'judul'         => ['required', 'string', 'max:200'],
            'jenis'         => ['required', Rule::in(array_keys(Katalog::JENIS_SKENARIO))],
            'skenario_id'   => ['nullable', 'integer'],
            'tingkat'       => ['required', 'integer', Rule::in(array_keys(Katalog::TINGKAT))],
            'lokasi'        => ['required', 'string', 'max:200'],
            'km'            => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'zona_id'       => ['nullable', 'integer'],
            'kejadian'      => ['nullable', 'string', 'max:300'],
            'bahaya'        => ['nullable', 'string', 'max:2000'],
            'akses'         => ['nullable', 'string', 'max:300'],
            'jumlah_korban' => ['nullable', 'integer', 'min:0', 'max:999'],
            'kebutuhan'     => ['nullable', 'string', 'max:300'],
            'pelapor'       => ['nullable', 'string', 'max:150'],
            'kanal'         => ['required', Rule::in(array_keys(Katalog::KANAL))],
            'komandan'      => ['nullable', 'string', 'max:150'],
            'waktu_lapor'   => ['nullable', 'date', 'before_or_equal:now'],
        ]);
        $v['jumlah_korban'] = (int) ($v['jumlah_korban'] ?? 0);

        if (!empty($v['skenario_id']) && !Skenario::query()->whereKey($v['skenario_id'])->exists()) {
            throw ValidationException::withMessages(['skenario_id' => 'Skenario tidak ditemukan.']);
        }
        if (!empty($v['zona_id']) && !Zona::query()->whereKey($v['zona_id'])->exists()) {
            throw ValidationException::withMessages(['zona_id' => 'Zona tidak ditemukan.']);
        }
        $v['skenario_id'] = $v['skenario_id'] ?? null;
        $v['zona_id'] = $v['zona_id'] ?? null;

        return $v;
    }

    /** @return array<string,mixed> */
    private function validasiKorban(Request $request): array
    {
        $v = $request->validate([
            'nama'       => ['required', 'string', 'max:150'],
            'perusahaan' => ['nullable', 'string', 'max:150'],
            'jabatan'    => ['nullable', 'string', 'max:150'],
            'triase'     => ['required', Rule::in(array_keys(Katalog::TRIASE))],
            'kesadaran'  => ['nullable', Rule::in(array_keys(Katalog::KESADARAN))],
            'kondisi'    => ['nullable', 'array', 'max:24'],
            'kondisi.*'  => ['integer', Rule::in(array_keys(Katalog::KONDISI_MEDIS))],
            'keluhan'    => ['nullable', 'string', 'max:2000'],
            'tindakan'   => ['nullable', 'string', 'max:2000'],
            'status'     => ['nullable', Rule::in(array_keys(Katalog::STATUS_KORBAN))],
            'kontak_id'  => ['nullable', 'integer'],
            'catatan'    => ['nullable', 'string', 'max:300'],
        ]);
        $v['status'] ??= 'di_tkp';
        $v['kondisi'] = array_values(array_unique(array_map('intval', $v['kondisi'] ?? [])));
        sort($v['kondisi']);

        if (!empty($v['kontak_id']) && !Kontak::query()->whereKey($v['kontak_id'])->exists()) {
            throw ValidationException::withMessages(['kontak_id' => 'Faskes tidak ditemukan.']);
        }
        $v['kontak_id'] = $v['kontak_id'] ?? null;
        if (in_array($v['status'], ['dirujuk', 'di_faskes'], true) && $v['kontak_id'] === null) {
            throw ValidationException::withMessages(['kontak_id' => 'Pilih faskes tujuan rujukan.']);
        }

        return $v;
    }

    /**
     * Jam penanganan, berangkat, dan tiba di faskes diisi dari perubahan
     * status, sekali saja: jam pertama yang tercatat tidak ditimpa
     * perubahan berikutnya.
     */
    private function stempelKorban(Korban $k, ?string $lama, Carbon $kini): void
    {
        $isi = [];
        if ($k->status !== 'di_tkp' && $k->ditangani === null) $isi['ditangani'] = $kini;
        if (in_array($k->status, ['dirujuk', 'di_faskes'], true) && $k->berangkat === null) $isi['berangkat'] = $kini;
        if ($k->status === 'di_faskes' && $k->tiba_faskes === null) $isi['tiba_faskes'] = $kini;
        if ($isi) $k->update($isi);
    }

    /** Teruskan aktivasi nyata menjadi insiden berstatus dilaporkan, berikut korbannya. */
    private function teruskanKeInvestigasi(Aktivasi $a): Insiden
    {
        $log = LogEcc::query()->where('aktivasi_id', $a->id)->orderBy('waktu')->orderBy('id')->get();
        $kronologi = $log->map(fn (LogEcc $l) => $l->waktu->format('H:i').'  '.$l->isi)->join("\n");
        $korban = Korban::query()->where('aktivasi_id', $a->id)->orderBy('id')->get();

        $i = Insiden::create([
            'company_id' => $a->company_id,
            'no_insiden' => NomorInvestigasi::terbitkan(NomorInvestigasi::INSIDEN),
            'judul' => $a->judul,
            'tanggal_kejadian' => $a->waktu_lapor->toDateString(),
            'waktu_kejadian' => $a->waktu_lapor->format('H:i'),
            'dilaporkan_pada' => now(),
            'lokasi_rinci' => mb_substr($a->lokasi.($a->km !== null ? ', KM '.$a->km : ''), 0, 200),
            'pelapor_id' => auth()->id(),
            'kronologi' => mb_substr('Diteruskan dari aktivasi darurat '.$a->nomor.".\n\n".$kronologi, 0, 5000),
            'tindakan_segera' => mb_substr($a->ringkasan ?? '', 0, 2000),
            'status' => 'dilaporkan',
        ]);
        foreach ($korban as $k) {
            InsidenOrang::create([
                'insiden_id' => $i->id, 'nama' => $k->nama, 'jabatan' => $k->jabatan, 'perusahaan' => $k->perusahaan,
                'peran' => 'korban',
                'rincian_cedera' => trim('Triase '.$k->triase.'. '.collect($k->kondisi ?? [])->map(fn ($n) => Katalog::KONDISI_MEDIS[$n]['nama'] ?? null)->filter()->join(', ').'. '.($k->keluhan ?? '')),
            ]);
        }
        $a->update(['insiden_id' => $i->id]);
        Jejak::catat('Insiden dilaporkan', $i->judul.' (dari aktivasi '.$a->nomor.')', null, $i->id);
        Respon::catat($a, 'status', 'Diteruskan ke Investigasi sebagai insiden '.$i->no_insiden.'.');

        return $i;
    }

    /** @return array<string,mixed> */
    private function barisAktivasi(Aktivasi $a): array
    {
        return [
            'id' => $a->id, 'nomor' => $a->nomor, 'simulasi' => $a->simulasi, 'judul' => $a->judul,
            'jenis' => $a->jenis, 'labelJenis' => Katalog::JENIS_SKENARIO[$a->jenis] ?? $a->jenis,
            'skenario_id' => $a->skenario_id, 'skenario' => $a->skenario ? $a->skenario->kode.' · '.$a->skenario->nama : null,
            'tingkat' => $a->tingkat, 'labelTingkat' => Katalog::TINGKAT[$a->tingkat] ?? (string) $a->tingkat,
            'status' => $a->status, 'labelStatus' => Katalog::STATUS_AKTIVASI[$a->status] ?? $a->status,
            'lokasi' => $a->lokasi, 'km' => $a->km, 'zona_id' => $a->zona_id, 'zona' => $a->zona ? $a->zona->kode.' · '.$a->zona->nama : null,
            'kejadian' => $a->kejadian, 'bahaya' => $a->bahaya, 'akses' => $a->akses, 'jumlah_korban' => $a->jumlah_korban,
            'kebutuhan' => $a->kebutuhan, 'pelapor' => $a->pelapor, 'kanal' => $a->kanal, 'labelKanal' => Katalog::KANAL[$a->kanal] ?? $a->kanal,
            'komandan' => $a->komandan,
            'waktuLapor' => $a->waktu_lapor->translatedFormat('d M Y H:i'),
            'jam' => [
                'lapor' => $a->waktu_lapor->format('H:i'), 'dispatch' => $a->waktu_dispatch?->format('H:i'),
                'tiba' => $a->waktu_tiba?->format('H:i'), 'terkendali' => $a->waktu_terkendali?->format('H:i'),
                'ditutup' => $a->waktu_ditutup?->format('H:i'),
            ],
            'respon' => Respon::durasi($a->detikRespon()),
            'ringkasan' => $a->ringkasan, 'pelajaran' => $a->pelajaran,
        ];
    }

    /** @return array<string,mixed> */
    private function barisKorban(Korban $k, Aktivasi $a): array
    {
        return [
            'id' => $k->id, 'nama' => $k->nama, 'perusahaan' => $k->perusahaan, 'jabatan' => $k->jabatan,
            'triase' => $k->triase, 'warna' => Katalog::TRIASE[$k->triase]['warna'] ?? 'stone',
            'kesadaran' => $k->kesadaran, 'labelKesadaran' => $k->kesadaran ? (Katalog::KESADARAN[$k->kesadaran] ?? $k->kesadaran) : null,
            'kondisi' => array_values($k->kondisi ?? []),
            'labelKondisi' => collect($k->kondisi ?? [])->map(fn ($n) => Katalog::KONDISI_MEDIS[$n]['nama'] ?? null)->filter()->values()->all(),
            'keluhan' => $k->keluhan, 'tindakan' => $k->tindakan, 'catatan' => $k->catatan,
            'status' => $k->status, 'labelStatus' => Katalog::STATUS_KORBAN[$k->status] ?? $k->status,
            'kontak_id' => $k->kontak_id, 'faskes' => $k->faskes?->nama,
            'ditemukan' => $k->ditemukan?->format('H:i'), 'ditangani' => $k->ditangani?->format('H:i'),
            'berangkat' => $k->berangkat?->format('H:i'), 'tibaFaskes' => $k->tiba_faskes?->format('H:i'),
            'tangani' => Respon::durasi(Respon::detikTangani($k, $a)),
            'mendesak' => Respon::mendesak($k),
            'urlUbah' => route('darurat.korban.ubah', $k->id), 'urlHapus' => route('darurat.korban.hapus', $k->id),
        ];
    }

    /** @return array<string,mixed> */
    private function opsiLaporan(): array
    {
        return [
            'jenis' => Katalog::opsi(Katalog::JENIS_SKENARIO),
            'tingkat' => Katalog::opsi(Katalog::TINGKAT),
            'kanal' => Katalog::opsi(Katalog::KANAL),
            'skenario' => Skenario::query()->orderBy('kode')->get(['id', 'kode', 'nama', 'jenis', 'tingkat'])
                ->map(fn ($s) => ['nilai' => (string) $s->id, 'label' => $s->kode.' · '.$s->nama, 'jenis' => $s->jenis, 'tingkat' => (int) $s->tingkat])->all(),
            'zona' => Zona::query()->orderBy('km_awal')->get(['id', 'kode', 'nama', 'km_awal', 'km_akhir'])
                ->map(fn ($z) => ['nilai' => (string) $z->id, 'label' => $z->kode.' · '.$z->nama.' (KM '.$z->km_awal.'–'.$z->km_akhir.')'])->all(),
        ];
    }

    private function perusahaanId(): ?int
    {
        $u = auth()->user();

        return $u?->isAdmin() ? (Perusahaan::terpilih($u) ?? $u->company_id) : $u?->company_id;
    }
}
