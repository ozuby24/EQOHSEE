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
        $seriBerubah = [];
        foreach ($semua as $t) {
            if (!$cocok($t->kode_kriteria) || !self::utuh($t, $punyaTl)) continue;

            $u = $usul[(string) $t->kode_kriteria] ?? null;
            if ($u === null) {
                $seriBerubah[(string) $t->jenis] = true;
                $t->delete();   // pengingat ikut terhapus (cascade)
                $hapus++;
                continue;
            }
            $t->fill(self::isiBawaan($u));
            if ((string) $t->jenis !== $u['jenis']) {
                $seriBerubah[(string) $t->jenis] = true;
                $seriBerubah[$u['jenis']] = true;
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
        foreach ($baru as $j) $seriBerubah[$j] = true;
        self::susunNomor($audit, array_keys($seriBerubah));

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
        if ($susun && $baru) self::susunNomor($audit, array_unique($baru));

        return $baru;
    }

    /**
     * Nomor ulang kategori yang seluruh temuannya masih otomatis dan utuh,
     * urut kriteria. Kategori yang memuat temuan suntingan/manual dibiarkan
     * (nomornya mungkin sudah tercetak); auditor dapat memakai Susun ulang
     * nomor. Audit yang sudah selesai tidak diubah.
     */
    public static function susunNomor(SmkpAudit $audit, array $jenis): void
    {
        if (!$jenis || $audit->status === 'selesai') return;
        $audit->loadMissing('company');
        $semua = $audit->findings()->get();
        $punyaTl = self::punyaTindakLanjut($semua);

        foreach (array_unique($jenis) as $j) {
            $seri = $semua->where('jenis', $j)->sort([SmkpFinding::class, 'banding'])->values();
            if ($seri->isEmpty() || $seri->contains(fn (SmkpFinding $t) => !self::utuh($t, $punyaTl))) continue;

            $target = [];
            foreach ($seri as $i => $t) $target[$t->id] = $audit->nomorTemuanBaru($j, $i + 1);
            if ($seri->every(fn (SmkpFinding $t) => $t->nomor === $target[$t->id])) continue;

            // Dua tahap agar indeks unik (audit, nomor) tidak bentrok saat nomor bertukar.
            foreach ($seri as $t) $t->forceFill(['nomor' => "~{$t->id}"])->saveQuietly();
            foreach ($seri as $t) $t->forceFill(['nomor' => $target[$t->id]])->saveQuietly();
        }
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
