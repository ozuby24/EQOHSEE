<?php

namespace App\Support\Studio;

/**
 * Template bawaan tiap jenis dokumen Studio.
 *
 * Bentuknya diambil dari dokumen nyata, bukan dari buku teks:
 *
 * - SOP: format MHU-SOP-PPP 03 (Pengawasan Pembuatan Settling Pond,
 *   rev 2, Desember 2024) — kop terkendali, lalu A Definisi, B Ruang
 *   Lingkup, C Tujuan, D Referensi, E Tanggung Jawab, F Prosedur
 *   (penjelasan aktivitas, dokumen pendukung, PIC), G Dokumen Terkait,
 *   H Alur Proses.
 * - Instruksi Kerja: judul, tujuan, alat dan bahan termasuk APD,
 *   langkah kerja bernomor (struktur umum WI).
 * - IBPR/HIRADC dan JSEA: bab Risk Assessment dan Job Safety Analysis
 *   pada HSE Plan kontraktor — bahaya per langkah, penilaian awal,
 *   pengendalian menurut hierarki, risiko sisa.
 *
 * `jenisRegister` adalah jenis pada register ISO & Dokumen tempat
 * dokumen ini terbit (lihat App\Support\Dokumen::JENIS), dan
 * `pengesah` mengikuti piramida dokumen: dokumen level II disahkan
 * KTT/PJO, level III oleh Dept Head.
 *
 * Tiap bagian: kunci, huruf (penomoran pada lembar cetak), judul,
 * tipe (teks | tabel), wajib, petunjuk (untuk penyusun dan untuk AI),
 * dan — bagi tabel — kolomnya.
 */
final class Template
{
    public const JENIS = ['sop', 'ik', 'ibpr', 'jsea'];

    /** Lima tingkat hierarki pengendalian, urut dari yang paling efektif. */
    public const HIERARKI = ['Eliminasi', 'Substitusi', 'Rekayasa', 'Administratif', 'APD'];

    /** Kondisi aktivitas pada IBPR. */
    public const KONDISI = ['Rutin', 'Non-rutin', 'Darurat'];

