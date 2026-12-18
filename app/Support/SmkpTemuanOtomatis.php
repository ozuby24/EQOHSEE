<?php

namespace App\Support;

use App\Models\{SmkpAudit, SmkpFinding, SmkpPengingat, SmkpTindakLanjut};
use Illuminate\Support\Facades\Schema;

/**
 * Temuan ketidaksesuaian otomatis dari penilaian (port App\Services\Smkp\TemuanOtomatis
 * DBEST, Desember 2026).
 *
 * Setiap butir yang nilainya menghasilkan kategori Minor/Mayor (Smkp::temuan,
 * ambang Kepdirjen 185: 100% Kesesuaian, 50–<100% Minor, <50% Mayor) langsung
 * menjadi temuan bernomor ketika penilaian disimpan, sehingga masuk Formulir
 * Ketidaksesuaian, Rekapitulasi, RTL, dan Laporan Audit tanpa diangkat manual.
 *
 * Temuan otomatis menyimpan sidik isinya (kolom sidik_otomatis). Selama belum
 * disunting (sidik sama, belum disimpan auditor lewat formulir temuan), belum
 * Closed, dan belum ada tindak lanjut, temuan itu mengikuti nilai: uraian &
 * bukti bawaan dan kategorinya diperbarui, dan dilepas bila butirnya kini
 * Kesesuaian. Temuan yang sudah disunting, Kritikal, dan yang dicatat manual
 * tidak diubah isinya — keputusan atasnya tetap pada auditor. Nomor seluruh
 * temuan selalu mengikuti urutan baku (nomorBaku/nomorUrut): Mayor lalu Minor,
 * urut elemen, sub-elemen, sub-sub-elemen.
 */
final class SmkpTemuanOtomatis
{
    /** Kategori yang diturunkan dari nilai. */
    public const JENIS = ['mayor', 'minor'];

    /** Penanda temuan otomatis yang sudah disimpan auditor lewat formulir temuan. */
    public const DISUNTING = 'disunting';

    /** Isian yang dapat disunting auditor/auditi; berubah = bukan lagi otomatis. */
    public const ISIAN = [
        'uraian', 'bukti', 'lokasi', 'akar_masalah', 'tindakan', 'penanggung_jawab', 'target_selesai', 'tanggal_selesai',
        'status', 'verifikasi', 'deskripsi', 'divisi', 'departemen', 'bukti_perbaikan', 'nomor_tindak_lanjut',
    ];

    private static ?bool $adaKolom = null;

    /** Kolom sidik_otomatis sudah ada (migrasi 2026_12_17_100001). */
    public static function adaKolom(): bool
    {
        if (self::$adaKolom === null) {
            try {
                self::$adaKolom = Schema::hasColumn('smkp_findings', 'sidik_otomatis');
            } catch (\Throwable) {
                return false;
            }
        }

        return self::$adaKolom;
    }

    /** Dipakai uji & migrasi setelah kolom ditambah/dihapus. */
    public static function lupakanKolom(): void
    {
        self::$adaKolom = null;
    }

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

    /** Auditor menyimpan formulir temuan: temuan otomatis itu tidak lagi diubah mengikuti nilai. */
    public static function tandaiDisunting(SmkpFinding $t): void
    {
        if (trim((string) $t->sidik_otomatis) !== '' && self::adaKolom()) $t->sidik_otomatis = self::DISUNTING;
    }

    /** Temuan otomatis yang belum disunting, belum Closed, dan tanpa tindak lanjut. */
    public static function utuh(SmkpFinding $t, array $punyaTl): bool
    {
        if (trim((string) $t->sidik_otomatis) === '' || !self::adaKolom()) return false;

        return (string) $t->status !== 'Closed' && in_array((string) $t->jenis, self::JENIS, true)
            && !isset($punyaTl[$t->id]) && hash_equals((string) $t->sidik_otomatis, self::sidik($t));
    }

