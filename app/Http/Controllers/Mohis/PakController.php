<?php

namespace App\Http\Controllers\Mohis;

use App\Models\Mohis\{Jejak, Pajanan, Pak, Pekerja};
use App\Support\Mohis\{Katalog, Sinkron};
use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Diagnosis Penyakit Akibat Kerja — tujuh langkah (Perpres 7/2019,
 * Permenkes 56/2016 jo. 11/2022).
 *
 * Langkah 1–6 diisi tenaga kesehatan (hak klinis + periksa); langkah 7,
 * keputusan PAK / bukan PAK, hanya oleh dokter (hak tinjau) dan hanya
 * setelah langkah 1–6 lengkap. Rujukan ke spesialis okupasi boleh kapan
 * saja sesudah diagnosis klinis tercatat. Diagnosis dan catatan langkah
 * terenkripsi; jejak audit tidak pernah memuat diagnosisnya.
 *
 * Kasus yang sudah ditetapkan hanya dapat dibuka kembali oleh dokter
 * dengan alasan tertulis — tidak disunting diam-diam.
 */
class PakController extends BasisMohis
{
    public const STATUS = ['draf' => 'Draf', 'dirujuk' => 'Dirujuk', 'ditetapkan' => 'Ditetapkan'];

    /** Penilaian langkah 4 — apakah besarnya pajanan cukup menimbulkan penyakit. */
    public const CUKUP = ['cukup' => 'Cukup', 'tidak' => 'Tidak cukup', 'belum' => 'Belum dapat dinilai'];

    private const ICD10 = '/^[A-Z][0-9]{2}(\.[0-9A-Z]{1,4})?$/';

    public function index(Request $request)
    {
        $this->wajib($request, 'klinis');
        $c = $this->perusahaanAktif($request);
        $status = in_array($request->query('status'), array_keys(self::STATUS), true) ? $request->query('status') : null;
        $cari = $this->teksKueri($request, 'cari', 60);

        $semua = Pak::query()->when($c, fn ($q) => $q->where('company_id', $c))
            ->with('pekerja:id,kode,nama,departemen,jabatan')
            ->orderByDesc('tanggal')->orderByDesc('id')->limit(2000)
            ->get(['id', 'company_id', 'pekerja_id', 'nomor', 'tanggal', 'icd10', 'kelompok', 'langkah_selesai', 'keputusan', 'status', 'penetap', 'ditetapkan_pada', 'sinkron', 'sinkron_pesan']);

        $hitung = ['semua' => $semua->count()] + array_map(fn ($s) => $semua->where('status', $s)->count(), array_combine(array_keys(self::STATUS), array_keys(self::STATUS)));
        $tahun = Waktu::kini()->year;
        $tahunIni = $semua->filter(fn ($p) => $p->tanggal?->year === $tahun);

        $baris = $semua
            ->when($status, fn ($k) => $k->where('status', $status))
            ->when($cari, function ($k) use ($cari) {
                $q = mb_strtolower($cari);

                return $k->filter(fn ($p) => str_contains(mb_strtolower($p->nomor.' '.$p->pekerja?->kode.' '.$p->pekerja?->nama), $q));
            })
            ->take(500)->values()
            ->map(fn (Pak $p) => [
                'id' => $p->id, 'nomor' => $p->nomor, 'tanggal' => $p->tanggal?->toDateString(), 'icd10' => $p->icd10, 'kelompok' => $p->kelompok,
                'langkah' => $p->langkah_selesai, 'keputusan' => $p->keputusan, 'keputusan_label' => Pak::KEPUTUSAN[$p->keputusan] ?? null,
                'status' => $p->status, 'penetap' => $p->penetap, 'ditetapkan_pada' => $p->ditetapkan_pada?->toIso8601String(),
                'sinkron' => $p->sinkron, 'sinkron_pesan' => $p->sinkron_pesan,
                'pekerja' => ['id' => $p->pekerja?->id, 'kode' => $p->pekerja?->kode, 'nama' => $p->pekerja?->nama,
                    'departemen' => $p->pekerja?->departemen, 'jabatan' => $p->pekerja?->jabatan],
            ]);

        return Inertia::render('Mohis/Pak', $this->bersama($request, $c) + [
            'baris' => $baris,
            'hitung' => $hitung,
            'tahunIni' => [
                'tahun' => $tahun,
                'pak' => $tahunIni->where('status', 'ditetapkan')->where('keputusan', Pak::PAK)->count(),
                'bukan' => $tahunIni->where('status', 'ditetapkan')->where('keputusan', Pak::BUKAN)->count(),
                'dirujuk' => $tahunIni->where('status', 'dirujuk')->count(),
                'draf' => $tahunIni->where('status', 'draf')->count(),
                'kelompok' => collect(Pak::KELOMPOK)->map(fn ($k) => ['kelompok' => $k,
                    'n' => $tahunIni->where('status', 'ditetapkan')->where('keputusan', Pak::PAK)->where('kelompok', $k)->count()])->values()->all(),
            ],
            'saring' => ['status' => $status, 'cari' => $cari],
            'pekerjaOpsi' => $this->boleh('periksa') ? $this->pekerjaOpsi($c) : [],
            'kelompokOpsi' => Pak::KELOMPOK,
            'labelStatus' => self::STATUS,
            'labelKeputusan' => Pak::KEPUTUSAN,
        ]);
    }

