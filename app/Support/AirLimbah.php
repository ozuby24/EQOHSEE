<?php

namespace App\Support;

use App\Models\AirPelampauan;
use App\Models\AirPenaatan;
use App\Models\AirPenaatanBaku;
use App\Models\LingkunganJadwal;
use App\Models\LingkunganPantau;
use App\Models\User;
use App\Models\WaterLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Penaatan air limbah tambang (Update 84).
 *
 * Acuan utamanya Kepmen LH 113/2003 tentang baku mutu air limbah usaha
 * pertambangan batu bara:
 *
 *   Pasal 3     baku mutu setiap saat tidak boleh dilampaui; pelampauan
 *               karena keadaan atau cuaca tertentu (hujan di atas normal,
 *               Pasal 1 angka 9) wajib dilaporkan beserta penanggulangannya
 *   Pasal 8     titik penaatan di saluran keluar kolam pengendap sebelum
 *               dibuang ke air permukaan
 *   Pasal 10    pH diperiksa dan debit dicatat setiap hari; seluruh
 *               parameter diuji laboratorium terakreditasi paling sedikit
 *               sebulan sekali; laporan paling sedikit tiga bulan sekali
 *   Lampiran I  penambangan: pH 6 sampai 9, TSS 400, Fe 7, Mn 4 mg/L
 *   Lampiran II pengolahan/pencucian: pH 6 sampai 9, TSS 200, Fe 7, Mn 4 mg/L
 *
 * Persetujuan teknis dan SLO mengikuti Permen LHK 5/2021: sesudah masa
 * uji coba berakhir, pembuangan dihentikan sampai SLO terbit (Pasal 18
 * ayat (2)). Baku mutu per titik boleh lebih ketat daripada Lampiran,
 * karena persetujuan teknis atau peraturan daerah dapat menetapkannya.
 *
 * Yang dihitung hanya data yang sudah disetujui: catatan harian penirisan
 * untuk pH dan debit, hasil uji pemantauan mutu untuk laboratorium.
 * Beban pencemaran = kadar (mg/L) x debit (m3/hari) / 1000 = kg/hari.
 */
final class AirLimbah
{
    public const KEGIATAN = [
        'penambangan' => 'Penambangan (Lampiran I)',
        'pengolahan'  => 'Pengolahan atau pencucian (Lampiran II)',
    ];

    /** Lampiran Kepmen LH 113/2003: kode => [nama, satuan, kadar minimum, kadar maksimum]. */
    public const BAKU_KEPMEN = [
        'penambangan' => [
            'PH'  => ['Derajat keasaman (pH)', '-', 6.0, 9.0],
            'TSS' => ['Residu tersuspensi (TSS)', 'mg/L', null, 400.0],
            'FE'  => ['Besi (Fe) total', 'mg/L', null, 7.0],
            'MN'  => ['Mangan (Mn) total', 'mg/L', null, 4.0],
        ],
        'pengolahan' => [
            'PH'  => ['Derajat keasaman (pH)', '-', 6.0, 9.0],
            'TSS' => ['Residu tersuspensi (TSS)', 'mg/L', null, 200.0],
            'FE'  => ['Besi (Fe) total', 'mg/L', null, 7.0],
            'MN'  => ['Mangan (Mn) total', 'mg/L', null, 4.0],
        ],
    ];

    public const ACUAN_KEPMEN = [
        'penambangan' => 'Kepmen LH 113/2003 Lampiran I',
        'pengolahan'  => 'Kepmen LH 113/2003 Lampiran II',
    ];

    public const JENIS_IZIN = [
        'pertek'    => 'Persetujuan teknis (Permen LHK 5/2021)',
        'izin_lama' => 'Izin pembuangan air limbah (sebelum PP 22/2021)',
    ];

    public const STATUS_IZIN = [
        'slo'         => 'SLO terbit',
        'uji_coba'    => 'Masa uji coba',
        'tertahan'    => 'Uji coba berakhir tanpa SLO',
        'belum_slo'   => 'Belum ber-SLO',
        'berlaku'     => 'Izin berlaku',
        'kedaluwarsa' => 'Izin kedaluwarsa',
        'tanpa_izin'  => 'Belum ada persetujuan',
    ];

