<?php

namespace App\Http\Controllers\Statistik;

use App\Models\Statistik\{BukaKunci, Jejak, Laporan, Peringatan, Periode};
use App\Models\TpkkpAssessment;
use App\Support\Statistik\{Kepatuhan, Mesin, Miners, Regulasi};
use App\Support\Tpkkp;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Gate, Schema};
use Illuminate\Validation\{Rule, ValidationException};
use Inertia\Inertia;

/**
 * Compliance: Command Center SLA, rapor IUJP, kunci periode beserta
 * berita acara revisinya, pengesahan laporan berkala, dan bundel
 * formulir MINERS.
 */
class KepatuhanController extends BasisStatistik
{
    public function index(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        $k = Kepatuhan::untuk($c);
        $butir = $k->butir();
        $kini = Waktu::kini();
        $lalu = $kini->copy()->subMonthNoOverflow()->format('Y-m');

        return Inertia::render('Statistik/Kepatuhan', $this->bersama($request, $c) + [
            'judul' => 'Command Center SLA', 'subjudul' => 'Seluruh tenggat regulasi yang sedang berjalan — yang paling mendesak di atas.',
            'butir' => $butir,
            'ringkas' => collect(['merah', 'emas', 'biru', 'hijau'])->mapWithKeys(fn ($n) => [$n => collect($butir)->where('nada', $n)->count()])->all(),
            'kelengkapan' => $this->kelengkapan($k, $lalu),
            'bulanLalu' => $lalu,
            'tpkkp' => $this->tpkkp($c),
            'riwayat' => Peringatan::query()->when($c, fn ($q) => $q->where('company_id', $c))->latest()->limit(40)->get()
                ->map(fn (Peringatan $p) => ['id' => $p->id, 'aturan' => $p->aturan, 'tahap' => $p->tahap, 'nada' => $p->nada, 'pesan' => $p->pesan,
                    'penerima' => $p->penerima, 'pada' => Waktu::lokal($p->created_at)?->format('Y-m-d H:i')])->all(),
            'izin' => $this->hak(),
        ]);
    }

    /** Daftar periksa kelengkapan data bulan lalu sebelum laporan bulanan dikirim. */
    private function kelengkapan(Kepatuhan $k, string $ym): array
    {
        $m = $k->m;
        [$a, $z] = Regulasi::bulan($ym);
        $d = $a->toDateString();
        $s = $z->toDateString().' 23:59:59';
        $hari = (int) $z->format('j');
        $wajib = $k->wajibLapor();

        $disetujui = $m->l->tabel('stat_manpower', 'm')->where('m.status', 'disetujui')->whereBetween('m.tanggal', [$d, $s])
            ->get(['m.tanggal', 'm.perusahaan', 'm.company_id'])
            ->map(fn ($r) => $m->l->namaEfektif($r->perusahaan, $r->company_id).'|'.substr((string) $r->tanggal, 0, 10))->unique();
        $terisi = $wajib->sum(fn ($p) => $disetujui->filter(fn ($x) => str_starts_with($x, $p.'|'))->count());
        $menunggu = $m->l->tabel('stat_manpower', 'm')->whereIn('m.status', ['draf', 'diajukan', 'diverifikasi'])->whereBetween('m.tanggal', [$d, $s])->count();

        $insiden = $m->insiden($d, $z->toDateString());
        $kt = $insiden->where('kt', true);
        $korban = $m->korban($z->toDateString())->filter(fn ($x) => $x->bulan === $ym && $x->kt);
        $tanpaLapisan = $korban->filter(fn ($x) => !$x->korban_id)->count();
        $belumLapor = $insiden->filter(fn ($i) => ($i->kt || $i->regulasi === 'kejadian_berbahaya') && !$i->dilaporkan_kait_pada)->count();
        $mcu = $m->l->tabel('stat_mcu', 'x')->count();

        return [
            ['butir' => 'Jam kerja harian disetujui', 'nilai' => $wajib->isEmpty() ? 'Daftar perusahaan kosong' : "{$terisi} dari ".($wajib->count() * $hari).' hari-perusahaan',
                'baik' => $wajib->isNotEmpty() && $terisi >= $wajib->count() * $hari, 'tautan' => route('statistik.manpower', ['tanggal' => $z->toDateString()])],
            ['butir' => 'Laporan jam kerja yang belum disetujui', 'nilai' => $menunggu.' baris', 'baik' => $menunggu === 0,
                'tautan' => route('statistik.manpower', ['tanggal' => $z->toDateString()])],
            ['butir' => 'Korban kecelakaan tambang dengan data hari hilang', 'nilai' => ($korban->count() - $tanpaLapisan).' dari '.$korban->count(),
                'baik' => $tanpaLapisan === 0, 'tautan' => route('statistik.kecelakaan', ['bulan' => $ym])],
            ['butir' => 'Insiden wajib lapor yang sudah dilaporkan ke KaIT', 'nilai' => $belumLapor ? $belumLapor.' belum dilaporkan' : 'Semua terlapor',
                'baik' => $belumLapor === 0, 'tautan' => route('statistik.kecelakaan', ['bulan' => $ym])],
            ['butir' => 'Kecelakaan tambang terverifikasi 5 kriteria', 'nilai' => $kt->count().' kasus', 'baik' => true,
                'tautan' => route('statistik.kecelakaan', ['bulan' => $ym])],
            ['butir' => 'Register MCU terisi', 'nilai' => $mcu.' rekam', 'baik' => $mcu > 0, 'tautan' => route('statistik.mcu')],
        ];
    }