    private function pekerjaOpsi(?int $c): array
    {
        return Pekerja::query()->when($c, fn ($q) => $q->where('company_id', $c))->where('status', 'Aktif')
            ->orderBy('nama')->limit(5000)->get(['id', 'kode', 'nama', 'departemen'])
            ->map(fn ($w) => ['id' => $w->id, 'kode' => $w->kode, 'nama' => $w->nama, 'departemen' => $w->departemen])->all();
    }

    /** Kasus milik perusahaan aktif, atau 404. */
    private function kasus(Request $request, int $id): Pak
    {
        $c = $this->perusahaanAktif($request);

        return Pak::query()->whereKey($id)->when($c, fn ($q) => $q->where('company_id', $c))->firstOrFail();
    }

    public function lihat(Request $request, int $id)
    {
        $this->wajib($request, 'klinis');
        $p = $this->kasus($request, $id);
        $w = Pekerja::withoutGlobalScopes()->find($p->pekerja_id);
        Jejak::catat($p->company_id, 'lihat_rekam', 'pak', $p->id, $p->nomor.' · '.($w?->kode ?? '-'), 'pak');

        // Hasil ukur kandidat langkah 2: SEG atau departemen pekerja, 36 bulan terakhir.
        $batas = Waktu::kini()->subMonthsNoOverflow(36)->toDateString();
        $seg = $w?->seg ? mb_strtolower(trim($w->seg)) : null;
        $kandidat = Pajanan::withoutGlobalScopes()->where('company_id', $p->company_id)->where('tanggal', '>=', $batas)
            ->where(function ($q) use ($w, $seg) {
                $q->whereRaw('1 = 0');
                if ($seg) $q->orWhereRaw('LOWER(TRIM(seg)) = ?', [$seg]);
                if ($w?->departemen) $q->orWhere('departemen', $w->departemen);
            })
            ->orderByDesc('tanggal')->orderByDesc('id')->limit(60)->get()
            ->map(fn (Pajanan $u) => self::ukur($u))->all();

        $l = $p->langkah ?? [];

        return Inertia::render('Mohis/PakRinci', $this->bersama($request, $p->company_id) + [
            'kasus' => [
                'id' => $p->id, 'nomor' => $p->nomor, 'tanggal' => $p->tanggal?->toDateString(), 'diagnosis' => $p->diagnosis,
                'icd10' => $p->icd10, 'kelompok' => $p->kelompok, 'pajanan' => [
                    'ukur' => array_values($p->pajanan['ukur'] ?? []), 'uraian' => (string) ($p->pajanan['uraian'] ?? ''),
                ],
                'langkah' => ['3' => (string) ($l[3] ?? ''), '4' => (string) ($l[4] ?? ''), '5' => (string) ($l[5] ?? ''),
                    '6' => (string) ($l[6] ?? ''), '7' => (string) ($l[7] ?? '')],
                'pajanan_cukup' => $p->pajanan_cukup, 'langkah_selesai' => $p->langkah_selesai, 'lengkap' => $this->langkahIsi($p) >= 6,
                'keputusan' => $p->keputusan, 'status' => $p->status, 'penetap' => $p->penetap,
                'ditetapkan_pada' => $p->ditetapkan_pada?->toIso8601String(), 'sinkron' => $p->sinkron, 'sinkron_pesan' => $p->sinkron_pesan,
                'bisa_ubah' => in_array($p->status, ['draf', 'dirujuk'], true),
            ],
            'pekerja' => $w ? ['id' => $w->id, 'kode' => $w->kode, 'nama' => $w->nama, 'departemen' => $w->departemen, 'jabatan' => $w->jabatan,
                'seg' => $w->seg, 'site' => $w->site, 'mulai_kerja' => $w->mulai_kerja?->toDateString()] : null,
            'kandidat' => $kandidat,
            'kelompokOpsi' => Pak::KELOMPOK,
            'langkahLabel' => Pak::LANGKAH,
            'labelKeputusan' => Pak::KEPUTUSAN,
            'labelStatus' => self::STATUS,
            'cukupOpsi' => self::CUKUP,
            'bolehKirim' => $this->boleh('tinjau'),
        ]);
    }

