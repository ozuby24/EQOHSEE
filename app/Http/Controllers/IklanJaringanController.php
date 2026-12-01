<?php

namespace App\Http\Controllers;

use App\Support\Iklan\Jaringan;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** ads.txt dan klik item bersponsor jaringan iklan (PASANG Update 29). */
class IklanJaringanController extends Controller
{
    /**
     * /ads.txt — daftar penjual resmi inventaris iklan situs ini.
     *
     * Tanpanya AdSense memasang peringatan "Pendapatan berisiko" dan
     * sebagian pembeli iklan menolak menawar. Dibangkitkan dari kode
     * penerbit di pengaturan, bukan berkas statis, supaya mengganti kode di
     * Monetisasi → Pengaturan tidak menuntut siapa pun menyunting berkas di
     * server. 404 bila tidak ada isinya — termasuk server dedicated
     * pelanggan, yang memang tidak menjual iklan.
     */
    public function adsTxt(): Response
    {
        $isi = Jaringan::adsTxt();
        abort_if($isi === null, 404);

        return response($isi, 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /**
     * Klik item bersponsor Monetag: dihitung, lalu dialihkan ke Direct Link.
     *
     * Hanya untuk akun yang memang diperlihatkan iklannya, dan hanya tempat
     * yang dinyalakan admin; selain itu kembali ke dasbor. Tautan tujuannya
     * dibaca dari pengaturan saat diklik, tidak pernah dari parameter
     * permintaan — alamat ini tidak dapat dipakai sebagai pengalih terbuka.
     */
    public function klik(Request $request, string $tempat)
    {
        $tujuan = Jaringan::tautanMonetag($request->user(), $tempat);
        if ($tujuan === null) return redirect()->route('dashboard');

        Jaringan::catatKlik((int) $request->user()->id, $tempat);

        return redirect()->away($tujuan);
    }

    /**
     * Keadaan satu unit AdSense yang dilaporkan peramban (Update 34):
     * terisi, kosong, atau diblokir. Hanya dari akun yang memang
     * diperlihatkan iklan — yang lain diterima tanpa dihitung, supaya
     * beacon dari tab lama tidak berubah menjadi galat di konsol.
     */
    public function status(Request $request): Response
    {
        $data = $request->validate([
            'jenis'  => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys(Jaringan::UNIT))],
            'status' => ['required', 'string', \Illuminate\Validation\Rule::in(Jaringan::STATUS_UNIT)],
        ]);

        // Iklan uji pratinjau admin tidak ikut dihitung.
        if (Jaringan::bolehMelihat($request->user()) && ! Jaringan::pratinjauAdmin($request->user())) {
            Jaringan::catatUnit($data['jenis'], $data['status']);
        }

        return response()->noContent();
    }

    /** Nyalakan/matikan pratinjau iklan uji untuk admin ini (sesi saja). */
    public function pratinjau(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $nyala = ! $request->session()->get(Jaringan::PRATINJAU, false);
        $request->session()->put(Jaringan::PRATINJAU, $nyala);

        return back()->with('ok', $nyala
            ? 'Pratinjau iklan uji menyala untuk sesi admin ini: buka halaman modul (mis. Dashboard, Audit SMKP) — setiap unit menampilkan keadaannya. Iklan uji tidak dihitung dan tidak dibayar.'
            : 'Pratinjau iklan uji dimatikan.');
    }
}
