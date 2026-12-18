<?php

namespace App\Http\Controllers;

use App\Models\{ActivityLog, SmkpAudit, SmkpBukti, User};
use App\Rules\LampiranBukti;
use App\Support\{BerkasUnggah, Smkp, SmkpBuktiBersama, SmkpMetode, SmkpTtd, Waktu};
use Illuminate\Http\{Request, UploadedFile};
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

/**
 * Bukti kelengkapan audit per butir kriteria.
 *
 * Alur: auditor/administrator menetapkan dokumen & sampel yang diminta per
 * sub-elemen di Rencana Audit → auditi mengunggah berkasnya pada butir yang
 * bersangkutan → auditor/administrator memverifikasi tiap berkas (diterima
 * atau perlu perbaikan) lalu menetapkan nilai butirnya di halaman Penilaian.
 *
 * Audit pemegang IUP (port DBEST #39–#45): bukti diunggah per dokumen/rekaman
 * yang diminta Rencana Audit (slot, SmkpMetode::dokumenDiminta), berupa berkas
 * atau tautan Google Drive. Satu unggahan memenuhi dokumen bernama sama di
 * butir lain dan dokumen yang dipilih "Pakai juga untuk" (SmkpBuktiBersama).
 * Auditi mengisi satu kiriman per dokumen; berkas yang sama persis (sidik
 * isi) tidak disimpan dua kali. Audit perusahaan jasa (IUJP) tetap unggah
 * bebas per butir.
 *
 * Batas perusahaan datang dari pengikatan rute: SmkpAudit bercakupan
 * jangkauan pengguna, jadi audit di luar jangkauan menjadi 404; berkas
 * selalu dicocokkan dengan auditnya.
 */
class BuktiAuditController extends SmkpController
{
    public const MAKS_BERKAS = 5;
    public const MAKS_KB     = 10240;
    public const EKSTENSI    = LampiranBukti::EKSTENSI;

    /* Kuota penyimpanan: per butir cukup untuk puluhan dokumen & foto; per
       audit dan per pengguna per hari membatasi unggahan berlebihan. */
    public const KUOTA_BUTIR  = 100 * 1024 * 1024;
    public const KUOTA_AUDIT  = 2048 * 1024 * 1024;
    public const KUOTA_HARIAN = 250 * 1024 * 1024;

    /** Antrean verifikasi menampilkan berkas terlama lebih dulu, sebanyak ini. */
    public const BATAS_ANTREAN = 30;

    /** Panjang satu pilihan "Pakai juga untuk" ("kode|kunci dokumen"). */
    public const MAKS_PAKAI = SmkpMetode::MAKS_KUNCI_DOKUMEN + 40;

    /* ---------- Ringkasan: dokumen diminta Rencana Audit & status bukti ---------- */
    public function halaman(Request $request, SmkpAudit $smkp)
    {
        $smkp->load('company');
        $u = $request->user();
        $diminta = self::diminta($smkp);

        $hitung = SmkpBukti::where('audit_id', $smkp->id)
            ->selectRaw('kode, status, COUNT(*) AS n')->groupBy('kode', 'status')->get()
            ->groupBy('kode')->map(fn ($g) => $g->pluck('n', 'status')->map(fn ($n) => (int) $n));

        $elemen = [];
        foreach (Smkp::elemen() as $e) {
            $sub = [];
            foreach ($e['sub'] as $s) {
                $butir = array_map(fn ($b) => [
                    'kode'     => $b['kode'],
                    'nama'     => $b['nama'],
                    'menunggu' => (int) ($hitung[$b['kode']][SmkpBukti::MENUNGGU] ?? 0),
                    'diterima' => (int) ($hitung[$b['kode']][SmkpBukti::DITERIMA] ?? 0),
                    'ditolak'  => (int) ($hitung[$b['kode']][SmkpBukti::DITOLAK] ?? 0),
                ], Smkp::butirSub($s));
                $sub[] = [
                    'kode'    => $s['kode'],
                    'nama'    => $s['nama'],
                    'diminta' => $diminta[$s['kode']] ?? null,
                    'butir'   => $butir,
                    'url'     => route('smkp.nilai', [$smkp, $e['kode'], 'sub' => $s['kode']]),
                ];
            }
            $elemen[] = ['kode' => $e['kode'], 'nama' => $e['nama'], 'sub' => $sub];
        }

        // `url` tetap alamat unduh (seperti BerkasBukti lainnya); `tautan` menuju butirnya di halaman Penilaian.
        $antrean = $u->bisaAudit()
            ? SmkpBukti::where('audit_id', $smkp->id)->where('status', SmkpBukti::MENUNGGU)->with(['pengunggah:id,name', 'verifikator:id,name'])
                ->orderBy('id')->limit(self::BATAS_ANTREAN)->get()->map(fn (SmkpBukti $b) => self::bentuk($b, $smkp, $u) + [
                    'tautan' => route('smkp.nilai', [$smkp, self::elemenDari($b->kode), 'sub' => self::subDari($b->kode)]).'#butir-'.$b->kode,
                ])
            : [];

        return Inertia::render('Smkp/Bukti', [
            'audit'   => $this->ringkasAudit($smkp),
            'elemen'  => $elemen,
            'antrean' => $antrean,
            'rencanaUrl' => route('smkp.rencana', $smkp),
            'bisaSunting'    => $u->bisaAudit(),
            'bisaUnggah'     => self::bisaUnggah($u, $smkp),
        ]);
    }

