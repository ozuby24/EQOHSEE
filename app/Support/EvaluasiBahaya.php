<?php

namespace App\Support;

use App\Models\HazardReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Evaluasi Temuan — penilaian menyeluruh atas hazard report dan temuan
 * inspeksi satu periode.
 *
 * Halaman Analitik menjawab "siapa melapor berapa terhadap targetnya".
 * Yang di sini menjawab pertanyaan manajemen: apakah bahaya yang
 * ditemukan BENAR-BENAR DIKENDALIKAN — ditutup, tepat tenggat, dengan
 * pengendalian yang kuat, berbukti, dan dari data yang dapat dipercaya.
 *
 * Seluruh angkanya dihitung di sini dari satu kumpulan laporan, sehingga
 * layar, lembar cetak, dan perbandingan periode tidak pernah berbeda.
 *
 * ── Tanggal dibandingkan sebagai TANGGAL KALENDER ──
 *
 * Kolom DATE terbaca sebagai tengah malam UTC, sedangkan "hari ini" dan
 * waktu tutup adalah waktu tambang. Dibandingkan sebagai saat, laporan
 * yang ditutup pukul 07.00 WITA pada hari tenggatnya terbaca terlambat
 * (23.00 UTC hari sebelumnya … atau sebaliknya). Karena itu semuanya
 * diubah ke untaian 'Y-m-d' lebih dulu — lihat Waktu::sisaHari.
 */
final class EvaluasiBahaya
{
    /**
     * Bobot komponen indeks kinerja. Komponen tanpa data (penyebutnya
     * nol) dikeluarkan dan bobotnya dibagi ulang: periode tanpa satu pun
     * temuan risiko tinggi tidak boleh dihukum nol untuk komponen itu,
     * dan tidak boleh pula diberi seratus.
     */
    public const BOBOT = [
        'penyelesaian' => 25,
        'tepat'        => 25,
        'tinggi'       => 15,
        'hirarki'      => 15,
        'bukti'        => 10,
        'data'         => 10,
    ];

    /** Hirarki yang mengubah bahayanya sendiri, bukan perilaku orang di dekatnya. */
    public const KUAT = ['Eliminasi', 'Substitusi', 'Rekayasa'];

    public const WARNA_HIRARKI = [
        'Eliminasi'     => '#15803D',
        'Substitusi'    => '#22A35A',
        'Rekayasa'      => '#2563EB',
        'Administratif' => '#D97706',
        'APD'           => '#DC2626',
    ];

    public const WARNA_SALURAN = [
        'Formulir web'    => '#2563EB',
        'Mode Lapangan'   => '#16A34A',
        'Temuan inspeksi' => '#D97706',
    ];

    /** Bobot risiko untuk peringkat lokasi: satu temuan tinggi ≈ lima temuan rendah. */
    public const BOBOT_RISIKO = ['Tinggi' => 5, 'Sedang' => 3, 'Rendah' => 1];

    /** Kelompok umur temuan terbuka (hari sejak ditemukan). */
    public const UMUR = [
        ['≤ 3 hari', 0, 3],
        ['4–7 hari', 4, 7],
        ['8–14 hari', 8, 14],
        ['15–30 hari', 15, 30],
        ['> 30 hari', 31, null],
    ];

    public const HARI = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    /** Blok jam temuan — [jam awal, jam akhir] inklusif. */
    public const BLOK = [
        'Dini hari' => [0, 5],
        'Pagi'      => [6, 11],
        'Siang'     => [12, 17],
        'Malam'     => [18, 23],
    ];

    /** Pilihan periode bergulir; selain ini, 'YYYY-MM' untuk satu bulan. */
    public const PERIODE = [
        '12b'   => '12 bulan terakhir',
        '6b'    => '6 bulan terakhir',
        '3b'    => '3 bulan terakhir',
        'ytd'   => 'Tahun berjalan',
        'semua' => 'Seluruh data',
    ];

    private string $hariIni;

    /** @var array<int,array<string,mixed>> ciri tiap laporan, dihitung sekali */
    private array $ciri = [];

    /** @var array<string,mixed> */
    private array $simpan = [];

    /**
     * @param Collection<int,HazardReport> $hazard laporan periode ini
     * @param Collection<int,\App\Models\Inspection> $inspeksi inspeksi periode ini
     * @param Collection<int,\App\Models\InspectionItem> $butir butir inspeksi periode ini, with('inspection')
     */
    public function __construct(
        private readonly Collection $hazard,
        private readonly Collection $inspeksi = new Collection(),
        private readonly Collection $butir = new Collection(),
        ?string $hariIni = null,
    ) {
        $this->hariIni = $hariIni ?? Waktu::kini()->toDateString();
    }

    /* ═════════════════════ periode ═════════════════════ */

