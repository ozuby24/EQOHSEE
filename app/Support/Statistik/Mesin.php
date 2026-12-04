<?php

namespace App\Support\Statistik;

use App\Models\Statistik\{AbsenSakit, Manpower, Periode};
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Mesin agregat OHSEC Statistik.
 *
 * Unit dasarnya BULAN: jam kerja yang disetujui, kasus kecelakaan tambang
 * per keparahan, hari hilang aktual (termasuk carry-over dari bulan
 * sebelumnya), pembebanan cacat/mati, enam indikator kesehatan, dan
 * piramida kejadian. Angka tahun berjalan dijumlah dari bulan-bulan itu,
 * lalu FR/SR dihitung ulang dari jumlahnya — bukan dirata-rata.
 *
 * Bulan yang sudah dikunci keras dibaca dari potretnya: angka yang sudah
 * dilaporkan ke KaIT tidak berubah karena data bulan itu disunting
 * kemudian.
 *
 * Insiden dan korban DIBACA dari modul Investigasi; lapisan stat_korban
 * hanya menambahkan tanggal hilang/kembali dan pembebanan. Tanpa lapisan
 * itu, hari hilang dan klasifikasi cedera insiden yang menjadi acuan.
 */
final class Mesin
{
    public const KATEGORI = [
        'mati' => 'Mati', 'berat' => 'Berat', 'ringan' => 'Ringan', 'fa_mti' => 'FA / MTI',
        'kerusakan' => 'Kerusakan Properti', 'berbahaya' => 'Kejadian Berbahaya', 'nyaris' => 'Nyaris Celaka', 'lainnya' => 'Lainnya',
    ];

    public const CAPA_SELESAI = ['selesai', 'diverifikasi', 'ditutup'];

    private ?Collection $korban = null;
    private ?string $korbanSampai = null;
    private ?Collection $capa = null;

    public function __construct(public readonly Lingkup $l) {}

    public static function untuk(?int $c): self
    {
        return new self(Lingkup::untuk($c));
    }

    /* ═══════════ jam kerja ═══════════ */

    /** Jam kerja DISETUJUI per (tanggal, perusahaan) dalam rentang. */
    public function manpower(string $dari, string $sampai): Collection
    {
        return $this->l->tabel('stat_manpower', 'm')
            ->where('m.status', Manpower::DISETUJUI)
            ->whereBetween('m.tanggal', [$dari, $sampai.' 23:59:59'])
            ->groupBy('m.tanggal', 'm.perusahaan', 'm.company_id')
            ->selectRaw('m.tanggal, m.perusahaan, m.company_id, SUM(m.jam_total) as jam, SUM(m.hadir) as hadir')
            ->get()
            ->map(fn ($r) => (object) [
                'tanggal' => substr((string) $r->tanggal, 0, 10),
                'perusahaan' => $this->l->namaEfektif($r->perusahaan, $r->company_id),
                'jam' => (float) $r->jam, 'hadir' => (int) $r->hadir,
            ]);
    }

    /** Rata-rata tenaga kerja harian dari baris manpower. */
    private static function rataHadir(Collection $mp): int
    {
        $hari = $mp->pluck('tanggal')->unique()->count();

        return $hari ? (int) round($mp->sum('hadir') / $hari) : 0;
    }

    /* ═══════════ korban & insiden ═══════════ */

