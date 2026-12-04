<?php

namespace App\Support;

use App\Models\HazardReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bagian analitik Hazard Report v3.0 yang belum dimiliki halaman
 * Analitik & KPI: tren JENIS temuan, ringkasan temuan berulang,
 * teks pengingat KPI untuk grup WhatsApp, dan unduhan statistik .xlsx.
 *
 * Seluruhnya dihitung dari kumpulan laporan yang SAMA dengan yang
 * tampil di layar (sudah tersaring bulan dan perusahaannya), supaya
 * angka di berkas yang dibawa ke rapat tidak pernah berbeda dari angka
 * yang dilihat saat mengunduhnya.
 */
final class StatistikBahaya
{
    /** Warna tiap jenis temuan — sama dengan grafik tren jenis v3.0. */
    public const WARNA_JENIS = [
        'Unsafe Action'                    => '#2563EB',
        'Unsafe Condition'                 => '#D97706',
        'Unsafe Action & Unsafe Condition' => '#7C3AED',
        'Near Miss'                        => '#0891B2',
        'Bahaya Lingkungan'                => '#15803D',
        'Lainnya'                          => '#64748B',
    ];

    /** Urutan golongan pada ringkasan KPI — dari yang targetnya paling kecil. */
    private const URUT_GOLONGAN = ['General Manager', 'Manager', 'Superintendent', 'Supervisor', 'Officer', 'Non Staff'];

    /* ═════════════ tren jenis temuan ═════════════ */

    /**
     * Tren jenis temuan beberapa bulan terakhir, bertumpuk per kategori.
     *
     * Grafik tren yang sudah ada menumpuk menurut RISIKO; yang ini
     * menurut JENIS — pertanyaan yang berbeda: apakah yang bertambah
     * itu tindakan tidak aman (pembinaan) atau kondisi tidak aman
     * (perbaikan fisik).
     *
     * Kategori di luar daftar baku (mis. "Hasil Inspeksi") masuk
     * "Lainnya", bukan dibuang — jumlah per bulannya harus tetap sama
     * dengan jumlah laporannya.
     *
     * @param Builder<HazardReport> $kueri laporan TANPA saringan bulan
     * @return array<int,array<string,mixed>>
     */
    public static function trenJenis(Builder $kueri, int $bulan = 6): array
    {
        $kunci = DeretBulan::kunciMundur(Waktu::kini(), $bulan);

        $baris = (clone $kueri)->toBase()
            ->selectRaw(Db::ym('tanggal').' as b, kategori, count(*) as n')
            ->whereNotNull('tanggal')
            ->whereRaw(Db::ym('tanggal').' >= ?', [$kunci[0]])
            ->whereRaw(Db::ym('tanggal').' <= ?', [$kunci[count($kunci) - 1]])
            ->groupByRaw(Db::ym('tanggal').', kategori')
            ->get();

        $isi = array_fill_keys($kunci, array_fill_keys(array_keys(self::WARNA_JENIS), 0));

        foreach ($baris as $r) {
            if (!isset($isi[$r->b])) continue;

            $jenis = isset(self::WARNA_JENIS[$r->kategori ?? '']) ? $r->kategori : 'Lainnya';
            $isi[$r->b][$jenis] += (int) $r->n;
        }

        $maks = max(1, ...array_map('array_sum', array_values($isi)));

        return array_map(fn (string $k) => [
            'kunci'  => $k,
            'label'  => Carbon::parse($k.'-01')->translatedFormat('M y'),
            'total'  => array_sum($isi[$k]),
            'maks'   => $maks,

            /* Keenam pita SELALU ada meski nol — urutan warna yang
               berpindah antar bulan membuat tumpukan tidak dapat
               dibandingkan. Sama dengan alasan pada trenBahaya. */
            'tumpuk' => array_map(fn (string $j) => [
                'label' => $j,
                'nilai' => $isi[$k][$j],
                'warna' => self::WARNA_JENIS[$j],
            ], array_keys(self::WARNA_JENIS)),
        ], $kunci);
    }

    /* ═════════════ temuan berulang ═════════════ */

