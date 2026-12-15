<?php

namespace App\Support;

use App\Models\LingkunganDokumen;
use App\Models\LingkunganJadwal;
use App\Models\LingkunganKomitmen;
use App\Models\LingkunganPantau;
use App\Models\LingkunganRealisasi;
use App\Models\LingkunganTitik;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Pelaksanaan persetujuan lingkungan (Update 83): matriks RKL-RPL atau
 * UKL-UPL, jadwal pemantauan per titik, realisasi per semester, dan
 * laporan pelaksanaannya.
 *
 * Keputusan kelayakan lingkungan hidup (PP 22/2021 Pasal 49) dan
 * persetujuan pernyataan kesanggupan pengelolaan lingkungan hidup
 * (Pasal 63) memuat kewajiban menyampaikan laporan pelaksanaan
 * persyaratan dan kewajibannya secara berkala setiap 6 (enam) bulan.
 * Karena itu periodenya di sini semester kalender, sama dengan neraca
 * limbah B3.
 *
 * Cakupan pemantauan dihitung per slot kalender jadwalnya (bulan,
 * triwulan, semester, tahun), bukan dari banyaknya hasil uji: dua contoh
 * pada bulan Maret tidak menggantikan bulan Februari yang terlewat. Yang
 * dihitung terpenuhi hanya hasil uji yang sudah disetujui, sama dengan
 * peringatan baku mutu, supaya angka yang belum ditinjau tidak ikut
 * masuk laporan.
 */
final class RklRpl
{
    public const JENIS_DOKUMEN = [
        'amdal'   => 'AMDAL (ANDAL dan RKL-RPL)',
        'adendum' => 'Adendum ANDAL dan RKL-RPL',
        'ukl_upl' => 'UKL-UPL',
        'delh'    => 'DELH',
        'dplh'    => 'DPLH',
    ];

    public const JENIS_DOKUMEN_SINGKAT = [
        'amdal' => 'AMDAL', 'adendum' => 'Adendum', 'ukl_upl' => 'UKL-UPL', 'delh' => 'DELH', 'dplh' => 'DPLH',
    ];

    public const JENIS_KOMITMEN = [
        'rkl' => 'Pengelolaan (RKL atau UKL)',
        'rpl' => 'Pemantauan (RPL atau UPL)',
    ];

    public const JENIS_TITIK = [
        'ambien'   => 'Mutu lingkungan (ambien)',
        'penaatan' => 'Titik penaatan (sumber atau outlet)',
    ];

    public const FREKUENSI = [
        'bulanan'  => 'Setiap bulan',
        'triwulan' => 'Setiap tiga bulan',
        'semester' => 'Setiap enam bulan',
        'tahunan'  => 'Setiap tahun',
    ];

    /** Panjang slot tiap frekuensi, dalam bulan kalender. */
    public const BULAN_SLOT = ['bulanan' => 1, 'triwulan' => 3, 'semester' => 6, 'tahunan' => 12];

    public const STATUS = [
        'terlaksana'    => 'Terlaksana',
        'sebagian'      => 'Terlaksana sebagian',
        'tidak'         => 'Tidak terlaksana',
        'tidak_berlaku' => 'Tidak berlaku pada semester ini',
    ];

    public const SLOT_LABEL = [
        'terpenuhi' => 'Terpenuhi',
        'menunggu'  => 'Menunggu tinjauan',
        'terlewat'  => 'Terlewat',
        'berjalan'  => 'Sedang berjalan',
        'belum'     => 'Belum dimulai',
        'luar'      => 'Jatuh tempo sesudah semester ini',
    ];

    /** Slot berjalan yang berakhir dalam sekian hari tanpa contoh diperingatkan (kebijakan aplikasi). */
    public const HARI_SEGERA = 7;

    /** Laporan semester lalu dianggap terlambat sesudah sekian hari (kebijakan aplikasi). */
    public const HARI_LAPOR = 30;

    private const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    private const ROMAWI = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV'];

