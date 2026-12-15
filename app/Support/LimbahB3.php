<?php

namespace App\Support;

use App\Models\LimbahAlokasi;
use App\Models\LimbahJenis;
use App\Models\LimbahKeluar;
use App\Models\LimbahMasuk;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Pengelolaan limbah B3 oleh penghasilnya (Update 82): logbook TPS,
 * masa simpan, penyerahan bermanifes, inspeksi TPS, dan neraca semester.
 *
 * Acuan:
 *  - PP 22/2021, Lampiran IX: kode, kategori, dan sumber limbah B3.
 *  - Permen LHK 6/2021 Pasal 79 ayat (1): masa simpan paling lama
 *    90 hari (dihasilkan 50 kg per hari atau lebih), 180 hari (kurang
 *    dari 50 kg per hari, kategori 1), 365 hari (kurang dari 50 kg per
 *    hari, kategori 2 dari sumber tidak spesifik dan spesifik umum), dan
 *    365 hari (kategori 2 dari sumber spesifik khusus), dihitung sejak
 *    limbahnya dihasilkan.
 *  - Permen LHK 6/2021 Pasal 80: pencatatan jenis, karakteristik, jumlah,
 *    dan pihak penerima, neraca limbah B3, dan laporannya paling sedikit
 *    1 kali dalam 6 bulan.
 *
 * Laju 50 kg per hari dihitung per jenis limbah: nilai yang dinyatakan
 * perusahaan pada data jenisnya, atau rata-rata 90 hari terakhir dari
 * logbook bila lebih besar. Selang inspeksi, ambang isi TPS, ambang hari
 * pengingat, dan cara menghitung persen kinerja adalah kebijakan bawaan
 * aplikasi, bukan angka peraturan.
 */
final class LimbahB3
{
    public const KATEGORI = [
        1 => 'Kategori 1',
        2 => 'Kategori 2',
    ];

    public const SUMBER = [
        'tidak_spesifik'  => 'Sumber tidak spesifik',
        'spesifik_umum'   => 'Sumber spesifik umum',
        'spesifik_khusus' => 'Sumber spesifik khusus',
    ];

    /** Karakteristik limbah B3 menurut PP 22/2021. */
    public const KARAKTERISTIK = [
        'mudah_meledak' => 'Mudah meledak',
        'mudah_menyala' => 'Mudah menyala',
        'reaktif'       => 'Reaktif',
        'infeksius'     => 'Infeksius',
        'korosif'       => 'Korosif',
        'beracun'       => 'Beracun',
    ];

    public const WUJUD = [
        'padat'  => 'Padat',
        'cair'   => 'Cair',
        'lumpur' => 'Lumpur (sludge)',
        'gas'    => 'Gas',
    ];

    public const SATUAN = [
        'kg'    => 'kg',
        'liter' => 'liter',
        'unit'  => 'unit',
    ];

    /** Fasilitas penyimpanan limbah B3. */
    public const FASILITAS = [
        'bangunan'          => 'Bangunan',
        'tangki'            => 'Tangki atau kontainer',
        'silo'              => 'Silo',
        'waste_pile'        => 'Tempat tumpukan limbah (waste pile)',
        'waste_impoundment' => 'Waste impoundment',
        'lainnya'           => 'Fasilitas lain',
    ];

    public const PERAN = [
        'pengangkut' => 'Pengangkut',
        'pengumpul'  => 'Pengumpul',
        'pemanfaat'  => 'Pemanfaat',
        'pengolah'   => 'Pengolah',
        'penimbun'   => 'Penimbun',
    ];

    public const TUJUAN = [
        'pengumpulan' => 'Pengumpulan',
        'pemanfaatan' => 'Pemanfaatan',
        'pengolahan'  => 'Pengolahan',
        'penimbunan'  => 'Penimbunan',
    ];

    /** Peran yang harus dimiliki penerima untuk tiap tujuan penyerahan. */
    public const PERAN_TUJUAN = [
        'pengumpulan' => 'pengumpul',
        'pemanfaatan' => 'pemanfaat',
        'pengolahan'  => 'pengolah',
        'penimbunan'  => 'penimbun',
    ];