    /**
     * Korban insiden dalam lingkup yang kejadiannya sampai $sampai (18
     * bulan ke belakang — cukup untuk carry-over), lengkap dengan
     * keparahan, hari hilang per bulan, dan pembebanan.
     */
    public function korban(string $sampai): Collection
    {
        if ($this->korban && $this->korbanSampai === $sampai) return $this->korban;

        $dari = CarbonImmutable::parse($sampai)->subMonths(18)->startOfMonth()->toDateString();
        // Hari hilang tidak pernah dihitung melewati hari ini, termasuk bila tanggal kembali yang direncanakan sudah diisi.
        $batas = CarbonImmutable::parse(\App\Support\Waktu::kini()->toDateString());

        $baris = $this->l->tabel('inv_insiden', 'i')
            ->join('inv_insiden_orang as o', 'o.insiden_id', '=', 'i.id')
            ->leftJoin('inv_klasifikasi_cedera as kc', 'kc.id', '=', 'i.klasifikasi_cedera_id')
            ->leftJoin('stat_korban as k', 'k.orang_id', '=', 'o.id')
            ->whereNull('i.deleted_at')
            ->where('o.peran', 'korban')
            ->whereBetween('i.tanggal_kejadian', [$dari, $sampai.' 23:59:59'])
            ->orderBy('i.tanggal_kejadian')->orderBy('o.id')
            ->get([
                'i.id as insiden_id', 'i.no_insiden', 'i.judul', 'i.tanggal_kejadian', 'i.company_id', 'i.status',
                'i.k1_benar_terjadi', 'i.k2_mencederai_pekerja', 'i.k3_akibat_kegiatan', 'i.k4_jam_kerja', 'i.k5_wilayah_usaha',
                'kc.kode as cedera', 'o.id as orang_id', 'o.nama', 'o.jabatan', 'o.perusahaan', 'o.bagian_tubuh', 'o.hari_hilang',
                'k.id as korban_id', 'k.mulai_hilang', 'k.kembali_bertugas', 'k.meninggal', 'k.cacat_tetap', 'k.beban_cacat',
                'k.patah_tulang_kritis', 'k.pendarahan_dalam', 'k.luka_berat', 'k.sendi_lepas',
            ]);

        $this->korbanSampai = $sampai;

        return $this->korban = $baris->map(function ($r) use ($batas) {
            $tgl = CarbonImmutable::parse($r->tanggal_kejadian);
            $ada = $r->korban_id !== null;
            $meninggal = $ada ? (bool) $r->meninggal : $r->cedera === 'mati';
            $cacat = $ada ? (bool) $r->cacat_tetap : $r->cedera === 'cacat_tetap';
            $kode = $ada ? (json_decode((string) $r->beban_cacat, true) ?: []) : [];
            $mulai = $r->mulai_hilang ? CarbonImmutable::parse($r->mulai_hilang) : $tgl->addDay();
            $kembali = $ada
                ? ($r->kembali_bertugas ? CarbonImmutable::parse($r->kembali_bertugas) : null)
                : $mulai->addDays(max(0, (int) $r->hari_hilang));

            $kembaliHitung = $kembali && $kembali->lessThanOrEqualTo($batas->addDay()) ? $kembali : null;
            $perBulan = $meninggal ? [] : Regulasi::hariPerBulan($mulai, $kembaliHitung, $batas);
            $hari = array_sum($perBulan);
            $kondisi = $ada ? array_map(fn ($k) => (bool) $r->{$k}, array_combine(array_keys(Regulasi::KONDISI_BERAT), array_keys(Regulasi::KONDISI_BERAT))) : [];
            $kep = Regulasi::keparahan($meninggal, $hari, $cacat, $kondisi);
            // Tanpa lapisan statistik, klasifikasi Berat dari investigasi dihormati.
            if (!$ada && $r->cedera === 'berat' && $kep !== Regulasi::MATI) $kep = Regulasi::BERAT;

            return (object) [
                'insiden_id' => (int) $r->insiden_id, 'orang_id' => (int) $r->orang_id, 'korban_id' => $r->korban_id ? (int) $r->korban_id : null,
                'no' => $r->no_insiden, 'judul' => $r->judul, 'tanggal' => $tgl->toDateString(), 'bulan' => $tgl->format('Y-m'),
                'company_id' => $r->company_id ? (int) $r->company_id : null,
                'perusahaan' => $this->l->namaEfektif($r->perusahaan, $r->company_id),
                'nama' => $r->nama, 'jabatan' => $r->jabatan, 'bagian_tubuh' => $r->bagian_tubuh, 'cedera' => $r->cedera,
                'kt' => Regulasi::kecelakaanTambang((bool) $r->k1_benar_terjadi, (bool) $r->k2_mencederai_pekerja, (bool) $r->k3_akibat_kegiatan,
                    (bool) $r->k4_jam_kerja, (bool) $r->k5_wilayah_usaha),
                'keparahan' => $kep, 'hari' => $hari, 'per_bulan' => $perBulan,
                'beban' => Regulasi::pembebanan($meninggal, $cacat, $kode), 'kode_cacat' => $kode,
                'meninggal' => $meninggal, 'cacat' => $cacat,
                'mulai' => $mulai->toDateString(), 'kembali' => $kembali?->toDateString(),
                'berjalan' => !$meninggal && $kembali === null, 'lapisan' => $ada, 'kondisi' => $kondisi,
            ];
        });
    }

