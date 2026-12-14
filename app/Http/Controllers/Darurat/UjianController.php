<?php

namespace App\Http\Controllers\Darurat;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Darurat\{Anggota, Bab, Papan, Sesi, Soal, Ujian, Zona};
use App\Support\Darurat\{BankSoal, Katalog};
use App\Support\Perusahaan;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Tanggap Darurat tahap C (Update 66): bank soal, ujian ERT, dan papan
 * siaga publik.
 *
 * Kunci jawaban tidak pernah dikirim ke layar pengerjaan ujian; ia baru
 * terlihat di halaman hasil sesudah sesi dikumpulkan. Nilai dihitung di
 * server dari urutan soal yang disimpan saat sesi dimulai.
 */
class UjianController extends Controller
{
    /* ═══════════ bank soal ═══════════ */

    public function bank(Request $request)
    {
        $f = $request->validate([
            'bab' => ['nullable', 'integer'], 'cari' => ['nullable', 'string', 'max:100'],
        ]);
        $bab = Bab::query()->withCount(['soal', 'soal as aktif_count' => fn ($q) => $q->where('aktif', true), 'soal as publik_count' => fn ($q) => $q->where('publik', true)])
            ->orderBy('urutan')->orderBy('kode')->get();
        $babId = $f['bab'] ?? $bab->first()?->id;

        $soal = Soal::query()->when($babId, fn ($q) => $q->where('bab_id', $babId))
            ->when($f['cari'] ?? null, fn ($q, $c) => $q->where(fn ($w) => $w->where('pertanyaan', 'like', '%'.$c.'%')->orWhere('pertanyaan_en', 'like', '%'.$c.'%')))
            ->orderBy('nomor')->orderBy('id')->limit(300)->get();

        return Inertia::render('Darurat/BankSoal', [
            'judul'    => 'Bank Soal ERT',
            'subjudul' => 'Soal pilihan ganda per bab untuk ujian, latihan, dan kuis papan siaga',
            'f' => ['bab' => $babId, 'cari' => $f['cari'] ?? ''],
            'bab' => $bab->map(fn (Bab $b) => [
                'id' => $b->id, 'kode' => $b->kode, 'nama' => $b->nama, 'jumlah' => (int) $b->soal_count,
                'aktif' => (int) $b->aktif_count, 'publik' => (int) $b->publik_count, 'urlHapus' => route('darurat.bab.hapus', $b->id),
            ])->all(),
            'soal' => $soal->map(fn (Soal $s) => [
                'id' => $s->id, 'bab_id' => $s->bab_id, 'nomor' => $s->nomor, 'pertanyaan' => $s->pertanyaan, 'pertanyaan_en' => $s->pertanyaan_en,
                'opsi' => $s->opsi, 'jawaban' => $s->jawaban, 'penjelasan' => $s->penjelasan, 'aktif' => $s->aktif, 'publik' => $s->publik,
                'urlUbah' => route('darurat.soal.ubah', $s->id), 'urlHapus' => route('darurat.soal.hapus', $s->id),
            ])->all(),
            'total' => Soal::query()->count(),
            'kolom' => BankSoal::KOLOM,
            'tautan' => [
                'bank' => route('darurat.bank'), 'impor' => route('darurat.bank.impor'), 'soal' => route('darurat.soal.simpan'),
                'ujian' => route('darurat.ujian'), 'dasbor' => route('darurat.index'), 'contoh' => route('darurat.bank.contoh'),
            ],
        ]);
    }