    public const KEMASAN = [
        'drum'      => 'Drum',
        'jeriken'   => 'Jeriken',
        'jumbo_bag' => 'Jumbo bag',
        'ibc'       => 'IBC tank',
        'kotak'     => 'Kotak atau kontainer',
        'curah'     => 'Curah, di tangki',
        'lainnya'   => 'Lainnya',
    ];

    /**
     * Jenis yang lazim di tambang, untuk isian cepat. Kode dan kategori
     * dari Lampiran IX PP 22/2021 (tabel sumber tidak spesifik); berat
     * jenis oli bekas perkiraan. Karakteristik dipilih perusahaan sendiri.
     */
    public const DAFTAR_UMUM = [
        ['kode' => 'B105d', 'nama' => 'Minyak pelumas bekas',              'kategori' => 2, 'wujud' => 'cair',  'satuan' => 'liter', 'kg' => 0.9],
        ['kode' => 'A102d', 'nama' => 'Aki atau baterai bekas',            'kategori' => 1, 'wujud' => 'padat', 'satuan' => 'kg',    'kg' => 1.0],
        ['kode' => 'B110d', 'nama' => 'Kain majun bekas dan sejenisnya',   'kategori' => 2, 'wujud' => 'padat', 'satuan' => 'kg',    'kg' => 1.0],
        ['kode' => 'B104d', 'nama' => 'Kemasan bekas B3',                  'kategori' => 2, 'wujud' => 'padat', 'satuan' => 'kg',    'kg' => 1.0],
        ['kode' => 'A108d', 'nama' => 'Limbah terkontaminasi B3',          'kategori' => 1, 'wujud' => 'padat', 'satuan' => 'kg',    'kg' => 1.0],
        ['kode' => 'B107d', 'nama' => 'Limbah elektronik dan lampu bekas', 'kategori' => 2, 'wujud' => 'padat', 'satuan' => 'kg',    'kg' => 1.0],
    ];

    /** Batas laju pada Pasal 79 ayat (1) huruf a (kg per hari). */
    public const BATAS_LAJU_KG = 50;

    /** Rentang rata-rata laju dari logbook (hari). */
    public const HARI_LAJU = 90;

    /** Batas simpan yang tinggal sekian hari diingatkan. */
    public const HARI_SEGERA = 14;

    /** Selang terpanjang antar-inspeksi TPS yang berisi limbah (hari). */
    public const HARI_INSPEKSI = 7;

    /** Penyerahan tanpa nomor manifes lebih dari sekian hari diingatkan. */
    public const HARI_MANIFES = 3;

    /** Laporan semester yang belum dicatat sekian hari sesudah semesternya berakhir dinilai gawat. */
    public const HARI_LAPOR = 30;

    /** Izin pihak penerima yang habis dalam sekian hari diingatkan. */
    public const HARI_IZIN = 30;

    /** Isi TPS terhadap kapasitasnya (%). */
    public const TPS_GAWAT = 90;
    public const TPS_INGAT = 75;

    /** Tenggat tindak lanjut temuan inspeksi (hari). */
    public const TENGGAT_KRITIS = 3;
    public const TENGGAT_BIASA = 7;

