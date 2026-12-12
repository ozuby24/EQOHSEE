<?php

namespace App\Support\Energi;

use App\Models\Company;
use App\Models\Energi\{Audit, Laporan, Pengaturan, Personel, Rekomendasi, Tinjauan};
use App\Support\Waktu;
use Illuminate\Support\Carbon;

/**
 * Kalender kepatuhan energi & GRK satu perusahaan (FSD §5.7, §12, BOD-06).
 *
 * DITURUNKAN, tidak disimpan. Status tiap kewajiban dibaca dari kenyataan —
 * laporan yang sudah terbit dan disampaikan, audit yang sudah selesai,
 * sertifikat yang masih berlaku — sehingga tidak ada tabel kewajiban yang
 * dapat bertuliskan "selesai" sementara laporannya tidak pernah dikirim.
 *
 * Status: selesai · proses · belum · terlambat · tidak_berlaku.
 *
 * Kewajiban laporan tertutup begitu penyampaian ke regulator tercatat pada
 * versi MANA PUN. Revisi sesudahnya memperbarui isi laporan; ia tidak
 * membuka tenggat baru, jadi kalender tetap "Patuh" dan hanya memberi
 * keterangan bahwa versi terbaru belum disampaikan ulang.
 */
final class Kewajiban
{
    public const STATUS = [
        'selesai' => 'Patuh', 'proses' => 'Dalam proses', 'belum' => 'Belum',
        'terlambat' => 'Terlambat', 'tidak_berlaku' => 'Tidak berlaku',
    ];

    /**
     * Tahun inventarisasi GRK pertama yang ditagih kalender: Perpres 110/2025
     * berlaku Oktober 2025, jadi inventarisasi 2025 adalah yang pertama
     * jatuh tempo (31 Maret 2026).
     */
    public const GRK_TAHUN_AWAL = 2025;

    /** Posisi sebuah versi laporan yang belum disampaikan, dalam kalimat untuk kalender dan surel. */
    private const POSISI = [
        'draf'         => 'masih draf, belum diajukan',
        'diajukan'     => 'menunggu persetujuan',
        'disetujui'    => 'sudah disetujui, belum diterbitkan',
        'terbit'       => 'sudah terbit, tetapi penyampaian ke regulator belum dicatat (buka laporan, lalu isi Catat penyampaian)',
        'perlu_revisi' => 'perlu direvisi karena data periodenya berubah',
    ];