    /** @return array<string,array<string,mixed>> */
    public static function semua(): array
    {
        return [
            'sop' => [
                'label' => 'Standard Operating Procedure',
                'singkat' => 'SOP',
                'kode' => 'SOP',
                'level' => 'II',
                'jenisRegister' => 'Prosedur',
                'kop' => 'STANDARD OPERATING PROCEDURE',
                'pengesah' => 'KTT / PJO',
                'ket' => 'Langkah proses dari awal sampai akhir, lengkap dengan tanggung jawab dan dokumen pendukung.',
                'bagian' => [
                    ['kunci' => 'definisi', 'huruf' => 'A', 'judul' => 'Definisi', 'tipe' => 'tabel', 'wajib' => true,
                     'petunjuk' => 'Istilah teknis dan singkatan yang dipakai di dokumen ini beserta artinya.',
                     'kolom' => [['kunci' => 'istilah', 'label' => 'Istilah'], ['kunci' => 'arti', 'label' => 'Arti']]],
                    ['kunci' => 'ruang_lingkup', 'huruf' => 'B', 'judul' => 'Ruang Lingkup', 'tipe' => 'teks', 'wajib' => true,
                     'petunjuk' => 'Departemen, area, dan pekerjaan yang diatur prosedur ini, termasuk bila dikerjakan kontraktor.'],
                    ['kunci' => 'tujuan', 'huruf' => 'C', 'judul' => 'Tujuan', 'tipe' => 'teks', 'wajib' => true,
                     'petunjuk' => 'Mengapa prosedur ini dibuat dan apa yang dipastikannya, satu tujuan per baris.'],
                    ['kunci' => 'referensi', 'huruf' => 'D', 'judul' => 'Referensi', 'tipe' => 'tabel', 'wajib' => true,
                     'petunjuk' => 'Peraturan, standar, dan klausul ISO yang menjadi dasar prosedur ini.',
                     'kolom' => [['kunci' => 'acuan', 'label' => 'Peraturan / standar']]],
                    ['kunci' => 'tanggung_jawab', 'huruf' => 'E', 'judul' => 'Tanggung Jawab', 'tipe' => 'tabel', 'wajib' => true,
                     'petunjuk' => 'Tiap posisi yang terlibat dan tanggung jawabnya dalam prosedur ini.',
                     'kolom' => [['kunci' => 'posisi', 'label' => 'Posisi'], ['kunci' => 'tugas', 'label' => 'Tanggung jawab']]],
                    ['kunci' => 'prosedur', 'huruf' => 'F', 'judul' => 'Prosedur', 'tipe' => 'tabel', 'wajib' => true,
                     'petunjuk' => 'Langkah kerja berurutan. Tiap langkah: aktivitas dalam kalimat perintah, penjelasannya, dokumen pendukung, dan PIC.',
                     'kolom' => [
                         ['kunci' => 'aktivitas', 'label' => 'Aktivitas'],
                         ['kunci' => 'penjelasan', 'label' => 'Penjelasan'],
                         ['kunci' => 'dokumen', 'label' => 'Dokumen pendukung'],
                         ['kunci' => 'pic', 'label' => 'PIC'],
                     ]],
                    ['kunci' => 'dokumen_terkait', 'huruf' => 'G', 'judul' => 'Dokumen Terkait', 'tipe' => 'teks', 'wajib' => false,
                     'petunjuk' => 'Formulir, IK, IBPR, dan SOP lain yang dipakai bersama prosedur ini.'],
                    ['kunci' => 'alur', 'huruf' => 'H', 'judul' => 'Alur Proses', 'tipe' => 'teks', 'wajib' => false,
                     'petunjuk' => 'Ringkasan alur dan titik keputusan (ya/tidak) dari langkah prosedur.'],
                ],
            ],
            'ik' => [
                'label' => 'Instruksi Kerja',
                'singkat' => 'IK',
                'kode' => 'IK',
                'level' => 'III',
                'jenisRegister' => 'Instruksi Kerja',
                'kop' => 'INSTRUKSI KERJA',
                'pengesah' => 'Dept Head',
                'ket' => 'Cara teknis melakukan satu tugas, langkah demi langkah, dengan alat dan APD-nya.',
                'bagian' => [
                    ['kunci' => 'tujuan', 'huruf' => '1', 'judul' => 'Tujuan', 'tipe' => 'teks', 'wajib' => true,
                     'petunjuk' => 'Tujuan teknis instruksi kerja ini secara ringkas.'],
                    ['kunci' => 'alat_bahan', 'huruf' => '2', 'judul' => 'Alat, Bahan, dan APD', 'tipe' => 'tabel', 'wajib' => true,
                     'petunjuk' => 'Semua alat, bahan, dan APD yang harus siap sebelum pekerjaan dimulai.',
                     'kolom' => [['kunci' => 'nama', 'label' => 'Alat / bahan / APD'], ['kunci' => 'keterangan', 'label' => 'Keterangan']]],
                    ['kunci' => 'langkah', 'huruf' => '3', 'judul' => 'Langkah Kerja', 'tipe' => 'tabel', 'wajib' => true,
                     'petunjuk' => 'Langkah rinci berurutan, satu tindakan per langkah, dalam kalimat perintah.',
                     'kolom' => [['kunci' => 'langkah', 'label' => 'Langkah'], ['kunci' => 'keterangan', 'label' => 'Keterangan / titik kritis']]],
                    ['kunci' => 'peringatan', 'huruf' => '4', 'judul' => 'Peringatan Keselamatan', 'tipe' => 'teks', 'wajib' => false,
                     'petunjuk' => 'Larangan dan peringatan yang harus diketahui pekerja sebelum mulai.'],
                ],
            ],
            'ibpr' => [
                'label' => 'IBPR / HIRADC',
                'singkat' => 'IBPR',
                'kode' => 'IBPR',
                'level' => 'II',
                'jenisRegister' => 'Prosedur',
                'kop' => 'IDENTIFIKASI BAHAYA DAN PENILAIAN RISIKO',
                'pengesah' => 'KTT / PJO',
                'ket' => 'Bahaya dan risiko tiap aktivitas, penilaian awal, pengendalian menurut hierarki, dan risiko sisa.',
                'bagian' => [
                    ['kunci' => 'lingkup', 'huruf' => '1', 'judul' => 'Lingkup Penilaian', 'tipe' => 'teks', 'wajib' => true,
                     'petunjuk' => 'Area, proses, dan aktivitas yang dinilai, serta tim penilai.'],
                    ['kunci' => 'risiko', 'huruf' => '2', 'judul' => 'Register Bahaya dan Risiko', 'tipe' => 'tabel', 'wajib' => true,
                     'petunjuk' => 'Satu baris per bahaya. Kemungkinan dan keparahan 1–5. Pengendalian urut dari eliminasi sampai APD.',
                     'kolom' => [
                         ['kunci' => 'aktivitas', 'label' => 'Aktivitas'],
                         ['kunci' => 'kondisi', 'label' => 'Kondisi', 'pilihan' => self::KONDISI],
                         ['kunci' => 'bahaya', 'label' => 'Bahaya'],
                         ['kunci' => 'risiko', 'label' => 'Risiko'],
                         ['kunci' => 'k_awal', 'label' => 'K awal', 'angka' => true],
                         ['kunci' => 'p_awal', 'label' => 'P awal', 'angka' => true],
                         ['kunci' => 'pengendalian', 'label' => 'Pengendalian'],
                         ['kunci' => 'hierarki', 'label' => 'Hierarki', 'pilihan' => self::HIERARKI],
                         ['kunci' => 'k_sisa', 'label' => 'K sisa', 'angka' => true],
                         ['kunci' => 'p_sisa', 'label' => 'P sisa', 'angka' => true],
                         ['kunci' => 'pic', 'label' => 'PIC'],
                     ]],
                ],
            ],
            'jsea' => [
                'label' => 'JSEA / JSA',
                'singkat' => 'JSEA',
                'kode' => 'JSEA',
                'level' => 'III',
                'jenisRegister' => 'Instruksi Kerja',
                'kop' => 'JOB SAFETY ENVIRONMENT ANALYSIS',
                'pengesah' => 'Dept Head',
                'ket' => 'Bahaya keselamatan dan aspek lingkungan tiap langkah pekerjaan, beserta pengendaliannya.',
                'bagian' => [
                    ['kunci' => 'pekerjaan', 'huruf' => '1', 'judul' => 'Data Pekerjaan', 'tipe' => 'teks', 'wajib' => true,
                     'petunjuk' => 'Nama pekerjaan, lokasi, peralatan utama, izin kerja yang dibutuhkan, dan tim pelaksana.'],
                    ['kunci' => 'apd', 'huruf' => '2', 'judul' => 'APD Wajib', 'tipe' => 'teks', 'wajib' => true,
                     'petunjuk' => 'APD yang wajib dipakai seluruh tim selama pekerjaan.'],
                    ['kunci' => 'langkah', 'huruf' => '3', 'judul' => 'Analisis per Langkah', 'tipe' => 'tabel', 'wajib' => true,
                     'petunjuk' => 'Tiap langkah: bahaya keselamatan, aspek lingkungan, pengendalian, dan penanggung jawab.',
                     'kolom' => [
                         ['kunci' => 'langkah', 'label' => 'Langkah'],
                         ['kunci' => 'bahaya', 'label' => 'Bahaya'],
                         ['kunci' => 'lingkungan', 'label' => 'Aspek lingkungan'],
                         ['kunci' => 'pengendalian', 'label' => 'Pengendalian'],
                         ['kunci' => 'pj', 'label' => 'Penanggung jawab'],
                     ]],
                ],
            ],
        ];
    }

