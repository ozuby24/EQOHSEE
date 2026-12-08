<?php

namespace App\Http\Controllers\Mohis;

use App\Models\Mohis\{Jejak, Keputusan, Pekerja, Pemeriksaan, Setelan, Skor};
use App\Support\Mohis\{Hasil, Prioritas, Registri, Sinkron};
use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Kelayakan kerja (fit-to-work).
 *
 * Keputusan hanya lahir dari tanda tangan dokter perusahaan (hak tinjau);
 * skor setinggi apa pun tidak pernah mengubahnya (ST-08). Amandemen
 * membuat versi baru dan menyimpan versi lama beserta alasannya (ST-09).
 *
 * HR melihat status, pembatasan kerja non-medis, dan masa berlaku saja —
 * tidak ada catatan klinis, prioritas, atau tanggal pemeriksaan (ST-11).
 */
class KelayakanController extends BasisMohis
{
    public function index(Request $request)
    {
        $this->wajib($request, 'kelayakan');
        $c = $this->perusahaanAktif($request);
        $klinis = $this->boleh('klinis');
        $s = Setelan::untuk($c);

        $pekerja = Pekerja::query()->when($c, fn ($q) => $q->where('company_id', $c))->where('status', 'Aktif')
            ->orderBy('departemen')->orderBy('nama')->limit(5000)->get(['id', 'kode', 'nama', 'departemen', 'jabatan', 'site', 'kritis']);
        $id = $pekerja->pluck('id')->all();

        $aktif = collect();
        foreach (array_chunk($id, 500) as $p) {
            $aktif = $aktif->concat(Keputusan::query()->whereIn('pekerja_id', $p)->where('aktif', true)->with('pemeriksaan:id,tanggal,jenis')->get());
        }
        $aktif = $aktif->keyBy('pekerja_id');

        $baris = $pekerja->map(function (Pekerja $w) use ($aktif, $klinis, $s) {
            $k = $aktif->get($w->id);
            $sisa = $k?->berlaku_sampai ? Waktu::sisaHari($k->berlaku_sampai) : null;
            $r = [
                'pekerja' => ['id' => $w->id, 'kode' => $w->kode, 'nama' => $w->nama, 'departemen' => $w->departemen, 'jabatan' => $w->jabatan,
                    'site' => $w->site, 'kritis' => $w->kritis()],
                'keputusan' => $k ? [
                    'id' => $k->id, 'versi' => $k->versi, 'status' => $k->status, 'status_label' => Keputusan::STATUS[$k->status] ?? $k->status,
                    'pembatasan' => $k->pembatasan, 'berlaku_sampai' => $k->berlaku_sampai?->toDateString(), 'sisa_hari' => $sisa,
                    'masa' => match (true) { $sisa === null => null, $sisa < 0 => 'kedaluwarsa', $sisa <= $s->pengingat_hari => 'segera', default => 'berlaku' },
                    'penanda_tangan' => $k->penanda_tangan, 'ditandatangani_pada' => $k->ditandatangani_pada?->toIso8601String(),
                    'sinkron' => $k->sinkron, 'sinkron_pesan' => $k->sinkron_pesan,
                ] : null,
            ];
            // Minimum necessary: rincian klinis hanya untuk tenaga kesehatan.
            if ($klinis && $k) {
                $r['keputusan'] += ['catatan_klinis' => $k->catatan_klinis, 'alasan_amandemen' => $k->alasan_amandemen,
                    'pemeriksaan' => $k->pemeriksaan ? ['id' => $k->pemeriksaan->id, 'tanggal' => $k->pemeriksaan->tanggal->toDateString(), 'jenis' => $k->pemeriksaan->jenis] : null];
            }

            return $r;
        })->values();

        $hitung = array_fill_keys(array_keys(Keputusan::STATUS), 0);
        foreach ($aktif as $k) $hitung[$k->status] = ($hitung[$k->status] ?? 0) + 1;

        return Inertia::render('Mohis/Kelayakan', $this->bersama($request, $c) + [
            'baris' => $baris,
            'ringkas' => [
                'status' => collect(Keputusan::STATUS)->map(fn ($l, $k) => ['status' => $k, 'label' => $l, 'n' => $hitung[$k]])->values()->all(),
                'belum' => $baris->whereNull('keputusan')->count(),
                'kedaluwarsa' => $baris->where('keputusan.masa', 'kedaluwarsa')->count(),
                'segera' => $baris->where('keputusan.masa', 'segera')->count(),
            ],
            'menunggu' => $klinis ? $this->menunggu($id) : [],
            'labelStatus' => Keputusan::STATUS,
            'klinis' => $klinis,
            'bolehKirim' => $this->boleh('tinjau') || Gate::allows('statistik.verifikasi'),
            'interval' => $s->interval_mcu_bulan,
        ]);
    }