    /**
     * Butir inspeksi TPS: [butir, uraian]. Disusun dari persyaratan
     * bangunan, kemasan, simbol dan label, serta tanggap darurat
     * penyimpanan limbah B3 yang lazim dimuat rincian teknis TPS.
     */
    public const BUTIR = [
        'simbol_bangunan' => ['Simbol limbah B3 terpasang pada TPS', 'Sesuai karakteristik limbah yang disimpan, ukuran paling kecil 25 x 25 cm, terbaca dari luar.'],
        'label_kemasan'   => ['Setiap kemasan berlabel dan bersimbol', 'Label memuat nama limbah, identitas penghasil, tanggal dihasilkan, dan tanggal pengemasan.'],
        'kemasan_baik'    => ['Kemasan utuh, tertutup, tidak bocor', 'Tidak berkarat, tidak menggembung, tutup terpasang rapat.'],
        'tumpukan'        => ['Tumpukan sesuai batas', 'Drum paling banyak 3 lapis dengan alas palet; jumbo bag paling banyak 2 lapis.'],
        'pemisahan'       => ['Limbah dipisah per jenis dan karakteristik', 'Limbah yang tidak saling cocok tidak berdekatan; blok dan lorong pemeriksaan tersedia.'],
        'lantai_saluran'  => ['Lantai kedap, saluran dan bak ceceran berfungsi', 'Bak penampung tidak penuh, tidak bocor, dan tidak tersambung ke saluran umum.'],
        'atap_ventilasi'  => ['Atap, dinding, ventilasi, dan penerangan baik', 'Limbah terlindung dari hujan dan sinar matahari langsung.'],
        'tanggap_darurat' => ['Peralatan tanggap darurat siap', 'APAR, bahan penyerap, pencuci mata, kotak P3K, dan APD tersedia dan layak.'],
        'papan_nama'      => ['Papan nama dan koordinat TPS terpasang', 'Memuat nama TPS, penanggung jawab, dan nomor darurat.'],
        'logbook'         => ['Logbook cocok dengan isi TPS', 'Seluruh kemasan di TPS tercatat di logbook masuk; yang sudah keluar tercatat di logbook keluar.'],
        'masa_simpan'     => ['Tidak ada limbah yang melewati batas simpan', 'Periksa tanggal dihasilkan pada label terhadap batas simpannya.'],
        'kebersihan'      => ['TPS bersih dan aksesnya bebas', 'Tidak ada ceceran, sampah, atau barang lain; pintu dapat dikunci.'],
    ];

    /** Butir yang temuan padanya menjadi tindak lanjut berprioritas tinggi. */
    public const BUTIR_KRITIS = ['kemasan_baik', 'lantai_saluran', 'tanggap_darurat', 'masa_simpan'];

    /* ══════════════ hak ══════════════ */

    /**
     * Yang mengatur data jenis, TPS, dan pihak berizin, mencatat
     * penyerahan, dan melaporkan neraca: admin, KTT, dan petugas OHSE.
     * Limbah yang masuk TPS dan inspeksi TPS boleh dicatat siapa pun
     * yang membuka modul ini, karena penghasilnya ada di tiap bagian.
     */
    public static function bolehKelola(?User $u): bool
    {
        return $u !== null && ($u->isAdmin() || $u->isKtt() || $u->isOhse());
    }

    /** Perusahaan yang sedang dikelola pengguna: pilihan admin, atau perusahaannya sendiri. */
    public static function perusahaanKini(?User $u = null): ?int
    {
        $u ??= auth()->user();

        return Perusahaan::terpilih($u) ?? ($u?->company_id ? (int) $u->company_id : null);
    }

    /* ══════════════ masa simpan ══════════════ */

    /** Rata-rata kg per hari jenis ini dalam HARI_LAJU hari sampai $hari, termasuk isian baru $tambahanKg. */
    public static function lajuTeramati(LimbahJenis $j, Carbon $hari, float $tambahanKg = 0.0): float
    {
        $ujung = self::hari($hari);
        $jumlah = (float) LimbahMasuk::query()
            ->where('jenis_id', $j->id)
            ->where('tanggal_dihasilkan', '>=', $ujung->copy()->subDays(self::HARI_LAJU - 1)->toDateString())
            ->where('tanggal_dihasilkan', '<', $ujung->copy()->addDay()->toDateString())
            ->sum('jumlah');

        return round(($j->keKg($jumlah) + $tambahanKg) / self::HARI_LAJU, 2);
    }

    /** Laju yang dipakai: yang dinyatakan perusahaan, atau yang teramati bila lebih besar. */
    public static function laju(LimbahJenis $j, Carbon $hari, float $tambahanKg = 0.0): float
    {
        return max((float) ($j->laju_kg_hari ?? 0), self::lajuTeramati($j, $hari, $tambahanKg));
    }