    /** Skor PTPKKP terakhir perusahaan — modul TPKKP tetap pemilik penilaiannya. */
    private function tpkkp(?int $c): ?array
    {
        if (!$c || !Schema::hasTable('tpkkp_assessments')) return null;
        $a = TpkkpAssessment::withoutGlobalScopes()->where('company_id', $c)->orderByDesc('tahun')->first();
        if (!$a) return null;
        $h = Tpkkp::totalCalc($a->scores ?? []);

        return ['tahun' => $a->tahun, 'status' => $a->status, 'skor' => $h['score'] !== null ? round((float) $h['score'], 2) : null,
            'kategori' => $h['category'] ?? null, 'tautan' => route('tpkkp.index')];
    }

    /* ═══════════ rapor IUJP ═══════════ */

    public function rapor(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        $bulan = $this->bulanDiminta($request);

        return Inertia::render('Statistik/Rapor', $this->bersama($request, $c) + [
            'judul' => 'Rapor Kinerja IUJP', 'subjudul' => 'Skor bulanan mitra: kepatuhan lapor jam kerja, CAPA tepat waktu, MCU & kompetensi, dan program KP.',
            'bulan' => $bulan, 'rapor' => Kepatuhan::untuk($c)->rapor($bulan),
            'bobot' => Regulasi::BOBOT_IUJP, 'capaKritisHari' => Regulasi::CAPA_KRITIS_HARI,
            'izin' => $this->hak(),
        ]);
    }

    /* ═══════════ periode & laporan ═══════════ */