    /* ---------- Unggah berkas atau tautan Google Drive untuk satu butir ---------- */
    public function unggah(Request $request, SmkpAudit $smkp)
    {
        $u = $request->user();
        if (!self::bisaUnggah($u, $smkp)) {
            throw ValidationException::withMessages(['berkas' => 'Audit sudah selesai — bukti tidak dapat ditambahkan lagi.']);
        }

        $tautan = trim((string) $request->input('tautan'));
        $d = $request->validate([
            'kode'        => ['required', 'string', Rule::in(array_column(Smkp::butir(), 'kode'))],
            'keterangan'  => ['nullable', 'string', 'max:500'],
            'dokumen'     => ['nullable', 'string', 'max:'.SmkpMetode::MAKS_KUNCI_DOKUMEN],
            'tautan'      => ['nullable', 'string', 'max:1000'],
            'nama_tautan' => ['nullable', 'string', 'max:190'],
            'pakai'       => ['nullable', 'array', 'max:50'],
            'pakai.*'     => ['string', 'max:'.self::MAKS_PAKAI],
            'berkas'      => [$tautan === '' ? 'required' : 'nullable', 'array', 'min:1', 'max:'.self::MAKS_BERKAS],
            'berkas.*'    => ['file', 'max:'.self::MAKS_KB, 'extensions:'.implode(',', self::EKSTENSI), new LampiranBukti()],
        ], [
            'kode.in'            => 'Butir kriteria tidak dikenal.',
            'berkas.required'    => 'Pilih berkas bukti yang akan diunggah, atau tempel tautan Google Drive.',
            'berkas.max'         => 'Paling banyak '.self::MAKS_BERKAS.' berkas sekali unggah.',
            'berkas.*.uploaded'  => ':attribute gagal terunggah — periksa koneksi, lalu unggah ulang.',
            'berkas.*.file'      => ':attribute gagal terunggah — periksa koneksi, lalu unggah ulang.',
            'berkas.*.max'       => ':attribute lebih dari 10 MB.',
            'berkas.*.extensions'=> ':attribute bukan PDF, gambar (JPG/PNG/WEBP), atau dokumen Office.',
        ], BerkasUnggah::namaAtribut($request, 'berkas'));

        $kode = $d['kode'];
        if ($tautan !== '' && !SmkpBukti::tautanSah($tautan)) {
            throw ValidationException::withMessages(['tautan' => 'Tautan harus berupa tautan Google Drive (https://drive.google.com/… atau https://docs.google.com/…) yang sudah dibagikan kepada auditor.']);
        }

        // Berkas dari auditor/administrator langsung terverifikasi olehnya sendiri.
        $verifikator = $u->bisaAudit();

        // Audit IUP: bukti dituju ke dokumen/rekaman Rencana Audit. Auditi mengisi satu
        // kiriman per dokumen — termasuk kiriman butir lain untuk dokumen yang sama — dan
        // kiriman baru sesudah dikembalikan "perlu perbaikan".
        $kts = self::konteks($smkp);
        $slot = $kts['peta']['slot'][$kode] ?? [];
        $dokumen = null;
        $pakai = [];
        if ($slot) {
            $dokumen = (string) ($d['dokumen'] ?? '');
            if (!in_array($dokumen, array_column($slot, 'kunci'), true)) {
                throw ValidationException::withMessages(['dokumen' => 'Pilih dokumen atau rekaman Rencana Audit yang diunggah buktinya (Rencana Audit mungkin baru diubah — muat ulang halaman).']);
            }
            $aktif = array_values(array_filter(
                array_map(fn ($x) => $x['b']->status, SmkpBuktiBersama::isi($kts['peta'], $kode, $dokumen)),
                fn ($st) => in_array($st, [SmkpBukti::MENUNGGU, SmkpBukti::DITERIMA], true),
            ));
            if ($aktif && !$verifikator) {
                throw ValidationException::withMessages(['berkas' => in_array(SmkpBukti::DITERIMA, $aktif, true)
                    ? 'Bukti dokumen ini sudah diterima auditor.'
                    : 'Bukti dokumen ini sudah diunggah dan menunggu verifikasi. Untuk menggantinya, hapus berkas itu lalu unggah lagi.']);
            }
            $pakai = self::pakaiSah($kts['peta'], $kode, $dokumen, (array) ($d['pakai'] ?? []));
        }

        $dasar = [
            'audit_id'   => $smkp->id,
            'kode'       => $kode,
            'user_id'    => $u->id,
            'keterangan' => trim((string) ($d['keterangan'] ?? '')) ?: null,
            'dokumen'    => $dokumen,
            'pakai'      => $pakai ?: null,
            'status'     => $verifikator ? SmkpBukti::DITERIMA : SmkpBukti::MENUNGGU,
            'diverifikasi_oleh' => $verifikator ? $u->id : null,
            'diverifikasi_pada' => $verifikator ? now() : null,
        ];
        $label = $kode.($dokumen !== null ? ' ('.Str::limit($dokumen, 80).')' : '');

        if ($tautan !== '') {
            SmkpBukti::create($dasar + [
                'path'   => '',
                'nama'   => self::namaTautan((string) ($d['nama_tautan'] ?? '')),
                'mime'   => null,
                'ukuran' => 0,
                'tautan' => $tautan,
            ]);
            ActivityLog::write('Unggah bukti audit', $label.' · tautan Google Drive · '.$smkp->namaTampil(), 'smkp');

            return back()->with('ok', 'Tautan Google Drive bukti '.$kode.' tersimpan'.($verifikator ? '.' : ' — menunggu verifikasi auditor.'));
        }

        $this->pastikanKuota($request, $smkp, $kode);

        // Berkas yang sama persis (sidik isi) dengan bukti yang sudah memenuhi dokumen ini —
        // atau, tanpa slot dokumen, yang sudah ada di butir ini — tidak disimpan ulang.
        $pembanding = $dokumen !== null
            ? array_map(fn ($x) => $x['b'], SmkpBuktiBersama::isi($kts['peta'], $kode, $dokumen))
            : ($kts['perKode'][$kode] ?? []);
        $sudahAda = [];
        foreach ($pembanding as $x) {
            if (trim((string) $x->sidik) !== '') $sudahAda[(string) $x->sidik] = (string) $x->kode;
        }

        $tersimpan = [];
        $galat = [];
        try {
            foreach ($request->file('berkas', []) as $f) {
                /** @var UploadedFile $f */
                $ext = strtolower($f->getClientOriginalExtension());
                $nama = BerkasUnggah::namaAman($f->getClientOriginalName(), $ext, 'bukti');
                $sidik = @hash_file('sha256', $f->getRealPath()) ?: null;
                if ($sidik !== null && isset($sudahAda[$sidik])) {
                    $galat[] = '"'.Str::limit($nama, 60).'" sama persis dengan berkas yang sudah ada'
                        .($sudahAda[$sidik] !== $kode ? ' (diunggah di butir '.$sudahAda[$sidik].')' : '').' — tidak diunggah ulang.';
                    continue;
                }
                $path = $f->storeAs(SmkpBukti::folder($smkp->id), Str::random(40).'.'.$ext, 'local');
                if ($path === false) throw new \RuntimeException('Berkas gagal disimpan.');
                $tersimpan[] = $dasar + [
                    'path'   => $path,
                    'nama'   => $nama,
                    // Jenis isi hasil deteksi server; null bila tidak terdeteksi (berkas tetap diunduh, tak dipratinjau).
                    'mime'   => $f->getMimeType() ?: null,
                    'ukuran' => (int) $f->getSize(),
                    'sidik'  => $sidik,
                ];
                if ($sidik !== null) $sudahAda[$sidik] = $kode;   // dua berkas sama dalam satu kiriman
            }
            DB::transaction(function () use ($tersimpan) {
                foreach ($tersimpan as $b) SmkpBukti::create($b);
            });
        } catch (Throwable $e) {
            if ($tersimpan) Storage::disk('local')->delete(array_column($tersimpan, 'path'));
            throw $e;
        }
        if (!$tersimpan) throw ValidationException::withMessages(['berkas' => implode(' ', $galat)]);

        ActivityLog::write('Unggah bukti audit', $label.' · '.count($tersimpan).' berkas · '.$smkp->namaTampil(), 'smkp');

        $pesan = count($tersimpan).' berkas bukti '.$kode.' terunggah'.($verifikator ? '.' : ' — menunggu verifikasi auditor.');

        return back()->with('ok', $galat ? $pesan.' '.implode(' ', $galat) : $pesan);
    }

