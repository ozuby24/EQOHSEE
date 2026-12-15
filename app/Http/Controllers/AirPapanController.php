<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AirPapan;
use App\Models\AirPenaatan;
use App\Models\AirPenaatanBaku;
use App\Models\Company;
use App\Models\LingkunganPantau;
use App\Models\WaterLog;
use App\Models\WaterSump;
use App\Models\WaterSumpPump;
use App\Support\AirLimbah;
use App\Support\Alur;
use App\Support\LimbahB3;
use App\Support\PeringatanAir;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Papan status penirisan (Update 84): layar di ruang kendali atau pos pit
 * yang menampilkan keadaan setiap kolam aktif (siaga, waspada, normal),
 * daya tampung tersisa dalam milimeter hujan, pompa siap, dan keadaan
 * titik penaatannya. Dibuka tanpa masuk lewat alamat acak dan QR.
 */
class AirPapanController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('Air/Papan', [
            'judul'    => 'Papan Status Penirisan',
            'subjudul' => 'Layar ruang kendali atau pos pit yang menampilkan status setiap kolam dan titik penaatan. Dibuka tanpa masuk lewat alamat acak dan QR.',
            'papan' => AirPapan::query()->orderBy('nama')->get()->map(fn (AirPapan $p) => [
                'id' => $p->id, 'nama' => $p->nama, 'aktif' => $p->aktif, 'url' => route('air-publik.papan', $p->token),
            ])->values(),
            'bolehKelola' => AirLimbah::bolehKelola($request->user()),
            'tautan' => AirLimbahController::tautanNav() + [
                'simpanPapan' => route('air.papan.simpan'),
                'ubahPapan'   => route('air.papan.ubah', ['papan' => '__ID__']),
                'hapusPapan'  => route('air.papan.hapus', ['papan' => '__ID__']),
            ],
        ]);
    }

    public function simpan(Request $request)
    {
        abort_unless(AirLimbah::bolehKelola($request->user()), 403, 'Papan dikelola admin, KTT, atau petugas OHSE.');
        $p = AirPapan::query()->create($request->validate(['nama' => ['required', 'string', 'max:120']]) + [
            'aktif' => true, 'company_id' => LimbahB3::perusahaanKini($request->user()),
        ]);
        ActivityLog::write('Buat papan status penirisan', $p->nama, 'air');

        return back()->with('ok', 'Papan status penirisan dibuat.');
    }

    public function ubah(Request $request, AirPapan $papan)
    {
        abort_unless(AirLimbah::bolehKelola($request->user()), 403, 'Papan dikelola admin, KTT, atau petugas OHSE.');
        $papan->update($request->validate(['aktif' => ['required', 'boolean']]));

        return back()->with('ok', $papan->aktif ? 'Papan diaktifkan.' : 'Papan dinonaktifkan; alamatnya tidak lagi terbuka.');
    }

    public function hapus(Request $request, AirPapan $papan)
    {
        abort_unless(AirLimbah::bolehKelola($request->user()), 403, 'Papan dikelola admin, KTT, atau petugas OHSE.');
        $papan->delete();

        return back()->with('ok', 'Papan dihapus; alamat QR-nya mati.');
    }

    /** Halaman publik: kolam siaga dan waspada di atas, lalu titik penaatan. */
    public function papanPublik(string $token)
    {
        $p = AirPapan::withoutGlobalScopes()->where('token', $token)->where('aktif', true)->first();
        abort_unless($p, 404);

        $cid = $p->company_id;
        $c = $cid ? Company::query()->find($cid) : null;
        $kini = Waktu::kini();
        $hari = LimbahB3::hari($kini);
        $milik = fn (string $kelas) => $cid === null
            ? $kelas::withoutGlobalScopes()->whereNull('company_id')
            : $kelas::withoutGlobalScopes()->where('company_id', $cid);

        $kolam = $milik(WaterSump::class)->where('status', 'aktif')->orderBy('kode')->get();
        $ids = $kolam->pluck('id');
        $pompa = WaterSumpPump::query()->whereIn('water_sump_id', $ids)->get()->groupBy('water_sump_id');
        /* Satu catatan terakhir per kolam; yang ditolak peninjau tidak ikut
           menggambarkan keadaan kolam. */
        $terakhir = $kolam->mapWithKeys(fn (WaterSump $s) => [$s->id => WaterLog::withoutGlobalScopes()
            ->where('water_sump_id', $s->id)->where('status', '!=', Alur::DITOLAK)
            ->orderByDesc('tanggal')->orderByDesc('id')->first()])->filter();
        foreach ($kolam as $s) {
            $s->setRelation('pumps', $pompa->get($s->id, collect()));
            $s->setRelation('logs', collect(array_filter([$terakhir->get($s->id)])));
        }

        $urut = ['siaga' => 0, 'waspada' => 1, 'normal' => 2];
        $baris = $kolam->map(function (WaterSump $s) use ($hari) {
            $st = PeringatanAir::statusKolam($s, $hari);
            $n = $s->neraca();
            $akhir = $s->catatanTerakhir();

            return [
                'kode'      => $s->kode,
                'nama'      => $s->nama,
                'jenis'     => ['sump' => 'Sump', 'sediment_pond' => 'Kolam pengendap', 'settling_pond' => 'Settling pond'][$s->jenis] ?? $s->jenis,
                'status'    => $st['status'],
                'label'     => $st['label'],
                'alasan'    => $st['alasan'],
                'terisi'    => (int) round($n->terisiPersen()),
                'volume'    => $s->volumeSekarang(),
                'kapasitas' => $s->kapasitas_m3,
                'tampung'   => $s->luas_tangkapan_ha > 0 ? $n->hujanTertampungMm() : null,
                'pompaSiap' => $s->kapasitasPompaSiap(),
                'pompaTerpasang' => $s->kapasitasPompaTerpasang(),
                'pompaRusak'     => $s->pompaRusak(),
                'catatan'   => $akhir ? [
                    'tanggal' => $akhir->tanggal->format('d-m'), 'hujan' => $akhir->curah_hujan_mm,
                    'level' => $akhir->level_m, 'keluar' => $akhir->debit_keluar_m3, 'ph' => $akhir->ph,
                ] : null,
            ];
        })->sortBy(fn (array $b) => ($urut[$b['status']] ?? 3).'-'.$b['kode'])->values();

        /* Titik penaatan: boleh membuang atau tidak, pH harian terakhir,
           dan hasil uji laboratorium terakhir yang disetujui per parameter. */
        $titik = $cid === null ? collect() : AirLimbah::titik($cid);
        $uji = $titik->isEmpty() ? collect() : LingkunganPantau::withoutGlobalScopes()
            ->whereIn('titik_id', $titik->pluck('titik_id'))->where('status', Alur::DISETUJUI)
            ->orderByDesc('tanggal')->orderByDesc('id')->get()
            ->unique(fn (LingkunganPantau $x) => $x->titik_id.'|'.$x->lingkungan_parameter_id)
            ->keyBy(fn (LingkunganPantau $x) => $x->titik_id.'|'.$x->lingkungan_parameter_id);

        $penaatan = $titik->map(function (AirPenaatan $t) use ($hari, $uji, $terakhir) {
            $izin = AirLimbah::statusIzin($t, $hari->toDateString());
            $log = $t->water_sump_id ? $terakhir->get($t->water_sump_id) : null;
            $bakuPh = $t->baku->first(fn (AirPenaatanBaku $b) => strtoupper((string) $b->parameter?->kode) === 'PH');

            return [
                'kode'  => $t->kode(),
                'nama'  => $t->titik?->nama,
                'izin'  => ['kode' => $izin['kode'], 'label' => $izin['label'], 'boleh' => $izin['boleh']],
                'ph'    => $log && $log->ph !== null ? [
                    'nilai' => $log->ph, 'tanggal' => $log->tanggal->format('d-m'), 'lampau' => (bool) $bakuPh?->lampau($log->ph),
                ] : null,
                'debit' => $log ? ['nilai' => $log->debit_keluar_m3, 'maks' => $t->debit_maks_m3_hari,
                    'lampau' => $t->debit_maks_m3_hari !== null && $log->debit_keluar_m3 > $t->debit_maks_m3_hari] : null,
                'uji'   => $t->baku->sortBy(fn (AirPenaatanBaku $b) => $b->parameter?->kode)->map(function (AirPenaatanBaku $b) use ($t, $uji) {
                    $x = $uji->get($t->titik_id.'|'.$b->parameter_id);

                    return [
                        'kode' => $b->parameter?->kode, 'batas' => $b->batasLabel(),
                        'nilai' => $x?->nilai, 'tanggal' => $x?->tanggal?->format('d-m'), 'lampau' => $x ? $b->lampau($x->nilai) : false,
                    ];
                })->values(),
            ];
        })->values();

        return Inertia::render('Air/PapanPublik', [
            'papan'      => ['nama' => $p->nama, 'perusahaan' => $c?->nama_pendek ?: $c?->name],
            'baris'      => $baris,
            'penaatan'   => $penaatan,
            'diperbarui' => $kini->format('H:i'),
        ]);
    }
}
