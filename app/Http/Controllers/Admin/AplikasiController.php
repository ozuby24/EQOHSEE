<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{ActivityLog, Pengaturan};
use App\Support\Aplikasi\Unduhan;
use App\Support\Iklan\Jaringan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/**
 * Administrasi › Monetisasi › Unduh Aplikasi (PASANG Update 54).
 *
 * Berkas APK (unggah atau tautan), keterangan rilisnya, dan gerbang iklan
 * Monetag sebelum unduhan. Gerbangnya mati secara bawaan; lihat
 * App\Support\Aplikasi\Unduhan untuk alasannya.
 */
class AplikasiController extends Controller
{
    public function index(Request $request)
    {
        $r = Unduhan::rilis();
        $g = Unduhan::gerbang();
        $sponsor = Unduhan::tautanSponsor();
        $m = Jaringan::pengaturan()['monetag']['multitag'];

        return Inertia::render('Admin/Aplikasi', [
            'judul'    => 'Unduh Aplikasi',
            'subjudul' => 'Berkas APK Android, halaman unduhan, dan iklan Monetag sebelum unduhan',
            'rilis' => [
                'sumber'     => $r['sumber'],
                'nama'       => $r['nama'],
                'tautan'     => $r['tautan'] ?? '',
                'versi'      => $r['versi'],
                'ukuran'     => Unduhan::ukuranTeks($r['ukuran']),
                'sha256'     => $r['sha256'],
                'catatan'    => $r['catatan'],
                'android'    => $r['android'],
                'diperbarui' => $r['diperbarui'],
                'tampil'     => $r['tampil'],
            ],
            'gerbang' => $g + [
                'sponsorSiap'  => $sponsor !== null,
                'multitagSiap' => Jaringan::skripMultitagSah($m['skrip']) && Jaringan::zonaMultitagSah($m['zona']),
                'hostCocok'    => Jaringan::hostDiizinkan($request),
                'host'         => $request->getHost(),
            ],
            'batas' => [
                'aplikasiMb' => (int) (Unduhan::MAKS_KB / 1024),
                'php'        => ini_get('upload_max_filesize') ?: '?',
                'post'       => ini_get('post_max_size') ?: '?',
            ],
            'tautan' => [
                'halaman'    => route('aplikasi.unduh'),
                'pengaturan' => route('admin.monetisasi.pengaturan'),
            ],
        ]);
    }