    /** Potret satu hasil ukur — kasus menyimpan salinannya, bukan rujukan yang bisa berubah. */
    private static function ukur(Pajanan $u): array
    {
        return ['id' => $u->id, 'tanggal' => $u->tanggal?->toDateString(), 'seg' => $u->seg, 'departemen' => $u->departemen, 'lokasi' => $u->lokasi,
            'agen' => $u->agen, 'nilai' => $u->nilai !== null ? (float) $u->nilai : null, 'satuan' => $u->satuan,
            'nab' => $u->nab !== null ? (float) $u->nab : null, 'rasio' => $u->rasio !== null ? (float) $u->rasio : null];
    }

    /** Langkah 1–6 yang sudah terisi (tanpa langkah 7). */
    private function langkahIsi(Pak $p): int
    {
        return min(6, $p->hitungLangkah() - ($p->status === 'ditetapkan' && $p->keputusan ? 1 : 0));
    }

    private function tanggalKasus(Request $request): string
    {
        $hari = Waktu::kini()->toDateString();
        $v = $request->validate(['tanggal' => ['required', 'date_format:Y-m-d', 'after_or_equal:1990-01-01', 'before_or_equal:'.$hari]],
            ['tanggal.before_or_equal' => 'Tanggal kasus tidak boleh di masa depan.'], ['tanggal' => 'tanggal kasus']);

        return $v['tanggal'];
    }

    public function buat(Request $request)
    {
        $this->wajib($request, 'klinis');
        $this->wajib($request, 'periksa');
        $tanggal = $this->tanggalKasus($request);
        $data = $request->validate([
            'pekerja_id' => ['required', 'integer'],
            'diagnosis' => ['required', 'string', 'min:3', 'max:2000'],
            'icd10' => ['nullable', 'string', 'max:10'],
            'kelompok' => ['nullable', Rule::in(Pak::KELOMPOK)],
        ], [], ['pekerja_id' => 'pekerja', 'diagnosis' => 'diagnosis klinis', 'icd10' => 'kode ICD-10', 'kelompok' => 'kelompok PAK']);

        $w = $this->pekerja($request, (int) $data['pekerja_id']);
        if (!$w->company_id) throw ValidationException::withMessages(['pekerja_id' => 'Pekerja ini belum ditempatkan di perusahaan mana pun.']);
        $icd = self::icd($data['icd10'] ?? null);

        $p = DB::transaction(function () use ($w, $tanggal, $data, $icd, $request) {
            $tahun = substr($tanggal, 0, 4);
            // Kunci nomor tahun ini supaya dua kasus serentak tidak mendapat nomor yang sama.
            $nomor = Pak::withoutGlobalScopes()->where('company_id', $w->company_id)->where('nomor', 'like', "PAK-{$tahun}-%")
                ->lockForUpdate()->pluck('nomor')
                ->map(fn ($n) => (int) substr((string) $n, 9))->max() ?? 0;

            $p = new Pak([
                'company_id' => $w->company_id, 'user_id' => $request->user()->id, 'pekerja_id' => $w->id,
                'nomor' => sprintf('PAK-%s-%03d', $tahun, $nomor + 1), 'tanggal' => $tanggal,
                'diagnosis' => trim($data['diagnosis']), 'icd10' => $icd, 'kelompok' => $data['kelompok'] ?? null, 'status' => 'draf',
            ]);
            $p->langkah_selesai = $p->hitungLangkah();
            $p->save();

            return $p;
        });

        Jejak::catat($p->company_id, 'pak', 'pak', $p->id, $p->nomor.' · '.$w->kode.' · kasus dibuka', 'pak');

        return redirect()->route('mohis.pak.lihat', ['id' => $p->id] + $request->only('perusahaan'))
            ->with('ok', 'Kasus '.$p->nomor.' dibuka. Lengkapi langkah 2–6 sebelum keputusan.');
    }

