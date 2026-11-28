<?php

namespace App\Http\Controllers\Anggota;

use App\Http\Controllers\Controller;
use App\Support\Anggota\{Hak, Workspace};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Membuat workspace Cloud + uji coba Gold sekali per akun (FSD §5.1, K-08). */
class WorkspaceController extends Controller
{
    public function baru(Request $request)
    {
        if (! Hak::cloud()) {
            return redirect('/dashboard')->with('galat', 'Workspace Cloud tidak tersedia di server dedicated ini.');
        }

        if ($alih = $this->sudahPunya($request)) return $alih;

        return Inertia::render('Workspace/Baru', [
            'judul'    => 'Buat workspace',
            'subjudul' => 'Perusahaan Anda sendiri di EQOHSEE Cloud',
            'ujiCoba'  => ['pernah' => Workspace::pernahUjiCoba($request->user()), 'hari' => (int) config('anggota.uji_coba_hari', 14)],
            'tautan'   => ['simpan' => route('workspace.simpan'), 'harga' => route('harga')],
        ]);
    }

    public function simpan(Request $request)
    {
        abort_unless(Hak::cloud(), 404);
        if ($alih = $this->sudahPunya($request)) return $alih;

        $data = $request->validate([
            'nama'      => ['required', 'string', 'min:3', 'max:150'],
            'izin'      => ['required', Rule::in(['IUP', 'IUJP'])],
            'komoditas' => ['nullable', 'string', 'max:60'],
            'lokasi'    => ['nullable', 'string', 'max:150'],
        ], [], ['nama' => 'nama perusahaan', 'izin' => 'jenis izin']);

        $u = $request->user();
        $sudahUji = Workspace::pernahUjiCoba($u);
        $c = Workspace::buat($u, $data);

        $pesan = $sudahUji
            ? "Workspace {$c->name} dibuat. Pilih paket untuk membuka modulnya."
            : "Workspace {$c->name} dibuat. Uji coba Gold ".config('anggota.uji_coba_hari', 14).' hari aktif — tanpa kartu, tanpa tagihan.';

        return redirect()->route('langganan')->with('sukses', $pesan);
    }

    private function sudahPunya(Request $request)
    {
        $u = $request->user();

        if ($u->isAdmin()) {
            return redirect('/dashboard')->with('galat', 'Akun admin platform sudah memiliki seluruh hak — tidak memerlukan workspace.');
        }

        if ($u->company && ! $u->company->demo) {
            return redirect()->route('langganan')->with('galat', "Akun ini sudah berada di workspace {$u->company->name}.");
        }

        return null;
    }
}