    public const PENYEBAB = [
        'cuaca'       => 'Kondisi cuaca tertentu (hujan di atas normal)',
        'keadaan'     => 'Keadaan tertentu lain (mis. kerusakan fasilitas)',
        'operasional' => 'Pengolahan tidak berjalan semestinya',
        'lain'        => 'Penyebab lain',
    ];

    public const JENIS_TEMUAN = [
        'lab'    => 'Uji laboratorium',
        'beban'  => 'Beban pencemaran',
        'harian' => 'Pemantauan harian',
        'debit'  => 'Debit harian',
    ];

    /** Kolom catatan harian penirisan untuk kode parameter yang juga diukur harian. */
    public const KOLOM_HARIAN = ['PH' => 'ph', 'TSS' => 'tss_mgl', 'FE' => 'fe_mgl', 'MN' => 'mn_mgl'];

    /** Uji coba atau izin yang berakhir dalam sekian hari diperingatkan (kebijakan aplikasi). */
    public const HARI_IZIN = 30;

    /** Laporan triwulan lalu dianggap terlambat sesudah sekian hari (kebijakan aplikasi). */
    public const HARI_LAPOR = 30;

    /** Slot uji bulanan yang berakhir dalam sekian hari tanpa contoh diperingatkan (kebijakan aplikasi). */
    public const HARI_SEGERA = 7;

    private const NAMA_TRIWULAN = [
        1 => 'Triwulan I (Januari sampai Maret)',
        2 => 'Triwulan II (April sampai Juni)',
        3 => 'Triwulan III (Juli sampai September)',
        4 => 'Triwulan IV (Oktober sampai Desember)',
    ];

    private const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    public static function bolehKelola(?User $u): bool
    {
        return LimbahB3::bolehKelola($u);
    }

    /* ══════════════ periode ══════════════ */

    /** @return array{0:Carbon,1:Carbon} awal dan akhir triwulan, waktu setempat */
    public static function triwulan(int $tahun, int $triwulan): array
    {
        $awal = Carbon::create($tahun, ($triwulan - 1) * 3 + 1, 1, 0, 0, 0, Waktu::zona());

        return [$awal, $awal->copy()->addMonthsNoOverflow(3)->subDay()];
    }

    /** @return array{0:int,1:int} */
    public static function triwulanDari(Carbon $t): array
    {
        return [$t->year, intdiv($t->month - 1, 3) + 1];
    }

    /** @return array{0:int,1:int} */
    public static function triwulanLalu(Carbon $t): array
    {
        [$tahun, $tw] = self::triwulanDari($t);

        return $tw === 1 ? [$tahun - 1, 4] : [$tahun, $tw - 1];
    }

    public static function namaTriwulan(int $tahun, int $triwulan): string
    {
        return (self::NAMA_TRIWULAN[$triwulan] ?? 'Triwulan '.$triwulan).' '.$tahun;
    }

    /** Tahun dan triwulan dari isian, dibatasi sampai triwulan berjalan. @return array{0:int,1:int} */
    public static function periode(mixed $tahun, mixed $triwulan, Carbon $hari): array
    {
        [$tahunKini, $twKini] = self::triwulanDari($hari);
        $tahun = (int) $tahun ?: $tahunKini;
        $triwulan = (int) $triwulan;
        if ($triwulan < 1 || $triwulan > 4) $triwulan = $tahun === $tahunKini ? $twKini : 4;
        if ($tahun < 2000 || $tahun > $tahunKini || ($tahun === $tahunKini && $triwulan > $twKini)) {
            [$tahun, $triwulan] = [$tahunKini, $twKini];
        }

        return [$tahun, $triwulan];
    }

    /** @return list<array{tahun:int, triwulan:int, label:string}> delapan triwulan terakhir, terbaru lebih dulu */
    public static function triwulanOpsi(Carbon $hari, int $banyak = 8): array
    {
        [$tahun, $tw] = self::triwulanDari($hari);
        $hasil = [];
        for ($i = 0; $i < $banyak; $i++) {
            $hasil[] = ['tahun' => $tahun, 'triwulan' => $tw, 'label' => self::namaTriwulan($tahun, $tw)];
            [$tahun, $tw] = $tw === 1 ? [$tahun - 1, 4] : [$tahun, $tw - 1];
        }

        return $hasil;
    }

