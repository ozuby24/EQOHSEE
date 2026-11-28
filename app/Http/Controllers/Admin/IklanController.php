<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Iklan\{Kampanye, Pengiklan, Prospek};
use App\Support\Anggota\{Katalog, Metrik};
use App\Support\Menu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pengelola Iklan & Sponsor (FSD §14 Ads Manager; PRD §7.7). Sponsor
 * langsung — eksklusif per modul, eCPM, atau per prospek — dijual
 * EQOHSEE sendiri: seluruh nilainya masuk, dan iklannya kontekstual
 * (vendor perancah di modul Perancah, lab lingkungan di modul Lingkungan).
 */
class IklanController extends Controller
{
    public function index()
    {
        $stat = collect(Metrik::iklan(30))->keyBy('id');
        $semua = collect(Metrik::iklan(36500))->keyBy('id');
        $modul = $this->modul();

        return Inertia::render('Admin/Iklan', [
            'judul'    => 'Iklan & Sponsor',
            'subjudul' => 'Iklan pembuka modul untuk Bronze — sponsor langsung dan promosi EQOHSEE',
            'kampanye' => Kampanye::query()->with('pengiklan:id,nama,kontak')->withCount('prospek')
                ->where('slot', 'pembuka_modul')->orderByDesc('aktif')->orderBy('cadangan')->latest('id')->get()
                ->map(fn (Kampanye $k) => [
                    'id' => $k->id, 'judul' => $k->judul, 'isi' => $k->isi, 'ajakan' => $k->ajakan, 'tautan' => $k->tautan,
                    'pengiklan' => $k->pengiklan?->nama, 'kontak' => $k->pengiklan?->kontak,
                    'model' => $k->model_harga, 'harga' => $k->harga, 'cadangan' => (bool) $k->cadangan,
                    'target' => array_values((array) ($k->target_modul ?? [])),
                    'targetLabel' => $k->target_modul ? collect($k->target_modul)->map(fn ($m) => $modul[$m] ?? $m)->implode(', ') : 'Semua modul',
                    'mulai' => $k->mulai?->toDateString(), 'berakhir' => $k->berakhir?->toDateString(),
                    'bobot' => (int) $k->bobot, 'maksTayang' => $k->maks_tayang, 'terimaProspek' => (bool) $k->terima_prospek,
                    'catatan' => $k->catatan, 'aktif' => (bool) $k->aktif,
                    'gambar' => $k->jenis_materi === 'gambar' ? \App\Support\Berkas::terbuka($k->materi) : null,
                    'stat30' => $stat->get($k->id), 'statSemua' => $semua->get($k->id),
                    'prospek' => (int) $k->prospek_count,
                    'laporan' => route('admin.iklan.laporan', $k->id),
                    'unduhProspek' => route('admin.iklan.prospek', $k->id),
                ])->values(),
            'pengiklan' => Pengiklan::query()->orderBy('nama')->pluck('nama')->values(),
            'modul' => collect($modul)->map(fn ($label, $kunci) => ['nilai' => $kunci, 'label' => $label])->values(),
            'model' => collect(Kampanye::MODEL)->map(fn ($label, $kunci) => ['nilai' => $kunci, 'label' => $label])->values(),
            'tarif' => [
                'ecpm' => 60000, 'eksklusifMin' => 1500000, 'eksklusifMaks' => 3000000, 'prospek' => 150000,
            ],
            'tautan' => ['simpan' => route('admin.iklan.simpan'), 'monetisasi' => route('admin.monetisasi')],
        ]);
    }

    public function simpan(Request $request)
    {
        $data = $this->periksa($request);
        $k = new Kampanye(['slot' => 'pembuka_modul']);
        $this->isi($k, $data, $request);

        return back()->with('sukses', "Kampanye \"{$k->judul}\" disimpan.");
    }

    public function ubah(Request $request, Kampanye $kampanye)
    {
        $data = $this->periksa($request, $kampanye);
        $this->isi($kampanye, $data, $request);

        return back()->with('sukses', "Kampanye \"{$kampanye->judul}\" diperbarui.");
    }