    public function periode(Request $request)
    {
        $c = $this->perusahaanAktif($request);
        $bulan = $this->bulanDiminta($request);
        $tahun = (int) substr($bulan, 0, 4);
        $kini = Waktu::kini()->format('Y-m');
        $akhir = min($tahun.'-12', $kini);
        $seri = $akhir >= $tahun.'-01' ? Mesin::untuk($c)->rentang($tahun.'-01', $akhir) : [];

        $periode = Periode::query()->when($c, fn ($q) => $q->where('company_id', $c))->where('bulan', 'like', $tahun.'-%')->get()->keyBy('bulan');
        $laporan = Laporan::query()->when($c, fn ($q) => $q->where('company_id', $c))->where('periode', 'like', $tahun.'-%')->with('pengesah:id,name')->get();
        $lapor = fn (string $jenis, string $p) => $laporan->first(fn ($l) => $l->jenis === $jenis && $l->periode === $p);
        $permintaan = BukaKunci::query()->when($c, fn ($q) => $q->where('company_id', $c))->with(['periode:id,bulan', 'peminta:id,name', 'pemutus:id,name'])
            ->latest()->limit(30)->get();

        $bulanan = [];
        for ($i = 1; $i <= 12; $i++) {
            $ym = sprintf('%d-%02d', $tahun, $i);
            $p = $periode->get($ym);
            $l = $lapor(Laporan::BULANAN, $ym);
            $b = $seri[$ym] ?? null;
            $bulanan[] = [
                'bulan' => $ym, 'lewat' => $ym < $kini, 'kunci' => $p?->kunci ?? Periode::TERBUKA,
                'dikunci_pada' => $p?->dikunci_pada ? Waktu::lokal($p->dikunci_pada)?->format('Y-m-d H:i') : null,
                'jam' => $b['jam'] ?? 0, 'kasus' => $b['jumlah_kasus'] ?? 0, 'fr' => $b['fr'] ?? 0, 'sr' => $b['sr'] ?? 0,
                'disahkan' => $l?->disahkan_pada ? Waktu::lokal($l->disahkan_pada)?->format('Y-m-d H:i') : null, 'pengesah' => $l?->pengesah?->name,
                'no_bukti' => $l?->no_bukti, 'dikirim' => $l?->dikirim_pada ? Waktu::lokal($l->dikirim_pada)?->format('Y-m-d H:i') : null,
                'menunggu_buka' => $p ? $permintaan->contains(fn ($r) => $r->periode_id === $p->id && $r->status === 'menunggu') : false,
                'tenggat' => \Carbon\CarbonImmutable::createFromFormat('!Y-m', $ym)->addMonthNoOverflow()->startOfMonth()->addDays(4)->toDateString(),
            ];
        }

        $triwulan = [];
        for ($q = 1; $q <= 4; $q++) {
            $kode = $tahun.'-Q'.$q;
            $l = $lapor(Laporan::TRIWULAN, $kode);
            $akhirTw = \Carbon\CarbonImmutable::createFromFormat('!Y-m', sprintf('%d-%02d', $tahun, $q * 3))->endOfMonth();
            $triwulan[] = [
                'kode' => $kode, 'lewat' => $akhirTw->format('Y-m') < $kini, 'tenggat' => $akhirTw->addDays(30)->toDateString(),
                'disahkan' => $l?->disahkan_pada ? Waktu::lokal($l->disahkan_pada)?->format('Y-m-d H:i') : null, 'pengesah' => $l?->pengesah?->name,
                'no_bukti' => $l?->no_bukti, 'dikirim' => $l?->dikirim_pada ? Waktu::lokal($l->dikirim_pada)?->format('Y-m-d H:i') : null,
            ];
        }

        return Inertia::render('Statistik/Periode', $this->bersama($request, $c) + [
            'judul' => 'Periode & Laporan MINERS', 'subjudul' => 'Kunci periode, berita acara revisi, pengesahan KTT, nomor bukti lapor, dan bundel formulir MINERS.',
            'bulan' => $bulan, 'tahun' => $tahun, 'bulanan' => $bulanan, 'triwulan' => $triwulan,
            'permintaan' => $permintaan->map(fn (BukaKunci $r) => ['id' => $r->id, 'bulan' => $r->periode?->bulan, 'alasan' => $r->alasan,
                'status' => $r->status, 'peminta' => $r->peminta?->name, 'pemutus' => $r->pemutus?->name, 'catatan' => $r->catatan_putusan,
                'pada' => Waktu::lokal($r->created_at)?->format('Y-m-d H:i'), 'diputus_pada' => $r->diputus_pada ? Waktu::lokal($r->diputus_pada)?->format('Y-m-d H:i') : null])->all(),
            'jejak' => Jejak::query()->when($c, fn ($q) => $q->where('company_id', $c))->latest('created_at')->limit(60)->get()
                ->map(fn (Jejak $j) => ['id' => $j->id, 'pada' => Waktu::lokal($j->created_at)?->format('Y-m-d H:i'), 'oleh' => $j->nama_pengguna,
                    'objek' => $j->objek, 'objek_id' => $j->objek_id, 'aksi' => $j->aksi, 'alasan' => $j->alasan,
                    'sebelum' => $j->sebelum, 'sesudah' => $j->sesudah])->all(),
            'bolehUnduh' => $c !== null,
            'izin' => $this->hak(),
        ]);
    }

