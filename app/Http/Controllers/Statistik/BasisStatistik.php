<?php

namespace App\Http\Controllers\Statistik;

use App\Http\Controllers\Aplikasi\KatalogController;
use App\Models\Company;
use App\Models\Statistik\Periode;
use App\Support\Statistik\{Katalog, Mesin};
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Bagian bersama controller OHSEC Statistik: katalognya, mesin agregat
 * untuk perusahaan aktif, pembacaan parameter bulan, dan penjaga kunci
 * periode.
 */
abstract class BasisStatistik extends KatalogController
{
    protected function katalog(): string
    {
        return Katalog::class;
    }

    protected function mesin(Request $request): Mesin
    {
        return Mesin::untuk($this->perusahaanAktif($request));
    }

    /**
     * Perusahaan yang dilihat administrator dibaca dari KUERI saja.
     *
     * Formulir statistik memakai kolom `perusahaan` untuk NAMA kontraktor
     * yang diketik ("PT …"). Pembacaan bawaan ikut membaca badan
     * permintaan, sehingga nama yang diawali angka — "3 Putra Mining" —
     * terbaca sebagai id perusahaan 3 dan datanya tersimpan di tenant
     * lain. Halaman statistik menambahkan `?perusahaan=` pada alamat
     * tulisnya, jadi kueri cukup.
     */
    protected function perusahaanAktif(Request $request): ?int
    {
        $u = $request->user();
        if (!$u?->isAdmin()) return $u?->company_id;

        $q = $request->query('perusahaan');
        $diminta = is_string($q) && ctype_digit($q) ? (int) $q : null;
        if ($diminta && Company::withoutGlobalScopes()->whereKey($diminta)->exists()) return $diminta;

        return \App\Support\Perusahaan::terpilih($u) ?? $u->company_id;
    }

    /** Bulan 'YYYY-MM' dari kueri, bawaan bulan berjalan waktu tambang. */
    protected function bulanDiminta(Request $request, string $kunci = 'bulan', ?string $bawaan = null): string
    {
        $b = (string) $request->query($kunci, '');

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $b) ? $b : ($bawaan ?? Waktu::kini()->format('Y-m'));
    }

    protected function boleh(string $hak): bool
    {
        return Gate::allows('statistik.'.$hak);
    }

    /** Hak OHSEC Statistik pengguna untuk halaman. */
    protected function hak(): array
    {
        return collect(Katalog::HAK)->mapWithKeys(fn ($h) => [$h => $this->boleh($h)])->all();
    }

    /**
     * Data bertanggal di bulan yang dikunci tidak boleh berubah diam-diam.
     * Kunci keras: tertutup sama sekali sampai berita acara revisi
     * disetujui KTT. Kunci lunak: hanya HSE (hak verifikasi) yang masih
     * boleh menyunting untuk rekonsiliasi. Kunci induk ikut berlaku —
     * IUP yang mengunci Maret mengunci Maret mitranya juga.
     */
    protected function pastikanTerbuka(?int $c, string $tanggal, string $kolom = 'tanggal'): void
    {
        $bulan = substr($tanggal, 0, 7);
        $induk = $c ? Company::withoutGlobalScopes()->whereKey($c)->value('parent_id') : null;
        $kunci = Periode::withoutGlobalScopes()->where('bulan', $bulan)
            ->where(fn ($q) => $q->whereIn('company_id', array_filter([$c, $induk]))->when(!$c, fn ($w) => $w->orWhereNull('company_id')))
            ->pluck('kunci');

        if ($kunci->contains(Periode::KERAS)) {
            throw ValidationException::withMessages([$kolom => "Periode {$bulan} sudah dikunci keras dan dilaporkan. Ajukan berita acara revisi di halaman Periode untuk membukanya."]);
        }
        if ($kunci->contains(Periode::LUNAK) && !$this->boleh('verifikasi')) {
            throw ValidationException::withMessages([$kolom => "Periode {$bulan} sedang dikunci lunak untuk rekonsiliasi — hanya HSE yang dapat menyuntingnya."]);
        }
    }
}