    /**
     * Pemeriksaan terakhir tiap pekerja yang belum punya keputusan —
     * antrean tanda tangan dokter.
     */
    private function menunggu(array $idPekerja): array
    {
        $terakhir = collect();
        foreach (array_chunk($idPekerja, 500) as $p) {
            $terakhir = $terakhir->concat(Pemeriksaan::query()->whereIn('pekerja_id', $p)->with('pekerja:id,kode,nama,departemen,jabatan,kritis')
                ->get(['id', 'pekerja_id', 'tanggal', 'jenis', 'prioritas']));
        }
        $terakhir = $terakhir->sortBy([['tanggal', 'asc'], ['id', 'asc']])->groupBy('pekerja_id')->map(fn ($g) => $g->last())->values();
        $idPeriksa = $terakhir->pluck('id')->all();

        $sudah = collect();
        $rahma = collect();
        foreach (array_chunk($idPeriksa, 500) as $p) {
            $sudah = $sudah->concat(Keputusan::query()->whereIn('pemeriksaan_id', $p)->pluck('pemeriksaan_id'));
            $rahma = $rahma->concat(Skor::query()->whereIn('pemeriksaan_id', $p)->where('kode', 'RAHMA')->where('versi', Registri::versi('RAHMA'))
                ->get(['pemeriksaan_id', 'status', 'kategori']));
        }
        $sudah = $sudah->flip();
        $rahma = $rahma->keyBy('pemeriksaan_id');

        return $terakhir->reject(fn ($p) => $sudah->has($p->id))
            ->sort(fn ($a, $b) => [Prioritas::peringkat($b->prioritas), $a->tanggal->toDateString()] <=> [Prioritas::peringkat($a->prioritas), $b->tanggal->toDateString()])
            ->take(300)->values()
            ->map(fn (Pemeriksaan $p) => [
                'pemeriksaan_id' => $p->id, 'tanggal' => $p->tanggal->toDateString(), 'jenis' => $p->jenis, 'prioritas' => $p->prioritas,
                'prioritas_label' => Prioritas::LABEL[$p->prioritas] ?? null,
                'rahma' => ($r = $rahma->get($p->id)) && $r->status === Hasil::DIHITUNG ? $r->kategori : null,
                'pekerja' => ['id' => $p->pekerja?->id, 'kode' => $p->pekerja?->kode, 'nama' => $p->pekerja?->nama,
                    'departemen' => $p->pekerja?->departemen, 'jabatan' => $p->pekerja?->jabatan, 'kritis' => (bool) $p->pekerja?->kritis()],
            ])->all();
    }