    /**
     * Kueri satu model lewat lingkup perusahaan pengguna, atau, bila
     * $perusahaan diberikan, langsung pada perusahaan itu. Yang kedua
     * dipakai data contoh: administrator yang sedang memilih perusahaan
     * lain tetap menghasilkan salinan laporan yang lengkap.
     */
    private static function kueri(string $kelas, ?int $perusahaan): Builder
    {
        return $perusahaan === null
            ? $kelas::query()
            : $kelas::withoutGlobalScopes()->where((new $kelas)->getTable().'.company_id', $perusahaan);
    }

    /**
     * Relasi yang dimuat bersama, tanpa lingkup perusahaan bila $perusahaan diberikan.
     *
     * @param  list<string>  $nama
     * @return array<string,\Closure>
     */
    private static function relasi(array $nama, ?int $perusahaan): array
    {
        return collect($nama)->mapWithKeys(fn (string $r) => [$r => function ($q) use ($perusahaan) {
            if ($perusahaan !== null) $q->withoutGlobalScopes();
        }])->all();
    }

    /** Dokumen, matriks, titik, jadwal, realisasi, dan laporan dikelola admin, KTT, atau petugas OHSE. */
    public static function bolehKelola(?User $u): bool
    {
        return LimbahB3::bolehKelola($u);
    }

    /**
     * Semester yang diminta halaman; semester yang belum dimulai jatuh ke semester berjalan.
     *
     * @return array{0:int, 1:int}
     */
    public static function periode(mixed $tahun, mixed $semester, Carbon $hari): array
    {
        [$tahunKini, $semKini] = LimbahB3::semesterDari($hari);
        $tahun = (int) $tahun ?: $tahunKini;
        $semester = (int) $semester;
        if (!in_array($semester, [1, 2], true)) $semester = $tahun === $tahunKini ? $semKini : 2;
        if ($tahun < 2000 || $tahun > $tahunKini || ($tahun === $tahunKini && $semester > $semKini)) {
            [$tahun, $semester] = [$tahunKini, $semKini];
        }

        return [$tahun, $semester];
    }

    /** @return list<array{tahun:int, semester:int, label:string}> enam semester terakhir, terbaru lebih dulu */
    public static function semesterOpsi(Carbon $hari, int $banyak = 6): array
    {
        [$tahun, $semester] = LimbahB3::semesterDari($hari);
        $hasil = [];
        for ($i = 0; $i < $banyak; $i++) {
            $hasil[] = ['tahun' => $tahun, 'semester' => $semester, 'label' => LimbahB3::namaSemester($tahun, $semester)];
            [$tahun, $semester] = $semester === 1 ? [$tahun - 1, 2] : [$tahun, 1];
        }

        return $hasil;
    }

    /* ══════════════ slot jadwal ══════════════ */

    /**
     * Slot kalender jadwal yang memuat tanggal itu.
     *
     * @return array{awal:string, akhir:string} tanggal Y-m-d, akhir termasuk
     */
    public static function slot(string $frekuensi, \DateTimeInterface|string $tanggal): array
    {
        $n = self::BULAN_SLOT[$frekuensi] ?? 1;
        $t = LimbahB3::hari($tanggal);
        $awal = Carbon::create($t->year, intdiv($t->month - 1, $n) * $n + 1, 1, 0, 0, 0, Waktu::zona());

        return ['awal' => $awal->toDateString(), 'akhir' => $awal->copy()->addMonthsNoOverflow($n)->subDay()->toDateString()];
    }

    /**
     * Slot-slot yang bersinggungan dengan rentang [awal, akhir].
     *
     * @return list<array{awal:string, akhir:string}>
     */
    public static function slotDalam(string $frekuensi, string $awal, string $akhir): array
    {
        $hasil = [];
        for ($s = self::slot($frekuensi, $awal); $s['awal'] <= $akhir; $s = self::slot($frekuensi, LimbahB3::hari($s['akhir'])->addDay())) {
            $hasil[] = $s;
        }

        return $hasil;
    }