    private static function cekBulan(string $bulan): string
    {
        abort_unless((bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan), 404);

        return $bulan;
    }

    /** Kunci lunak (HSE), kunci keras dengan potret (KTT), atau buka kunci lunak. */
    public function kunci(Request $request, string $bulan)
    {
        $bulan = self::cekBulan($bulan);
        $c = $this->perusahaanSimpan($request);
        $tingkat = $request->validate(['tingkat' => ['required', Rule::in([Periode::TERBUKA, Periode::LUNAK, Periode::KERAS])]])['tingkat'];
        if ($bulan >= Waktu::kini()->format('Y-m')) {
            throw ValidationException::withMessages(['tingkat' => 'Hanya bulan yang sudah berakhir yang dapat dikunci.']);
        }
        Gate::authorize($tingkat === Periode::KERAS ? 'statistik.kunci' : 'statistik.verifikasi');

        $p = Periode::query()->firstOrNew(['company_id' => $c, 'bulan' => $bulan], ['kunci' => Periode::TERBUKA]);
        if ($p->kunci === Periode::KERAS) {
            throw ValidationException::withMessages(['tingkat' => 'Periode '.$bulan.' sudah dikunci keras — buka lewat berita acara revisi yang disetujui KTT.']);
        }
        if ($p->kunci === $tingkat) return back()->with('ok', 'Periode '.$bulan.' sudah berstatus '.$tingkat.'.');

        $sebelum = $p->kunci;
        DB::transaction(function () use ($p, $tingkat, $bulan, $c, $request) {
            $p->fill([
                'company_id' => $c, 'kunci' => $tingkat,
                'dikunci_pada' => $tingkat === Periode::TERBUKA ? null : now(), 'dikunci_oleh' => $tingkat === Periode::TERBUKA ? null : $request->user()->id,
                // Potret dihitung dari data hidup, tidak dari potret lama.
                'potret' => $tingkat === Periode::KERAS ? Mesin::untuk($c)->bulan($bulan, true) : null,
            ])->save();
        });
        Jejak::catat($c, 'periode', $p->id, 'kunci', ['kunci' => $sebelum], ['kunci' => $tingkat, 'bulan' => $bulan]);
        $this->catat($c, 'Kunci', 'Periode', $bulan.' → '.$tingkat);

        return back()->with('ok', match ($tingkat) {
            Periode::KERAS => 'Periode '.$bulan.' dikunci keras — angka FR/SR dan indikator kesehatannya dibekukan sebagai potret.',
            Periode::LUNAK => 'Periode '.$bulan.' dikunci lunak — hanya HSE yang masih dapat menyunting untuk rekonsiliasi.',
            default => 'Kunci lunak periode '.$bulan.' dibuka.',
        });
    }

