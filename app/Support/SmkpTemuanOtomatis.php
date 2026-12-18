<?php

namespace App\Support;

use App\Models\SmkpAudit;
use App\Models\SmkpFinding;
use App\Models\SmkpTindakLanjut;
use Illuminate\Support\Collection;

/**
 * Temuan ketidaksesuaian otomatis dari penilaian SMKP (port DBEST #37).
 *
 * Butir yang nilainya Minor (50 sampai kurang dari 100%) atau Mayor (kurang
 * dari 50%) menurut Smkp::temuan langsung menjadi temuan bernomor ketika
 * penilaian elemen disimpan, sehingga ikut Formulir Ketidaksesuaian,
 * Rekapitulasi, RTL, dan Laporan Audit tanpa tombol Angkat.
 *
 * Temuan otomatis menyimpan sidik isiannya (kolom sidik_otomatis). Selama
 * isiannya sama, belum pernah disimpan lewat formulir temuan, belum Closed,
 * dan belum ada kiriman tindak lanjut, temuan itu mengikuti nilai: uraian dan
 * kategorinya diperbarui, dan temuan dihapus bila butirnya kini sesuai.
 * Temuan yang sudah disunting, Kritikal, observasi, atau dicatat manual tidak
 * diubah; bila nilainya kini sesuai, temuan itu diberi tanda untuk ditinjau.
 */
final class SmkpTemuanOtomatis
{
    /** Kategori yang diturunkan dari nilai. */
    public const JENIS = ['mayor', 'minor'];

    /** Penanda temuan otomatis yang sudah disimpan auditor lewat formulir temuan. */
    public const DISUNTING = 'disunting';

    /** Isian yang dapat disunting; bila berubah, temuan tidak lagi mengikuti nilai. */
    public const ISIAN = [
        'uraian', 'bukti', 'lokasi', 'divisi', 'departemen', 'deskripsi', 'akar_masalah', 'tindakan',
        'bukti_perbaikan', 'penanggung_jawab', 'target_selesai', 'tanggal_selesai', 'status', 'verifikasi',
        'nomor_tindak_lanjut',
    ];

    public static function sidik(SmkpFinding $t): string
    {
        $isi = [];
        foreach (self::ISIAN as $k) {
            $v = $t->getAttribute($k);
            if ($v instanceof \DateTimeInterface) $v = $v->format('Y-m-d');
            $isi[] = trim((string) $v);
        }

        return sha1(serialize($isi));
    }

    /** Auditor menyimpan formulir temuan: temuan otomatis itu tidak lagi mengikuti nilai. */
    public static function tandaiDisunting(SmkpFinding $t): void
    {
        if (trim((string) $t->sidik_otomatis) !== '') $t->forceFill(['sidik_otomatis' => self::DISUNTING]);
    }

    /** [id temuan => true] untuk temuan yang sudah memiliki kiriman tindak lanjut. */
    public static function punyaTindakLanjut(Collection $temuan): array
    {
        $id = $temuan->pluck('id')->all();
        if (!$id) return [];

        return array_fill_keys(SmkpTindakLanjut::whereIn('finding_id', $id)->distinct()->pluck('finding_id')->all(), true);
    }

    /** Temuan otomatis yang belum disunting, belum Closed, dan tanpa tindak lanjut. */
    public static function utuh(SmkpFinding $t, array $punyaTl): bool
    {
        $sidik = trim((string) $t->sidik_otomatis);

        return $sidik !== '' && $sidik !== self::DISUNTING
            && $t->status !== 'Closed'
            && in_array((string) $t->jenis, self::JENIS, true)
            && !isset($punyaTl[$t->id])
            && hash_equals($sidik, self::sidik($t));
    }

    /**
     * Isian bawaan temuan dari baris Smkp::temuan. Akar masalah dibiarkan
     * kosong: catatan auditor hanya catatan penilaian dan tidak dipakai
     * merumuskan temuan dan CAR (port DBEST #42).
     */
    private static function isiBawaan(array $u): array
    {
        return [
            'uraian'       => (string) $u['uraian'],
            'akar_masalah' => null,
        ];
    }

