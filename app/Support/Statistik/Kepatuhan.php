<?php

namespace App\Support\Statistik;

use App\Models\Statistik\{Laporan, Manpower, Perusahaan, Setelan};
use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Compliance Watchdog OHSEC Statistik (FSD §4 A–B).
 *
 * butir() menurunkan seluruh kewajiban yang sedang berjalan dari data —
 * tidak ada antrean tugas yang harus dirawat terpisah: insiden yang belum
 * dilaporkan ke KaIT, KAPTK, input jam kerja kemarin, laporan bulanan
 * H+5 dan triwulanan H+30, masa berlaku MCU/kompetensi/izin, dan CAPA.
 * Tahap eskalasinya mengikuti tabel SLA FSD; pemantau terjadwal
 * (statistik:pantau) mengirim pemberitahuan sekali per tahap.
 *
 * rapor() menilai tiap IUJP 0–100: 0,25 Manpower SLA + 0,30 CAPA tepat
 * waktu + 0,25 MCU & kompetensi + 0,20 Program KP.
 */
final class Kepatuhan
{
    public const NADA_URUT = ['merah' => 0, 'emas' => 1, 'biru' => 2, 'hijau' => 3];

    public function __construct(public readonly Mesin $m) {}

    public static function untuk(?int $c): self
    {
        return new self(Mesin::untuk($c));
    }

    private function kini(): CarbonImmutable
    {
        return CarbonImmutable::parse(Waktu::kini()->format('Y-m-d H:i:s'), Waktu::zona());
    }

    /**
     * Seluruh kewajiban berjalan, yang paling mendesak lebih dulu.
     *
     * @return list<array<string, mixed>>
     */
    public function butir(): array
    {
        $kini = $this->kini();
        $butir = [
            ...$this->laporKecelakaan($kini),
            ...$this->kaptk($kini),
            ...$this->manpower($kini),
            ...$this->laporanBerkala($kini),
            ...$this->masaBerlaku($kini),
            ...$this->capa($kini),
        ];

        usort($butir, fn ($a, $b) => [self::NADA_URUT[$a['nada']] ?? 9, $a['sisa_jam'] ?? PHP_INT_MAX]
            <=> [self::NADA_URUT[$b['nada']] ?? 9, $b['sisa_jam'] ?? PHP_INT_MAX]);

        return $butir;
    }

    private static function butirBaru(string $aturan, string $objek, string $judul, ?CarbonImmutable $tenggat, CarbonImmutable $kini,
        string $tahap, string $nada, string $pesan, string $acuan, ?string $tautan = null, ?string $perusahaan = null, array $penerima = []): array
    {
        return [
            'aturan' => $aturan, 'objek' => $objek, 'judul' => $judul, 'perusahaan' => $perusahaan,
            'tenggat' => $tenggat?->format('Y-m-d H:i'), 'sisa_jam' => $tenggat ? round(($tenggat->getTimestamp() - $kini->getTimestamp()) / 3600, 1) : null,
            'tahap' => $tahap, 'nada' => $nada, 'pesan' => $pesan, 'acuan' => $acuan, 'tautan' => $tautan, 'penerima' => $penerima,
        ];
    }