    /* ══════════════ aturan dasar ══════════════ */

    public static function lampau(?float $min, ?float $maks, ?float $nilai): bool
    {
        if ($nilai === null) return false;
        if ($min !== null && $nilai < $min) return true;

        return $maks !== null && $nilai > $maks;
    }

    public static function batasLabel(?float $min, ?float $maks, ?string $satuan): string
    {
        $s = $satuan && $satuan !== '-' ? ' '.$satuan : '';
        $a = fn (float $v) => LimbahB3::angka($v);

        return match (true) {
            $min !== null && $maks !== null => $a($min).' sampai '.$a($maks).$s,
            $maks !== null => 'maks '.$a($maks).$s,
            $min !== null  => 'min '.$a($min).$s,
            default        => 'tanpa batas',
        };
    }

    /** Beban pencemaran hanya bermakna bila kadarnya massa per volume (mg/L). */
    public static function bermassa(?string $satuan): bool
    {
        return str_contains(strtolower(str_replace(' ', '', (string) $satuan)), 'mg/l');
    }

    /** kg/hari = kadar (mg/L, sama dengan g/m3) x debit (m3/hari) / 1000. */
    public static function beban(?float $kadarMgL, ?float $debitM3Hari): ?float
    {
        if ($kadarMgL === null || $debitM3Hari === null) return null;

        return round($kadarMgL * $debitM3Hari / 1000, 3);
    }

    /** m3/hari ke liter/detik. */
    public static function literPerDetik(?float $m3Hari): ?float
    {
        return $m3Hari === null ? null : round($m3Hari * 1000 / 86400, 2);
    }

    /**
     * Keadaan persetujuan pembuangan pada satu hari.
     *
     *   tanpa_izin   nomor persetujuan teknis atau izin belum dicatat
     *   kedaluwarsa  izin bermasa berlaku sudah lewat
     *   berlaku      izin pembuangan lama yang masih berlaku
     *   slo          persetujuan teknis dan SLO-nya sudah terbit
     *   uji_coba     persetujuan teknis dalam masa uji coba, SLO belum terbit
     *   tertahan     masa uji coba berakhir dan SLO belum terbit: pembuangan
     *                dihentikan (Permen LHK 5/2021 Pasal 18 ayat (2))
     *   belum_slo    persetujuan teknis ada, tetapi masa uji coba dan SLO belum dicatat
     *
     * @return array{kode:string, label:string, boleh:bool, ket:string, sisa:int|null, sejak:string|null}
     */
    public static function statusIzin(AirPenaatan $p, string $hari): array
    {
        $h = LimbahB3::hari($hari);
        $tgl = fn ($d) => $d?->format('Y-m-d');
        $sisa = fn ($d) => $d ? (int) $h->diffInDays(LimbahB3::hari($d), false) : null;
        $hasil = fn (string $kode, bool $boleh, string $ket, ?int $s = null, ?string $sejak = null) => [
            'kode' => $kode, 'label' => self::STATUS_IZIN[$kode], 'boleh' => $boleh, 'ket' => $ket, 'sisa' => $s, 'sejak' => $sejak,
        ];

        if (blank($p->izin_nomor)) {
            return $hasil('tanpa_izin', false, 'Nomor persetujuan teknis atau izin pembuangan belum dicatat.');
        }
        if ($p->izin_berlaku_sampai && $tgl($p->izin_berlaku_sampai) < $hari) {
            return $hasil('kedaluwarsa', false, 'Izin berakhir '.$p->izin_berlaku_sampai->format('d-m-Y').'.', $sisa($p->izin_berlaku_sampai),
                LimbahB3::hari($p->izin_berlaku_sampai)->addDay()->toDateString());
        }
        if ($p->jenis_izin === 'izin_lama') {
            return $hasil('berlaku', true, $p->izin_berlaku_sampai
                ? 'Berlaku sampai '.$p->izin_berlaku_sampai->format('d-m-Y').'.'
                : 'Masa berlakunya tidak dicatat.', $sisa($p->izin_berlaku_sampai));
        }
        if (filled($p->slo_nomor) && $p->slo_tanggal && $tgl($p->slo_tanggal) <= $hari) {
            return $hasil('slo', true, 'SLO '.$p->slo_nomor.' terbit '.$p->slo_tanggal->format('d-m-Y').'.');
        }
        if ($p->uji_coba_sampai) {
            return $tgl($p->uji_coba_sampai) >= $hari
                ? $hasil('uji_coba', true, 'Uji coba sampai '.$p->uji_coba_sampai->format('d-m-Y').'; SLO belum terbit.', $sisa($p->uji_coba_sampai))
                : $hasil('tertahan', false, 'Uji coba berakhir '.$p->uji_coba_sampai->format('d-m-Y')
                    .' dan SLO belum terbit. Pembuangan dihentikan sampai SLO terbit (Permen LHK 5/2021 Pasal 18 ayat (2)).',
                    $sisa($p->uji_coba_sampai), LimbahB3::hari($p->uji_coba_sampai)->addDay()->toDateString());
        }

        return $hasil('belum_slo', false, 'Persetujuan teknis tercatat, tetapi masa uji coba dan SLO-nya belum.');
    }