    public static function ada(?string $jenis): bool
    {
        return $jenis !== null && in_array($jenis, self::JENIS, true);
    }

    /** @return array<string,mixed> */
    public static function jenis(string $jenis): array
    {
        return self::semua()[$jenis] ?? throw new \InvalidArgumentException("Jenis dokumen Studio tidak dikenal: {$jenis}");
    }

    /** @return array<string,mixed>|null */
    public static function bagian(string $jenis, string $kunci): ?array
    {
        foreach (self::jenis($jenis)['bagian'] as $b) {
            if ($b['kunci'] === $kunci) return $b;
        }

        return null;
    }

    /** Kunci kolom sebuah bagian tabel. @return list<string> */
    public static function kolom(array $bagian): array
    {
        return array_column($bagian['kolom'] ?? [], 'kunci');
    }

    /**
     * Rapikan baris tabel ke kolom templatenya: kolom asing dibuang,
     * kolom yang hilang diisi kosong, nilai dipotong, dan baris kosong
     * dibuang. Dipakai untuk isian penyusun DAN keluaran AI — keduanya
     * sama-sama tidak dipercaya bentuknya.
     *
     * @return list<array<string,string>>
     */
    public static function rapikanBaris(array $bagian, mixed $baris, int $maks = 120): array
    {
        $kolom = $bagian['kolom'] ?? [];
        $keluar = [];

        foreach (array_slice(is_array($baris) ? array_values($baris) : [], 0, $maks) as $b) {
            if (!is_array($b)) continue;

            $r = [];
            $isi = false;
            foreach ($kolom as $k) {
                $v = $b[$k['kunci']] ?? '';
                if (is_array($v)) $v = implode('; ', array_filter(array_map(fn ($x) => is_scalar($x) ? (string) $x : '', $v)));
                $v = mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, 2000);

                if (!empty($k['angka'])) {
                    $n = (int) $v;
                    $v = $n >= 1 && $n <= 5 ? (string) $n : '';
                }
                if (!empty($k['pilihan']) && $v !== '' && !in_array($v, $k['pilihan'], true)) {
                    $v = self::pilihanTerdekat($k['pilihan'], $v);
                }

                if ($v !== '') $isi = true;
                $r[$k['kunci']] = $v;
            }

            if ($isi) $keluar[] = $r;
        }

        return $keluar;
    }

    private static function pilihanTerdekat(array $pilihan, string $v): string
    {
        foreach ($pilihan as $p) {
            if (mb_strtolower($p) === mb_strtolower($v) || str_starts_with(mb_strtolower($v), mb_strtolower($p))) return $p;
        }

        return '';
    }

    /** Untuk layar: daftar jenis yang dapat dipilih. @return list<array<string,string>> */
    public static function pilihan(): array
    {
        $keluar = [];
        foreach (self::semua() as $k => $t) {
            $keluar[] = ['nilai' => $k, 'label' => $t['label'], 'singkat' => $t['singkat'],
                         'level' => $t['level'], 'ket' => $t['ket'], 'pengesah' => $t['pengesah']];
        }

        return $keluar;
    }
}