    public function simpan(Request $request)
    {
        $data = $request->validate([
            'apk'      => ['nullable', 'file', 'max:'.Unduhan::MAKS_KB],
            'tautan'   => ['nullable', 'string', 'max:500'],
            'versi'    => ['nullable', 'string', 'max:40'],
            'android'  => ['nullable', 'string', 'max:60'],
            'catatan'  => ['nullable', 'string', 'max:2000'],
            'sha256'   => ['nullable', 'string', 'max:64'],
            'tampil'   => ['nullable', 'boolean'],
            'gerbang'  => ['nullable', 'boolean'],
            'detik'    => ['nullable', 'integer', 'min:5', 'max:60'],
            'langkah'  => ['nullable', 'integer', 'min:1', 'max:3'],
        ]);

        $tautan = trim((string) ($data['tautan'] ?? ''));
        if ($tautan !== '' && ! Unduhan::tautanSah($tautan)) {
            return back()->withErrors(['tautan' => 'Tautan harus diawali https:// dan tidak memuat nama pengguna atau sandi.'])->withInput();
        }

        $sha = strtolower(trim((string) ($data['sha256'] ?? '')));
        if ($sha !== '' && ! preg_match('/^[a-f0-9]{64}$/', $sha)) {
            return back()->withErrors(['sha256' => 'SHA-256 terdiri dari 64 karakter heksadesimal.'])->withInput();
        }

        $simpan = [
            'aplikasi.apk.tautan'  => $tautan,
            'aplikasi.apk.versi'   => trim((string) ($data['versi'] ?? '')),
            'aplikasi.apk.android' => trim((string) ($data['android'] ?? '')),
            'aplikasi.apk.catatan' => trim((string) ($data['catatan'] ?? '')),
            'aplikasi.apk.tampil'  => $request->boolean('tampil', true) ? '1' : '0',
            'iklan.unduh.gerbang'  => $request->boolean('gerbang') ? '1' : '0',
            'iklan.unduh.detik'    => (string) ($data['detik'] ?? Unduhan::DETIK_BAWAAN),
            'iklan.unduh.langkah'  => (string) ($data['langkah'] ?? Unduhan::LANGKAH_BAWAAN),
        ];

        $berkas = $request->file('apk');
        if ($berkas) {
            /* APK adalah arsip ZIP: diperiksa dari nama DAN empat bita awalnya.
               Jenis MIME kiriman peramban tidak dapat dipercaya. */
            $awal = (string) @file_get_contents($berkas->getRealPath(), false, null, 0, 4);
            if (strtolower($berkas->getClientOriginalExtension()) !== 'apk' || $awal !== "PK\x03\x04") {
                return back()->withErrors(['apk' => 'Berkas harus APK Android (.apk).'])->withInput();
            }

            $lama = Pengaturan::ambil('aplikasi.apk.berkas');
            $nama = 'EQOHSEE'.($simpan['aplikasi.apk.versi'] !== '' ? '-'.preg_replace('/[^0-9A-Za-z.+_-]/', '', $simpan['aplikasi.apk.versi']) : '').'.apk';
            $jalur = $berkas->storeAs(Unduhan::FOLDER, now()->format('YmdHis').'-'.$nama, Unduhan::DISK);

            $simpan['aplikasi.apk.berkas']     = $jalur;
            $simpan['aplikasi.apk.nama']       = $nama;
            $simpan['aplikasi.apk.sha256']     = hash_file('sha256', Storage::disk(Unduhan::DISK)->path($jalur));
            $simpan['aplikasi.apk.diperbarui'] = now()->toIso8601String();

            if ($lama && $lama !== $jalur) Storage::disk(Unduhan::DISK)->delete($lama);
        } else {
            // Tanpa unggahan: SHA-256 isian hanya berlaku untuk berkas bertautan.
            if (! Pengaturan::ambil('aplikasi.apk.berkas')) {
                $simpan['aplikasi.apk.sha256'] = $sha;
                if ($tautan !== '' && $tautan !== (string) Pengaturan::ambil('aplikasi.apk.tautan')) {
                    $simpan['aplikasi.apk.diperbarui'] = now()->toIso8601String();
                }
            }
        }

        Pengaturan::simpan($simpan);

        ActivityLog::write('Ubah unduhan aplikasi',
            ($berkas ? 'APK baru diunggah' : 'Keterangan diperbarui')
            .' · gerbang iklan '.($simpan['iklan.unduh.gerbang'] === '1' ? 'menyala' : 'mati'),
            'sistem');

        $pesan = $berkas ? 'APK diunggah dan disimpan.' : 'Pengaturan unduhan disimpan.';
        if ($simpan['iklan.unduh.gerbang'] === '1' && ! Jaringan::hostDiizinkan($request)) {
            $pesan .= ' Catatan: domain '.$request->getHost().' tidak ada di daftar domain iklan, jadi gerbang tidak tampil di sini.';
        }

        return back()->with('ok', $pesan);
    }

    public function hapus()
    {
        $lama = Pengaturan::ambil('aplikasi.apk.berkas');
        if ($lama) Storage::disk(Unduhan::DISK)->delete($lama);

        Pengaturan::simpan([
            'aplikasi.apk.berkas' => null,
            'aplikasi.apk.sha256' => null,
            'aplikasi.apk.nama'   => null,
        ]);

        ActivityLog::write('Hapus berkas APK', 'Berkas APK unggahan dihapus', 'sistem');

        return back()->with('ok', 'Berkas APK dihapus. Halaman unduhan memakai tautan, bila diisi.');
    }
}
