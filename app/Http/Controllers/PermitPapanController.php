<?php

namespace App\Http\Controllers;

use App\Models\{ActivityLog, Company, IzinAmbang, IzinIsolasi, IzinKerja, IzinPapan, IzinPekerja};
use App\Support\{Alur, KopDokumen, Waktu};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Izin Kerja tahap C (Update 69): lembar izin bercetak QR, halaman cek
 * publik dari QR itu, dan papan izin aktif untuk layar ruang kendali.
 *
 * Halaman publik dibuka tanpa masuk. Karena itu semua kuerinya ditulis
 * dengan company_id secara tegas, dan yang ditampilkan dibatasi pada
 * yang memang tertempel di lokasi: nomor, jenis, lokasi, masa berlaku,
 * pengawas, dan jumlah orang serta gembok. Nama pekerja tidak pernah
 * ditampilkan.
 */
class PermitPapanController extends Controller
{
    /* ═══════════ lembar izin (cetak) ═══════════ */

    public function lembar(IzinKerja $izin)
    {
        $izin->load(['periksa', 'gas', 'isolasi', 'pekerja', 'jeda', 'perpanjangan', 'serahTerima', 'penutup']);
        $ambang = IzinAmbang::berlaku(IzinAmbang::all());

        return Inertia::render('Print/IzinLembar', [
            'dok' => KopDokumen::untuk('lembar-izin-kerja', $this->perusahaanKop()),
            'izin' => $izin->toView($ambang),
            'isolasi' => $izin->isolasi->map(fn (IzinIsolasi $i) => $i->toView())->values(),
            'pekerja' => $izin->pekerja->map(fn (IzinPekerja $p) => $p->toView())->values(),
            'serahTerima' => $izin->serahTerima->map->toView()->values(),
            'cek' => route('izin-publik.cek', $izin->token),
            'kembali' => route('izin.detail', $izin->id),
        ]);
    }

    /* ═══════════ kelola papan ═══════════ */

    public function papan()
    {
        $boleh = Alur::peninjau(auth()->user());

        return Inertia::render('Izin/Papan', [
            'papan' => IzinPapan::query()->orderBy('nama')->get()->map(fn (IzinPapan $p) => [
                'id' => $p->id, 'nama' => $p->nama, 'lokasi' => $p->lokasi, 'aktif' => $p->aktif,
                'url' => route('izin-publik.papan', $p->token),
            ])->values(),
            'bolehKelola' => $boleh,
            'tautan' => [
                'simpan' => route('izin.papan.simpan'),
                'ubah' => route('izin.papan.ubah', ['papan' => '__ID__']),
                'hapus' => route('izin.papan.hapus', ['papan' => '__ID__']),
                'daftar' => route('izin.daftar'),
            ],
        ]);
    }