    /** Aturan isian keputusan — sama untuk tanda tangan pertama dan amandemen. */
    private function aturan(Request $request, bool $amandemen): array
    {
        return $request->validate(array_filter([
            'pekerja_id' => $amandemen ? null : ['required', 'integer'],
            'pemeriksaan_id' => $amandemen ? null : ['nullable', 'integer'],
            'status' => ['required', Rule::in(array_keys(Keputusan::STATUS))],
            'pembatasan' => ['nullable', Rule::requiredIf($request->input('status') === Keputusan::TERBATAS), 'string', 'max:300'],
            'berlaku_sampai' => ['nullable', 'date_format:Y-m-d'],
            'catatan_klinis' => ['nullable', 'string', 'max:2000'],
            'alasan' => $amandemen ? ['required', 'string', 'min:5', 'max:300'] : null,
        ]), ['pembatasan.required' => 'Fit dengan pembatasan wajib menyebut pembatasan kerjanya.'], [
            'pekerja_id' => 'pekerja', 'pemeriksaan_id' => 'pemeriksaan', 'status' => 'status kelayakan',
            'pembatasan' => 'pembatasan kerja', 'berlaku_sampai' => 'berlaku sampai', 'catatan_klinis' => 'catatan klinis', 'alasan' => 'alasan amandemen',
        ]);
    }

    /**
     * Masa berlaku: isian dokter, atau tanggal dasar + interval MCU untuk
     * keputusan layak. Tidak boleh mendahului tanggal pemeriksaannya.
     */
    private function berlaku(array $data, ?Pemeriksaan $p, ?int $c): ?string
    {
        $dasar = $p?->tanggal?->toDateString() ?? Waktu::kini()->toDateString();
        $v = $data['berlaku_sampai'] ?? null;
        if ($v === null && Keputusan::layak($data['status'])) {
            $v = CarbonImmutable::parse($dasar)->addMonthsNoOverflow(Setelan::untuk($c)->interval_mcu_bulan)->toDateString();
        }
        if ($v !== null && $v < $dasar) {
            throw ValidationException::withMessages(['berlaku_sampai' => 'Masa berlaku tidak boleh sebelum tanggal pemeriksaannya ('.$dasar.').']);
        }

        return $v;
    }

    public function tandaTangan(Request $request)
    {
        $this->wajib($request, 'tinjau');
        $data = $this->aturan($request, false);

        $w = Pekerja::query()->whereKey($data['pekerja_id'])->when($this->perusahaanAktif($request), fn ($q, $c) => $q->where('company_id', $c))->first();
        if (!$w || !$w->company_id) throw ValidationException::withMessages(['pekerja_id' => 'Pekerja tidak ditemukan di perusahaan ini.']);

        $p = null;
        if (!empty($data['pemeriksaan_id'])) {
            $p = Pemeriksaan::query()->whereKey($data['pemeriksaan_id'])->where('pekerja_id', $w->id)->first();
            if (!$p) throw ValidationException::withMessages(['pemeriksaan_id' => 'Pemeriksaan ini bukan milik pekerja tersebut.']);
            if (Keputusan::query()->where('pemeriksaan_id', $p->id)->where('aktif', true)->exists()) {
                throw ValidationException::withMessages(['pemeriksaan_id' => 'Pemeriksaan ini sudah punya keputusan bertanda tangan — gunakan Amandemen untuk mengubahnya.']);
            }
        }
        $berlaku = $this->berlaku($data, $p, $w->company_id);

        $k = DB::transaction(function () use ($w, $p, $data, $berlaku, $request) {
            Keputusan::query()->where('pekerja_id', $w->id)->where('aktif', true)->update(['aktif' => false]);

            return Keputusan::create([
                'company_id' => $w->company_id, 'user_id' => $request->user()->id, 'pekerja_id' => $w->id, 'pemeriksaan_id' => $p?->id,
                'versi' => 1, 'status' => $data['status'], 'pembatasan' => self::isiAtauKosong($data['pembatasan'] ?? null),
                'berlaku_sampai' => $berlaku, 'catatan_klinis' => self::isiAtauKosong($data['catatan_klinis'] ?? null),
                'penanda_tangan' => mb_substr((string) $request->user()->name, 0, 150), 'ditandatangani_pada' => now(), 'aktif' => true,
            ]);
        });

        [, $pesan] = Sinkron::kelayakan($k, Gate::allows('statistik.verifikasi'));
        Jejak::catat($w->company_id, 'kelayakan', 'keputusan', $k->id,
            $w->kode.' · '.Keputusan::STATUS[$k->status].($berlaku ? ' · berlaku s.d. '.$berlaku : '').' · v1', 'kelayakan');

        return back()->with('ok', 'Keputusan kelayakan '.$w->kode.' ditandatangani: '.Keputusan::STATUS[$k->status].'. '.$pesan);
    }

