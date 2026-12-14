<?php

namespace App\Http\Controllers;

use App\Models\{ActivityLog, GeoKejadian, GeoLereng, GeoTarp};
use App\Support\{Alur, Tarp, Waktu};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Geoteknik tahap A (Update 72): kejadian TARP dan rencana tindakannya.
 *
 * Mengakui, mencentang tindakan, dan menutup zona boleh dilakukan siapa
 * pun di perusahaan, karena yang ada di lapangan saat itu yang harus
 * bergerak. Menutup kejadian dan mengubah rencana TARP hanya KTT atau
 * admin.
 */
class GeoTarpController extends Controller
{
    public function index()
    {
        $kejadian = GeoKejadian::with('lereng')->orderByRaw("case when status = 'terbuka' then 0 else 1 end")
            ->orderByDesc('mulai')->limit(100)->get();
        $selesai = $kejadian->where('status', 'selesai');
        $diakui = $kejadian->filter(fn (GeoKejadian $k) => $k->menitRespons() !== null);

        return Inertia::render('Geoteknik/Tarp', [
            'kejadian' => $kejadian->map->toView()->values(),
            'rencana' => collect(array_keys(Tarp::URUTAN))->mapWithKeys(fn ($t) => [$t => Tarp::rencana($t, auth()->user()?->company_id)]),
            'lereng' => GeoLereng::query()->where('status', 'aktif')->orderBy('kode')->get(['id', 'kode', 'nama']),
            'ringkas' => [
                'terbuka' => $kejadian->where('status', 'terbuka')->count(),
                'terlambat' => $kejadian->filter->terlambat()->count(),
                'selesai90' => $selesai->filter(fn (GeoKejadian $k) => $k->selesai_pada?->gte(now()->subDays(90)))->count(),
                'responsRata' => $diakui->isEmpty() ? null : (int) round($diakui->avg(fn (GeoKejadian $k) => $k->menitRespons())),
                'tepatWaktu' => $diakui->isEmpty() ? null : (int) round($diakui->filter(fn (GeoKejadian $k) => $k->menitRespons() <= $k->respons_menit)->count() / $diakui->count() * 100),
            ],
            'bolehKelola' => Alur::peninjau(auth()->user()),
            'opsi' => ['label' => Tarp::LABEL, 'pemicu' => Tarp::PEMICU, 'hujan' => Tarp::HUJAN_WASPADA_MM],
            'tautan' => [
                'dashboard' => route('geoteknik.index'), 'bacaan' => route('geoteknik.bacaan'), 'lereng' => route('geoteknik.lereng'),
                'manual' => route('geoteknik.tarp.manual'),
                'akui' => route('geoteknik.tarp.akui', ['kejadian' => '__ID__']),
                'tindakan' => route('geoteknik.tarp.tindakan', ['kejadian' => '__ID__']),
                'zona' => route('geoteknik.tarp.zona', ['kejadian' => '__ID__']),
                'selesai' => route('geoteknik.tarp.selesai', ['kejadian' => '__ID__']),
                'rencanaSimpan' => route('geoteknik.tarp.rencana'),
            ],
        ]);
    }

    /** Naikkan tingkat secara manual, mis. atas penilaian geoteknik di lapangan. */
    public function manual(Request $request)
    {
        $data = $request->validate([
            'geo_lereng_id' => ['required', new \App\Rules\DalamPerusahaan('geo_lerengs')],
            'tingkat' => ['required', Rule::in(array_keys(Tarp::URUTAN))],
            'nilai' => ['required', 'string', 'max:180'],
        ]);
        $l = GeoLereng::query()->findOrFail($data['geo_lereng_id']);
        $k = Tarp::picu($l, $data['tingkat'], 'manual', $data['nilai']);
        if (!$k) {
            return back()->withErrors(['tingkat' => 'Lereng ini sudah punya kejadian terbuka pada tingkat yang sama atau lebih tinggi.']);
        }
        ActivityLog::write('Naikkan tingkat TARP', "{$l->kode} {$data['tingkat']}", 'geoteknik');

        return back()->with('ok', "Kejadian TARP {$l->kode} kini pada tingkat ".Tarp::LABEL[$k->tingkat].'.');
    }

    public function akui(GeoKejadian $kejadian)
    {
        if (!$kejadian->terbuka() || $kejadian->diakui_pada) {
            return back()->withErrors(['tarp' => 'Kejadian ini sudah diakui atau sudah selesai.']);
        }
        $kejadian->update(['diakui_oleh' => auth()->user()?->name, 'diakui_pada' => now()]);
        $this->catat($kejadian, 'Diakui oleh '.auth()->user()?->name);

        return back()->with('ok', 'Kejadian diakui. Jalankan dan centang tindakannya satu per satu.');
    }

    public function tindakan(Request $request, GeoKejadian $kejadian)
    {
        $data = $request->validate(['urutan' => ['required', 'integer', 'min:0']]);
        if (!$kejadian->terbuka()) return back()->withErrors(['tarp' => 'Kejadian sudah selesai.']);
        if (!$kejadian->diakui_pada) return back()->withErrors(['tarp' => 'Akui kejadian lebih dulu.']);

        $daftar = $kejadian->tindakan ?: [];
        abort_unless(isset($daftar[$data['urutan']]), 404);
        if (!empty($daftar[$data['urutan']]['selesai'])) return back();

        $daftar[$data['urutan']]['selesai'] = Waktu::kini()->format('d M H:i');
        $daftar[$data['urutan']]['oleh'] = auth()->user()?->name;
        $kejadian->update(['tindakan' => $daftar]);

        return back()->with('ok', 'Tindakan dicentang.');
    }