    /**
     * Ringkasan temuan berulang untuk panel analitik — rate, jumlah
     * pola, enam teratas, arah dua bulan terakhir, kategori dominan,
     * dan satu rekomendasi.
     *
     * Pengelompokannya memakai App\Support\TemuanBerulang (lokasi +
     * kategori per perusahaan), mesin yang sama dengan halaman Temuan
     * Berulang, supaya angka di panel ini dan di halaman lengkapnya
     * tidak pernah berbeda.
     *
     * @param Collection<int,HazardReport> $hazard laporan jendela 12 bulan
     * @return array<string,mixed>
     */
    public static function berulang(Collection $hazard): array
    {
        $kelompok = (new TemuanBerulang($hazard, collect()))->kelompok();

        $total    = $hazard->filter(fn ($h) => $h->tanggal)->count();
        $terlibat = array_sum(array_column($kelompok, 'jumlah'));

        /* Arah dua bulan terakhir dari garis bulanan tiap kelompok —
           kemunculan pola berulang bulan ini dibanding bulan lalu. */
        $kini = $lalu = 0;
        foreach ($kelompok as $g) {
            $garis = $g['bulanan'];
            $kini += (int) ($garis[count($garis) - 1]['nilai'] ?? 0);
            $lalu += (int) ($garis[count($garis) - 2]['nilai'] ?? 0);
        }

        $perJenis = collect($kelompok)->groupBy('perihal')->map(fn ($g) => $g->sum('jumlah'))->sortDesc();
        $dominan  = $perJenis->keys()->first();

        return [
            'total'    => $total,
            'terlibat' => $terlibat,
            'rate'     => $total ? round($terlibat / $total * 100, 1) : 0.0,
            'pola'     => count($kelompok),
            'kambuh'   => array_sum(array_column($kelompok, 'kambuh')),
            'kini'     => $kini,
            'lalu'     => $lalu,
            'arah'     => $kini <=> $lalu,
            'dominan'  => $dominan ? [
                'jenis'  => $dominan,
                'jumlah' => (int) $perJenis->first(),
                'pct'    => $terlibat ? (int) round($perJenis->first() / $terlibat * 100) : 0,
            ] : null,

            'teratas' => array_map(fn ($g) => [
                'perusahaan' => $g['perusahaan'],
                'lokasi'     => $g['lokasi'],
                'perihal'    => $g['perihal'],
                'jumlah'     => $g['jumlah'],
                'bulan'      => $g['bulan'],
                'kambuh'     => $g['kambuh'],
                'tinggi'     => $g['tinggi'],
                'terakhir'   => $g['terakhir'],
            ], array_slice($kelompok, 0, 6)),

            'rekomendasi' => self::rekomendasiBerulang($kelompok, $dominan, $perJenis, $terlibat),
            'semua'       => $kelompok,
        ];
    }

    /** @param array<int,array<string,mixed>> $kelompok */
    private static function rekomendasiBerulang(array $kelompok, ?string $dominan, Collection $perJenis, int $terlibat): string
    {
        if (!$kelompok) {
            return 'Belum ada temuan yang berulang di lokasi dan kategori yang sama dalam 12 bulan terakhir. '
                .'Pertahankan penutupan yang tuntas dan berbukti foto.';
        }

        $g = $kelompok[0];

        $t = 'Prioritaskan perbaikan permanen di '.$g['lokasi'].' ('.$g['perihal'].'): '
            .$g['jumlah'].' kali dalam '.$g['bulan'].' bulan berbeda';

        $t .= $g['kambuh'] > 0
            ? ', '.$g['kambuh'].' kali muncul lagi sesudah ditutup — perbaikannya tidak bertahan. '
              .'Naikkan hirarki pengendaliannya (Eliminasi, Substitusi, atau Rekayasa), bukan sekadar administratif/APD.'
            : '.';

        if ($dominan && $terlibat && $perJenis->first() / $terlibat >= 0.5) {
            $t .= ' Kategori '.$dominan.' mendominasi pola berulang ('
                .(int) round($perJenis->first() / $terlibat * 100).'%)'
                .(str_contains($dominan, 'Action')
                    ? ' — arahkan pembinaan perilaku dan pengawasan langsung ke sana.'
                    : ' — arahkan inspeksi dan perbaikan fisik ke sana.');
        }

        return $t;
    }

    /* ═════════════ pengingat KPI ═════════════ */

