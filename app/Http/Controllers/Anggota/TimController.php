<?php

namespace App\Http\Controllers\Anggota;

use App\Http\Controllers\Controller;
use App\Mail\SurelLangganan;
use App\Models\Anggota\Undangan;
use App\Models\{ActivityLog, Company, User};
use App\Support\Anggota\{Hak, PeranWorkspace};
use App\Support\MuatPenuh;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Mail};
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Anggota tim workspace EQOHSEE Cloud (PASANG Update 30, diperluas Update 31).
 *
 * Pemilik workspace mengundang lewat surel; yang diundang menerima dengan
 * akun beralamat surel yang sama. Kursi dibatasi kuota.pengguna paket —
 * anggota aktif di workspace DAN IUJP terhubungnya, ditambah undangan yang
 * masih berlaku. Update 31 menambahkan yang dulu hanya dapat dikerjakan
 * admin platform:
 *  - peran audit tiap anggota (auditor / auditi / anggota);
 *  - IUJP terhubung — perusahaan kontraktor di bawah workspace IUP, sesuai
 *    kuota.iujp paket (Silver 1, Gold 3, Diamond 10), yang otomatis berada dalam
 *    jangkauan audit pemiliknya dan memakai paket workspace;
 *  - undangan yang langsung menempatkan orang ke IUJP dengan perannya.
 */
class TimController extends Controller
{
    public function index(Request $request)
    {
        if (! Hak::cloud()) {
            return redirect('/dashboard')->with('galat', 'Anggota tim workspace hanya ada di EQOHSEE Cloud; di server ini pengguna diatur admin.');
        }
        $u = $request->user();
        $c = $u->company;
        if (! $c || $c->demo) return redirect()->route('workspace.baru');

        $akar = PeranWorkspace::akar($c);
        $pemilik = (int) $akar->pemilik_user_id === (int) $u->id;
        $anak = PeranWorkspace::anak($akar);
        $modulAudit = PeranWorkspace::modulAudit($akar);
        $iup = strtoupper((string) $akar->izin_type) === 'IUP';
        $kuotaIujp = $akar->pemilik ? Hak::kuota($akar->pemilik, 'kuota.iujp') : 0;
        $nama = collect([$akar])->merge($anak)->pluck('name', 'id');

        /* Anggota IUJP terhubung hanya melihat rekan di perusahaannya sendiri:
           tidak menyamping ke IUJP lain, dan tidak ke tim pemegang IUP —
           garis yang sama dengan MilikPerusahaan. */
        $diAkar = (int) $c->id === (int) $akar->id;
        $terlihat = $diAkar ? PeranWorkspace::lingkup($akar) : [(int) $c->id];

        return Inertia::render('Workspace/Tim', [
            'judul'    => 'Anggota tim',
            'subjudul' => $diAkar ? $akar->name : "{$c->name} — IUJP terhubung ke {$akar->name}",
            'pemilik'  => $pemilik,
            'kursi'    => ['terpakai' => Undangan::kursiTerpakai($akar), 'batas' => Undangan::kuota($akar)],
            'adaAudit' => $modulAudit !== [],
            'peran'    => collect(PeranWorkspace::LABEL)->map(fn ($l, $k) => ['nilai' => $k, 'label' => $l])->values(),
            'anggota'  => User::query()->whereIn('company_id', $terlihat)->orderBy('name')
                ->get(['id', 'name', 'email', 'active', 'company_id', 'audit_role', 'ko_role', 'created_at'])
                ->map(fn (User $a) => [
                    'id' => $a->id, 'nama' => $a->name, 'email' => $a->email, 'aktif' => $a->active !== false,
                    'perusahaan' => $nama[$a->company_id] ?? null, 'iujp' => (int) $a->company_id !== (int) $akar->id,
                    'peran' => PeranWorkspace::peranAnggota($a),
                    'pemilik' => (int) $a->id === (int) $akar->pemilik_user_id, 'saya' => $a->id === $u->id,
                    'keluarkan' => $pemilik && (int) $a->id !== (int) $akar->pemilik_user_id ? route('workspace.tim.keluarkan', $a->id) : null,
                    'ubahPeran' => $pemilik && $modulAudit && (int) $a->id !== (int) $akar->pemilik_user_id ? route('workspace.tim.peran', $a->id) : null,
                ])->values(),
            'undangan' => $pemilik ? Undangan::query()->with('tujuan:id,name')->where('company_id', $akar->id)->berlaku()->latest('id')->get()
                ->map(fn (Undangan $x) => [
                    'id' => $x->id, 'email' => $x->email, 'sampai' => $x->kedaluwarsa_pada->toDateString(),
                    'perusahaan' => $x->tujuan?->name ?? $akar->name,
                    'peran' => $x->peran ? (PeranWorkspace::LABEL[$x->peran] ?? null) : null,
                    'batal' => route('workspace.tim.batal', $x->id),
                ])->values() : [],
            'perusahaan' => $pemilik ? collect([$akar])->merge($anak)->map(fn (Company $x) => [
                'id' => $x->id, 'nama' => $x->name, 'iujp' => $x->id !== $akar->id,
            ])->values() : [],
            'iujp' => [
                'tampil'  => $iup && $diAkar,
                'batas'   => $kuotaIujp,
                'bolehTambah' => $pemilik && $iup && ($kuotaIujp === -1 || $anak->count() < $kuotaIujp),
                'daftar'  => ($diAkar ? $anak : collect())->map(fn (Company $x) => [
                    'id' => $x->id, 'nama' => $x->name, 'lokasi' => $x->location,
                    'anggota' => User::query()->where('company_id', $x->id)->count(),
                    'hapus' => $pemilik ? route('workspace.tim.iujp.hapus', $x->id) : null,
                ])->values(),
            ],
            'tautanUndangan' => $request->session()->get('tautanUndangan'),
            'tautan' => [
                'undang' => route('workspace.tim.undang'), 'iujp' => route('workspace.tim.iujp'),
                'harga' => route('harga'), 'langganan' => route('langganan'),
            ],
        ]);
    }

