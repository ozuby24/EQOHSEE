<?php

namespace App\Support;

use App\Models\PjpKontrak;
use App\Models\PjpKontrakEvaluasi;
use App\Models\PjpKontrakInspeksi;
use App\Models\PjpKontrakKinerja;
use App\Models\PjpLaporan;
use App\Models\TindakLanjut;
use App\Support\Statistik\Regulasi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Pemantauan CSMS selama dan sesudah pekerjaan (Update 80): inspeksi
 * lapangan, kinerja K3 bulanan, dan evaluasi akhir kontrak.
 *
 * Rumus FR dan SR memakai App\Support\Statistik\Regulasi (Kepdirjen Minerba
 * 185.K/37.04/DJB/2019: per 1.000.000 jam kerja; kematian dibebani 6.000
 * hari), sama dengan OHSEC Statistik, supaya angka kontraktor dapat
 * dibandingkan langsung dengan angka perusahaan.
 *
 * Butir inspeksi, selang inspeksi, bobot aspek evaluasi, dan ambang
 * peringkat adalah kebijakan bawaan aplikasi, bukan angka peraturan.
 */
final class CsmsPantau
{
    /**
     * Butir inspeksi lapangan: [teks, label pendek, kritis].
     *
     * Butir kritis adalah aturan yang pelanggarannya dapat langsung
     * mencelakai: temuannya harus dikoreksi di tempat atau pekerjaannya
     * dihentikan, tidak cukup dicatat untuk ditindaklanjuti nanti.
     */
    public const BUTIR = [
        'apd'        => ['APD dipakai lengkap dan sesuai bahaya pekerjaan', 'APD', true],
        'izin'       => ['Izin kerja dan JSA ada di lokasi dan dipahami pekerja', 'izin kerja/JSA', true],
        'pengawas'   => ['Pengawas kontraktor hadir di lokasi kerja', 'pengawas', true],
        'kompetensi' => ['Operator dan teknisi memegang SIMPER atau sertifikat yang sesuai', 'kompetensi/SIMPER', true],
        'alat'       => ['Peralatan dan kendaraan layak pakai (P2H atau inspeksi harian)', 'kelayakan alat', true],
        'isolasi'    => ['Energi berbahaya diisolasi (LOTO) dan pengaman mesin terpasang', 'isolasi energi', true],
        'area'       => ['Area kerja dibarikade dan diberi rambu', 'barikade/rambu', false],
        'kerapian'   => ['Area kerja rapi dan bersih (5R)', 'kerapian', false],
        'b3'         => ['Bahan kimia, B3, dan limbah disimpan dan diberi label dengan benar', 'B3/limbah', false],
        'darurat'    => ['Sarana darurat tersedia: APAR, P3K, jalur evakuasi, titik kumpul', 'sarana darurat', false],
        'komunikasi' => ['Radio dan nomor darurat berfungsi', 'komunikasi', false],
        'toolbox'    => ['Toolbox meeting atau safety talk dilakukan sebelum kerja', 'toolbox meeting', false],
        'lingkungan' => ['Tidak ada ceceran oli atau tumpahan; debu dan air larian dikendalikan', 'lingkungan', false],
    ];

    public const JAWAB = ['baik', 'temuan', 'na'];

    /** Status kontrak yang boleh diinspeksi: sejak mobilisasi sampai sebelum selesai. */
    public const STATUS_INSPEKSI = ['mobilisasi', 'berjalan', 'dihentikan'];

    /** Selang terpanjang antar-inspeksi lapangan menurut tingkat risiko kontrak (hari). */
    public const HARI_INSPEKSI = ['rendah' => 30, 'sedang' => 30, 'tinggi' => 14, 'kritis' => 7];

    /** Tenggat tindak lanjut temuan inspeksi (hari). */
    public const TENGGAT_KRITIS = 1;
    public const TENGGAT_BIASA = 7;