    public function ubah(Request $request, int $id)
    {
        $this->wajib($request, 'klinis');
        $this->wajib($request, 'periksa');
        $p = $this->kasus($request, $id);
        if (!in_array($p->status, ['draf', 'dirujuk'], true)) {
            return back()->with('galat', 'Kasus '.$p->nomor.' sudah ditetapkan. Minta dokter membukanya kembali bila perlu diubah.');
        }

        $tanggal = $this->tanggalKasus($request);
        $data = $request->validate([
            'diagnosis' => ['required', 'string', 'min:3', 'max:2000'],
            'icd10' => ['nullable', 'string', 'max:10'],
            'kelompok' => ['nullable', Rule::in(Pak::KELOMPOK)],
            'pajanan_ukur' => ['nullable', 'array', 'max:20'],
            'pajanan_ukur.*' => ['integer', 'distinct'],
            'pajanan_uraian' => ['nullable', 'string', 'max:1000'],
            'langkah' => ['nullable', 'array'],
            'langkah.3' => ['nullable', 'string', 'max:2000'],
            'langkah.4' => ['nullable', 'string', 'max:2000'],
            'langkah.5' => ['nullable', 'string', 'max:2000'],
            'langkah.6' => ['nullable', 'string', 'max:2000'],
            'pajanan_cukup' => ['nullable', Rule::in(array_keys(self::CUKUP))],
        ], [], [
            'diagnosis' => 'diagnosis klinis', 'icd10' => 'kode ICD-10', 'kelompok' => 'kelompok PAK', 'pajanan_ukur' => 'hasil ukur pajanan',
            'pajanan_uraian' => 'uraian pajanan', 'langkah.3' => 'langkah 3', 'langkah.4' => 'langkah 4', 'langkah.5' => 'langkah 5',
            'langkah.6' => 'langkah 6', 'pajanan_cukup' => 'penilaian besarnya pajanan',
        ]);

        // Hasil ukur yang dipilih: milik perusahaan kasus. Yang sudah tersimpan dipertahankan
        // walau baris aslinya kemudian dihapus dari register pajanan.
        $pilih = array_map('intval', $data['pajanan_ukur'] ?? []);
        $lama = collect($p->pajanan['ukur'] ?? [])->keyBy('id');
        $baru = Pajanan::withoutGlobalScopes()->where('company_id', $p->company_id)->whereIn('id', $pilih)->get()->keyBy('id');
        $ukur = [];
        foreach ($pilih as $i) {
            if ($baru->has($i)) $ukur[] = self::ukur($baru[$i]);
            elseif ($lama->has($i)) $ukur[] = $lama[$i];
            else throw ValidationException::withMessages(['pajanan_ukur' => 'Hasil ukur #'.$i.' tidak ditemukan di perusahaan ini.']);
        }
        $uraian = trim((string) ($data['pajanan_uraian'] ?? ''));

        $langkah = $p->langkah ?? [];
        foreach ([3, 4, 5, 6] as $n) {
            $t = trim((string) ($data['langkah'][$n] ?? ''));
            if ($t === '') unset($langkah[$n]);
            else $langkah[$n] = $t;
        }
        ksort($langkah);

        $p->fill([
            'tanggal' => $tanggal, 'diagnosis' => trim($data['diagnosis']), 'icd10' => self::icd($data['icd10'] ?? null),
            'kelompok' => $data['kelompok'] ?? null,
            'pajanan' => $ukur === [] && $uraian === '' ? null : ['ukur' => $ukur, 'uraian' => $uraian],
            'langkah' => $langkah === [] ? null : $langkah,
            'pajanan_cukup' => $data['pajanan_cukup'] ?? null,
        ]);
        $p->langkah_selesai = $p->hitungLangkah();
        $p->save();

        Jejak::catat($p->company_id, 'pak', 'pak', $p->id, $p->nomor.' · langkah '.$this->langkahIsi($p).'/6 terisi', 'pak');

        return back()->with('ok', 'Kasus '.$p->nomor.' tersimpan — langkah '.$this->langkahIsi($p).' dari 6 terisi.');
    }