    public function undang(Request $request)
    {
        abort_unless(Hak::cloud(), 404);
        [$u, $akar] = $this->pemilikWorkspace($request);
        $lingkup = PeranWorkspace::lingkup($akar);

        $data = $request->validate([
            'email'         => ['required', 'email:rfc', 'max:150'],
            'perusahaan_id' => ['nullable', 'integer', Rule::in($lingkup)],
            'peran'         => ['nullable', Rule::in(array_keys(PeranWorkspace::LABEL))],
        ], [], ['email' => 'alamat surel', 'perusahaan_id' => 'perusahaan']);
        $email = strtolower(trim($data['email']));
        $tujuan = (int) ($data['perusahaan_id'] ?? $akar->id);
        $peran = PeranWorkspace::modulAudit($akar) ? ($data['peran'] ?? null) : null;

        if ($email === strtolower($u->email)) return back()->withErrors(['email' => 'Itu alamat surel Anda sendiri.']);
        if (User::query()->whereIn('company_id', $lingkup)->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            return back()->withErrors(['email' => "{$email} sudah menjadi anggota workspace ini."]);
        }

        $batas = Undangan::kuota($akar);
        $ganti = Undangan::query()->where('company_id', $akar->id)->where('email', $email)->berlaku()->exists();
        if ($batas !== -1 && Undangan::kursiTerpakai($akar) - ($ganti ? 1 : 0) >= $batas) {
            return back()->withErrors(['email' => "Kuota {$batas} pengguna paket ini sudah terpakai (termasuk undangan yang belum diterima). Upgrade paket untuk menambah anggota."]);
        }

        [, $token] = Undangan::buat($akar, $email, $u, $peran, $tujuan);
        $tautan = route('undangan.lihat', $token);
        $namaTujuan = Company::withoutGlobalScopes()->whereKey($tujuan)->value('name') ?? $akar->name;

        try {
            Mail::to($email)->send(new SurelLangganan(
                "Undangan bergabung ke {$namaTujuan} di ".config('app.name'),
                'Halo,',
                array_values(array_filter([
                    "{$u->name} mengundang Anda bergabung ke {$namaTujuan} di ".config('app.name').' — aplikasi pengelolaan HSE dan K3 pertambangan.',
                    $peran ? 'Peran Anda: '.PeranWorkspace::LABEL[$peran].'.' : null,
                    "Terima undangan dengan akun beralamat {$email}; bila belum punya akun, daftar dengan alamat itu. Undangan berlaku ".Undangan::HARI_BERLAKU.' hari.',
                ])),
                [], ['label' => 'Terima undangan', 'url' => $tautan],
                'Abaikan email ini bila Anda tidak mengenal pengundangnya — tanpa diterima, undangan kedaluwarsa dengan sendirinya.',
            ));
            $terkirim = true;
        } catch (\Throwable $e) {
            report($e);
            $terkirim = false;
        }

        ActivityLog::write('Undang anggota tim', $namaTujuan.' · '.$email.($peran ? ' · '.$peran : ''), 'sistem');

        return back()->with('ok', $terkirim
            ? "Undangan dikirim ke {$email}. Tautannya juga dapat dibagikan langsung (berlaku ".Undangan::HARI_BERLAKU.' hari).'
            : "Undangan dibuat, tetapi surel ke {$email} gagal dikirim — bagikan tautannya langsung.")
            ->with('tautanUndangan', $tautan);
    }