    /** Korban yang menjadi kasus FR: kecelakaan tambang dengan keparahan ringan, berat, atau mati. */
    public static function kasus(object $k): bool
    {
        return $k->kt && $k->keparahan !== Regulasi::NON_KT;
    }

    /** Insiden dalam rentang beserta kategori piramidanya. */
    public function insiden(string $dari, string $sampai): Collection
    {
        $korban = $this->korban($sampai)->groupBy('insiden_id');

        return $this->l->tabel('inv_insiden', 'i')
            ->leftJoin('inv_jenis_insiden as j', 'j.id', '=', 'i.jenis_insiden_id')
            ->leftJoin('inv_klasifikasi_cedera as kc', 'kc.id', '=', 'i.klasifikasi_cedera_id')
            ->leftJoin('inv_klasifikasi_regulasi as kr', 'kr.id', '=', 'i.klasifikasi_regulasi_id')
            ->leftJoin('inv_lokasi as lo', 'lo.id', '=', 'i.lokasi_id')
            ->leftJoin('stat_kejadian as s', 's.insiden_id', '=', 'i.id')
            ->whereNull('i.deleted_at')
            ->whereBetween('i.tanggal_kejadian', [$dari, $sampai.' 23:59:59'])
            ->orderByDesc('i.tanggal_kejadian')->orderByDesc('i.id')
            ->get([
                'i.id', 'i.no_insiden', 'i.judul', 'i.tanggal_kejadian', 'i.waktu_kejadian', 'i.company_id', 'i.status', 'i.pita_risiko',
                'i.level_investigasi', 'i.wajib_lapor_kait', 'i.tenggat_lapor', 'i.dilaporkan_kait_pada', 'i.lokasi_rinci',
                'i.k1_benar_terjadi', 'i.k2_mencederai_pekerja', 'i.k3_akibat_kegiatan', 'i.k4_jam_kerja', 'i.k5_wilayah_usaha',
                'j.kode as jenis', 'j.nama as jenis_nama', 'j.kelompok', 'kc.kode as cedera', 'kc.nama as cedera_nama',
                'kr.kode as regulasi', 'kr.nama as regulasi_nama', 'lo.nama as lokasi', 'lo.area as lokasi_area',
                's.id as kejadian_id', 's.kategori as kategori_tetap', 's.hipo', 's.perusahaan as s_perusahaan', 's.area as s_area',
                's.lat', 's.lng', 's.biaya_langsung', 's.biaya_tidak_langsung', 's.diverifikasi_pada',
            ])
            ->map(function ($r) use ($korban) {
                $kb = $korban->get((int) $r->id, collect());
                $r->kt = Regulasi::kecelakaanTambang((bool) $r->k1_benar_terjadi, (bool) $r->k2_mencederai_pekerja,
                    (bool) $r->k3_akibat_kegiatan, (bool) $r->k4_jam_kerja, (bool) $r->k5_wilayah_usaha);
                $r->korban = $kb;
                $r->kategori = $r->kategori_tetap ?: self::kategori($r, $kb);
                $r->tanggal = substr((string) $r->tanggal_kejadian, 0, 10);
                $r->perusahaan = $this->l->namaEfektif($r->s_perusahaan ?: $kb->first()?->perusahaan, $r->company_id);

                return $r;
            });
    }