    /**
     * Selaraskan temuan dengan hasil penilaian. $elemen ('I'..'VII') membatasi
     * pada butir satu elemen; null = seluruh audit. Dipanggil di dalam transaksi
     * yang mengunci baris audit. $berubah = kode butir yang nilainya berubah;
     * bila diberikan, hanya ketidaksesuaian yang memuat butir itu yang
     * diangkat sebagai temuan baru (temuan yang dihapus auditor tidak muncul
     * lagi selama nilainya tetap). null = seluruh ketidaksesuaian diangkat.
     *
     * @return array{baru:int, ubah:int, hapus:int}
     */
    public static function sinkron(SmkpAudit $audit, ?string $elemen = null, ?array $berubah = null): array
    {
        $awalan = $elemen ? $elemen.'.' : '';
        $cocok = fn ($kode) => $awalan === '' || str_starts_with((string) $kode, $awalan);

        $usul = [];
        foreach (Smkp::temuan($audit->hasil ?? []) as $u) {
            if ($cocok($u['kode'])) $usul[(string) $u['kode']] = $u;
        }

        $semua = $audit->findings()->lockForUpdate()->get();
        $punyaTl = self::punyaTindakLanjut($semua);
        $ubah = $hapus = 0;
        foreach ($semua as $t) {
            if (!$cocok($t->kode_kriteria) || !self::utuh($t, $punyaTl)) continue;

            $u = $usul[(string) $t->kode_kriteria] ?? null;
            if ($u === null) {
                $t->delete();   // pengingat ikut terhapus (cascade)
                $hapus++;
                continue;
            }
            $t->fill(self::isiBawaan($u));
            if ((string) $t->jenis !== $u['jenis']) {
                $t->jenis = $u['jenis'];
            }
            if ($t->isDirty()) {
                $t->forceFill(['sidik_otomatis' => self::sidik($t)])->save();
                $ubah++;
            }
        }

        $angkat = $berubah === null ? $usul : array_filter($usul, function ($u) use ($berubah) {
            foreach ($berubah as $k) {
                if ($k === $u['kode'] || str_starts_with($k, $u['kode'].'.')) return true;
            }
            return false;
        });
        $baru = self::angkat($audit, array_values($angkat), false);
        self::susunNomor($audit);

        return ['baru' => count($baru), 'ubah' => $ubah, 'hapus' => $hapus];
    }

    /**
     * Angkat ketidaksesuaian (bentuk Smkp::temuan) yang kodenya belum bertemuan.
     * Nomor berjalan per kategori melewati nomor yang sudah terpakai.
     *
     * @param  bool  $otomatis  true: temuan diberi sidik sehingga mengikuti nilai
     * @return string[] kategori tiap temuan baru
     */
    public static function angkat(SmkpAudit $audit, array $usul, bool $susun = true, bool $otomatis = true): array
    {
        $audit->loadMissing('company');
        $ada = $audit->findings()->get(['id', 'nomor', 'kode_kriteria']);
        $sudah = $ada->pluck('kode_kriteria')->map(fn ($k) => (string) $k)->flip()->all();
        $terpakai = $ada->pluck('nomor')->filter()->mapWithKeys(fn ($x) => [mb_strtolower(trim((string) $x)) => true])->all();
        $urut = [];
        $baru = [];
        foreach ($usul as $u) {
            $kode = (string) $u['kode'];
            $j = (string) $u['jenis'];
            if (isset($sudah[$kode]) || !in_array($j, self::JENIS, true)) continue;

            $urut[$j] ??= (int) $ada->map(fn ($x) => Smkp::urutanNomor((string) $x->nomor, $j))->max();
            do { $nomor = $audit->nomorTemuanBaru($j, ++$urut[$j]); } while (isset($terpakai[mb_strtolower($nomor)]));
            $terpakai[mb_strtolower($nomor)] = true;

            $t = $audit->findings()->make([
                'nomor'         => $nomor,
                'kode_kriteria' => $kode,
                'jenis'         => $j,
                'status'        => 'Open',
            ] + self::isiBawaan($u));
            if ($otomatis) $t->forceFill(['sidik_otomatis' => self::sidik($t)]);
            $t->save();

            $sudah[$kode] = true;
            $baru[] = $j;
        }
        if ($susun && $baru) self::susunNomor($audit);

        return $baru;
    }

