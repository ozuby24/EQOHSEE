<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{ActivityLog, Pengaturan};
use App\Support\Anggota\{AksesPaket, Hak};
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Administrasi › Monetisasi › Akses Modul per Paket (PASANG Update 56).
 *
 * Gratis: semua modul terkunci, dibuka sementara dengan menonton iklan.
 * Silver: modul yang dicentang di sini. Gold ke atas: semua modul.
 * Lihat App\Support\Anggota\AksesPaket.
 */
class AksesPaketController extends Controller
{
    public function index()
    {
        $silver = AksesPaket::silver();

        return Inertia::render('Admin/AksesPaket', [
            'judul'    => 'Akses Modul per Paket',
            'subjudul' => 'Modul yang terbuka untuk paket gratis, Silver, dan Gold',
            'modul'    => AksesPaket::daftar(),
            'silver'   => AksesPaket::silverBerlaku(),
            'silverDiatur' => $silver !== null,
            'iklan'    => AksesPaket::iklan(),
            'batas'    => [
                'menitMin' => AksesPaket::MENIT_MIN, 'menitMaks' => AksesPaket::MENIT_MAKS,
                'detikMin' => AksesPaket::DETIK_MIN, 'detikMaks' => AksesPaket::DETIK_MAKS,
            ],
            'cloud'    => Hak::cloud(),
            'tautan'   => ['iklan' => route('admin.iklan')],
        ]);
    }

    public function simpan(Request $request)
    {
        $data = $request->validate([
            'silver'   => ['present', 'array'],
            'silver.*' => ['string', 'max:60'],
            'iklan'    => ['nullable', 'boolean'],
            'menit'    => ['required', 'integer', 'min:'.AksesPaket::MENIT_MIN, 'max:'.AksesPaket::MENIT_MAKS],
            'detik'    => ['required', 'integer', 'min:'.AksesPaket::DETIK_MIN, 'max:'.AksesPaket::DETIK_MAKS],
        ]);

        $tidakDikenal = array_diff($data['silver'], AksesPaket::semuaModul());
        if ($tidakDikenal !== []) {
            return back()->withErrors(['silver' => 'Ada modul yang tidak dikenal: '.implode(', ', $tidakDikenal)]);
        }

        AksesPaket::simpanSilver($data['silver']);
        Pengaturan::simpan([
            AksesPaket::KUNCI_IKLAN_AKTIF => $request->boolean('iklan') ? '1' : '0',
            AksesPaket::KUNCI_IKLAN_MENIT => (string) $data['menit'],
            AksesPaket::KUNCI_IKLAN_DETIK => (string) $data['detik'],
        ]);
        Hak::lupakan();

        ActivityLog::write('Ubah akses modul per paket',
            'Silver '.count(AksesPaket::silverBerlaku()).' modul · buka dengan iklan '
            .($request->boolean('iklan') ? "menyala ({$data['detik']} detik, {$data['menit']} menit)" : 'mati'),
            'sistem');

        return back()->with('ok', 'Akses modul per paket disimpan.');
    }
}
