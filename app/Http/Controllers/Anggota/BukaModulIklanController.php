<?php

namespace App\Http\Controllers\Anggota;

use App\Http\Controllers\Controller;
use App\Support\Anggota\{AksesPaket, Hak};
use App\Support\Iklan\Pembuka;
use App\Support\Menu;
use Illuminate\Http\Request;

/**
 * Paket gratis membuka modul dengan menonton iklan (PASANG Update 56).
 *
 * Dua langkah, dan SERVER yang memastikannya, seperti gerbang unduhan
 * aplikasi (Update 54): `mulai` mencatat waktu tayangan dimulai dan
 * memberi materi iklannya; `buka` baru membuka modul bila detik tayangan
 * memang sudah berlalu. Hitung mundur di peramban hanya tampilannya.
 *
 * Materi iklan = kampanye iklan pembuka modul (Iklan & Sponsor: sponsor
 * eksklusif → sponsor lain → promosi EQOHSEE sendiri), dihitung di
 * statistik yang sama lewat beacon bertoken. Bukan AdSense: AdSense
 * melarang memaksa orang melihat iklan untuk mendapatkan sesuatu.
 */
class BukaModulIklanController extends Controller
{
    public function mulai(Request $request, string $kunci)
    {
        $u = $request->user();
        if (! AksesPaket::bolehBukaDenganIklan($u, $kunci)) {
            return response()->json(['ok' => false, 'pesan' => 'Modul ini tidak dapat dibuka dengan iklan.'], 403);
        }

        $modul = AksesPaket::modulMenu($kunci);
        $waktu = now()->getTimestamp();
        $sesi = (array) $request->session()->get(AksesPaket::SESI_MULAI, []);
        $sesi[$kunci] = $waktu;
        $request->session()->put(AksesPaket::SESI_MULAI, $sesi);

        $k = Pembuka::pilih($modul, $u);
        $token = $k ? Pembuka::token((int) $u->id, (int) $k->id, $modul, $waktu) : null;

        return response()->json([
            'ok'    => true,
            'detik' => AksesPaket::iklan()['detik'],
            'menit' => AksesPaket::iklan()['menit'],
            'labelModul' => Menu::modul($modul)['label'] ?? $modul,
            'kampanye' => $k ? [
                'judul'     => $k->judul,
                'isi'       => $k->isi,
                'gambar'    => $k->jenis_materi === 'gambar' ? \App\Support\Berkas::terbuka($k->materi) : null,
                'ajakan'    => $k->ajakan,
                'tautan'    => self::tautanAman($k->tautan),
                'pengiklan' => $k->pengiklan_id ? \Illuminate\Support\Facades\DB::table('iklan_pengiklan')->where('id', $k->pengiklan_id)->value('nama') : null,
            ] : null,
            'beacon' => $token ? route('iklan.pembuka.beacon', ['token' => $token, 'peristiwa' => 'PERISTIWA']) : null,
        ]);
    }

    public function buka(Request $request, string $kunci)
    {
        $u = $request->user();
        if (! AksesPaket::bolehBukaDenganIklan($u, $kunci)) {
            // Sudah terbuka (mis. tab lain) — anggap berhasil supaya halaman dimuat ulang.
            if ($u && AksesPaket::modul($kunci) && Hak::boleh($u, $kunci)) {
                return response()->json(['ok' => true]);
            }

            return response()->json(['ok' => false, 'pesan' => 'Modul ini tidak dapat dibuka dengan iklan.'], 403);
        }

        $sesi = (array) $request->session()->get(AksesPaket::SESI_MULAI, []);
        $mulai = (int) ($sesi[$kunci] ?? 0);
        $perlu = max(0, AksesPaket::iklan()['detik'] - 2); // toleransi jam peramban
        $lewat = $mulai ? now()->getTimestamp() - $mulai : -1;

        // Tayangan yang dimulai lebih dari 30 menit lalu tidak berlaku lagi.
        if ($mulai === 0 || $lewat > 1800) {
            return response()->json(['ok' => false, 'sisa' => AksesPaket::iklan()['detik'],
                'pesan' => 'Tayangan iklan belum dimulai. Tekan Tonton iklan sekali lagi.'], 422);
        }
        if ($lewat < $perlu) {
            return response()->json(['ok' => false, 'sisa' => $perlu - $lewat,
                'pesan' => 'Tunggu beberapa detik lagi sampai iklan selesai.'], 422);
        }

        unset($sesi[$kunci]);
        $request->session()->put(AksesPaket::SESI_MULAI, $sesi);

        $sampai = AksesPaket::buka($u, $kunci);

        /* Iklan pembuka modul tidak tampil lagi begitu modulnya dimuat:
           orang ini baru saja menonton iklan untuk modul yang sama. */
        $request->session()->put(Pembuka::SESI_MODUL, AksesPaket::modulMenu($kunci));
        $request->session()->put(Pembuka::SESI_WAKTU, now()->getTimestamp());

        return response()->json([
            'ok'     => true,
            'sampai' => now()->setTimestamp($sampai)->toIso8601String(),
        ]);
    }

    /** Hanya tautan relatif situs ini atau https — bukan javascript:/data:. */
    private static function tautanAman(?string $t): ?string
    {
        if (! $t) return null;
        if (str_starts_with($t, '/') && ! str_starts_with($t, '//')) return $t;

        return preg_match('#^https://#i', $t) ? $t : null;
    }
}
