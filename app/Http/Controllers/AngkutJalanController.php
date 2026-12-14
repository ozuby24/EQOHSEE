<?php

namespace App\Http\Controllers;

use App\Models\{ActivityLog, AngkutAlat, AngkutJalan, AngkutJalanInspeksi, AngkutJalanStatus, TindakLanjut};
use App\Rules\{BukanMasaDepan, DalamPerusahaan};
use App\Support\{JalanTambang, PeringatanJalan, Waktu};
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Angkutan tahap B (Update 77): register jalan tambang, syarat geometri,
 * status jalan, dan inspeksi jalan.
 *
 * Status jalan hanya berubah lewat pengendali ini dan selalu tercatat
 * di riwayatnya: siapa, kapan, dan mengapa jalan ditutup atau dibuka.
 */
class AngkutJalanController extends Controller
{
    public function index()
    {
        $kini = Waktu::kini();
        $jalan = AngkutJalan::with('acuan')->orderByDesc('aktif')->orderBy('kode')->get();
        $terakhir = $this->inspeksiTerakhir($jalan);

        $baris = $jalan->map(function (AngkutJalan $j) use ($terakhir, $kini) {
            $akhir = $terakhir->get($j->id);

            return $j->toView() + [
                'inspeksiTerakhir' => $akhir?->waktu?->format('d M H:i'),
                'inspeksiKritis' => $akhir ? JalanTambang::kritis($akhir->jawaban ?: []) !== [] : false,
                'terlambat' => $j->aktif && $j->status !== 'tutup'
                    && (!$akhir || $akhir->waktu->lt($kini->copy()->subHours(JalanTambang::INSPEKSI_MAKS_JAM))),
            ];
        })->values();

        $aktif = $baris->where('aktif', true);

        return Inertia::render('Angkutan/Jalan', [
            'judul' => 'Jalan Tambang',
            'subjudul' => 'Register ruas jalan, syarat geometri Kepmen ESDM 1827 K/30/MEM/2018, dan status buka, terbatas, atau tutup.',
            'jalan' => $baris,
            'ringkas' => [
                'aktif' => $aktif->count(),
                'buka' => $aktif->where('status', 'buka')->count(),
                'terbatas' => $aktif->where('status', 'terbatas')->count(),
                'tutup' => $aktif->where('status', 'tutup')->count(),
                'geometriKurang' => $aktif->filter(fn ($j) => $j['ringkas']['kurang'] > 0)->count(),
                'terlambat' => $aktif->where('terlambat', true)->count(),
            ],
            'alerts' => PeringatanJalan::susun(),
            'riwayat' => AngkutJalanStatus::with('jalan')->orderByDesc('waktu')->orderByDesc('id')->limit(40)->get()
                ->map(fn (AngkutJalanStatus $s) => $s->toView())->values(),
            'alat' => AngkutAlat::query()->where('aktif', true)->orderBy('kode')->get()
                ->map(fn (AngkutAlat $a) => [
                    'id' => $a->id, 'kode' => $a->kode, 'nama' => $a->nama, 'kelas' => $a->kelas,
                    'lebar' => $a->lebar_m, 'roda' => $a->diameter_roda_m, 'lebarRoda' => $a->lebar_roda_m,
                ])->values(),
            'opsi' => [
                'jenis' => JalanTambang::JENIS, 'arah' => JalanTambang::ARAH,
                'status' => JalanTambang::STATUS, 'artiStatus' => JalanTambang::ARTI_STATUS,
                'faktorLebar' => JalanTambang::FAKTOR_LEBAR, 'faktorTanggul' => JalanTambang::FAKTOR_TANGGUL,
                'faktorSeparator' => JalanTambang::FAKTOR_SEPARATOR, 'gradeMaks' => JalanTambang::GRADE_MAKS,
                'crossSlopeMin' => JalanTambang::CROSS_SLOPE_MIN, 'sudutMin' => JalanTambang::SUDUT_SIMPANG_MIN,
                'maksJam' => JalanTambang::INSPEKSI_MAKS_JAM, 'dasar' => JalanTambang::DASAR,
            ],
            'tautan' => $this->tautan(),
        ]);
    }

