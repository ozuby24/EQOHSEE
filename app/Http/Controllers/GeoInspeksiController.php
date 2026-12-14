<?php

namespace App\Http\Controllers;

use App\Models\{ActivityLog, Company, GeoBacaan, GeoInspeksi, GeoKejadian, GeoLereng, GeoPapan, TindakLanjut};
use App\Rules\{BukanMasaDepan, DalamPerusahaan};
use App\Support\{Alur, Tarp, Waktu};
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Geoteknik tahap B (Update 74): inspeksi visual lereng dan papan status
 * lereng ber-QR.
 */
class GeoInspeksiController extends Controller
{
    public function index()
    {
        // Jam setempat: waktu inspeksi disimpan sebagai jam setempat (JamSetempat).
        $kini = Waktu::kini();
        $lereng = GeoLereng::query()->where('status', 'aktif')->orderBy('kode')->get();
        $inspeksi = GeoInspeksi::with('lereng')->where('waktu', '>=', $kini->copy()->subDays(90))->orderByDesc('waktu')->get();
        $terakhir = $inspeksi->groupBy('geo_lereng_id')->map->first();

        return Inertia::render('Geoteknik/Inspeksi', [
            'lereng' => $lereng->map(fn (GeoLereng $l) => [
                'id' => $l->id, 'kode' => $l->kode, 'nama' => $l->nama,
                'terakhir' => $terakhir->get($l->id)?->waktu?->format('d M H:i'),
                'terlambat' => !$terakhir->get($l->id) || $terakhir->get($l->id)->waktu->lt($kini->copy()->subHours(Tarp::INSPEKSI_MAKS_JAM)),
                'skorTerakhir' => $terakhir->get($l->id)?->skor,
            ])->values(),
            'inspeksi' => $inspeksi->take(60)->map->toView()->values(),
            'butirSering' => $this->butirSering($inspeksi),
            'butir' => collect(Tarp::BUTIR_INSPEKSI)->map(fn ($b, $k) => ['kode' => $k, 'teks' => $b[0], 'kritis' => $b[1]])->values(),
            'opsi' => ['maksJam' => Tarp::INSPEKSI_MAKS_JAM],
            'tautan' => [
                'dashboard' => route('geoteknik.index'), 'tarp' => route('geoteknik.tarp'), 'papan' => route('geoteknik.papan'),
                'simpan' => route('geoteknik.inspeksi.simpan'),
            ],
        ]);
    }