    public static function labelSlot(string $frekuensi, string $awal): string
    {
        $t = LimbahB3::hari($awal);

        return match ($frekuensi) {
            'bulanan'  => self::BULAN[$t->month - 1].' '.$t->year,
            'triwulan' => 'Triwulan '.self::ROMAWI[intdiv($t->month - 1, 3) + 1].' '.$t->year,
            'semester' => 'Semester '.($t->month <= 6 ? 'I' : 'II').' '.$t->year,
            default    => 'Tahun '.$t->year,
        };
    }

    public static function labelPendek(string $frekuensi, string $awal): string
    {
        $t = LimbahB3::hari($awal);

        return match ($frekuensi) {
            'bulanan'  => self::BULAN[$t->month - 1],
            'triwulan' => 'TW '.self::ROMAWI[intdiv($t->month - 1, 3) + 1],
            'semester' => 'Sem '.($t->month <= 6 ? 'I' : 'II'),
            default    => (string) $t->year,
        };
    }

    /**
     * Keadaan tiap slot satu jadwal pada periode [awal, akhir], dilihat pada $hari.
     *
     *   terpenuhi  ada hasil uji yang sudah disetujui di dalam slotnya
     *   menunggu   ada hasil uji, tetapi belum disetujui (yang ditolak
     *              tidak dihitung sama sekali)
     *   terlewat   slotnya sudah berakhir tanpa satu pun hasil uji
     *   berjalan   slotnya sedang berjalan dan belum ada hasil uji
     *   belum      slotnya belum dimulai
     *   luar       slotnya baru jatuh tempo sesudah periode ini (jadwal
     *              tahunan pada semester I) dan belum ada contohnya
     *
     * Yang dihitung wajib: terpenuhi, menunggu, dan terlewat. Lengkap
     * berarti setiap slot yang jatuh tempo di dalam periode sudah terpenuhi.
     *
     * @param  iterable<LingkunganPantau>  $sampel  hasil uji titik dan parameter jadwal itu, status apa pun
     * @return array<string,mixed>
     */
    public static function cakupan(LingkunganJadwal $j, string $awal, string $akhir, string $hari, iterable $sampel): array
    {
        $mulai = $j->mulai?->toDateString();
        $uji = collect($sampel)
            ->reject(fn (LingkunganPantau $x) => $x->status === Alur::DITOLAK)
            ->map(fn (LingkunganPantau $x) => ['tanggal' => $x->tanggal?->toDateString(), 'sah' => $x->status === Alur::DISETUJUI])
            ->filter(fn (array $u) => $u['tanggal'] !== null);

        $slot = [];
        foreach (self::slotDalam($j->frekuensi, $awal, $akhir) as $s) {
            if ($mulai !== null && $s['akhir'] < $mulai) continue;

            /* Slot yang jatuh tempo sesudah periodenya hanya melihat contoh
               sampai akhir periode: laporan semester I tidak memakai contoh
               yang baru diambil pada semester II. */
            $sampai = $s['akhir'] < $akhir ? $s['akhir'] : $akhir;
            $di = $uji->filter(fn (array $u) => $u['tanggal'] >= $s['awal'] && $u['tanggal'] <= $sampai);

            $status = match (true) {
                $di->contains(fn (array $u) => $u['sah']) => 'terpenuhi',
                $di->isNotEmpty()                         => 'menunggu',
                $s['akhir'] > $akhir                      => 'luar',
                $s['akhir'] < $hari                       => 'terlewat',
                $s['awal'] > $hari                        => 'belum',
                default                                   => 'berjalan',
            };

            $slot[] = $s + [
                'label'  => self::labelSlot($j->frekuensi, $s['awal']),
                'pendek' => self::labelPendek($j->frekuensi, $s['awal']),
                'status' => $status,
                'uji'    => $di->count(),
            ];
        }

        $hitung = array_count_values(array_column($slot, 'status'));
        $n = fn (string $k) => (int) ($hitung[$k] ?? 0);
        $wajib = $n('terpenuhi') + $n('menunggu') + $n('terlewat');

        return [
            'slot'      => $slot,
            'jumlah'    => count($slot) - $n('luar'),
            'wajib'     => $wajib,
            'terpenuhi' => $n('terpenuhi'),
            'menunggu'  => $n('menunggu'),
            'terlewat'  => $n('terlewat'),
            'berjalan'  => $n('berjalan'),
            'belum'     => $n('belum'),
            'persen'    => $wajib > 0 ? round($n('terpenuhi') / $wajib * 100, 1) : null,
            'lengkap'   => collect($slot)->every(fn (array $s) => in_array($s['status'], ['terpenuhi', 'luar'], true)),
        ];
    }

