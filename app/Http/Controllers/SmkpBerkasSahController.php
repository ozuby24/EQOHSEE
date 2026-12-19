<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\SmkpAudit;
use App\Rules\LampiranBukti;
use App\Support\BerkasUnggah;
use App\Support\SmkpBerkasSah;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Unggah, lihat, dan hapus berkas sah audit SMKP (port DBEST
 * BerkasSahController): pindaian Laporan Audit dan lampirannya yang sudah
 * ditandatangani dan dicap (lihat App\Support\SmkpBerkasSah). Hanya auditor
 * yang mengunggah dan menghapus (rute di grup can:audit); semua yang berhak
 * membuka audit dapat melihatnya.
 */
class SmkpBerkasSahController extends Controller
{
    public function unggah(Request $request, SmkpAudit $smkp, string $dok)
    {
        abort_unless(isset(SmkpBerkasSah::DOKUMEN[$dok]), 404);
        $request->validate([
            'berkas' => ['required', 'file', 'max:'.SmkpBerkasSah::MAKS_KB, 'extensions:'.implode(',', SmkpBerkasSah::JENIS), new LampiranBukti()],
        ], [
            'berkas.required'   => 'Pilih pindaian berkas yang sudah ditandatangani.',
            'berkas.max'        => 'Pindaian paling besar '.BerkasUnggah::mb(SmkpBerkasSah::MAKS_KB * 1024).'.',
            'berkas.extensions' => 'Pindaian harus PDF, JPG, atau PNG.',
            'berkas.uploaded'   => 'Berkas gagal terunggah — coba lagi.',
        ], ['berkas' => 'Pindaian']);

        $f = $request->file('berkas');
        if (!BerkasUnggah::diskCukup((int) $f->getSize())) {
            return back()->with('galat', 'Ruang penyimpanan server hampir penuh — berkas belum disimpan. Hubungi administrator.');
        }
        $ext = strtolower($f->getClientOriginalExtension());
        $jalur = $f->storeAs(SmkpBerkasSah::folder($smkp->id), $dok.'-'.Str::random(24).'.'.$ext, 'local');
        abort_if($jalur === false, 500, 'Berkas gagal disimpan.');

        $entri = [
            'nama'   => BerkasUnggah::namaAman($f->getClientOriginalName(), $ext, $dok),
            'jalur'  => $jalur,
            'mime'   => SmkpBerkasSah::MIME[$ext],
            'ukuran' => (int) $f->getSize(),
            'waktu'  => now()->format('Y-m-d H:i'),
            'oleh'   => (string) $request->user()->name,
        ];
        $lama = DB::transaction(function () use ($smkp, $dok, $entri) {
            $a = SmkpAudit::query()->whereKey($smkp->id)->lockForUpdate()->firstOrFail();
            $t = (array) ($a->ttd_formulir ?? []);
            $lama = $t['sah'][$dok]['jalur'] ?? null;
            $t['sah'][$dok] = $entri;
            $a->ttd_formulir = $t;
            $a->save();

            return $lama;
        });
        // Berkas yang diganti dihapus — hanya bila memang milik folder berkas sah audit ini.
        if (SmkpBerkasSah::milik($smkp, $lama) && $lama !== $jalur) Storage::disk('local')->delete($lama);

        ActivityLog::write('Unggah berkas sah SMKP', SmkpBerkasSah::DOKUMEN[$dok].' · '.$smkp->namaTampil(), 'smkp');

        return back()->with('ok', SmkpBerkasSah::DOKUMEN[$dok].' yang sudah ditandatangani tersimpan.');
    }

    public function lihat(SmkpAudit $smkp, string $dok)
    {
        $b = SmkpBerkasSah::daftar($smkp)[$dok] ?? null;
        abort_unless($b, 404);

        return BerkasUnggah::kirim($b['jalur'], $b['nama'] ?? null, $b['mime'] ?? null, true, true);
    }

    public function hapus(SmkpAudit $smkp, string $dok)
    {
        abort_unless(isset(SmkpBerkasSah::DOKUMEN[$dok]), 404);
        $jalur = DB::transaction(function () use ($smkp, $dok) {
            $a = SmkpAudit::query()->whereKey($smkp->id)->lockForUpdate()->firstOrFail();
            $t = (array) ($a->ttd_formulir ?? []);
            if (!isset($t['sah'][$dok])) return null;
            $jalur = $t['sah'][$dok]['jalur'] ?? null;
            unset($t['sah'][$dok]);
            if (empty($t['sah'])) unset($t['sah']);
            $a->ttd_formulir = $t ?: null;
            $a->save();

            return $jalur;
        });
        if (SmkpBerkasSah::milik($smkp, $jalur)) Storage::disk('local')->delete($jalur);

        ActivityLog::write('Hapus berkas sah SMKP', SmkpBerkasSah::DOKUMEN[$dok].' · '.$smkp->namaTampil(), 'smkp');

        return back()->with('ok', SmkpBerkasSah::DOKUMEN[$dok].' bertanda tangan dihapus.');
    }
}
