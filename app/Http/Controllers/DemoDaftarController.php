<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Demo\Tautan;
use App\Support\Anggota\Katalog;
use App\Support\{AturanSandi, Menu};
use App\Support\Demo\AkunDemo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\{Rule, Rules};
use Inertia\Inertia;

/**
 * Halaman pendaftaran akun demo (PASANG Update 52) — terbuka tanpa masuk,
 * dijaga token acak 48 karakter pada alamatnya. Sekali pakai.
 *
 * Tautan yang tidak dikenal, sudah dipakai, dicabut, atau kedaluwarsa
 * dijawab dengan halaman yang SAMA: siapa pun yang mencoba-coba alamat
 * tidak belajar apa pun dari bedanya.
 */
class DemoDaftarController extends Controller
{
    public function lihat(Request $request, string $token)
    {
        $t = Tautan::dariToken($token);

        if (! $t || ! $t->berlaku()) {
            return Inertia::render('Demo/Daftar', ['berlaku' => false])->toResponse($request)->setStatusCode(410);
        }

        return Inertia::render('Demo/Daftar', [
            'berlaku'      => true,
            'masuk'        => (bool) $request->user(),
            'lamaHari'     => (int) $t->lama_hari,
            'tautanSampai' => AkunDemo::tanggal($t->kedaluwarsa_pada),
            'bidang'       => AkunDemo::BIDANG_USAHA,
            'modul'        => self::modul(),
            'sandiMinimal' => AturanSandi::MINIMAL,
            'kirimKe'      => route('demo.daftar.simpan', $token),
        ]);
    }

    public function simpan(Request $request, string $token)
    {
        $t = Tautan::dariToken($token);
        abort_unless($t && $t->berlaku(), 410, 'Tautan pendaftaran demo ini sudah tidak berlaku.');

        // Akun yang sedang masuk tidak boleh ditimpa sesinya tanpa sadar.
        if ($request->user()) {
            return back()->withErrors(['email' => 'Keluar dari akun Anda lebih dulu, lalu buka tautan ini lagi.']);
        }

        $data = $request->validate([
            'nama_perusahaan'  => ['required', 'string', 'max:150'],
            'bidang_usaha'     => ['required', 'string', Rule::in(AkunDemo::BIDANG_USAHA)],
            'nama_pic'         => ['required', 'string', 'max:150'],
            'jabatan'          => ['required', 'string', 'max:100'],
            'email'            => ['required', 'string', 'lowercase', 'email', 'max:150', 'unique:users,email'],
            'kontak'           => ['required', 'string', 'max:30', 'regex:/^[0-9+()\-\s.]{6,30}$/'],
            'modul_diminati'   => ['required', 'array', 'min:1'],
            'modul_diminati.*' => ['string', Rule::in(array_keys(self::modul()))],
            'kebutuhan'        => ['nullable', 'string', 'max:2000'],
            'password'         => ['required', 'confirmed', Rules\Password::defaults()],
        ], AturanSandi::pesan() + [
            'email.unique'        => 'Surel ini sudah terdaftar. Pakai surel lain, atau masuk dengan akun yang ada.',
            'kontak.regex'        => 'Nomor kontak hanya boleh berisi angka, spasi, dan tanda + ( ) -.',
            'modul_diminati.required' => 'Pilih minimal satu modul yang ingin dicoba.',
            'modul_diminati.min'  => 'Pilih minimal satu modul yang ingin dicoba.',
        ]);

        $akun = AkunDemo::daftar($t, $data);
        abort_unless($akun, 410, 'Tautan pendaftaran demo ini baru saja dipakai atau sudah tidak berlaku.');

        Auth::loginUsingId($akun->user_id);
        $request->session()->regenerate();

        ActivityLog::write('Daftar akun demo', $akun->nama_perusahaan.' · '.$akun->email, 'sistem');

        /* Data contoh dimuat SESUDAH tanggapan terkirim: pemuatannya
           mengisi puluhan tabel, dan prospek tidak perlu menatap tombol
           yang berputar selama itu. Modulnya terisi dalam hitungan detik. */
        if (config('demo.isi_contoh')) {
            \Illuminate\Support\defer(fn () => AkunDemo::isiContoh($akun->fresh()));
        }

        return \App\Support\MuatPenuh::dari(redirect()->route('dashboard')->with('ok',
            'Selamat datang di EQOHSEE. Akun demo Anda berlaku sampai '.AkunDemo::tanggal($akun->berakhir_pada).'.'));
    }

    /** Modul yang dapat dipilih sebagai minat: kunci menu → nama tampilan. @return array<string,string> */
    public static function modul(): array
    {
        $menu = Menu::all();
        $hasil = [];
        foreach (array_keys(Katalog::MODUL_MENU) as $k) {
            if (isset($menu[$k]['label'])) $hasil[$k] = $menu[$k]['label'];
        }
        $hasil['lms'] = $menu['lms']['label'] ?? 'Learning Center';

        return $hasil;
    }
}