    /** Tingkat piramida sebuah insiden yang belum diverifikasi manual. */
    public static function kategori(object $i, Collection $korban): string
    {
        if ($i->kt) {
            foreach ([Regulasi::MATI, Regulasi::BERAT, Regulasi::RINGAN] as $k) {
                if ($korban->contains('keparahan', $k)) return $k;
            }
        }
        if ($i->regulasi === 'kejadian_berbahaya') return 'berbahaya';
        if ($korban->isNotEmpty()) return 'fa_mti';
        if ($i->cedera === 'near_miss' || $i->jenis === 'nyaris') return 'nyaris';
        if ($i->kelompok === 'property') return 'kerusakan';

        return 'lainnya';
    }

    /* ═══════════ kesehatan ═══════════ */

    /** Absensi sakit penyakit (bukan kecelakaan) yang beririsan dengan rentang. */
    private function absen(string $dari, string $sampai): Collection
    {
        return $this->l->tabel('stat_absen_sakit', 'a')
            ->where('a.asal', AbsenSakit::PENYAKIT)
            ->where('a.mulai', '<=', $sampai.' 23:59:59')->where('a.selesai', '>=', $dari)
            ->get(['a.id', 'a.spell_id', 'a.nrp', 'a.mulai', 'a.selesai', 'a.perusahaan', 'a.company_id', 'a.golongan_icd']);
    }

    /** Rekam MCU sampai tanggal itu — terbaru per NRP. */
    private function mcuTerakhir(string $sampai): Collection
    {
        return $this->l->tabel('stat_mcu', 'm')
            ->where('m.tanggal', '<=', $sampai.' 23:59:59')
            ->orderBy('m.tanggal')->orderBy('m.id')
            ->get(['m.nrp', 'm.hasil', 'm.tanggal', 'm.berlaku_sampai', 'm.perusahaan', 'm.company_id'])
            ->keyBy(fn ($m) => mb_strtoupper(trim((string) $m->nrp)));
    }

    /* ═══════════ ringkasan bulanan ═══════════ */

    /** Ringkasan satu bulan. */
    public function bulan(string $ym, bool $abaikanPotret = false): array
    {
        return $this->rentang($ym, $ym, $abaikanPotret)[$ym];
    }

    /**
     * Ringkasan per bulan dari $dariYm sampai $sampaiYm.
     *
     * @return array<string, array<string, mixed>>
     */
    public function rentang(string $dariYm, string $sampaiYm, bool $abaikanPotret = false): array
    {
        [$awal] = Regulasi::bulan($dariYm);
        [, $akhir] = Regulasi::bulan($sampaiYm);

        $bulan = [];
        for ($b = $awal; $b->lessThanOrEqualTo($akhir); $b = $b->addMonth()) $bulan[] = $b->format('Y-m');

        $potret = $abaikanPotret ? [] : $this->potret($bulan);
        $hitung = array_values(array_diff($bulan, array_keys($potret)));
        $hasil = $hitung ? $this->hitung($hitung) : [];
        foreach ($potret as $ym => $p) $hasil[$ym] = ['dikunci' => true] + $p;
        ksort($hasil);

        return $hasil;
    }

    /** @return array<string, array> potret bulan yang dikunci keras (hanya lingkup satu perusahaan). */
    private function potret(array $bulan): array
    {
        if (!$this->l->pusat) return [];

        return Periode::withoutGlobalScopes()->where('company_id', $this->l->pusat)->whereIn('bulan', $bulan)
            ->where('kunci', Periode::KERAS)->whereNotNull('potret')->get()
            ->mapWithKeys(fn (Periode $p) => [$p->bulan => $p->potret])->all();
    }

