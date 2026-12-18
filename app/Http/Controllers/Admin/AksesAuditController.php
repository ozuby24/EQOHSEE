<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{ActivityLog, AksesAudit, Company, User};
use App\Support\{ImporAksesAudit, Perusahaan};
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Pusat Kendali → Aturan Akses Audit (port DBEST #16, khusus administrator).
 *
 * Per perusahaan: AUDITOR (akun yang boleh mengaudit perusahaan itu di Audit
 * SMKP dan Audit Lingkungan) dan PENGUNGGAH DATA (akun perusahaan yang
 * mengunggah bukti dan menjawab temuan/RTP). Administrator tetap mengaudit
 * semua perusahaan. Aturan independensi: satu akun tidak boleh menjadi
 * auditor sekaligus pengunggah perusahaan yang sama.
 */
class AksesAuditController extends Controller
{
    public function index(Request $request)
    {
        $lihat = Perusahaan::terpilih($request->user());
        $perusahaan = Company::query()
            ->when($lihat, fn ($q) => $q->where(fn ($w) => $w->whereKey($lihat)->orWhere('parent_id', $lihat)))
            ->orderBy('name')->get(['id', 'name', 'code', 'parent_id', 'kategori']);

        $tugas = AksesAudit::with('user:id,name,email,company_id,audit_role,is_admin')->whereIn('company_id', $perusahaan->pluck('id'))
            ->orderBy('id')->get()->groupBy('company_id');

        $baris = $perusahaan->map(function (Company $c) use ($tugas) {
            $t = $tugas->get($c->id, collect());
            $orang = fn (string $peran) => $t->where('peran', $peran)->filter->user->map(fn (AksesAudit $a) => [
                'id' => $a->id, 'nama' => $a->user->name, 'email' => $a->user->email,
            ])->values()->all();

            return [
                'id' => $c->id, 'nama' => $c->name, 'kode' => (string) $c->code, 'induk' => !$c->parent_id,
                'auditor' => $orang(AksesAudit::AUDITOR), 'pengunggah' => $orang(AksesAudit::PENGUNGGAH),
            ];
        })->sortBy(fn ($b) => [($b['auditor'] || $b['pengunggah']) ? 0 : 1, mb_strtolower($b['nama'])])->values();

        return Inertia::render('Admin/AksesAudit', [
            'judul'  => 'Aturan Akses Audit',
            'baris'  => $baris,
            'peran'  => AksesAudit::PERAN,
            'akun'   => User::query()->where('is_admin', false)->where(fn ($w) => $w->where('active', true)->orWhereNull('active'))->orderBy('name')
                ->get(['id', 'name', 'email', 'company_id', 'audit_role'])
                ->map(fn (User $u) => ['id' => $u->id, 'nama' => $u->name, 'email' => $u->email, 'auditor' => $u->bisaAudit()])->values(),
            /* Impor akun massal (port DBEST #24): pratinjau atau hasil terakhir. */
            'impor'  => session('impor_akses'),
            'maksAuditi' => User::MAKS_AUDITI,
        ]);
    }

    public function simpan(Request $request)
    {
        $d = $request->validate([
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')],
            'user_id'    => ['required', 'integer', Rule::exists('users', 'id')],
            'peran'      => ['required', Rule::in(array_keys(AksesAudit::PERAN))],
        ]);

        $u = User::findOrFail($d['user_id']);
        $lain = AksesAudit::where('company_id', $d['company_id'])->where('user_id', $u->id)->first();
        if ($lain && $lain->peran !== $d['peran']) {
            return back()->withErrors(['user_id' => 'Aturan independensi: '.$u->name.' sudah menjadi '
                .mb_strtolower(AksesAudit::PERAN[$lain->peran]).' perusahaan ini — satu akun tidak boleh menjadi auditor sekaligus pengunggah perusahaan yang sama.']);
        }
        if ($d['peran'] === AksesAudit::AUDITOR && !$u->bisaAudit()) {
            return back()->withErrors(['user_id' => $u->name.' belum berperan auditor. Ubah Peran Audit-nya di Kelola Pengguna lebih dulu.']);
        }

        AksesAudit::updateOrCreate(['company_id' => $d['company_id'], 'user_id' => $u->id], ['peran' => $d['peran'], 'dibuat_oleh' => $request->user()->id]);
        $pt = Company::find($d['company_id'])?->name;
        ActivityLog::write('Tetapkan akses audit', $u->name.' · '.AksesAudit::PERAN[$d['peran']].' · '.$pt, 'admin');

        return back()->with('ok', $u->name.' ditetapkan sebagai '.mb_strtolower(AksesAudit::PERAN[$d['peran']]).' '.$pt.'.');
    }

    public function hapus(Request $request, AksesAudit $akses)
    {
        $akses->load('user', 'company');
        ActivityLog::write('Cabut akses audit', ($akses->user?->name ?? '').' · '.($akses->company?->name ?? ''), 'admin');
        $akses->delete();

        return back()->with('ok', 'Penugasan dicabut.');
    }

    /**
     * Impor akun massal dari daftar tempel (port DBEST #24, lihat
     * ImporAksesAudit). Langkah "pratinjau" tidak menulis apa pun; langkah
     * "jalankan" membuat akun baru (bukan administrator) dan menetapkan
     * penugasannya. Akun yang sudah ada tidak diubah.
     */
    public function impor(Request $request)
    {
        $d = $request->validate([
            'daftar'  => ['required', 'string', 'max:'.ImporAksesAudit::MAKS_TEKS],
            'peta'    => ['nullable', 'array'],
            'peta.*'  => ['nullable', 'integer'],
            'langkah' => ['required', Rule::in(['pratinjau', 'jalankan'])],
            'sandi'   => ['nullable', 'string', 'max:100'],
        ], [
            'daftar.required' => 'Tempelkan daftar perusahaan, peran, dan e-mail.',
            'daftar.max'      => 'Daftar paling panjang '.number_format(ImporAksesAudit::MAKS_TEKS, 0, ',', '.').' karakter.',
        ]);

        $peta = array_map(fn ($v) => $v === null ? null : (int) $v, (array) ($d['peta'] ?? []));
        $r = $this->rencanaImpor($request, $d['daftar'], $peta);
        $balik = fn (array $isi) => redirect()->route('admin.akses-audit')->with('impor_akses', $isi);

        if (!$r['baris']) {
            return back()->withErrors(['daftar' => 'Tidak ada alamat e-mail yang terbaca pada daftar.']);
        }
        if ($d['langkah'] === 'pratinjau') {
            return $balik($r + ['tahap' => 'pratinjau']);
        }

        $baru = array_filter($r['baris'], fn ($b) => $b['status'] === 'buat');
        $sandi = (string) ($d['sandi'] ?? '');
        if ($baru && mb_strlen($sandi) < 8) {
            return $balik($r + ['tahap' => 'pratinjau'])
                ->withErrors(['sandi' => count($baru).' akun akan dibuat: isi kata sandi awal paling sedikit 8 karakter.']);
        }

        $n = ['dibuat' => 0, 'ditetapkan' => 0, 'sudah' => 0, 'dilewati' => 0];
        $hasil = [];
        DB::transaction(function () use ($r, $sandi, $request, &$n, &$hasil) {
            $dibuat = [];
            foreach ($r['baris'] as $b) {
                if (!in_array($b['status'], ['buat', 'tetapkan'], true)) {
                    $n[$b['status'] === 'sudah' ? 'sudah' : 'dilewati']++;
                    $hasil[] = $b;
                    continue;
                }
                $u = User::whereRaw('LOWER(email) = ?', [$b['email']])->first();
                if (!$u) {
                    $u = User::create([
                        'name'       => ImporAksesAudit::namaDariEmail($b['email']),
                        'email'      => $b['email'],
                        'password'   => $sandi,
                        'is_admin'   => false,
                        'audit_role' => $b['peran'] === AksesAudit::AUDITOR ? User::ROLE_AUDITOR : User::ROLE_AUDITI,
                        'company_id' => $b['peran'] === AksesAudit::AUDITOR ? null : $b['kunci'],
                        'active'     => true,
                    ]);
                    // Jejak yang sama dengan Kelola Pengguna, supaya Perisai Akun mengenali asal akunnya.
                    ActivityLog::write('Buat pengguna', $u->name.' ('.$u->email.')');
                    $dibuat[$b['email']] = true;
                    $n['dibuat']++;
                }
                AksesAudit::firstOrCreate(['company_id' => $b['kunci'], 'user_id' => $u->id],
                    ['peran' => $b['peran'], 'dibuat_oleh' => $request->user()->id]);
                $n['ditetapkan']++;
                $b['ket'] = (isset($dibuat[$b['email']]) ? 'Akun baru dibuat, ' : 'Akun sudah ada dan tidak diubah, ')
                    .'ditetapkan sebagai '.mb_strtolower(AksesAudit::PERAN[$b['peran']]).'.';
                $b['status'] = 'selesai';
                $hasil[] = $b;
            }
        });

        ActivityLog::write('Impor akses audit', sprintf('%d akun dibuat, %d penugasan, %d sudah ada, %d dilewati',
            $n['dibuat'], $n['ditetapkan'], $n['sudah'], $n['dilewati']), 'admin');
        $pesan = $n['dibuat'].' akun baru dibuat, '.$n['ditetapkan'].' penugasan ditetapkan'
            .($n['sudah'] ? ', '.$n['sudah'].' sudah ditetapkan sebelumnya' : '')
            .($n['dilewati'] ? ', '.$n['dilewati'].' dilewati (lihat rincian)' : '').'.';

        return $balik(['tahap' => 'hasil', 'baris' => $hasil, 'jumlah' => $n, 'kelompok' => [], 'daftar' => ''])
            ->with('ok', 'Impor selesai: '.$pesan);
    }

    /**
     * Rencana impor tanpa menulis apa pun: tiap entri mendapat perusahaan
     * tujuan (pilihan admin, atau hasil pencocokan bila tepat satu), keadaan
     * akunnya, dan status: buat (akun baru dan penugasan), tetapkan (akun
     * ada), sudah (penugasan sudah ada), lewati (dengan alasan).
     *
     * @param array<string,?int> $peta kunci label => company_id pilihan admin
     */
    private function rencanaImpor(Request $request, string $teks, array $peta): array
    {
        $lihat = Perusahaan::terpilih($request->user());
        $pt = Company::query()
            ->when($lihat, fn ($q) => $q->where(fn ($w) => $w->whereKey($lihat)->orWhere('parent_id', $lihat)))
            ->orderBy('name')->get(['id', 'name', 'code']);
        $daftar = $pt->map(fn (Company $c) => ['kunci' => (int) $c->id, 'nama' => (string) $c->name, 'kode' => (string) $c->code])->all();
        $nama = array_column($daftar, 'nama', 'kunci');
        $entri = ImporAksesAudit::urai($teks);

        $akun = [];
        foreach (array_chunk(array_values(array_unique(array_column($entri, 'email'))), 100) as $potong) {
            foreach (User::whereIn(DB::raw('LOWER(email)'), $potong)->get(['id', 'name', 'email', 'is_admin', 'audit_role', 'company_id']) as $u) {
                $akun[mb_strtolower($u->email)] = $u;
            }
        }
        // Penugasan yang sudah ada dan yang direncanakan impor ini: [company][email] => peran.
        $tugas = [];
        if ($akun) {
            $emailDari = [];
            foreach ($akun as $e => $u) $emailDari[(int) $u->id] = $e;
            foreach (AksesAudit::whereIn('user_id', array_keys($emailDari))->get(['company_id', 'user_id', 'peran']) as $t) {
                $tugas[(int) $t->company_id][$emailDari[(int) $t->user_id]] = $t->peran;
            }
        }
        // Kuota auditi aktif per perusahaan (User::MAKS_AUDITI), ditambah akun auditi yang akan dibuat.
        $auditi = User::where('is_admin', false)->where('audit_role', User::ROLE_AUDITI)->where('active', true)
            ->whereNotNull('company_id')->selectRaw('company_id, COUNT(*) AS n')->groupBy('company_id')
            ->pluck('n', 'company_id')->map(fn ($n) => (int) $n)->all();
        // Akun baru yang direncanakan: email => peran pertamanya.
        $rencana = [];

        $kelompok = [];
        $baris = [];
        foreach ($entri as $x) {
            $kl = ImporAksesAudit::kunciLabel($x['label']);
            if (!isset($kelompok[$kl])) {
                $calon = $x['label'] !== '' ? ImporAksesAudit::cocokkan($x['label'], $daftar) : [];
                if (array_key_exists($kl, $peta)) {
                    $pilih = $peta[$kl] !== null && isset($nama[$peta[$kl]]) ? $peta[$kl] : null;
                } else {
                    $pilih = count($calon) === 1 ? $calon[0] : null;
                }
                $kelompok[$kl] = ['kunci' => $kl, 'label' => $x['label'], 'calon' => $calon, 'pilih' => $pilih, 'jumlah' => 0];
            }
            $kelompok[$kl]['jumlah']++;
            $kunci = $kelompok[$kl]['pilih'];
            $u = $akun[$x['email']] ?? null;
            $b = ['email' => $x['email'], 'peran' => $x['peran'], 'label' => $x['label'], 'kl' => $kl, 'kunci' => $kunci,
                  'pt' => $kunci !== null ? $nama[$kunci] : '', 'akun' => $u?->name];
            $labelPeran = $x['peran'] ? mb_strtolower(AksesAudit::PERAN[$x['peran']]) : '';
            $lain = $kunci !== null ? ($tugas[$kunci][$x['email']] ?? null) : null;
            $auditorKah = $u ? $u->bisaAudit() : (($rencana[$x['email']] ?? $x['peran']) === AksesAudit::AUDITOR);

            if ($x['galat'] !== null) {
                $b += ['status' => 'lewati', 'ket' => $x['galat']];
            } elseif ($kunci === null) {
                $b += ['status' => 'lewati', 'ket' => 'Perusahaan "'.$x['label'].'" '.($kelompok[$kl]['calon'] ? 'belum dipilih karena lebih dari satu yang cocok.' : 'tidak dikenali. Pilih perusahaannya.')];
            } elseif ($u && $u->is_admin) {
                $b += ['status' => 'lewati', 'ket' => 'Akun administrator sudah dapat mengaudit semua perusahaan dan tidak perlu ditugaskan.'];
            } elseif ($lain === $x['peran']) {
                $b += ['status' => 'sudah', 'ket' => 'Sudah menjadi '.$labelPeran.' perusahaan ini.'];
            } elseif ($lain !== null) {
                $b += ['status' => 'lewati', 'ket' => 'Aturan independensi: akun ini sudah menjadi '.mb_strtolower(AksesAudit::PERAN[$lain]).' '.$nama[$kunci].'. Satu akun tidak boleh menjadi auditor sekaligus pengunggah perusahaan yang sama.'];
            } elseif ($x['peran'] === AksesAudit::AUDITOR && !$auditorKah) {
                $b += ['status' => 'lewati', 'ket' => 'Akun ini belum berperan auditor. Ubah Peran Audit-nya di Kelola Pengguna lebih dulu.'];
            } elseif (!$u && !isset($rencana[$x['email']]) && $x['peran'] === AksesAudit::PENGUNGGAH && ($auditi[$kunci] ?? 0) >= User::MAKS_AUDITI) {
                $b += ['status' => 'lewati', 'ket' => $nama[$kunci].' sudah memiliki '.User::MAKS_AUDITI.' akun auditi aktif, batasnya per IUP/PJP. Akun auditi baru tidak dibuat.'];
            } else {
                $tugas[$kunci][$x['email']] = $x['peran'];
                if ($u || isset($rencana[$x['email']])) {
                    $b += ['status' => 'tetapkan', 'ket' => ($u ? 'Akun sudah ada dan tidak diubah' : 'Akun dibuat dari baris sebelumnya').', ditetapkan sebagai '.$labelPeran.'.'];
                } else {
                    $rencana[$x['email']] = $x['peran'];
                    if ($x['peran'] === AksesAudit::PENGUNGGAH) $auditi[$kunci] = ($auditi[$kunci] ?? 0) + 1;
                    $b += ['status' => 'buat', 'ket' => 'Akun baru "'.ImporAksesAudit::namaDariEmail($x['email']).'" ('
                        .($x['peran'] === AksesAudit::AUDITOR ? 'auditor' : 'auditi '.$nama[$kunci]).'), ditetapkan sebagai '.$labelPeran.'.'];
                }
            }
            $baris[] = $b;
        }

        return [
            'daftar'   => $teks,
            'kelompok' => array_values($kelompok),
            'baris'    => $baris,
            'perusahaan' => array_map(fn ($p) => ['id' => $p['kunci'], 'nama' => $p['nama']], $daftar),
        ];
    }
}
