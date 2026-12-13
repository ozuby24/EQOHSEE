<?php

namespace App\Support\Studio;

use App\Models\Studio\Dokumen;
use App\Support\RisikoLapangan;

/**
 * Periksa kelengkapan dokumen Studio — aturan tetap, tanpa AI.
 *
 * Sengaja tidak memakai AI: pemeriksaan yang menentukan boleh-tidaknya
 * dokumen diajukan harus memberi jawaban yang sama setiap kali dijalankan,
 * dan harus jalan walau pemasangan ini tidak punya kunci AI sama sekali.
 *
 * Tiga tingkat temuan:
 * - kritis: dokumen belum boleh diajukan (bagian wajib kosong, langkah
 *   tanpa PIC, baris IBPR tanpa bahaya atau pengendalian);
 * - sedang: boleh diajukan, tetapi pemeriksa hampir pasti menanyakannya;
 * - saran: perbaikan mutu.
 */
final class Kelengkapan
{
    /** Singkatan umum yang tidak perlu didefinisikan ulang di tiap dokumen. */
    private const SINGKATAN_UMUM = [
        'SOP', 'IK', 'WI', 'APD', 'PIC', 'K3', 'HSE', 'ISO', 'PT', 'UU', 'PP', 'NO', 'KTT', 'PJO', 'IBPR',
        'JSA', 'JSEA', 'OHSE', 'SMKP', 'ESDM', 'RI', 'CV', 'QR', 'GPS', 'ID', 'OK', 'HP', 'PDF',
    ];

    /**
     * @return array{skor:int,bolehAjukan:bool,temuan:list<array{tingkat:string,bagian:?string,uraian:string}>,lengkap:array<string,bool>}
     */
    public static function periksa(Dokumen $d): array
    {
        $t = $d->template();
        $isi = $d->bagian->keyBy('kunci');
        $temuan = [];
        $lengkap = [];

        foreach ($t['bagian'] as $b) {
            $bagian = $isi[$b['kunci']] ?? null;
            $kosong = !$bagian || $bagian->kosong();
            $lengkap[$b['kunci']] = !$kosong;

            if ($kosong && $b['wajib']) {
                $temuan[] = self::temuan('kritis', $b['judul'], 'Bagian wajib ini masih kosong.');
            }
        }

        $baris = fn (string $k) => (array) ($isi[$k]->baris ?? []);

        if ($d->jenis === 'sop') {
            foreach ($baris('prosedur') as $i => $r) {
                if (trim((string) ($r['pic'] ?? '')) === '') {
                    $temuan[] = self::temuan('kritis', 'Prosedur', 'Langkah '.($i + 1).' belum punya PIC.');
                }
                if (trim((string) ($r['aktivitas'] ?? '')) === '') {
                    $temuan[] = self::temuan('kritis', 'Prosedur', 'Langkah '.($i + 1).' belum menyebut aktivitasnya.');
                }
            }

            $posisi = array_map(fn ($r) => mb_strtolower(trim((string) ($r['posisi'] ?? ''))), $baris('tanggung_jawab'));
            foreach ($baris('prosedur') as $i => $r) {
                $pic = mb_strtolower(trim((string) ($r['pic'] ?? '')));
                if ($pic !== '' && $posisi && !self::disebut($pic, $posisi)) {
                    $temuan[] = self::temuan('sedang', 'Tanggung Jawab',
                        'PIC langkah '.($i + 1).' ("'.trim((string) $r['pic']).'") belum tercantum di Tanggung Jawab.');
                }
            }

            $istilah = array_map(fn ($r) => mb_strtoupper(trim((string) ($r['istilah'] ?? ''))), $baris('definisi'));
            foreach (self::singkatanTanpaDefinisi($d, $istilah) as $s) {
                $temuan[] = self::temuan('saran', 'Definisi', "Singkatan {$s} dipakai tetapi belum ada di Definisi.");
            }
        }

        if ($d->jenis === 'ik') {
            foreach ($baris('langkah') as $i => $r) {
                if (trim((string) ($r['langkah'] ?? '')) === '') {
                    $temuan[] = self::temuan('kritis', 'Langkah Kerja', 'Langkah '.($i + 1).' kosong.');
                }
            }
            $apd = collect($baris('alat_bahan'))->contains(fn ($r) => preg_match('/\b(APD|helm|sepatu|sarung tangan|kacamata|rompi|masker)\b/i',
                (string) ($r['nama'] ?? '').' '.(string) ($r['keterangan'] ?? '')));
            if (!$apd) {
                $temuan[] = self::temuan('sedang', 'Alat, Bahan, dan APD', 'Belum ada APD yang disebutkan.');
            }
        }

        if ($d->jenis === 'ibpr') {
            foreach ($baris('risiko') as $i => $r) {
                $n = 'Baris '.($i + 1);
                foreach (['bahaya' => 'bahaya', 'pengendalian' => 'pengendalian'] as $k => $nama) {
                    if (trim((string) ($r[$k] ?? '')) === '') $temuan[] = self::temuan('kritis', 'Register Bahaya dan Risiko', "{$n} belum punya {$nama}.");
                }
                if (!self::nilai($r['k_awal'] ?? null) || !self::nilai($r['p_awal'] ?? null)) {
                    $temuan[] = self::temuan('kritis', 'Register Bahaya dan Risiko', "{$n}: kemungkinan dan keparahan awal harus 1–5.");
                }
                if (!self::nilai($r['k_sisa'] ?? null) || !self::nilai($r['p_sisa'] ?? null)) {
                    $temuan[] = self::temuan('sedang', 'Register Bahaya dan Risiko', "{$n}: risiko sisa belum dinilai.");
                } elseif (RisikoLapangan::pita((int) $r['k_sisa'], (int) $r['p_sisa']) === 'ekstrem') {
                    $temuan[] = self::temuan('kritis', 'Register Bahaya dan Risiko',
                        "{$n}: risiko sisa masih Ekstrem. Tambah pengendalian sebelum diajukan.");
                }
                if (trim((string) ($r['pic'] ?? '')) === '') $temuan[] = self::temuan('sedang', 'Register Bahaya dan Risiko', "{$n} belum punya PIC.");
            }
        }

        if ($d->jenis === 'jsea') {
            foreach ($baris('langkah') as $i => $r) {
                $n = 'Langkah '.($i + 1);
                if (trim((string) ($r['bahaya'] ?? '')) === '') $temuan[] = self::temuan('kritis', 'Analisis per Langkah', "{$n} belum punya bahaya.");
                if (trim((string) ($r['pengendalian'] ?? '')) === '') $temuan[] = self::temuan('kritis', 'Analisis per Langkah', "{$n} belum punya pengendalian.");
                if (trim((string) ($r['pj'] ?? '')) === '') $temuan[] = self::temuan('sedang', 'Analisis per Langkah', "{$n} belum punya penanggung jawab.");
            }
        }

        $wajib = collect($t['bagian'])->where('wajib', true);
        $terisi = $wajib->filter(fn ($b) => $lengkap[$b['kunci']] ?? false)->count();
        $skorBagian = $wajib->count() ? $terisi / $wajib->count() * 100 : 100;
        $potong = collect($temuan)->sum(fn ($x) => ['kritis' => 10, 'sedang' => 4, 'saran' => 1][$x['tingkat']]);
        $skor = (int) max(0, min(100, round($skorBagian - min(60, $potong))));

        return [
            'skor'        => $skor,
            'bolehAjukan' => !collect($temuan)->contains('tingkat', 'kritis'),
            'temuan'      => $temuan,
            'lengkap'     => $lengkap,
        ];
    }