    /** Aspek evaluasi akhir: [label, bobot %, keterangan dasar usulan]. Bobot berjumlah 100. */
    public const ASPEK = [
        'kecelakaan' => ['Kinerja kecelakaan', 30, 'Kecelakaan ringan, berat, dan mati selama kontrak.'],
        'inspeksi'   => ['Hasil inspeksi lapangan', 25, 'Rata-rata skor inspeksi lapangan pemberi kerja.'],
        'temuan'     => ['Penyelesaian temuan', 20, 'Temuan inspeksi yang ditutup sebelum tenggatnya.'],
        'pelaporan'  => ['Laporan kinerja bulanan', 15, 'Bulan yang dilaporkan sebelum tanggal batas.'],
        'kepatuhan'  => ['Kepatuhan aturan', 10, 'Penghentian pekerjaan dan temuan kritis selama kontrak.'],
    ];

    /** Peringkat dari total evaluasi: [label, batas bawah]. Diurutkan dari yang tertinggi. */
    public const PERINGKAT = [
        'sangat_baik' => ['Sangat baik', 85],
        'baik'        => ['Baik', 70],
        'cukup'       => ['Cukup', 55],
        'kurang'      => ['Kurang', 0],
    ];

    public const REKOMENDASI = [
        'lanjut'    => 'Dapat dipakai lagi',
        'bersyarat' => 'Dapat dipakai lagi dengan perbaikan',
        'tidak'     => 'Tidak direkomendasikan',
    ];

    /* ══════════════ inspeksi lapangan ══════════════ */

    /** @return list<string> butir yang bertemuan */
    public static function temuan(array $jawaban): array
    {
        return array_values(array_filter(array_keys(self::BUTIR), fn (string $k) => ($jawaban[$k] ?? null) === 'temuan'));
    }

    /** @return list<string> butir kritis yang bertemuan */
    public static function kritis(array $jawaban): array
    {
        return array_values(array_filter(self::temuan($jawaban), fn (string $k) => self::BUTIR[$k][2]));
    }

    /** Persen butir baik dari butir yang berlaku; null bila tidak ada yang berlaku. */
    public static function skor(array $jawaban): ?int
    {
        $baik = 0;
        $nilai = 0;
        foreach (array_keys(self::BUTIR) as $k) {
            $j = $jawaban[$k] ?? null;
            if ($j === 'baik') { $baik++; $nilai++; }
            elseif ($j === 'temuan') $nilai++;
        }

        return $nilai > 0 ? (int) round($baik / $nilai * 100) : null;
    }

    /** @param list<string> $kunci */
    public static function masalah(array $kunci): string
    {
        return implode(', ', array_map(fn (string $k) => self::BUTIR[$k][1] ?? $k, $kunci));
    }

    public static function hariInspeksi(string $tingkat): int
    {
        return self::HARI_INSPEKSI[$tingkat] ?? self::HARI_INSPEKSI['rendah'];
    }

    /**
     * Kapan inspeksi lapangan berikutnya paling lambat: inspeksi terakhir,
     * atau izin mulai kerja bila belum pernah, ditambah selang tingkat
     * risikonya. Null bila pekerjaan belum dimulai.
     */
    public static function inspeksiBerikut(PjpKontrak $k, ?Carbon $terakhir): ?Carbon
    {
        $dasar = $terakhir !== null
            ? self::hari($terakhir)
            : (self::hari(Waktu::lokal($k->izin_mulai_pada)) ?? ($k->praKerja() ? null : self::hari($k->mulai)));

        return $dasar?->addDays(self::hariInspeksi($k->tingkat_risiko));
    }