    public function batal(Request $request, Undangan $undangan)
    {
        abort_unless(Hak::cloud(), 404);
        [, $akar] = $this->pemilikWorkspace($request);
        abort_unless((int) $undangan->company_id === (int) $akar->id, 404);

        if ($undangan->berlaku()) $undangan->forceFill(['dibatalkan_pada' => now()])->save();

        return back()->with('ok', "Undangan untuk {$undangan->email} dibatalkan.");
    }

    public function keluarkan(Request $request, User $anggota)
    {
        abort_unless(Hak::cloud(), 404);
        [$u, $akar] = $this->pemilikWorkspace($request);
        abort_unless(in_array((int) $anggota->company_id, PeranWorkspace::lingkup($akar), true), 404);
        if ((int) $anggota->id === (int) $u->id) return back()->with('galat', 'Pemilik workspace tidak dapat mengeluarkan dirinya sendiri.');

        /* Peran audit ikut dicabut: auditor yang keluar tidak membawa
           kewenangan mengisi audit ke perusahaan berikutnya. */
        $anggota->forceFill([
            'company_id' => \App\Http\Controllers\Auth\RegisteredUserController::perusahaanDemoBawaan(),
            'audit_role' => null, 'ko_role' => null,
        ])->save();
        Hak::lupakan();
        ActivityLog::write('Keluarkan anggota tim', $akar->name.' · '.$anggota->email, 'sistem');

        return back()->with('ok', "{$anggota->name} dikeluarkan dari {$akar->name}.");
    }

    /** Peran audit seorang anggota, ditetapkan pemilik (Update 31). */
    public function peran(Request $request, User $anggota)
    {
        abort_unless(Hak::cloud(), 404);
        [$u, $akar] = $this->pemilikWorkspace($request);
        abort_unless(in_array((int) $anggota->company_id, PeranWorkspace::lingkup($akar), true), 404);
        if ((int) $anggota->id === (int) $u->id) return back()->with('galat', 'Peran pemilik mengikuti paket workspace dan tidak diubah di sini.');
        if (PeranWorkspace::modulAudit($akar) === []) return back()->with('galat', 'Paket workspace ini belum memuat modul audit.');

        $data = $request->validate(['peran' => ['required', Rule::in(array_keys(PeranWorkspace::LABEL))]]);

        if ($data['peran'] === PeranWorkspace::AUDITI
            && PeranWorkspace::jumlahAuditi((int) $anggota->company_id, $anggota->id) >= User::MAKS_AUDITI) {
            return back()->with('galat', 'Perusahaan ini sudah punya '.User::MAKS_AUDITI.' auditi aktif — batas wakil auditi per perusahaan.');
        }

        PeranWorkspace::terapkan($anggota, $data['peran'], $akar);
        ActivityLog::write('Ubah peran anggota tim', $akar->name.' · '.$anggota->email.' · '.$data['peran'], 'sistem');

        return back()->with('ok', "{$anggota->name} kini ".mb_strtolower(PeranWorkspace::LABEL[$data['peran']]).'.');
    }

