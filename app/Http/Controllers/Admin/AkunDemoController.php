<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\DemoDaftarController;
use App\Models\ActivityLog;
use App\Models\Demo\{Akun, Tautan};
use App\Support\Demo\AkunDemo;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Admin → Akun Demo (PASANG Update 52): buat tautan pendaftaran sekali
 * pakai, cabut yang belum dipakai, dan lihat prospek yang sudah mendaftar
 * beserta sisa masa akunnya.
 *
 * Alamat lengkap tautan hanya diperlihatkan SEKALI, sesaat sesudah dibuat
 * (pesan kilat sesi): basis data hanya menyimpan sidiknya, jadi tautan
 * yang hilang tidak dapat dipulihkan — cabut dan buat yang baru.
 */
class AkunDemoController extends Controller
{
    public function index(Request $request)
    {
        $modul = DemoDaftarController::modul();

        return Inertia::render('Admin/AkunDemo', [
            'judul'    => 'Akun Demo',
            'subjudul' => 'Tautan pendaftaran sekali pakai: berlaku '.config('demo.tautan_jam').' jam, akun aktif '.config('demo.lama_hari').' hari dengan semua modul',
            'tautanBaru' => $request->session()->get('demo.tautanBaru'),
            'aturan' => [
                'tautanJam' => (int) config('demo.tautan_jam'),
                'lamaHari'  => (int) config('demo.lama_hari'),
                'simpanHari' => (int) config('demo.simpan_hari'),
                'isiContoh' => (bool) config('demo.isi_contoh'),
            ],
            'tautan' => Tautan::query()->with(['pembuat:id,name', 'akun:id,tautan_id,nama_perusahaan,nama_pic'])
                ->latest('id')->limit(50)->get()->map(fn (Tautan $t) => [
                    'id' => $t->id,
                    'catatan' => $t->catatan,
                    'status' => $t->status(),
                    'dibuat' => AkunDemo::tanggal($t->created_at),
                    'oleh' => $t->pembuat?->name,
                    'sampai' => AkunDemo::tanggal($t->kedaluwarsa_pada),
                    'dipakai' => $t->dipakai_pada ? AkunDemo::tanggal($t->dipakai_pada) : null,
                    'pendaftar' => $t->akun ? $t->akun->nama_pic.' · '.$t->akun->nama_perusahaan : null,
                    'tautanCabut' => $t->status() === 'aktif' ? route('admin.demo.cabut', $t->id) : null,
                ])->values(),
            'akun' => Akun::query()->latest('id')->limit(100)->get()->map(fn (Akun $a) => [
                'id' => $a->id,
                'perusahaan' => $a->nama_perusahaan,
                'bidang' => $a->bidang_usaha,
                'pic' => $a->nama_pic,
                'jabatan' => $a->jabatan,
                'email' => $a->email,
                'kontak' => $a->kontak,
                'modul' => collect($a->modul_diminati ?? [])->map(fn ($k) => $modul[$k] ?? $k)->values(),
                'kebutuhan' => $a->kebutuhan,
                'status' => $a->status(),
                'daftar' => AkunDemo::tanggal($a->created_at),
                'berakhir' => AkunDemo::tanggal($a->berakhir_pada),
                'contoh' => $a->status_contoh,
                'tautanPerpanjang' => $a->dibersihkan_pada ? null : route('admin.demo.perpanjang', $a->id),
                'tautanAkhiri' => $a->status() === 'aktif' ? route('admin.demo.akhiri', $a->id) : null,
            ])->values(),
            'tautanBuat' => route('admin.demo.buat'),
        ]);
    }

    public function buat(Request $request)
    {
        $data = $request->validate(['catatan' => ['nullable', 'string', 'max:150']]);

        [$t, $token] = Tautan::buat($request->user(), $data['catatan'] ?? null);

        ActivityLog::write('Buat tautan akun demo', '#'.$t->id.($t->catatan ? ' · '.$t->catatan : ''), 'sistem');

        return back()->with('demo.tautanBaru', [
            'alamat' => route('demo.daftar', $token),
            'sampai' => AkunDemo::tanggal($t->kedaluwarsa_pada),
            'catatan' => $t->catatan,
        ])->with('ok', 'Tautan demo dibuat. Salin sekarang: alamat lengkapnya tidak dapat ditampilkan lagi.');
    }

    public function cabut(Tautan $tautan)
    {
        if ($tautan->status() === 'aktif') {
            $tautan->forceFill(['dicabut_pada' => now()])->save();
            ActivityLog::write('Cabut tautan akun demo', '#'.$tautan->id, 'sistem');
        }

        return back()->with('ok', 'Tautan demo #'.$tautan->id.' dicabut.');
    }

    public function perpanjang(Akun $akun)
    {
        abort_if((bool) $akun->dibersihkan_pada, 422, 'Sandbox akun ini sudah dibersihkan.');

        AkunDemo::perpanjang($akun, (int) config('demo.lama_hari'));
        ActivityLog::write('Perpanjang akun demo', $akun->email, 'sistem');

        return back()->with('ok', 'Akun demo '.$akun->email.' diperpanjang sampai '.AkunDemo::tanggal($akun->fresh()->berakhir_pada).'.');
    }

    public function akhiri(Akun $akun)
    {
        AkunDemo::akhiri($akun);
        ActivityLog::write('Akhiri akun demo', $akun->email, 'sistem');

        return back()->with('ok', 'Akun demo '.$akun->email.' diakhiri dan tidak dapat masuk lagi.');
    }
}