    /**
     * Gabungan cakupan beberapa jadwal (satu baris RPL, satu titik, atau semuanya).
     *
     * @param  Collection<int,array<string,mixed>>  $cakupan
     * @return array<string,mixed>
     */
    public static function gabung(Collection $cakupan): array
    {
        $jumlah = fn (string $k) => (int) $cakupan->sum($k);
        $wajib = $jumlah('wajib');

        return [
            'jadwal'    => $cakupan->count(),
            'jumlah'    => $jumlah('jumlah'),
            'wajib'     => $wajib,
            'terpenuhi' => $jumlah('terpenuhi'),
            'menunggu'  => $jumlah('menunggu'),
            'terlewat'  => $jumlah('terlewat'),
            'berjalan'  => $jumlah('berjalan'),
            'belum'     => $jumlah('belum'),
            'persen'    => $wajib > 0 ? round($jumlah('terpenuhi') / $wajib * 100, 1) : null,
            'lengkap'   => $cakupan->every(fn (array $c) => $c['lengkap']),
        ];
    }

    /**
     * Hasil uji untuk sekumpulan jadwal dalam rentang tanggal, satu kueri.
     *
     * @param  Collection<int,LingkunganJadwal>  $jadwal
     * @return Collection<string, Collection<int,LingkunganPantau>> berkunci "titik|parameter"
     */
    public static function sampel(Collection $jadwal, string $dari, string $sampai, ?int $perusahaan = null): Collection
    {
        if ($jadwal->isEmpty()) return collect();

        return self::kueri(LingkunganPantau::class, $perusahaan)
            ->whereIn('titik_id', $jadwal->pluck('titik_id')->unique()->values())
            ->whereIn('lingkungan_parameter_id', $jadwal->pluck('parameter_id')->unique()->values())
            ->where('tanggal', '>=', $dari)
            ->where('tanggal', '<', LimbahB3::hari($sampai)->addDay()->toDateString())
            ->orderBy('tanggal')->orderBy('id')
            ->get()
            ->groupBy(fn (LingkunganPantau $x) => $x->titik_id.'|'.$x->lingkungan_parameter_id);
    }

    /**
     * Cakupan tiap jadwal pada satu semester. Contohnya dimuat sejak awal
     * tahun supaya slot tahunan pada semester II ikut melihat contoh yang
     * diambil pada semester I.
     *
     * @param  Collection<int,LingkunganJadwal>  $jadwal
     * @return Collection<int,array<string,mixed>> berkunci id jadwal
     */
    public static function cakupanSemester(Collection $jadwal, int $tahun, int $semester, string $hari, ?int $perusahaan = null): Collection
    {
        [$awal, $akhir] = LimbahB3::semester($tahun, $semester);
        $sampel = self::sampel($jadwal, sprintf('%04d-01-01', $tahun), $akhir->toDateString(), $perusahaan);

        return $jadwal->mapWithKeys(fn (LingkunganJadwal $j) => [$j->id => self::cakupan(
            $j, $awal->toDateString(), $akhir->toDateString(), $hari,
            $sampel->get($j->titik_id.'|'.$j->parameter_id, collect()),
        )]);
    }