    /** IUJP terhubung — perusahaan kontraktor di bawah workspace IUP (Update 31). */
    public function iujp(Request $request)
    {
        abort_unless(Hak::cloud(), 404);
        [$u, $akar] = $this->pemilikWorkspace($request);
        if (strtoupper((string) $akar->izin_type) !== 'IUP') {
            return back()->with('galat', 'IUJP terhubung hanya untuk workspace pemegang IUP.');
        }

        $data = $request->validate([
            'nama'   => ['required', 'string', 'min:3', 'max:150'],
            'lokasi' => ['nullable', 'string', 'max:150'],
        ], [], ['nama' => 'nama perusahaan IUJP']);

        $batas = Hak::kuota($u, 'kuota.iujp');
        if ($batas !== -1 && PeranWorkspace::anak($akar)->count() >= $batas) {
            return back()->withErrors(['nama' => $batas === 0
                ? 'Paket ini belum memuat IUJP terhubung. Upgrade paket untuk menambahkannya.'
                : "Kuota {$batas} IUJP terhubung paket ini sudah terpakai. Upgrade paket untuk menambah."]);
        }

        $iujp = new Company([
            'name' => trim($data['nama']), 'code' => \App\Support\Anggota\Workspace::kode($data['nama']),
            'kategori' => 'pjp', 'izin_type' => 'IUJP', 'parent' => $akar->name,
            'location' => $data['lokasi'] ?? null, 'demo' => false,
        ]);
        $iujp->forceFill(['parent_id' => $akar->id])->save();
        ActivityLog::write('Tambah IUJP terhubung', $akar->name.' · '.$iujp->name, 'sistem');

        return back()->with('ok', "{$iujp->name} terhubung ke {$akar->name} dan masuk jangkauan audit Anda. Undang perwakilannya sebagai auditi.");
    }

    public function hapusIujp(Request $request, int $iujp)
    {
        abort_unless(Hak::cloud(), 404);
        [, $akar] = $this->pemilikWorkspace($request);
        $c = Company::withoutGlobalScopes()->where('parent_id', $akar->id)->whereKey($iujp)->firstOrFail();

        if (User::query()->where('company_id', $c->id)->exists()) {
            return back()->with('galat', "Keluarkan dulu anggota {$c->name} sebelum melepasnya.");
        }
        /* Perusahaan berdata tidak dihapus: barisnya akan menjadi tanpa
           pemilik dan terlihat oleh semua workspace (lihat adaData). */
        if (PeranWorkspace::adaData($c)) {
            return back()->with('galat', "{$c->name} sudah punya data (audit, dokumen, atau catatan lain), jadi tidak dilepas. Hubungi admin EQOHSEE bila tetap ingin melepasnya.");
        }

        $nama = $c->name;
        DB::transaction(function () use ($c, $akar) {
            Undangan::query()->where('company_id', $akar->id)->where('tujuan_company_id', $c->id)->berlaku()
                ->update(['dibatalkan_pada' => now()]);
            $c->delete();
        });
        ActivityLog::write('Lepas IUJP terhubung', $akar->name.' · '.$nama, 'sistem');

        return back()->with('ok', "{$nama} dilepas dari workspace.");
    }

    /* ─────────────── sisi yang diundang ─────────────── */

    /** Halaman undangan — dapat dibuka tanpa masuk. */
    public function lihat(Request $request, string $token)
    {
        $x = Undangan::dariToken($token);
        $u = $request->user();

        if (! $u && $x?->berlaku()) {
            /* Sesudah masuk (atau daftar lalu verifikasi), kembali ke sini. */
            $request->session()->put('url.intended', $request->url());
            $request->session()->put('undangan.alamat', $request->url());
        }

        return Inertia::render('Workspace/Undangan', [
            'judul'  => 'Undangan workspace',
            'catatanKaki' => 'Undangan berlaku sekali, untuk alamat surel yang diundang saja.',
            'status' => ! $x ? 'tidak_ada' : ($x->diterima_pada ? 'dipakai' : ($x->dibatalkan_pada ? 'dibatalkan' : ($x->kedaluwarsa_pada->isPast() ? 'kedaluwarsa' : 'berlaku'))),
            'undangan' => $x ? [
                'workspace' => $x->tujuan?->name ?? $x->company?->name, 'pengundang' => $x->pengundang?->name, 'email' => $x->email,
                'peran' => $x->peran ? (PeranWorkspace::LABEL[$x->peran] ?? null) : null,
                'sampai' => $x->kedaluwarsa_pada->toDateString(),
            ] : null,
            'akun' => $u ? ['nama' => $u->name, 'email' => $u->email, 'perusahaan' => $u->company?->name] : null,
            'tolak' => $x && $u ? $this->alasanTolak($u, $x) : null,
            'tautan' => [
                'terima' => route('undangan.terima', $token),
                'masuk'  => route('login'),
                'daftar' => route('register').'?email='.urlencode((string) $x?->email),
            ],
        ]);
    }

