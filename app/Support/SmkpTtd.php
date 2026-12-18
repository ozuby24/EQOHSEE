<?php

namespace App\Support;

use App\Models\SmkpAudit;

/**
 * Penanda tangan berkas audit SMKP: siapa menandatangani berkas mana, dengan
 * sebutan apa (port DBEST #56 dan #59).
 *
 * - Pemegang IUP: pihak auditinya Kepala Teknik Tambang, atau Penanggung
 *   Jawab Teknik dan Lingkungan bila Jenis perizinannya IUP Operasi
 *   Produksi khusus pengolahan dan/atau pemurnian (labelKtt()).
 * - Perusahaan jasa pertambangan (IUJP, kategori pjp): formulir kerja
 *   (Kesesuaian, Ketidaksesuaian & Tindak Lanjut) ditandatangani PJO dan
 *   auditor. KTT pemegang IUP tempatnya bekerja hanya menandatangani
 *   Rencana Audit, Berita Acara Tahap I, dan Laporan Audit (sesudah PJO),
 *   dan gambar tanda tangannya tidak dapat diubah akun auditi.
 *
 * Isian tanda tangan (kolom smkp_audits.ttd_formulir) lihat
 * SmkpFormulirController; tanda tangan & tanggal auditi lama audit IUJP
 * yang tercatat atas nama KTT pada formulir kerja dirapikan ke PJO
 * (rapikanAuditi()).
 */
class SmkpTtd
{
    public const LEAD = 'Lead Auditor';
    public const PJO  = 'Penanggung Jawab Operasional';
    public const KTT  = 'Kepala Teknik Tambang';
    public const PTL  = 'Penanggung Jawab Teknik dan Lingkungan';

    /**
     * Bagian formulir kerja yang ditandatangani pihak auditi: Formulir
     * Kesesuaian dan Formulir Ketidaksesuaian (uraian & perbaikan).
     */
    public const BAGIAN_AUDITI = '/^(?:kesesuaian|ketidaksesuaian\.\d{1,10}\.(?:temuan|perbaikan))$/';

    /**
     * Jabatan isian Rencana Audit yang berarti sebutan resmi: bawaan form,
     * singkatan, sebutan panjang lama, dan "Ketua Tim Audit" (kini Lead
     * Auditor). Jabatan lain yang diketik penyusun dicetak apa adanya.
     */
    private const JABATAN_BAWAAN = [
        'ketua' => ['lead auditor', 'ketua tim', 'ketua tim audit', 'ketua tim auditor', 'ketua audit', 'ketua auditor', 'ketua'],
        'pjo'   => ['penanggung jawab operasional', 'penanggung jawab operasional dari auditi', 'pjo'],
        'ktt'   => ['kepala teknik tambang', 'ktt', 'ptl', 'ktt/ptl', 'penanggung jawab teknik dan lingkungan',
                    'kepala teknik tambang/penanggung jawab teknik dan lingkungan'],
    ];

    /** Auditi perusahaan jasa pertambangan (IUJP). */
    public static function jasa(SmkpAudit $a): bool
    {
        return $a->company?->kategori === 'pjp';
    }

    /**
     * Sebutan pihak 'ktt' mengikuti IUP auditi: Penanggung Jawab Teknik dan
     * Lingkungan bila Jenis perizinan (Tahap I, atau data perusahaan) adalah
     * IUP Operasi Produksi khusus pengolahan dan/atau pemurnian, selain itu
     * Kepala Teknik Tambang. Kata "khusus" wajib ada: IUP OP biasa juga
     * mencakup tahap pengolahan. Audit IUJP memakai KTT pemegang IUP.
     */
    public static function labelKtt(SmkpAudit $a): string
    {
        if (self::jasa($a)) return self::KTT;
        $izin = trim((string) ($a->permulaan['izin'] ?? '')) ?: (string) $a->company?->izin_type;

        return preg_match('/\bkhusus\s+(untuk\s+)?(pengolahan|pemurnian)\b/iu', $izin) ? self::PTL : self::KTT;
    }

    /** Pihak auditi pada formulir kerja: KTT (pemegang IUP) atau PJO (IUJP). */
    public static function kunciAuditi(SmkpAudit $a): string
    {
        return self::jasa($a) ? 'pjo' : 'ktt';
    }

    /**
     * Nama penanda tangan: Lead Auditor, KTT, dan PJO. Bila belum diisi di
     * pengesahan Rencana Audit: KTT dari data perusahaan (audit IUJP: KTT
     * pemegang IUP induknya), PJO dari data perusahaan jasa. Pemegang IUP
     * hanya memakai PJO yang disebut di Rencana Audit.
     *
     * @return array{ketua: string, ktt: string, pjo: string}
     */
    public static function nama(SmkpAudit $a): array
    {
        $sah = (array) ($a->rencana['pengesahan'] ?? []);
        $isi = fn (string $k) => trim((string) (((array) ($sah[$k] ?? []))['nama'] ?? ''));
        $c = $a->company;
        $jasa = self::jasa($a);

        return [
            'ketua' => trim((string) $a->ketua_auditor) ?: $isi('ketua'),
            'ktt'   => $isi('ktt') ?: trim((string) ($c?->ktt ?: ($jasa && $c?->parent_id ? $c->induk?->ktt : ''))),
            'pjo'   => $isi('pjo') ?: ($jasa ? trim((string) $c?->pjo) : ''),
        ];
    }

    /** Baris tanda tangan auditi formulir kerja ("Nama Auditi"). */
    public static function pihakAuditi(SmkpAudit $a, string $peran = 'Nama Auditi'): array
    {
        $k = self::kunciAuditi($a);

        return ['peran' => $peran, 'kunci' => $k, 'nama' => self::nama($a)[$k]];
    }