    public function zona(Request $request, GeoKejadian $kejadian)
    {
        if (!$kejadian->terbuka()) return back()->withErrors(['tarp' => 'Kejadian sudah selesai.']);
        $data = $request->validate([
            'zona_uraian' => ['required', 'string', 'max:255'],
            'orang_dievakuasi' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $kejadian->update($data + ['zona_ditutup' => true]);
        $this->catat($kejadian, 'Zona ditutup: '.$data['zona_uraian'].(isset($data['orang_dievakuasi']) ? ", {$data['orang_dievakuasi']} orang dievakuasi" : ''));

        return back()->with('ok', 'Penutupan zona tercatat.');
    }

    public function selesai(Request $request, GeoKejadian $kejadian)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);
        if (!$kejadian->terbuka()) return back()->withErrors(['tarp' => 'Kejadian sudah selesai.']);
        $alasan = $request->validate(['alasan_selesai' => ['required', 'string', 'min:10', 'max:2000']])['alasan_selesai'];

        if (!$kejadian->diakui_pada) return back()->withErrors(['tarp' => 'Kejadian belum diakui.']);
        if (!$kejadian->tindakanLengkap()) return back()->withErrors(['tarp' => 'Masih ada tindakan TARP yang belum dicentang.']);

        // Laju yang masih di atas tingkat kejadian tidak boleh ditutup diam-diam.
        $l = $kejadian->lereng;
        $kini = $l ? Tarp::dariLaju($l) : null;
        if ($kini && Tarp::URUTAN[$kini[0]] >= Tarp::URUTAN[$kejadian->tingkat]) {
            return back()->withErrors(['tarp' => "Laju terhitung lereng ini masih {$kini[2]} (tingkat ".Tarp::LABEL[$kini[0]].'). Kejadian belum dapat ditutup.']);
        }

        $kejadian->update(['status' => 'selesai', 'selesai_pada' => now(), 'selesai_oleh' => auth()->user()?->name, 'alasan_selesai' => $alasan]);
        $this->catat($kejadian, 'Ditutup oleh '.auth()->user()?->name);
        ActivityLog::write('Tutup kejadian TARP', (string) $kejadian->id, 'geoteknik');

        return back()->with('ok', 'Kejadian TARP ditutup.'.($kejadian->zona_ditutup ? ' Zona boleh dibuka kembali sesuai penilaian geoteknik.' : ''));
    }

    public function simpanRencana(Request $request)
    {
        abort_unless(Alur::peninjau(auth()->user()), 403);
        $data = $request->validate([
            'tingkat' => ['required', Rule::in(array_keys(Tarp::URUTAN))],
            'tindakan' => ['required', 'array', 'min:1', 'max:20'],
            'tindakan.*' => ['required', 'string', 'max:255'],
            'respons_menit' => ['required', 'integer', 'min:1', 'max:10080'],
            'penanggung_jawab' => ['nullable', 'string', 'max:150'],
        ]);
        GeoTarp::query()->updateOrCreate(
            ['company_id' => auth()->user()?->company_id, 'tingkat' => $data['tingkat']],
            ['tindakan' => array_values(array_filter($data['tindakan'], fn ($t) => trim($t) !== '')), 'respons_menit' => $data['respons_menit'], 'penanggung_jawab' => $data['penanggung_jawab'] ?? null],
        );

        return back()->with('ok', 'Rencana TARP tingkat '.Tarp::LABEL[$data['tingkat']].' disimpan. Berlaku untuk kejadian berikutnya.');
    }

    private function catat(GeoKejadian $k, string $teks): void
    {
        $r = $k->riwayat ?: [];
        $r[] = ['waktu' => Waktu::kini()->format('d M H:i'), 'teks' => $teks];
        $k->update(['riwayat' => $r]);
    }

    /** @return list<array{kode:string,level:string,judul:string,ket:string,saran:string}> */
    public static function peringatan(): array
    {
        return GeoKejadian::with('lereng')->where('status', 'terbuka')->get()->map(fn (GeoKejadian $k) => [
            'kode' => 'tarp-'.$k->id,
            'level' => in_array($k->tingkat, ['siaga', 'awas'], true) || $k->terlambat() ? 'tinggi' : 'sedang',
            'judul' => "TARP {$k->lereng?->kode}: ".Tarp::LABEL[$k->tingkat].($k->terlambat() ? ', belum diakui melewati batas respons' : ($k->diakui_pada ? '' : ', menunggu pengakuan')),
            'ket' => (Tarp::PEMICU[$k->pemicu] ?? $k->pemicu).($k->nilai ? ": {$k->nilai}" : '').'. Dibuka '.$k->mulai?->format('d M H:i').'.',
            'saran' => 'Buka halaman TARP, akui kejadian, dan jalankan tindakannya.',
        ])->values()->all();
    }
}