    /**
     * Jadwal aktif pada titik aktif yang termasuk pemantauan sebuah dokumen:
     * lewat baris RPL-nya, atau lewat titik yang ditetapkan dokumen itu.
     *
     * @return Collection<int,LingkunganJadwal>
     */
    public static function jadwalDokumen(LingkunganDokumen $d, ?int $perusahaan = null): Collection
    {
        return self::kueri(LingkunganJadwal::class, $perusahaan)
            ->with(self::relasi(['titik', 'parameter', 'komitmen'], $perusahaan))
            ->where('aktif', true)
            ->whereIn('titik_id', self::kueri(LingkunganTitik::class, $perusahaan)->where('aktif', true)->select('id'))
            ->where(fn ($q) => $q
                ->whereIn('komitmen_id', self::kueri(LingkunganKomitmen::class, $perusahaan)->where('dokumen_id', $d->id)->select('id'))
                ->orWhereIn('titik_id', self::kueri(LingkunganTitik::class, $perusahaan)->where('dokumen_id', $d->id)->select('id')))
            ->get()
            ->sortBy(fn (LingkunganJadwal $j) => ($j->titik?->kode ?? '').'|'.($j->parameter?->kode ?? ''))
            ->values();
    }

    /* ══════════════ pelaksanaan satu semester ══════════════ */