    /** Pihak yang membubuhkan bagian tindak lanjut: perbaikan oleh auditi (KTT/PJO), verifikasi oleh Lead Auditor. */
    public static function pihakManual(SmkpAudit $a, string $tahap): string
    {
        return $tahap === 'perbaikan' ? self::kunciAuditi($a) : 'ketua';
    }

    /**
     * Isian lama audit IUJP yang tanggal/tanda tangan auditinya tercatat
     * atas nama KTT pada formulir kerja dipindahkan ke PJO, saat dibaca
     * maupun saat diubah. Bila PJO sudah berisi, isian KTT lama dibuang.
     * Pemegang IUP tidak berubah.
     */
    public static function rapikanAuditi(array $t, SmkpAudit $a): array
    {
        if (self::kunciAuditi($a) !== 'pjo') return $t;

        foreach (['tanggal', 'bubuh'] as $jenis) {
            foreach ((array) ($t[$jenis] ?? []) as $bagian => $per) {
                if (!is_array($per) || !array_key_exists('ktt', $per) || !preg_match(self::BAGIAN_AUDITI, (string) $bagian)) continue;
                if (!array_key_exists('pjo', $per)) $per['pjo'] = $per['ktt'];
                unset($per['ktt']);
                $t[$jenis][$bagian] = $per;
            }
        }

        return $t;
    }

    /**
     * Pada audit IUJP, KTT adalah KTT pemegang IUP tempat perusahaan jasa
     * bekerja: akun auditi (perusahaan jasa) tidak mengganti gambar tanda
     * tangannya. Gambar KTT diunggah auditor.
     */
    public static function kttTerkunciBagiAuditi(SmkpAudit $a, string $pihak): bool
    {
        return $pihak === 'ktt' && self::jasa($a);
    }

    /**
     * Penanda tangan Berita Acara Tahap I sesuai urutan formulir resmi: Lead
     * Auditor, PJO (audit perusahaan jasa pertambangan, atau bila namanya
     * disebut di Rencana Audit), lalu KTT atau PTL. KTT tetap
     * menandatangani audit IUJP.
     */
    public static function pihakBeritaAcara(SmkpAudit $a): array
    {
        $n = self::nama($a);
        $pjoDisebut = trim((string) (((array) ($a->rencana['pengesahan']['pjo'] ?? []))['nama'] ?? '')) !== '';

        return array_values(array_filter([
            ['peran' => self::LEAD, 'kunci' => 'ketua', 'nama' => $n['ketua']],
            self::jasa($a) || $pjoDisebut ? ['peran' => self::PJO, 'kunci' => 'pjo', 'nama' => $n['pjo']] : null,
            ['peran' => self::labelKtt($a), 'kunci' => 'ktt', 'nama' => $n['ktt']],
        ]));
    }

    /**
     * Sebutan pengesah Rencana Audit pada baris peran tanda tangan: jabatan
     * kosong atau bawaan memakai sebutan resmi (pihak 'ktt': $labelKtt,
     * KTT atau PTL sesuai IUP); jabatan lain dicetak apa adanya.
     */
    public static function peranPengesah(string $kunci, ?string $jabatan, string $labelKtt = self::KTT): string
    {
        $jabatan = trim((string) preg_replace('/\s+/u', ' ', (string) $jabatan));
        $baku = mb_strtolower((string) preg_replace('/\s*\/\s*/u', '/', $jabatan));
        if ($jabatan !== '' && !in_array($baku, self::JABATAN_BAWAAN[$kunci] ?? [], true)) return $jabatan;

        return match ($kunci) {
            'ketua' => self::LEAD,
            'pjo'   => self::PJO,
            'ktt'   => $labelKtt,
            default => $jabatan,
        };
    }

    /**
     * Pengesah Rencana Audit untuk halaman cetak, urut formulir: Lead
     * Auditor, PJO (wajib bagi perusahaan jasa; pemegang IUP hanya bila
     * namanya diisi), lalu KTT atau PTL. Nama kosong memakai nama()
     * (data perusahaan).
     */
    public static function pihakRencana(SmkpAudit $a): array
    {
        $sah = (array) ($a->rencana['pengesahan'] ?? []);
        $nama = self::nama($a);
        $labelKtt = self::labelKtt($a);

        $pihak = [];
        foreach (SmkpTahap::pengesah($a->company?->kategori) as $k => $def) {
            $o = (array) ($sah[$k] ?? []);
            $n = trim((string) ($o['nama'] ?? '')) ?: $nama[$k];
            if (!$def['wajib'] && $n === '') continue;
            $pihak[] = ['peran' => self::peranPengesah($k, (string) ($o['jabatan'] ?? ''), $labelKtt), 'kunci' => $k, 'nama' => $n];
        }
        $urut = ['ketua' => 0, 'pjo' => 1, 'ktt' => 2];
        usort($pihak, fn ($x, $y) => $urut[$x['kunci']] <=> $urut[$y['kunci']]);

        return $pihak;
    }

    /**
     * Laporan Audit, bagian "Diketahui Oleh": audit IUJP PJO lalu KTT
     * pemegang IUP; pemegang IUP cukup KTT (atau PTL).
     */
    public static function pihakDiketahui(SmkpAudit $a): array
    {
        $n = self::nama($a);

        return array_values(array_filter([
            self::jasa($a) ? ['peran' => self::PJO, 'kunci' => 'pjo', 'nama' => $n['pjo']] : null,
            ['peran' => self::labelKtt($a), 'kunci' => 'ktt', 'nama' => $n['ktt']],
        ]));
    }
}