    /** Berita acara revisi: minta membuka kunci keras. */
    public function mintaBuka(Request $request, string $bulan)
    {
        $bulan = self::cekBulan($bulan);
        Gate::authorize('statistik.verifikasi');
        $c = $this->perusahaanSimpan($request);
        $data = $request->validate(['alasan' => ['required', 'string', 'min:20', 'max:2000']], [], ['alasan' => 'alasan revisi']);
        $p = Periode::query()->where('company_id', $c)->where('bulan', $bulan)->first();
        if (!$p || $p->kunci !== Periode::KERAS) {
            throw ValidationException::withMessages(['alasan' => 'Hanya periode yang dikunci keras yang memerlukan berita acara revisi.']);
        }
        if (BukaKunci::query()->where('periode_id', $p->id)->where('status', 'menunggu')->exists()) {
            throw ValidationException::withMessages(['alasan' => 'Sudah ada berita acara revisi '.$bulan.' yang menunggu keputusan KTT.']);
        }

        $r = BukaKunci::create(['company_id' => $c, 'periode_id' => $p->id, 'alasan' => $data['alasan'], 'diminta_oleh' => $request->user()->id]);
        Jejak::catat($c, 'buka_kunci', $r->id, 'minta', null, ['bulan' => $bulan], $data['alasan']);
        $this->catat($c, 'Minta Buka', 'Periode', $bulan);

        return back()->with('ok', 'Berita acara revisi '.$bulan.' diajukan ke KTT.');
    }

    /** KTT memutus berita acara revisi. Disetujui: periode kembali ke kunci lunak, potret dilepas. */
    public function putusBuka(Request $request, int $id)
    {
        Gate::authorize('statistik.kunci');
        $r = BukaKunci::query()->whereKey($id)->with('periode')->firstOrFail();
        $data = $request->validate(['aksi' => ['required', Rule::in(['setujui', 'tolak'])], 'catatan' => ['nullable', 'string', 'max:500']]);
        if ($r->status !== 'menunggu') return back()->with('galat', 'Berita acara ini sudah diputus.');
        if ($data['aksi'] === 'tolak' && blank($data['catatan'] ?? null)) {
            throw ValidationException::withMessages(['catatan' => 'Tulis alasan penolakan.']);
        }

        DB::transaction(function () use ($r, $data, $request) {
            $r->forceFill(['status' => $data['aksi'] === 'setujui' ? 'disetujui' : 'ditolak', 'diputus_oleh' => $request->user()->id,
                'diputus_pada' => now(), 'catatan_putusan' => $data['catatan'] ?? null])->save();
            if ($data['aksi'] === 'setujui' && $r->periode) {
                $r->periode->forceFill(['kunci' => Periode::LUNAK, 'potret' => null])->save();
            }
        });
        Jejak::catat($r->company_id, 'buka_kunci', $r->id, $data['aksi'], ['status' => 'menunggu'], ['status' => $r->status, 'bulan' => $r->periode?->bulan], $data['catatan'] ?? null);
        $this->catat($r->company_id, $data['aksi'] === 'setujui' ? 'Setujui Buka' : 'Tolak Buka', 'Periode', (string) $r->periode?->bulan);

        return back()->with('ok', $data['aksi'] === 'setujui'
            ? 'Disetujui — periode '.$r->periode?->bulan.' kembali ke kunci lunak untuk revisi. Kunci keras lagi setelah selesai.'
            : 'Berita acara revisi ditolak.');
    }

    /** Pengesahan KTT dan nomor bukti lapor MINERS untuk laporan bulanan / triwulanan. */
    public function laporan(Request $request)
    {
        $c = $this->perusahaanSimpan($request);
        $data = $request->validate([
            'jenis' => ['required', Rule::in([Laporan::BULANAN, Laporan::TRIWULAN])],
            'periode' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2]|Q[1-4])$/'],
            'aksi' => ['required', Rule::in(['sahkan', 'bukti'])],
            'no_bukti' => ['nullable', 'required_if:aksi,bukti', 'string', 'max:100'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ], [], ['no_bukti' => 'nomor bukti lapor']);
        $bulanan = $data['jenis'] === Laporan::BULANAN;
        if ($bulanan !== (bool) preg_match('/^\d{4}-\d{2}$/', $data['periode'])) {
            throw ValidationException::withMessages(['periode' => 'Periode tidak sesuai jenis laporannya.']);
        }
        $akhir = $bulanan ? $data['periode'] : substr($data['periode'], 0, 4).'-'.sprintf('%02d', (int) substr($data['periode'], -1) * 3);
        if ($akhir >= Waktu::kini()->format('Y-m')) {
            throw ValidationException::withMessages(['periode' => 'Periode laporan belum berakhir.']);
        }