    /**
     * Keadaan pemantauan satu kontrak: inspeksi terakhir dan batas inspeksi
     * berikutnya, bulan yang laporannya belum masuk, dan tindak lanjut
     * temuannya. Dipakai bersama detail kontrak, dasbor Kinerja, dan
     * peringatan, supaya ketiganya menghitung dengan cara yang sama.
     *
     * @param  Collection<int,TindakLanjut>|null  $tindak  tindak lanjut inspeksi kontrak ini; dimuat bila null
     * @return array{inspeksi:int, terakhir:?PjpKontrakInspeksi, berikut:?Carbon, belumLapor:list<string>,
     *               tindak:Collection<int,TindakLanjut>, terbuka:int, terlambat:Collection<int,TindakLanjut>}
     */
    public static function keadaan(PjpKontrak $k, ?Collection $tindak = null, ?Carbon $hari = null): array
    {
        $hari = self::hari($hari ?? Waktu::kini());
        $inspeksi = $k->relationLoaded('inspeksis') ? $k->inspeksis : $k->inspeksis()->get();
        $kinerja = $k->relationLoaded('kinerjas') ? $k->kinerjas : $k->kinerjas()->get();
        $tindak ??= self::tindakLanjut($inspeksi->pluck('id')->map(fn ($v) => (int) $v)->all());

        $terakhir = $inspeksi->sortByDesc(fn (PjpKontrakInspeksi $i) => $i->waktu?->format('Y-m-d H:i:s'))->first();
        $ada = $kinerja->map(fn (PjpKontrakKinerja $r) => $r->periode?->format('Y-m-01'))->filter()->flip();

        return [
            'inspeksi'   => $inspeksi->count(),
            'terakhir'   => $terakhir,
            'berikut'    => $k->status === 'berjalan' ? self::inspeksiBerikut($k, $terakhir?->waktu) : null,
            'belumLapor' => array_values(array_filter(self::bulanWajib($k, $hari), fn (string $b) => !$ada->has($b))),
            'tindak'     => $tindak,
            'terbuka'    => $tindak->whereIn('status', TindakLanjut::TERBUKA)->count(),
            'terlambat'  => $tindak->filter(fn (TindakLanjut $t) => self::terlambat($t, $hari))->values(),
        ];
    }

    /* ══════════════ kinerja bulanan ══════════════ */

    /** Tanggal batas laporan sebuah bulan: tanggal PjpLaporan::BATAS_TANGGAL_LAPORAN bulan berikutnya. */
    public static function batasLapor(Carbon $periode): Carbon
    {
        return self::hari($periode)->startOfMonth()->addMonthNoOverflow()->day(PjpLaporan::BATAS_TANGGAL_LAPORAN);
    }

    /** Dilaporkan pada atau sebelum tanggal batas, menurut tanggal setempat. */
    public static function tepatWaktu(?Carbon $periode, ?Carbon $dilaporkan): bool
    {
        if ($periode === null || $dilaporkan === null) return false;

        return self::hari(Waktu::lokal($dilaporkan))->lte(self::batasLapor($periode));
    }

    /**
     * Seluruh bulan masa kerja kontrak: sejak bulan pekerjaan pertama kali
     * diizinkan mulai (atau jadwal mulai bila tidak tercatat) sampai bulan
     * kontrak ditutup, atau bulan ini bila masih berjalan. Kosong bila
     * pekerjaan belum dimulai. Melanjutkan pekerjaan yang dihentikan tidak
     * menggeser awalnya (mulai_kerja_pada).
     *
     * @return list<string> 'Y-m-01', urut dari yang terlama
     */
    public static function bulanKontrak(PjpKontrak $k, ?Carbon $hari = null): array
    {
        if ($k->praKerja()) return [];

        $hari = self::hari($hari ?? Waktu::kini());
        $awal = self::hari(Waktu::lokal($k->mulai_kerja_pada ?? $k->izin_mulai_pada)) ?? self::hari($k->mulai);
        if ($awal === null) return [];

        $akhir = $k->status === 'selesai'
            ? (self::hari(Waktu::lokal($k->selesai_pada)) ?? self::hari($k->selesai) ?? $hari->copy())
            : $hari->copy();
        if ($akhir->gt($hari)) $akhir = $hari->copy();
        $akhir = $akhir->startOfMonth();

        $bulan = [];
        for ($p = $awal->copy()->startOfMonth(); $p->lte($akhir) && count($bulan) < 120; $p->addMonthNoOverflow()) {
            $bulan[] = $p->format('Y-m-01');
        }

        return $bulan;
    }

