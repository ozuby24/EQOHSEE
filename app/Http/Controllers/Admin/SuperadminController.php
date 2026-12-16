<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\{Keamanan, Superadmin};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Daftar superadmin (keamanan Tahap 0).
 *
 * Akar (App\Support\Superadmin::AKAR) hanya dapat diubah lewat kode.
 * Superadmin lain diangkat dan dicabut di sini, hanya oleh superadmin,
 * dan mengangkat menuntut sandi diketik ulang (password.confirm di rute).
 *
 * Yang diangkat harus sudah punya akun AKTIF dengan surel TERVERIFIKASI:
 * mengangkat alamat yang belum punya akun berarti siapa pun yang lebih
 * dulu membuat akun dengan alamat itu ikut menjadi superadmin.
 */
class SuperadminController extends Controller
{
    public function index()
    {
        $akun = User::query()->whereIn('email', Superadmin::daftar())->get()->keyBy(fn ($u) => mb_strtolower($u->email));

        $baris = array_map(function (string $email) use ($akun) {
            $u = $akun->get($email);

            return [
                'email'      => $email,
                'akar'       => Superadmin::akarKah($email),
                'adaAkun'    => $u !== null,
                'nama'       => $u?->name,
                'admin'      => (bool) $u?->is_admin,
                'aktif'      => (bool) $u?->active,
                'terverifikasi' => (bool) $u?->hasVerifiedEmail(),
                'duaFaktor'  => $u?->dua_faktor_aktif_at !== null,
                'berlaku'    => Superadmin::adalah($u),
            ];
        }, Superadmin::daftar());

        return Inertia::render('Admin/Superadmin', [
            'judul'    => 'Superadmin',
            'subjudul' => 'Yang boleh mengangkat admin, membuka Keamanan dan Backup',
            'baris'    => $baris,
            'tautan'   => [
                'tambah' => route('admin.superadmin.tambah'),
                'cabut'  => route('admin.superadmin.cabut'),
                'users'  => route('admin.users.index'),
            ],
        ]);
    }

    public function tambah(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $email = mb_strtolower(trim($data['email']));

        $u = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $u || ! $u->active || ! $u->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email' => 'Alamat ini harus sudah punya akun aktif dengan surel terverifikasi sebelum diangkat.',
            ]);
        }

        if (! $u->is_admin) {
            $u->forceFill(['is_admin' => true])->save();
        }

        Superadmin::tambah($email);
        Keamanan::catat('Superadmin diangkat', $email);

        return back()->with('ok', $email.' sekarang superadmin.');
    }

    public function cabut(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $email = mb_strtolower(trim($data['email']));

        if (Superadmin::akarKah($email)) {
            throw ValidationException::withMessages(['email' => 'Superadmin akar hanya dapat diubah lewat kode.']);
        }

        if (! Superadmin::cabut($email)) {
            throw ValidationException::withMessages(['email' => 'Alamat ini bukan superadmin tambahan.']);
        }

        Keamanan::catat('Superadmin dicabut', $email);

        return back()->with('ok', $email.' tidak lagi superadmin (tetap administrator).');
    }
}