    /** @return array<string, array<string, mixed>> */
    private function hitung(array $bulan): array
    {
        [$dari] = Regulasi::bulan($bulan[0]);
        [, $sampai] = Regulasi::bulan(end($bulan));
        $d = $dari->toDateString();
        $s = $sampai->toDateString();

        $mp = $this->manpower($d, $s);
        $korban = $this->korban($s);
        $insiden = $this->insiden($d, $s);
        $absen = $this->absen($d, $s);
        $pak = $this->l->tabel('stat_pak', 'p')->where('p.status', '!=', 'bukan_pak')->whereBetween('p.tanggal', [$d, $s.' 23:59:59'])->pluck('p.tanggal');
        $kaptk = $this->l->tabel('stat_kaptk', 'k')->whereBetween('k.waktu', [$d.' 00:00:00', $s.' 23:59:59'])->pluck('k.waktu');

        $hasil = [];
        foreach ($bulan as $ym) {
            [$a, $z] = Regulasi::bulan($ym);
            $mpB = $mp->filter(fn ($r) => str_starts_with($r->tanggal, $ym));
            $jam = round($mpB->sum('jam'), 2);
            $pekerja = self::rataHadir($mpB);

            /* ── keselamatan ── */
            $kasusAll = $korban->filter(fn ($k) => self::kasus($k));
            $kasusB = $kasusAll->where('bulan', $ym);
            $kasus = [
                'ringan' => $kasusB->where('keparahan', Regulasi::RINGAN)->count(),
                'berat' => $kasusB->where('keparahan', Regulasi::BERAT)->count(),
                'mati' => $kasusB->where('keparahan', Regulasi::MATI)->count(),
            ];
            $hariAktual = (int) $kasusAll->sum(fn ($k) => $k->per_bulan[$ym] ?? 0);
            $carry = (int) $kasusAll->filter(fn ($k) => $k->bulan < $ym)->sum(fn ($k) => $k->per_bulan[$ym] ?? 0);
            $beban = (int) $kasusB->sum('beban');
            $jumlahKasus = array_sum($kasus);

            /* ── per perusahaan ── */
            $nama = $mpB->pluck('perusahaan')->merge($kasusAll->filter(fn ($k) => isset($k->per_bulan[$ym]) || $k->bulan === $ym)->pluck('perusahaan'))
                ->unique()->sort()->values();
            $per = [];
            foreach ($nama as $n) {
                $mpP = $mpB->where('perusahaan', $n);
                $kP = $kasusAll->where('perusahaan', $n);
                $jP = round($mpP->sum('jam'), 2);
                $kasusP = $kP->where('bulan', $ym)->count();
                $hariP = (int) $kP->sum(fn ($k) => $k->per_bulan[$ym] ?? 0) + (int) $kP->where('bulan', $ym)->sum('beban');
                $per[$n] = ['jam' => $jP, 'pekerja' => self::rataHadir($mpP), 'kasus' => $kasusP, 'hari' => $hariP,
                    'fr' => Regulasi::fr($kasusP, $jP), 'sr' => Regulasi::sr($hariP, $jP)];
            }

            /* ── kesehatan ── */
            $absB = $absen->filter(fn ($r) => substr((string) $r->mulai, 0, 10) <= $z->toDateString() && substr((string) $r->selesai, 0, 10) >= $a->toDateString());
            $hariSakit = (int) $absB->sum(fn ($r) => self::irisan($r->mulai, $r->selesai, $a, $z));
            $sakit = $absB->pluck('nrp')->map(fn ($v) => mb_strtoupper(trim((string) $v)))->unique()->count();
            $spell = $absB->map(fn ($r) => $r->spell_id ? 's'.$r->spell_id : 'a'.$r->id)->unique()->count();
            $mcu = $this->mcuTerakhir($z->toDateString());
            $layak = $mcu->filter(fn ($m) => Regulasi::layak($m->hasil)
                && ($m->berlaku_sampai ? substr((string) $m->berlaku_sampai, 0, 10) >= $z->toDateString()
                    : CarbonImmutable::parse($m->tanggal)->addYear()->greaterThanOrEqualTo($z)))->count();
            $tenaga = max($pekerja, $mcu->count());
            $pakB = $pak->filter(fn ($t) => str_starts_with((string) $t, $ym))->count();

            /* ── piramida ── */
            $insB = $insiden->filter(fn ($i) => str_starts_with($i->tanggal, $ym));
            $piramida = array_fill_keys(array_keys(self::KATEGORI), 0);
            foreach ($insB as $i) $piramida[$i->kategori] = ($piramida[$i->kategori] ?? 0) + 1;

            $hasil[$ym] = [
                'dikunci' => false,
                'jam' => $jam, 'pekerja' => $pekerja, 'hari_lapor' => $mpB->pluck('tanggal')->unique()->count(),
                'kasus' => $kasus, 'jumlah_kasus' => $jumlahKasus,
                'hari_aktual' => $hariAktual, 'carry_over' => $carry, 'beban' => $beban, 'hari_sr' => $hariAktual + $beban,
                'fr' => Regulasi::fr($jumlahKasus, $jam), 'sr' => Regulasi::sr($hariAktual + $beban, $jam),
                'insiden' => $insB->count(), 'kt' => $insB->where('kt', true)->count(), 'hipo' => $insB->filter(fn ($i) => (bool) $i->hipo)->count(),
                'piramida' => $piramida,
                'biaya' => round((float) $insB->sum(fn ($i) => (float) $i->biaya_langsung + (float) $i->biaya_tidak_langsung), 2),
                'per_perusahaan' => $per,
                'kesehatan' => [
                    'tenaga' => $tenaga, 'layak' => min($layak, $tenaga), 'sakit' => $sakit, 'hari_sakit' => $hariSakit, 'spell' => $spell,
                    'pak' => $pakB, 'kaptk' => $kaptk->filter(fn ($t) => str_starts_with((string) $t, $ym))->count(),
                    'rasio_kelayakan' => min(100, Regulasi::rasioKelayakan($layak, $tenaga)),
                    'cmr' => Regulasi::cmr($sakit, $tenaga), 'mfr' => Regulasi::mfr($sakit, $jam),
                    'ssr' => Regulasi::ssr($hariSakit, $spell), 'asr' => Regulasi::asr($hariSakit, $jam),
                    'fr_pak' => Regulasi::frPak($pakB, $tenaga),
                ],
            ];
        }

        return $hasil;
    }