    /** @return list<array<string,mixed>> */
    public static function daftar(?int $companyId, ?Carbon $kini = null): array
    {
        // "Hari ini" menurut WAKTU TAMBANG, bukan UTC. energi:pengingat
        // berjalan 07.10 WITA = 23.10 UTC hari SEBELUMNYA; dengan now() UTC
        // keterlambatan terhitung kurang sehari, jadwal H-1/H+1 bergeser,
        // dan pada pagi 1 Januari kalender masih membaca tahun lalu.
        // Tanggalnya disimpan sebagai tengah malam UTC, sama dengan kolom
        // DATE, supaya selisih harinya bulat (lihat Waktu::sisaHari).
        $kini ??= Carbon::parse(Waktu::kini()->toDateString());
        $t = $kini->year;
        $atur = Pengaturan::untuk($companyId);
        $ambang = Ambang::status($companyId, $t, $kini);
        $wajib = $ambang['status'] === 'WAJIB';

        $laporan = Laporan::withoutGlobalScopes()
            ->where(fn ($q) => $companyId === null ? $q->whereNull('company_id') : $q->where('company_id', $companyId))
            ->get()->groupBy(fn ($l) => $l->templat.'|'.$l->tahun);

        /** @return array{0:string,1:?int,2:?string} status, id laporan yang relevan, keterangan */
        $statusLaporan = function (string $templat, int $tahun, Carbon $tenggat, bool $berlaku) use ($laporan, $kini) {
            if (!$berlaku) return ['tidak_berlaku', null, null];

            // Versi terbaru lebih dulu. Versi `diganti` tetap dibaca: penyampaiannya masih tercatat.
            $ada = $laporan->get($templat.'|'.$tahun, collect())->sortByDesc('versi')->values();
            $aktif = $ada->first(fn ($l) => $l->status !== 'diganti');
            $uraikan = fn ($l) => 'v'.$l->versi.' '.(self::POSISI[$l->status] ?? $l->status);

            $sampai = $ada->first(fn ($l) => $l->disampaikan_pada !== null);
            if ($sampai) {
                $baru = $aktif && $aktif->versi > $sampai->versi ? $aktif : null;
                $ket = 'Disampaikan '.$sampai->disampaikan_pada->translatedFormat('d F Y').' (v'.$sampai->versi.').';
                if ($baru) $ket .= ' Revisi '.$uraikan($baru).'.';
                elseif ($sampai->status === 'perlu_revisi') $ket .= ' Laporan '.$uraikan($sampai).'.';

                return ['selesai', ($baru ?? $sampai)->id, $baru || $sampai->status === 'perlu_revisi' ? $ket : null];
            }

            $ket = $aktif ? 'Laporan '.$uraikan($aktif).'.' : 'Laporan belum disusun.';
            if ($kini->gt($tenggat)) return ['terlambat', $aktif?->id, $ket];

            return [$aktif ? 'proses' : 'belum', $aktif?->id, $ket];
        };

        $out = [];
        $tambah = function (string $kode, string $judul, string $dasar, ?Carbon $tenggat, string $status, ?string $templat, ?int $laporanId, ?int $tahunLapor, ?string $ket = null) use (&$out, $kini) {
            $out[] = [
                'kode' => $kode, 'judul' => $judul, 'dasar' => $dasar,
                'tenggat' => $tenggat?->toDateString(),
                'sisa_hari' => $tenggat ? (int) $kini->diffInDays($tenggat, false) : null,
                'status' => $status, 'status_label' => self::STATUS[$status],
                'templat' => $templat, 'laporan_id' => $laporanId, 'tahun_lapor' => $tahunLapor, 'keterangan' => $ket,
            ];
        };

        /* Laporan manajemen energi tahun lalu — 30 Juni tahun berjalan. */
        $tg = Carbon::create($t, 6, 30);
        [$s, $id, $ket] = $statusLaporan('ESDM_ME', $t - 1, $tg, $wajib);
        $tambah('ESDM_ME', 'Laporan Manajemen Energi '.($t - 1).' ke Menteri ESDM', 'PP 33/2023; Permen ESDM 8/2025 Ps. 17',
            $tg, $s, 'ESDM_ME', $id, $t - 1, $wajib ? $ket : 'Konsumsi '.($t - 1).' di bawah ambang '.number_format($ambang['ambang'], 0, ',', '.').' TOE.');

        /* Monev tahunan Manajer Energi ke manajemen puncak. */
        $monev = Tinjauan::withoutGlobalScopes()->where('company_id', $companyId)->where('tahun', $t)->where('jenis', 'monev')->exists();
        $tg = Carbon::create($t, 12, 31);
        $tambah('ESDM_MONEV', 'Monev manajemen energi '.$t.' ke manajemen puncak', 'Permen ESDM 8/2025 Ps. 10',
            $tg, !$wajib ? 'tidak_berlaku' : ($monev ? 'selesai' : 'belum'), 'ESDM_MONEV', null, $t);

        /* Inventarisasi GRK — paling lambat Maret tahun berikutnya.
           Satu baris, menunjuk tahun TERTUA yang belum disampaikan: kalau
           GRK 2025 belum disampaikan saat tahun berganti ke 2027, kewajiban
           itu tidak boleh hilang hanya karena kalender kini membaca 2026.
           Tahun pertama yang ditagih: GRK_TAHUN_AWAL, atau setahun sebelum
           perusahaan terdaftar di aplikasi (kewajiban sebelum itu tidak
           tercatat di sini). */
        $dibuat = $companyId === null ? null : Company::withoutGlobalScopes()->whereKey($companyId)->value('created_at');
        $thGrk = $t - 1;
        for ($th = max(self::GRK_TAHUN_AWAL, ($dibuat ? Carbon::parse($dibuat)->year : $t) - 1); $th < $t - 1; $th++) {
            if ($statusLaporan('GRK_PU', $th, Carbon::create($th + 1, 3, 31), true)[0] !== 'selesai') { $thGrk = $th; break; }
        }
        $tg = Carbon::create($thGrk + 1, 3, 31);
        [$s, $id, $ket] = $statusLaporan('GRK_PU', $thGrk, $tg, true);
        if ($thGrk < $t - 1) {
            $ket = trim(($ket ?? '').' Inventarisasi '.($t - 1).' menyusul, tenggat 31 Maret '.$t.'.');
        }
        $tambah('GRK_PU', 'Inventarisasi emisi GRK '.$thGrk, 'Perpres 110/2025 Ps. 11 ayat (1) huruf e, Ps. 14', $tg, $s, 'GRK_PU', $id, $thGrk, $ket);

        /* Audit energi ≥1× per 3 tahun, mencakup ≥1 SEU. */
        $audit = Audit::withoutGlobalScopes()->where('company_id', $companyId)->where('status', 'selesai')
            ->whereNotNull('selesai')->orderByDesc('selesai')->first();
        $tg = $audit ? $audit->selesai->copy()->addYears(3) : $kini->copy();
        $sAudit = !$wajib ? 'tidak_berlaku' : (!$audit ? ($kini->gte($tg) ? 'terlambat' : 'belum')
            : ($kini->gt($tg) ? 'terlambat' : (empty($audit->seu) ? 'proses' : 'selesai')));
        $tambah('AUDIT_ENERGI', 'Audit energi berkala (≥1×/3 tahun)', 'Permen ESDM 8/2025 Ps. 13', $tg, $sAudit, null, null, null,
            $audit ? 'Audit terakhir selesai '.$audit->selesai->translatedFormat('d F Y').(empty($audit->seu) ? ' — belum mencakup SEU.' : '.') : 'Belum ada audit energi tercatat.');

        /* Rekomendasi audit dilaksanakan ≤3 tahun. */
        $lewat = Rekomendasi::withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', ['terbuka', 'ditindaklanjuti'])->whereDate('tenggat', '<', $kini->toDateString())->count();
        $dekat = Rekomendasi::withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', ['terbuka', 'ditindaklanjuti'])->orderBy('tenggat')->value('tenggat');
        $tambah('REKOMENDASI', 'Pelaksanaan rekomendasi audit energi', 'Permen ESDM 8/2025 Ps. 16',
            $dekat ? Carbon::parse($dekat) : null, !$wajib ? 'tidak_berlaku' : ($lewat ? 'terlambat' : ($dekat ? 'proses' : 'selesai')),
            null, null, null, $lewat ? "{$lewat} rekomendasi lewat tenggat." : null);

        /* Manajer energi bersertifikat. */
        $manajer = Personel::withoutGlobalScopes()->where('company_id', $companyId)->where('peran', 'manajer_energi')
            ->where('aktif', true)->get();
        $sah = $manajer->filter(fn ($m) => $m->sah($kini));
        $habis = $sah->min('berlaku_sampai');
        $tambah('SERT_MANAJER', 'Manajer Energi bersertifikat kompetensi', 'Permen ESDM 8/2025 Ps. 4',
            $habis ? Carbon::parse($habis) : null,
            !$wajib ? 'tidak_berlaku' : ($sah->isEmpty() ? 'terlambat' : ($kini->diffInDays(Carbon::parse($habis), false) <= 60 ? 'proses' : 'selesai')),
            null, null, null, $sah->isEmpty() ? 'Belum ada manajer energi bersertifikat yang berlaku.' : $sah->pluck('nama')->join(', '));

        /* PROPER — tanggal penyampaian diatur admin per siklus. */
        if ($atur->tanggal_proper) {
            [$s, $id, $ket] = $statusLaporan('PROPER', $t - 1, $atur->tanggal_proper, true);
            $tambah('PROPER', 'Data energi & emisi untuk PROPER', 'Permen LHK 1/2021; Permen LH/BPLH 7/2025', $atur->tanggal_proper, $s, 'PROPER', $id, $t - 1, $ket);
        }

        /* Emiten: laporan keberlanjutan (POJK 51/2017) dan PSPK 2 mulai tahun buku 2027. */
        $tgLt = $atur->tanggal_laporan_tahunan ?? Carbon::create($t, 4, 30);
        [$s, $id, $ket] = $statusLaporan('OJK_LK', $t - 1, $tgLt, (bool) $atur->emiten);
        $tambah('OJK_LK', 'Kinerja energi & emisi pada Laporan Keberlanjutan '.($t - 1), 'POJK 51/POJK.03/2017; SEOJK 16/2021', $tgLt, $s, 'OJK_LK', $id, $t - 1, $ket);

        [$s, $id, $ket] = $statusLaporan('PSPK2', $t - 1, $tgLt, (bool) $atur->emiten && $t - 1 >= 2027);
        $tambah('PSPK2', 'Pengungkapan iklim PSPK 2 tahun buku '.($t - 1), 'PSPK 2 (IFRS S2), berlaku periode ≥ 1 Jan 2027', $tgLt, $s, 'PSPK2', $id, $t - 1,
            !$atur->emiten ? 'Perusahaan bukan emiten.' : ($t - 1 < 2027 ? 'Pertama berlaku untuk tahun buku 2027 (dilaporkan 2028).' : $ket));

        return $out;
    }

    /** Kewajiban yang belum tuntas dan jatuh pada hari pengingat (lihat hariIngat). */
    public static function perluDiingatkan(array $daftar): array
    {
        return array_values(array_filter($daftar, fn ($k) => in_array($k['status'], ['belum', 'proses', 'terlambat'], true)
            && $k['sisa_hari'] !== null && self::hariIngat((int) $k['sisa_hari'])));
    }

    /**
     * Sebelum tenggat: H-60, H-30, H-7, H-1. Sesudah lewat: H+1, lalu tiap 7
     * hari sampai H+28, lalu tiap 30 hari. Dulu kewajiban yang terlambat
     * diingatkan SETIAP hari tanpa batas, sehingga surelnya menumpuk.
     */
    public static function hariIngat(int $sisa): bool
    {
        if (in_array($sisa, [60, 30, 7, 1], true)) return true;
        if ($sisa >= 0) return false;

        $lewat = -$sisa;

        return $lewat === 1 || ($lewat <= 28 && $lewat % 7 === 0) || ($lewat > 28 && $lewat % 30 === 0);
    }
}