    /**
     * Masa simpan paling lama sebuah jenis menurut Pasal 79 ayat (1).
     * Masa simpan yang ditetapkan perusahaan (mis. dari rincian teknis
     * TPS-nya) dipakai hanya bila lebih pendek.
     *
     * @return array{hari:int, dasar:string}
     */
    public static function masaSimpan(LimbahJenis $j, float $laju): array
    {
        $kategori = (int) $j->kategori;

        if ($kategori === 2 && $j->sumber === 'spesifik_khusus') {
            [$hari, $sebab] = [365, 'kategori 2 dari sumber spesifik khusus'];
        } elseif ($laju >= self::BATAS_LAJU_KG) {
            [$hari, $sebab] = [90, self::angka($laju).' kg per hari, 50 kg atau lebih'];
        } elseif ($kategori === 1) {
            [$hari, $sebab] = [180, 'kategori 1, kurang dari 50 kg per hari'];
        } else {
            [$hari, $sebab] = [365, 'kategori 2, kurang dari 50 kg per hari'];
        }

        $sendiri = (int) ($j->masa_simpan_hari ?? 0);
        if ($sendiri > 0 && $sendiri < $hari) {
            return ['hari' => $sendiri, 'dasar' => "Ketetapan perusahaan {$sendiri} hari, lebih ketat dari Pasal 79 ({$hari} hari)"];
        }

        return ['hari' => $hari, 'dasar' => "Permen LHK 6/2021 Pasal 79 ayat (1): {$sebab}"];
    }

    /** Batas simpan: tanggal dihasilkan ditambah masa simpannya. */
    public static function batasSimpan(\DateTimeInterface|string $dihasilkan, int $hari): Carbon
    {
        return self::hari($dihasilkan)->addDays($hari);
    }

    /* ══════════════ nomor logbook ══════════════ */

    /**
     * Nomor baris logbook berikutnya: LB3-M (masuk) atau LB3-K (keluar),
     * lalu tahun, bulan, dan urut empat angka; berurut per perusahaan
     * dan bulan.
     */
    public static function nomor(string $arah, \DateTimeInterface|string $tanggal, ?int $perusahaan): string
    {
        $keluar = $arah === 'keluar';
        $model = $keluar ? LimbahKeluar::class : LimbahMasuk::class;
        $kolom = $keluar ? 'tanggal' : 'tanggal_masuk';
        $awal = self::hari($tanggal)->startOfMonth();

        $q = fn () => $model::query()->withoutGlobalScopes()
            ->when($perusahaan, fn (Builder $q) => $q->where('company_id', $perusahaan), fn (Builder $q) => $q->whereNull('company_id'));

        // Kolom DATE tersimpan 'Y-m-d 00:00:00' di SQLite: batas atasnya awal bulan berikutnya, eksklusif.
        $urut = $q()->where($kolom, '>=', $awal->toDateString())
            ->where($kolom, '<', $awal->copy()->addMonthNoOverflow()->toDateString())
            ->count() + 1;

        do {
            $nomor = sprintf('%s/%s/%04d', $keluar ? 'LB3-K' : 'LB3-M', $awal->format('Y/m'), $urut++);
        } while ($q()->where('nomor', $nomor)->exists());

        return $nomor;
    }

    /* ══════════════ isi TPS ══════════════ */

    /** Kelompok masuk yang masih bersisa di TPS, tertua lebih dulu. */
    public static function bersisa(): Builder
    {
        return LimbahMasuk::query()
            ->withSum('alokasis', 'jumlah')
            ->whereRaw('limbah_masuks.jumlah > (select coalesce(sum(a.jumlah), 0) from limbah_alokasis a where a.masuk_id = limbah_masuks.id) + 0.001')
            ->orderBy('tanggal_dihasilkan')
            ->orderBy('id');
    }

