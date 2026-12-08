<?php

namespace App\Support\Mohis;

use App\Models\Company;
use App\Models\Mohis\{Keputusan, Pak, Pekerja, Pemeriksaan, Setelan};
use App\Models\Statistik\{Mcu, Pak as StatPak, Periode};

/**
 * Jembatan MOHIS → OHSEC Statistik.
 *
 * Keputusan kelayakan bertanda tangan mengisi Rekam MCU (dasar Rasio
 * Kelayakan Kerja Kepdirjen 185/2019) dan PAK yang ditetapkan mengisi
 * register PAK (FR PAK). Setiap baris memakai `asal_ref` tetap, jadi
 * amandemen MEMPERBARUI baris yang sama — satu pekerja tidak pernah
 * terhitung dua kali.
 *
 * Periode Statistik yang dikunci dihormati persis seperti formulir
 * Statistik sendiri: kunci keras menahan pengiriman sampai berita acara
 * revisi disetujui; kunci lunak hanya boleh ditembus pemegang hak
 * verifikasi Statistik (HSE) lewat tombol kirim ulang. Yang tertahan
 * dicatat di keputusan/kasusnya, bukan dibuang diam-diam.
 */
final class Sinkron
{
    public const TERKIRIM = 'terkirim';
    public const TERTAHAN = 'tertahan';
    public const NONAKTIF = 'nonaktif';

    /** Tingkat kunci periode Statistik pada tanggal itu, termasuk kunci induk IUP. */
    public static function kunci(?int $c, string $tanggal): ?string
    {
        $bulan = substr($tanggal, 0, 7);
        $induk = $c ? Company::withoutGlobalScopes()->whereKey($c)->value('parent_id') : null;
        $kunci = Periode::withoutGlobalScopes()->where('bulan', $bulan)
            ->where(fn ($q) => $q->whereIn('company_id', array_values(array_filter([$c, $induk])))->when(!$c, fn ($w) => $w->orWhereNull('company_id')))
            ->pluck('kunci');

        if ($kunci->contains(Periode::KERAS)) return Periode::KERAS;
        if ($kunci->contains(Periode::LUNAK)) return Periode::LUNAK;

        return null;
    }

    private static function pesanKunci(string $tingkat, string $bulan): string
    {
        return $tingkat === Periode::KERAS
            ? "Periode {$bulan} dikunci keras di OHSEC Statistik — kirim ulang setelah berita acara revisi disetujui."
            : "Periode {$bulan} dikunci lunak untuk rekonsiliasi — HSE pemegang hak verifikasi Statistik dapat mengirim ulang.";
    }

    /** Akar rantai amandemen (versi 1). */
    public static function akar(Keputusan $k): Keputusan
    {
        $a = $k;
        for ($i = 0; $i < 50 && $a->menggantikan_id; $i++) {
            $lama = Keputusan::withoutGlobalScopes()->find($a->menggantikan_id);
            if (!$lama) break;
            $a = $lama;
        }

        return $a;
    }