    /* ---------- Verifikasi oleh auditor / administrator ---------- */
    public function verifikasi(Request $request, SmkpAudit $smkp, SmkpBukti $bukti)
    {
        abort_if($bukti->audit_id !== $smkp->id, 404);

        $d = $request->validate([
            'status'  => ['required', Rule::in(array_keys(SmkpBukti::STATUS))],
            'catatan' => ['nullable', 'string', 'max:1000', Rule::requiredIf($request->input('status') === SmkpBukti::DITOLAK)],
        ], ['catatan.required' => 'Tuliskan apa yang perlu diperbaiki auditi.']);

        $bukti->update([
            'status'  => $d['status'],
            'catatan' => trim((string) ($d['catatan'] ?? '')) ?: null,
            'diverifikasi_oleh' => $d['status'] === SmkpBukti::MENUNGGU ? null : $request->user()->id,
            'diverifikasi_pada' => $d['status'] === SmkpBukti::MENUNGGU ? null : now(),
        ]);

        ActivityLog::write('Verifikasi bukti audit', $bukti->kode.' · '.$bukti->nama.' → '.SmkpBukti::STATUS[$d['status']].' · '.$smkp->namaTampil(), 'smkp');

        return back()->with('ok', '"'.Str::limit($bukti->nama, 60).'" — '.mb_strtolower(SmkpBukti::STATUS[$d['status']]).'.');
    }

