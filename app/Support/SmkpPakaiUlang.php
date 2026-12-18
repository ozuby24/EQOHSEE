<?php

namespace App\Support;

use App\Models\SmkpAudit;
use App\Models\SmkpFinding;

/**
 * Pakai audit sebelumnya sebagai acuan Tahap I (port DBEST #27): isian
 * Berita Acara Tahapan Awal yang biasanya tetap dari tahun ke tahun disalin
 * dari audit lain, biasanya audit tahun lalu perusahaan yang sama, lalu
 * disesuaikan auditor.
 *
 * Yang melekat pada pelaksanaan tahun berjalan tidak ikut: tanggal kontak,
 * nomor dan tanggal surat, SK auditor, data kinerja (B), kecukupan
 * dokumentasi (E), tanggal dan hasil penentuan kelayakan, masukan pemangku
 * kepentingan, serta tanggal Berita Acara. Periode audit digeser sesuai
 * selisih tahun. Tim audit dan Top Risks ada di Rencana Audit, yang punya
 * pakai ulang sendiri (RencanaImporController).
 */
final class SmkpPakaiUlang
{
    /** Bagian yang dapat disalin: kode => [huruf, judul, keterangan]. */
    public const BAGIAN = [
        'a' => ['A', 'Kontak awal dan data perusahaan', 'Sifat dan media kontak, wakil auditi dan jabatannya, perizinan, alamat kantor dan site, periode audit (tahunnya digeser).'],
        'c' => ['C', 'Kelayakan audit', 'Isian ketujuh indikator. Tanggal dan hasil penentuan kelayakan diisi baru.'],
        'd' => ['D', 'Hari kerja audit', 'Jumlah pekerja, kelas risiko, hari kerja dasar, jumlah auditor, dan faktor penyesuaian.'],
        'f' => ['F', 'Persiapan audit lapangan', 'Data trend, jenis peralatan dan key leading indicator (angkanya diisi baru), bukti integritas, nomor formulir rapat, dan hasil audit tahun lalu.'],
    ];

    public const KUNCI_A = ['sifat_kontak', 'media_kontak', 'wakil_auditi', 'jabatan_wakil', 'izin', 'alamat', 'alamat_site', 'periode'];

    public const KUNCI_D = ['jumlah_pekerja', 'kelas_risiko', 'mandays_dasar', 'jumlah_auditor', 'penyesuaian'];

    public const KUNCI_F = ['bukti_integritas', 'form_rapat'];

    /** Jumlah isian per bagian pada audit sumber. */
    public static function ringkas(SmkpAudit $a): array
    {
        $p = (array) ($a->permulaan ?? []);
        $x = (array) ($p['persiapan'] ?? []);
        $ada = fn (array $kunci) => count(array_filter($kunci, fn ($k) => self::teks($p[$k] ?? '') !== ''));
        $tren = 0;
        foreach ((array) ($x['tren'] ?? []) as $baris) $tren += count(array_filter((array) $baris, fn ($t) => self::teks($t) !== ''));

        return [
            'a' => $ada(self::KUNCI_A),
            'c' => count(array_filter((array) ($p['kelayakan'] ?? []), fn ($v) => self::teks($v) !== '')),
            'd' => $ada(['jumlah_pekerja', 'kelas_risiko']),
            'f' => $tren + count(self::nama($x['peralatan'] ?? [], 'jenis')) + count(self::nama($x['kli'] ?? [], 'indikator')) + $ada(self::KUNCI_F),
        ];
    }

    public static function adaIsi(SmkpAudit $a): bool
    {
        return array_sum(self::ringkas($a)) > 0;
    }

    /**
     * Audit perusahaan yang sama dengan tahun terdekat sebelum $tahun (bawaan:
     * tahun audit tujuan) yang Tahap I-nya berisi. Audit tujuan yang belum
     * tersimpan cukup diberi company_id dan tahun.
     */
    public static function terakhir(SmkpAudit $tujuan, ?int $tahun = null): ?SmkpAudit
    {
        $q = SmkpAudit::query()
            ->where('company_id', $tujuan->company_id)
            ->where('tahun', '<', $tahun ?? (int) $tujuan->tahun)
            ->whereNotNull('permulaan')
            ->orderByDesc('tahun')->orderByDesc('id');
        if ($tujuan->exists) $q->whereKeyNot($tujuan->getKey());

        return $q->limit(5)->get()->first(fn (SmkpAudit $a) => self::adaIsi($a));
    }

    /** Geser tahun empat digit (2000-2099): "1 Januari - 31 Desember 2025" +1 menjadi 2026. */
    public static function geserTahun(string $teks, int $selisih): string
    {
        if (!$selisih) return $teks;

        return (string) preg_replace_callback('/\b(20\d{2})\b/', fn ($m) => (string) ((int) $m[1] + $selisih), $teks);
    }

    /** Ringkasan hasil audit untuk "Data Audit Internal SMKP tahun lalu" (bagian F). */
    public static function hasilAudit(SmkpAudit $a): array
    {
        $r = $a->rekap();
        $temuan = $a->findings()->get(['jenis', 'status']);
        $isi = ['nilai' => $r['dinilai'] > 0 ? number_format((float) $r['skor'], 2, ',', '.').' ('.($r['tingkat']['label'] ?? '').')' : ''];
        foreach (array_keys(SmkpFinding::KATEGORI) as $k) {
            $t = $temuan->where('jenis', $k);
            $isi[$k] = $t->isEmpty() ? 'Tidak ada ketidaksesuaian' : $t->where('status', 'Closed')->count().' dari '.$t->count().' ketidaksesuaian selesai (Closed)';
        }

        return $isi;
    }