    /** Hari kalender irisan [mulai, selesai] dengan [a, z], inklusif. */
    private static function irisan(mixed $mulai, mixed $selesai, CarbonImmutable $a, CarbonImmutable $z): int
    {
        $m = CarbonImmutable::parse(substr((string) $mulai, 0, 10));
        $s = CarbonImmutable::parse(substr((string) $selesai, 0, 10));
        $m = $m->lessThan($a) ? $a : $m;
        $s = $s->greaterThan($z) ? $z : $s;

        return $s->lessThan($m) ? 0 : (int) $m->diffInDays($s) + 1;
    }

    /**
     * Jumlah beberapa bulan: jam, kasus, dan hari dijumlah, FR/SR dihitung
     * ulang dari jumlahnya; indikator kesehatan dari jumlah sakit, spell,
     * dan hari, dengan tenaga kerja rata-rata bulanan.
     */
    public static function akumulasi(array $bulanan): array
    {
        $jam = 0.0; $kasus = ['ringan' => 0, 'berat' => 0, 'mati' => 0]; $hari = 0; $carry = 0; $beban = 0;
        $sakit = 0; $hariSakit = 0; $spell = 0; $pak = 0; $kaptk = 0; $tenaga = []; $layak = 0; $insiden = 0; $biaya = 0.0;
        $piramida = array_fill_keys(array_keys(self::KATEGORI), 0);

        foreach ($bulanan as $b) {
            $jam += $b['jam'];
            foreach ($kasus as $k => $_) $kasus[$k] += $b['kasus'][$k] ?? 0;
            $hari += $b['hari_aktual']; $carry += $b['carry_over']; $beban += $b['beban'];
            $sakit += $b['kesehatan']['sakit']; $hariSakit += $b['kesehatan']['hari_sakit']; $spell += $b['kesehatan']['spell'];
            $pak += $b['kesehatan']['pak']; $kaptk += $b['kesehatan']['kaptk'];
            if ($b['kesehatan']['tenaga'] > 0) $tenaga[] = $b['kesehatan']['tenaga'];
            $layak = $b['kesehatan']['layak'];
            $insiden += $b['insiden']; $biaya += $b['biaya'] ?? 0;
            foreach ($b['piramida'] as $k => $v) $piramida[$k] = ($piramida[$k] ?? 0) + $v;
        }

        $tk = $tenaga ? (int) round(array_sum($tenaga) / count($tenaga)) : 0;
        $jumlah = array_sum($kasus);
        $tenagaAkhir = $tenaga ? end($tenaga) : 0;

        return [
            'jam' => round($jam, 2), 'kasus' => $kasus, 'jumlah_kasus' => $jumlah, 'hari_aktual' => $hari, 'carry_over' => $carry,
            'beban' => $beban, 'hari_sr' => $hari + $beban,
            'fr' => Regulasi::fr($jumlah, $jam), 'sr' => Regulasi::sr($hari + $beban, $jam),
            'insiden' => $insiden, 'biaya' => round($biaya, 2), 'piramida' => $piramida,
            'kesehatan' => [
                'tenaga' => $tk, 'layak' => $layak, 'sakit' => $sakit, 'hari_sakit' => $hariSakit, 'spell' => $spell, 'pak' => $pak, 'kaptk' => $kaptk,
                'rasio_kelayakan' => min(100, Regulasi::rasioKelayakan($layak, $tenagaAkhir)),
                'cmr' => Regulasi::cmr($sakit, $tk), 'mfr' => Regulasi::mfr($sakit, $jam),
                'ssr' => Regulasi::ssr($hariSakit, $spell), 'asr' => Regulasi::asr($hariSakit, $jam), 'fr_pak' => Regulasi::frPak($pak, $tk),
            ],
        ];
    }