    /* ══════════════ data ══════════════ */

    /**
     * Kueri lewat lingkup perusahaan pengguna, atau langsung pada perusahaan
     * $perusahaan (data contoh dan salinan laporan untuk administrator).
     */
    private static function kueri(string $kelas, ?int $perusahaan): Builder
    {
        return $perusahaan === null
            ? $kelas::query()
            : $kelas::withoutGlobalScopes()->where((new $kelas)->getTable().'.company_id', $perusahaan);
    }

    /**
     * Titik penaatan beserta titik, kolam, dan baku mutunya.
     *
     * @return Collection<int,AirPenaatan>
     */
    public static function titik(?int $perusahaan = null, bool $aktifSaja = true): Collection
    {
        $lepas = function ($q) use ($perusahaan) {
            if ($perusahaan !== null) $q->withoutGlobalScopes();
        };

        return self::kueri(AirPenaatan::class, $perusahaan)
            ->with(['titik' => $lepas, 'kolam' => $lepas, 'baku' => $lepas, 'baku.parameter' => $lepas])
            ->when($aktifSaja, fn ($q) => $q->where('aktif', true))
            ->orderByDesc('aktif')->orderBy('id')->get()
            ->sortBy(fn (AirPenaatan $p) => ($p->aktif ? '0' : '1').$p->kode())->values();
    }

    /**
     * Penaatan sekumpulan titik pada periode [awal, akhir], dilihat pada $hari.
     *
     * @param  Collection<int,AirPenaatan>  $titik  dengan relasi titik, kolam, baku.parameter
     * @return array{titik: list<array<string,mixed>>, ringkas: array<string,mixed>}
     */
    public static function susun(Collection $titik, string $awal, string $akhir, string $hari, ?int $perusahaan = null): array
    {
        $batas = $akhir < $hari ? $akhir : $hari;
        $sesudah = LimbahB3::hari($akhir)->addDay()->toDateString();

        $kolamId = $titik->pluck('water_sump_id')->filter()->unique()->values();
        $log = $kolamId->isEmpty() ? collect() : self::kueri(WaterLog::class, $perusahaan)
            ->whereIn('water_sump_id', $kolamId)
            ->where('tanggal', '>=', $awal)->where('tanggal', '<', $sesudah)
            ->orderBy('tanggal')->orderBy('id')->get()
            ->groupBy('water_sump_id');

        $paramId = $titik->flatMap(fn (AirPenaatan $p) => $p->baku->pluck('parameter_id'))->unique()->values();
        $uji = $paramId->isEmpty() ? collect() : self::kueri(LingkunganPantau::class, $perusahaan)
            ->whereIn('titik_id', $titik->pluck('titik_id'))
            ->whereIn('lingkungan_parameter_id', $paramId)
            ->where('tanggal', '>=', $awal)->where('tanggal', '<', $sesudah)
            ->orderBy('tanggal')->orderBy('id')->get()
            ->groupBy(fn (LingkunganPantau $x) => $x->titik_id.'|'.$x->lingkungan_parameter_id);

        $catatan = $titik->isEmpty() ? collect() : self::kueri(AirPelampauan::class, $perusahaan)
            ->with(['pengguna'])
            ->whereIn('penaatan_id', $titik->pluck('id'))
            ->get()
            ->keyBy(fn (AirPelampauan $c) => $c->penaatan_id.'|'.$c->kunci);

        $hasil = [];
        foreach ($titik as $p) {
            $hasil[] = self::satuTitik($p, $awal, $akhir, $batas, $hari,
                ($log[$p->water_sump_id] ?? collect())->filter(fn (WaterLog $l) => $l->tanggal->toDateString() <= $batas)->values(),
                $uji, $catatan);
        }

        return ['titik' => $hasil, 'ringkas' => self::ringkas($hasil)];
    }

