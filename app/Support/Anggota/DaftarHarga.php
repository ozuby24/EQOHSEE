<?php

namespace App\Support\Anggota;

use App\Models\Anggota\Paket;
use App\Models\Pembelian\Produk;

/**
 * Isi layar harga & checkout. Harga dibaca dari butir jual beli_produk
 * (ANG-*, ADD-*) — sumber yang SAMA dengan yang menagih — dan jatuh ke
 * Katalog hanya bila butirnya belum diterbitkan.
 */
final class DaftarHarga
{
    /** @return list<array<string,mixed>> */
    public static function paket(): array
    {
        $katalog = Katalog::paket();
        $produk = Produk::query()->aktif()->where('jenis', Produk::PAKET_ANGGOTA)->get()
            ->groupBy('paket_kode');

        $hasil = [];
        foreach (Paket::URUTAN as $kode) {
            $def = $katalog[$kode];
            $p = ($produk->get($kode) ?? collect())->keyBy('siklus');

            $bulanan = $def['dapat_dibeli_sendiri'] ? (int) ($p->get('bulanan')?->harga ?? $def['harga_bulanan']) : null;
            $tahunan = $def['dapat_dibeli_sendiri'] ? (int) ($p->get('tahunan')?->harga ?? $def['harga_tahunan']) : null;

            $hasil[] = [
                'kode'      => $kode,
                'slug'      => strtolower($kode),
                'nama'      => $def['nama'],
                'sebutan'   => $def['sebutan'],
                'lencana'   => $def['lencana'],
                'bulanan'   => $kode === Paket::BRONZE ? 0 : $bulanan,
                'tahunan'   => $tahunan,
                'hemat'     => $bulanan && $tahunan ? max(0, $bulanan * 12 - $tahunan) : 0,
                'ujiCoba'   => Workspace::hariUjiCoba($kode),
                'beli'      => $def['dapat_dibeli_sendiri'],
                'sorotan'   => self::sorotan($kode),
                'kuota'     => [
                    'pengguna'   => (int) $def['fitur']['kuota.pengguna'],
                    'iup'        => (int) $def['fitur']['kuota.iup'],
                    'iujp'       => (int) $def['fitur']['kuota.iujp'],
                    'modulAudit' => (int) $def['fitur']['kuota.modul_audit'],
                    'aiKredit'   => (int) $def['fitur']['ai.kredit_bulanan'],
                    'penyimpananMb' => (int) $def['fitur']['kuota.penyimpanan_mb'],
                ],
                'unggulan'  => $kode === Paket::GOLD,
            ];
        }

        return $hasil;
    }

    /** Add-on Paket Safety & ESG yang dijual pada Tahap 1. @return list<array<string,mixed>> */
    public static function tambahan(): array
    {
        $produk = Produk::query()->aktif()->where('jenis', Produk::TAMBAHAN)->get()->keyBy('kode_tambahan');

        return collect(['PAKET_SAFETY', 'PAKET_ESG'])->map(function ($kode) use ($produk) {
            $def = Katalog::PAKET_TAMBAHAN[$kode];

            return [
                'kode'   => $kode,
                'nama'   => $def['nama'],
                'harga'  => (int) ($produk->get($kode)?->harga ?? $def['harga']),
                'tersedia' => $produk->has($kode),
                'modul'  => collect($def['kunci'])->map(fn ($k) => Katalog::namaKunci($k))->values()->all(),
            ];
        })->values()->all();
    }

    /** @return list<array{kunci:string, nama:string}> */
    public static function modulAudit(): array
    {
        return collect(Katalog::AUDIT)->map(fn ($nama, $kunci) => ['kunci' => $kunci, 'nama' => $nama])->values()->all();
    }