    /**
     * Isian Tahap I dari $sumber untuk audit tahun $tahunTujuan, per bagian.
     * Hanya isian yang terisi di sumber yang dikirim, agar tidak menghapus
     * isian tujuan. Angka unjuk kerja peralatan dan status key leading
     * indicator berlaku per tahun, jadi hanya namanya yang ikut.
     */
    public static function isiTahap1(SmkpAudit $sumber, int $tahunTujuan): array
    {
        $p = (array) ($sumber->permulaan ?? []);
        $x = (array) ($p['persiapan'] ?? []);
        $selisih = $tahunTujuan - (int) $sumber->tahun;
        $isi = ['a' => [], 'c' => [], 'd' => [], 'f' => []];

        foreach (self::KUNCI_A as $k) {
            $v = self::teks($p[$k] ?? '');
            if ($v !== '') $isi['a'][$k] = $k === 'periode' ? self::geserTahun($v, $selisih) : $v;
        }

        foreach (array_keys(SmkpTahap::indikatorKelayakan()) as $k) {
            $v = self::teks($p['kelayakan'][$k] ?? '');
            if ($v !== '') $isi['c']['kelayakan'][$k] = $v;
        }

        // Hari kerja mengikuti jumlah pekerja dan kelas risiko: tanpa keduanya, bagian D tidak disalin.
        if (self::teks($p['jumlah_pekerja'] ?? '') !== '' || self::teks($p['kelas_risiko'] ?? '') !== '') {
            foreach (self::KUNCI_D as $k) {
                $v = self::teks($p[$k] ?? '');
                if ($v !== '') $isi['d'][$k] = $v;
            }
            $faktor = (array) ($p['faktor'] ?? []);
            if (array_filter($faktor, fn ($v) => filter_var($v, FILTER_VALIDATE_BOOLEAN))) {
                foreach (array_keys(SmkpTahap::faktorPenyesuaian()) as $k) $isi['d']['faktor'][$k] = filter_var($faktor[$k] ?? false, FILTER_VALIDATE_BOOLEAN);
            }
        }

        $tren = [];
        foreach (array_keys(SmkpTahap::trenData()) as $k) {
            $baris = array_values(array_filter(array_map(fn ($t) => self::teks($t), (array) ($x['tren'][$k] ?? [])), fn ($t) => $t !== ''));
            if ($baris) $tren[$k] = $baris;
        }
        if ($tren) $isi['f']['tren'] = $tren;
        if ($alat = self::nama($x['peralatan'] ?? [], 'jenis')) $isi['f']['peralatan'] = array_map(fn ($n) => ['jenis' => $n, 'pa' => '', 'ma' => ''], $alat);
        if ($kli = self::nama($x['kli'] ?? [], 'indikator')) $isi['f']['kli'] = array_map(fn ($n) => ['indikator' => $n, 'status' => ''], $kli);
        foreach (self::KUNCI_F as $k) {
            $v = self::teks($p[$k] ?? '');
            if ($v !== '') $isi['f'][$k] = $v;
        }
        // Data audit tahun lalu hanya bila sumbernya tepat tahun sebelumnya.
        if ($selisih === 1) $isi['f']['audit_lalu'] = self::hasilAudit($sumber);

        return array_filter($isi);
    }

    /**
     * Terapkan isian bagian terpilih ke permulaan audit (dipakai saat audit
     * baru dibuat dari audit terakhir). Isian tujuan yang sudah terisi tetap.
     */
    public static function terapkan(array $permulaan, array $isi, array $bagian): array
    {
        $p = $permulaan;
        foreach (array_intersect(array_keys(self::BAGIAN), $bagian) as $kode) {
            foreach ((array) ($isi[$kode] ?? []) as $k => $v) {
                if ($k === 'tren' || $k === 'peralatan' || $k === 'kli' || $k === 'audit_lalu') {
                    $lama = (array) ($p['persiapan'][$k] ?? []);
                    if (!self::berisi($lama)) $p['persiapan'][$k] = $v;
                } elseif (is_array($v)) {
                    foreach ($v as $kk => $vv) {
                        if (!self::berisi($p[$k][$kk] ?? null)) $p[$k][$kk] = $vv;
                    }
                } elseif (!self::berisi($p[$k] ?? null)) {
                    $p[$k] = $v;
                }
            }
        }

        return $p;
    }

    private static function teks(mixed $v): string
    {
        return is_scalar($v) ? trim((string) $v) : '';
    }

    /** @return list<string> nama baris tabel yang terisi */
    private static function nama(mixed $rows, string $kunci): array
    {
        return array_values(array_filter(array_map(fn ($b) => self::teks(((array) $b)[$kunci] ?? ''), is_array($rows) ? $rows : []), fn ($t) => $t !== ''));
    }

    private static function berisi(mixed $v): bool
    {
        if (is_bool($v)) return $v;
        if (is_array($v)) {
            foreach ($v as $x) if (self::berisi($x)) return true;

            return false;
        }

        return self::teks($v) !== '';
    }
}