    /**
     * Teks pengingat KPI pelaporan untuk grup WhatsApp — format
     * "REMINDER KPI PELAPORAN HAZARD" v3.0.
     *
     * Disusun di server dari angka yang sama dengan tabel KPI di
     * layar; teks yang disusun ulang di peramban adalah tempat kedua
     * yang harus sepakat tentang siapa yang belum mencapai target.
     *
     * @param array<string|int,array<string,mixed>> $perOrang
     * @param array<int,array<string,mixed>>        $golongan
     */
    public static function pengingat(array $perOrang, array $golongan, string $periode, ?string $perusahaan = null): string
    {
        $orang = array_values($perOrang);
        if (!$orang) return '';

        $ikon = fn (int $pct) => $pct >= 100 ? '✅' : ($pct >= 60 ? '⚠️' : '❌');

        $t = "*🎯 REMINDER KPI PELAPORAN HAZARD*\n";
        if ($perusahaan) $t .= '*'.$perusahaan."*\n";
        $t .= '_Periode: '.$periode."_\n";
        $t .= 'Target/bulan: Manager '.Hazard::target('Manager')
            .', Superintendent '.Hazard::target('Superintendent')
            .', Supervisor & ke bawah '.Hazard::target('Supervisor')."\n\n";

        usort($golongan, function ($a, $b) {
            $ia = array_search($a['nama'], self::URUT_GOLONGAN, true);
            $ib = array_search($b['nama'], self::URUT_GOLONGAN, true);

            return ($ia === false ? 99 : $ia) <=> ($ib === false ? 99 : $ib) ?: strcmp($a['nama'], $b['nama']);
        });

        $t .= "*Ringkasan per Golongan:*\n";
        foreach ($golongan as $g) {
            $t .= $ikon((int) $g['pct']).' '.$g['nama'].': '.$g['aktual'].'/'.$g['target']
                .' ('.$g['pct'].'%) — '.$g['tercapai'].'/'.$g['orang']." org capai\n";
        }

        /* Yang paling jauh dari targetnya di atas — pengingat dibaca
           dari atas, dan yang paling perlu ditagih harus terbaca dulu. */
        $belum = array_values(array_filter($orang, fn ($o) => $o['aktual'] < $o['target']));
        usort($belum, fn ($a, $b) =>
            AnalitikBahaya::persen($a['aktual'], $a['target']) <=> AnalitikBahaya::persen($b['aktual'], $b['target'])
            ?: strcmp((string) $a['nama'], (string) $b['nama']));

        if ($belum) {
            $t .= "\n*⚠️ Belum Mencapai Target (".count($belum)." org):*\n";
            foreach ($belum as $o) {
                $t .= '• '.$o['nama'].' ('.($o['jabatan'] ?: '-').'): '.$o['aktual'].'/'.$o['target']
                    .' ('.AnalitikBahaya::persen($o['aktual'], $o['target']).'%) — kurang '
                    .($o['target'] - $o['aktual'])." laporan\n";
            }
        } else {
            $t .= "\n✅ *Semua pelapor telah mencapai target!*\n";
        }

        $capai = count(array_filter($orang, fn ($o) => $o['aktual'] >= $o['target']));
        $t .= "\n📊 Total: ".$capai.'/'.count($orang).' pelapor mencapai target.';
        $t .= "\n_Mohon segera lengkapi laporan hazard yang masih kurang. Terima kasih._";

        return $t;
    }

    /* ═════════════ unduhan statistik .xlsx ═════════════ */

