<?php

namespace App\Http\Controllers\Anggota;

use App\Http\Controllers\Controller;
use App\Models\Iklan\{Kampanye, Prospek};
use App\Support\Iklan\Pembuka;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, DB};

/** Beacon iklan pembuka modul — hanya menaikkan statistik agregat harian. */
class IklanPembukaController extends Controller
{
    public function beacon(Request $request, string $token, string $peristiwa)
    {
        $u = $request->user();
        $data = $u ? Pembuka::baca($token, (int) $u->id) : null;

        if ($data) Pembuka::catat($token, $data, $peristiwa);

        // Selalu 204: beacon tidak pernah memberi tahu apakah tokennya sah.
        return response()->noContent();
    }

    /**
     * "Minta penawaran" (CPL): kontak yang diketik pengguna sendiri, dengan
     * persetujuan eksplisit, diteruskan ke pengiklan kampanye itu. Satu
     * prospek per tayangan iklan.
     */
    public function prospek(Request $request, string $token)
    {
        $u = $request->user();
        $data = $u ? Pembuka::baca($token, (int) $u->id, 30) : null;
        $k = $data ? Kampanye::query()->find($data['kampanye']) : null;

        if (! $k || ! $k->terima_prospek || ! $k->pengiklan_id) {
            return response()->json(['message' => 'Penawaran ini sudah tidak tersedia.'], 410);
        }

        $isi = $request->validate([
            'nama'       => ['required', 'string', 'max:150'],
            'perusahaan' => ['nullable', 'string', 'max:150'],
            'jabatan'    => ['nullable', 'string', 'max:100'],
            'surel'      => ['nullable', 'email', 'max:150', 'required_without:telepon'],
            'telepon'    => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\-\s]{6,40}$/', 'required_without:surel'],
            'pesan'      => ['nullable', 'string', 'max:1000'],
            'setuju'     => ['accepted'],
        ], [
            'setuju.accepted' => 'Centang persetujuan agar kontak Anda boleh diteruskan ke pengiklan.',
            'surel.required_without' => 'Isi surel atau nomor telepon.',
            'telepon.required_without' => 'Isi surel atau nomor telepon.',
        ]);

        if (! Cache::add('iklan-prospek:'.hash('sha256', $token), 1, now()->addMinutes(31))) {
            return response()->json(['message' => 'Permintaan penawaran untuk iklan ini sudah terkirim.'], 409);
        }

        Prospek::create(collect($isi)->except('setuju')->all() + [
            'kampanye_id' => $k->id, 'modul' => substr($data['modul'], 0, 40), 'setuju_pada' => now(),
        ]);
        Pembuka::hitungProspek($k->id, $data['modul']);

        $nama = DB::table('iklan_pengiklan')->where('id', $k->pengiklan_id)->value('nama');

        return response()->json(['message' => "Terima kasih — {$nama} akan menghubungi Anda."]);
    }
}