    public function simpan(Request $request)
    {
        $data = $this->validasi($request);

        $j = AngkutJalan::create($data + [
            'user_id' => auth()->id(), 'status' => 'buka', 'status_sejak' => Waktu::kiniSimpan(),
        ]);
        $this->catatStatus($j, 'buka', 'Ruas didaftarkan.', auth()->user()?->name ?? 'Sistem');
        ActivityLog::write('Daftarkan ruas jalan tambang', $j->kode, 'angkutan');

        return back()->with('ok', "Ruas {$j->kode} terdaftar.");
    }

    public function ubah(Request $request, AngkutJalan $jalan)
    {
        $jalan->update($this->validasi($request, $jalan));
        ActivityLog::write('Ubah ruas jalan tambang', $jalan->kode, 'angkutan');

        return back()->with('ok', "Ruas {$jalan->kode} diperbarui.");
    }

    public function hapus(AngkutJalan $jalan)
    {
        $jalan->delete();
        ActivityLog::write('Hapus ruas jalan tambang', $jalan->kode, 'angkutan');

        return back()->with('ok', 'Ruas dihapus.');
    }

    public function ubahStatus(Request $request, AngkutJalan $jalan)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(JalanTambang::STATUS))],
            'alasan' => ['required', 'string', 'max:300'],
        ], ['alasan.required' => 'Tuliskan alasan perubahan status supaya operator dan shift berikutnya tahu.']);

        if ($data['status'] === $jalan->status) {
            return back()->withErrors(['status' => 'Status ruas ini sudah '.mb_strtolower(JalanTambang::STATUS[$jalan->status]).'.']);
        }

        if ($data['status'] === 'buka') {
            $akhir = AngkutJalanInspeksi::query()->where('angkut_jalan_id', $jalan->id)->orderByDesc('waktu')->orderByDesc('id')->first();
            $kritis = $akhir ? JalanTambang::kritis($akhir->jawaban ?: []) : [];
            if ($kritis !== []) {
                return back()->withErrors(['status' => 'Inspeksi terakhir ('.$akhir->waktu?->format('d M H:i').') masih mencatat temuan kritis: '
                    .JalanTambang::masalah($kritis).'. Lakukan inspeksi ulang sesudah diperbaiki sebelum membuka jalan.']);
            }
        }

        $this->terapkanStatus($jalan, $data['status'], $data['alasan'], auth()->user()?->name ?? 'Pengguna');
        ActivityLog::write('Ubah status jalan tambang', "{$jalan->kode}: {$data['status']}", 'angkutan');

        return back()->with('ok', "{$jalan->kode} kini ".mb_strtolower(JalanTambang::STATUS[$data['status']]).'.');
    }

    /* ═══════════ inspeksi ═══════════ */

    public function inspeksi()
    {
        $kini = Waktu::kini();
        $jalan = AngkutJalan::query()->where('aktif', true)->orderBy('kode')->get();
        $terakhir = $this->inspeksiTerakhir($jalan);
        // Jam setempat: waktu inspeksi disimpan sebagai jam setempat (JamSetempat).
        $riwayat = AngkutJalanInspeksi::with('jalan')->where('waktu', '>=', $kini->copy()->subDays(30))->orderByDesc('waktu')->get();

        return Inertia::render('Angkutan/JalanInspeksi', [
            'judul' => 'Inspeksi Jalan Tambang',
            'subjudul' => 'Tiap shift dan selalu sesudah hujan. Temuan kritis tidak mengizinkan jalan tetap berstatus buka.',
            'jalan' => $jalan->map(fn (AngkutJalan $j) => [
                'id' => $j->id, 'kode' => $j->kode, 'nama' => $j->nama, 'status' => $j->status,
                'statusLabel' => JalanTambang::STATUS[$j->status] ?? $j->status,
                'terakhir' => $terakhir->get($j->id)?->waktu?->format('d M H:i'),
                'terlambat' => $j->status !== 'tutup' && (!$terakhir->get($j->id)
                    || $terakhir->get($j->id)->waktu->lt($kini->copy()->subHours(JalanTambang::INSPEKSI_MAKS_JAM))),
                'lebar' => $j->lebar_m, 'grade' => $j->grade_persen, 'crossSlope' => $j->cross_slope_persen, 'tanggul' => $j->tinggi_tanggul_m,
            ])->values(),
            'inspeksi' => $riwayat->take(60)->map(fn (AngkutJalanInspeksi $i) => $i->toView())->values(),
            'butirSering' => $this->butirSering($riwayat),
            'butir' => collect(JalanTambang::BUTIR)->map(fn ($b, $k) => ['kode' => $k, 'teks' => $b[0], 'kritis' => $b[1], 'masalah' => $b[2]])->values(),
            'opsi' => [
                'status' => JalanTambang::STATUS, 'artiStatus' => JalanTambang::ARTI_STATUS,
                'maksJam' => JalanTambang::INSPEKSI_MAKS_JAM, 'zonaMenit' => $kini->utcOffset(), 'zona' => Waktu::singkatan(),
            ],
            'tautan' => $this->tautan(),
        ]);
    }

    public function simpanInspeksi(Request $request)
    {
        $data = $request->validate([
            'angkut_jalan_id' => ['required', new DalamPerusahaan('angkut_jalans')],
            'waktu' => ['required', 'date', new BukanMasaDepan()],
            'pemeriksa' => ['required', 'string', 'max:120'],
            'cuaca' => ['nullable', 'string', 'max:60'],
            'jawaban' => ['required', 'array'],
            'jawaban.*' => ['required', Rule::in(['baik', 'temuan', 'na'])],
            'lebar_m' => ['nullable', 'numeric', 'min:1', 'max:200'],
            'grade_persen' => ['nullable', 'numeric', 'min:0', 'max:40'],
            'cross_slope_persen' => ['nullable', 'numeric', 'min:0', 'max:15'],
            'tinggi_tanggul_m' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'status' => ['required', Rule::in(array_keys(JalanTambang::STATUS))],
            'temuan' => ['nullable', 'string', 'max:2000'],
        ]);

        $jawaban = array_intersect_key($data['jawaban'], JalanTambang::BUTIR);
        if (count($jawaban) !== count(JalanTambang::BUTIR)) {
            return back()->withErrors(['jawaban' => 'Semua butir inspeksi harus dinilai (baik, ada temuan, atau tidak berlaku).']);
        }
        $adaTemuan = in_array('temuan', $jawaban, true);
        if ($adaTemuan && blank($data['temuan'] ?? null)) {
            return back()->withErrors(['temuan' => 'Uraikan temuannya: lokasi (km atau patok), ukuran, dan perbaikan yang perlu.']);
        }
        $kritis = JalanTambang::kritis($jawaban);
        if ($kritis !== [] && $data['status'] === 'buka') {
            return back()->withErrors(['status' => 'Ada temuan kritis ('.JalanTambang::masalah($kritis)
                .'): jalan tidak boleh berstatus buka. Pilih terbatas atau tutup.']);
        }

        $j = AngkutJalan::query()->findOrFail($data['angkut_jalan_id']);
        $waktu = Waktu::isian($data['waktu']);
        $lebihBaru = !AngkutJalanInspeksi::query()->where('angkut_jalan_id', $j->id)->where('waktu', '>', $waktu)->exists();
        $ukur = array_filter([
            'lebar_m' => $data['lebar_m'] ?? null, 'grade_persen' => $data['grade_persen'] ?? null,
            'cross_slope_persen' => $data['cross_slope_persen'] ?? null, 'tinggi_tanggul_m' => $data['tinggi_tanggul_m'] ?? null,
        ], fn ($v) => $v !== null);

        $i = AngkutJalanInspeksi::create($ukur + [
            'company_id' => $j->company_id, 'user_id' => auth()->id(), 'angkut_jalan_id' => $j->id, 'waktu' => $waktu,
            'pemeriksa' => $data['pemeriksa'], 'cuaca' => $data['cuaca'] ?? null, 'jawaban' => $jawaban,
            'skor' => JalanTambang::skor($jawaban), 'status' => $data['status'], 'temuan' => $data['temuan'] ?? null,
        ]);

        $pesan = 'Inspeksi tercatat.';
        if ($lebihBaru) {
            // Hanya inspeksi terbaru yang memperbarui ukuran dan status ruasnya;
            // inspeksi lama yang dicatat belakangan tidak menimpa keadaan kini.
            if ($ukur !== []) $j->update($ukur);
            if ($data['status'] !== $j->status) {
                $alasan = $adaTemuan ? 'Inspeksi menemukan '.JalanTambang::masalah(JalanTambang::temuan($jawaban)).'.' : 'Inspeksi tanpa temuan.';
                $this->terapkanStatus($j, $data['status'], $alasan, $data['pemeriksa'], $i->id);
                $pesan .= ' Status '.$j->kode.' kini '.mb_strtolower(JalanTambang::STATUS[$data['status']]).'.';
            }
        } else {
            $pesan .= ' Ada inspeksi yang lebih baru, jadi status dan ukuran ruas tidak diubah.';
        }

        if ($adaTemuan) {
            TindakLanjut::create([
                'company_id' => $j->company_id, 'user_id' => auth()->id(), 'modul' => 'angkutan',
                'kode_pemicu' => 'inspeksi-jalan-'.$i->id,
                'judul' => "Perbaikan jalan {$j->kode}: ".mb_strimwidth(JalanTambang::masalah(JalanTambang::temuan($jawaban)), 0, 180, '…'),
                'prioritas' => $kritis !== [] ? 'tinggi' : 'sedang', 'penanggung_jawab' => $data['pemeriksa'],
                'target_selesai' => Waktu::kini()->addDays($kritis !== [] ? 1 : 3)->toDateString(), 'uraian' => $data['temuan'],
            ]);
            $pesan .= ' Temuan dibuatkan tindak lanjut.';
        }
        ActivityLog::write('Inspeksi jalan tambang', $j->kode, 'angkutan');

        return back()->with('ok', $pesan);
    }

    /* ═══════════ bantu ═══════════ */

    private function validasi(Request $request, ?AngkutJalan $jalan = null): array
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30'],
            'nama' => ['required', 'string', 'max:150'],
            'jenis' => ['required', Rule::in(array_keys(JalanTambang::JENIS))],
            'arah' => ['required', Rule::in(array_keys(JalanTambang::ARAH))],
            'angkut_alat_id' => ['nullable', new DalamPerusahaan('angkut_alats')],
            'panjang_m' => ['nullable', 'numeric', 'min:1', 'max:100000'],
            'lebar_m' => ['nullable', 'numeric', 'min:1', 'max:200'],
            'grade_persen' => ['nullable', 'numeric', 'min:0', 'max:40'],
            'kajian_grade' => ['nullable', 'boolean'],
            'cross_slope_persen' => ['nullable', 'numeric', 'min:0', 'max:15'],
            'box_cut' => ['nullable', 'boolean'],
            'tinggi_tanggul_m' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'ada_simpang' => ['nullable', 'boolean'],
            'tinggi_separator_m' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'lebar_separator_m' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'sudut_simpang_derajat' => ['nullable', 'numeric', 'min:0', 'max:180'],
            'batas_kecepatan_kmh' => ['nullable', 'integer', 'min:5', 'max:80'],
            'aktif' => ['nullable', 'boolean'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ]);

        $kembar = AngkutJalan::query()->where('kode', $data['kode'])
            ->when($jalan, fn ($q) => $q->whereKeyNot($jalan->id))->exists();
        if ($kembar) throw ValidationException::withMessages(['kode' => "Kode {$data['kode']} sudah dipakai ruas lain."]);

        foreach (['kajian_grade', 'box_cut', 'ada_simpang'] as $k) $data[$k] = (bool) ($data[$k] ?? false);
        $data['aktif'] = (bool) ($data['aktif'] ?? true);

        return $data;
    }

    private function terapkanStatus(AngkutJalan $j, string $status, string $alasan, string $oleh, ?int $inspeksiId = null): void
    {
        $j->update(['status' => $status, 'status_alasan' => $alasan, 'status_sejak' => Waktu::kiniSimpan()]);
        $this->catatStatus($j, $status, $alasan, $oleh, $inspeksiId);
    }

    private function catatStatus(AngkutJalan $j, string $status, string $alasan, string $oleh, ?int $inspeksiId = null): void
    {
        AngkutJalanStatus::create([
            'company_id' => $j->company_id, 'user_id' => auth()->id(), 'angkut_jalan_id' => $j->id,
            'angkut_jalan_inspeksi_id' => $inspeksiId, 'status' => $status, 'alasan' => $alasan,
            'oleh' => mb_strimwidth($oleh, 0, 120), 'waktu' => Waktu::kiniSimpan(),
        ]);
    }

    /**
     * Inspeksi terakhir tiap ruas.
     *
     * @param  Collection<int,AngkutJalan>  $jalan
     * @return Collection<int,AngkutJalanInspeksi>
     */
    private function inspeksiTerakhir(Collection $jalan): Collection
    {
        return AngkutJalanInspeksi::query()->whereIn('angkut_jalan_id', $jalan->pluck('id'))
            ->orderByDesc('waktu')->orderByDesc('id')->get(['id', 'angkut_jalan_id', 'waktu', 'jawaban'])
            ->unique('angkut_jalan_id')->keyBy('angkut_jalan_id');
    }

    /** @param Collection<int,AngkutJalanInspeksi> $inspeksi */
    private function butirSering(Collection $inspeksi): array
    {
        $hitung = [];
        foreach ($inspeksi as $i) {
            foreach ($i->jawaban ?: [] as $k => $v) {
                if ($v === 'temuan') $hitung[$k] = ($hitung[$k] ?? 0) + 1;
            }
        }
        arsort($hitung);

        return collect($hitung)->map(fn ($n, $k) => ['teks' => JalanTambang::BUTIR[$k][2] ?? $k, 'n' => $n, 'kritis' => JalanTambang::BUTIR[$k][1] ?? false])
            ->values()->take(6)->all();
    }

    /**
     * Tautan navigasi bersama halaman keluarga jalan dan lalu lintas
     * (Jalan Tambang, Inspeksi Jalan, Survei Kecepatan, Pelanggaran, Papan).
     */
    public static function tautanNav(): array
    {
        return [
            'dashboard' => route('angkutan.index'), 'regu' => route('angkutan.regu'), 'muatan' => route('angkutan.muatan'),
            'armada' => route('angkutan.armada'), 'kesiapan' => route('angkutan.kesiapan'),
            'jalan' => route('angkutan.jalan'), 'inspeksi' => route('angkutan.jalan.inspeksi'),
            'kecepatan' => route('angkutan.kecepatan'), 'pelanggaran' => route('angkutan.pelanggaran'), 'papan' => route('angkutan.papan'),
        ];
    }

    private function tautan(): array
    {
        return self::tautanNav() + [
            'simpan' => route('angkutan.jalan.simpan'), 'ubah' => route('angkutan.jalan.ubah', ['jalan' => '__ID__']),
            'hapus' => route('angkutan.jalan.hapus', ['jalan' => '__ID__']), 'status' => route('angkutan.jalan.status', ['jalan' => '__ID__']),
            'simpanInspeksi' => route('angkutan.jalan.inspeksi.simpan'),
        ];
    }
}