    /**
     * @param  Collection<int,WaterLog>  $log  catatan kolam titik ini sampai $batas, status apa pun
     * @param  Collection<string,Collection<int,LingkunganPantau>>  $uji
     * @param  Collection<string,AirPelampauan>  $catatan
     * @return array<string,mixed>
     */
    private static function satuTitik(AirPenaatan $p, string $awal, string $akhir, string $batas, string $hari, Collection $log, Collection $uji, Collection $catatan): array
    {
        $sah = $log->where('status', Alur::DISETUJUI)->values();
        $perTanggal = $sah->keyBy(fn (WaterLog $l) => $l->tanggal->toDateString());
        $bakuPh = $p->baku->first(fn (AirPenaatanBaku $b) => strtoupper((string) $b->parameter?->kode) === 'PH');
        $debitMaks = $p->debit_maks_m3_hari;

        /* ---------- harian: pH dan debit (Pasal 10 ayat (2) huruf a) ---------- */

        $hariPeriode = $awal <= $batas ? (int) LimbahB3::hari($awal)->diffInDays(LimbahB3::hari($batas)) + 1 : 0;
        $membuang = $sah->filter(fn (WaterLog $l) => $l->debit_keluar_m3 > 0);
        $taat = $membuang->filter(fn (WaterLog $l) => $l->ph !== null
            && !($bakuPh && $bakuPh->lampau($l->ph))
            && !($debitMaks !== null && $l->debit_keluar_m3 > $debitMaks));
        $harian = [
            'hari'        => $hariPeriode,
            'tercatat'    => $sah->count(),
            'menunggu'    => $log->whereIn('status', [Alur::DRAF, Alur::DIAJUKAN])->count(),
            'kosong'      => $p->water_sump_id ? max(0, $hariPeriode - $log->where('status', '!=', Alur::DITOLAK)->count()) : null,
            'membuang'    => $membuang->count(),
            'tanpaPh'     => $membuang->whereNull('ph')->count(),
            'phLampau'    => $bakuPh ? $sah->filter(fn (WaterLog $l) => $bakuPh->lampau($l->ph))->count() : 0,
            'phMin'       => $sah->whereNotNull('ph')->min('ph'),
            'phMaks'      => $sah->whereNotNull('ph')->max('ph'),
            'debitLampau' => $debitMaks !== null ? $membuang->filter(fn (WaterLog $l) => $l->debit_keluar_m3 > $debitMaks)->count() : 0,
            'volume'      => round((float) $membuang->sum('debit_keluar_m3'), 2),
            'debitMaks'   => $membuang->isEmpty() ? null : round((float) $membuang->max('debit_keluar_m3'), 2),
            'debitRata'   => $membuang->isEmpty() ? null : round((float) $membuang->avg('debit_keluar_m3'), 2),
            'hariTaat'    => $taat->count(),
            'ketaatan'    => $membuang->isEmpty() ? null : round($taat->count() / $membuang->count() * 100, 1),
        ];

        /* ---------- laboratorium bulanan dan beban (Pasal 10 ayat (2) huruf b) ---------- */

        $jadwal = new LingkunganJadwal(['frekuensi' => 'bulanan', 'mulai' => $p->mulai()]);
        $lab = [];
        $temuan = [];
        foreach ($p->baku->sortBy(fn (AirPenaatanBaku $b) => $b->parameter?->kode)->values() as $b) {
            $semua = $uji->get($p->titik_id.'|'.$b->parameter_id, collect());
            $disetujui = $semua->where('status', Alur::DISETUJUI)->values();
            $cakupan = RklRpl::cakupan($jadwal, $awal, $akhir, $hari, $semua);
            $bermassa = $b->bermassa();

            $baris = $disetujui->map(function (LingkunganPantau $x) use ($b, $bermassa, $perTanggal) {
                $debit = $perTanggal->get($x->tanggal->toDateString())?->debit_keluar_m3;
                $beban = $bermassa ? self::beban($x->nilai, $debit) : null;

                return ['uji' => $x, 'debit' => $debit, 'beban' => $beban,
                        'lampau' => $b->lampau($x->nilai),
                        'bebanLampau' => $beban !== null && $b->beban_maks_kg_hari !== null && $beban > $b->beban_maks_kg_hari];
            });

            foreach ($baris as $r) {
                if ($r['lampau']) {
                    $temuan[] = self::temuan($p, 'lab', 'lab:'.$r['uji']->id, $r['uji']->tanggal->toDateString(), $b, $r['uji']->nilai,
                        $b->batasLabel(), $b->parameter?->satuan, $perTanggal, $catatan);
                }
                if ($r['bebanLampau']) {
                    $temuan[] = self::temuan($p, 'beban', 'beban:'.$r['uji']->id, $r['uji']->tanggal->toDateString(), $b, $r['beban'],
                        'maks '.LimbahB3::angka($b->beban_maks_kg_hari).' kg/hari', 'kg/hari', $perTanggal, $catatan);
                }
            }

            $lab[] = [
                'parameterId' => $b->parameter_id,
                'kode'        => $b->parameter?->kode,
                'nama'        => $b->parameter?->nama,
                'satuan'      => $b->parameter?->satuan,
                'batas'       => $b->batasLabel(),
                'bebanMaks'   => $b->beban_maks_kg_hari,
                'acuan'       => $b->acuan,
                'cakupan'     => $cakupan,
                'uji'         => $disetujui->count(),
                'menunggu'    => $semua->whereIn('status', [Alur::DRAF, Alur::DIAJUKAN])->count(),
                'min'         => $disetujui->isEmpty() ? null : (float) $disetujui->min('nilai'),
                'maks'        => $disetujui->isEmpty() ? null : (float) $disetujui->max('nilai'),
                'rata'        => $disetujui->isEmpty() ? null : round((float) $disetujui->avg('nilai'), 3),
                'lampau'      => $baris->where('lampau', true)->count(),
                'bermassa'    => $bermassa,
                'bebanTertinggi' => $baris->pluck('beban')->filter(fn ($v) => $v !== null)->max(),
                'bebanLampau' => $baris->where('bebanLampau', true)->count(),
                'bebanBulan'  => $bermassa ? self::bebanBulanan($disetujui, $sah, $awal, $akhir) : null,
                'terakhir'    => ($t = $disetujui->last()) ? [
                    'tanggal' => $t->tanggal->format('d-m-Y'), 'nilai' => $t->nilai, 'lampau' => $b->lampau($t->nilai),
                ] : null,
            ];
        }

        /* ---------- pemantauan harian yang melampaui (pH, TSS, Fe, Mn, debit) ---------- */

        foreach ($sah as $l) {
            foreach ($p->baku as $b) {
                $kolom = self::KOLOM_HARIAN[strtoupper((string) $b->parameter?->kode)] ?? null;
                if ($kolom === null || $l->{$kolom} === null || !$b->lampau($l->{$kolom})) continue;
                $temuan[] = self::temuan($p, 'harian', 'harian:'.$l->id.':'.strtoupper((string) $b->parameter->kode),
                    $l->tanggal->toDateString(), $b, $l->{$kolom}, $b->batasLabel(), $b->parameter?->satuan, $perTanggal, $catatan);
            }
            if ($debitMaks !== null && $l->debit_keluar_m3 > $debitMaks) {
                $temuan[] = self::temuan($p, 'debit', 'debit:'.$l->id, $l->tanggal->toDateString(), null, $l->debit_keluar_m3,
                    'maks '.LimbahB3::angka($debitMaks).' m³/hari', 'm³/hari', $perTanggal, $catatan);
            }
        }

        usort($temuan, fn (array $a, array $b) => [$b['tanggal'], $a['kunci']] <=> [$a['tanggal'], $b['kunci']]);
        $cakupanLab = RklRpl::gabung(collect($lab)->pluck('cakupan'));
        $ujiSah = (int) collect($lab)->sum('uji');
        $ujiLampau = (int) collect($lab)->sum('lampau');

        return [
            'id'      => $p->id,
            'kode'    => $p->kode(),
            'label'   => $p->label(),
            'izin'    => self::statusIzin($p, $hari),
            'kolam'   => $p->kolam ? trim($p->kolam->kode.' '.$p->kolam->nama) : null,
            'harian'  => $harian,
            'lab'     => $lab,
            'cakupan' => $cakupanLab,
            'ketaatanLab' => $ujiSah > 0 ? round(($ujiSah - $ujiLampau) / $ujiSah * 100, 1) : null,
            'ujiSah'  => $ujiSah,
            'ujiLampau' => $ujiLampau,
            'temuan'  => $temuan,
            'temuanJumlah'   => count($temuan),
            'temuanDicatat'  => count(array_filter($temuan, fn (array $t) => $t['catatan'] !== null)),
            'temuanDilapor'  => count(array_filter($temuan, fn (array $t) => $t['catatan']['dilaporkan'] ?? null)),
        ];
    }