    public function amandemen(Request $request, int $id)
    {
        $this->wajib($request, 'tinjau');
        $lama = Keputusan::query()->whereKey($id)->firstOrFail();
        $data = $this->aturan($request, true);
        if (!$lama->aktif) throw ValidationException::withMessages(['status' => 'Hanya versi yang berlaku yang dapat diamandemen.']);

        $p = $lama->pemeriksaan_id ? Pemeriksaan::withoutGlobalScopes()->find($lama->pemeriksaan_id) : null;
        $berlaku = $this->berlaku($data, $p, $lama->company_id);

        $k = DB::transaction(function () use ($lama, $data, $berlaku, $request) {
            // Kunci baris lama: dua amandemen serentak tidak boleh sama-sama menjadi versi berikutnya.
            $kini = Keputusan::withoutGlobalScopes()->whereKey($lama->id)->lockForUpdate()->first();
            if (!$kini || !$kini->aktif) throw ValidationException::withMessages(['status' => 'Keputusan ini baru saja diamandemen orang lain — muat ulang halaman.']);
            $kini->forceFill(['aktif' => false])->save();

            return Keputusan::create([
                'company_id' => $kini->company_id, 'user_id' => $request->user()->id, 'pekerja_id' => $kini->pekerja_id,
                'pemeriksaan_id' => $kini->pemeriksaan_id, 'versi' => $kini->versi + 1, 'status' => $data['status'],
                'pembatasan' => self::isiAtauKosong($data['pembatasan'] ?? null), 'berlaku_sampai' => $berlaku,
                'catatan_klinis' => self::isiAtauKosong($data['catatan_klinis'] ?? null), 'menggantikan_id' => $kini->id,
                'alasan_amandemen' => mb_substr(trim($data['alasan']), 0, 300),
                'penanda_tangan' => mb_substr((string) $request->user()->name, 0, 150), 'ditandatangani_pada' => now(), 'aktif' => true,
            ]);
        });

        [, $pesan] = Sinkron::kelayakan($k, Gate::allows('statistik.verifikasi'));
        $w = Pekerja::withoutGlobalScopes()->find($k->pekerja_id);
        Jejak::catat($k->company_id, 'amandemen', 'keputusan', $k->id,
            ($w?->kode ?? '-').' · v'.($k->versi - 1).' → v'.$k->versi.' · '.Keputusan::STATUS[$k->status], 'kelayakan');

        return back()->with('ok', 'Amandemen v'.$k->versi.' '.($w?->kode ?? '').' ditandatangani: '.Keputusan::STATUS[$k->status].'. Versi lama tetap tersimpan. '.$pesan);
    }

    /** Kirim ulang ke OHSEC Statistik — sesudah periode dibuka, atau oleh HSE pada kunci lunak. */
    public function sinkron(Request $request, int $id)
    {
        $this->wajib($request, 'tinjau', 'kelayakan');
        if (!$this->boleh('tinjau') && !Gate::allows('statistik.verifikasi')) $this->wajib($request, 'tinjau');

        $k = Keputusan::query()->whereKey($id)->firstOrFail();
        if (!$k->aktif) throw ValidationException::withMessages(['status' => 'Hanya versi yang berlaku yang dikirim ke OHSEC Statistik.']);

        [$status, $pesan] = Sinkron::kelayakan($k, Gate::allows('statistik.verifikasi'));
        Jejak::catat($k->company_id, 'sinkron', 'keputusan', $k->id, 'Kirim ulang kelayakan v'.$k->versi.' → '.$status);

        return back()->with($status === Sinkron::TERKIRIM ? 'ok' : 'galat', $pesan);
    }

    private static function isiAtauKosong(?string $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