    /** Pengunggah dapat menarik berkasnya selama belum diterima dan audit belum selesai; auditor kapan saja. */
    public function hapus(Request $request, SmkpAudit $smkp, SmkpBukti $bukti)
    {
        abort_if($bukti->audit_id !== $smkp->id, 404);
        abort_unless(self::bisaHapus($request->user(), $bukti, $smkp), 403);

        $path = (string) $bukti->path;
        $bukti->delete();
        // Berkas dihapus setelah barisnya: kegagalan basis data tidak meninggalkan rekaman tanpa berkas.
        // Bukti berupa tautan Google Drive tidak punya berkas.
        if ($path !== '') Storage::disk('local')->delete($path);
        ActivityLog::write('Hapus bukti audit', $bukti->kode.' · '.$bukti->nama.' · '.$smkp->namaTampil(), 'smkp');

        return back()->with('ok', 'Berkas bukti dihapus.');
    }

    public function unduh(Request $request, SmkpAudit $smkp, SmkpBukti $bukti)
    {
        abort_if($bukti->audit_id !== $smkp->id, 404);
        if ($bukti->adalahTautan()) {
            // Tautan Google Drive diperiksa lagi sebelum dialihkan.
            abort_unless(SmkpBukti::tautanSah($bukti->tautan), 404);

            return redirect()->away((string) $bukti->tautan);
        }

        return BerkasUnggah::kirim($bukti->path, $bukti->nama, $bukti->mime, $request->boolean('lihat'), pdf: true);
    }