    /**
     * Satu temuan pelampauan beserta catatannya, bila sudah ada.
     *
     * @param  Collection<string,WaterLog>  $perTanggal
     * @param  Collection<string,AirPelampauan>  $catatan
     * @return array<string,mixed>
     */
    private static function temuan(AirPenaatan $p, string $jenis, string $kunci, string $tanggal, ?AirPenaatanBaku $b, float $nilai,
                                   string $batas, ?string $satuan, Collection $perTanggal, Collection $catatan): array
    {
        $c = $catatan->get($p->id.'|'.$kunci);

        return [
            'kunci'       => $kunci,
            'penaatanId'  => $p->id,
            'titik'       => $p->kode(),
            'jenis'       => $jenis,
            'jenisLabel'  => self::JENIS_TEMUAN[$jenis],
            'tanggal'     => $tanggal,
            'tanggalLabel'=> LimbahB3::hari($tanggal)->format('d-m-Y'),
            'parameterId' => $b?->parameter_id,
            'parameter'   => $b?->parameter?->kode ?? 'Debit',
            'nama'        => $b?->parameter?->nama ?? 'Debit air limbah',
            'nilai'       => round($nilai, 4),
            'satuan'      => $satuan,
            'batas'       => $batas,
            'curahHujan'  => $perTanggal->get($tanggal)?->curah_hujan_mm,
            'catatan'     => $c?->toView(),
        ];
    }