    /**
     * Rencana pengeluaran sebuah penyerahan: kelompok tertua lebih dulu
     * (FIFO), hanya kelompok yang sudah masuk TPS pada tanggal
     * penyerahannya. Null bila sisanya tidak cukup.
     *
     * @return list<array{masuk:LimbahMasuk, jumlah:float}>|null
     */
    public static function rencanaAlokasi(int $tps, int $jenis, float $jumlah, \DateTimeInterface|string $tanggal): ?array
    {
        $perlu = round($jumlah, 2);
        $rencana = [];

        $kelompok = self::bersisa()
            ->where('tps_id', $tps)
            ->where('jenis_id', $jenis)
            ->where('tanggal_masuk', '<', self::hari($tanggal)->addDay()->toDateString())
            ->get();

        foreach ($kelompok as $m) {
            if ($perlu <= 0) break;
            $ambil = round(min($m->sisa(), $perlu), 2);
            if ($ambil <= 0) continue;
            $rencana[] = ['masuk' => $m, 'jumlah' => $ambil];
            $perlu = round($perlu - $ambil, 2);
        }

        return $perlu > 0.004 ? null : $rencana;
    }

    /** Sisa sebuah jenis di sebuah TPS, dalam satuan catatnya; dengan $tanggal hanya yang sudah masuk saat itu. */
    public static function sisaDi(int $tps, int $jenis, \DateTimeInterface|string|null $tanggal = null): float
    {
        $q = self::bersisa()->where('tps_id', $tps)->where('jenis_id', $jenis);
        if ($tanggal !== null) $q->where('tanggal_masuk', '<', self::hari($tanggal)->addDay()->toDateString());

        return round($q->get()->sum(fn (LimbahMasuk $m) => $m->sisa()), 2);
    }

    /**
     * Isi tiap TPS dari kelompok yang bersisa: berat seluruhnya, persen
     * kapasitas, dan rincian per jenis.
     *
     * @param  Collection<int,LimbahMasuk>  $bersisa  dengan relasi jenis
     * @return array<int, array{kg:float, kelompok:int, jenis:list<array<string,mixed>>}> berkunci tps_id
     */
    public static function isiTps(Collection $bersisa, Carbon $hari): array
    {
        $isi = [];
        foreach ($bersisa->groupBy('tps_id') as $tps => $kel) {
            $jenis = [];
            foreach ($kel->groupBy('jenis_id') as $j => $k) {
                /** @var LimbahMasuk $pertama */
                $pertama = $k->first();
                $sisa = round($k->sum(fn (LimbahMasuk $m) => $m->sisa()), 2);
                $terdekat = $k->filter(fn (LimbahMasuk $m) => $m->batas_simpan !== null)->min(fn (LimbahMasuk $m) => Waktu::sisaHari($m->batas_simpan, $hari));
                $jenis[] = [
                    'jenisId'  => (int) $j,
                    'label'    => $pertama->jenis?->label(),
                    'kategori' => $pertama->jenis?->kategori,
                    'satuan'   => $pertama->jenis?->satuan,
                    'sisa'     => $sisa,
                    'kg'       => round((float) $pertama->jenis?->keKg($sisa), 2),
                    'kelompok' => $k->count(),
                    'terdekat' => $terdekat,
                ];
            }
            usort($jenis, fn ($a, $b) => ($a['terdekat'] ?? PHP_INT_MAX) <=> ($b['terdekat'] ?? PHP_INT_MAX));
            $isi[(int) $tps] = [
                'kg'       => round(array_sum(array_column($jenis, 'kg')), 2),
                'kelompok' => $kel->count(),
                'jenis'    => $jenis,
            ];
        }

        return $isi;
    }

    public static function persenIsi(float $kg, ?float $kapasitas): ?float
    {
        return $kapasitas !== null && $kapasitas > 0 ? round($kg / $kapasitas * 100, 1) : null;
    }

    /* ══════════════ semester dan neraca ══════════════ */

    /** @return array{0:Carbon, 1:Carbon} hari pertama dan hari terakhir semester itu */
    public static function semester(int $tahun, int $semester): array
    {
        $awal = Carbon::create($tahun, $semester === 1 ? 1 : 7, 1, 0, 0, 0, Waktu::zona());

        return [$awal, $awal->copy()->addMonthsNoOverflow(6)->subDay()];
    }