    /**
     * Bulan yang laporannya sudah wajib masuk: bulan masa kerja yang tanggal
     * batas laporannya sudah lewat.
     *
     * @return list<string> 'Y-m-01'
     */
    public static function bulanWajib(PjpKontrak $k, ?Carbon $hari = null): array
    {
        $hari = self::hari($hari ?? Waktu::kini());

        return array_values(array_filter(
            self::bulanKontrak($k, $hari),
            fn (string $b) => self::batasLapor(Carbon::parse($b))->lt($hari),
        ));
    }

    /**
     * Jumlah dan rasio dari sekumpulan laporan bulanan.
     *
     * @param  iterable<PjpKontrakKinerja>  $baris
     * @return array<string,int|float>
     */
    public static function metrik(iterable $baris): array
    {
        $m = [
            'bulan' => 0, 'jam' => 0.0, 'pekerja' => 0, 'ringan' => 0, 'berat' => 0, 'mati' => 0, 'kasus' => 0,
            'hariHilang' => 0, 'p3k' => 0, 'nyaris' => 0, 'kerusakan' => 0, 'inspeksiRencana' => 0,
            'inspeksiRealisasi' => 0, 'observasi' => 0, 'toolbox' => 0, 'pelatihan' => 0.0,
        ];

        foreach ($baris as $r) {
            $m['bulan']++;
            $m['jam'] += (float) $r->jam_kerja;
            $m['pekerja'] = max($m['pekerja'], (int) $r->jumlah_pekerja);
            $m['ringan'] += (int) $r->kecelakaan_ringan;
            $m['berat'] += (int) $r->kecelakaan_berat;
            $m['mati'] += (int) $r->kecelakaan_mati;
            $m['hariHilang'] += (int) $r->hari_hilang;
            $m['p3k'] += (int) $r->p3k;
            $m['nyaris'] += (int) $r->nyaris;
            $m['kerusakan'] += (int) $r->kerusakan;
            $m['inspeksiRencana'] += (int) $r->inspeksi_rencana;
            $m['inspeksiRealisasi'] += (int) $r->inspeksi_realisasi;
            $m['observasi'] += (int) $r->observasi;
            $m['toolbox'] += (int) $r->toolbox;
            $m['pelatihan'] += (float) $r->pelatihan_jam;
        }

        $m['kasus'] = $m['ringan'] + $m['berat'] + $m['mati'];
        $m['jam'] = round($m['jam'], 2);
        $m['pelatihan'] = round($m['pelatihan'], 1);
        $m['fr'] = Regulasi::fr($m['kasus'], $m['jam']);
        $m['sr'] = Regulasi::sr($m['hariHilang'] + $m['mati'] * Regulasi::BEBAN_MATI, $m['jam']);
        $m['realisasi'] = $m['inspeksiRencana'] > 0 ? (int) round($m['inspeksiRealisasi'] / $m['inspeksiRencana'] * 100) : null;

        return $m;
    }

    /* ══════════════ evaluasi akhir ══════════════ */

    /** @param array<string,int|float> $nilai berkunci seperti ASPEK */
    public static function total(array $nilai): float
    {
        $t = 0.0;
        foreach (self::ASPEK as $a => [, $bobot]) $t += (float) ($nilai[$a] ?? 0) * $bobot / 100;

        return round($t, 1);
    }

    public static function peringkat(float $total): string
    {
        foreach (self::PERINGKAT as $k => [, $batas]) {
            if ($total >= $batas) return $k;
        }

        return 'kurang';
    }