    /**
     * Beban per bulan: rata-rata kadar uji bulan itu x volume yang dibuang bulan itu / 1000 (kg).
     *
     * @param  Collection<int,LingkunganPantau>  $uji  disetujui
     * @param  Collection<int,WaterLog>  $sah  catatan harian disetujui
     * @return array{bulan: list<array<string,mixed>>, total: float, lengkap: bool}
     */
    private static function bebanBulanan(Collection $uji, Collection $sah, string $awal, string $akhir): array
    {
        $bulan = [];
        foreach (RklRpl::slotDalam('bulanan', $awal, $akhir) as $s) {
            $di = fn (Carbon $t) => $t->toDateString() >= $s['awal'] && $t->toDateString() <= $s['akhir'];
            $kadar = $uji->filter(fn (LingkunganPantau $x) => $di($x->tanggal));
            $volume = (float) $sah->filter(fn (WaterLog $l) => $di($l->tanggal))->sum('debit_keluar_m3');
            $rata = $kadar->isEmpty() ? null : (float) $kadar->avg('nilai');
            $bulan[] = [
                'label'  => self::BULAN[LimbahB3::hari($s['awal'])->month - 1],
                'kadar'  => $rata === null ? null : round($rata, 3),
                'volume' => round($volume, 2),
                'beban'  => $rata === null ? null : round($rata * $volume / 1000, 2),
            ];
        }

        return [
            'bulan'   => $bulan,
            'total'   => round((float) collect($bulan)->sum(fn (array $b) => $b['beban'] ?? 0), 2),
            'lengkap' => collect($bulan)->every(fn (array $b) => $b['beban'] !== null || $b['volume'] <= 0),
        ];
    }