    public function simpanPapan(Request $request)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:120'],
            'lokasi' => ['nullable', 'string', 'max:150'],
        ]);

        IzinPapan::create($data + ['aktif' => true]);
        ActivityLog::write('Buat papan izin', $data['nama'], 'izin');

        return back()->with('ok', 'Papan izin dibuat. Tempel QR-nya atau buka alamatnya di layar ruang kendali.');
    }

    public function ubahPapan(Request $request, IzinPapan $papan)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);

        $papan->update($request->validate([
            'nama' => ['sometimes', 'required', 'string', 'max:120'],
            'lokasi' => ['nullable', 'string', 'max:150'],
            'aktif' => ['sometimes', 'boolean'],
        ]));

        return back()->with('ok', $papan->aktif ? 'Papan diperbarui.' : 'Papan dinonaktifkan; alamat QR-nya tidak lagi terbuka.');
    }

    public function hapusPapan(IzinPapan $papan)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);

        $papan->delete();

        return back()->with('ok', 'Papan dihapus; alamat QR-nya mati.');
    }

    /* ═══════════ publik ═══════════ */

    /** Cek dari QR di lembar izin: boleh bekerja sekarang atau tidak. */
    public function cek(string $token)
    {
        $izin = IzinKerja::withoutGlobalScopes()->where('token', $token)->first();
        abort_unless($izin, 404);

        $this->muatTanpaScope($izin);
        $c = Company::query()->find($izin->company_id);
        $cek = $izin->keadaanCek();
        $gas = $izin->ujiTerakhir();

        return Inertia::render('Izin/Cek', [
            'cek' => $cek,
            'izin' => [
                'nomor' => $izin->nomor, 'jenis' => $izin->jenis, 'lokasi' => $izin->lokasi, 'uraian' => $izin->uraian,
                'mulai' => $izin->mulai?->format('d M Y H:i'), 'selesai' => $izin->selesai?->format('d M Y H:i'),
                'pengawas' => $izin->pengawas_lapangan, 'pelaksana' => $izin->pelaksana,
                'orang' => $izin->pekerjaDiDalam()->count(), 'jumlahPekerja' => $izin->jumlah_pekerja,
                'gembok' => $izin->isolasiTerpasang()->count(), 'perluIsolasi' => $izin->perluIsolasi(),
                'perluUjiGas' => $izin->perluUjiGas(),
                'gasTerakhir' => $gas?->waktu_uji?->format('d M H:i'),
                'perusahaan' => $c?->nama_pendek ?: $c?->name,
            ],
            'diperiksa' => Waktu::kini()->format('d M Y H:i'),
        ]);
    }

    /** Papan izin aktif untuk layar ruang kendali atau pos. */
    public function papanPublik(Request $request, string $token)
    {
        $p = IzinPapan::withoutGlobalScopes()->where('token', $token)->where('aktif', true)->first();
        abort_unless($p, 404);

        $cid = $p->company_id;
        $c = Company::query()->find($cid);
        // Jam setempat: mulai dan selesai izin adalah jam dinding (JamSetempat).
        $kini = Waktu::kini();

        $izin = IzinKerja::withoutGlobalScopes()->where('company_id', $cid)
            ->where('status', Alur::DISETUJUI)->whereNull('ditutup_pada')
            ->where('mulai', '<=', $kini->copy()->addHours(12))
            ->where('selesai', '>=', $kini->copy()->subDay())
            ->when($p->lokasi, fn (Builder $q) => $q->where('lokasi', 'like', '%'.$p->lokasi.'%'))
            ->orderBy('selesai')->limit(80)->get();

        $baris = $izin->map(function (IzinKerja $i) use ($kini) {
            $this->muatTanpaScope($i);
            $cek = $i->keadaanCek($kini);

            return [
                'nomor' => $i->nomor, 'jenis' => $i->jenis, 'lokasi' => $i->lokasi, 'uraian' => $i->uraian,
                'mulai' => $i->mulai?->format('d M H:i'), 'selesai' => $i->selesai?->format('d M H:i'),
                'sisaMenit' => $i->keadaanWaktu($kini)['sisaMenit'],
                'pengawas' => $i->pengawas_lapangan, 'orang' => $i->pekerjaDiDalam()->count(),
                'gembok' => $i->isolasiTerpasang()->count(), 'kode' => $cek['kode'], 'label' => $cek['label'],
            ];
        })->sortBy(fn ($b) => ['dihentikan' => 0, 'lewat' => 1, 'gas-basi' => 2, 'berlaku' => 3, 'belum-mulai' => 4][$b['kode']] ?? 5)->values();

        return Inertia::render('Izin/PapanPublik', [
            'papan' => ['nama' => $p->nama, 'lokasi' => $p->lokasi, 'perusahaan' => $c?->nama_pendek ?: $c?->name],
            'baris' => $baris,
            'ringkas' => [
                'berlaku' => $baris->where('kode', 'berlaku')->count(),
                'dihentikan' => $baris->where('kode', 'dihentikan')->count(),
                'lewat' => $baris->where('kode', 'lewat')->count(),
                'gasBasi' => $baris->where('kode', 'gas-basi')->count(),
                'orang' => $baris->sum('orang'),
                'gembok' => $baris->sum('gembok'),
            ],
            'diperbarui' => $kini->format('H:i'),
        ]);
    }

    /** Relasi yang dibaca keadaanCek(), dimuat tanpa scope perusahaan (tidak ada pengguna masuk). */
    private function muatTanpaScope(IzinKerja $i): void
    {
        $tanpa = fn ($q) => $q->withoutGlobalScopes();
        $i->load(['gas' => $tanpa, 'isolasi' => $tanpa, 'pekerja' => $tanpa, 'jeda' => $tanpa]);
    }
}
