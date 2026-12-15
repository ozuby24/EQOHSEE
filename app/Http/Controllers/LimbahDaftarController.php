<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\LimbahJenis;
use App\Models\LimbahMasuk;
use App\Models\LimbahPihak;
use App\Models\LimbahTps;
use App\Rules\BukanMasaDepan;
use App\Support\LimbahB3;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Limbah B3 (Update 82): data jenis limbah, TPS, dan pihak berizin.
 * Hanya admin, KTT, dan petugas OHSE yang mengubahnya; seluruh
 * pengguna modul dapat membacanya.
 */
class LimbahDaftarController extends Controller
{
    public function index()
    {
        $hari = LimbahB3::hari(Waktu::kini());
        $jenis = LimbahJenis::query()->orderBy('kode')->orderBy('nama')->get();
        $tps = LimbahTps::query()->orderBy('kode')->get();
        $pihak = LimbahPihak::query()->orderBy('peran')->orderBy('nama')->get();
        $terpakai = LimbahMasuk::query()->selectRaw('jenis_id, count(*) as n')->groupBy('jenis_id')->pluck('n', 'jenis_id');

        return Inertia::render('Lingkungan/LimbahDaftar', [
            'judul'    => 'Data Limbah B3',
            'subjudul' => 'Jenis limbah yang dihasilkan, TPS beserta persetujuannya, dan pihak penerima berizin',

            'jenis' => $jenis->map(function (LimbahJenis $j) use ($hari, $terpakai) {
                $laju = LimbahB3::laju($j, $hari);
                $masa = LimbahB3::masaSimpan($j, $laju);

                return $j->toView() + [
                    'lajuKini'  => $laju,
                    'masaKini'  => $masa['hari'],
                    'masaDasar' => $masa['dasar'],
                    'terpakai'  => (int) ($terpakai[$j->id] ?? 0),
                ];
            })->values(),
            'tps'   => $tps->map(fn (LimbahTps $t) => $t->toView())->values(),
            'pihak' => $pihak->map(fn (LimbahPihak $p) => $p->toView($hari))->values(),
            'opsi'  => [
                'kategori'      => collect(LimbahB3::KATEGORI)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'sumber'        => collect(LimbahB3::SUMBER)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'karakteristik' => collect(LimbahB3::KARAKTERISTIK)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'wujud'         => collect(LimbahB3::WUJUD)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'satuan'        => collect(LimbahB3::SATUAN)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'fasilitas'     => collect(LimbahB3::FASILITAS)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'peran'         => collect(LimbahB3::PERAN)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
                'umum'          => LimbahB3::DAFTAR_UMUM,
                'hariIzin'      => LimbahB3::HARI_IZIN,
            ],
            'bolehKelola' => LimbahB3::bolehKelola(auth()->user()),
            'tautan' => LimbahController::tautanNav() + [
                'simpanJenis' => route('lingkungan.limbah.jenis.simpan'),
                'ubahJenis'   => route('lingkungan.limbah.jenis.ubah', ['jenis' => '__ID__']),
                'simpanTps'   => route('lingkungan.limbah.tps.simpan'),
                'ubahTps'     => route('lingkungan.limbah.tps.ubah', ['tps' => '__ID__']),
                'simpanPihak' => route('lingkungan.limbah.pihak.simpan'),
                'ubahPihak'   => route('lingkungan.limbah.pihak.ubah', ['pihak' => '__ID__']),
            ],
        ]);
    }

    /* ══════════════ jenis limbah ══════════════ */