    /**
     * @param  list<array<string,mixed>>  $titik
     * @return array<string,mixed>
     */
    private static function ringkas(array $titik): array
    {
        $c = collect($titik);
        $membuang = (int) $c->sum('harian.membuang');
        $hariTaat = (int) $c->sum('harian.hariTaat');
        $ujiSah = (int) $c->sum('ujiSah');
        $ujiLampau = (int) $c->sum('ujiLampau');

        return [
            'titik'         => $c->count(),
            'izinBermasalah'=> $c->filter(fn (array $t) => !$t['izin']['boleh'])->count(),
            'membuang'      => $membuang,
            'tanpaPh'       => (int) $c->sum('harian.tanpaPh'),
            'volume'        => round((float) $c->sum('harian.volume'), 2),
            'ketaatanHarian'=> $membuang > 0 ? round($hariTaat / $membuang * 100, 1) : null,
            'ujiSah'        => $ujiSah,
            'ujiLampau'     => $ujiLampau,
            'ketaatanLab'   => $ujiSah > 0 ? round(($ujiSah - $ujiLampau) / $ujiSah * 100, 1) : null,
            'cakupan'       => RklRpl::gabung($c->pluck('cakupan')),
            'temuan'        => (int) $c->sum('temuanJumlah'),
            'dicatat'       => (int) $c->sum('temuanDicatat'),
            'dilaporkan'    => (int) $c->sum('temuanDilapor'),
        ];
    }

    /**
     * Salinan ringkas untuk disimpan bersama laporan: angka per titik dan
     * per parameter, tanpa rincian slot dan isi catatan pelampauan.
     *
     * @param  array{titik: list<array<string,mixed>>, ringkas: array<string,mixed>}  $data
     * @return array<string,mixed>
     */
    public static function salinan(array $data): array
    {
        return [
            'ringkas' => $data['ringkas'],
            'titik'   => array_map(fn (array $t) => [
                'kode'    => $t['kode'],
                'label'   => $t['label'],
                'izin'    => $t['izin']['label'],
                'harian'  => $t['harian'],
                'ketaatanLab' => $t['ketaatanLab'],
                'cakupan' => array_diff_key($t['cakupan'], ['slot' => true]),
                'lab'     => array_map(fn (array $l) => [
                    'kode' => $l['kode'], 'batas' => $l['batas'], 'uji' => $l['uji'], 'min' => $l['min'], 'maks' => $l['maks'],
                    'rata' => $l['rata'], 'lampau' => $l['lampau'], 'bebanTertinggi' => $l['bebanTertinggi'],
                    'bebanTotal' => $l['bebanBulan']['total'] ?? null,
                ], $t['lab']),
                'temuan'  => array_map(fn (array $x) => [
                    'tanggal' => $x['tanggal'], 'jenis' => $x['jenis'], 'parameter' => $x['parameter'], 'nilai' => $x['nilai'],
                    'batas' => $x['batas'], 'penyebab' => $x['catatan']['penyebab'] ?? null, 'dilaporkan' => $x['catatan']['dilaporkan'] ?? null,
                ], $t['temuan']),
            ], $data['titik']),
        ];
    }
}