        $l = Laporan::query()->firstOrNew(['company_id' => $c, 'jenis' => $data['jenis'], 'periode' => $data['periode']]);

        if ($data['aksi'] === 'sahkan') {
            Gate::authorize('statistik.kunci');
            DB::transaction(function () use ($l, $c, $data, $bulanan, $request) {
                // Pengesahan bulanan sekaligus mengunci keras bulannya beserta potret angkanya.
                if ($bulanan) {
                    $p = Periode::query()->firstOrNew(['company_id' => $c, 'bulan' => $data['periode']]);
                    if ($p->kunci !== Periode::KERAS) {
                        $p->fill(['company_id' => $c, 'kunci' => Periode::KERAS, 'dikunci_pada' => now(), 'dikunci_oleh' => $request->user()->id,
                            'potret' => Mesin::untuk($c)->bulan($data['periode'], true)])->save();
                        Jejak::catat($c, 'periode', $p->id, 'kunci', null, ['kunci' => Periode::KERAS, 'bulan' => $data['periode']], 'Disahkan KTT');
                    }
                }
                $l->fill(['company_id' => $c, 'disahkan_pada' => now(), 'disahkan_oleh' => $request->user()->id,
                    'catatan' => $data['catatan'] ?? $l->catatan])->save();
            });
            Jejak::catat($c, 'laporan', $l->id, 'sahkan', null, ['jenis' => $l->jenis, 'periode' => $l->periode]);
            $this->catat($c, 'Sahkan', 'Laporan '.$l->jenis, $l->periode);

            return back()->with('ok', 'Laporan '.$l->jenis.' '.$l->periode.' disahkan KTT.'.($bulanan ? ' Periodenya dikunci keras.' : ''));
        }

        if (!Gate::any(['statistik.verifikasi', 'statistik.kunci'])) abort(403);
        if (!$l->exists || !$l->disahkan_pada) {
            throw ValidationException::withMessages(['no_bukti' => 'Laporan harus disahkan KTT sebelum nomor bukti lapor dicatat.']);
        }
        $sebelum = $l->no_bukti;
        $l->fill(['no_bukti' => trim($data['no_bukti']), 'dikirim_pada' => $l->dikirim_pada ?? now(), 'catatan' => $data['catatan'] ?? $l->catatan])->save();
        Jejak::catat($c, 'laporan', $l->id, 'bukti', ['no_bukti' => $sebelum], ['no_bukti' => $l->no_bukti]);
        $this->catat($c, 'Bukti Lapor', 'Laporan '.$l->jenis, $l->periode.' · '.$l->no_bukti);

        return back()->with('ok', 'Nomor bukti lapor '.$l->periode.' tercatat — SLA laporan ini selesai.');
    }

    /** Bundel formulir MINERS bulan ini dalam satu .xlsx. */
    public function miners(Request $request, string $bulan)
    {
        $bulan = self::cekBulan($bulan);
        $c = $this->perusahaanAktif($request);
        abort_unless($c !== null, 404, 'Pilih perusahaan lebih dahulu.');
        $this->catat($c, 'Unduh', 'MINERS', $bulan);

        return Miners::unduh(Mesin::untuk($c), $bulan, (string) $this->namaPerusahaan($c));
    }
}