    public function impor(Request $request)
    {
        $request->validate(['berkas' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,csv,txt']]);
        try {
            $berkas = $request->file('berkas');
            $baris = BankSoal::baca($berkas->getRealPath(), $berkas->getClientOriginalExtension());
        } catch (\Throwable) {
            throw ValidationException::withMessages(['berkas' => 'Berkas tidak dapat dibaca. Gunakan XLSX atau CSV dengan baris judul kolom.']);
        }
        if (!$baris) {
            throw ValidationException::withMessages(['berkas' => 'Berkas kosong.']);
        }
        $kurang = array_diff(['kode_bab', 'pertanyaan', 'a', 'b', 'c', 'd', 'jawaban'], array_keys($baris[0]));
        if ($kurang) {
            throw ValidationException::withMessages(['berkas' => 'Kolom wajib tidak ada: '.implode(', ', $kurang).'.']);
        }

        $h = BankSoal::impor($baris, $this->perusahaanId());
        ActivityLog::write('Impor bank soal ERT', $h['baru'].' baru, '.$h['diperbarui'].' diperbarui', 'darurat');

        $pesan = $h['baru'].' soal baru, '.$h['diperbarui'].' diperbarui, '.$h['bab'].' bab baru.';
        if ($h['dilewati']) {
            $pesan .= ' Dilewati karena tidak lengkap: '.implode(', ', array_slice($h['dilewati'], 0, 10)).(count($h['dilewati']) > 10 ? ', dan lainnya' : '').'.';
        }

        return back(303)->with('ok', $pesan);
    }

    /** Berkas CSV contoh berisi baris judul dan satu soal rekaan. */
    public function contoh()
    {
        $isi = implode(',', BankSoal::KOLOM)."\n"
            .'A,Contoh bab / Example chapter,1,"Apa kepanjangan APAR?","What does APAR stand for?","Alat Pemadam Api Ringan / Portable fire extinguisher","Alat Pelindung Api Rumah / Home fire shield","Alarm Pemadam Api Ruang / Room fire alarm","Alat Penyelamat Air / Water rescue tool",a,'."\n";

        return response($isi, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="contoh-bank-soal-ert.csv"']);
    }

    public function soalSimpan(Request $request)
    {
        $v = $this->validasiSoal($request);
        Soal::create($v + ['company_id' => $this->perusahaanId()]);

        return back(303)->with('ok', 'Soal tersimpan.');
    }

    public function soalUbah(Request $request, int $soal)
    {
        $s = Soal::query()->findOrFail($soal);
        if ($request->has('hanya')) {
            $v = $request->validate(['hanya' => ['required', Rule::in(['aktif', 'publik'])], 'nilai' => ['required', 'boolean']]);
            $s->update([$v['hanya'] => (bool) $v['nilai']]);

            return back(303);
        }
        $s->update($this->validasiSoal($request));

        return back(303)->with('ok', 'Soal diperbarui.');
    }

    public function soalHapus(int $soal)
    {
        Soal::query()->findOrFail($soal)->delete();

        return back(303)->with('ok', 'Soal dihapus.');
    }

    public function babHapus(int $bab)
    {
        $b = Bab::query()->findOrFail($bab);
        ActivityLog::write('Hapus bab bank soal', $b->kode.' — '.$b->nama, 'darurat');
        $b->delete();

        return redirect()->route('darurat.bank')->with('ok', 'Bab '.$b->kode.' beserta soalnya dihapus.');
    }

    private function validasiSoal(Request $request): array
    {
        $v = $request->validate([
            'bab_id' => ['required', 'integer'], 'nomor' => ['nullable', 'integer', 'min:1'],
            'pertanyaan' => ['required', 'string', 'max:3000'], 'pertanyaan_en' => ['nullable', 'string', 'max:3000'],
            'opsi' => ['required', 'array'], 'opsi.a' => ['required', 'string', 'max:1000'], 'opsi.b' => ['required', 'string', 'max:1000'],
            'opsi.c' => ['required', 'string', 'max:1000'], 'opsi.d' => ['required', 'string', 'max:1000'],
            'jawaban' => ['required', Rule::in(Soal::PILIHAN)], 'penjelasan' => ['nullable', 'string', 'max:3000'],
            'aktif' => ['nullable', 'boolean'], 'publik' => ['nullable', 'boolean'],
        ]);
        if (!Bab::query()->whereKey($v['bab_id'])->exists()) {
            throw ValidationException::withMessages(['bab_id' => 'Bab tidak ditemukan.']);
        }
        $v['opsi'] = array_intersect_key($v['opsi'], array_flip(Soal::PILIHAN));
        $v['aktif'] = (bool) ($v['aktif'] ?? true);
        $v['publik'] = (bool) ($v['publik'] ?? false);

        return $v;
    }

    /* ═══════════ paket ujian ═══════════ */

    public function ujian()
    {
        $ujian = Ujian::query()->withCount(['sesi as selesai_count' => fn ($q) => $q->whereNotNull('selesai'), 'sesi as lulus_count' => fn ($q) => $q->where('lulus', true)])
            ->withAvg(['sesi as rata' => fn ($q) => $q->whereNotNull('selesai')], 'skor')
            ->orderByDesc('id')->get();
        $bab = Bab::query()->withCount(['soal' => fn ($q) => $q->where('aktif', true)])->orderBy('urutan')->get();
        $sesi = Sesi::query()->with('ujian:id,kode,judul,ambang_lulus')->orderByDesc('mulai')->limit(30)->get();

        return Inertia::render('Darurat/Ujian', [
            'judul'    => 'Ujian ERT',
            'subjudul' => 'Paket ujian dari bank soal, pengerjaan, dan riwayat nilai',
            'ujian' => $ujian->map(fn (Ujian $u) => [
                'id' => $u->id, 'kode' => $u->kode, 'judul' => $u->judul, 'jumlah_soal' => $u->jumlah_soal, 'durasi_menit' => $u->durasi_menit,
                'ambang_lulus' => $u->ambang_lulus, 'buka' => $u->buka, 'bab' => array_values($u->bab ?? []),
                'labelBab' => $u->bab ? $bab->whereIn('id', $u->bab)->pluck('kode')->join(', ') : 'Semua bab',
                'kompetensi' => $u->kompetensi ? (Katalog::KOMPETENSI[$u->kompetensi] ?? $u->kompetensi) : null,
                'kompetensiKode' => $u->kompetensi, 'masa_berlaku_bulan' => $u->masa_berlaku_bulan,
                'selesai' => (int) $u->selesai_count, 'lulus' => (int) $u->lulus_count,
                'rata' => $u->rata !== null ? round((float) $u->rata, 1) : null,
                'urlMulai' => route('darurat.ujian.mulai', $u->id), 'urlUbah' => route('darurat.ujian.ubah', $u->id), 'urlHapus' => route('darurat.ujian.hapus', $u->id),
            ])->all(),
            'sesi' => $sesi->map(fn (Sesi $s) => [
                'id' => $s->id, 'nama' => $s->nama, 'ujian' => $s->ujian?->kode, 'mulai' => $s->mulai->translatedFormat('d M Y H:i'),
                'selesai' => (bool) $s->selesai, 'skor' => $s->skor, 'lulus' => $s->lulus, 'url' => route('darurat.sesi', $s->id),
            ])->all(),
            'opsi' => [
                'bab' => $bab->map(fn (Bab $b) => ['nilai' => (string) $b->id, 'label' => $b->kode.' · '.$b->nama.' ('.$b->soal_count.')'])->all(),
                'kompetensi' => Katalog::opsi(Katalog::KOMPETENSI),
                'anggota' => Anggota::query()->orderBy('nama')->get(['id', 'nama'])->map(fn ($a) => ['nilai' => (string) $a->id, 'label' => $a->nama])->all(),
            ],
            'totalSoal' => Soal::query()->where('aktif', true)->count(),
            'tautan' => ['simpan' => route('darurat.ujian.simpan'), 'bank' => route('darurat.bank'), 'dasbor' => route('darurat.index')],
        ]);
    }

    public function ujianSimpan(Request $request)
    {
        $v = $this->validasiUjian($request);
        $cid = $this->perusahaanId();
        $u = Ujian::create($v + ['company_id' => $cid, 'kode' => $this->kodeUjian($cid), 'user_id' => auth()->id()]);
        ActivityLog::write('Buat paket ujian ERT', $u->kode.' — '.$u->judul, 'darurat');

        return back(303)->with('ok', 'Paket '.$u->kode.' tersimpan.');
    }

    public function ujianUbah(Request $request, int $ujian)
    {
        $u = Ujian::query()->findOrFail($ujian);
        if ($request->has('buka') && count($request->all()) === 1) {
            $u->update(['buka' => $request->boolean('buka')]);

            return back(303);
        }
        $u->update($this->validasiUjian($request));

        return back(303)->with('ok', 'Paket '.$u->kode.' diperbarui.');
    }

    public function ujianHapus(int $ujian)
    {
        $u = Ujian::query()->findOrFail($ujian);
        if ($u->sesi()->exists()) {
            abort(409, 'Paket yang sudah pernah dikerjakan tidak dapat dihapus; tutup saja paketnya.');
        }
        $u->delete();

        return back(303)->with('ok', 'Paket dihapus.');
    }

    private function validasiUjian(Request $request): array
    {
        $v = $request->validate([
            'judul' => ['required', 'string', 'max:200'],
            'bab' => ['nullable', 'array'], 'bab.*' => ['integer'],
            'jumlah_soal' => ['required', 'integer', 'min:1', 'max:200'],
            'durasi_menit' => ['nullable', 'integer', 'min:1', 'max:600'],
            'ambang_lulus' => ['required', 'integer', 'min:1', 'max:100'],
            'kompetensi' => ['nullable', Rule::in(array_keys(Katalog::KOMPETENSI))],
            'masa_berlaku_bulan' => ['nullable', 'integer', 'min:1', 'max:240'],
            'buka' => ['nullable', 'boolean'],
        ]);
        $bab = array_values(array_unique(array_map('intval', $v['bab'] ?? [])));
        if ($bab && Bab::query()->whereIn('id', $bab)->count() !== count($bab)) {
            throw ValidationException::withMessages(['bab' => 'Ada bab yang tidak ditemukan.']);
        }
        $v['bab'] = $bab ?: null;
        $tersedia = Soal::query()->where('aktif', true)->when($v['bab'], fn ($q, $b) => $q->whereIn('bab_id', $b))->count();
        if ($tersedia < $v['jumlah_soal']) {
            throw ValidationException::withMessages(['jumlah_soal' => 'Soal aktif di bab terpilih hanya '.$tersedia.'.']);
        }
        $v['buka'] = (bool) ($v['buka'] ?? true);

        return $v;
    }

    /* ═══════════ pengerjaan ═══════════ */

    public function mulai(Request $request, int $ujian)
    {
        $u = Ujian::query()->findOrFail($ujian);
        abort_unless($u->buka, 409, 'Paket ujian ini ditutup.');
        $v = $request->validate(['anggota_id' => ['nullable', 'integer'], 'nama' => ['nullable', 'string', 'max:150']]);

        $anggota = !empty($v['anggota_id']) ? Anggota::query()->find($v['anggota_id']) : null;
        if (!empty($v['anggota_id']) && !$anggota) {
            throw ValidationException::withMessages(['anggota_id' => 'Anggota tidak ditemukan.']);
        }
        $nama = $anggota?->nama ?? trim((string) ($v['nama'] ?? '')) ?: auth()->user()?->name;
        if (!$nama) {
            throw ValidationException::withMessages(['nama' => 'Isi nama peserta.']);
        }
        $soal = BankSoal::pilih($u);
        if (count($soal) < $u->jumlah_soal) {
            throw ValidationException::withMessages(['nama' => 'Soal aktif tidak cukup untuk paket ini.']);
        }

        $s = Sesi::create([
            'company_id' => $u->company_id, 'ujian_id' => $u->id, 'anggota_id' => $anggota?->id, 'user_id' => auth()->id(),
            'nama' => $nama, 'soal' => $soal, 'mulai' => now(),
        ]);

        return redirect()->route('darurat.sesi', $s->id);
    }

    public function sesi(int $sesi)
    {
        $s = Sesi::query()->with('ujian')->findOrFail($sesi);
        if (BankSoal::lewatWaktu($s)) {
            BankSoal::nilai($s, $s->jawaban ?? [], $s->berakhirPada());
        }
        $soal = Soal::withoutGlobalScopes()->with('bab:id,kode')->whereIn('id', $s->soal)->get()->keyBy('id');
        $selesai = $s->selesai !== null;

        return Inertia::render('Darurat/UjianSesi', [
            'judul'    => $s->ujian->kode.' · '.$s->nama,
            'subjudul' => $s->ujian->judul,
            'sesi' => [
                'id' => $s->id, 'nama' => $s->nama, 'selesai' => $selesai, 'benar' => $s->benar, 'skor' => $s->skor, 'lulus' => $s->lulus,
                'ambang' => $s->ujian->ambang_lulus, 'jumlah' => count($s->soal),
                'sisaDetik' => !$selesai && $s->berakhirPada() ? max(0, (int) now()->diffInSeconds($s->berakhirPada(), false)) : null,
                'kompetensi' => (bool) $s->kompetensi_id,
            ],
            'soal' => collect($s->soal)->map(function ($id, $i) use ($soal, $s, $selesai) {
                $q = $soal[$id] ?? null;
                if (!$q) return null;

                return [
                    'id' => $q->id, 'no' => $i + 1, 'bab' => $q->bab?->kode, 'pertanyaan' => $q->pertanyaan, 'pertanyaan_en' => $q->pertanyaan_en,
                    'opsi' => $q->opsi,
                    'pilihan' => $s->jawaban[(string) $q->id] ?? null,
                    'kunci' => $selesai ? $q->jawaban : null,
                    'penjelasan' => $selesai ? $q->penjelasan : null,
                ];
            })->filter()->values()->all(),
            'tautan' => ['kumpul' => route('darurat.sesi.kumpul', $s->id), 'ujian' => route('darurat.ujian')],
        ]);
    }

    public function kumpul(Request $request, int $sesi)
    {
        $s = Sesi::query()->with('ujian')->findOrFail($sesi);
        if ($s->selesai !== null) {
            throw ValidationException::withMessages(['jawaban' => 'Sesi ini sudah dikumpulkan.']);
        }
        $v = $request->validate(['jawaban' => ['nullable', 'array']]);
        $akhir = $s->berakhirPada();
        BankSoal::nilai($s, $v['jawaban'] ?? [], $akhir && now()->gt($akhir) ? $akhir : null);

        return redirect()->route('darurat.sesi', $s->id)->with('ok', 'Nilai '.$s->skor.' · '.($s->lulus ? 'lulus' : 'belum lulus').'.');
    }

    /* ═══════════ papan siaga ═══════════ */

    public function papan()
    {
        return Inertia::render('Darurat/Papan', [
            'judul'    => 'Papan Siaga',
            'subjudul' => 'Halaman publik lewat QR untuk pos, kantor, dan layar ruang kendali',
            'papan' => Papan::query()->with('zona:id,kode,nama')->orderBy('nama')->get()->map(fn (Papan $p) => [
                'id' => $p->id, 'nama' => $p->nama, 'zona_id' => $p->zona_id, 'zona' => $p->zona ? $p->zona->kode.' · '.$p->zona->nama : null,
                'tampil_siaga' => $p->tampil_siaga, 'tampil_kuis' => $p->tampil_kuis, 'aktif' => $p->aktif,
                'url' => route('darurat.siaga', $p->token), 'urlPajangan' => route('darurat.siaga', [$p->token, 'mode' => 'pajangan']),
                'urlUbah' => route('darurat.papan.ubah', $p->id), 'urlHapus' => route('darurat.papan.hapus', $p->id),
            ])->all(),
            'opsi' => ['zona' => Zona::query()->orderBy('km_awal')->get(['id', 'kode', 'nama'])->map(fn ($z) => ['nilai' => (string) $z->id, 'label' => $z->kode.' · '.$z->nama])->all()],
            'soalPublik' => Soal::query()->where('aktif', true)->where('publik', true)->count(),
            'tautan' => ['simpan' => route('darurat.papan.simpan'), 'bank' => route('darurat.bank'), 'dasbor' => route('darurat.index')],
        ]);
    }

    public function papanSimpan(Request $request)
    {
        $p = Papan::create($this->validasiPapan($request) + ['company_id' => $this->perusahaanId(), 'token' => Str::lower(Str::random(32))]);
        ActivityLog::write('Buat papan siaga', $p->nama, 'darurat');

        return back(303)->with('ok', 'Papan '.$p->nama.' dibuat.');
    }

    public function papanUbah(Request $request, int $papan)
    {
        $p = Papan::query()->findOrFail($papan);
        $p->update($this->validasiPapan($request));

        return back(303)->with('ok', 'Papan diperbarui.');
    }

    public function papanHapus(int $papan)
    {
        $p = Papan::query()->findOrFail($papan);
        $p->delete();

        return back(303)->with('ok', 'Papan dihapus; QR-nya tidak berlaku lagi.');
    }

    private function validasiPapan(Request $request): array
    {
        $v = $request->validate([
            'nama' => ['required', 'string', 'max:150'], 'zona_id' => ['nullable', 'integer'],
            'tampil_siaga' => ['nullable', 'boolean'], 'tampil_kuis' => ['nullable', 'boolean'], 'aktif' => ['nullable', 'boolean'],
        ]);
        if (!empty($v['zona_id']) && !Zona::query()->whereKey($v['zona_id'])->exists()) {
            throw ValidationException::withMessages(['zona_id' => 'Zona tidak ditemukan.']);
        }

        return [
            'nama' => $v['nama'], 'zona_id' => $v['zona_id'] ?? null,
            'tampil_siaga' => (bool) ($v['tampil_siaga'] ?? true), 'tampil_kuis' => (bool) ($v['tampil_kuis'] ?? true), 'aktif' => (bool) ($v['aktif'] ?? true),
        ];
    }

    /* ═══════════ bantuan ═══════════ */

    private function kodeUjian(?int $cid): string
    {
        $awalan = 'UJI/'.now()->year.'/';
        $tertinggi = 0;
        foreach (Ujian::withoutGlobalScopes()->where('company_id', $cid)->where('kode', 'like', $awalan.'%')->pluck('kode') as $k) {
            if (preg_match('/(\d+)$/', $k, $m)) $tertinggi = max($tertinggi, (int) $m[1]);
        }

        return $awalan.sprintf('%03d', $tertinggi + 1);
    }

    private function perusahaanId(): ?int
    {
        $u = auth()->user();

        return $u?->isAdmin() ? (Perusahaan::terpilih($u) ?? $u->company_id) : $u?->company_id;
    }
}
