<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Perisai\{Analisa, Karantina};
use App\Support\Superadmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Perisai Akun (Update 88): karantina akun tidak dikenal dan analisa asalnya.
 *
 * Hanya superadmin (can:superadmin di rute). Akun superadmin tidak pernah
 * tampil, tidak dapat dianalisa dari sini, dan tidak dapat dikarantina.
 */
class PerisaiController extends Controller
{
    public function index(Request $request)
    {
        $cari = trim((string) $request->query('cari', ''));
        $super = Superadmin::daftar() ?: [''];

        $hasilCari = $cari === '' ? [] : User::query()
            ->whereNotIn(DB::raw('LOWER(email)'), $super)
            ->where(fn ($q) => $q->where('name', 'like', "%{$cari}%")->orWhere('email', 'like', "%{$cari}%"))
            ->orderBy('name')->limit(50)->get()
            ->map(fn (User $u) => $this->ringkas($u))->all();

        $karantina = User::query()->whereNotNull('karantina_at')->latest('karantina_at')->get()
            ->map(fn (User $u) => $this->ringkas($u) + [
                'alasan' => $u->karantina_alasan,
                'oleh'   => $u->karantina_oleh,
                'sejak'  => $u->karantina_at?->toIso8601String(),
            ])->all();

        return Inertia::render('Admin/Perisai/Index', [
            'judul'     => 'Perisai Akun',
            'subjudul'  => 'Akun yang patut ditinjau, analisa asalnya, dan karantina',
            'cari'      => $cari,
            'hasilCari' => $hasilCari,
            'curiga'    => Analisa::mencurigakan()->all(),
            'karantina' => $karantina,
            'tautan'    => ['index' => route('admin.perisai')],
        ]);
    }

    public function analisa(User $user)
    {
        abort_if($user->isSuperadmin(), 404);

        return Inertia::render('Admin/Perisai/Analisa', [
            'judul'    => 'Analisa Akun',
            'subjudul' => $user->name.' · '.$user->email,
            'akun'     => $this->ringkas($user) + [
                'dibuat'        => $user->created_at?->toIso8601String(),
                'masukTerakhir' => $user->masuk_terakhir_at?->toIso8601String(),
                'terverifikasi' => $user->hasVerifiedEmail(),
                'karantina'     => Karantina::aktif($user) ? [
                    'sejak'  => $user->karantina_at?->toIso8601String(),
                    'alasan' => $user->karantina_alasan,
                    'oleh'   => $user->karantina_oleh,
                ] : null,
            ],
            'hasil'    => Analisa::akun($user),
            /* Sandi sesudah karantina dilepas — sekali tampil, dari sesi. */
            'sandiBaru' => session('sandi_baru'),
            'tautan'   => [
                'kembali'   => route('admin.perisai'),
                'karantina' => route('admin.perisai.karantina', $user),
                'lepas'     => route('admin.perisai.lepas', $user),
            ],
        ]);
    }

    public function karantina(Request $request, User $user)
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'min:5', 'max:480']], [
            'alasan.required' => 'Tuliskan alasan karantina, misalnya "akun tidak dikenal, daftar sendiri".',
            'alasan.min'      => 'Alasan karantina minimal 5 karakter.',
        ]);

        if ($galat = Karantina::karantinakan($user, $data['alasan'], $request->user())) {
            return back()->withErrors(['alasan' => $galat]);
        }

        return back()->with('sukses', $user->email.' dikarantina dan tidak dapat masuk lagi sampai dilepas superadmin.');
    }

    public function lepas(Request $request, User $user)
    {
        [$galat, $sandi] = Karantina::lepas($user, $request->user());

        if ($galat) return back()->withErrors(['alasan' => $galat]);

        /* Sandi baru ditumpangkan lewat sesi sekali pakai, tidak lewat URL. */
        return back()->with('sandi_baru', ['untuk' => $user->email, 'sandi' => $sandi]);
    }

    /** @return array<string,mixed> */
    private function ringkas(User $u): array
    {
        return [
            'id'        => $u->id,
            'nama'      => $u->name,
            'email'     => $u->email,
            'admin'     => (bool) $u->is_admin,
            'aktif'     => (bool) ($u->active ?? true),
            'karantina' => $u->karantina_at !== null,
            'analisa'   => route('admin.perisai.analisa', $u),
        ];
    }
}