    /**
     * Rekomendasi yang boleh dipilih. "Dapat dipakai lagi" tanpa syarat
     * tertutup bagi kontrak berperingkat Kurang dan kontrak yang memakan
     * korban jiwa: keduanya menuntut perbaikan yang dicatat lebih dulu.
     *
     * @return list<string>
     */
    public static function rekomendasiBoleh(float $total, int $mati): array
    {
        $boleh = array_keys(self::REKOMENDASI);
        if (self::peringkat($total) === 'kurang' || $mati > 0) {
            $boleh = array_values(array_diff($boleh, ['lanjut']));
        }

        return $boleh;
    }

    /**
     * Tindak lanjut yang lahir dari inspeksi lapangan sekumpulan kontrak.
     *
     * @param  list<int>  $inspeksiId
     * @return Collection<int,TindakLanjut>
     */
    public static function tindakLanjut(array $inspeksiId): Collection
    {
        if ($inspeksiId === []) return collect();

        return TindakLanjut::query()
            ->where('sumber_type', PjpKontrakInspeksi::class)
            ->whereIn('sumber_id', $inspeksiId)
            ->get();
    }

    /** Tindak lanjut yang masih terbuka dan sudah melewati tenggatnya, menurut tanggal setempat. */
    public static function terlambat(TindakLanjut $t, ?Carbon $hari = null): bool
    {
        $hari = self::hari($hari ?? Waktu::kini());

        return in_array($t->status, TindakLanjut::TERBUKA, true)
            && $t->target_selesai !== null
            && self::hari($t->target_selesai)->lt($hari);
    }

    /**
     * Nilai usulan tiap aspek dari data kontrak, beserta dasarnya. Penilai
     * boleh mengubahnya; usulan ini yang ditampilkan di formulir.
     *
     * @param  Collection<int,TindakLanjut>|null  $tindak  tindak lanjut inspeksi kontrak ini; dimuat bila null
     * @return array<string,array{nilai:?int, dasar:string}>
     */
    public static function usulan(PjpKontrak $k, ?Carbon $hari = null, ?Collection $tindak = null): array
    {
        $hari = self::hari($hari ?? Waktu::kini());
        $inspeksi = $k->relationLoaded('inspeksis') ? $k->inspeksis : $k->inspeksis()->get();
        $kinerja = $k->relationLoaded('kinerjas') ? $k->kinerjas : $k->kinerjas()->get();
        $m = self::metrik($kinerja);

        // Kecelakaan.
        $kecelakaan = max(0, 100 - 15 * $m['ringan'] - 40 * $m['berat'] - 100 * $m['mati']);
        $dasarKecelakaan = $m['kasus'] === 0
            ? 'Tanpa kecelakaan tambang dalam '.$m['bulan'].' laporan bulanan.'
            : "{$m['ringan']} ringan, {$m['berat']} berat, {$m['mati']} mati; FR ".self::angka($m['fr']).', SR '.self::angka($m['sr']).'.';

        // Inspeksi lapangan.
        $skor = $inspeksi->pluck('skor')->filter(fn ($v) => $v !== null);
        $nilaiInspeksi = $skor->isEmpty() ? null : (int) round($skor->avg());
        $dasarInspeksi = $skor->isEmpty()
            ? 'Belum ada inspeksi lapangan; isi nilainya dari pengamatan pengawas.'
            : 'Rata-rata '.$skor->count().' inspeksi lapangan.';

        // Penyelesaian temuan.
        $tl = $tindak ?? self::tindakLanjut($inspeksi->pluck('id')->map(fn ($v) => (int) $v)->all());
        $tepat = 0;
        $dihitung = 0;
        foreach ($tl as $t) {
            if ($t->status === 'batal') continue;
            if ($t->status === 'selesai') {
                $dihitung++;
                if ($t->target_selesai === null || ($t->selesai_pada !== null && $t->selesai_pada->toDateString() <= $t->target_selesai->toDateString())) $tepat++;
            } elseif (self::terlambat($t, $hari)) {
                $dihitung++;
            }
        }
        $nilaiTemuan = $dihitung > 0 ? (int) round($tepat / $dihitung * 100) : 100;
        $dasarTemuan = $dihitung > 0 ? "{$tepat} dari {$dihitung} temuan ditutup sebelum tenggat." : 'Tidak ada temuan yang jatuh tempo.';

        // Pelaporan bulanan.
        $wajib = self::bulanWajib($k, $hari);
        $ada = $kinerja->keyBy(fn (PjpKontrakKinerja $r) => $r->periode?->format('Y-m-01'));
        $tepatLapor = count(array_filter($wajib, fn (string $b) => $ada->get($b)?->tepatWaktu() === true));
        $nilaiLapor = $wajib !== [] ? (int) round($tepatLapor / count($wajib) * 100) : 100;
        $dasarLapor = $wajib !== [] ? "{$tepatLapor} dari ".count($wajib).' bulan dilaporkan tepat waktu.' : 'Belum ada bulan yang wajib dilaporkan.';

        // Kepatuhan.
        $henti = max($inspeksi->where('hentikan', true)->count(), $k->dihentikan_pada ? 1 : 0);
        $kritis = $inspeksi->filter(fn ($i) => $i->kritis && !$i->hentikan)->count();
        $nilaiPatuh = max(0, 100 - 25 * $henti - 10 * $kritis);
        $dasarPatuh = "{$henti} penghentian pekerjaan, {$kritis} temuan kritis yang dikoreksi di tempat.";

        return [
            'kecelakaan' => ['nilai' => $kecelakaan, 'dasar' => $dasarKecelakaan],
            'inspeksi'   => ['nilai' => $nilaiInspeksi, 'dasar' => $dasarInspeksi],
            'temuan'     => ['nilai' => $nilaiTemuan, 'dasar' => $dasarTemuan],
            'pelaporan'  => ['nilai' => $nilaiLapor, 'dasar' => $dasarLapor],
            'kepatuhan'  => ['nilai' => $nilaiPatuh, 'dasar' => $dasarPatuh],
        ];
    }