    /**
     * Selaraskan temuan dengan hasil penilaian. $elemen = 'I'..'VII' membatasi
     * pada butir satu elemen (penilaian yang baru disimpan); null = seluruh audit.
     * Dipanggil di dalam transaksi yang mengunci baris audit.
     *
     * @return array{baru:list<int>, ubah:int, pindah:int, hapus:int}
     */
    public static function sinkron(SmkpAudit $audit, ?string $elemen = null): array
    {
        $awalan = $elemen !== null && $elemen !== '' ? $elemen.'.' : '';
        $cocok = fn ($kode) => $awalan === '' || str_starts_with((string) $kode, $awalan);
        $usul = [];
        foreach (Smkp::temuan((array) ($audit->hasil ?? [])) as $u) {
            if ($cocok($u['kode'])) $usul[(string) $u['kode']] = $u;
        }

        // Dikunci: suntingan temuan yang sedang berjalan selesai dulu sebelum dinilai utuh/tidak.
        $semua = SmkpFinding::withoutGlobalScopes()->where('audit_id', $audit->id)->lockForUpdate()->get();
        $punyaTl = self::punyaTindakLanjut($semua);
        $ubah = $hapus = 0;
        $pindah = [];
        foreach ($semua as $t) {
            if (!$cocok($t->kode_kriteria) || !self::utuh($t, $punyaTl)) continue;
            $u = $usul[(string) $t->kode_kriteria] ?? null;
            if ($u === null) {
                SmkpPengingat::where('finding_id', $t->id)->delete();
                $t->delete();
                $hapus++;
                continue;
            }
            $t->fill(self::isiBawaan($audit, $u));
            if ((string) $t->jenis !== $u['jenis']) {
                $t->jenis = $u['jenis'];
                $pindah[$t->id] = true;
            }
            if ($t->isDirty()) {
                $t->sidik_otomatis = self::sidik($t);
                $t->save();
                $ubah++;
            }
        }

        $baru = self::angkat($audit, array_values($usul), false);
        self::nomorUrut($audit);

        return ['baru' => $baru, 'ubah' => $ubah, 'pindah' => count($pindah), 'hapus' => $hapus];
    }

    /**
     * Angkat ketidaksesuaian hasil penilaian (bentuk Smkp::temuan) yang kodenya
     * belum bertemuan, lalu (bila $susun) seluruh nomor disusun ulang menurut
     * urutan baku.
     *
     * @return list<int> id temuan baru
     */
    public static function angkat(SmkpAudit $audit, array $usul, bool $susun = true): array
    {
        $ada = SmkpFinding::withoutGlobalScopes()->where('audit_id', $audit->id)->get();
        $sudah = $ada->pluck('kode_kriteria')->map(fn ($k) => (string) $k)->all();
        $nomor = self::penomor($audit, $ada);
        $id = [];
        foreach ($usul as $u) {
            $kode = (string) $u['kode'];
            if (in_array($kode, $sudah, true) || !in_array($u['jenis'], self::JENIS, true)) continue;
            $t = new SmkpFinding(['kode_kriteria' => $kode]);
            $t->fill([
                'audit_id' => $audit->id,
                'nomor'    => $nomor($u['jenis']),
                'jenis'    => $u['jenis'],
                'status'   => 'Open',
            ] + self::isiBawaan($audit, $u));
            if (self::adaKolom()) $t->sidik_otomatis = self::sidik($t);
            $t->save();
            $sudah[] = $kode;
            $id[] = (int) $t->id;
        }
        if ($susun && $id) self::nomorUrut($audit);

        return $id;
    }

    /**
     * Uraian sesuai parameter penilaian (rubrik pada nilai butir, subjek nama
     * perusahaan) dan bukti dari metode Rencana Audit. Akar masalah tidak diisi:
     * catatan auditor hanya catatan penilaian, tidak dipakai merumuskan temuan & CAR.
     */
    private static function isiBawaan(SmkpAudit $audit, array $u): array
    {
        $t = new SmkpFinding(['kode_kriteria' => (string) $u['kode']]);

        return [
            'uraian'       => $t->uraianBawaan($audit) ?: (string) $u['uraian'],
            'bukti'        => $t->buktiBawaan($audit) ?: null,
            'akar_masalah' => null,
        ];
    }

    /** Ketidaksesuaian hasil penilaian yang kodenya belum bertemuan ("belum diangkat"). */
    public static function belumDiangkat(SmkpAudit $audit, iterable $daftar): array
    {
        $sudah = [];
        foreach ($daftar as $t) $sudah[(string) $t->kode_kriteria] = true;

        return array_values(array_filter(Smkp::temuan((array) ($audit->hasil ?? [])),
            fn ($u) => !isset($sudah[(string) $u['kode']]) && in_array((string) $u['jenis'], self::JENIS, true)));
    }