    /** @return array{0:int, 1:int} tahun dan semester tanggal itu */
    public static function semesterDari(\DateTimeInterface|string $tanggal): array
    {
        $t = self::hari($tanggal);

        return [(int) $t->year, $t->month <= 6 ? 1 : 2];
    }

    /** @return array{0:int, 1:int} semester terakhir yang sudah berakhir sebelum tanggal itu */
    public static function semesterLalu(\DateTimeInterface|string $tanggal): array
    {
        [$tahun, $s] = self::semesterDari($tanggal);

        return $s === 1 ? [$tahun - 1, 2] : [$tahun, 1];
    }

    public static function namaSemester(int $tahun, int $semester): string
    {
        return ($semester === 1 ? 'Semester I (Januari sampai Juni) ' : 'Semester II (Juli sampai Desember) ').$tahun;
    }

    /**
     * Neraca limbah B3 per jenis untuk satu periode, dari logbook: saldo
     * awal, masuk TPS, diserahkan per tujuan, saldo akhir, dan yang pada
     * akhir periode sudah melewati batas simpan.
     *
     * Persen kinerja = (saldo awal + masuk − yang lewat batas simpan) ÷
     * (saldo awal + masuk). Limbah yang tersimpan dalam masa simpannya
     * dan yang sudah diserahkan kepada pihak berizin dihitung terkelola.
     *
     * `$perusahaan` membatasi hitungannya tegas pada satu perusahaan
     * (salinan laporan, data contoh). Tanpa itu berlaku cakupan pengguna
     * yang sedang masuk, seperti halaman lain.
     *
     * @return array{baris:list<array<string,mixed>>, total:array<string,mixed>}
     */
    public static function neraca(Carbon $awal, Carbon $akhir, ?int $perusahaan = null): array
    {
        $awal = self::hari($awal);
        $akhir = self::hari($akhir);
        $mulai = $awal->toDateString();
        $sesudah = $akhir->copy()->addDay()->toDateString();

        $kueri = fn (string $kelas) => $perusahaan === null
            ? $kelas::query()
            : $kelas::withoutGlobalScopes()->where('company_id', $perusahaan);

        $jenis = $kueri(LimbahJenis::class)->orderBy('kode')->orderBy('nama')->get()->keyBy('id');
        $masuk = $kueri(LimbahMasuk::class)->where('tanggal_masuk', '<', $sesudah)->get(['id', 'jenis_id', 'tanggal_masuk', 'jumlah', 'batas_simpan']);
        $keluar = $kueri(LimbahKeluar::class)->where('tanggal', '<', $sesudah)->get(['id', 'jenis_id', 'tanggal', 'jumlah', 'tujuan']);
        $terpakai = LimbahAlokasi::query()
            ->whereIn('keluar_id', $kueri(LimbahKeluar::class)->where('tanggal', '<', $sesudah)->select('id'))
            ->get(['masuk_id', 'jumlah'])
            ->groupBy('masuk_id')
            ->map(fn (Collection $a) => (float) $a->sum('jumlah'));

        $baris = [];
        $total = ['awalKg' => 0.0, 'masukKg' => 0.0, 'keluarKg' => 0.0, 'akhirKg' => 0.0, 'lewatKg' => 0.0, 'perTujuanKg' => array_fill_keys(array_keys(self::TUJUAN), 0.0)];

        foreach ($jenis as $id => $j) {
            $m = $masuk->where('jenis_id', $id);
            $k = $keluar->where('jenis_id', $id);

            $masukSebelum = (float) $m->filter(fn (LimbahMasuk $x) => $x->tanggal_masuk->toDateString() < $mulai)->sum('jumlah');
            $keluarSebelum = (float) $k->filter(fn (LimbahKeluar $x) => $x->tanggal->toDateString() < $mulai)->sum('jumlah');
            $masukPeriode = (float) $m->filter(fn (LimbahMasuk $x) => $x->tanggal_masuk->toDateString() >= $mulai)->sum('jumlah');
            $keluarPeriode = $k->filter(fn (LimbahKeluar $x) => $x->tanggal->toDateString() >= $mulai);

            $perTujuan = [];
            foreach (array_keys(self::TUJUAN) as $t) {
                $perTujuan[$t] = round((float) $keluarPeriode->where('tujuan', $t)->sum('jumlah'), 2);
            }
            $keluarTotal = round(array_sum($perTujuan), 2);
            $saldoAwal = round($masukSebelum - $keluarSebelum, 2);
            $saldoAkhir = round($saldoAwal + $masukPeriode - $keluarTotal, 2);
            $lewat = round((float) $m->filter(fn (LimbahMasuk $x) => $x->batas_simpan !== null && $x->batas_simpan->toDateString() < $akhir->toDateString())
                ->sum(fn (LimbahMasuk $x) => max(0.0, (float) $x->jumlah - ($terpakai[$x->id] ?? 0.0))), 2);

            if ($saldoAwal == 0 && $masukPeriode == 0 && $keluarTotal == 0 && $saldoAkhir == 0) continue;

            $kelola = $saldoAwal + $masukPeriode;
            $r = [
                'jenisId'     => (int) $id,
                'kode'        => $j->kode,
                'nama'        => $j->nama,
                'kategori'    => (int) $j->kategori,
                'satuan'      => $j->satuan,
                'awal'        => $saldoAwal,
                'masuk'       => round($masukPeriode, 2),
                'perTujuan'   => $perTujuan,
                'keluar'      => $keluarTotal,
                'akhir'       => $saldoAkhir,
                'lewat'       => $lewat,
                'kinerja'     => $kelola > 0 ? round(($kelola - $lewat) / $kelola * 100, 1) : null,
                'awalKg'      => round($j->keKg($saldoAwal), 2),
                'masukKg'     => round($j->keKg($masukPeriode), 2),
                'keluarKg'    => round($j->keKg($keluarTotal), 2),
                'akhirKg'     => round($j->keKg($saldoAkhir), 2),
                'lewatKg'     => round($j->keKg($lewat), 2),
            ];
            $baris[] = $r;

            foreach (['awalKg', 'masukKg', 'keluarKg', 'akhirKg', 'lewatKg'] as $kunci) $total[$kunci] += $r[$kunci];
            foreach ($perTujuan as $t => $v) $total['perTujuanKg'][$t] += $j->keKg($v);
        }

        $kelolaKg = $total['awalKg'] + $total['masukKg'];
        $ton = fn (float $kg) => round($kg / 1000, 3);
        $total = [
            'awalTon'      => $ton($total['awalKg']),
            'masukTon'     => $ton($total['masukKg']),
            'keluarTon'    => $ton($total['keluarKg']),
            'akhirTon'     => $ton($total['akhirKg']),
            'lewatTon'     => $ton($total['lewatKg']),
            'perTujuanTon' => array_map($ton, $total['perTujuanKg']),
            'kinerja'      => $kelolaKg > 0 ? round(($kelolaKg - $total['lewatKg']) / $kelolaKg * 100, 1) : null,
        ];

        return ['baris' => $baris, 'total' => $total];
    }

    /* ══════════════ bantu ══════════════ */

    /** Tanggal setempat tengah malam dari tanggal atau waktu apa pun. */
    public static function hari(\DateTimeInterface|string|null $v): ?Carbon
    {
        if ($v === null || $v === '') return null;
        $teks = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : substr((string) $v, 0, 10);

        return Carbon::parse($teks, Waktu::zona())->startOfDay();
    }

    /** Angka gaya Indonesia; nol di belakang koma dibuang. */
    public static function angka(float $v, int $desimal = 2): string
    {
        $teks = number_format($v, $desimal, ',', '.');

        return $desimal > 0 ? rtrim(rtrim($teks, '0'), ',') : $teks;
    }

    /** Persen butir baik dari butir yang berlaku; null bila tidak ada yang berlaku. */
    public static function skorInspeksi(array $hasil): ?float
    {
        $berlaku = array_filter($hasil, fn ($v) => in_array($v, ['baik', 'temuan'], true));
        if ($berlaku === []) return null;

        return round(count(array_filter($berlaku, fn ($v) => $v === 'baik')) / count($berlaku) * 100, 1);
    }
}