    public function simpan(Request $request)
    {
        $data = $request->validate([
            'geo_lereng_id' => ['required', new DalamPerusahaan('geo_lerengs')],
            'waktu' => ['required', 'date', new BukanMasaDepan()],
            'pemeriksa' => ['required', 'string', 'max:120'],
            'cuaca' => ['nullable', 'string', 'max:60'],
            'jawaban' => ['required', 'array'],
            'jawaban.*' => ['required', Rule::in(['baik', 'temuan', 'na'])],
            'temuan' => ['nullable', 'string', 'max:2000'],
        ]);

        $jawaban = array_intersect_key($data['jawaban'], Tarp::BUTIR_INSPEKSI);
        if (count($jawaban) !== count(Tarp::BUTIR_INSPEKSI)) {
            return back()->withErrors(['jawaban' => 'Semua butir inspeksi harus dinilai (baik, ada temuan, atau tidak berlaku).']);
        }
        $adaTemuan = in_array('temuan', $jawaban, true);
        if ($adaTemuan && blank($data['temuan'] ?? null)) {
            return back()->withErrors(['temuan' => 'Uraikan temuannya: lokasi, ukuran, dan perkembangannya.']);
        }

        $l = GeoLereng::query()->findOrFail($data['geo_lereng_id']);
        $i = GeoInspeksi::create([
            'company_id' => $l->company_id, 'user_id' => auth()->id(), 'geo_lereng_id' => $l->id,
            'waktu' => $data['waktu'], 'pemeriksa' => $data['pemeriksa'], 'cuaca' => $data['cuaca'] ?? null,
            'jawaban' => $jawaban, 'skor' => Tarp::skorInspeksi($jawaban), 'temuan' => $data['temuan'] ?? null,
        ]);

        $kritis = collect($jawaban)->filter(fn ($v, $k) => $v === 'temuan' && Tarp::BUTIR_INSPEKSI[$k][1])->keys();
        $pesan = 'Inspeksi tercatat.';

        if ($kritis->isNotEmpty()) {
            $k = Tarp::picu($l, 'waspada', 'gejala', mb_strimwidth('Inspeksi visual: '.$kritis->map(fn ($x) => Tarp::BUTIR_INSPEKSI[$x][0])->implode('; '), 0, 180, '…'));
            $buka = $k ?? GeoKejadian::query()->where('geo_lereng_id', $l->id)->where('status', 'terbuka')->first();
            $i->update(['geo_kejadian_id' => $buka?->id]);
            $pesan = $k ? 'Inspeksi tercatat. Temuan kritis membuka kejadian TARP waspada.' : 'Inspeksi tercatat dan dikaitkan dengan kejadian TARP yang sedang terbuka.';
        } elseif ($adaTemuan) {
            TindakLanjut::create([
                'company_id' => $l->company_id, 'user_id' => auth()->id(), 'modul' => 'geoteknik',
                'kode_pemicu' => 'inspeksi-lereng-'.$i->id,
                'judul' => "Temuan inspeksi {$l->kode}: ".implode(', ', $i->butirTemuan()),
                'prioritas' => 'sedang', 'penanggung_jawab' => $data['pemeriksa'],
                'target_selesai' => now()->addDays(3)->toDateString(), 'uraian' => $data['temuan'],
            ]);
            $pesan = 'Inspeksi tercatat. Temuan dibuatkan tindak lanjut.';
        }
        ActivityLog::write('Inspeksi visual lereng', $l->kode, 'geoteknik');

        return back()->with('ok', $pesan);
    }

    /** @param Collection<int,GeoInspeksi> $inspeksi */
    private function butirSering(Collection $inspeksi): array
    {
        $hitung = [];
        foreach ($inspeksi as $i) {
            foreach ($i->jawaban ?: [] as $k => $v) {
                if ($v === 'temuan') $hitung[$k] = ($hitung[$k] ?? 0) + 1;
            }
        }
        arsort($hitung);

        return collect($hitung)->map(fn ($n, $k) => ['teks' => Tarp::BUTIR_INSPEKSI[$k][0] ?? $k, 'n' => $n])->values()->take(6)->all();
    }

    /* ═══════════ papan status lereng ═══════════ */

    public function papan()
    {
        return Inertia::render('Geoteknik/Papan', [
            'papan' => GeoPapan::query()->orderBy('nama')->get()->map(fn (GeoPapan $p) => [
                'id' => $p->id, 'nama' => $p->nama, 'aktif' => $p->aktif, 'url' => route('lereng-publik.papan', $p->token),
            ])->values(),
            'bolehKelola' => Alur::peninjau(auth()->user()),
            'tautan' => [
                'simpan' => route('geoteknik.papan.simpan'), 'ubah' => route('geoteknik.papan.ubah', ['papan' => '__ID__']),
                'hapus' => route('geoteknik.papan.hapus', ['papan' => '__ID__']), 'dashboard' => route('geoteknik.index'),
            ],
        ]);
    }