    public function aktif(Request $request, Kampanye $kampanye)
    {
        $kampanye->update(['aktif' => ! $kampanye->aktif]);

        return back()->with('sukses', $kampanye->aktif ? 'Kampanye dinyalakan.' : 'Kampanye dimatikan.');
    }

    /** Laporan harian per modul untuk dikirim ke sponsor (tanpa data pribadi). */
    public function laporan(Kampanye $kampanye): StreamedResponse
    {
        $baris = DB::table('iklan_statistik_harian')->where('kampanye_id', $kampanye->id)
            ->orderBy('tanggal')->orderBy('modul')->get();
        $modul = $this->modul();

        return response()->streamDownload(function () use ($baris, $modul) {
            $f = fopen('php://output', 'w');
            fputcsv($f, ['tanggal', 'modul', 'tayang', 'selesai', 'lewati', 'klik', 'prospek', 'ctr_persen']);
            foreach ($baris as $b) {
                $ctr = $b->tayang ? round(($b->klik + $b->prospek) * 100 / $b->tayang, 2) : 0;
                fputcsv($f, [$b->tanggal, $modul[$b->modul] ?? $b->modul, $b->tayang, $b->selesai, $b->lewati, $b->klik, $b->prospek, $ctr]);
            }
            fclose($f);
        }, 'laporan-iklan-'.$kampanye->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Prospek untuk diteruskan ke pengiklan; ditandai sudah diteruskan saat diunduh. */
    public function prospek(Kampanye $kampanye): StreamedResponse
    {
        $daftar = Prospek::query()->where('kampanye_id', $kampanye->id)->orderBy('id')->get();
        Prospek::query()->where('kampanye_id', $kampanye->id)->whereNull('diteruskan_pada')->update(['diteruskan_pada' => now()]);
        $modul = $this->modul();

        return response()->streamDownload(function () use ($daftar, $modul) {
            $f = fopen('php://output', 'w');
            fputcsv($f, ['waktu', 'modul', 'nama', 'perusahaan', 'jabatan', 'surel', 'telepon', 'kebutuhan', 'setuju_pada']);
            foreach ($daftar as $p) {
                fputcsv($f, [$p->created_at?->toDateTimeString(), $modul[$p->modul] ?? $p->modul, $p->nama, $p->perusahaan,
                    $p->jabatan, $p->surel, $p->telepon, $p->pesan, $p->setuju_pada?->toDateTimeString()]);
            }
            fclose($f);
        }, 'prospek-iklan-'.$kampanye->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ───────────── dalaman ───────────── */

    /** @return array<string,string> kunci menu → label (modul yang mungkin menampilkan iklan) */
    private function modul(): array
    {
        $kecuali = array_merge(['admin', 'pembelian'], (array) config('anggota.iklan.kecuali_modul', []));

        return collect(Menu::all())->reject(fn ($m, $k) => in_array($k, $kecuali, true))
            ->map(fn ($m) => $m['label'])->all();
    }

    private function periksa(Request $request, ?Kampanye $kini = null): array
    {
        $data = $request->validate([
            'model'      => ['required', Rule::in(array_keys(Kampanye::MODEL))],
            'pengiklan'  => ['nullable', 'string', 'max:150', 'required_unless:model,promo'],
            'kontak'     => ['nullable', 'string', 'max:150'],
            'judul'      => ['required', 'string', 'max:120'],
            'isi'        => ['nullable', 'string', 'max:300'],
            'ajakan'     => ['nullable', 'string', 'max:60'],
            'tautan'     => ['nullable', 'string', 'max:255', 'regex:#^(https://|/(?!/))#'],
            'target'     => ['array'],
            'target.*'   => ['string', Rule::in(array_keys($this->modul()))],
            'mulai'      => ['nullable', 'date'],
            'berakhir'   => ['nullable', 'date', 'after_or_equal:mulai'],
            'harga'      => ['nullable', 'integer', 'min:0', 'required_unless:model,promo'],
            'maksTayang' => ['nullable', 'integer', 'min:1'],
            'bobot'      => ['nullable', 'integer', 'min:1', 'max:100'],
            'terimaProspek' => ['boolean'],
            'catatan'    => ['nullable', 'string', 'max:255'],
            'aktif'      => ['boolean'],
            'gambar'     => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:400'],
            'hapusGambar' => ['boolean'],
        ], [
            'tautan.regex' => 'Tautan harus diawali https:// atau / (halaman EQOHSEE).',
            'pengiklan.required_unless' => 'Isi nama pengiklan untuk kampanye sponsor.',
            'harga.required_unless' => 'Isi harga sesuai model (per bulan, per 1.000 tayangan, atau per prospek).',
        ]);

        /* Eksklusif berarti eksklusif: dua sponsor tidak boleh menguasai
           modul yang sama pada tanggal yang bertumpuk. */
        if ($data['model'] === Kampanye::EKSKLUSIF) {
            $target = $data['target'] ?? [];
            $bentrok = Kampanye::query()->where('model_harga', Kampanye::EKSKLUSIF)->where('aktif', true)
                ->when($kini, fn ($q) => $q->whereKeyNot($kini->id))->get()
                ->first(function (Kampanye $k) use ($target, $data) {
                    $lain = (array) ($k->target_modul ?? []);
                    $modulBentrok = ! $target || ! $lain || array_intersect($target, $lain);
                    $mulaiA = $data['mulai'] ?? '0000-01-01'; $akhirA = $data['berakhir'] ?? '9999-12-31';
                    $mulaiB = $k->mulai?->toDateString() ?? '0000-01-01'; $akhirB = $k->berakhir?->toDateString() ?? '9999-12-31';

                    return $modulBentrok && $mulaiA <= $akhirB && $mulaiB <= $akhirA;
                });

            if ($bentrok) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'target' => "Bentrok dengan sponsor eksklusif \"{$bentrok->judul}\" pada modul & tanggal yang sama.",
                ]);
            }
        }

        return $data;
    }

    private function isi(Kampanye $k, array $data, Request $request): void
    {
        $promo = $data['model'] === Kampanye::PROMO;
        $pengiklan = $promo ? null : Pengiklan::query()->firstOrCreate(['nama' => trim($data['pengiklan'])]);
        if ($pengiklan && filled($data['kontak'] ?? null)) $pengiklan->update(['kontak' => $data['kontak']]);

        $materi = $k->materi;
        if (($data['hapusGambar'] ?? false) && $materi) {
            Storage::disk('public')->delete($materi);
            $materi = null;
        }
        if ($request->hasFile('gambar')) {
            if ($materi) Storage::disk('public')->delete($materi);
            $materi = $request->file('gambar')->store('iklan', 'public');
        }

        $k->fill([
            'pengiklan_id' => $pengiklan?->id,
            'judul' => $data['judul'], 'isi' => $data['isi'] ?? null, 'ajakan' => $data['ajakan'] ?? null,
            'tautan' => $data['tautan'] ?? null,
            'target_modul' => ($data['target'] ?? []) ?: null,
            'mulai' => $data['mulai'] ?? null, 'berakhir' => $data['berakhir'] ?? null,
            'model_harga' => $data['model'], 'harga' => $promo ? null : (int) ($data['harga'] ?? 0),
            'maks_tayang' => $data['maksTayang'] ?? null, 'bobot' => $data['bobot'] ?? 1,
            'terima_prospek' => ! $promo && (($data['terimaProspek'] ?? false) || $data['model'] === Kampanye::PROSPEK),
            'catatan' => $data['catatan'] ?? null, 'cadangan' => $promo,
            'aktif' => (bool) ($data['aktif'] ?? true),
            'jenis_materi' => $materi ? 'gambar' : 'promo', 'materi' => $materi, 'durasi_detik' => 5,
        ])->save();
    }
}