    /**
     * Hari dan jam kerja aman sejak kasus kecelakaan tambang terakhir.
     *
     * @return array{tanggal: ?string, hari: ?int, jam: float}
     */
    public function aman(): array
    {
        $hariIni = \App\Support\Waktu::kini()->toDateString();
        $terakhir = $this->korban($hariIni)->filter(fn ($k) => self::kasus($k))->max('tanggal');
        $dari = $terakhir ? CarbonImmutable::parse($terakhir)->addDay()->toDateString() : CarbonImmutable::parse($hariIni)->startOfYear()->toDateString();

        return [
            'tanggal' => $terakhir,
            'hari' => $terakhir ? (int) CarbonImmutable::parse($terakhir)->diffInDays(CarbonImmutable::parse($hariIni)) : null,
            'jam' => round((float) $this->manpower($dari, $hariIni)->sum('jam'), 2),
            'sejak' => $dari,
        ];
    }

    /* ═══════════ CAPA & akar masalah ═══════════ */

    /** Tindakan perbaikan (CAPA) dari investigasi dalam lingkup. */
    public function capa(): Collection
    {
        if ($this->capa) return $this->capa;

        $hariIni = \App\Support\Waktu::kini()->toDateString();
        $perusahaan = $this->l->tabel('inv_insiden', 'i')
            ->join('inv_insiden_orang as o', 'o.insiden_id', '=', 'i.id')
            ->whereNotNull('o.perusahaan')->where('o.perusahaan', '!=', '')
            ->distinct()->get(['i.id', 'o.perusahaan'])
            ->groupBy('id')->map(fn ($g) => $g->pluck('perusahaan')->map(fn ($p) => trim($p))->unique()->values()->all());

        return $this->capa = $this->l->tabel('inv_insiden', 'i')
            ->join('inv_investigasi as v', 'v.insiden_id', '=', 'i.id')
            ->join('inv_temuan as t', 't.investigasi_id', '=', 'v.id')
            ->join('inv_tindakan as d', 'd.temuan_id', '=', 't.id')
            ->leftJoin('inv_hierarki_kendali as h', 'h.id', '=', 'd.hierarki_id')
            ->whereNull('i.deleted_at')
            ->orderBy('d.tenggat')
            ->get([
                'd.id', 'd.no_tindakan', 'd.uraian', 'd.pic_nama', 'd.tenggat', 'd.status', 'd.selesai_pada', 'd.efektif',
                't.tingkat', 'h.nama as hierarki', 'h.tingkat as hierarki_tingkat',
                'i.id as insiden_id', 'i.no_insiden', 'i.company_id', 'i.pita_risiko', 'v.id as investigasi_id', 'v.no_investigasi',
            ])
            ->map(function ($d) use ($perusahaan, $hariIni) {
                $tenggat = $d->tenggat ? substr((string) $d->tenggat, 0, 10) : null;
                $selesai = in_array($d->status, self::CAPA_SELESAI, true);
                $tglSelesai = $d->selesai_pada ? substr((string) $d->selesai_pada, 0, 10) : null;
                $d->kritis = $d->tingkat === 'tinggi' || $d->pita_risiko === 'kritis';
                $d->selesai = $selesai;
                $d->terlambat = $tenggat !== null && (($selesai && $tglSelesai && $tglSelesai > $tenggat) || (!$selesai && $tenggat < $hariIni));
                $d->lewat_hari = (!$selesai && $tenggat && $tenggat < $hariIni)
                    ? (int) CarbonImmutable::parse($tenggat)->diffInDays(CarbonImmutable::parse($hariIni)) : 0;
                // Perusahaan sebuah CAPA: perusahaan para korbannya, ditambah akun IUJP bila insidennya milik anak perusahaan.
                $nama = $perusahaan[$d->insiden_id] ?? [];
                if ($this->l->pusat && (int) $d->company_id !== $this->l->pusat) $nama[] = $this->l->namaAkun()[(int) $d->company_id] ?? null;
                $d->perusahaan = array_values(array_unique(array_filter($nama)));

                return $d;
            });
    }