    private static function temuan(string $tingkat, ?string $bagian, string $uraian): array
    {
        return ['tingkat' => $tingkat, 'bagian' => $bagian, 'uraian' => $uraian];
    }

    private static function nilai(mixed $v): bool
    {
        $n = (int) $v;

        return $n >= 1 && $n <= 5;
    }

    /** @param list<string> $posisi */
    private static function disebut(string $pic, array $posisi): bool
    {
        foreach ($posisi as $p) {
            if ($p !== '' && (str_contains($p, $pic) || str_contains($pic, $p))) return true;
        }

        return false;
    }

    /**
     * Singkatan huruf kapital (2–6 huruf) di bagian teks dan tabel yang
     * belum ada di Definisi. Paling banyak lima, supaya daftar temuan
     * tidak tenggelam oleh satu dokumen yang penuh kode.
     *
     * @param  list<string>  $istilah
     * @return list<string>
     */
    private static function singkatanTanpaDefinisi(Dokumen $d, array $istilah): array
    {
        $teks = '';
        foreach ($d->bagian as $b) {
            if ($b->kunci === 'definisi') continue;
            $teks .= ' '.$b->teks;
            foreach ((array) $b->baris as $r) $teks .= ' '.implode(' ', array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) $r));
        }

        preg_match_all('/\b[A-Z]{2,6}\b/u', $teks, $m);

        $didefinisikan = [];
        foreach ($istilah as $i) {
            foreach (preg_split('/[^A-Z0-9]+/', $i) ?: [] as $k) if ($k !== '') $didefinisikan[$k] = true;
        }

        $keluar = [];
        foreach (array_unique($m[0]) as $s) {
            if (in_array($s, self::SINGKATAN_UMUM, true) || isset($didefinisikan[$s])) continue;
            $keluar[] = $s;
            if (count($keluar) >= 5) break;
        }

        return $keluar;
    }
}