    /**
     * Nomor baku dari data: per kategori (Kritikal, Mayor, Minor, lainnya) urut
     * elemen, sub-elemen, sub-sub-elemen — 01, 02, … Ketidaksesuaian yang belum
     * diangkat ikut berurutan dan memegang nomornya, sehingga saat diangkat nomor
     * temuan lain tidak bergeser.
     *
     * @return array{temuan: array<int,string>, usul: array<string,string>}
     */
    public static function nomorBaku(SmkpAudit $audit, iterable $daftar, ?array $usul = null): array
    {
        $usul ??= self::belumDiangkat($audit, $daftar);
        $baris = [];
        foreach ($daftar as $t) {
            $baris[] = ['jenis' => (string) $t->jenis, 'kode' => (string) $t->kode_kriteria, 'urut' => (int) $t->id, 'id' => (int) $t->id];
        }
        foreach ($usul as $u) {
            $baris[] = ['jenis' => (string) $u['jenis'], 'kode' => (string) $u['kode'], 'urut' => PHP_INT_MAX, 'usul' => (string) $u['kode']];
        }
        usort($baris, fn ($a, $b) => [...Smkp::kunciUrutTemuan($a['jenis'], $a['kode']), $a['urut']]
                                 <=> [...Smkp::kunciUrutTemuan($b['jenis'], $b['kode']), $b['urut']]);
        $out = ['temuan' => [], 'usul' => []];
        $urut = [];
        foreach ($baris as $x) {
            $urut[$x['jenis']] = ($urut[$x['jenis']] ?? 0) + 1;
            $n = $audit->nomorTemuanBaru($x['jenis'], $urut[$x['jenis']]);
            if (isset($x['id'])) {
                $out['temuan'][$x['id']] = $n;
            } else {
                $out['usul'][$x['usul']] = $n;
            }
        }

        return $out;
    }

    /**
     * Terapkan nomor baku ke seluruh temuan audit. Dipanggil setiap kali temuan
     * bertambah, terhapus, atau berpindah kategori. Audit yang sudah selesai tidak
     * diubah (nomornya sudah tercetak) kecuali $paksa — tombol "Susun ulang nomor".
     *
     * @return int jumlah temuan yang nomornya berubah
     */
    public static function nomorUrut(SmkpAudit $audit, bool $paksa = false): int
    {
        if (!$paksa && (string) $audit->status === 'selesai') return 0;
        $daftar = SmkpFinding::withoutGlobalScopes()->where('audit_id', $audit->id)->get();
        $baku = self::nomorBaku($audit, $daftar)['temuan'];
        // Dua tahap: nomor sementara dulu agar indeks unik (audit_id, nomor) tidak
        // bentrok saat dua temuan bertukar nomor.
        $ubah = $daftar->filter(fn ($t) => isset($baku[(int) $t->id]) && (string) $t->nomor !== $baku[(int) $t->id]);
        foreach ($ubah as $t) {
            $t->nomor = 'tmp-'.$t->id;
            $t->saveQuietly();
        }
        foreach ($ubah as $t) {
            $t->nomor = $baku[(int) $t->id];
            $t->save();
        }

        return $ubah->count();
    }

    /** Pemberi nomor sementara temuan baru per kategori (melewati nomor terpakai) sebelum nomorUrut. */
    private static function penomor(SmkpAudit $audit, $ada): \Closure
    {
        $terpakai = [];
        foreach ($ada as $t) {
            if (trim((string) $t->nomor) !== '') $terpakai[mb_strtolower(trim((string) $t->nomor))] = true;
        }
        $urut = [];

        return function (string $j) use ($audit, $ada, &$terpakai, &$urut) {
            if (!isset($urut[$j])) {
                $urut[$j] = 0;
                foreach ($ada as $x) $urut[$j] = max($urut[$j], Smkp::urutanNomor((string) $x->nomor, $j));
            }
            do {
                $n = $audit->nomorTemuanBaru($j, ++$urut[$j]);
            } while (isset($terpakai[mb_strtolower($n)]));
            $terpakai[mb_strtolower($n)] = true;

            return $n;
        };
    }

    /** [id temuan => true] untuk temuan yang sudah memiliki kiriman tindak lanjut. */
    public static function punyaTindakLanjut($temuan): array
    {
        $id = collect($temuan)->pluck('id')->all();
        if (!$id) return [];

        return array_fill_keys(SmkpTindakLanjut::whereIn('finding_id', $id)->distinct()->pluck('finding_id')->all(), true);
    }

    /**
     * Temuan otomatis yang sudah disunting sementara nilai butirnya kini tidak lagi
     * menghasilkan ketidaksesuaian itu — ditandai di tab Temuan untuk ditinjau.
     *
     * @return array<int, true>
     */
    public static function perluDitinjau(SmkpAudit $audit, iterable $daftar): array
    {
        if (!self::adaKolom()) return [];
        $turunan = [];
        foreach (Smkp::temuan((array) ($audit->hasil ?? [])) as $u) $turunan[(string) $u['kode']] = true;
        $hasil = [];
        foreach ($daftar as $t) {
            if (trim((string) $t->sidik_otomatis) !== '' && (string) $t->status !== 'Closed'
                && in_array((string) $t->jenis, self::JENIS, true) && !isset($turunan[(string) $t->kode_kriteria])) {
                $hasil[$t->id] = true;
            }
        }

        return $hasil;
    }
}