    /**
     * Pareto penyebab dari analisis SCAT/ICAM dan akar masalah bertaksonomi,
     * untuk insiden dalam rentang.
     *
     * @return Collection<int, object{metode: string, kategori: ?string, kode: string, label: string, insiden: int}>
     */
    public function pareto(string $dari, string $sampai): Collection
    {
        $pilihan = $this->l->tabel('inv_insiden', 'i')
            ->join('inv_investigasi as v', 'v.insiden_id', '=', 'i.id')
            ->join('inv_analisis as a', 'a.investigasi_id', '=', 'v.id')
            ->join('inv_scat_pilihan as p', 'p.analisis_id', '=', 'a.id')
            ->join('inv_taksonomi as t', 't.id', '=', 'p.taksonomi_id')
            ->whereNull('i.deleted_at')->whereBetween('i.tanggal_kejadian', [$dari, $sampai.' 23:59:59'])
            ->get(['t.metode', 't.kategori', 't.kode', 't.label', 'i.id as insiden']);

        $akar = $this->l->tabel('inv_insiden', 'i')
            ->join('inv_investigasi as v', 'v.insiden_id', '=', 'i.id')
            ->join('inv_akar_masalah as r', 'r.investigasi_id', '=', 'v.id')
            ->join('inv_taksonomi as t', 't.id', '=', 'r.taksonomi_id')
            ->whereNull('i.deleted_at')->whereBetween('i.tanggal_kejadian', [$dari, $sampai.' 23:59:59'])
            ->get(['t.metode', 't.kategori', 't.kode', 't.label', 'i.id as insiden']);

        return $pilihan->merge($akar)
            ->groupBy(fn ($r) => $r->metode.'|'.$r->kode)
            ->map(fn ($g) => (object) [
                'metode' => $g->first()->metode, 'kategori' => $g->first()->kategori, 'kode' => $g->first()->kode,
                'label' => $g->first()->label, 'insiden' => $g->pluck('insiden')->unique()->count(),
            ])
            ->sortByDesc('insiden')->values();
    }
}