    /** @return array{0: string, 1: string} status, pesan */
    public static function kelayakan(Keputusan $k, bool $bolehLunak = false): array
    {
        if (!Setelan::untuk($k->company_id)->sinkron_statistik) {
            return self::tandai($k, self::NONAKTIF, 'Pengiriman ke OHSEC Statistik dimatikan di Pengaturan MOHIS.');
        }

        $w = Pekerja::withoutGlobalScopes()->find($k->pekerja_id);
        $p = $k->pemeriksaan_id ? Pemeriksaan::withoutGlobalScopes()->find($k->pemeriksaan_id) : null;
        $tanggal = ($p?->tanggal ?? $k->ditandatangani_pada ?? now())->toDateString();

        $kunci = self::kunci($k->company_id, $tanggal);
        if ($kunci === Periode::KERAS || ($kunci === Periode::LUNAK && !$bolehLunak)) {
            return self::tandai($k, self::TERTAHAN, self::pesanKunci($kunci, substr($tanggal, 0, 7)));
        }

        $ref = $p ? 'mohis:mcu:'.$p->id : 'mohis:kel:'.self::akar($k)->id;
        $m = Mcu::withoutGlobalScopes()->firstOrNew(['company_id' => $k->company_id, 'asal_ref' => $ref]);
        $m->fill([
            'user_id' => $m->user_id ?? $k->user_id,
            'pekerja' => mb_substr((string) $w?->nama, 0, 150),
            'nrp' => mb_substr((string) $w?->kode, 0, 40),
            'perusahaan' => $w?->perusahaan ? mb_substr($w->perusahaan, 0, 150) : null,
            'jabatan' => $w?->jabatan ? mb_substr($w->jabatan, 0, 120) : null,
            'jenis' => in_array($p?->jenis, Pemeriksaan::JENIS, true) ? $p->jenis : 'Berkala',
            'tanggal' => $tanggal,
            'hasil' => Keputusan::KE_STATISTIK[$k->status],
            'berlaku_sampai' => $k->berlaku_sampai?->toDateString(),
            'klinik' => $p?->klinik ? mb_substr($p->klinik, 0, 150) : null,
            // Pembatasan kerja non-medis saja; catatan klinis tidak pernah ikut.
            'pembatasan' => $k->pembatasan ? mb_substr($k->pembatasan, 0, 300) : null,
        ])->save();

        return self::tandai($k, self::TERKIRIM, 'Rekam MCU OHSEC Statistik diperbarui ('.Keputusan::KE_STATISTIK[$k->status].').');
    }

    /** @return array{0: string, 1: string} */
    public static function pak(Pak $pak, bool $bolehLunak = false): array
    {
        if (!Setelan::untuk($pak->company_id)->sinkron_statistik) {
            return self::tandai($pak, self::NONAKTIF, 'Pengiriman ke OHSEC Statistik dimatikan di Pengaturan MOHIS.');
        }

        $tanggal = $pak->tanggal->toDateString();
        $kunci = self::kunci($pak->company_id, $tanggal);
        if ($kunci === Periode::KERAS || ($kunci === Periode::LUNAK && !$bolehLunak)) {
            return self::tandai($pak, self::TERTAHAN, self::pesanKunci($kunci, substr($tanggal, 0, 7)));
        }

        $w = Pekerja::withoutGlobalScopes()->find($pak->pekerja_id);
        $agen = collect($pak->pajanan['ukur'] ?? [])->pluck('agen')->filter()->unique()->implode(', ');

        $s = StatPak::withoutGlobalScopes()->firstOrNew(['company_id' => $pak->company_id, 'asal_ref' => 'mohis:pak:'.$pak->id]);
        $s->fill([
            'user_id' => $s->user_id ?? $pak->ditetapkan_oleh,
            'pekerja' => mb_substr((string) $w?->nama, 0, 150),
            'nrp' => $w?->kode ? mb_substr($w->kode, 0, 40) : null,
            'perusahaan' => $w?->perusahaan ? mb_substr($w->perusahaan, 0, 150) : null,
            'tanggal' => $tanggal,
            'golongan_icd' => $pak->icd10 ? mb_substr($pak->icd10, 0, 10) : null,
            'diagnosis' => $pak->diagnosis,
            'paparan' => $agen !== '' ? mb_substr($agen, 0, 200) : null,
            'dokter' => $pak->penetap ? mb_substr($pak->penetap, 0, 150) : null,
            'status' => Pak::KE_STATISTIK[$pak->keputusan] ?? 'dugaan',
        ])->save();

        return self::tandai($pak, self::TERKIRIM, 'Register PAK OHSEC Statistik diperbarui ('.(Pak::KE_STATISTIK[$pak->keputusan] ?? 'dugaan').').');
    }

    /** @return array{0: string, 1: string} */
    private static function tandai(Keputusan|Pak $m, string $status, string $pesan): array
    {
        $m->forceFill(['sinkron' => $status, 'sinkron_pesan' => mb_substr($pesan, 0, 200)])->saveQuietly();

        return [$status, $pesan];
    }
}