    /* ── 1. Laporan kecelakaan tambang / kejadian berbahaya ke KaIT: 2 × 24 jam ── */
    private function laporKecelakaan(CarbonImmutable $kini): array
    {
        $dari = $kini->subDays(60)->toDateString();
        $hasil = [];

        foreach ($this->m->insiden($dari, $kini->toDateString()) as $i) {
            $wajib = (bool) $i->wajib_lapor_kait || $i->kt || $i->regulasi === 'kejadian_berbahaya';
            if (!$wajib || $i->dilaporkan_kait_pada) continue;

            $saat = CarbonImmutable::parse($i->tanggal.' '.($i->waktu_kejadian ?: '00:00:00'), Waktu::zona());
            // FSD: kait_notification_deadline_at = waktu kejadian + 48 jam, dihitung dari jam tambang.
            // tenggat_lapor milik Investigasi (1 × 24 jam, jam dinding disimpan apa adanya) tidak dipakai:
            // dibaca sebagai UTC ia mundur 8 jam, dan tangga T+24 (sisa 24 j) / T+36 (sisa 12 j) hanya
            // bermakna untuk batas 2 × 24 jam.
            $tenggat = $saat->addHours(48);
            $jalan = ($kini->getTimestamp() - $saat->getTimestamp()) / 3600;

            [$tahap, $nada, $pesan, $penerima] = match (true) {
                $kini->greaterThan($tenggat) => ['terlambat', 'merah', 'Batas 2 × 24 jam lewat — laporkan ke KaIT sekarang dan catat alasan keterlambatan.', ['ktt', 'hse']],
                $jalan >= 36 => ['T+36', 'merah', 'Sisa ≤ 12 jam. Eskalasi kritis langsung ke KTT.', ['ktt']],
                $jalan >= 24 => ['T+24', 'emas', 'Sisa ≤ 24 jam. Tim investigasi dan HSE Manager menyiapkan Form III-i.', ['hse']],
                $jalan >= 1 => ['T+1', 'biru', 'Alert ke HSE Manager, PJO, dan KTT: laporan awal dan Form III-i.', ['hse', 'ktt']],
                default => ['baru', 'biru', 'Kejadian baru — laporan awal lapangan.', []],
            };

            $hasil[] = self::butirBaru('lapor_kt', 'insiden:'.$i->id, ($i->no_insiden ?: '#'.$i->id).' · '.$i->judul, $tenggat, $kini,
                $tahap, $nada, $pesan, $i->kt ? 'Kepmen 1827/2018 · Form III-i' : 'Kepdirjen 185/2019 · Form X-i',
                route('investigasi.insiden.detail', $i->id), $i->perusahaan, $penerima);
        }

        return $hasil;
    }

    /* ── 2. Pemberitahuan awal KAPTK: target < 6 jam, maksimal < 24 jam ── */
    private function kaptk(CarbonImmutable $kini): array
    {
        $hasil = [];
        $baris = $this->m->l->tabel('stat_kaptk', 'k')->whereNull('k.dilaporkan_pada')
            ->where('k.waktu', '>=', $kini->subDays(30)->utc()->format('Y-m-d H:i:s'))->get(['k.id', 'k.waktu', 'k.pekerja', 'k.perusahaan', 'k.company_id']);

        foreach ($baris as $k) {
            $saat = CarbonImmutable::parse($k->waktu, 'UTC')->setTimezone(Waktu::zona());
            $tenggat = $saat->addHours(24);
            $jalan = ($kini->getTimestamp() - $saat->getTimestamp()) / 3600;

            [$tahap, $nada, $pesan] = match (true) {
                $jalan >= 24 => ['terlambat', 'merah', 'Lewat 24 jam tanpa pemberitahuan awal KAPTK.'],
                $jalan >= 6 => ['T+6', 'merah', 'Target internal 6 jam terlewati — kirim pemberitahuan awal.'],
                default => ['baru', 'emas', 'Alert prioritas tinggi ke Dokter Perusahaan, HSE Manager, dan KTT.'],
            };

            $hasil[] = self::butirBaru('kaptk', 'kaptk:'.$k->id, 'KAPTK · '.$k->pekerja, $tenggat, $kini, $tahap, $nada, $pesan,
                'Kepdirjen 185/2019 hal. 55', route('statistik.kesehatan', ['tab' => 'kaptk']),
                $this->m->l->namaEfektif($k->perusahaan, $k->company_id), ['dokter', 'hse', 'ktt']);
        }

        return $hasil;
    }