    /** @return array<string,mixed> */
    private function dataJenis(Request $request): array
    {
        $data = $request->validate([
            'kode'             => ['required', 'string', 'max:20'],
            'nama'             => ['required', 'string', 'max:150'],
            'kategori'         => ['required', 'integer', Rule::in(array_keys(LimbahB3::KATEGORI))],
            'sumber'           => ['required', Rule::in(array_keys(LimbahB3::SUMBER))],
            'karakteristik'    => ['nullable', 'array'],
            'karakteristik.*'  => ['string', Rule::in(array_keys(LimbahB3::KARAKTERISTIK))],
            'wujud'            => ['required', Rule::in(array_keys(LimbahB3::WUJUD))],
            'satuan'           => ['required', Rule::in(array_keys(LimbahB3::SATUAN))],
            'kg_per_satuan'    => ['required', 'numeric', 'min:0.001', 'max:100000'],
            'laju_kg_hari'     => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'masa_simpan_hari' => ['nullable', 'integer', 'min:1', 'max:365'],
            'aktif'            => ['nullable', 'boolean'],
            'keterangan'       => ['nullable', 'string', 'max:1000'],
        ], [], ['kg_per_satuan' => 'berat per satuan', 'laju_kg_hari' => 'laju harian', 'masa_simpan_hari' => 'masa simpan']);

        $data['kode'] = trim($data['kode']);
        $data['karakteristik'] = array_values(array_unique($data['karakteristik'] ?? []));
        $data['aktif'] = (bool) ($data['aktif'] ?? true);
        if ($data['satuan'] === 'kg') $data['kg_per_satuan'] = 1;

        return $data;
    }