    /**
     * Auditor mengaitkan berkas ke dokumen/rekaman Rencana Audit butirnya — mis.
     * berkas yang diunggah sebelum unggah per dokumen berlaku, atau yang salah
     * tempat. Kosong = lepas kaitan ("Berkas lain").
     */
    public function kaitkan(Request $request, SmkpAudit $smkp, SmkpBukti $bukti)
    {
        abort_if($bukti->audit_id !== $smkp->id, 404);
        $d = $request->validate(['dokumen' => ['nullable', 'string', 'max:'.SmkpMetode::MAKS_KUNCI_DOKUMEN]]);

        $slot = self::slot($smkp)[$bukti->kode] ?? [];
        $dokumen = trim((string) ($d['dokumen'] ?? ''));
        if (!$slot || ($dokumen !== '' && !in_array($dokumen, array_column($slot, 'kunci'), true))) {
            throw ValidationException::withMessages(['dokumen' => 'Dokumen atau rekaman tidak ada di Rencana Audit butir '.$bukti->kode.' (Rencana Audit mungkin baru diubah — muat ulang halaman).']);
        }
        // Lepas kaitan juga melepas "Pakai juga untuk".
        $bukti->update($dokumen !== '' ? ['dokumen' => $dokumen] : ['dokumen' => null, 'pakai' => null]);

        $ke = $dokumen !== '' ? Str::limit($dokumen, 80) : 'berkas lain';
        ActivityLog::write('Kaitkan bukti audit', $bukti->kode.' · '.$bukti->nama.' → '.$ke.' · '.$smkp->namaTampil(), 'smkp');

        return back()->with('ok', '"'.Str::limit($bukti->nama, 60).'" dikaitkan ke '.$ke.'.');
    }

    /**
     * "Pakai juga untuk": dokumen/rekaman lain (butir mana pun) yang dipenuhi bukti
     * ini, selain dokumen asalnya dan dokumen bernama sama (otomatis). Diatur
     * auditor, atau pengunggahnya selama bukti belum diterima dan audit belum selesai.
     */
    public function pakai(Request $request, SmkpAudit $smkp, SmkpBukti $bukti)
    {
        abort_if($bukti->audit_id !== $smkp->id, 404);
        abort_unless(self::bisaPakai($request->user(), $bukti, $smkp), 403);
        $d = $request->validate([
            'pakai'   => ['nullable', 'array', 'max:50'],
            'pakai.*' => ['string', 'max:'.self::MAKS_PAKAI],
        ]);

        $kts = self::konteks($smkp);
        if (trim((string) $bukti->dokumen) === '' || empty($kts['peta']['slot'][$bukti->kode])) {
            throw ValidationException::withMessages(['pakai' => 'Berkas ini belum dikaitkan dengan dokumen/rekaman Rencana Audit.']);
        }
        $pakai = self::pakaiSah($kts['peta'], $bukti->kode, (string) $bukti->dokumen, (array) ($d['pakai'] ?? []));
        $bukti->update(['pakai' => $pakai ?: null]);

        $n = count($pakai);
        ActivityLog::write('Pakai bukti audit', $bukti->kode.' · '.$bukti->nama.' dipakai untuk '.$n.' dokumen lain · '.$smkp->namaTampil(), 'smkp');

        return back()->with('ok', '"'.Str::limit($bukti->nama, 60).'" '.($n
            ? 'dipakai juga untuk '.$n.' dokumen/rekaman lain.'
            : 'hanya untuk dokumen asalnya (dan dokumen bernama sama).'));
    }

    /* ================= dipakai halaman Penilaian ================= */

    /** Dokumen & sampel yang diminta Rencana Audit, per kode sub-elemen. @return array<string,array{metode:string,sampel:string}> */
    public static function diminta(SmkpAudit $smkp): array
    {
        $out = [];
        foreach ((array) (($smkp->rencana ?? [])['metode_sampel'] ?? []) as $kode => $v) {
            $m = trim((string) (((array) $v)['metode'] ?? ''));
            $s = trim((string) (((array) $v)['sampel'] ?? ''));
            if ($m !== '' || $s !== '') $out[(string) $kode] = ['metode' => $m, 'sampel' => $s];
        }

        return $out;
    }

    /** Berkas bukti dari konteks(), per kode butir (terbaru di atas), dalam bentuk tampilan. @return array<string,list<array>> */
    public static function perButirDari(array $kts, SmkpAudit $smkp, User $u): array
    {
        return array_map(fn (array $daftar) => array_map(fn (SmkpBukti $b) => self::bentuk($b, $smkp, $u), $daftar), $kts['perKode']);
    }