    /** Perusahaan yang wajib melapor jam kerja harian. */
    public function wajibLapor(): Collection
    {
        $daftar = $this->m->l->model(Perusahaan::class)->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'Aktif'))
            ->get(['nama', 'jenis', 'company_id'])->map(fn ($p) => trim((string) $p->nama))->filter();

        if ($daftar->isEmpty()) {
            $daftar = $this->m->l->tabel('stat_manpower', 'm')->where('m.tanggal', '>=', $this->kini()->subDays(30)->toDateString())
                ->distinct()->get(['m.perusahaan', 'm.company_id'])->map(fn ($r) => $this->m->l->namaEfektif($r->perusahaan, $r->company_id));
        }

        return $daftar->unique()->sort()->values();
    }

    /* ── 3. Input manpower & jam kerja harian: H+1 pukul 09:00 ── */
    private function manpower(CarbonImmutable $kini): array
    {
        $setelan = Setelan::untuk($this->m->l->pusat);
        [$j, $mnt] = array_map('intval', explode(':', $setelan->jam_tenggat ?: '09:00') + [0, 0]);
        $tanggal = $kini->subDay()->toDateString();
        $tenggat = $kini->startOfDay()->setTime($j, $mnt);
        $pengingat = $tenggat->subHour();

        if ($kini->lessThan($pengingat)) return [];

        $sudah = $this->m->l->tabel('stat_manpower', 'm')->whereDate('m.tanggal', $tanggal)->where('m.status', '!=', Manpower::DRAF)
            ->distinct()->get(['m.perusahaan', 'm.company_id'])->map(fn ($r) => $this->m->l->namaEfektif($r->perusahaan, $r->company_id))->unique();

        $hasil = [];
        foreach ($this->wajibLapor()->diff($sudah) as $p) {
            $lewat = $kini->greaterThan($tenggat->addMinutes(5));
            $hasil[] = self::butirBaru('manpower', 'manpower:'.$tanggal.':'.md5($p), 'Jam kerja '.$tanggal.' · '.$p, $tenggat, $kini,
                $lewat ? 'LATE' : 'pengingat', $lewat ? 'merah' : 'emas',
                $lewat ? 'LATE — notifikasi ke PJO IUJP dan Safety Officer IUP.' : 'Pengingat ke Admin HSE: kirim jam kerja kemarin sebelum '.$tenggat->format('H:i').'.',
                'SMKP Elemen IV', route('statistik.manpower', ['tanggal' => $tanggal]), $p, $lewat ? ['admin', 'hse'] : ['admin']);
        }

        return $hasil;
    }

    /* ── 4. Laporan berkala: bulanan H+5, triwulanan H+30 ── */
    private function laporanBerkala(CarbonImmutable $kini): array
    {
        $hasil = [];
        $selesai = $this->m->l->pusat === null ? collect()
            : Laporan::withoutGlobalScopes()->where('company_id', $this->m->l->pusat)->whereNotNull('no_bukti')
                ->get(['jenis', 'periode'])->map(fn ($l) => $l->jenis.':'.$l->periode);

        // Bulan lalu.
        $bulan = $kini->subMonthNoOverflow()->format('Y-m');
        $h = (int) $kini->format('j');
        if (!$selesai->contains(Laporan::BULANAN.':'.$bulan) && $h <= 20) {
            $tenggat = $kini->startOfMonth()->addDays(4)->endOfDay();
            [$tahap, $nada, $pesan] = match (true) {
                $kini->greaterThan($tenggat) => ['terlambat', 'merah', 'Lewat H+5 — input nomor bukti lapor MINERS sekarang.'],
                $h >= 5 => ['H+5', 'merah', 'Hari terakhir: wajib input nomor bukti lapor / tanda terima MINERS ESDM.'],
                $h >= 4 => ['H+4', 'merah', 'Eskalasi sign-off KTT.'],
                $h >= 3 => ['H+3', 'emas', 'Soft-lock periode; draft siap ditinjau HSE Manager.'],
                default => ['H+1', 'biru', 'Rekonsiliasi jam kerja dan kecelakaan seluruh IUJP.'],
            };
            $hasil[] = self::butirBaru('bulanan', 'bulanan:'.$bulan, 'Laporan statistik bulanan '.$bulan.' ke KaIT / MINERS', $tenggat, $kini,
                $tahap, $nada, $pesan, 'Permen ESDM 10/2023 · Form V-i s.d. XIII-i', route('statistik.periode', ['bulan' => $bulan]), null,
                $h >= 4 ? ['ktt', 'hse'] : ['hse']);
        }

        // Triwulan lalu.
        $akhirTw = $kini->firstOfQuarter()->subDay();
        $tw = Regulasi::triwulan($akhirTw->format('Y-m'));
        $h = (int) $akhirTw->diffInDays($kini->startOfDay());
        if (!$selesai->contains(Laporan::TRIWULAN.':'.$tw) && $h >= 1 && $h <= 45) {
            $tenggat = $akhirTw->addDays(30)->endOfDay();
            [$tahap, $nada, $pesan] = match (true) {
                $kini->greaterThan($tenggat) => ['terlambat', 'merah', 'Lewat H+30 laporan triwulanan kesehatan & program/biaya KP.'],
                $h >= 27 => ['H+27', 'merah', 'Eskalasi KTT — laporan triwulanan jatuh tempo H+30.'],
                $h >= 23 => ['H+23', 'emas', 'Tujuh hari menuju tenggat laporan triwulanan.'],
                $h >= 15 => ['H+15', 'biru', 'Mulai susun laporan triwulanan kesehatan & program/biaya KP.'],
                default => ['menunggu', 'biru', 'Laporan triwulanan '.$tw.' jatuh tempo '.$tenggat->format('d-m-Y').'.'],
            };
            $hasil[] = self::butirBaru('triwulan', 'triwulan:'.$tw, 'Laporan triwulanan '.$tw.' (kesehatan & program/biaya KP)', $tenggat, $kini,
                $tahap, $nada, $pesan, 'Kepdirjen 185/2019 · Permen ESDM 10/2023', route('statistik.periode', ['bulan' => $akhirTw->format('Y-m')]), null,
                $h >= 27 ? ['ktt', 'hse'] : ['hse']);
        }

        return $hasil;
    }

    /* ── 5. Masa berlaku MCU, kompetensi, dan izin: H-60, H-30, H-14, H-0 ── */
    private function masaBerlaku(CarbonImmutable $kini): array
    {
        $hasil = [];
        $batas = $kini->addDays(Regulasi::AMBANG_MASA[0])->toDateString();
        $dariLewat = $kini->subDays(90)->toDateString();

        $tahap = function (int $sisa): array {
            return match (true) {
                $sisa <= 0 => ['H-0', 'merah', 'EXPIRED / NON-COMPLIANT — personel atau unit tidak boleh bekerja sampai diperbarui.'],
                $sisa <= 14 => ['H-14', 'merah', 'Habis dalam '.$sisa.' hari.'],
                $sisa <= 30 => ['H-30', 'emas', 'Habis dalam '.$sisa.' hari — jadwalkan pembaruan.'],
                default => ['H-60', 'biru', 'Habis dalam '.$sisa.' hari.'],
            };
        };

        // MCU: hanya rekam terbaru tiap pekerja.
        $mcu = $this->m->l->tabel('stat_mcu', 'm')->orderBy('m.tanggal')->orderBy('m.id')
            ->get(['m.id', 'm.pekerja', 'm.nrp', 'm.perusahaan', 'm.company_id', 'm.tanggal', 'm.berlaku_sampai'])
            ->keyBy(fn ($r) => mb_strtoupper(trim((string) $r->nrp)));
        foreach ($mcu as $r) {
            $sampai = $r->berlaku_sampai ? substr((string) $r->berlaku_sampai, 0, 10) : CarbonImmutable::parse($r->tanggal)->addYear()->toDateString();
            if ($sampai > $batas || $sampai < $dariLewat) continue;
            $sisa = Regulasi::sisaHari($sampai, $kini);
            [$t, $n, $p] = $tahap($sisa);
            $hasil[] = self::butirBaru('masa_mcu', 'mcu:'.$r->id, 'MCU · '.$r->pekerja.' ('.$r->nrp.')', CarbonImmutable::parse($sampai, Waktu::zona())->endOfDay(), $kini,
                $t, $n, $p, 'Kepmen 1827/2018 · SMKP Elemen III', route('statistik.mcu'), $this->m->l->namaEfektif($r->perusahaan, $r->company_id), ['dokter', 'admin']);
        }

        // Kompetensi: terbaru tiap pekerja per jenis.
        $komp = $this->m->l->tabel('stat_kompetensi', 'k')->whereNotNull('k.berlaku_sampai')->orderBy('k.berlaku_sampai')->orderBy('k.id')
            ->get(['k.id', 'k.pekerja', 'k.nrp', 'k.jenis', 'k.perusahaan', 'k.company_id', 'k.berlaku_sampai'])
            ->keyBy(fn ($r) => mb_strtoupper(trim((string) $r->nrp)).'|'.$r->jenis);
        foreach ($komp as $r) {
            $sampai = substr((string) $r->berlaku_sampai, 0, 10);
            if ($sampai > $batas || $sampai < $dariLewat) continue;
            [$t, $n, $p] = $tahap(Regulasi::sisaHari($sampai, $kini));
            $hasil[] = self::butirBaru('masa_kompetensi', 'kompetensi:'.$r->id, $r->jenis.' · '.$r->pekerja.' ('.$r->nrp.')', CarbonImmutable::parse($sampai, Waktu::zona())->endOfDay(), $kini,
                $t, $n, $p, 'Kepmen 1827/2018 · SMKP Elemen IV', route('statistik.kompetensi'), $this->m->l->namaEfektif($r->perusahaan, $r->company_id), ['admin', 'hse']);
        }

        // Izin perusahaan (IUJP/IUP).
        foreach ($this->m->l->tabel('stat_perusahaan', 'p')->whereNotNull('p.berlaku_sampai')->whereBetween('p.berlaku_sampai', [$dariLewat, $batas.' 23:59:59'])
            ->get(['p.id', 'p.nama', 'p.jenis', 'p.berlaku_sampai']) as $r) {
            $sampai = substr((string) $r->berlaku_sampai, 0, 10);
            [$t, $n, $p] = $tahap(Regulasi::sisaHari($sampai, $kini));
            $hasil[] = self::butirBaru('masa_izin', 'izin:'.$r->id, 'Izin '.$r->jenis.' · '.$r->nama, CarbonImmutable::parse($sampai, Waktu::zona())->endOfDay(), $kini,
                $t, $n, $p, 'Perizinan usaha pertambangan', route('statistik.perusahaan'), $r->nama, ['hse', 'ktt']);
        }

        return $hasil;
    }

    /* ── 6. CAPA: jatuh tempo ≤ 3 hari, lewat tenggat, dan kritis > 7 hari ── */
    private function capa(CarbonImmutable $kini): array
    {
        $hasil = [];
        $hariIni = $kini->toDateString();
        $segera = $kini->addDays(3)->toDateString();

        foreach ($this->m->capa() as $d) {
            if ($d->selesai || !$d->tenggat) continue;
            $tgl = substr((string) $d->tenggat, 0, 10);
            if ($tgl > $segera) continue;

            [$tahap, $nada, $pesan] = match (true) {
                $d->kritis && $d->lewat_hari > Regulasi::CAPA_KRITIS_HARI => ['kritis', 'merah', 'CAPA kritis lewat '.$d->lewat_hari.' hari — rapor IUJP otomatis MERAH.'],
                $tgl < $hariIni => ['lewat', 'emas', 'Lewat tenggat '.$d->lewat_hari.' hari.'],
                default => ['segera', 'biru', 'Jatuh tempo '.$tgl.'.'],
            };
            $hasil[] = self::butirBaru('capa', 'capa:'.$d->id, ($d->no_tindakan ?: 'CAPA #'.$d->id).' · '.mb_strimwidth((string) $d->uraian, 0, 90, '…'),
                CarbonImmutable::parse($tgl, Waktu::zona())->endOfDay(), $kini, $tahap, $nada, $pesan, 'SMKP Elemen VI · Investigasi',
                route('investigasi.detail', $d->investigasi_id), implode(', ', $d->perusahaan) ?: null, $nada === 'merah' ? ['ktt', 'hse'] : ['hse']);
        }

        return $hasil;
    }

    /* ═══════════ Rapor IUJP ═══════════ */

    /**
     * Rapor kepatuhan tiap IUJP untuk satu bulan.
     *
     * @return list<array<string, mixed>>
     */
    public function rapor(string $ym): array
    {
        [$a, $z] = Regulasi::bulan($ym);
        $kini = $this->kini();
        $hariIni = CarbonImmutable::parse($kini->toDateString());
        $akhir = $z->lessThan($hariIni) ? $z : $hariIni->subDay();
        $hariWajib = $akhir->lessThan($a) ? 0 : (int) $a->diffInDays($akhir) + 1;
        $l = $this->m->l;

        $register = $l->model(Perusahaan::class)->get(['nama', 'jenis', 'status', 'company_id'])
            ->keyBy(fn ($p) => trim((string) $p->nama));
        $statistik = $this->m->bulan($ym);

        // Hari dengan input tepat waktu per perusahaan.
        $setelan = Setelan::untuk($l->pusat);
        $jamTenggat = $setelan->jam_tenggat ?: '09:00';
        $input = $l->tabel('stat_manpower', 'm')->whereBetween('m.tanggal', [$a->toDateString(), $z->toDateString().' 23:59:59'])
            ->where('m.status', '!=', Manpower::DRAF)->whereNotNull('m.diajukan_pada')
            ->groupBy('m.tanggal', 'm.perusahaan', 'm.company_id')
            ->selectRaw('m.tanggal, m.perusahaan, m.company_id, MIN(m.diajukan_pada) as diajukan')->get()
            ->groupBy(fn ($r) => $l->namaEfektif($r->perusahaan, $r->company_id));

        $nama = $register->filter(fn ($p) => !in_array($p->jenis, ['IUP', 'IUPK'], true) && ($p->status ?? 'Aktif') !== 'Nonaktif')->keys()
            ->merge($input->keys())->merge(array_keys($statistik['per_perusahaan'] ?? []))
            ->filter(fn ($n) => !in_array($register->get($n)?->jenis, ['IUP', 'IUPK'], true))
            ->filter(fn ($n) => $n !== '' && $n !== 'Tanpa perusahaan')->unique()->sort()->values();

        $mcu = $l->tabel('stat_mcu', 'm')->where('m.tanggal', '<=', $z->toDateString().' 23:59:59')->orderBy('m.tanggal')->orderBy('m.id')
            ->get(['m.nrp', 'm.hasil', 'm.tanggal', 'm.berlaku_sampai', 'm.perusahaan', 'm.company_id'])
            ->keyBy(fn ($r) => mb_strtoupper(trim((string) $r->nrp)));
        $komp = $l->tabel('stat_kompetensi', 'k')->orderBy('k.berlaku_sampai')->orderBy('k.id')
            ->get(['k.nrp', 'k.jenis', 'k.berlaku_sampai', 'k.perusahaan', 'k.company_id'])
            ->keyBy(fn ($r) => mb_strtoupper(trim((string) $r->nrp)).'|'.$r->jenis);
        $program = $l->tabel('stat_program', 'p')->whereBetween('p.periode', [$a->toDateString(), $z->toDateString().' 23:59:59'])
            ->get(['p.perusahaan', 'p.company_id', 'p.rencana', 'p.realisasi']);
        $capa = $this->m->capa();
        $acuan = $z->toDateString();

        $hasil = [];
        foreach ($nama as $n) {
            // Manpower SLA.
            $tepat = 0;
            foreach ($input->get($n, collect()) as $r) {
                $tgl = CarbonImmutable::parse(substr((string) $r->tanggal, 0, 10));
                if ($tgl->greaterThan($akhir)) continue;
                $batas = CarbonImmutable::parse($tgl->addDay()->toDateString().' '.$jamTenggat, Waktu::zona())->utc();
                if (CarbonImmutable::parse($r->diajukan, 'UTC')->lessThanOrEqualTo($batas)) $tepat++;
            }
            $sManpower = $hariWajib > 0 ? min(100, $tepat / $hariWajib * 100) : 100;

            // CAPA tepat waktu (jatuh tempo sampai akhir bulan).
            $capaP = $capa->filter(fn ($d) => in_array($n, $d->perusahaan, true) && $d->tenggat && substr((string) $d->tenggat, 0, 10) <= $acuan);
            $nilaiCapa = $capaP->filter(fn ($d) => $d->selesai || $d->terlambat);
            $sCapa = $nilaiCapa->count() ? $nilaiCapa->filter(fn ($d) => $d->selesai && !$d->terlambat)->count() / $nilaiCapa->count() * 100 : 100;
            $kritis = $capaP->filter(fn ($d) => $d->kritis && $d->lewat_hari > Regulasi::CAPA_KRITIS_HARI)->count();

            // MCU & kompetensi.
            $mcuP = $mcu->filter(fn ($r) => $l->namaEfektif($r->perusahaan, $r->company_id) === $n);
            $mcuSah = $mcuP->filter(fn ($r) => Regulasi::layak($r->hasil) && ($r->berlaku_sampai
                ? substr((string) $r->berlaku_sampai, 0, 10) >= $acuan : CarbonImmutable::parse($r->tanggal)->addYear()->toDateString() >= $acuan))->count();
            $kompP = $komp->filter(fn ($r) => $l->namaEfektif($r->perusahaan, $r->company_id) === $n);
            $kompSah = $kompP->filter(fn ($r) => $r->berlaku_sampai && substr((string) $r->berlaku_sampai, 0, 10) >= $acuan)->count();
            $bagian = array_filter([$mcuP->count() ? $mcuSah / $mcuP->count() * 100 : null, $kompP->count() ? $kompSah / $kompP->count() * 100 : null], fn ($v) => $v !== null);
            $sMcu = $bagian ? array_sum($bagian) / count($bagian) : 0;

            // Program KP.
            $progP = $program->filter(fn ($r) => $l->namaEfektif($r->perusahaan, $r->company_id) === $n);
            $rencana = (int) $progP->sum('rencana');
            $sProgram = $rencana > 0 ? min(100, $progP->sum('realisasi') / $rencana * 100) : 0;

            $komponen = ['manpower' => round($sManpower, 1), 'capa' => round($sCapa, 1), 'mcu' => round($sMcu, 1), 'program' => round($sProgram, 1)];
            $skor = Regulasi::skorIujp($komponen);
            $stat = $statistik['per_perusahaan'][$n] ?? null;

            $hasil[] = [
                'nama' => $n, 'jenis' => $register->get($n)?->jenis ?? 'IUJP', 'skor' => $skor, 'warna' => Regulasi::warnaIujp($skor, $kritis),
                'komponen' => $komponen, 'capa_kritis' => $kritis,
                'rincian' => [
                    'hari_tepat' => $tepat, 'hari_wajib' => $hariWajib, 'capa_tepat' => $nilaiCapa->filter(fn ($d) => $d->selesai && !$d->terlambat)->count(),
                    'capa_dinilai' => $nilaiCapa->count(), 'capa_terbuka' => $capaP->where('selesai', false)->count(),
                    'mcu_sah' => $mcuSah, 'mcu' => $mcuP->count(), 'kompetensi_sah' => $kompSah, 'kompetensi' => $kompP->count(),
                    'program_realisasi' => (int) $progP->sum('realisasi'), 'program_rencana' => $rencana,
                ],
                'jam' => $stat['jam'] ?? 0, 'pekerja' => $stat['pekerja'] ?? 0, 'kasus' => $stat['kasus'] ?? 0,
                'fr' => $stat['fr'] ?? 0, 'sr' => $stat['sr'] ?? 0,
            ];
        }

        usort($hasil, fn ($x, $y) => $x['skor'] <=> $y['skor']);

        return $hasil;
    }
}