    /**
     * Pelaksanaan satu dokumen pada satu semester: tiap baris RKL-RPL dengan
     * realisasinya dan, untuk baris RPL berjadwal, cakupan pengambilan
     * contohnya; jadwal beserta slotnya; ringkasan hasil uji yang sudah
     * disetujui; dan angka ringkas untuk kartu dan laporan.
     *
     * Persen ketaatan = baris terlaksana ÷ baris aktif yang berlaku pada
     * semester itu (kebijakan aplikasi; terlaksana sebagian dan yang belum
     * diisi dihitung belum taat).
     *
     * @return array<string,mixed>
     */
    public static function susun(LingkunganDokumen $d, int $tahun, int $semester, string $hari, ?int $perusahaan = null): array
    {
        [$awal, $akhir] = LimbahB3::semester($tahun, $semester);

        $komitmen = self::kueri(LingkunganKomitmen::class, $perusahaan)->where('dokumen_id', $d->id)
            ->orderByDesc('aktif')->orderBy('jenis')->orderBy('kode')->get();
        $realisasi = self::kueri(LingkunganRealisasi::class, $perusahaan)->with(self::relasi(['pengguna'], $perusahaan))
            ->whereIn('komitmen_id', $komitmen->pluck('id'))
            ->where('tahun', $tahun)->where('semester', $semester)
            ->get()->keyBy('komitmen_id');
        $jadwal = self::jadwalDokumen($d, $perusahaan);
        $cakupan = self::cakupanSemester($jadwal, $tahun, $semester, $hari, $perusahaan);

        $baris = $komitmen->map(function (LingkunganKomitmen $k) use ($realisasi, $jadwal, $cakupan) {
            $milik = $jadwal->where('komitmen_id', $k->id);

            return $k->toView() + [
                'realisasi' => $realisasi->get($k->id)?->toView(),
                'jadwal'    => $milik->count(),
                'cakupan'   => $k->jenis === 'rpl' && $milik->isNotEmpty()
                    ? self::gabung($milik->map(fn (LingkunganJadwal $j) => $cakupan[$j->id])->values())
                    : null,
            ];
        })->values();

        $titikIds = $jadwal->pluck('titik_id')
            ->merge(self::kueri(LingkunganTitik::class, $perusahaan)->where('dokumen_id', $d->id)->pluck('id'))
            ->unique()->values();
        $uji = self::kueri(LingkunganPantau::class, $perusahaan)->with(self::relasi(['parameter', 'titikPantau'], $perusahaan))
            ->whereIn('titik_id', $titikIds)
            ->where('status', Alur::DISETUJUI)
            ->where('tanggal', '>=', $awal->toDateString())
            ->where('tanggal', '<', $akhir->copy()->addDay()->toDateString())
            ->orderBy('tanggal')->get();

        $hasil = $uji->groupBy(fn (LingkunganPantau $x) => $x->titik_id.'|'.$x->lingkungan_parameter_id)
            ->map(function (Collection $g) {
                /** @var LingkunganPantau $x */
                $x = $g->first();
                $nilai = $g->map(fn (LingkunganPantau $y) => (float) $y->nilai);
                $langgar = $g->filter(fn (LingkunganPantau $y) => $y->melanggar());

                return [
                    'titik'      => $x->titikPantau?->label() ?? $x->titik,
                    'titikKode'  => $x->titikPantau?->kode,
                    'parameter'  => $x->parameter?->nama,
                    'kode'       => $x->parameter?->kode,
                    'satuan'     => $x->parameter?->satuan,
                    'rentang'    => $x->parameter?->rentangLabel(),
                    'acuan'      => $x->parameter?->acuan,
                    'jumlah'     => $g->count(),
                    'min'        => $nilai->min(),
                    'maks'       => $nilai->max(),
                    'rata'       => round((float) $nilai->avg(), 3),
                    'melampaui'  => $langgar->count(),
                    'tanggalMelampaui' => $langgar->map(fn (LingkunganPantau $y) => $y->tanggal?->format('d-m-Y'))->values()->all(),
                ];
            })
            ->sortBy(fn (array $h) => ($h['titikKode'] ?? $h['titik']).'|'.$h['kode'])
            ->values();

        $aktif = $baris->where('aktif', true);
        $hitung = function (?string $jenis) use ($aktif): array {
            $b = $jenis === null ? $aktif : $aktif->where('jenis', $jenis);
            $status = $b->map(fn (array $x) => $x['realisasi']['status'] ?? 'kosong')->countBy();
            $n = fn (string $k) => (int) ($status[$k] ?? 0);
            $berlaku = $b->count() - $n('tidak_berlaku');

            return [
                'jumlah'        => $b->count(),
                'terlaksana'    => $n('terlaksana'),
                'sebagian'      => $n('sebagian'),
                'tidak'         => $n('tidak'),
                'tidak_berlaku' => $n('tidak_berlaku'),
                'kosong'        => $n('kosong'),
                'persen'        => $berlaku > 0 ? round($n('terlaksana') / $berlaku * 100, 1) : null,
            ];
        };

        return [
            'periode' => [
                'tahun'    => $tahun,
                'semester' => $semester,
                'nama'     => LimbahB3::namaSemester($tahun, $semester),
                'awal'     => $awal->format('d-m-Y'),
                'akhir'    => $akhir->format('d-m-Y'),
                'berakhir' => $akhir->toDateString() < $hari,
            ],
            'komitmen' => $baris->all(),
            'jadwal'   => $jadwal->map(fn (LingkunganJadwal $j) => $j->toView() + ['cakupan' => $cakupan[$j->id]])->values()->all(),
            'hasil'    => $hasil->all(),
            'ringkas'  => [
                'semua'          => $hitung(null),
                'rkl'            => $hitung('rkl'),
                'rpl'            => $hitung('rpl'),
                'pemantauan'     => self::gabung($cakupan->values()),
                'uji'            => $uji->count(),
                'melampaui'      => $uji->filter(fn (LingkunganPantau $x) => $x->melanggar())->count(),
                'rplTanpaJadwal' => $aktif->where('jenis', 'rpl')->where('jadwal', 0)->pluck('kode')->values()->all(),
            ],
        ];
    }

    /**
     * Salinan ringkas pelaksanaan yang disimpan bersama laporan semester,
     * supaya yang dilaporkan tetap terbaca meski data sesudahnya berubah.
     *
     * @param  array<string,mixed>  $data  hasil susun()
     * @return array<string,mixed>
     */
    public static function salinan(array $data): array
    {
        return [
            'periode'  => $data['periode'],
            'ringkas'  => $data['ringkas'],
            'komitmen' => collect($data['komitmen'])->where('aktif', true)->map(fn (array $k) => [
                'kode'    => $k['kode'],
                'jenis'   => $k['jenis'],
                'dampak'  => $k['dampak'],
                'status'  => $k['realisasi']['status'] ?? null,
                'uraian'  => $k['realisasi']['uraian'] ?? null,
                'cakupan' => $k['cakupan']['persen'] ?? null,
            ])->values()->all(),
            'hasil' => collect($data['hasil'])->map(fn (array $h) => collect($h)->only([
                'titik', 'kode', 'satuan', 'rentang', 'jumlah', 'min', 'maks', 'rata', 'melampaui',
            ])->all())->values()->all(),
        ];
    }
}