    /**
     * Langkah 7. PAK dan bukan PAK butuh langkah 1–6 lengkap; rujukan
     * cukup diagnosis klinis. Dasar keputusan wajib ditulis.
     */
    public function tetapkan(Request $request, int $id)
    {
        $this->wajib($request, 'tinjau');
        $p = $this->kasus($request, $id);
        $data = $request->validate([
            'keputusan' => ['required', Rule::in(array_keys(Pak::KEPUTUSAN))],
            'dasar' => ['required', 'string', 'min:5', 'max:2000'],
        ], [], ['keputusan' => 'keputusan', 'dasar' => 'dasar keputusan']);

        if (!in_array($p->status, ['draf', 'dirujuk'], true)) {
            return back()->with('galat', 'Kasus '.$p->nomor.' sudah ditetapkan.');
        }
        $final = $data['keputusan'] !== Pak::RUJUK;
        if ($final && $this->langkahIsi($p) < 6) {
            throw ValidationException::withMessages(['keputusan' => 'Langkah 1–6 belum lengkap ('.$this->langkahIsi($p).'/6). Lengkapi dulu, atau rujuk ke spesialis okupasi.']);
        }
        if ($data['keputusan'] === Pak::PAK && $p->pajanan_cukup === 'tidak') {
            throw ValidationException::withMessages(['keputusan' => 'Langkah 4 menyatakan besarnya pajanan tidak cukup. Tinjau kembali langkah 4, atau pilih Bukan PAK / rujuk.']);
        }

        $langkah = $p->langkah ?? [];
        $langkah[7] = trim($data['dasar']);
        $p->fill([
            'langkah' => $langkah, 'keputusan' => $data['keputusan'], 'status' => $final ? 'ditetapkan' : 'dirujuk',
            'ditetapkan_oleh' => $request->user()->id, 'penetap' => mb_substr((string) $request->user()->name, 0, 150), 'ditetapkan_pada' => now(),
        ]);
        $p->langkah_selesai = $p->hitungLangkah();
        $p->save();

        [, $pesan] = Sinkron::pak($p, Gate::allows('statistik.verifikasi'));
        $w = Pekerja::withoutGlobalScopes()->find($p->pekerja_id);
        Jejak::catat($p->company_id, 'tetapkan_pak', 'pak', $p->id, $p->nomor.' · '.($w?->kode ?? '-').' · '.Pak::KEPUTUSAN[$p->keputusan], 'pak');

        return back()->with('ok', $p->nomor.': '.Pak::KEPUTUSAN[$p->keputusan].'. '.$pesan);
    }

    /** Buka kembali kasus yang sudah ditetapkan — alasan tertulis, register Statistik turun ke dugaan. */
    public function bukaKembali(Request $request, int $id)
    {
        $this->wajib($request, 'tinjau');
        $p = $this->kasus($request, $id);
        $data = $request->validate(['alasan' => ['required', 'string', 'min:5', 'max:300']], [], ['alasan' => 'alasan']);
        if ($p->status !== 'ditetapkan') return back()->with('galat', 'Hanya kasus yang sudah ditetapkan yang dapat dibuka kembali.');

        $sebelum = Pak::KEPUTUSAN[$p->keputusan] ?? '-';
        $p->fill(['status' => 'draf', 'keputusan' => null]);
        $p->langkah_selesai = $p->hitungLangkah();
        $p->save();

        $pesan = $p->sinkron ? ' '.Sinkron::pak($p, Gate::allows('statistik.verifikasi'))[1] : '';
        Jejak::catat($p->company_id, 'pak', 'pak', $p->id, $p->nomor.' · dibuka kembali (sebelumnya '.$sebelum.') · '.mb_substr(trim($data['alasan']), 0, 200), 'pak');

        return back()->with('ok', 'Kasus '.$p->nomor.' dibuka kembali sebagai draf.'.$pesan);
    }

    public function sinkron(Request $request, int $id)
    {
        $this->wajib($request, 'tinjau');
        $p = $this->kasus($request, $id);
        if ($p->status === 'draf' && !$p->sinkron) {
            return back()->with('galat', 'Kasus draf belum dikirim ke OHSEC Statistik — tetapkan atau rujuk lebih dulu.');
        }

        [$status, $pesan] = Sinkron::pak($p, Gate::allows('statistik.verifikasi'));
        Jejak::catat($p->company_id, 'sinkron', 'pak', $p->id, 'Kirim ulang '.$p->nomor.' → '.$status);

        return back()->with($status === Sinkron::TERKIRIM ? 'ok' : 'galat', $pesan);
    }

    private static function icd(?string $v): ?string
    {
        $v = mb_strtoupper(trim((string) $v));
        if ($v === '') return null;
        if (!preg_match(self::ICD10, $v)) {
            throw ValidationException::withMessages(['icd10' => 'Kode ICD-10 tidak dikenali — contoh bentuk yang benar: H83.3 atau J62.8.']);
        }

        return $v;
    }
}