    /**
     * @param Collection<int,HazardReport> $data laporan tersaring, with user+company
     * @param array<string,mixed> $konteks periode, perusahaan, bulanAktif, berulang
     */
    public static function unduh(Collection $data, array $konteks): StreamedResponse
    {
        $x = self::susun($data, $konteks);
        $nama = 'statistik-hazard-'.preg_replace('/[^A-Za-z0-9]+/', '-', (string) ($konteks['berkas'] ?? 'akumulasi'))
            .'-'.Waktu::kini()->format('Ymd-Hi');

        return response()->streamDownload(function () use ($x) {
            (new Xlsx($x))->save('php://output');
        }, $nama.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Statistik lengkap satu berkas — lembar demi lembar seperti
     * "Download Statistik" v3.0: ringkasan, distribusi, per kategori/
     * departemen/lokasi/perusahaan/hirarki, tren bulanan, seluruh
     * pelapor, temuan berulang, KPI, dan daftar laporannya.
     *
     * @param Collection<int,HazardReport> $data
     * @param array<string,mixed> $konteks
     */
    public static function susun(Collection $data, array $konteks): Spreadsheet
    {
        $bulanAktif = max(1, (int) ($konteks['bulanAktif'] ?? 1));
        $analitik = new AnalitikBahaya($data, $bulanAktif);
        $perOrang = $analitik->perOrang();
        $golongan = $analitik->perGolongan($perOrang);

        $total  = $data->count();
        $tutup  = $data->where('status', 'Closed')->count();
        $lewat  = $data->filter(fn (HazardReport $r) => $r->lewatTenggat())->count();
        $rata   = $analitik->rataHariPenutupan();

        $x = new Spreadsheet();
        $x->getProperties()->setCreator('EQOHSEE · Hazard Report')->setTitle('Statistik Hazard Report');

        self::lembar($x->getActiveSheet(), 'Ringkasan', ['Butir', 'Nilai'], [
            ['Periode', (string) ($konteks['periode'] ?? 'Akumulasi')],
            ['Perusahaan terlapor', (string) ($konteks['terlapor'] ?? 'Semua')],
            ['Perusahaan pelapor', (string) ($konteks['pelapor'] ?? 'Semua')],
            ['Total laporan', $total],
            ['Open', $data->where('status', 'Open')->count()],
            ['In Progress', $data->where('status', 'In Progress')->count()],
            ['Closed', $tutup],
            ['Tingkat penutupan (%)', $total ? round($tutup / $total * 100, 1) : 0],
            ['Risiko tinggi belum tutup', $data->where('risiko', 'Tinggi')->where('status', '<>', 'Closed')->count()],
            ['Lewat tenggat', $lewat],
            ['Rata-rata hari penutupan', $rata ?? '—'],
            ['Jumlah pelapor', count($perOrang)],
            ['Bulan berisi laporan (pengali target)', $bulanAktif],
            ['Dibuat', Waktu::kini()->format('Y-m-d H:i').' '.Waktu::singkatan()],
        ]);

        $sebaran = function (string $judul, Collection $dist) use ($x, $total) {
            self::lembar($x->createSheet(), $judul, [$judul, 'Jumlah', 'Persen (%)'],
                $dist->map(fn ($n, $k) => [(string) ($k ?: '—'), (int) $n, $total ? round($n / $total * 100, 1) : 0])
                    ->values()->all());
        };

        $hitung = fn (callable|string $kunci) => $data->groupBy($kunci)->map->count()->sortDesc();

        $sebaran('Status',              $hitung('status'));
        $sebaran('Risiko',              $hitung('risiko'));
        $sebaran('Kategori',            $hitung('kategori'));
        $sebaran('Departemen',          $hitung('pelapor_departemen'));
        $sebaran('Lokasi',              $hitung('lokasi'));
        $sebaran('Perusahaan Terlapor', $hitung(fn ($r) => $r->company?->name ?: ($r->terlapor ?: '—')));
        $sebaran('Perusahaan Pelapor',  $hitung('pelapor_perusahaan'));
        $sebaran('Hirarki',             $hitung('hirarki'));

        /* Tren bulanan dari kumpulan yang sama, per risiko. */
        $perBulan = $data->filter(fn ($r) => $r->tanggal)
            ->groupBy(fn ($r) => $r->tanggal->format('Y-m'))->sortKeys();

        self::lembar($x->createSheet(), 'Tren Bulanan', ['Bulan', 'Tinggi', 'Sedang', 'Rendah', 'Total', 'Closed'],
            $perBulan->map(fn ($g, $k) => [
                Carbon::parse($k.'-01')->translatedFormat('F Y'),
                $g->where('risiko', 'Tinggi')->count(), $g->where('risiko', 'Sedang')->count(),
                $g->where('risiko', 'Rendah')->count(), $g->count(), $g->where('status', 'Closed')->count(),
            ])->values()->all());

        self::lembar($x->createSheet(), 'Seluruh Pelapor',
            ['Nama', 'Jabatan', 'Golongan', 'Perusahaan', 'Jumlah Laporan', 'Target', 'Capaian (%)'],
            array_map(fn ($o) => [
                (string) $o['nama'], (string) ($o['jabatan'] ?: '—'), (string) $o['gol'], (string) ($o['perusahaan'] ?: '—'),
                (int) $o['aktual'], (int) $o['target'], AnalitikBahaya::persen($o['aktual'], $o['target']),
            ], array_values($perOrang)));

        $berulang = $konteks['berulang'] ?? [];
        self::lembar($x->createSheet(), 'Temuan Berulang',
            ['Perusahaan', 'Lokasi', 'Kategori', 'Jumlah', 'Bulan Berbeda', 'Kambuh', 'Risiko Tinggi', 'Pertama', 'Terakhir'],
            array_map(fn ($g) => [
                (string) ($g['perusahaan'] ?: '—'), (string) $g['lokasi'], (string) $g['perihal'], (int) $g['jumlah'],
                (int) $g['bulan'], (int) $g['kambuh'], (int) $g['tinggi'], (string) $g['pertama'], (string) $g['terakhir'],
            ], $berulang));

        self::lembar($x->createSheet(), 'KPI per Golongan',
            ['Golongan', 'Orang', 'Target', 'Aktual', 'Capaian (%)', 'Orang Mencapai Target'],
            array_map(fn ($g) => [(string) $g['nama'], (int) $g['orang'], (int) $g['target'], (int) $g['aktual'],
                (int) $g['pct'], (int) $g['tercapai']], $golongan));

        self::lembar($x->createSheet(), 'Daftar Laporan', [
            'ID', 'Tanggal', 'Waktu', 'Pelapor', 'NRP', 'Jabatan', 'Departemen', 'Perusahaan Pelapor',
            'Ditujukan Kepada', 'Lokasi', 'Kategori', 'Risiko', 'Level', 'Deskripsi', 'Hirarki', 'Rekomendasi',
            'Batas Akhir', 'Status', 'Lewat Tenggat', 'Ditutup', 'Tindakan / Catatan Penutupan',
        ], $data->sortBy([['tanggal', 'desc'], ['id', 'desc']])->map(fn (HazardReport $r) => [
            (string) $r->kode, $r->tanggal?->format('Y-m-d'), $r->waktu ? substr((string) $r->waktu, 0, 5) : null,
            (string) $r->pelapor_nama, (string) $r->pelapor_nrp, (string) $r->pelapor_jabatan, (string) $r->pelapor_departemen,
            (string) $r->pelapor_perusahaan, (string) ($r->company?->name ?: $r->terlapor), (string) $r->lokasi,
            (string) $r->kategori, (string) $r->risiko, Hazard::LEVEL[$r->risiko] ?? null, (string) $r->deskripsi,
            (string) $r->hirarki, (string) $r->rekomendasi, $r->batas_akhir?->format('Y-m-d'), (string) $r->status,
            $r->lewatTenggat() ? 'Ya' : 'Tidak', Waktu::lokal($r->closed_at)?->format('Y-m-d H:i'), (string) $r->catatan_penutupan,
        ])->values()->all());

        $x->setActiveSheetIndex(0);

        return $x;
    }

    /**
     * Tulis satu lembar: judul tebal, teks isian sebagai TEKS eksplisit —
     * deskripsi yang diawali "=" tidak boleh menjadi rumus di komputer
     * yang membuka berkasnya.
     */
    private static function lembar(Worksheet $w, string $judul, array $kepala, array $baris): void
    {
        $w->setTitle(mb_substr($judul, 0, 31));

        foreach (array_values($kepala) as $c => $v) {
            $w->setCellValueExplicit([$c + 1, 1], (string) $v, DataType::TYPE_STRING);
        }
        $w->getStyle([1, 1, max(1, count($kepala)), 1])->getFont()->setBold(true);
        $w->freezePane('A2');

        foreach (array_values($baris) as $r => $sel) {
            foreach (array_values($sel) as $c => $v) {
                if ($v === null || $v === '') continue;
                if (is_int($v) || is_float($v)) $w->setCellValue([$c + 1, $r + 2], $v);
                else $w->setCellValueExplicit([$c + 1, $r + 2], (string) $v, DataType::TYPE_STRING);
            }
        }

        foreach (range(1, max(1, count($kepala))) as $c) $w->getColumnDimensionByColumn($c)->setAutoSize(true);
    }
}