    /**
     * Evaluasi akhir terbaru tiap PJP.
     *
     * @param  list<int>  $pjpId
     * @return Collection<int,PjpKontrakEvaluasi> berkunci pjp_id
     */
    public static function evaluasiTerakhir(array $pjpId): Collection
    {
        if ($pjpId === []) return collect();

        return PjpKontrakEvaluasi::query()
            ->with('kontrak:id,pjp_id,nomor,judul')
            ->whereHas('kontrak', fn ($q) => $q->whereIn('pjp_id', $pjpId))
            ->orderByDesc('tanggal')->orderByDesc('id')
            ->get()
            ->groupBy(fn (PjpKontrakEvaluasi $e) => (int) $e->kontrak?->pjp_id)
            ->map(fn (Collection $c) => $c->first());
    }

    /**
     * Tanggal setempat tengah malam menurut jam dinding nilainya sendiri.
     *
     * Kolom DATE terbaca sebagai tengah malam UTC dan kolom waktu sebagai
     * jam setempat; membandingkan keduanya sebagai saat meleset delapan
     * jam. Yang dibandingkan di sini selalu TANGGAL-nya.
     */
    public static function hari(\DateTimeInterface|string|null $v): ?Carbon
    {
        if ($v === null || $v === '') return null;
        $teks = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : substr((string) $v, 0, 10);

        return Carbon::parse($teks, Waktu::zona())->startOfDay();
    }

    public static function angka(float $v, int $desimal = 2): string
    {
        return number_format($v, $desimal, ',', '.');
    }

    public static function namaBulan(Carbon|string $periode): string
    {
        $p = $periode instanceof Carbon ? $periode : Carbon::parse($periode);

        return $p->translatedFormat('F Y');
    }
}