    public function simpanPapan(Request $request)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);
        GeoPapan::create($request->validate(['nama' => ['required', 'string', 'max:120']]) + ['aktif' => true]);

        return back()->with('ok', 'Papan status lereng dibuat.');
    }

    public function ubahPapan(Request $request, GeoPapan $papan)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);
        $papan->update($request->validate(['aktif' => ['required', 'boolean']]));

        return back()->with('ok', $papan->aktif ? 'Papan diaktifkan.' : 'Papan dinonaktifkan; alamatnya tidak lagi terbuka.');
    }

    public function hapusPapan(GeoPapan $papan)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);
        $papan->delete();

        return back()->with('ok', 'Papan dihapus; alamat QR-nya mati.');
    }

    /** Halaman publik: status setiap lereng aktif, kejadian TARP terbuka, dan zona tertutup. */
    public function papanPublik(string $token)
    {
        $p = GeoPapan::withoutGlobalScopes()->where('token', $token)->where('aktif', true)->first();
        abort_unless($p, 404);

        $cid = $p->company_id;
        $c = Company::query()->find($cid);
        $tanpa = fn ($q) => $q->withoutGlobalScopes();
        $lereng = GeoLereng::withoutGlobalScopes()->where('company_id', $cid)->where('status', 'aktif')->orderBy('kode')
            ->with(['instrumen' => $tanpa])->get();
        $bacaan = GeoBacaan::withoutGlobalScopes()->whereIn('geo_lereng_id', $lereng->pluck('id'))->get()->groupBy('geo_lereng_id');
        $kejadian = GeoKejadian::withoutGlobalScopes()->where('company_id', $cid)->where('status', 'terbuka')->get()->keyBy('geo_lereng_id');
        $inspeksi = GeoInspeksi::withoutGlobalScopes()->where('company_id', $cid)->where('waktu', '>=', Waktu::kini()->subDays(14))
            ->orderByDesc('waktu')->get()->groupBy('geo_lereng_id')->map->first();

        $baris = $lereng->map(function (GeoLereng $l) use ($bacaan, $kejadian, $inspeksi) {
            $g = $l->gerakan($bacaan[$l->id] ?? new \Illuminate\Database\Eloquent\Collection());
            $k = $kejadian[$l->id] ?? null;
            $tingkat = $k && (Tarp::URUTAN[$k->tingkat] ?? 0) >= (Tarp::URUTAN[$g['tingkat']] ?? 0) ? $k->tingkat : $g['tingkat'];

            return [
                'kode' => $l->kode, 'nama' => $l->nama, 'lokasi' => $l->lokasi, 'tingkat' => $tingkat,
                'laju' => $g['laju'], 'tarp' => $k ? Tarp::LABEL[$k->tingkat] : null,
                'zona' => $k?->zona_ditutup ? $k->zona_uraian : null,
                'inspeksi' => ($inspeksi[$l->id] ?? null)?->waktu?->format('d M H:i'),
            ];
        })->sortByDesc(fn ($b) => Tarp::URUTAN[$b['tingkat']] ?? 0)->values();

        return Inertia::render('Geoteknik/PapanPublik', [
            'papan' => ['nama' => $p->nama, 'perusahaan' => $c?->nama_pendek ?: $c?->name],
            'baris' => $baris,
            'diperbarui' => Waktu::kini()->format('H:i'),
        ]);
    }

    /** @return list<array{kode:string,level:string,judul:string,ket:string,saran:string}> */
    public static function peringatan(): array
    {
        // Jam setempat, seperti kolom waktunya (JamSetempat). Dengan now()
        // yang UTC, peringatannya baru muncul delapan jam terlambat.
        $batas = Waktu::kini()->subHours(Tarp::INSPEKSI_MAKS_JAM);
        $sudah = GeoInspeksi::query()->where('waktu', '>=', $batas)->pluck('geo_lereng_id')->unique();
        $belum = GeoLereng::query()->where('status', 'aktif')->whereNotIn('id', $sudah)->orderBy('kode')->pluck('kode');
        if ($belum->isEmpty() || !GeoInspeksi::query()->exists()) return [];

        return [[
            'kode' => 'inspeksi-lereng-terlambat', 'level' => 'sedang',
            'judul' => 'Lereng belum diinspeksi visual lebih dari '.Tarp::INSPEKSI_MAKS_JAM.' jam: '.$belum->implode(', '),
            'ket' => 'Retakan di crest, rembesan baru, dan tonjolan di kaki terlihat oleh mata sebelum terbaca alat.',
            'saran' => 'Jadwalkan inspeksi visual lereng ini pada shift berikutnya.',
        ]];
    }
}