    /**
     * Slot unggah bukti: audit pemegang IUP mengunggah satu per dokumen/rekaman yang
     * diminta Rencana Audit, kode butir => item (SmkpMetode::dokumenDiminta). Audit
     * perusahaan jasa (IUJP) dan butir yang tidak meminta tinjauan dokumen/rekaman
     * tetap unggah bebas per butir.
     *
     * @return array<string,list<array{jenis:string,nama:string,kunci:string,pic:list<string>}>>
     */
    public static function slot(SmkpAudit $smkp): array
    {
        return SmkpTtd::jasa($smkp) ? [] : SmkpMetode::dokumenDiminta($smkp->rencana ?? []);
    }

    /**
     * Seluruh bukti audit (terbaru dulu), per kode butir, dan peta slot bersama
     * (SmkpBuktiBersama::peta) — peta tanpa slot untuk audit IUJP.
     *
     * @return array{perKode:array<string,list<SmkpBukti>>, peta:array}
     */
    public static function konteks(SmkpAudit $smkp): array
    {
        $semua = SmkpBukti::where('audit_id', $smkp->id)->with(['pengunggah:id,name', 'verifikator:id,name'])->orderByDesc('id')->get();
        $perKode = [];
        foreach ($semua as $b) $perKode[$b->kode][] = $b;

        return ['perKode' => $perKode, 'peta' => SmkpBuktiBersama::peta(self::slot($smkp), $semua)];
    }

    /**
     * Dokumen/rekaman Rencana Audit satu butir beserta bukti yang memenuhinya
     * (termasuk unggahan butir lain untuk dokumen yang sama dan "Pakai juga
     * untuk"), untuk halaman Penilaian. Kosong bila butir tanpa slot.
     */
    public static function dokumenButir(SmkpAudit $smkp, User $u, array $kts, string $kode): array
    {
        $slot = $kts['peta']['slot'][$kode] ?? [];
        if (!$slot) return [];

        $bisa = self::bisaUnggah($u, $smkp);
        $auditor = $u->bisaAudit();
        $out = [];
        foreach ($slot as $s) {
            $isi = SmkpBuktiBersama::isi($kts['peta'], $kode, $s['kunci']);
            $status = SmkpBuktiBersama::status($isi);
            $out[] = [
                'kunci'  => $s['kunci'],
                'jenis'  => $s['jenis'],
                'nama'   => $s['nama'],
                'pic'    => array_values((array) ($s['pic'] ?? [])),
                'juga'   => SmkpBuktiBersama::kembarLain($kts['peta'], $kode, $s['kunci']),
                'status' => $status,
                'boleh'  => $bisa && ($auditor || in_array($status, ['kosong', SmkpBukti::DITOLAK], true)),
                'isi'    => array_map(fn ($e) => self::bentuk($e['b'], $smkp, $u) + ['asal' => $e['jenis'], 'salinan' => $e['salinan']],
                    SmkpBuktiBersama::tampil($isi)),
                'saran'  => $bisa ? array_map(fn ($x) => ['kode' => $x['kode'], 'kunci' => $x['kunci'], 'nama' => $x['nama'], 'jenis' => $x['jenis']],
                    SmkpBuktiBersama::sesuai($kts['peta'], $kode, $s['kunci'])) : [],
            ];
        }

        return $out;
    }

    /** Pilihan "Pakai juga untuk" yang sah: slot lain ("kode|kunci") di Rencana Audit, bukan slot asal/kembarnya. */
    private static function pakaiSah(array $peta, string $kode, string $dokumen, array $masuk): array
    {
        $out = [];
        $ada = [];
        $asal = SmkpBuktiBersama::normal($dokumen);
        foreach (array_slice(array_filter($masuk, 'is_string'), 0, 50) as $v) {
            $p = explode('|', $v, 2);
            if (count($p) !== 2 || !in_array($p[1], array_column($peta['slot'][$p[0]] ?? [], 'kunci'), true)) continue;
            if (($p[0] === $kode && $p[1] === $dokumen) || ($asal !== '' && SmkpBuktiBersama::normal($p[1]) === $asal)) continue;
            if (isset($ada[$v])) continue;
            $ada[$v] = true;
            $out[] = ['kode' => $p[0], 'dokumen' => $p[1]];
        }

        return $out;
    }