    /** Tabel perbandingan untuk layar harga. @return list<array{label:string, nilai:list<string>}> */
    public static function perbandingan(): array
    {
        $k = Katalog::paket();
        $ambil = fn (string $kunci, callable $f) => array_map(fn ($kode) => $f($k[$kode]['fitur'][$kunci] ?? '0', $kode), Paket::URUTAN);
        $angka = fn ($v) => $v === '-1' ? 'Tanpa batas' : ($v === '0' ? '—' : number_format((int) $v, 0, ',', '.'));

        // Akses modul per paket (Update 56): gratis lewat iklan, Silver pilihan admin, Gold ke atas semua.
        $iklan = AksesPaket::iklan();
        $silver = count(AksesPaket::silverBerlaku());
        $lama = $iklan['menit'] >= 60 && $iklan['menit'] % 60 === 0 ? ($iklan['menit'] / 60).' jam' : $iklan['menit'].' menit';

        return [
            ['label' => 'Akses modul', 'nilai' => [
                $iklan['aktif'] ? "Buka dengan iklan, {$lama} (hanya baca)" : '—',
                $silver > 0 ? "{$silver} modul + 1 audit pilihan" : '1 modul audit pilihan',
                'Semua modul', 'Semua modul', 'Semua modul',
            ]],
            ['label' => 'Hazard Report & Inspeksi', 'nilai' => [
                $iklan['aktif'] ? 'Lewat iklan' : '—',
                in_array('modul.hazrep', AksesPaket::silverBerlaku(), true) ? 'Ya' : '—',
                'Ya', 'Ya', 'Ya',
            ]],
            ['label' => 'Paket Safety, ESG & ERP', 'nilai' => ['—', '—', 'Termasuk', 'Termasuk', 'Termasuk']],
            ['label' => 'Pengguna', 'nilai' => $ambil('kuota.pengguna', $angka)],
            ['label' => 'Perusahaan IUP', 'nilai' => $ambil('kuota.iup', $angka)],
            ['label' => 'Perusahaan IUJP terhubung', 'nilai' => $ambil('kuota.iujp', $angka)],
            ['label' => 'Ekspor PDF', 'nilai' => $ambil('ekspor.pdf', fn ($v) => $v === 'tanda_air' ? 'Bertanda air' : ($v === '1' ? 'Ya' : '—'))],
            ['label' => 'Ekspor Excel', 'nilai' => $ambil('ekspor.excel', fn ($v) => $v === '1' ? 'Ya' : '—')],
            ['label' => 'Dasbor konsolidasi', 'nilai' => $ambil('dasbor.konsolidasi', fn ($v) => $v === 'ringkas' ? 'Ringkas' : ($v === '1' ? 'Penuh' : '—'))],
            ['label' => 'Kredit AI per bulan', 'nilai' => $ambil('ai.kredit_bulanan', $angka)],
            ['label' => 'Penyimpanan', 'nilai' => $ambil('kuota.penyimpanan_mb', fn ($v) => $v === '-1' ? 'Tanpa batas' : ((int) $v >= 1024 ? round((int) $v / 1024).' GB' : $v.' MB'))],
            ['label' => 'Iklan', 'nilai' => ['Ada', 'Tidak', 'Tidak', 'Tidak', 'Tidak']],
        ];
    }

    /** @return list<string> */
    public static function sorotan(string $kode): array
    {
        return match ($kode) {
            Paket::BRONZE => [
                'Learning Center dan dasbor',
                'Modul lain dibuka dengan menonton iklan (hanya baca)',
                'Ekspor PDF bertanda air',
                '1 pengguna · 100 MB',
                'Iklan tampil saat membuka modul',
            ],
            Paket::SILVER => [
                '1 modul audit pilihan untuk perusahaan IUJP',
                // Modul Silver diatur admin (Update 56).
                count(AksesPaket::silverBerlaku()) > 0
                    ? implode(', ', array_slice(array_map(fn ($k) => Katalog::namaKunci($k), AksesPaket::silverBerlaku()), 0, 3))
                        .(count(AksesPaket::silverBerlaku()) > 3 ? ' + '.(count(AksesPaket::silverBerlaku()) - 3).' modul lain' : '')
                    : 'Modul pilihan EQOHSEE',
                'Ekspor PDF tanpa tanda air',
                '3 pengguna · 2 GB · 50 kredit AI/bulan',
                'Tanpa iklan',
            ],
            Paket::GOLD => [
                '1 IUP + hingga 3 IUJP terhubung',
                'Semua modul, termasuk Safety, ESG, dan ERP',
                'Konsolidasi ringkas · ekspor PDF & Excel',
                '10 pengguna · 10 GB · 200 kredit AI/bulan',
            ],
            Paket::DIAMOND => [
                '1 IUP + hingga 10 IUJP terhubung',
                'Semua modul, termasuk Safety, ESG, dan ERP',
                'Dasbor konsolidasi penuh',
                '30 pengguna · 50 GB · 1.000 kredit AI/bulan',
            ],
            default => [
                'Grup perusahaan, multi-IUP & multi-IUJP',
                'Seluruh modul termasuk Safety, ESG, dan ERP',
                'Kuota sesuai kontrak, API & alur kerja khusus',
                'Onboarding, dukungan khusus, dan SLA',
            ],
        };
    }
}