    public function terima(Request $request, string $token)
    {
        $x = Undangan::dariToken($token);
        abort_unless($x && $x->berlaku(), 404);
        $u = $request->user();

        if ($alasan = $this->alasanTolak($u, $x)) return back()->with('galat', $alasan);

        $akar = $x->company;
        $tujuan = $x->tujuan && in_array((int) $x->tujuan->id, PeranWorkspace::lingkup($akar), true) ? $x->tujuan : $akar;
        $batas = Undangan::kuota($akar);
        // Kursi undangan ini sudah terhitung; yang diperiksa: anggota + yang lain.
        if ($batas !== -1 && Undangan::anggota($akar) + Undangan::query()->where('company_id', $akar->id)->berlaku()->whereKeyNot($x->id)->count() >= $batas) {
            return back()->with('galat', "Kuota pengguna workspace {$akar->name} sudah penuh. Minta pemiliknya menambah kuota.");
        }

        $catatan = null;
        DB::transaction(function () use ($u, $x, $akar, $tujuan, &$catatan) {
            $u->forceFill(['company_id' => $tujuan->id, 'audit_role' => null, 'ko_role' => null])->save();

            $peran = $x->peran;
            if ($peran === PeranWorkspace::AUDITI && PeranWorkspace::jumlahAuditi($tujuan->id, $u->id) >= User::MAKS_AUDITI) {
                $peran = PeranWorkspace::ANGGOTA;
                $catatan = 'Perusahaan ini sudah punya '.User::MAKS_AUDITI.' auditi aktif; peran Anda menunggu ditetapkan pemilik workspace.';
            }
            if ($peran && PeranWorkspace::modulAudit($akar)) PeranWorkspace::terapkan($u, $peran, $akar);

            $x->forceFill(['diterima_pada' => now(), 'diterima_oleh' => $u->id])->save();
        });
        $request->session()->forget('undangan.alamat');
        Hak::lupakan();
        ActivityLog::write('Terima undangan tim', $tujuan->name.' · '.$u->email, 'sistem');

        /* Muat ulang penuh: paket, menu, dan iklan berganti mengikuti workspace baru. */
        return MuatPenuh::dari(redirect()->route('dashboard')
            ->with('sukses', trim("Selamat bergabung di {$tujuan->name}. ".($catatan ?? ''))));
    }

    /** @return array{0: User, 1: Company} */
    private function pemilikWorkspace(Request $request): array
    {
        $u = $request->user();
        $c = $u->company;
        abort_unless($c && ! $c->demo && (int) $c->pemilik_user_id === (int) $u->id, 403, 'Hanya pemilik workspace yang dapat mengelola anggota tim.');

        return [$u, $c];
    }

    private function alasanTolak(User $u, Undangan $x): ?string
    {
        if (strtolower($u->email) !== strtolower($x->email)) {
            return "Undangan ini untuk {$x->email}. Masuk dengan akun beralamat itu untuk menerimanya.";
        }
        if ($u->isAdmin()) return 'Akun admin platform tidak bergabung ke workspace pelanggan.';
        if (in_array((int) $u->company_id, PeranWorkspace::lingkup($x->company), true)) return 'Anda sudah menjadi anggota workspace ini.';
        if ($u->company && ! $u->company->demo && (int) $u->company->pemilik_user_id === (int) $u->id) {
            return "Anda pemilik workspace {$u->company->name}. Pemilik tidak dapat pindah ke workspace lain.";
        }

        return null;
    }
}