    /** Nama tampilan bukti tautan: isian pengunggah tanpa karakter kendali/pengarah teks. */
    private static function namaTautan(string $nama): string
    {
        $nama = trim((string) preg_replace('/[\x{0000}-\x{001F}\x{007F}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $nama));

        return mb_substr($nama, 0, 190) ?: 'Tautan Google Drive';
    }

    public static function batas(): array
    {
        return ['jumlah' => self::MAKS_BERKAS, 'kb' => self::MAKS_KB, 'ekstensi' => self::EKSTENSI];
    }

    public static function bisaUnggah(User $u, SmkpAudit $smkp): bool
    {
        return $u->bisaAudit() || $smkp->status !== 'selesai';
    }

    /** Auditi hanya menarik berkasnya sendiri yang belum diterima, dan tidak lagi setelah audit selesai. */
    private static function bisaHapus(User $u, SmkpBukti $b, SmkpAudit $smkp): bool
    {
        return $u->bisaAudit()
            || ($b->user_id === $u->id && $b->status !== SmkpBukti::DITERIMA && $smkp->status !== 'selesai');
    }

    /** "Pakai juga untuk" diatur auditor, atau pengunggahnya selama bukti belum diterima dan audit belum selesai. */
    private static function bisaPakai(User $u, SmkpBukti $b, SmkpAudit $smkp): bool
    {
        return $u->bisaAudit()
            || ($b->user_id === $u->id && $b->status !== SmkpBukti::DITERIMA && $smkp->status !== 'selesai');
    }

    private static function bentuk(SmkpBukti $b, SmkpAudit $smkp, User $u): array
    {
        $url = route('smkp.bukti.unduh', [$smkp, $b]);

        return [
            'id'         => $b->id,
            'kode'       => $b->kode,
            'nama'       => $b->nama,
            'ukuran'     => $b->ukuran,
            'gambar'     => $b->gambar(),
            'keterangan' => $b->keterangan,
            'status'     => $b->status,
            'catatan'    => $b->catatan,
            'oleh'       => $b->pengunggah?->name,
            'waktu'      => Waktu::lokal($b->created_at)?->translatedFormat('d M Y H:i'),
            'verifikator'=> $b->verifikator?->name,
            'diverifikasi' => Waktu::lokal($b->diverifikasi_pada)?->translatedFormat('d M Y H:i'),
            'url'        => $url,
            'bisaHapus'  => self::bisaHapus($u, $b, $smkp),
            'dokumen'    => $b->dokumen,
            'drive'      => $b->adalahTautan(),
            'pratinjau'  => $b->pratinjau($url),
            'pakai'      => array_values((array) $b->pakai),
            'bisaPakai'  => self::bisaPakai($u, $b, $smkp),
        ];
    }

    private static function elemenDari(string $kode): string
    {
        return explode('.', $kode)[0];
    }

    private static function subDari(string $kode): string
    {
        return implode('.', array_slice(explode('.', $kode), 0, 2));
    }

    /** Tolak unggahan yang melampaui kuota butir/audit/harian atau sisa disk server. */
    private function pastikanKuota(Request $request, SmkpAudit $smkp, string $kode): void
    {
        $baru = BerkasUnggah::ukuranKiriman($request, 'berkas');
        $mb = fn (int $b) => BerkasUnggah::mb($b);

        $galat = match (true) {
            (int) SmkpBukti::where('audit_id', $smkp->id)->where('kode', $kode)->sum('ukuran') + $baru > self::KUOTA_BUTIR
                => "Bukti butir {$kode} sudah mencapai batas ".$mb(self::KUOTA_BUTIR).'. Hapus berkas yang tidak diperlukan, atau gabungkan dalam satu PDF.',
            (int) SmkpBukti::where('audit_id', $smkp->id)->sum('ukuran') + $baru > self::KUOTA_AUDIT
                => 'Bukti audit ini sudah mencapai batas '.$mb(self::KUOTA_AUDIT).'. Hubungi administrator.',
            (int) SmkpBukti::where('user_id', $request->user()->id)->where('created_at', '>=', now()->subDay())->sum('ukuran') + $baru > self::KUOTA_HARIAN
                => 'Batas unggah harian '.$mb(self::KUOTA_HARIAN).' tercapai. Lanjutkan besok, atau hubungi administrator.',
            !BerkasUnggah::diskCukup($baru)
                => 'Ruang penyimpanan server hampir penuh — unggahan ditunda. Hubungi administrator.',
            default => null,
        };
        if ($galat) throw ValidationException::withMessages(['berkas' => $galat]);
    }
}