    private function pastikanKodeUnik(string $kode, ?int $kecuali = null): void
    {
        $ada = LimbahJenis::query()->where('kode', $kode)->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali))->exists();
        if ($ada) throw ValidationException::withMessages(['kode' => "Kode {$kode} sudah terdaftar. Bedakan namanya bila satu kode dipakai beberapa aliran limbah, misalnya B105d-1."]);
    }

    public function simpanJenis(Request $request)
    {
        abort_unless(LimbahB3::bolehKelola($request->user()), 403);
        $data = $this->dataJenis($request);
        $this->pastikanKodeUnik($data['kode']);

        $j = LimbahJenis::query()->create($data + ['company_id' => LimbahB3::perusahaanKini($request->user())]);
        ActivityLog::write('Tambah jenis limbah B3', $j->label(), 'lingkungan');

        return back()->with('ok', "Jenis {$j->label()} ditambahkan.");
    }

    public function ubahJenis(Request $request, LimbahJenis $jenis)
    {
        abort_unless(LimbahB3::bolehKelola($request->user()), 403);
        $data = $this->dataJenis($request);
        $this->pastikanKodeUnik($data['kode'], $jenis->id);

        /* Jumlah di logbook dicatat dalam satuan jenisnya. Satuan yang diganti
           sesudah ada catatan mengubah arti seluruh angka lamanya. */
        $tercatat = LimbahMasuk::query()->where('jenis_id', $jenis->id)->exists();
        if ($tercatat && ($data['satuan'] !== $jenis->satuan || abs((float) $data['kg_per_satuan'] - (float) $jenis->kg_per_satuan) > 0.0005)) {
            throw ValidationException::withMessages(['satuan' => 'Satuan dan berat per satuan tidak dapat diubah setelah jenis ini dipakai di logbook. Buat jenis baru bila cara mencatatnya berubah.']);
        }

        $jenis->update($data);
        ActivityLog::write('Ubah jenis limbah B3', $jenis->label(), 'lingkungan');

        return back()->with('ok', "Jenis {$jenis->label()} diperbarui. Batas simpan kelompok yang sudah tercatat tidak berubah.");
    }

    /* ══════════════ TPS ══════════════ */

    /** @return array<string,mixed> */
    private function dataTps(Request $request): array
    {
        $data = $request->validate([
            'kode'                => ['required', 'string', 'max:30'],
            'nama'                => ['required', 'string', 'max:150'],
            'fasilitas'           => ['required', Rule::in(array_keys(LimbahB3::FASILITAS))],
            'lokasi'              => ['nullable', 'string', 'max:150'],
            'koordinat'           => ['nullable', 'string', 'max:60'],
            'nomor_persetujuan'   => ['nullable', 'string', 'max:120'],
            'tanggal_persetujuan' => ['nullable', 'date', new BukanMasaDepan()],
            'kapasitas_kg'        => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'aktif'               => ['nullable', 'boolean'],
            'keterangan'          => ['nullable', 'string', 'max:1000'],
        ], [], ['kapasitas_kg' => 'kapasitas', 'nomor_persetujuan' => 'nomor persetujuan', 'tanggal_persetujuan' => 'tanggal persetujuan']);

        $data['kode'] = trim($data['kode']);
        $data['aktif'] = (bool) ($data['aktif'] ?? true);
        $data['tanggal_persetujuan'] = filled($data['tanggal_persetujuan'] ?? null) ? Waktu::tanggal($data['tanggal_persetujuan'])->toDateString() : null;

        return $data;
    }

    public function simpanTps(Request $request)
    {
        abort_unless(LimbahB3::bolehKelola($request->user()), 403);
        $data = $this->dataTps($request);
        if (LimbahTps::query()->where('kode', $data['kode'])->exists()) {
            throw ValidationException::withMessages(['kode' => "Kode TPS {$data['kode']} sudah dipakai."]);
        }

        $t = LimbahTps::query()->create($data + ['company_id' => LimbahB3::perusahaanKini($request->user())]);
        ActivityLog::write('Tambah TPS limbah B3', $t->kode, 'lingkungan');

        return back()->with('ok', "TPS {$t->kode} ditambahkan.");
    }

    public function ubahTps(Request $request, LimbahTps $tps)
    {
        abort_unless(LimbahB3::bolehKelola($request->user()), 403);
        $data = $this->dataTps($request);
        if (LimbahTps::query()->where('kode', $data['kode'])->whereKeyNot($tps->id)->exists()) {
            throw ValidationException::withMessages(['kode' => "Kode TPS {$data['kode']} sudah dipakai."]);
        }
        if (!$data['aktif'] && $tps->aktif && LimbahB3::bersisa()->where('tps_id', $tps->id)->exists()) {
            throw ValidationException::withMessages(['aktif' => 'TPS ini masih berisi limbah. Serahkan seluruh isinya sebelum menonaktifkannya.']);
        }

        $tps->update($data);
        ActivityLog::write('Ubah TPS limbah B3', $tps->kode, 'lingkungan');

        return back()->with('ok', "TPS {$tps->kode} diperbarui.");
    }

    /* ══════════════ pihak berizin ══════════════ */

    /** @return array<string,mixed> */
    private function dataPihak(Request $request): array
    {
        $data = $request->validate([
            'nama'                => ['required', 'string', 'max:150'],
            'peran'               => ['required', Rule::in(array_keys(LimbahB3::PERAN))],
            'nomor_izin'          => ['required', 'string', 'max:120'],
            'izin_berlaku_sampai' => ['nullable', 'date'],
            'alamat'              => ['nullable', 'string', 'max:200'],
            'kontak'              => ['nullable', 'string', 'max:100'],
            'aktif'               => ['nullable', 'boolean'],
        ], [], ['nomor_izin' => 'nomor izin', 'izin_berlaku_sampai' => 'masa berlaku izin']);

        $data['aktif'] = (bool) ($data['aktif'] ?? true);
        $data['izin_berlaku_sampai'] = filled($data['izin_berlaku_sampai'] ?? null) ? Waktu::tanggal($data['izin_berlaku_sampai'])->toDateString() : null;

        return $data;
    }

    public function simpanPihak(Request $request)
    {
        abort_unless(LimbahB3::bolehKelola($request->user()), 403);
        $p = LimbahPihak::query()->create($this->dataPihak($request) + ['company_id' => LimbahB3::perusahaanKini($request->user())]);
        ActivityLog::write('Tambah pihak penerima limbah B3', "{$p->nama} ({$p->peran})", 'lingkungan');

        return back()->with('ok', "{$p->nama} terdaftar sebagai ".mb_strtolower(LimbahB3::PERAN[$p->peran]).'.');
    }

    public function ubahPihak(Request $request, LimbahPihak $pihak)
    {
        abort_unless(LimbahB3::bolehKelola($request->user()), 403);
        $pihak->update($this->dataPihak($request));
        ActivityLog::write('Ubah pihak penerima limbah B3', "{$pihak->nama} ({$pihak->peran})", 'lingkungan');

        return back()->with('ok', "Data {$pihak->nama} diperbarui.");
    }
}