    /**
     * Nomor baku (port DBEST #50): per kategori (Kritikal, Mayor, Minor,
     * Observasi) urut elemen, sub-elemen, sub-sub-elemen, termasuk temuan
     * yang sudah disunting. Ketidaksesuaian yang belum diangkat memegang nomor
     * urutannya, jadi saat diangkat nomor temuan lain tidak bergeser.
     *
     * @return array{temuan: array<int,string>, usul: array<string,string>}
     *               id temuan => nomor, kode usulan => nomor
     */
    public static function rencanaNomor(SmkpAudit $audit, ?Collection $temuan = null): array
    {
        $audit->loadMissing('company');
        $temuan ??= $audit->findings()->get(['id', 'nomor', 'kode_kriteria', 'jenis']);
        $sudah = $temuan->pluck('kode_kriteria')->map(fn ($k) => (string) $k)->flip()->all();

        $seri = [];
        foreach ($temuan as $t) {
            $seri[(string) $t->jenis][] = [Smkp::urutanKode((string) $t->kode_kriteria), 0, (int) $t->id, 't', $t->id];
        }
        foreach (Smkp::temuan($audit->hasil ?? []) as $u) {
            if (isset($sudah[(string) $u['kode']])) continue;
            $seri[(string) $u['jenis']][] = [Smkp::urutanKode((string) $u['kode']), 1, 0, 'u', (string) $u['kode']];
        }

        $hasil = ['temuan' => [], 'usul' => []];
        foreach ($seri as $j => $baris) {
            usort($baris, fn ($x, $y) => array_slice($x, 0, 3) <=> array_slice($y, 0, 3));
            foreach ($baris as $i => $b) {
                $hasil[$b[3] === 't' ? 'temuan' : 'usul'][$b[4]] = $audit->nomorTemuanBaru((string) $j, $i + 1);
            }
        }

        return $hasil;
    }

    /** Seluruh nomor temuan sudah sesuai rencanaNomor(). */
    public static function nomorSudahBaku(SmkpAudit $audit, Collection $temuan): bool
    {
        $rencana = self::rencanaNomor($audit, $temuan)['temuan'];

        return $temuan->every(fn (SmkpFinding $t) => (string) $t->nomor === ($rencana[$t->id] ?? ''));
    }

    /**
     * Terapkan nomor baku. Audit yang sudah selesai tidak diubah kecuali
     * $paksa (tombol Susun ulang nomor). Mengembalikan jumlah temuan yang
     * nomornya berganti.
     */
    public static function susunNomor(SmkpAudit $audit, bool $paksa = false): int
    {
        if ($audit->status === 'selesai' && !$paksa) return 0;
        $semua = $audit->findings()->get();
        $rencana = self::rencanaNomor($audit, $semua)['temuan'];
        $ganti = $semua->filter(fn (SmkpFinding $t) => (string) $t->nomor !== ($rencana[$t->id] ?? (string) $t->nomor))->values();
        if ($ganti->isEmpty()) return 0;

        // Dua tahap agar indeks unik (audit, nomor) tidak bentrok saat nomor bertukar.
        foreach ($ganti as $t) $t->forceFill(['nomor' => "~{$t->id}"])->saveQuietly();
        foreach ($ganti as $t) $t->forceFill(['nomor' => $rencana[$t->id]])->saveQuietly();

        return $ganti->count();
    }

    /**
     * Temuan otomatis yang sudah disunting (atau bertindak lanjut) sementara
     * nilai butirnya kini tidak lagi menghasilkan ketidaksesuaian itu.
     *
     * @return array<int, true>
     */
    public static function perluDitinjau(SmkpAudit $audit, Collection $daftar): array
    {
        $turunan = [];
        foreach (Smkp::temuan($audit->hasil ?? []) as $u) $turunan[(string) $u['kode']] = $u['jenis'];

        $hasil = [];
        foreach ($daftar as $t) {
            if (trim((string) $t->sidik_otomatis) !== '' && $t->status !== 'Closed'
                && in_array((string) $t->jenis, self::JENIS, true) && !isset($turunan[(string) $t->kode_kriteria])) {
                $hasil[$t->id] = true;
            }
        }

        return $hasil;
    }
}