    /**
     * Rentang tanggal sebuah pilihan periode, beserta periode
     * pembandingnya yang sama panjang tepat sebelum itu.
     *
     * @return array{nilai:string,label:string,awal:?string,akhir:?string,lalu:?array{awal:string,akhir:string,label:string}}
     */
    public static function periode(?string $nilai, Carbon $kini): array
    {
        $hariIni = $kini->copy()->startOfDay();
        $nilai = (string) $nilai;

        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $nilai)) {
            $awal  = Carbon::parse($nilai.'-01', $kini->getTimezone())->startOfDay();
            $akhir = $awal->copy()->endOfMonth()->startOfDay();
            $la    = $awal->copy()->subMonthNoOverflow();

            return [
                'nilai' => $nilai,
                'label' => $awal->translatedFormat('F Y'),
                'awal'  => $awal->toDateString(),
                'akhir' => $akhir->toDateString(),
                'lalu'  => [
                    'awal'  => $la->toDateString(),
                    'akhir' => $la->copy()->endOfMonth()->toDateString(),
                    'label' => $la->translatedFormat('F Y'),
                ],
            ];
        }

        if ($nilai === 'semua') {
            return ['nilai' => 'semua', 'label' => self::PERIODE['semua'], 'awal' => null, 'akhir' => null, 'lalu' => null];
        }

        if ($nilai === 'ytd') {
            $awal = $hariIni->copy()->startOfYear();
            $la   = $awal->copy()->subYear();
            $lz   = $hariIni->copy()->subYearNoOverflow();

            return [
                'nilai' => 'ytd',
                'label' => self::PERIODE['ytd'].' '.$awal->year,
                'awal'  => $awal->toDateString(),
                'akhir' => $hariIni->toDateString(),
                'lalu'  => [
                    'awal'  => $la->toDateString(),
                    'akhir' => $lz->toDateString(),
                    'label' => self::rentang($la->toDateString(), $lz->toDateString()),
                ],
            ];
        }

        $bulan = match ($nilai) { '6b' => 6, '3b' => 3, default => 12 };
        $awal  = $hariIni->copy()->startOfMonth()->subMonthsNoOverflow($bulan - 1);
        $la    = $awal->copy()->subMonthsNoOverflow($bulan);
        $lz    = $awal->copy()->subDay();

        return [
            'nilai' => $bulan.'b',
            'label' => self::PERIODE[$bulan.'b'],
            'awal'  => $awal->toDateString(),
            'akhir' => $hariIni->toDateString(),
            'lalu'  => [
                'awal'  => $la->toDateString(),
                'akhir' => $lz->toDateString(),
                'label' => self::rentang($la->toDateString(), $lz->toDateString()),
            ],
        ];
    }

    /** "1 Jan 2026 – 4 Des 2026" */
    public static function rentang(?string $awal, ?string $akhir): string
    {
        if (!$awal || !$akhir) return 'Seluruh data';

        return Carbon::parse($awal)->translatedFormat('j M Y').' – '.Carbon::parse($akhir)->translatedFormat('j M Y');
    }

    /* ═════════════════════ ciri per laporan ═════════════════════ */

    /**
     * Ciri satu laporan yang dipakai berulang di seluruh evaluasi.
     *
     *   dinilai     tenggatnya dapat dinilai: ada batas akhir DAN (sudah
     *               ditutup dengan waktu tutup tercatat, ATAU batasnya
     *               sudah lewat). Yang masih terbuka dan belum jatuh
     *               tempo belum dapat disebut tepat atau terlambat.
     *   tepat       dinilai, ditutup, dan tanggal tutupnya ≤ batas akhir.
     *   jatuhTempo  sudah ditutup, tidak bertenggat, atau tenggatnya
     *               sudah lewat — dasar "penyelesaian". Laporan kemarin
     *               yang masih dalam tenggat tidak menurunkan angka itu.
     *
     * @return array<string,mixed>
     */
    private function ciri(HazardReport $r): array
    {
        return $this->ciri[spl_object_id($r)] ??= $this->hitungCiri($r);
    }

    /** @return array<string,mixed> */
    private function hitungCiri(HazardReport $r): array
    {
        $tgl      = $r->tanggal?->format('Y-m-d');
        $batas    = $r->batas_akhir?->format('Y-m-d');
        $tutup    = $r->status === 'Closed';
        $tglTutup = $tutup ? Waktu::lokal($r->closed_at)?->toDateString() : null;
        $lewat    = !$tutup && $batas !== null && $batas < $this->hariIni;
        $dinilai  = $batas !== null && (($tutup && $tglTutup !== null) || $lewat);

        return [
            'tgl'        => $tgl,
            'batas'      => $batas,
            'tutup'      => $tutup,
            'tglTutup'   => $tglTutup,
            'hariTutup'  => ($tutup && $tgl !== null && $tglTutup !== null) ? max(0, self::selisih($tgl, $tglTutup)) : null,
            'dinilai'    => $dinilai,
            'tepat'      => $dinilai && $tutup && $tglTutup <= $batas,
            'lewat'      => $lewat,
            'lewatHari'  => $lewat ? self::selisih($batas, $this->hariIni) : 0,
            'jatuhTempo' => $tutup || $batas === null || $batas < $this->hariIni,
            'umur'       => (!$tutup && $tgl !== null) ? max(0, self::selisih($tgl, $this->hariIni)) : null,
        ];
    }

    /**
     * Kunci satu pelapor — sama dengan AnalitikBahaya: perusahaan ikut
     * menjadi bagian kuncinya, karena nama yang sama di dua perusahaan
     * adalah dua orang yang berbeda.
     */
    public static function orang(HazardReport $r): string
    {
        return $r->company_id.'|'.Identitas::kunci($r->user_id, $r->pelapor_nrp, $r->pelapor_nama);
    }

    /** Selisih hari kalender dari $a ke $b (keduanya 'Y-m-d'). */
    public static function selisih(string $a, string $b): int
    {
        return (int) round(Carbon::parse($a, 'UTC')->diffInDays(Carbon::parse($b, 'UTC'), false));
    }

    /** Persen satu desimal; null bila penyebutnya nol — "belum dapat dinilai", bukan nol. */
    public static function pct(int|float $bagian, int|float $dari): ?float
    {
        return $dari ? round($bagian / $dari * 100, 1) : null;
    }

    /** Angka gaya Indonesia: koma desimal, ",0" dibuang. */
    public static function angka(int|float|null $v, int $desimal = 1): string
    {
        if ($v === null) return '—';

        $t = number_format((float) $v, $desimal, ',', '.');

        return $desimal > 0 ? preg_replace('/,0+$/', '', $t) : $t;
    }

    /** @param array<int,int|float> $nilai */
    public static function median(array $nilai): ?float
    {
        if (!$nilai) return null;

        sort($nilai);
        $n = count($nilai);
        $t = intdiv($n, 2);

        return round($n % 2 ? (float) $nilai[$t] : ($nilai[$t - 1] + $nilai[$t]) / 2, 1);
    }

    private function ingat(string $kunci, callable $hitung): mixed
    {
        if (!array_key_exists($kunci, $this->simpan)) $this->simpan[$kunci] = $hitung();

        return $this->simpan[$kunci];
    }

    /** @return Collection<int,array<string,mixed>> */
    private function ciriSemua(?Collection $laporan = null): Collection
    {
        return ($laporan ?? $this->hazard)->map(fn (HazardReport $r) => $this->ciri($r));
    }

    /* ═════════════════════ ringkasan ═════════════════════ */

    /**
     * Angka inti — dipakai kartu, perbandingan periode, dan kesimpulan.
     *
     * @return array<string,mixed>
     */
    public function ringkas(): array
    {
        return $this->ingat('ringkas', function () {
            $hz = $this->hazard;
            $c  = $this->ciriSemua();

            $tutup   = $c->where('tutup', true)->count();
            $dinilai = $c->where('dinilai', true)->count();

            $tinggi  = $hz->filter(fn ($r) => $r->risiko === 'Tinggi');
            $ct      = $this->ciriSemua($tinggi);

            $hari = $c->pluck('hariTutup')->filter(fn ($v) => $v !== null)->values();

            $ts     = $this->butir->where('kondisi', 'Tidak Sesuai');
            $sesuai = $this->butir->where('kondisi', 'Sesuai')->count();

            return [
                'hazard'         => $hz->count(),
                'temuanInspeksi' => $ts->count(),
                'total'          => $hz->count() + $ts->count(),
                'tinggi'         => $tinggi->count() + $ts->where('risiko', 'Tinggi')->count(),
                'hazardTinggi'   => $tinggi->count(),
                'ditutup'        => $tutup,
                'terbuka'        => $hz->count() - $tutup,
                'lewat'          => $c->where('lewat', true)->count(),
                'lewatTinggi'    => $ct->where('lewat', true)->count(),
                'penutupan'      => self::pct($tutup, $hz->count()),
                'penyelesaian'   => self::pct($tutup, $c->where('jatuhTempo', true)->count()),
                'dinilai'        => $dinilai,
                'terlambat'      => $dinilai - $c->where('tepat', true)->count(),
                'tepat'          => self::pct($c->where('tepat', true)->count(), $dinilai),
                'tepatTinggi'    => self::pct($ct->where('tepat', true)->count(), $ct->where('dinilai', true)->count()),
                'dinilaiTinggi'  => $ct->where('dinilai', true)->count(),
                'rerataHari'     => $hari->count() ? round($hari->avg(), 1) : null,
                'medianHari'     => self::median($hari->all()),
                'kepatuhan'      => self::pct($sesuai, $sesuai + $ts->count()),
                'inspeksi'       => $this->inspeksi->count(),
                'pelapor'        => $hz->map(fn ($r) => self::orang($r))->unique()->count(),
            ];
        });
    }

    /**
     * Kartu ringkas beserta perbandingannya dengan periode sebelumnya.
     *
     * Arah "baik" ditetapkan per kartu. Jumlah temuan sengaja NETRAL:
     * laporan yang bertambah bisa berarti bahaya bertambah, bisa pula
     * budaya melapor yang membaik — panah hijau atau merah di situ
     * mengklaim sesuatu yang tidak diketahui angkanya.
     *
     * @param array<string,mixed> $kini
     * @param array<string,mixed>|null $lalu
     * @return array<int,array<string,mixed>>
     */
    public static function kartu(array $kini, ?array $lalu): array
    {
        $def = [
            ['total',      'Total temuan',          '',     'netral', fn ($k) => $k['hazard'].' hazard · '.$k['temuanInspeksi'].' temuan inspeksi'],
            ['tinggi',     'Risiko tinggi',         '',     'turun',  fn ($k) => $k['hazardTinggi'].' hazard · '.($k['tinggi'] - $k['hazardTinggi']).' temuan inspeksi'],
            ['penutupan',  'Tingkat penutupan',     '%',    'naik',   fn ($k) => $k['ditutup'].' dari '.$k['hazard'].' laporan ditutup'],
            ['tepat',      'Tepat tenggat',         '%',    'naik',   fn ($k) => $k['dinilai'] ? 'dari '.$k['dinilai'].' laporan yang dapat dinilai' : 'belum ada yang dapat dinilai'],
            ['lewat',      'Lewat tenggat',         '',     'turun',  fn ($k) => $k['lewatTinggi'] ? $k['lewatTinggi'].' di antaranya risiko tinggi' : 'terbuka & melewati batas akhir'],
            ['rerataHari', 'Rerata hari penutupan', 'hari', 'turun',  fn ($k) => $k['medianHari'] !== null ? 'median '.self::angka($k['medianHari']).' hari' : 'belum ada yang ditutup'],
            ['kepatuhan',  'Kepatuhan inspeksi',    '%',    'naik',   fn ($k) => $k['inspeksi'].' inspeksi dijalankan'],
            ['pelapor',    'Pelapor aktif',         'orang','naik',   fn ($k) => $k['pelapor'] ? self::angka($k['hazard'] / $k['pelapor']).' laporan per orang' : 'belum ada pelapor'],
        ];

        return array_map(function ($d) use ($kini, $lalu) {
            [$kunci, $label, $satuan, $baik, $ket] = $d;
            $v = $kini[$kunci];
            $l = $lalu[$kunci] ?? null;

            $delta = null;
            if ($lalu !== null && $v !== null && $l !== null) {
                $selisih = round($v - $l, 1);
                $arah = $selisih > 0 ? 'naik' : ($selisih < 0 ? 'turun' : 'tetap');
                $persen = $satuan === '%';

                $delta = [
                    'teks' => $arah === 'tetap'
                        ? 'sama'
                        : ($selisih > 0 ? '+' : '−').self::angka(abs($selisih)).($persen ? ' poin' : ''),
                    'arah' => $arah,
                    'nada' => ($arah === 'tetap' || $baik === 'netral') ? 'netral' : ($arah === $baik ? 'baik' : 'bahaya'),
                    'lalu' => self::angka($l).($persen ? '%' : ''),
                ];
            }

            return [
                'kunci'  => $kunci,
                'label'  => $label,
                'nilai'  => self::angka($v),
                'satuan' => $satuan,
                'ket'    => $ket($kini),
                'delta'  => $delta,
            ];
        }, $def);
    }

    /* ═════════════════════ indeks kinerja ═════════════════════ */

    /** @return array{grade:?string,predikat:string,nada:string} */
    public static function grade(?float $skor): array
    {
        return match (true) {
            $skor === null => ['grade' => null, 'predikat' => 'Belum dapat dinilai', 'nada' => 'netral'],
            $skor >= 90    => ['grade' => 'A', 'predikat' => 'Baik',   'nada' => 'baik'],
            $skor >= 70    => ['grade' => 'B', 'predikat' => 'Cukup',  'nada' => 'perhatian'],
            $skor >= 50    => ['grade' => 'C', 'predikat' => 'Kurang', 'nada' => 'perhatian'],
            default        => ['grade' => 'D', 'predikat' => 'Kritis', 'nada' => 'bahaya'],
        };
    }

    /**
     * Indeks Kinerja Pengendalian Bahaya (0–100), rata-rata berbobot
     * enam komponen. Rinciannya ikut dikirim: angka gabungan yang tidak
     * dapat diurai kembali tidak dapat diperbaiki.
     *
     * @return array<string,mixed>
     */
    public function indeks(): array
    {
        return $this->ingat('indeks', function () {
            $k  = $this->ringkas();
            $pg = $this->pengendalian();
            $kd = $this->kualitas();

            $ditutup = $this->hazard->where('status', 'Closed');
            $bukti   = self::pct($ditutup->filter(fn ($r) => !empty($r->foto_tindaklanjut))->count(), $ditutup->count());

            $isi = [
                'penyelesaian' => [$k['penyelesaian'], 'Penyelesaian temuan jatuh tempo',
                                   'ditutup dari laporan yang tenggatnya sudah lewat atau tanpa tenggat'],
                'tepat'        => [$k['tepat'], 'Ketepatan tenggat',
                                   'ditutup paling lambat pada batas akhirnya'],
                'tinggi'       => [$k['tepatTinggi'], 'Risiko tinggi tuntas ≤ 1 × 24 jam',
                                   'temuan AAA yang ditutup tepat tenggat'],
                'hirarki'      => [$pg['kuatPct'], 'Pengendalian kuat',
                                   'eliminasi, substitusi, atau rekayasa — bukan administratif/APD'],
                'bukti'        => [$bukti, 'Penutupan berbukti foto',
                                   'laporan Closed yang melampirkan foto tindak lanjut'],
                'data'         => [$kd['skor'], 'Kelengkapan data',
                                   'rata-rata kelengkapan isian laporan'],
            ];

            $komponen = [];
            $bobot = 0;
            $jumlah = 0.0;

            foreach (self::BOBOT as $kunci => $b) {
                [$v, $label, $ket] = $isi[$kunci];
                $komponen[] = ['kunci' => $kunci, 'label' => $label, 'ket' => $ket, 'bobot' => $b, 'nilai' => $v];

                if ($v === null) continue;
                $bobot  += $b;
                $jumlah += $b * $v;
            }

            $skor = $bobot ? round($jumlah / $bobot, 1) : null;

            return ['skor' => $skor] + self::grade($skor) + [
                'komponen'      => $komponen,
                'bobotTerpakai' => $bobot,
            ];
        });
    }

    /* ═════════════════════ tindak lanjut ═════════════════════ */

    /**
     * Kinerja tindak lanjut per tingkat risiko terhadap tenggatnya.
     *
     * @return array<int,array<string,mixed>>
     */
    public function sla(): array
    {
        $baris = [];

        foreach ([...array_reverse(Hazard::RISIKO), null] as $risiko) {
            $g = $risiko ? $this->hazard->filter(fn ($r) => $r->risiko === $risiko) : $this->hazard;
            $c = $this->ciriSemua($g);

            $hari    = $c->pluck('hariTutup')->filter(fn ($v) => $v !== null)->values();
            $tutup   = $c->where('tutup', true)->count();
            $dinilai = $c->where('dinilai', true)->count();
            $tepat   = $c->where('tepat', true)->count();

            $baris[] = [
                'risiko'     => $risiko ?? 'Semua',
                'level'      => $risiko ? Hazard::LEVEL[$risiko] : null,
                'hari'       => $risiko ? Hazard::TENGGAT_HARI[$risiko] : null,
                'warna'      => $risiko ? Hazard::WARNA_RISIKO[$risiko] : null,
                'total'      => $g->count(),
                'ditutup'    => $tutup,
                'penutupan'  => self::pct($tutup, $g->count()),
                'dinilai'    => $dinilai,
                'tepat'      => $tepat,
                'terlambat'  => $dinilai - $tepat,
                'tepatPct'   => self::pct($tepat, $dinilai),
                'rerataHari' => $hari->count() ? round($hari->avg(), 1) : null,
                'medianHari' => self::median($hari->all()),
                'terbuka'    => $g->count() - $tutup,
                'lewat'      => $c->where('lewat', true)->count(),
            ];
        }

        return $baris;
    }

    /**
     * Umur temuan yang masih terbuka, bertumpuk per risiko.
     *
     * @return array<string,mixed>
     */
    public function umur(): array
    {
        $terbuka = $this->hazard->reject(fn ($r) => $this->ciri($r)['tutup']);

        $baris = [];
        foreach (self::UMUR as [$label, $min, $max]) {
            $g = $terbuka->filter(function ($r) use ($min, $max) {
                $u = $this->ciri($r)['umur'];

                return $u !== null && $u >= $min && ($max === null || $u <= $max);
            });

            $tumpuk = [];
            foreach (array_reverse(Hazard::RISIKO) as $ri) {
                $tumpuk[] = ['label' => $ri, 'nilai' => $g->where('risiko', $ri)->count(), 'warna' => Hazard::WARNA_RISIKO[$ri]];
            }
            $lain = $g->count() - array_sum(array_column($tumpuk, 'nilai'));
            if ($lain) $tumpuk[] = ['label' => 'Lainnya', 'nilai' => $lain, 'warna' => '#A8A29E'];

            $baris[] = [
                'label'  => $label,
                'total'  => $g->count(),
                'lewat'  => $g->filter(fn ($r) => $this->ciri($r)['lewat'])->count(),
                'tumpuk' => $tumpuk,
            ];
        }

        return [
            'terbuka' => $terbuka->count(),
            'maks'    => max(1, ...array_column($baris, 'total')),
            'baris'   => $baris,
        ];
    }

    /**
     * Temuan terbuka yang paling perlu dikejar: yang paling lama lewat
     * tenggat, lalu yang risikonya tertinggi, lalu yang paling tua.
     *
     * @return array<int,array<string,mixed>>
     */
    public function prioritas(int $jumlah = 8): array
    {
        return $this->hazard
            ->reject(fn ($r) => $this->ciri($r)['tutup'])
            ->sort(function ($a, $b) {
                $ca = $this->ciri($a);
                $cb = $this->ciri($b);

                return [$cb['lewatHari'], self::BOBOT_RISIKO[$b->risiko] ?? 0, $cb['umur'] ?? 0, $b->id]
                   <=> [$ca['lewatHari'], self::BOBOT_RISIKO[$a->risiko] ?? 0, $ca['umur'] ?? 0, $a->id];
            })
            ->take($jumlah)
            ->map(function (HazardReport $r) {
                $c = $this->ciri($r);

                return [
                    'kode'       => $r->kode,
                    'url'        => route('hazard.show', $r),
                    'risiko'     => $r->risiko,
                    'level'      => Hazard::LEVEL[$r->risiko] ?? null,
                    'warna'      => Hazard::WARNA_RISIKO[$r->risiko] ?? '#A8A29E',
                    'status'     => $r->status,
                    'lokasi'     => $r->lokasi ?: '—',
                    'perusahaan' => $r->company?->name ?: ($r->terlapor ?: '—'),
                    'deskripsi'  => \Illuminate\Support\Str::limit((string) $r->deskripsi, 90),
                    'umur'       => $c['umur'],
                    'lewatHari'  => $c['lewatHari'],
                    'batasAkhir' => $r->batas_akhir?->translatedFormat('j M Y'),
                ];
            })
            ->values()->all();
    }

    /* ═════════════════════ pola temuan ═════════════════════ */

    /**
     * Kategori × tingkat risiko — jenis temuan mana yang melahirkan
     * risiko tinggi, bukan sekadar yang paling banyak.
     *
     * @return array<string,mixed>
     */
    public function matriks(): array
    {
        $kolom = array_reverse(Hazard::RISIKO);

        $kategori = collect(Hazard::KATEGORI)
            ->concat($this->hazard->pluck('kategori')->filter()->unique()->sort()->values())
            ->unique()->values();

        $baris = $kategori->map(function ($k) use ($kolom) {
            $g = $this->hazard->where('kategori', $k);

            return [
                'kategori' => $k,
                'sel'      => array_map(fn ($ri) => $g->where('risiko', $ri)->count(), $kolom),
                'total'    => $g->count(),
            ];
        })->filter(fn ($b) => $b['total'] > 0)->values()->all();

        return [
            'kolom' => array_map(fn ($ri) => ['label' => $ri, 'level' => Hazard::LEVEL[$ri], 'warna' => Hazard::WARNA_RISIKO[$ri]], $kolom),
            'baris' => $baris,
            'maks'  => max(1, ...array_merge([0], ...array_column($baris, 'sel'))),
        ];
    }

    /**
     * Pareto penyebab — tindakan (TA) dan kondisi (KTA) tidak aman
     * digabung, karena pertanyaannya satu: penyebab mana yang harus
     * dikerjakan lebih dulu. "Penentu" adalah penyebab sampai kumulatif
     * 80% terlampaui.
     *
     * @return array<string,mixed>
     */
    public function pareto(int $jumlah = 10): array
    {
        $sebab = [];
        foreach ($this->hazard as $r) {
            foreach ($r->unsafe_action_list as $x)    $sebab[] = 'TA|'.$x;
            foreach ($r->unsafe_condition_list as $x) $sebab[] = 'KTA|'.$x;
        }

        $total  = count($sebab);
        $hitung = collect($sebab)->countBy()->sortDesc();

        $kum = 0;
        $selesai = false;
        $baris = [];

        foreach ($hitung->take($jumlah) as $kunci => $n) {
            [$jenis, $label] = explode('|', (string) $kunci, 2);
            $kum += $n;
            $kumPct = self::pct($kum, $total);

            $baris[] = [
                'label'     => $label,
                'jenis'     => $jenis,
                'nilai'     => $n,
                'pct'       => self::pct($n, $total),
                'kumulatif' => $kumPct,
                'penentu'   => !$selesai,
            ];

            if ($kumPct >= 80) $selesai = true;
        }

        return [
            'total'   => $total,
            'ta'      => count(array_filter($sebab, fn ($s) => str_starts_with($s, 'TA|'))),
            'kta'     => count(array_filter($sebab, fn ($s) => str_starts_with($s, 'KTA|'))),
            'ragam'   => $hitung->count(),
            'penentu' => count(array_filter($baris, fn ($b) => $b['penentu'])),
            'maks'    => max(1, ...array_column($baris, 'nilai') ?: [1]),
            'baris'   => $baris,
        ];
    }

    /**
     * Lokasi paling berbobot risiko — hazard dan temuan inspeksi digabung.
     *
     * @return array<string,mixed>
     */
    public function lokasi(int $jumlah = 8): array
    {
        $data = [];
        $awal = ['hazard' => 0, 'inspeksi' => 0, 'tinggi' => 0, 'terbuka' => 0, 'lewat' => 0, 'ditutup' => 0, 'bobot' => 0];

        foreach ($this->hazard as $r) {
            $l = trim((string) $r->lokasi) ?: '—';
            $c = $this->ciri($r);
            $data[$l] ??= ['lokasi' => $l] + $awal;

            $data[$l]['hazard']++;
            $data[$l]['bobot'] += self::BOBOT_RISIKO[$r->risiko] ?? 1;
            if ($r->risiko === 'Tinggi') $data[$l]['tinggi']++;
            if ($c['tutup']) $data[$l]['ditutup']++; else $data[$l]['terbuka']++;
            if ($c['lewat']) $data[$l]['lewat']++;
        }

        foreach ($this->butir->where('kondisi', 'Tidak Sesuai') as $b) {
            $l = trim((string) $b->inspection?->lokasi) ?: '—';
            $data[$l] ??= ['lokasi' => $l] + $awal;

            $data[$l]['inspeksi']++;
            $data[$l]['bobot'] += self::BOBOT_RISIKO[$b->risiko] ?? 1;
            if ($b->risiko === 'Tinggi') $data[$l]['tinggi']++;
        }

        $baris = collect($data)
            ->sort(fn ($a, $b) => [$b['bobot'], $b['hazard'] + $b['inspeksi']] <=> [$a['bobot'], $a['hazard'] + $a['inspeksi']])
            ->values();

        return [
            'jumlahLokasi' => $baris->count(),
            'maks'         => max(1, (int) $baris->max('bobot')),
            'baris'        => $baris->take($jumlah)->map(fn ($d) => $d + [
                'penutupan' => self::pct($d['ditutup'], $d['hazard']),
            ])->all(),
        ];
    }

    /**
     * Rapor perusahaan terlapor — indeks yang sama dihitung per
     * perusahaan, diurut dari yang terbaik. Kepatuhan inspeksinya ikut
     * bila perusahaan itu diinspeksi pada periode yang sama.
     *
     * @return array<int,array<string,mixed>>
     */
    public function rapor(): array
    {
        $kunci = fn ($id, $teks) => $id ? 'c'.$id : 't'.mb_strtolower(trim((string) $teks));

        $grup  = $this->hazard->groupBy(fn ($r) => $kunci($r->company_id, $r->terlapor));
        $butir = $this->butir->groupBy(fn ($b) => $kunci($b->inspection?->company_id, null));

        $out = [];
        foreach ($grup as $k => $g) {
            $sub = new self($g, new Collection(), $butir[$k] ?? new Collection(), $this->hariIni);
            $rk  = $sub->ringkas();
            $ix  = $sub->indeks();
            $r0  = $g->first();

            $out[] = [
                'nama'       => $r0->company?->name ?: ($r0->terlapor ?: 'Tanpa perusahaan'),
                'total'      => $rk['hazard'],
                'tinggi'     => $rk['hazardTinggi'],
                'terbuka'    => $rk['terbuka'],
                'lewat'      => $rk['lewat'],
                'penutupan'  => $rk['penutupan'],
                'tepat'      => $rk['tepat'],
                'rerataHari' => $rk['rerataHari'],
                'kepatuhan'  => $rk['kepatuhan'],
                'skor'       => $ix['skor'],
                'grade'      => $ix['grade'],
                'nada'       => $ix['nada'],
            ];
        }

        usort($out, fn ($a, $b) => [$b['skor'] !== null, $b['skor'] ?? 0, $b['total']] <=> [$a['skor'] !== null, $a['skor'] ?? 0, $a['total']]);

        foreach ($out as $i => &$o) $o['peringkat'] = $i + 1;
        unset($o);

        return $out;
    }

    /* ═════════════════════ partisipasi & waktu ═════════════════════ */

    /** Saluran masuknya laporan. */
    public static function saluran(HazardReport $r): string
    {
        return match (true) {
            $r->kategori === 'Hasil Inspeksi' => 'Temuan inspeksi',
            $r->kemungkinan !== null          => 'Mode Lapangan',
            default                           => 'Formulir web',
        };
    }

    /** @return array<string,mixed> */
    public function partisipasi(): array
    {
        $hz    = $this->hazard;
        $orang = fn ($r) => self::orang($r);
        $n     = $hz->count();

        $saluran = array_fill_keys(array_keys(self::WARNA_SALURAN), 0);
        foreach ($hz as $r) $saluran[self::saluran($r)]++;

        $kelompok = fn (callable $kunci, int $batas) => $hz->groupBy($kunci)
            ->map(fn ($g, $k) => [
                'label'   => (string) $k,
                'laporan' => $g->count(),
                'pelapor' => $g->map($orang)->unique()->count(),
                'tinggi'  => $g->where('risiko', 'Tinggi')->count(),
            ])
            ->sortByDesc('laporan')->take($batas)->values()->all();

        $departemen = $kelompok(fn ($r) => trim((string) $r->pelapor_departemen) ?: '—', 8);
        $golongan   = $kelompok(fn ($r) => Hazard::golongan($r->user?->position ?: $r->pelapor_jabatan), 8);
        $pelapor    = $hz->map($orang)->unique()->count();

        return [
            'pelapor'    => $pelapor,
            'rerata'     => $pelapor ? round($n / $pelapor, 1) : null,
            'departemen' => $departemen,
            'golongan'   => $golongan,
            'maksDept'   => max(1, ...array_column($departemen, 'laporan') ?: [1]),
            'saluran'    => array_map(fn ($label, $nilai) => [
                'label' => $label,
                'nilai' => $nilai,
                'pct'   => AnalitikBahaya::persen($nilai, $n),
                'warna' => self::WARNA_SALURAN[$label],
            ], array_keys($saluran), array_values($saluran)),
        ];
    }

    /** Jam dari kolom waktu ("07:45" / "07:45:00"); null bila kosong atau rusak. */
    private static function jam(?string $waktu): ?int
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d/', (string) $waktu, $m) ? (int) $m[1] : null;
    }

    /** @return array<string,mixed> */
    public function waktu(): array
    {
        $blokKosong = array_fill_keys(array_keys(self::BLOK), 0);
        $sel  = array_fill_keys(array_keys(self::HARI), $blokKosong);
        $hari = array_fill_keys(array_keys(self::HARI), 0);
        $blok = $blokKosong;
        $tanpaJam = 0;

        foreach ($this->hazard as $r) {
            if (!$r->tanggal) continue;

            $h = (int) Carbon::parse($r->tanggal->format('Y-m-d'))->dayOfWeekIso;
            $hari[$h]++;

            $j = self::jam($r->waktu);
            if ($j === null) { $tanpaJam++; continue; }

            foreach (self::BLOK as $nama => [$dari, $sampai]) {
                if ($j >= $dari && $j <= $sampai) { $blok[$nama]++; $sel[$h][$nama]++; break; }
            }
        }

        $puncakHari = $hari ? array_search(max($hari), $hari, true) : null;
        $puncakBlok = $blok ? array_search(max($blok), $blok, true) : null;

        return [
            'blok'     => array_map(fn ($nama, $n) => [
                'label'   => $nama,
                'rentang' => sprintf('%02d.00–%02d.59', self::BLOK[$nama][0], self::BLOK[$nama][1]),
                'nilai'   => $n,
            ], array_keys($blok), array_values($blok)),
            'hari'     => array_map(fn ($i, $n) => ['label' => self::HARI[$i], 'nilai' => $n], array_keys($hari), array_values($hari)),
            'matriks'  => array_map(fn ($i) => ['hari' => self::HARI[$i], 'sel' => array_values($sel[$i])], array_keys(self::HARI)),
            'maksHari' => max(1, ...array_values($hari)),
            'maksBlok' => max(1, ...array_values($blok)),
            'maksSel'  => max(1, ...array_merge(...array_map('array_values', array_values($sel)))),
            'tanpaJam' => $tanpaJam,
            'puncak'   => max($hari) > 0 ? [
                'hari' => self::HARI[$puncakHari],
                'blok' => max($blok) > 0 ? $puncakBlok : null,
            ] : null,
        ];
    }

    /* ═════════════════════ mutu pengendalian & data ═════════════════════ */

    /** @return array<string,mixed> */
    public function pengendalian(): array
    {
        return $this->ingat('pengendalian', function () {
            $isi = $this->hazard->filter(fn ($r) => in_array($r->hirarki, Hazard::HIRARKI, true));
            $n   = $isi->count();
            $kuat = fn ($r) => in_array($r->hirarki, self::KUAT, true);

            $tinggi     = $isi->filter(fn ($r) => $r->risiko === 'Tinggi');
            $kuatTinggi = $tinggi->filter($kuat)->count();

            return [
                'total'         => $n,
                'kosong'        => $this->hazard->count() - $n,
                'potong'        => array_map(fn ($h) => [
                    'label' => $h,
                    'nilai' => $c = $isi->where('hirarki', $h)->count(),
                    'pct'   => AnalitikBahaya::persen($c, $n),
                    'warna' => self::WARNA_HIRARKI[$h],
                ], Hazard::HIRARKI),
                'kuatPct'       => self::pct($isi->filter($kuat)->count(), $n),
                'kuatTinggiPct' => self::pct($kuatTinggi, $tinggi->count()),
                'tinggi'        => $tinggi->count(),
                'lemahTinggi'   => $tinggi->count() - $kuatTinggi,
            ];
        });
    }

    /**
     * Kelengkapan data — bisa tidaknya angka di halaman ini dipercaya.
     *
     * Isian yang hanya berlaku untuk sebagian laporan dinilai terhadap
     * sebagian itu saja: foto tindak lanjut terhadap yang sudah ditutup,
     * uraian penyebab terhadap kategori tindakan/kondisi tidak aman.
     *
     * @return array<string,mixed>
     */
    public function kualitas(): array
    {
        return $this->ingat('kualitas', function () {
            $hz = $this->hazard;
            $n  = $hz->count();
            $tutup = $hz->where('status', 'Closed');

            $perluSebab = $hz->filter(fn ($r) => in_array($r->kategori,
                ['Unsafe Action', 'Unsafe Condition', 'Unsafe Action & Unsafe Condition'], true));

            $sebabLengkap = $perluSebab->filter(function ($r) {
                $b = Hazard::bagianUnsafe($r->kategori);

                return (!$b['action'] || $r->unsafe_action_list)
                    && (!$b['condition'] || $r->unsafe_condition_list);
            })->count();

            $isi = fn (string $kolom) => $hz->filter(fn ($r) => trim((string) $r->{$kolom}) !== '')->count();

            $daftar = [
                ['foto',       'Foto temuan',                     $hz->filter(fn ($r) => !empty($r->foto))->count(), $n],
                ['nrp',        'Employee ID / NRP pelapor',       $isi('pelapor_nrp'), $n],
                ['departemen', 'Departemen pelapor',              $isi('pelapor_departemen'), $n],
                ['waktu',      'Jam temuan',                      $isi('waktu'), $n],
                ['lokasi',     'Lokasi',                          $isi('lokasi'), $n],
                ['sebab',      'Penyebab (TA/KTA) diuraikan',     $sebabLengkap, $perluSebab->count()],
                ['hirarki',    'Hirarki pengendalian',            $hz->filter(fn ($r) => in_array($r->hirarki, Hazard::HIRARKI, true))->count(), $n],
                ['rekomendasi','Rekomendasi perbaikan',           $isi('rekomendasi'), $n],
                ['batas',      'Batas akhir perbaikan',           $hz->whereNotNull('batas_akhir')->count(), $n],
                ['fotoTutup',  'Foto tindak lanjut (yang Closed)', $tutup->filter(fn ($r) => !empty($r->foto_tindaklanjut))->count(), $tutup->count()],
                ['catatan',    'Catatan penutupan (yang Closed)', $tutup->filter(fn ($r) => trim((string) $r->catatan_penutupan) !== '')->count(), $tutup->count()],
            ];

            $baris = array_map(fn ($d) => [
                'kunci'  => $d[0],
                'label'  => $d[1],
                'terisi' => $d[2],
                'dasar'  => $d[3],
                'kurang' => $d[3] - $d[2],
                'pct'    => self::pct($d[2], $d[3]),
            ], $daftar);

            $dinilai = array_values(array_filter($baris, fn ($b) => $b['pct'] !== null));
            usort($dinilai, fn ($a, $b) => $a['pct'] <=> $b['pct']);

            return [
                'skor'     => $dinilai ? round(array_sum(array_column($dinilai, 'pct')) / count($dinilai), 1) : null,
                'lengkap'  => $n ? $hz->filter(fn ($r) => !empty($r->foto) && trim((string) $r->pelapor_nrp) !== ''
                                   && trim((string) $r->waktu) !== '' && in_array($r->hirarki, Hazard::HIRARKI, true)
                                   && trim((string) $r->rekomendasi) !== '' && $r->batas_akhir !== null)->count() : 0,
                'laporan'  => $n,
                'terlemah' => $dinilai[0] ?? null,
                'baris'    => $baris,
            ];
        });
    }

    /* ═════════════════════ inspeksi ═════════════════════ */

    /** @return array<string,mixed> */
    public function inspeksiRingkas(): array
    {
        $b  = $this->butir;
        $ts = $b->where('kondisi', 'Tidak Sesuai');
        $sesuai = $b->where('kondisi', 'Sesuai')->count();
        $na = $b->where('kondisi', 'N/A')->count();
        $naik = $ts->whereNotNull('hazard_report_id')->count();

        $perJenis = $this->inspeksi->groupBy(fn ($i) => $i->jenis ?: 'Lainnya')
            ->map(function ($g, $jenis) use ($b) {
                $id = $g->pluck('id')->all();
                $bb = $b->whereIn('inspection_id', $id);
                $s  = $bb->where('kondisi', 'Sesuai')->count();
                $t  = $bb->where('kondisi', 'Tidak Sesuai')->count();

                return ['jenis' => (string) $jenis, 'inspeksi' => $g->count(), 'butir' => $s + $t, 'tidakSesuai' => $t, 'kepatuhan' => self::pct($s, $s + $t)];
            })
            ->sortByDesc('inspeksi')->values()->all();

        $parameter = $ts->groupBy(fn ($x) => trim((string) $x->uraian) ?: '—')->map->count()->sortDesc()->take(8);

        return [
            'dijalankan'      => $this->inspeksi->count(),
            'diperiksa'       => $sesuai + $ts->count() + $na,
            'sesuai'          => $sesuai,
            'tidakSesuai'     => $ts->count(),
            'na'              => $na,
            'kepatuhan'       => self::pct($sesuai, $sesuai + $ts->count()),
            'dinaikkan'       => $naik,
            'dinaikkanPct'    => self::pct($naik, $ts->count()),
            'tinggiBelumNaik' => $ts->where('risiko', 'Tinggi')->whereNull('hazard_report_id')->count(),
            'perJenis'        => $perJenis,
            'maksParameter'   => max(1, (int) $parameter->max()),
            'parameter'       => $parameter->map(fn ($n, $k) => ['label' => (string) $k, 'nilai' => $n])->values()->all(),
        ];
    }

    /* ═════════════════════ arus 12 bulan ═════════════════════ */

    /**
     * Arus temuan per bulan: masuk, ditutup, dan sisa terbuka di akhir
     * bulan (backlog). Backlog yang terus naik berarti penanganan kalah
     * cepat dari penemuan — hal yang tidak terlihat dari jumlah per bulan.
     *
     * Laporan Closed lama yang tidak mencatat waktu tutup dianggap
     * selesai pada tanggal temuannya: tanpa itu ia tercatat terbuka
     * selamanya dan backlog-nya tidak pernah turun.
     *
     * @param Collection<int,HazardReport> $hazard laporan jendela + yang masih terbuka dari sebelumnya
     * @param array<string,int> $inspeksi temuan inspeksi per 'Y-m'
     * @param list<string> $kunci deret 'Y-m'
     * @return array<int,array<string,mixed>>
     */
    public static function arus(Collection $hazard, array $inspeksi, array $kunci): array
    {
        $isi = [];
        $akhirBulan = [];
        foreach ($kunci as $k) {
            $isi[$k] = ['hazard' => 0, 'ditutup' => 0, 'sisa' => 0, 'inspeksi' => (int) ($inspeksi[$k] ?? 0)];
            $akhirBulan[$k] = Carbon::parse($k.'-01')->endOfMonth()->toDateString();
        }

        foreach ($hazard as $r) {
            $tgl = $r->tanggal?->format('Y-m-d');
            if ($tgl === null) continue;

            $tutup    = $r->status === 'Closed';
            $waktuTutup = $tutup ? Waktu::lokal($r->closed_at)?->toDateString() : null;
            $tglTutup = $tutup ? ($waktuTutup ?? $tgl) : null;

            if (isset($isi[substr($tgl, 0, 7)])) $isi[substr($tgl, 0, 7)]['hazard']++;
            if ($waktuTutup !== null && isset($isi[substr($waktuTutup, 0, 7)])) $isi[substr($waktuTutup, 0, 7)]['ditutup']++;

            foreach ($akhirBulan as $k => $akhir) {
                if ($tgl <= $akhir && ($tglTutup === null || $tglTutup > $akhir)) $isi[$k]['sisa']++;
            }
        }

        $maks = max(1, ...array_map(fn ($v) => max($v['hazard'], $v['ditutup'], $v['inspeksi']), array_values($isi)));
        $maksSisa = max(1, ...array_column($isi, 'sisa'));

        /* Bulan yang belum selesai diarsir di grafiknya: kolomnya selalu
           tampak turun karena bulannya baru berjalan sebagian. */
        $bulanIni = Waktu::kini()->format('Y-m');

        return array_map(fn ($k) => [
            'kunci'    => $k,
            'label'    => Carbon::parse($k.'-01')->translatedFormat('M'),
            'bulan'    => Carbon::parse($k.'-01')->translatedFormat('F Y'),
            'berjalan' => $k === $bulanIni,
            'hazard'   => $isi[$k]['hazard'],
            'inspeksi' => $isi[$k]['inspeksi'],
            'ditutup'  => $isi[$k]['ditutup'],
            'sisa'     => $isi[$k]['sisa'],
            'maks'     => $maks,
            'maksSisa' => $maksSisa,
        ], $kunci);
    }

    /* ═════════════════════ kesimpulan ═════════════════════ */

    /**
     * Kesimpulan dan rekomendasi otomatis, dari yang paling mendesak.
     *
     * @param array<string,mixed>|null $lalu ringkas() periode sebelumnya
     * @param array<string,mixed>|null $berulang ringkasan temuan berulang 12 bulan
     * @return array<int,array{nada:string,judul:string,teks:string,aksi:?string}>
     */
    public function kesimpulan(?array $lalu = null, ?array $berulang = null): array
    {
        $k = $this->ringkas();

        if ($k['total'] === 0) {
            return [[
                'nada' => 'netral', 'judul' => 'Belum ada temuan pada periode ini',
                'teks' => 'Tidak ada hazard report maupun temuan inspeksi pada periode dan saringan yang dipilih.',
                'aksi' => 'Periksa apakah inspeksi terencana dan pelaporan bahaya berjalan — periode tanpa temuan sama sekali jarang berarti tanpa bahaya.',
            ]];
        }

        $f = fn ($v) => self::angka($v);
        $out = [];

        if ($k['lewat'] > 0) {
            $p = $this->prioritas(1)[0] ?? null;
            $out[] = [
                'nada'  => 'bahaya',
                'judul' => $k['lewat'].' temuan terbuka melewati tenggat',
                'teks'  => ($k['lewatTinggi'] ? $k['lewatTinggi'].' di antaranya berisiko tinggi. ' : '')
                    .($p ? 'Terlama: '.$p['kode'].' di '.$p['lokasi'].' ('.$p['perusahaan'].'), lewat '.$p['lewatHari'].' hari.' : ''),
                'aksi'  => 'Tagih penanggung jawab perbaikan hari ini; catat kendalanya pada tindak lanjut dan tetapkan batas akhir baru bila memang disepakati.',
            ];
        }

        if ($k['tepatTinggi'] !== null && $k['tepatTinggi'] < 90) {
            $out[] = [
                'nada'  => $k['tepatTinggi'] < 70 ? 'bahaya' : 'perhatian',
                'judul' => 'Risiko tinggi tuntas tepat 1 × 24 jam baru '.$f($k['tepatTinggi']).'%',
                'teks'  => 'Dari '.$k['dinilaiTinggi'].' temuan AAA yang dapat dinilai. Temuan berisiko tinggi yang melewati sehari adalah paparan yang dibiarkan.',
                'aksi'  => 'Tetapkan PIC per perusahaan untuk temuan AAA, bahas setiap pagi di rapat P5M/briefing, dan hentikan pekerjaan bila pengendalian sementara belum ada.',
            ];
        }

        if ($k['tepat'] !== null && $k['tepat'] < 80) {
            $out[] = [
                'nada'  => 'perhatian',
                'judul' => 'Ketepatan tenggat '.$f($k['tepat']).'%',
                'teks'  => 'Dari '.$k['dinilai'].' laporan yang dapat dinilai, '.$k['terlambat'].' ditutup terlambat atau masih lewat tenggat.',
                'aksi'  => 'Pantau kolom tenggat di Monitor setiap hari dan gunakan aksi cepat ▶ Proses agar yang sedang dikerjakan terlihat.',
            ];
        }

        if ($k['penyelesaian'] !== null && $k['penyelesaian'] < 80) {
            $out[] = [
                'nada'  => 'perhatian',
                'judul' => 'Penyelesaian temuan jatuh tempo '.$f($k['penyelesaian']).'%',
                'teks'  => $k['terbuka'].' laporan masih terbuka pada periode ini.',
                'aksi'  => 'Tutup temuan yang sudah diperbaiki beserta foto buktinya; yang belum, tetapkan langkah dan tanggalnya.',
            ];
        }

        $pg = $this->pengendalian();
        if ($pg['lemahTinggi'] > 0) {
            $out[] = [
                'nada'  => 'perhatian',
                'judul' => $pg['lemahTinggi'].' temuan risiko tinggi hanya dikendalikan administratif/APD',
                'teks'  => 'Pengendalian kuat pada temuan risiko tinggi: '.$f($pg['kuatTinggiPct']).'%. Administratif dan APD bergantung pada kepatuhan orang, bukan menghilangkan bahayanya.',
                'aksi'  => 'Tinjau ulang rekomendasinya: cari eliminasi, substitusi, atau rekayasa (pagar, tanggul, interlock) sebelum menutupnya.',
            ];
        }

        if ($berulang && ($berulang['kambuh'] ?? 0) > 0) {
            $out[] = [
                'nada'  => 'bahaya',
                'judul' => $berulang['kambuh'].' temuan kambuh sesudah ditutup',
                'teks'  => 'Dalam '.$berulang['kelompok'].' kelompok temuan berulang (12 bulan). Perbaikannya tidak bertahan.',
                'aksi'  => 'Buka analisa Temuan Berulang dan naikkan hirarki pengendalian pada kelompok yang kambuh.',
            ];
        } elseif ($berulang && ($berulang['kelompok'] ?? 0) > 0) {
            $out[] = [
                'nada'  => 'perhatian',
                'judul' => $berulang['kelompok'].' kelompok temuan berulang',
                'teks'  => $berulang['terlibat'].' temuan muncul lagi di lokasi dan perihal yang sama dalam 12 bulan.',
                'aksi'  => 'Jadikan kelompok teratas sasaran perbaikan permanen bulan ini.',
            ];
        }

        $ins = $this->inspeksiRingkas();
        if ($ins['tinggiBelumNaik'] > 0) {
            $out[] = [
                'nada'  => 'perhatian',
                'judul' => $ins['tinggiBelumNaik'].' temuan inspeksi risiko tinggi belum dinaikkan',
                'teks'  => 'Temuan inspeksi yang belum dinaikkan menjadi hazard report tidak bertenggat dan tidak dikejar di Monitor.',
                'aksi'  => 'Buka inspeksinya dan gunakan "Naikkan jadi hazard" pada butir berisiko tinggi.',
            ];
        }
        if ($ins['kepatuhan'] !== null && $ins['kepatuhan'] < 90) {
            $out[] = [
                'nada'  => 'perhatian',
                'judul' => 'Kepatuhan inspeksi '.$f($ins['kepatuhan']).'%',
                'teks'  => $ins['tidakSesuai'].' butir tidak sesuai dari '.($ins['sesuai'] + $ins['tidakSesuai']).' butir yang dinilai.',
                'aksi'  => 'Fokuskan pembinaan pada parameter yang paling sering tidak sesuai.',
            ];
        }

        $kd = $this->kualitas();
        if ($kd['skor'] !== null && $kd['skor'] < 85 && $kd['terlemah']) {
            $out[] = [
                'nada'  => 'perhatian',
                'judul' => 'Kelengkapan data '.$f($kd['skor']).'%',
                'teks'  => 'Terendah: '.mb_strtolower($kd['terlemah']['label']).' ('.$f($kd['terlemah']['pct']).'%, '
                    .$kd['terlemah']['kurang'].' laporan kosong). Angka evaluasi hanya sebaik datanya.',
                'aksi'  => 'Formulir v3.0 kini mewajibkan isian ini untuk laporan baru; lengkapi laporan lama lewat tindak lanjut.',
            ];
        }

        $tanpaBukti = $this->hazard->where('status', 'Closed')->filter(fn ($r) => empty($r->foto_tindaklanjut))->count();
        if ($tanpaBukti > 0) {
            $out[] = [
                'nada'  => 'perhatian',
                'judul' => $tanpaBukti.' laporan ditutup tanpa foto bukti',
                'teks'  => 'Penutupan tanpa bukti tidak dapat diverifikasi saat audit.',
                'aksi'  => 'Lampirkan foto tindak lanjutnya; penutupan baru sudah diwajibkan berbukti.',
            ];
        }

        if ($lalu) {
            if ($lalu['hazard'] > 0 && $k['hazard'] < $lalu['hazard'] * 0.8) {
                $out[] = [
                    'nada'  => 'perhatian',
                    'judul' => 'Pelaporan turun '.$f(100 - $k['hazard'] / $lalu['hazard'] * 100).'%',
                    'teks'  => $k['hazard'].' laporan, dibanding '.$lalu['hazard'].' pada periode sebelumnya — partisipasi melemah, atau bahayanya memang berkurang?',
                    'aksi'  => 'Cocokkan dengan capaian KPI pelaporan di halaman Analitik dan kirim reminder ke grup.',
                ];
            }
            if ($lalu['tinggi'] > 0 && $k['tinggi'] > $lalu['tinggi'] * 1.2) {
                $out[] = [
                    'nada'  => 'perhatian',
                    'judul' => 'Temuan risiko tinggi naik dari '.$lalu['tinggi'].' menjadi '.$k['tinggi'],
                    'teks'  => 'Dibanding periode sebelumnya.',
                    'aksi'  => 'Periksa lokasi dan kategori yang menyumbang kenaikan pada matriks dan hotspot di bawah.',
                ];
            }
            if ($k['tepat'] !== null && $lalu['tepat'] !== null && $k['tepat'] >= $lalu['tepat'] + 5) {
                $out[] = [
                    'nada'  => 'baik',
                    'judul' => 'Ketepatan tenggat membaik '.$f($k['tepat'] - $lalu['tepat']).' poin',
                    'teks'  => 'Dari '.$f($lalu['tepat']).'% menjadi '.$f($k['tepat']).'%.',
                    'aksi'  => null,
                ];
            }
        }

        $lok = $this->lokasi(1)['baris'][0] ?? null;
        if ($lok && $lok['lokasi'] !== '—') {
            $out[] = [
                'nada'  => 'netral',
                'judul' => 'Lokasi paling berbobot risiko: '.$lok['lokasi'],
                'teks'  => $lok['hazard'].' hazard report, '.$lok['inspeksi'].' temuan inspeksi, '.$lok['tinggi'].' berisiko tinggi.',
                'aksi'  => 'Jadwalkan inspeksi terencana dan observasi tugas (PTO) di lokasi ini.',
            ];
        }

        $pr = $this->pareto();
        if ($pr['total'] >= 5 && $pr['baris']) {
            $top = $pr['baris'][0];
            $out[] = [
                'nada'  => 'netral',
                'judul' => $pr['penentu'].' penyebab menyumbang ±80% temuan',
                'teks'  => 'Teratas: '.$top['label'].' ('.($top['jenis'] === 'TA' ? 'tindakan' : 'kondisi').' tidak aman, '.$top['nilai'].' kali).',
                'aksi'  => $top['jenis'] === 'TA'
                    ? 'Arahkan pembinaan perilaku, safety talk, dan pengawasan langsung ke penyebab ini.'
                    : 'Arahkan perbaikan fisik dan inspeksi terencana ke penyebab ini.',
            ];
        }

        if ($k['lewat'] === 0 && $k['tepat'] !== null && $k['tepat'] >= 90) {
            $out[] = [
                'nada'  => 'baik',
                'judul' => 'Tidak ada temuan yang lewat tenggat',
                'teks'  => 'Ketepatan tenggat '.$f($k['tepat']).'% — pertahankan ritme tindak lanjutnya.',
                'aksi'  => null,
            ];
        }

        $urut = ['bahaya' => 0, 'perhatian' => 1, 'netral' => 2, 'baik' => 3];
        usort($out, fn ($a, $b) => $urut[$a['nada']] <=> $urut[$b['nada']]);

        return $out;
    }
}
