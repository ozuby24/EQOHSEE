<?php

namespace App\Support;

use App\Models\Mohis as M;
use App\Models\Statistik\{Mcu as StatMcu, Pak as StatPak, Periode as StatPeriode};
use App\Models\User;
use App\Support\Mohis\{Impor as MhImpor, Klinis as MhKlinis, Konfigurasi as MhKonfigurasi, Observasi as MhObs, Penilai as MhPenilai, Prioritas as MhPrioritas, Rahma as MhRahma, Sinkron as MhSinkron};
use App\Support\Statistik\Mesin as StatMesin;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Json;
use Illuminate\Support\Facades\DB;

/**
 * Data contoh MOHIS — kesehatan kerja tambang.
 *
 * Lima puluh dua pekerja rekaan di enam departemen (setiap departemen
 * aktif lima orang atau lebih, supaya dasbor agregat tidak tersupresi),
 * satu sampai tiga MCU per orang. Seluruh nilainya melewati jalur yang
 * sama dengan input di layar: Observasi::baku untuk nilai baku,
 * Penilai::hitung untuk skor dan antrean ber-SLA, Impor untuk MCU
 * kontraktor yang datang sebagai CSV, Sinkron untuk Rekam MCU dan
 * register PAK OHSEC Statistik. Tidak ada skor yang ditulis tangan.
 *
 * Nilai klinisnya dibangkitkan pembangkit acak LOKAL berbenih urutan
 * pekerja — bukan mt_rand global — jadi dua pemuatan menghasilkan data
 * yang persis sama, dan modul lain tidak ikut bergeser urutannya.
 *
 * Kasus yang sengaja ada supaya setiap layar punya sesuatu untuk
 * diperlihatkan: STS audiometri OSHA, peringatan dini NIOSH, notch
 * 4 kHz, obstruksi sedang dan ringan, penurunan FEV1 ≥ 15 % dari
 * baseline, uji bermutu D, audiometer tanpa kalibrasi, OSA pada
 * operator safety-critical, kantuk berat yang baru masuk antrean,
 * hipertensi berat dengan amandemen kelayakan, DM dengan uACR A2, PGK
 * G3a·A2 yang tindak lanjutnya lewat SLA, FIB-4 tinggi, IMT di atas
 * kohort studi, HDL yang belum masuk, peserta magang di bawah rentang
 * usia RAHMA, koreksi observasi salah ketik, lima kasus PAK di berbagai
 * langkah, MCU yang lewat jatuh tempo dan yang segera jatuh tempo.
 *
 * Nilai acak berbenih urutan pekerja dan urutan MCU-nya, bukan
 * tanggal: tanggal MCU bergeser mengikuti hari pemuatan, isinya tidak.
 *
 * Dimuat dua tahap mengapit OHSEC Statistik (lihat DataContoh::isi):
 * keputusan yang ditandatangani sebelum periode Statistik dikunci
 * terkirim seperti aslinya; yang ditandatangani sesudahnya tertahan.
 *
 * Jejak audit dimulai saat MOHIS mulai dipakai — sebelas bulan lalu,
 * ketika setelan awal disimpan. Rekam MCU yang lebih tua adalah riwayat
 * yang dibawa masuk, tanpa jejak, persis seperti pada pemasangan nyata.
 *
 * Seluruh nama pekerja rekaan. Penanda tangan dan pelaku jejak audit
 * adalah akun perusahaan contoh itu sendiri — pemegang peran MOHIS bila
 * ada, selebihnya peninjau dan pengaju yang memuat data — persis seperti
 * alur aslinya mencatat nama akun yang menandatangani.
 */
trait ContohMohis
{
    /** Anak lebih dahulu — urutan yang sama dipakai URUTAN_HAPUS. */
    private const KELAS_MOHIS = [
        M\Jejak::class, M\TindakLanjut::class, M\Keputusan::class, M\Pak::class, M\Skor::class, M\Observasi::class,
        M\Pemeriksaan::class, M\Impor::class, M\Pajanan::class, M\Pekerja::class, M\Setelan::class,
    ];

    /** MCU berkala Hauling yang dikirim klinik mitra sebagai satu berkas CSV — hari yang lalu. */
    private const MH_HAULING = 170;

    private const MH_KLINIK = 'Klinik Site';
    private const MH_LAB_RUJUKAN = 'Laboratorium Rujukan Kota';
    private const MH_KLINIK_MITRA = 'Klinik Mitra MCU Kontraktor';

    /**
     * [departemen, site, SEG, pemberi kerja (-1 = pemegang IUP; selain itu
     *  indeks MITRA_STATISTIK), nomor kode pertama, rerata IMT, peluang
     *  merokok (laki-laki), sebaran aktivitas fisik]
     */
    private const DEPT_MOHIS = [
        ['Produksi', 'Pit Utara', 'Operator Alat Gali Pit', 0, 1101, 26.1, 0.44, ['RINGAN', 'RINGAN', 'TIDAK_ADA', 'SEDANG']],
        ['Hauling', 'Jalur Hauling', 'Operator Dump Truck', 1, 1201, 26.5, 0.42, ['RINGAN', 'TIDAK_ADA', 'SEDANG', 'RINGAN']],
        ['Pengolahan', 'Crushing Plant', 'Crusher & Conveyor', -1, 1301, 24.9, 0.45, ['SEDANG', 'RINGAN', 'RINGAN', 'TIDAK_ADA']],
        ['Pemeliharaan', 'Workshop Alat Berat', 'Mekanik Workshop', 2, 1401, 25.5, 0.5, ['SEDANG', 'RINGAN', 'SEDANG', 'TIDAK_ADA']],
        ['Geologi & Survei', 'Area Eksplorasi', 'Surveyor Lapangan', -1, 1501, 23.0, 0.2, ['SEDANG', 'BERAT', 'SEDANG', 'RINGAN']],
        ['Administrasi', 'Kantor Site', 'Staf Kantor', -1, 1601, 25.0, 0.18, ['RINGAN', 'TIDAK_ADA', 'RINGAN', 'SEDANG']],
    ];

    /**
     * Pekerja rekaan: [nama, jenis kelamin, usia, indeks departemen, jabatan,
     * safety-critical, masa kerja (tahun), opsi].
     *
     * opsi: kasus (temuan yang sengaja ada), jadwal (segera | lewat |
     * menunggu | baru | belum), akhir (hari sejak MCU terakhir — 0 berarti
     * hasilnya baru diinput beberapa jam lalu — atau 'keras'/'lunak' =
     * jatuh di bulan yang kelak dikunci Statistik), tugas (nasib tugas
     * MCU terakhir di antrean: terbuka | dijadwalkan | lewat = terbuka
     * melewati SLA), jenis (jenis MCU terakhir), status, seg, rokok.
     */
    private const PEKERJA_MOHIS = [
        /* Produksi */
        ['Ahmad Fauzan', 'L', 47, 0, 'Operator Excavator', true, 14, ['kasus' => 'notch', 'akhir' => 5, 'tugas' => 'terbuka']],
        ['Rudi Hartanto', 'L', 52, 0, 'Operator Bulldozer', true, 18, ['kasus' => 'osa', 'akhir' => 52]],
        ['Slamet Riyadi', 'L', 41, 0, 'Operator Grader', true, 9, ['kasus' => 'kantuk']],
        ['Teguh Wibowo', 'L', 36, 0, 'Operator Excavator', true, 7, ['jadwal' => 'segera']],
        ['Iwan Setiadi', 'L', 46, 0, 'Pengawas Produksi', false, 12, ['kasus' => 'hipertensi', 'akhir' => 75]],
        ['Yusuf Maulana', 'L', 33, 0, 'Operator Bulldozer', true, 5, []],
        ['Andika Wirawan', 'L', 29, 0, 'Operator Excavator', true, 4, ['kasus' => 'tidur', 'jadwal' => 'menunggu', 'akhir' => 0, 'tugas' => 'terbuka']],
        ['Rizal Effendi', 'L', 39, 0, 'Operator Grader', true, 8, ['kasus' => 'koreksi', 'akhir' => 24]],
        ['Samsul Bahri', 'L', 58, 0, 'Operator Excavator', true, 21, ['status' => 'Purna Kerja', 'akhir' => 60, 'jenis' => 'Purna Kerja']],
        ['Ilham Ramadhani', 'L', 31, 0, 'Operator Bulldozer', true, 4, ['jadwal' => 'lewat']],
        /* Hauling — MCU berkala kontraktornya datang sebagai satu berkas CSV klinik mitra */
        ['Taufan Ardiansyah', 'L', 38, 1, 'Operator Dump Truck', true, 9, ['kasus' => 'dm']],
        ['Doni Kusnadi', 'L', 42, 1, 'Operator Dump Truck', true, 11, ['kasus' => 'kacamata']],
        ['Heru Susanto', 'L', 49, 1, 'Operator Dump Truck', true, 15, ['kasus' => 'obesitas']],
        ['Desi Anggraini', 'P', 31, 1, 'Operator Dump Truck', true, 5, []],
        ['Lestari Wulandari', 'P', 27, 1, 'Operator Dump Truck', true, 3, []],
        ['Mulyadi', 'L', 45, 1, 'Operator Water Truck', true, 13, []],
        ['Sugeng Raharjo', 'L', 51, 1, 'Operator Dump Truck', true, 16, ['rokok' => 'AKTIF']],
        ['Asep Supriatna', 'L', 35, 1, 'Operator Dump Truck', true, 6, []],
        ['Darmawan Syah', 'L', 40, 1, 'Pengawas Hauling', false, 10, []],
        ['Fikri Alamsyah', 'L', 25, 1, 'Operator Dump Truck', true, 0, ['jadwal' => 'baru', 'akhir' => 9, 'jenis' => 'Pra Kerja']],
        ['Gunawan Saragih', 'L', 46, 1, 'Operator Dump Truck', true, 10, ['status' => 'Nonaktif']],
        /* Pengolahan */
        ['Ridwan Siregar', 'L', 49, 2, 'Operator Crusher', false, 15, ['kasus' => 'sts', 'akhir' => 150]],
        ['Marthen Tanggu', 'L', 44, 2, 'Teknisi Conveyor', false, 10, ['kasus' => 'obstruksi', 'rokok' => 'AKTIF']],
        ['Yohanes Lado', 'L', 37, 2, 'Operator Wheel Loader', true, 8, ['kasus' => 'fev1', 'rokok' => 'AKTIF', 'akhir' => 12, 'tugas' => 'dijadwalkan']],
        ['Ketut Ardana', 'L', 33, 2, 'Helper Plant', false, 4, []],
        ['Made Suarjana', 'L', 52, 2, 'Supervisor Plant', false, 19, ['kasus' => 'silika', 'akhir' => 40]],
        ['Fransiskus Bere', 'L', 29, 2, 'Helper Plant', false, 3, ['kasus' => 'mutu']],
        ['La Ode Hamzah', 'L', 41, 2, 'Operator Crusher', false, 9, ['jadwal' => 'lewat']],
        ['Akbar Tahir', 'L', 35, 2, 'Teknisi Conveyor', false, 6, ['kasus' => 'debu', 'jadwal' => 'menunggu', 'akhir' => 2, 'tugas' => 'terbuka']],
        /* Pemeliharaan — laboratorium rujukannya melapor dalam mmol/L dan µmol/L */
        ['Syahrial Nasution', 'L', 43, 3, 'Mekanik Alat Berat', false, 12, ['kasus' => 'niosh', 'akhir' => 33]],
        ['Erwin Panjaitan', 'L', 38, 3, 'Welder', false, 9, ['kasus' => 'punggung']],
        ['Novri Sitompul', 'L', 34, 3, 'Mekanik Ban', false, 6, ['kasus' => 'dermatitis']],
        ['Rian Pasaribu', 'L', 47, 3, 'Operator Crane', true, 14, ['kasus' => 'unfit', 'akhir' => 110]],
        ['Edi Suhendra', 'L', 55, 3, 'Kepala Workshop', false, 22, ['kasus' => 'ginjal', 'akhir' => 13, 'tugas' => 'lewat']],
        ['Wawan Kurniadi', 'L', 30, 3, 'Mekanik Alat Berat', false, 4, ['kasus' => 'kalibrasi']],
        ['Rohmat Basuki', 'L', 50, 3, 'Teknisi Listrik', false, 17, ['kasus' => 'hati', 'akhir' => 6, 'tugas' => 'dijadwalkan']],
        ['Zulkifli Nasir', 'L', 36, 3, 'Welder', false, 7, ['jadwal' => 'segera']],
        ['Hamdan Lubis', 'L', 40, 3, 'Mekanik Alat Berat', false, 8, ['kasus' => 'hernia', 'akhir' => 21]],
        /* Geologi & Survei — hasil MCU klinik rujukan sudah diunggah, menunggu diterapkan */
        ['Bayu Anggara', 'L', 32, 4, 'Geolog', false, 6, ['jadwal' => 'segera']],
        ['Galih Permana', 'L', 28, 4, 'Surveyor', false, 3, ['jadwal' => 'segera']],
        ['Maya Sari Lubis', 'P', 30, 4, 'Geolog', false, 5, ['jadwal' => 'segera']],
        ['Kevin Tanoto', 'L', 35, 4, 'Sampler', false, 7, ['jadwal' => 'segera']],
        ['Nur Aisyah Putri', 'P', 27, 4, 'Surveyor', false, 3, ['jadwal' => 'segera']],
        ['Rendy Firmanto', 'L', 41, 4, 'Kepala Survei', false, 13, ['jadwal' => 'lewat']],
        /* Administrasi */
        ['Fitriani Hasibuan', 'P', 38, 5, 'Staf HR', false, 10, []],
        ['Yuni Kartika', 'P', 34, 5, 'Staf Keuangan', false, 8, []],
        ['Intan Permatasari', 'P', 29, 5, 'Admin Logistik', false, 4, []],
        ['Dian Paramita', 'P', 45, 5, 'Kepala Administrasi', false, 16, ['kasus' => 'hdl']],
        ['Fadli Rahmansyah', 'L', 36, 5, 'Staf K3', false, 7, ['akhir' => 'lunak']],
        ['Abdul Gafur', 'L', 48, 5, 'Staf Pengadaan', false, 14, ['kasus' => 'jantung', 'akhir' => 'keras']],
        ['Imam Wahyudi', 'L', 22, 5, 'Staf Magang', false, 0, ['kasus' => 'muda', 'seg' => '', 'akhir' => 95, 'jenis' => 'Pra Kerja']],
        ['Hendro Wicaksono', 'L', 31, 5, 'Staf IT', false, 5, ['jadwal' => 'belum']],
    ];

    /**
     * Pengukuran pajanan per SEG: [indeks departemen, agen, satuan, NAB,
     * nilai terakhir, selisih per tahun ke belakang (+ = dulu lebih tinggi),
     * lokasi, metode, desimal]. Diukur tiap tiga bulan selama 33 bulan.
     */
    private const PAJANAN_MOHIS = [
        [0, 'Bising', 'dBA', 85, 87.6, 1.1, 'Kabin excavator 200 t, Pit Utara', 'Dosimeter bising personal, 8 jam', 1],
        [0, 'Getaran seluruh tubuh', 'm/s²', 0.5, 0.56, 0.05, 'Kursi operator bulldozer', 'Akselerometer kursi (ISO 2631-1)', 2],
        [0, 'Debu respirabel', 'mg/m³', 3, 1.22, 0.12, 'Zona pemuatan Pit Utara', 'Gravimetri, siklon respirabel (NIOSH 0600)', 2],
        [1, 'Bising', 'dBA', 85, 85.4, 0.5, 'Kabin dump truck 100 t, rute KM 12', 'Dosimeter bising personal, 8 jam', 1],
        [1, 'Debu respirabel', 'mg/m³', 3, 1.74, 0.16, 'Jalan hauling KM 8–14', 'Gravimetri, siklon respirabel (NIOSH 0600)', 2],
        [1, 'Getaran seluruh tubuh', 'm/s²', 0.5, 0.47, 0.03, 'Kursi operator dump truck', 'Akselerometer kursi (ISO 2631-1)', 2],
        [2, 'Bising', 'dBA', 85, 94.2, 0.5, 'Area primary crusher', 'Dosimeter bising personal, 8 jam', 1],
        [2, 'Debu respirabel', 'mg/m³', 3, 2.71, 0.28, 'Transfer point conveyor', 'Gravimetri, siklon respirabel (NIOSH 0600)', 2],
        [2, 'Silika kristalin', 'mg/m³', 0.025, 0.021, 0.005, 'Transfer point conveyor', 'Difraksi sinar-X (NIOSH 7500)', 3],
        [3, 'Bising', 'dBA', 85, 86.8, 0.4, 'Bay overhaul workshop', 'Dosimeter bising personal, 8 jam', 1],
        [3, 'Getaran lengan-tangan', 'm/s²', 4, 3.3, 0.22, 'Impact wrench bay ban', 'Akselerometer tangan (ISO 5349-1), 6 jam', 2],
        [3, 'Kimia', 'ppm', 20, 11.2, 2.0, 'Area pencucian komponen (toluena)', 'Tabung sorben, GC (NIOSH 1501)', 1],
        [4, 'Iklim kerja (ISBB)', '°C', 28, 28.3, 0.0, 'Lintasan survei terbuka', 'Heat stress monitor ISBB, beban kerja sedang', 1],
        [5, 'Ergonomi', 'skor', 5, 3.9, 0.55, 'Ruang administrasi lantai 1', 'Rapid Office Strain Assessment (ROSA)', 0],
        [5, 'Bising', 'dBA', 85, 56.4, 0.0, 'Ruang administrasi lantai 1', 'Sound level meter, 1 jam', 1],
    ];

    /**
     * Audiogram kasus, [MCU tertua, tengah, terakhir] × telinga × frekuensi
     * (dB HL). Ditulis tangan supaya temuannya pasti: notch tanpa STS
     * maupun pergeseran NIOSH, dan STS OSHA bilateral dominan kanan.
     */
    private const AUDIO_KASUS = [
        'notch' => [
            ['K' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 20, 4000 => 25, 6000 => 25, 8000 => 20], 'L' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 15, 4000 => 20, 6000 => 20, 8000 => 15]],
            ['K' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 20, 4000 => 25, 6000 => 25, 8000 => 20], 'L' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 20, 4000 => 20, 6000 => 20, 8000 => 15]],
            ['K' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 25, 4000 => 35, 6000 => 30, 8000 => 20], 'L' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 20, 4000 => 25, 6000 => 25, 8000 => 20]],
        ],
        'sts' => [
            ['K' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 20, 4000 => 25, 6000 => 30, 8000 => 25], 'L' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 20, 4000 => 25, 6000 => 25, 8000 => 20]],
            ['K' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 25, 4000 => 30, 6000 => 30, 8000 => 25], 'L' => [500 => 10, 1000 => 10, 2000 => 15, 3000 => 20, 4000 => 25, 6000 => 25, 8000 => 20]],
            ['K' => [500 => 10, 1000 => 10, 2000 => 25, 3000 => 35, 4000 => 45, 6000 => 45, 8000 => 35], 'L' => [500 => 10, 1000 => 10, 2000 => 25, 3000 => 30, 4000 => 40, 6000 => 35, 8000 => 30]],
        ],
    ];

    /* ── keadaan pemuatan (awalan mh, supaya tidak bertabrakan dengan trait lain) ── */
    private int $mhBenih = 1;
    private ?CarbonImmutable $mhKini = null;
    private ?CarbonImmutable $mhHari = null;
    /** Saat MOHIS mulai dipakai: setelan awal disimpan. Jejak audit dimulai di sini. */
    private ?CarbonImmutable $mhMulai = null;
    private bool $mhTahapB = false;
    /** @var array<string, ?User> */
    private array $mhOrang = [];
    /** @var array<string, CarbonImmutable> bulan => saat dikunci Statistik (UTC) */
    private array $mhKunci = [];
    /** @var array<int, list<array>> indeks pekerja => jadwal MCU, tertua dahulu */
    private array $mhJadwalan = [];
    /** @var array<int, array> indeks pekerja => profil klinis tetap */
    private array $mhProfilan = [];
    /** @var list<array> kejadian jejak audit, ditulis sekaligus di akhir dengan rantai hash utuh */
    private array $mhJejak = [];
    /** @var list<array{0: CarbonImmutable, 1: int, 2: \Closure}> tanda tangan & penetapan sesudah periode Statistik dikunci */
    private array $mhTunda = [];

    /* ═══════════ tahap 1: sebelum periode Statistik dikunci ═══════════ */

    private function mohis(): int
    {
        $awal = $this->hitungMilikMohis();

        $this->mhKini = CarbonImmutable::instance(Waktu::kini())->second(0);
        $this->mhHari = $this->mhKini->startOfDay();
        $this->mhMulai = $this->mhPada($this->mhHari->subMonthsNoOverflow(11), 9, 0);
        $this->mhTahapB = false;
        $this->mhJejak = [];
        $this->mhTunda = [];
        $this->mhProfilan = [];
        $this->mhKunci = $this->mhKunciStatistik();
        $this->mhSiapkanOrang();

        $this->mhSetelan();
        $this->mhJadwalan = $this->mhJadwal();
        $pekerja = $this->mhPekerja();
        $ukur = $this->mhPajanan();

        // Pemeriksaan manual, tertua dahulu per pekerja: baseline audiogram & FEV1 harus sudah ada.
        $periksa = [];
        foreach ($this->mhJadwalan as $i => $daftar) {
            foreach ($daftar as $j) {
                if (!$j['impor']) $periksa[$i][] = $this->mhPeriksa($i, $pekerja[$i], $j);
            }
        }
        $this->mhKoreksi($periksa);
        foreach ($this->mhImporHauling($pekerja) as $i => $m) $periksa[$i][] = $m;
        $this->mhImporLain($pekerja);
        foreach ($periksa as &$daftar) {
            usort($daftar, fn ($a, $b) => [$a->tanggal->toDateString(), $a->id] <=> [$b->tanggal->toDateString(), $b->id]);
        }
        unset($daftar);

        $this->mhTugas($periksa);
        $this->mhKelayakan($pekerja, $periksa);
        $this->mhKasusPak($pekerja, $periksa, $ukur);
        $this->mhAktivitas($pekerja, $periksa);

        return $this->hitungMilikMohis() - $awal;
    }

    /* ═══════════ tahap 2: sesudah OHSEC Statistik mengunci periodenya ═══════════ */

    private function mohisSesudahKunci(): int
    {
        if ($this->mhKini === null) return 0;
        $awal = $this->hitungMilikMohis();

        $this->mhTahapB = true;
        usort($this->mhTunda, fn ($a, $b) => [$a[0]->getTimestamp(), $a[1]] <=> [$b[0]->getTimestamp(), $b[1]]);
        foreach ($this->mhTunda as [, , $kerja]) $kerja();
        $this->mhTunda = [];
        $this->mhTulisJejak();

        return $this->hitungMilikMohis() - $awal;
    }

    /** Baris milik perusahaan contoh di tabel MOHIS, ditambah Rekam MCU & register PAK yang diisi Sinkron. */
    private function hitungMilikMohis(): int
    {
        $n = 0;
        foreach ([...self::KELAS_MOHIS, StatMcu::class, StatPak::class] as $k) {
            $n += $k::withoutGlobalScopes()->where('company_id', $this->c->id)->count();
        }

        return $n;
    }

    /**
     * Buang data MOHIS perusahaan contoh ini SAJA, untuk DataContoh::muatMohis.
     *
     * Yang dibuang: seluruh tabel MOHIS milik perusahaan itu (anak lebih
     * dulu; penunjuk ke dirinya sendiri bersifat SET NULL), lalu Rekam
     * MCU dan register PAK OHSEC Statistik yang DIKIRIM MOHIS, dikenali
     * dari asal_ref berawalan "mohis:". Baris Statistik yang dimuat data
     * contoh Statistik sendiri tidak tersentuh.
     */
    private function bersihkanMohis(): int
    {
        $n = 0;
        foreach ([StatMcu::class, StatPak::class] as $k) {
            $n += $k::withoutGlobalScopes()->where('company_id', $this->c->id)->where('asal_ref', 'like', 'mohis:%')->delete();
        }
        foreach (self::KELAS_MOHIS as $k) {
            $n += $k::withoutGlobalScopes()->where('company_id', $this->c->id)->delete();
        }

        return $n;
    }

    /**
     * Jalankan tahap 1 MOHIS seolah periode Statistik perusahaan ini
     * belum dikunci, untuk DataContoh::muatMohis.
     *
     * Pemuatan penuh mengerjakan tahap 1 SEBELUM OHSEC Statistik mengunci
     * periodenya (lihat DataContoh::isi). Pada muatMohis periodenya sudah
     * terkunci, dan tanpa langkah ini keputusan yang semestinya terkirim
     * ikut tertahan, sementara Rekam MCU bulan terkunci kehilangan baris
     * MOHIS-nya. Kunci perusahaan ini dilepas selama tahap 1, lalu
     * dipasang lagi persis seperti semula. Potret kunci keras hanya
     * diperbarui indikator kesehatannya, satu-satunya bagian potret yang
     * dihitung dari Rekam MCU dan register PAK. Kunci perusahaan induk
     * tidak disentuh: kiriman yang ditahannya tetap tertahan.
     */
    private function mohisMendahuluiKunci(): int
    {
        $kunci = StatPeriode::withoutGlobalScopes()->where('company_id', $this->c->id)
            ->whereIn('kunci', [StatPeriode::LUNAK, StatPeriode::KERAS])->get(['id', 'bulan', 'kunci', 'potret']);
        $tabel = fn () => DB::table((new StatPeriode)->getTable());
        if ($kunci->isNotEmpty()) $tabel()->whereIn('id', $kunci->modelKeys())->update(['kunci' => StatPeriode::TERBUKA]);

        $n = $this->mohis();

        foreach ($kunci as $p) {
            $ubah = ['kunci' => $p->kunci];
            if ($p->kunci === StatPeriode::KERAS && is_array($p->potret)) {
                $potret = $p->potret;
                $potret['kesehatan'] = StatMesin::untuk($this->c->id)->bulan($p->bulan, true)['kesehatan'] ?? $potret['kesehatan'] ?? null;
                $ubah['potret'] = Json::encode($potret);
            }
            $tabel()->where('id', $p->id)->update($ubah);
        }

        return $n;
    }

    /* ═══════════ pembangkit acak lokal ═══════════ */

    private function mhSemai(string $kunci): void
    {
        $this->mhBenih = (crc32('mohis:'.$kunci) & 0x7FFFFFFF) ?: 1;
    }

    /** LCG 31-bit — cukup untuk data contoh, dan hasilnya sama di setiap mesin. */
    private function mhAcak(): float
    {
        $this->mhBenih = ($this->mhBenih * 1103515245 + 12345) & 0x7FFFFFFF;

        return $this->mhBenih / 2147483648;
    }

    private function mhNormal(float $rata, float $sb): float
    {
        $u = max(1e-9, $this->mhAcak());

        return $rata + $sb * sqrt(-2 * log($u)) * cos(2 * M_PI * $this->mhAcak());
    }

    private function mhPeluang(float $p): bool
    {
        return $this->mhAcak() < $p;
    }

    private static function mhBatas(float $v, float $min, float $maks): float
    {
        return max($min, min($maks, $v));
    }

    /** Ambang audiometri dicatat per 5 dB. */
    private static function mhLima(float $v): int
    {
        return (int) (5 * round($v / 5));
    }

    private static function mhAngka(float $v, int $des): string
    {
        return number_format($v, $des, '.', '');
    }

    /* ═══════════ waktu ═══════════ */

    /** Jam dinding waktu tambang pada sebuah tanggal, dalam UTC — tidak pernah melewati saat ini. */
    private function mhPada(CarbonImmutable $tanggal, int $jam, int $menit = 0): CarbonImmutable
    {
        $w = $tanggal->setTimezone(Waktu::zona())->setTime($jam, 0)->addMinutes($menit);

        return ($w->greaterThan($this->mhKini) ? $this->mhKini : $w)->utc();
    }

    /**
     * Saat hasil MCU "barusan" diinput: dua jam empat puluh menit lalu bila
     * itu masih jam klinik (07.30–17.30), selain itu pukul 15.40 terakhir
     * yang sudah lewat — tidak pernah dini hari, berapa pun jam pemuatannya.
     */
    private function mhSegar(): CarbonImmutable
    {
        $lokal = $this->mhKini->setTimezone(Waktu::zona());
        $w = $lokal->subMinutes(160);
        if ($w->greaterThan($lokal->setTime(17, 30))) $w = $lokal->setTime(15, 40);
        elseif ($w->lessThan($lokal->setTime(7, 30))) $w = $lokal->subDay()->setTime(15, 40);

        return $w->utc();
    }

    /** Tanggal lokal (tengah malam zona tambang) dari teks Y-m-d. */
    private static function mhTanggal(string $ymd): CarbonImmutable
    {
        return CarbonImmutable::parse($ymd, Waktu::zona())->startOfDay();
    }

    /**
     * Saat OHSEC Statistik mengunci periodenya — sama dengan ContohStatistik:
     * dua bulan lalu dikunci keras tanggal 4 bulan lalu pukul 10.00,
     * bulan lalu dikunci lunak tanggal 1 bulan ini pukul 08.00.
     *
     * @return array<string, CarbonImmutable> bulan => saat dikunci (UTC)
     */
    private function mhKunciStatistik(): array
    {
        $h = $this->mhHari;
        $taklebih = fn (CarbonImmutable $w) => ($w->greaterThan($this->mhKini) ? $this->mhKini : $w)->utc();

        return [
            $h->subMonthsNoOverflow(2)->format('Y-m') => $taklebih($h->subMonthNoOverflow()->startOfMonth()->addDays(3)->setTime(10, 0)),
            $h->subMonthNoOverflow()->format('Y-m') => $taklebih($h->startOfMonth()->setTime(8, 0)),
        ];
    }

    /** Dikerjakan sesudah periode bulan $tanggal dikunci Statistik? */
    private function mhSesudahKunci(string $tanggal, CarbonImmutable $pada): bool
    {
        $kunci = $this->mhKunci[substr($tanggal, 0, 7)] ?? null;

        return $kunci !== null && $pada->greaterThanOrEqualTo($kunci);
    }

    /** Kerjakan sekarang, atau tunda ke tahap 2 bila saat itu periodenya sudah dikunci. */
    private function mhKerjakan(string $tanggal, CarbonImmutable $pada, \Closure $kerja, bool $paksaTunda = false): void
    {
        if (!$this->mhTahapB && ($paksaTunda || $this->mhSesudahKunci($tanggal, $pada))) {
            $this->mhTunda[] = [$pada, count($this->mhTunda), $kerja];

            return;
        }
        $kerja();
    }

    /* ═══════════ orang ═══════════ */

    private function mhSiapkanOrang(): void
    {
        $peran = fn (string $r) => User::withoutGlobalScopes()->where('company_id', $this->c->id)->where('mohis_role', $r)->orderBy('id')->first();
        $dokter = $peran('dokter') ?? $this->peninjau ?? $this->pengaju;
        $this->mhOrang = [
            'dokter' => $dokter,
            'paramedis' => $peran('paramedis') ?? $this->pengaju ?? $dokter,
            'hse' => $peran('hse') ?? $this->pengaju ?? $dokter,
            'pengelola' => $peran('pengelola') ?? $this->peninjau ?? $this->pengaju,
        ];
        // Akun tanpa hak klinis — pelaku contoh "akses ditolak". Tidak ada → tidak dicatat.
        $dipakai = array_values(array_filter(array_map(fn ($u) => $u?->id, $this->mhOrang)));
        $this->mhOrang['tolak'] = User::withoutGlobalScopes()->where('company_id', $this->c->id)
            ->where(fn ($q) => $q->whereNull('mohis_role')->orWhereIn('mohis_role', ['hr', 'eksekutif']))
            ->when($dipakai !== [], fn ($q) => $q->whereNotIn('id', $dipakai))
            ->orderBy('id')->get()->first(fn (User $u) => !$u->isAdmin());
    }

    private function mhNama(string $siapa): ?string
    {
        $u = $this->mhOrang[$siapa] ?? null;

        return $u ? mb_substr((string) $u->name, 0, 150) : null;
    }

    /* ═══════════ jejak audit ═══════════ */

    private function mhCatat(string $siapa, CarbonImmutable $pada, string $aksi, ?string $objek, ?int $objekId, string $ringkasan, ?string $tujuan = null): void
    {
        $this->mhJejak[] = [$pada->utc(), count($this->mhJejak), $siapa, $aksi, $objek, $objekId, $ringkasan, $tujuan];
    }

    /**
     * Tulis seluruh kejadian urut waktu, rantai hash per perusahaan
     * disambung dari baris terakhir yang ada — rumus yang sama dengan
     * Jejak::catat, jadi pemeriksa rantai di halaman Jejak Audit
     * menyatakannya utuh.
     */
    private function mhTulisJejak(): void
    {
        $kejadian = array_values(array_filter($this->mhJejak,
            fn ($j) => !$j[0]->lessThan($this->mhMulai) && !$j[0]->greaterThan($this->mhKini)));
        usort($kejadian, fn ($a, $b) => [$a[0]->getTimestamp(), $a[1]] <=> [$b[0]->getTimestamp(), $b[1]]);
        $sebelum = M\Jejak::withoutGlobalScopes()->where('company_id', $this->c->id)->orderByDesc('id')->value('hash');

        $baris = [];
        foreach ($kejadian as [$pada, , $siapa, $aksi, $objek, $objekId, $ringkasan, $tujuan]) {
            $u = $this->mhOrang[$siapa] ?? null;
            $isi = [
                'company_id' => $this->c->id, 'user_id' => $u?->id, 'pengguna' => $u ? mb_substr((string) $u->name, 0, 150) : null,
                'peran' => $u ? ($u->isAdmin() ? 'administrator' : ($u->mohis_role ?: 'tanpa peran')) : 'sistem',
                'aksi' => $aksi, 'objek' => $objek, 'objek_id' => $objekId, 'tujuan' => $tujuan,
                'ringkasan' => mb_substr($ringkasan, 0, 500), 'waktu' => $pada->format('Y-m-d H:i:s'),
            ];
            $hash = M\Jejak::hitungHash($sebelum, $isi);
            $baris[] = collect($isi)->except('waktu')->all() + [
                'ip' => $u ? '10.24.8.'.(20 + $u->id % 200) : null,
                'hash_sebelum' => $sebelum, 'hash' => $hash, 'created_at' => $isi['waktu'],
            ];
            $sebelum = $hash;
        }
        foreach (array_chunk($baris, 100) as $potong) M\Jejak::withoutGlobalScopes()->insert($potong);
        $this->mhJejak = [];
    }

    /* ═══════════ setelan ═══════════ */

    /**
     * Setelan bawaan, kecuali pengingat 45 hari. Riwayatnya: pengelola
     * menyimpan setelan awal, dokter mencoba clamping lalu kembali ke
     * "tidak dihitung" sesudah tinjauan tata kelola klinis.
     */
    private function mhSetelan(): void
    {
        $h = $this->mhHari;
        $bawaan = collect(MhKonfigurasi::DIATUR)->map(fn ($d) => $d['bawaan'])->all();
        $kebijakanPada = $this->mhPada($h->subMonthsNoOverflow(8)->subDays(3), 14, 20);
        $s = new M\Setelan(['company_id' => $this->c->id, 'user_id' => $this->mhOrang['pengelola']?->id] + $bawaan);
        $s->pengingat_hari = 45;
        $s->kebijakan_oleh = $this->mhOrang['dokter']?->id;
        $s->kebijakan_penetap = $this->mhNama('dokter');
        $s->kebijakan_pada = $kebijakanPada;
        $s->created_at = $this->mhPada($h->subMonthsNoOverflow(11), 9, 5);
        $s->updated_at = $this->mhPada($h->subMonthsNoOverflow(6)->addDays(2), 10, 40);
        $s->save();

        $label = MhKonfigurasi::DIATUR['kebijakan_rentang']['l'];
        $tidak = MhRahma::KEBIJAKAN[MhRahma::KEBIJAKAN_TIDAK_DIHITUNG];
        $clamp = MhRahma::KEBIJAKAN[MhRahma::KEBIJAKAN_CLAMP];
        $this->mhCatat('pengelola', CarbonImmutable::instance($s->created_at), 'setelan', 'setelan', $s->id, 'Setelan awal disimpan');
        $this->mhCatat('dokter', $this->mhPada($h->subMonthsNoOverflow(10), 15, 10), 'setelan', 'setelan', $s->id, "{$label}: {$tidak} → {$clamp}");
        $this->mhCatat('dokter', $kebijakanPada, 'setelan', 'setelan', $s->id, "{$label}: {$clamp} → {$tidak}");
        $this->mhCatat('pengelola', CarbonImmutable::instance($s->updated_at), 'setelan', 'setelan', $s->id,
            MhKonfigurasi::DIATUR['pengingat_hari']['l'].': 30 hari → 45 hari');

        // Peran yang memang dipegang akun perusahaan ini, diberikan sebelum data pertama masuk.
        $pemegang = User::withoutGlobalScopes()->where('company_id', $this->c->id)->whereNotNull('mohis_role')->orderBy('id')->get();
        foreach ($pemegang as $n => $u) {
            $this->mhCatat('pengelola', $this->mhPada($h->subMonthsNoOverflow(11), 9, 20 + $n * 3), 'peran', 'pengguna', $u->id,
                $u->name.': tanpa peran → '.(User::PERAN_MOHIS[$u->mohis_role] ?? 'tanpa peran'));
        }
    }

    /* ═══════════ jadwal MCU & register pekerja ═══════════ */

    /**
     * Tanggal MCU tiap pekerja, tertua dahulu.
     *
     * @return array<int, list<array{tanggal: CarbonImmutable, pada: ?CarbonImmutable, jenis: string, klinik: string, impor: bool, ke: int, dari: int, sebelum: float, tertua: float}>>
     */
    private function mhJadwal(): array
    {
        $h = $this->mhHari;
        $lalu = fn (CarbonImmutable $t) => (int) round($t->diffInDays($h));
        $keras = $h->subMonthsNoOverflow(2)->startOfMonth()->addDays(11);   // tanggal 12 bulan yang kelak dikunci keras
        $lunak = $h->startOfMonth()->subDays(2);                             // dua hari terakhir bulan yang kelak dikunci lunak
        $sebar = 0;
        $hasil = [];
        foreach (self::PEKERJA_MOHIS as $i => [, , , $dept, , , $masa, $o]) {
            $jadwal = $o['jadwal'] ?? null;
            $status = $o['status'] ?? 'Aktif';
            $kasus = $o['kasus'] ?? null;
            if ($jadwal === 'belum') {
                $hasil[$i] = [];
                continue;
            }
            $this->mhSemai('jadwal:'.$i);
            $hauling = $dept === 1 && $jadwal !== 'baru' && $status === 'Aktif';
            $akhir = $o['akhir'] ?? null;
            $akhir = match (true) {
                $akhir === 'keras' => $lalu($keras),
                $akhir === 'lunak' => $lalu($lunak),
                is_int($akhir) => $akhir,
                $hauling => self::MH_HAULING,
                $status === 'Nonaktif' => self::MH_HAULING + 365,
                $jadwal === 'segera' => 322 + ($i * 7) % 28,
                $jadwal === 'lewat' => 396 + ($i * 13) % 64,
                default => 18 + (($sebar++) * 89) % 300,
            };

            $tunggal = $jadwal === 'baru' || $kasus === 'muda';
            $maks = $tunggal ? 1 : (in_array($kasus, ['sts', 'notch', 'fev1', 'kalibrasi', 'obstruksi'], true) ? 3 : ($i % 5 < 2 ? 2 : 3));
            $mundur = [$akhir];
            for ($k = 1; $k < $maks; $k++) {
                $geser = $hauling || $status === 'Nonaktif' ? 0 : (int) round(self::mhBatas($this->mhNormal(0, 5), -12, 12));
                $hari = $akhir + 365 * $k + $geser;
                if ($hari > $masa * 365 - 20) break;
                $mundur[] = $hari;
            }
            $mundur = array_reverse($mundur);
            $dari = count($mundur);
            $tertua = ($mundur[0] - $akhir) / 365.25;

            $baris = [];
            foreach ($mundur as $ke => $hari) {
                $terakhir = $ke === $dari - 1;
                $segar = $terakhir && $hari === 0 ? $this->mhSegar() : null;
                $baris[] = [
                    'tanggal' => $segar ? $segar->setTimezone(Waktu::zona())->startOfDay() : $h->subDays($hari),
                    'pada' => $segar,
                    'jenis' => $terakhir && isset($o['jenis']) ? $o['jenis'] : ($ke === 0 && $masa * 365 - $hari < 75 ? 'Pra Kerja' : 'Berkala'),
                    'klinik' => match (true) {
                        $hauling && $terakhir => self::MH_KLINIK_MITRA,
                        $dept === 3 => self::MH_LAB_RUJUKAN,
                        default => self::MH_KLINIK,
                    },
                    'impor' => $hauling && $terakhir,
                    'ke' => $ke, 'dari' => $dari,
                    'sebelum' => ($hari - $akhir) / 365.25,
                    'tertua' => $tertua,
                ];
            }
            $hasil[$i] = $baris;
        }

        return $hasil;
    }

    /** @return array<int, M\Pekerja> indeks => pekerja */
    private function mhPekerja(): array
    {
        $h = $this->mhHari;
        $mitra = array_column(self::MITRA_STATISTIK, 0);
        $urut = [];
        $hasil = [];
        foreach (self::PEKERJA_MOHIS as $i => [$nama, $jk, $usia, $dept, $jabatan, $kritis, $masa, $o]) {
            $d = self::DEPT_MOHIS[$dept];
            $urut[$dept] = ($urut[$dept] ?? -1) + 1;
            $pertama = $this->mhJadwalan[$i][0] ?? null;
            // MCU pra kerja mendahului hari pertama bekerja (tidak pernah melewati hari ini); selain itu masa kerja menurut daftar.
            $mulai = $pertama && $pertama['jenis'] === 'Pra Kerja'
                ? $pertama['tanggal']->addDays(max(1, min(4 + $i % 10, intdiv((int) round($pertama['tanggal']->diffInDays($h)), 2))))
                : $h->subDays($masa * 365 + 30 + ($i * 11) % 120);
            $terdaftar = $pertama && $pertama['tanggal']->lessThan($mulai) ? $pertama['tanggal']->subDay() : $mulai;
            if ($terdaftar->lessThan($this->mhMulai)) $terdaftar = $this->mhMulai;
            $status = $o['status'] ?? 'Aktif';

            $w = new M\Pekerja([
                'company_id' => $this->c->id, 'user_id' => $this->mhOrang['pengelola']?->id,
                'kode' => 'MH-'.($d[4] + $urut[$dept]), 'nama' => $nama,
                'jenis_kelamin' => $jk === 'L' ? 'Laki-laki' : 'Perempuan',
                'tanggal_lahir' => $h->subYears($usia)->subDays(($i * 29) % 360 + 3)->toDateString(),
                'perusahaan' => $d[3] < 0 ? $this->c->name : $mitra[$d[3]], 'site' => $d[1], 'departemen' => $d[0], 'jabatan' => $jabatan,
                'seg' => array_key_exists('seg', $o) ? ($o['seg'] ?: null) : $d[2], 'kritis' => $kritis ? 'Ya' : 'Tidak',
                'mulai_kerja' => $mulai->toDateString(), 'status' => $status,
                'keterangan' => match (true) {
                    ($o['jadwal'] ?? null) === 'belum' => 'Mutasi dari site lain; rekam MCU belum dipindahkan.',
                    $status === 'Nonaktif' => 'Cuti panjang di luar tanggungan sejak awal tahun.',
                    $status === 'Purna Kerja' => 'Pensiun; MCU purna kerja sudah dilakukan.',
                    ($o['kasus'] ?? null) === 'muda' => 'Program magang dua belas bulan.',
                    default => null,
                },
            ]);
            $w->created_at = $this->mhPada($terdaftar, 8, 30 + $i % 25);
            $w->updated_at = $w->created_at;
            $w->save();
            $hasil[$i] = $w;
        }

        return $hasil;
    }

    /** @return list<M\Pajanan> */
    private function mhPajanan(): array
    {
        $h = $this->mhHari;
        $semua = [];
        foreach (self::PAJANAN_MOHIS as $n => [$dept, $agen, $satuan, $nab, $akhir, $laju, $lokasi, $metode, $des]) {
            $d = self::DEPT_MOHIS[$dept];
            $this->mhSemai('pajanan:'.$n);
            for ($k = 11; $k >= 0; $k--) {
                // Tiap departemen bergeser 0–2 bulan supaya pengukurannya tidak menumpuk di bulan yang sama.
                $tgl = $h->subMonthsNoOverflow(3 * $k + $dept % 3)->subDays(6 + ($n * 5) % 14);
                $musim = $agen === 'Iklim kerja (ISBB)' ? 0.9 * sin(2 * M_PI * ($tgl->month - 7) / 12) : 0.0;
                $nilai = $akhir + $laju * $k * 0.25 + $musim + $this->mhNormal(0, $agen === 'Bising' ? 0.35 : abs($akhir) * 0.03);
                $titik = [[$lokasi, $nilai]];
                // Crusher: dua titik ukur pada tanggal yang sama — matriks memakai yang tertinggi.
                if ($dept === 2 && $agen === 'Bising' && $k < 4) $titik[] = ['Conveyor CV-03', $nilai - 3.6];
                foreach ($titik as [$lok, $v]) {
                    $v = round(max(0.001, $v), $des);
                    $rasio = $agen === 'Bising' ? 2 ** (($v - $nab) / 3) : $v / $nab;
                    $u = new M\Pajanan([
                        'company_id' => $this->c->id, 'user_id' => $this->mhOrang['hse']?->id, 'tanggal' => $tgl->toDateString(),
                        'seg' => $d[2], 'departemen' => $d[0], 'lokasi' => $lok, 'agen' => $agen, 'nilai' => $v, 'satuan' => $satuan,
                        'nab' => $nab, 'rasio' => round($rasio, 3), 'metode' => $metode,
                        'keterangan' => $k === 0 && $dept === 0 && $agen === 'Bising' ? 'Sesudah penggantian seal pintu kabin; dosis turun dari pengukuran tahun lalu.' : null,
                    ]);
                    $u->created_at = $this->mhPada($tgl->addDays(2), 14, 10);
                    $u->updated_at = $u->created_at;
                    $u->save();
                    $semua[] = $u;
                }
            }
        }

        return $semua;
    }

    /* ═══════════ nilai klinis ═══════════ */

    /** Profil tetap seorang pekerja, berbenih urutannya. */
    private function mhProfil(int $i): array
    {
        if (isset($this->mhProfilan[$i])) return $this->mhProfilan[$i];

        [, $jk, $usia, $dept, , $kritis, , $o] = self::PEKERJA_MOHIS[$i];
        $d = self::DEPT_MOHIS[$dept];
        $L = $jk === 'L';
        $kasus = $o['kasus'] ?? null;
        $this->mhSemai('profil:'.$i);

        $rokok = $o['rokok'] ?? ($L ? ($this->mhPeluang($d[6]) ? 'AKTIF' : ($this->mhPeluang(0.2) ? 'BEKAS' : 'TIDAK')) : 'TIDAK');
        $p = [
            'i' => $i, 'L' => $L, 'usia' => $usia, 'dept' => $dept, 'kritis' => $kritis, 'kasus' => $kasus,
            'tinggi' => round(self::mhBatas($this->mhNormal($L ? 167.5 : 155.5, $L ? 5.4 : 4.6), $L ? 156 : 147, $L ? 183 : 167), 1),
            'bmi' => match ($kasus) {
                'obesitas' => 36.8,
                'hipertensi' => 29.4,   // hipertensi berat bersama sindrom metabolik — pasangan yang paling sering
                default => self::mhBatas($this->mhNormal($d[5], 2.6), 19.4, 33.6),
            },
            'laju' => self::mhBatas($this->mhNormal(0.4, 0.35), -0.3, 1.1),
            'rokok' => $rokok,
            'berhenti' => !isset($o['rokok']) && $rokok === 'AKTIF' && $this->mhPeluang(0.2),
            'aktivitas' => $d[7][min(3, (int) floor($this->mhAcak() * 4))],
            'sis' => $this->mhNormal(0, 7), 'dia' => $this->mhNormal(0, 4.5), 'lp' => $this->mhNormal(0, 2.5),
            'gdp' => $this->mhNormal(0, 6), 'tg' => $this->mhNormal(0, 24), 'hdl' => $this->mhNormal(0, 4.5),
            'hati' => $kasus === 'hati' || $this->mhPeluang(0.62), 'alt' => $this->mhNormal(0, 6),
            'trombosit' => self::mhBatas($this->mhNormal(262, 42), 170, 410),
            'ginjal' => in_array($kasus, ['ginjal', 'dm'], true) || $this->mhPeluang(0.72), 'kre' => $this->mhNormal(0, 0.09),
            'uacr' => in_array($kasus, ['ginjal', 'dm'], true) || $this->mhPeluang(0.42), 'uacrNilai' => self::mhBatas($this->mhNormal(10, 5), 3, 24),
            'sb' => (int) floor($this->mhAcak() * 2), 'ess' => self::mhBatas($this->mhNormal(5.5, 2.2), 1, 9),
            'spPred' => self::mhBatas($this->mhNormal(98, 6), 86, 114), 'rz' => self::mhBatas($this->mhNormal(-0.1, 0.4), -1.1, 0.9),
            'vz' => $this->mhNormal(0.12, 0.2), 'mutu' => $this->mhPeluang(0.62) ? 'A' : ($this->mhPeluang(0.75) ? 'B' : 'C'),
        ];
        // Ambang dengar pada MCU tertua (baseline), menurut usia saat itu.
        $tertua = $this->mhJadwalan[$i][0]['tertua'] ?? 0.0;
        $p['telinga'] = $this->mhTelinga((int) round($usia - $tertua));

        return $this->mhProfilan[$i] = $p;
    }

    /** Audiogram baseline menurut usia; tanpa notch — notch hanya milik kasusnya. */
    private function mhTelinga(int $usia): array
    {
        $dasar = [500 => 10, 1000 => 5, 2000 => 5, 3000 => 10, 4000 => 10, 6000 => 15, 8000 => 10];
        $laju = [500 => 0.05, 1000 => 0.08, 2000 => 0.15, 3000 => 0.28, 4000 => 0.4, 6000 => 0.42, 8000 => 0.4];
        $t = [];
        foreach (['K', 'L'] as $s) {
            foreach ($dasar as $hz => $v) $t[$s][$hz] = self::mhLima($v + max(0, $usia - 30) * $laju[$hz] + ($this->mhPeluang(0.3) ? 5 : 0));
            if (MhKlinis::notch($t[$s])) $t[$s][8000] = $t[$s][4000] - 5;
        }

        return $t;
    }

    /**
     * Isian satu MCU: kode => [nilai mentah, satuan].
     *
     * $j['sebelum'] = tahun sebelum MCU terakhir dalam jadwal (0 untuk yang
     * terakhir, negatif untuk MCU baru di berkas impor yang belum diterapkan).
     */
    private function mhIsian(int $i, array $j, M\Pekerja $w): array
    {
        $p = $this->mhProfil($i);
        $t = $j['sebelum'];
        $akhir = $j['ke'] === $j['dari'] - 1;
        $kasus = $akhir ? $p['kasus'] : null;   // temuan yang muncul di MCU terakhir
        $semua = $p['kasus'];                    // kasus yang juga mewarnai riwayatnya
        $L = $p['L'];
        $usia = MhKlinis::usia($w->tanggal_lahir, $j['tanggal']);
        $this->mhSemai('isian:'.$i.':'.$j['ke']);
        $x = [];

        /* antropometri & tanda vital */
        $bmi = $semua === 'obesitas' ? ($akhir ? 36.8 : 34.6 - 0.5 * $t) : self::mhBatas($p['bmi'] - $p['laju'] * $t, 18.8, 34.6);
        $tinggi = $p['tinggi'];
        $lp = ($L ? 2.5 * $bmi + 20 : 2.4 * $bmi + 16) + $p['lp'];
        if ($semua === 'hipertensi') $lp = max($lp, 97 - 1.2 * $t);
        $terapiHt = $usia >= 44 && $p['sis'] > 6;
        $sis = 106 + 1.5 * ($bmi - 22) + 0.45 * ($usia - 30) + $p['sis'] + $this->mhNormal(0, 3) - ($terapiHt ? 8 : 0);
        $dia = 67 + 0.9 * ($bmi - 22) + 0.22 * ($usia - 30) + $p['dia'] + $this->mhNormal(0, 2.5) - ($terapiHt ? 4 : 0);
        if ($semua === 'hipertensi') {
            [$sis, $dia] = $akhir ? [186, 114] : [148 + 4 * (1 - $t), 94];
            $terapiHt = !$akhir && $t < 1.5;
        }
        if ($kasus === 'jantung') [$sis, $dia] = [146, 90];
        if ($kasus === 'koreksi') [$sis, $dia] = [146, 92];
        $sis = (int) round(self::mhBatas($sis, 98, 200));
        $dia = (int) round(min($sis - 28, self::mhBatas($dia, 60, 125)));
        $x['TD_SIS'] = [$sis];
        $x['TD_DIA'] = [$dia];
        $x['TINGGI'] = [self::mhAngka($tinggi, 1)];
        $x['BERAT'] = [self::mhAngka($bmi * ($tinggi / 100) ** 2, 1)];
        $x['LP'] = [self::mhAngka($lp, 1)];

        /* riwayat */
        $rokok = $p['berhenti'] && $akhir ? 'BEKAS' : $p['rokok'];
        $dm = $semua === 'dm';
        $x['MEROKOK'] = [$rokok];
        $x['DM'] = [$dm ? 'YA' : 'TIDAK'];
        $x['AKTIVITAS'] = [$p['aktivitas']];
        if ($terapiHt) $x['TERAPI_HT'] = ['YA'];

        /* laboratorium — laboratorium rujukan Pemeliharaan melapor dalam satuan SI */
        $rujukan = $j['klinik'] === self::MH_LAB_RUJUKAN;
        $gdp = $dm ? 176 + 16 * (1 - $t) : self::mhBatas(87 + 1.1 * ($bmi - 23) + 0.15 * ($usia - 35) + $p['gdp'], 72, 121);
        $tg = self::mhBatas(96 + 10 * ($bmi - 23) + $p['tg'] + ($rokok === 'AKTIF' ? 14 : 0) + ($dm ? 60 : 0), 58, 380);
        $hdl = self::mhBatas(($L ? 45 : 55) - 0.9 * ($bmi - 23) + $p['hdl'] - ($rokok === 'AKTIF' ? 3 : 0), $L ? 29 : 38, $L ? 66 : 78);
        if ($semua === 'hipertensi') $tg = max($tg, $akhir ? 188 : 162);
        if ($rujukan) {
            $x['GDP'] = [self::mhAngka($gdp / 18.016, 1), 'mmol/L'];
            $x['TG'] = [self::mhAngka($tg / 88.57, 2), 'mmol/L'];
            $x['HDL'] = [self::mhAngka($hdl / 38.67, 2), 'mmol/L'];
        } else {
            $x['GDP'] = [(int) round($gdp)];
            $x['TG'] = [(int) round($tg)];
            $x['HDL'] = [(int) round($hdl)];
        }
        if ($kasus === 'hdl') unset($x['HDL']);
        if ($dm) $x['HBA1C'] = [self::mhAngka($akhir ? 8.9 : 7.6, 1)];

        if ($p['hati']) {
            $alt = self::mhBatas(23 + 1.6 * ($bmi - 23) + $p['alt'], 9, 78);
            $ast = self::mhBatas(0.8 * $alt + 6 + $this->mhNormal(0, 2.5), 10, 64);
            $trom = $p['trombosit'] + $this->mhNormal(0, 9);
            if ($semua === 'hati') [$alt, $ast, $trom] = $akhir ? [41, 58, 138] : [36, 44, 168];
            $x['ALT'] = [(int) round($alt)];
            $x['AST'] = [(int) round($ast)];
            $x['TROMBOSIT'] = [(int) round($trom)];
        }
        if ($p['ginjal']) {
            $kre = self::mhBatas(($L ? 0.96 : 0.72) + $p['kre'] + 0.004 * ($usia - 35), $L ? 0.72 : 0.52, $L ? 1.2 : 0.95);
            if ($semua === 'ginjal') $kre = $akhir ? 1.58 : 1.3 - 0.05 * $t;
            $x['KREATININ'] = $rujukan ? [(int) round($kre * 88.4), 'µmol/L'] : [self::mhAngka($kre, 2)];
            if ($p['uacr']) {
                $uacr = match ($semua) { 'ginjal' => $akhir ? 86 : 34, 'dm' => $akhir ? 48 : 26, default => $p['uacrNilai'] + $this->mhNormal(0, 2) };
                $x['UACR'] = [(int) round(self::mhBatas($uacr, 2, 28 + ($semua ? 100 : 0)))];
            }
        }

        /* skrining kelelahan: jabatan safety-critical */
        if ($p['kritis']) {
            $sb = ($L ? 1 : 0) + ($usia > 50 ? 1 : 0) + ($bmi > 30 ? 1 : 0) + ($sis >= 140 || $terapiHt ? 1 : 0) + $p['sb'];
            $ess = $p['ess'] + $this->mhNormal(0, 1);
            if ($kasus === 'osa') [$sb, $ess] = [6, 13];
            elseif ($kasus === 'kantuk') $ess = 11;
            elseif ($kasus === 'tidur') $ess = 17;
            $x['STOP_BANG'] = [(int) min($kasus === 'osa' ? 8 : 4, max(0, $sb))];
            $x['ESS'] = [(int) round(min(in_array($kasus, ['osa', 'kantuk', 'tidur'], true) ? 24 : 10, max(0, $ess)))];
        }

        /* spirometri: SEG berdebu (Hauling, Pengolahan) */
        if (in_array($p['dept'], [1, 2], true)) $x += $this->mhSpirometri($p, $j, $usia, $rokok);

        /* audiometri: SEG bising (Produksi, Hauling, Pengolahan, Pemeliharaan) */
        if (in_array($p['dept'], [0, 1, 2, 3], true)) $x += $this->mhAudiogram($p, $j);

        return $x;
    }

    /** Laporan alat spirometri: FEV1/FVC absolut, % prediksi, z-score GLI, mutu. */
    private function mhSpirometri(array $p, array $j, int $usia, string $rokok): array
    {
        $t = $j['sebelum'];
        $akhir = $j['ke'] === $j['dari'] - 1;
        $tinggi = $p['tinggi'];
        $pred = $p['L'] ? 0.0414 * $tinggi - 0.0244 * $usia - 2.19 : 0.0342 * $tinggi - 0.0255 * $usia - 1.578;
        $pct = self::mhBatas($p['spPred'] - ($rokok === 'AKTIF' ? 4 : 0) + 0.8 * $t + $this->mhNormal(0, 1.5), 83, 116);
        $fz = ($pct - 100) / 12.5;
        $rz = self::mhBatas($p['rz'] - ($rokok === 'AKTIF' ? 0.35 : 0) + $this->mhNormal(0, 0.12), -1.4, 1.0);
        $vz = self::mhBatas($fz + $p['vz'], -1.4, 1.3);
        $mutu = $p['mutu'];
        switch ($p['kasus']) {
            case 'obstruksi':
                [$rz, $fz, $vz, $pct] = $akhir ? [-2.31, -2.64, -1.02, 67] : [-1.42 + 0.2 * $t, -1.58 + 0.25 * $t, -0.6, 81 + 3 * $t];
                break;
            case 'fev1':
                $pct = [0 => 86, 1 => 95.5, 2 => 101][(int) round($t)] ?? 101;
                [$fz, $vz, $rz] = [($pct - 100) / 12.5, ($pct - 100) / 14, -0.7];
                break;
            case 'silika':
                [$rz, $fz, $vz, $pct] = $akhir ? [0.35, -1.85, -2.05, 76] : [0.2, -1.2, -1.3, 85];
                break;
            case 'debu':
                if ($akhir) [$rz, $fz, $vz, $pct] = [-1.95, -1.35, -0.42, 84];
                break;
            case 'mutu':
                if ($akhir) $mutu = 'D';
                break;
        }
        $fev1 = $pred * $pct / 100;
        $rasio = self::mhBatas(0.81 - 0.0025 * ($usia - 25) + 0.045 * $rz, 0.52, 0.9);

        return [
            'FEV1' => [self::mhAngka($fev1, 2)],
            'FVC' => [self::mhAngka($fev1 / $rasio, 2)],
            'FEV1_PRED' => [(int) round($pct)],
            'FEV1_Z' => [self::mhAngka($fz, 2)],
            'FVC_Z' => [self::mhAngka($vz, 2)],
            'RASIO_Z' => [self::mhAngka($rz, 2)],
            'SPIRO_MUTU' => [$mutu],
        ];
    }

    /**
     * Audiogram satu MCU. Pekerja tanpa kasus hanya bergeser −5…+10 dB dari
     * baseline (10 dB hanya di 6–8 kHz): rerata 2–3–4 kHz tidak pernah
     * ≥ 10 dB, tidak ada frekuensi 0,5–6 kHz yang bergeser ≥ 15 dB, dan
     * notch baru diratakan — jadi STS, NIOSH, dan notch hanya milik kasusnya.
     */
    private function mhAudiogram(array $p, array $j): array
    {
        $akhir = $j['ke'] === $j['dari'] - 1;
        $kasus = $p['kasus'];
        $x = ['AUD_KALIBRASI' => [$kasus === 'kalibrasi' && $j['ke'] === 1 && $j['dari'] >= 3 ? 'TIDAK' : 'YA']];

        if (isset(self::AUDIO_KASUS[$kasus])) {
            $ambang = self::AUDIO_KASUS[$kasus][$akhir ? 2 : min($j['ke'], 1)];
        } else {
            $dasar = $p['telinga'];
            $ambang = $dasar;
            $tahun = max(0.0, $j['tertua'] - $j['sebelum']);
            if ($j['ke'] > 0) {
                foreach (['K', 'L'] as $s) {
                    foreach (MhObs::FREKUENSI as $hz) {
                        $u = $this->mhAcak();
                        $naik = $hz >= 3000 ? 0.16 + 0.05 * $tahun : 0.08;
                        $geser = match (true) {
                            $u < 0.06 => -5,
                            $u < 0.06 + $naik => 5,
                            $hz >= 6000 && $u >= 1 - 0.04 * $tahun => 10,
                            default => 0,
                        };
                        $ambang[$s][$hz] = max(-5, $dasar[$s][$hz] + $geser);
                    }
                }
            }
            if ($kasus === 'niosh' && $akhir) {
                $ambang = $dasar;
                $ambang['L'][3000] += 5;
                $ambang['L'][4000] += 15;
            } else {
                foreach (['K', 'L'] as $s) {
                    if (MhKlinis::notch($ambang[$s])) $ambang[$s][8000] = $ambang[$s][4000] - 5;
                }
            }
        }
        foreach ($ambang as $s => $frek) {
            foreach ($frek as $hz => $v) $x["AUD_{$s}_{$hz}"] = [(int) $v];
        }

        return $x;
    }

    /* ═══════════ pemeriksaan ═══════════ */

    private function mhPeriksa(int $i, M\Pekerja $w, array $j): M\Pemeriksaan
    {
        $pada = $j['pada'] ?? $this->mhPada($j['tanggal'], 13, ($i * 7) % 170);
        $isian = $this->mhIsian($i, $j, $w);
        // Kasus koreksi: sistolik salah ketik saat input, dikoreksi esok harinya (mhKoreksi).
        if ($this->mhProfil($i)['kasus'] === 'koreksi' && $j['ke'] === $j['dari'] - 1) $isian['TD_SIS'] = [(int) $isian['TD_SIS'][0] + 22];

        $m = new M\Pemeriksaan(['company_id' => $this->c->id, 'user_id' => $this->mhOrang['paramedis']?->id, 'pekerja_id' => $w->id,
            'tanggal' => $j['tanggal']->toDateString(), 'jenis' => $j['jenis'], 'klinik' => $j['klinik'], 'sumber' => 'manual']);
        $m->created_at = $pada;
        $m->updated_at = $pada;
        $m->save();

        $baris = [];
        foreach ($isian as $kode => $v) $baris[] = $this->mhBarisObservasi($m, $kode, $v, $pada);
        M\Observasi::withoutGlobalScopes()->insert($baris);
        $this->mhHitung($m, $pada);
        $this->mhCatat('paramedis', $pada, 'periksa', 'pemeriksaan', $m->id,
            'Pemeriksaan '.$j['jenis'].' '.$w->kode.' · '.$j['tanggal']->toDateString().' · '.count($baris).' observasi');

        return $m;
    }

    /**
     * Hitung skor lewat Penilai — mesin yang sama dengan layar — lalu
     * kembalikan cap waktunya ke saat kejadian: Eloquent menulis jam
     * sekarang pada baris yang disimpannya, padahal hitungan itu terjadi
     * berbulan-bulan lalu.
     */
    private function mhHitung(M\Pemeriksaan $m, CarbonImmutable $pada): void
    {
        MhPenilai::hitung($m, $pada);
        $this->mhRapikanWaktu([$m->id], $pada);
    }

    /** @param list<int> $periksa id pemeriksaan */
    private function mhRapikanWaktu(array $periksa, CarbonImmutable $pada): void
    {
        M\Pemeriksaan::withoutGlobalScopes()->whereIn('id', $periksa)->update(['updated_at' => $pada]);
        M\Skor::withoutGlobalScopes()->whereIn('pemeriksaan_id', $periksa)->where('created_at', '>', $pada)->update(['created_at' => $pada]);
        M\Skor::withoutGlobalScopes()->whereIn('pemeriksaan_id', $periksa)->update(['updated_at' => $pada]);
        M\TindakLanjut::withoutGlobalScopes()->whereIn('pemeriksaan_id', $periksa)->where('updated_at', '>', $pada)->update(['updated_at' => $pada]);
    }

    /** Satu baris observasi persis seperti KlinisController menyimpannya. */
    private function mhBarisObservasi(M\Pemeriksaan $m, string $kode, array $v, CarbonImmutable $pada, ?int $koreksiDari = null, ?string $alasan = null): array
    {
        $mentah = (string) $v[0];
        $satuan = $v[1] ?? null;
        $b = MhObs::baku($kode, $mentah, $satuan);
        if (!$b['ok']) throw new \LogicException('Data contoh MOHIS tidak sah — pemeriksaan #'.$m->id.' '.$kode.': '.$b['galat']);
        $def = MhObs::definisi($kode);

        return [
            'company_id' => $this->c->id, 'user_id' => $this->mhOrang['paramedis']?->id, 'pemeriksaan_id' => $m->id, 'kode' => $kode,
            'nilai' => $b['nilai'], 'teks' => $b['teks'], 'satuan' => $b['satuan'], 'nilai_mentah' => mb_substr($mentah, 0, 60),
            'satuan_mentah' => isset($def['opsi']) ? null : ($satuan !== null ? MhObs::cocokSatuan($kode, $satuan) ?? $satuan : $def['s']),
            'aktif' => true, 'koreksi_dari' => $koreksiDari, 'alasan_koreksi' => $alasan, 'created_at' => $pada, 'updated_at' => $pada,
        ];
    }

    /** Sistolik salah ketik dikoreksi esok harinya: baris lama tetap ada, nonaktif; skor dihitung ulang. */
    private function mhKoreksi(array $periksa): void
    {
        foreach (self::PEKERJA_MOHIS as $i => $b) {
            if (($b[7]['kasus'] ?? null) !== 'koreksi' || empty($periksa[$i])) continue;
            $m = last($periksa[$i]);
            $obs = fn (string $kode) => M\Observasi::withoutGlobalScopes()->where('pemeriksaan_id', $m->id)->where('kode', $kode)->where('aktif', true)->first();
            $lama = $obs('TD_SIS');
            $benar = (int) round((float) $lama->nilai) - 22;
            $pada = $this->mhPada(self::mhTanggal($m->tanggal->toDateString())->addDay(), 9, 12);
            M\Observasi::withoutGlobalScopes()->whereKey($lama->id)->update(['aktif' => false, 'updated_at' => $pada]);
            M\Observasi::withoutGlobalScopes()->insert([$this->mhBarisObservasi($m, 'TD_SIS', [$benar], $pada, $lama->id,
                'Salah ketik saat input — lembar MCU tertulis '.$benar.'/'.(int) round((float) $obs('TD_DIA')->nilai).'.')]);
            $this->mhHitung($m, $pada);
            $this->mhCatat('paramedis', $pada, 'koreksi', 'observasi', $lama->id, 'Koreksi '.MhObs::definisi('TD_SIS')['l'].' pada pemeriksaan #'.$m->id, 'koreksi');
        }
    }

    /* ═══════════ impor CSV ═══════════ */

    /** Satu baris templat impor dari isian satu MCU. */
    private function mhBarisCsv(M\Pekerja $w, array $isian, string $tanggal, int $usia, string $klinik): array
    {
        $kolom = [];
        foreach (MhImpor::KOLOM_OBSERVASI as $nama => $peta) $kolom[$peta[0]] = $nama;
        $padanan = [
            'MEROKOK' => ['TIDAK' => 'NEVER', 'BEKAS' => 'FORMER', 'AKTIF' => 'SMOKER'],
            'AKTIVITAS' => ['TIDAK_ADA' => 'NONE', 'RINGAN' => 'LIGHT', 'SEDANG' => 'MODERATE', 'BERAT' => 'HEAVY'],
            'DM' => ['YA' => 'true', 'TIDAK' => 'false'], 'TERAPI_HT' => ['YA' => 'true', 'TIDAK' => 'false'],
        ];
        $r = array_fill_keys([...MhImpor::TEMPLAT, 'hba1c_pct', 'exam_type', 'clinic'], '');
        $r['employee_code'] = $w->kode;
        $r['display_name'] = $w->nama;
        $r['organization_code'] = (string) $w->perusahaan;
        $r['site_code'] = (string) $w->site;
        $r['department'] = (string) $w->departemen;
        $r['job_role'] = (string) $w->jabatan;
        $r['safety_critical'] = $w->kritis === 'Ya' ? 'true' : 'false';
        $r['exam_date'] = $tanggal;
        $r['sex_for_model'] = $w->jenis_kelamin === 'Perempuan' ? 'F' : 'M';
        $r['age_years'] = (string) $usia;
        $r['on_antihypertensive'] = 'false';
        foreach ($isian as $kode => $v) {
            $nama = $kolom[$kode] ?? null;
            if ($nama === null || !array_key_exists($nama, $r)) continue;
            $r[$nama] = (string) ($padanan[$kode][$v[0]] ?? $v[0]);
        }
        // Klinik mitra hanya melaporkan ambang 4 kHz terburuk, bukan audiogram lengkap.
        if (isset($isian['AUD_K_4000'], $isian['AUD_L_4000'])) {
            $r['audio_4khz_max_db'] = (string) max($isian['AUD_K_4000'][0], $isian['AUD_L_4000'][0]);
        }
        $r['fpg_unit'] = $isian['GDP'][1] ?? 'mg/dL';
        $r['exam_type'] = 'Berkala';
        $r['clinic'] = $klinik;

        return $r;
    }

    private static function mhCsv(array $baris, string $pemisah = ','): string
    {
        $f = fopen('php://temp', 'r+');
        fputcsv($f, array_keys($baris[0]), $pemisah, '"', '');
        foreach ($baris as $r) fputcsv($f, array_values($r), $pemisah, '"', '');
        rewind($f);
        $isi = (string) stream_get_contents($f);
        fclose($f);

        return $isi;
    }

    /**
     * MCU berkala Hauling dari klinik mitra: diunggah sebagai pratinjau
     * lalu diterapkan — jalur Impor yang sama dengan layar.
     *
     * @return array<int, M\Pemeriksaan> indeks pekerja => pemeriksaan
     */
    private function mhImporHauling(array $pekerja): array
    {
        $baris = [];
        $tanggal = null;
        foreach ($this->mhJadwalan as $i => $daftar) {
            foreach ($daftar as $j) {
                if (!$j['impor']) continue;
                $w = $pekerja[$i];
                $tanggal = $j['tanggal'];
                $usia = MhKlinis::usia($w->tanggal_lahir, $j['tanggal']);
                $baris[] = $this->mhBarisCsv($w, $this->mhIsian($i, $j, $w), $j['tanggal']->toDateString(), $usia, $j['klinik']);
            }
        }
        if ($baris === []) return [];

        $nama = 'mcu-berkala-hauling-'.$tanggal->format('Y-m').'.csv';
        $unggah = $this->mhPada($tanggal->addDays(6), 9, 40);
        $terap = $this->mhPada($tanggal->addDays(6), 9, 52);
        $b = MhImpor::pratinjau($nama, self::mhCsv($baris), $this->c->id, $this->mhOrang['paramedis']?->id, MhRahma::KEBIJAKAN_TIDAK_DIHITUNG);
        M\Impor::withoutGlobalScopes()->whereKey($b->id)->update(['created_at' => $unggah, 'updated_at' => $unggah]);
        $this->mhCatat('paramedis', $unggah, 'impor', 'impor', $b->id, 'Pratinjau '.$nama.' · '.$b->baris.' baris · '.$b->diterima.' diterima · '.$b->ditolak.' ditolak');

        $hasil = MhImpor::terapkan($b->fresh(), $terap);
        M\Impor::withoutGlobalScopes()->whereKey($b->id)->update(['updated_at' => $terap]);
        $baru = M\Pemeriksaan::withoutGlobalScopes()->where('impor_id', $b->id)->orderBy('id')->get();
        M\Pemeriksaan::withoutGlobalScopes()->where('impor_id', $b->id)->update(['created_at' => $terap]);
        M\Observasi::withoutGlobalScopes()->whereIn('pemeriksaan_id', $baru->pluck('id'))->update(['created_at' => $terap, 'updated_at' => $terap]);
        $this->mhRapikanWaktu($baru->pluck('id')->all(), $terap);
        M\Pekerja::withoutGlobalScopes()->whereIn('id', $baru->pluck('pekerja_id'))->update(['updated_at' => $terap]);
        $this->mhCatat('paramedis', $terap, 'impor', 'impor', $b->id, 'Terapkan '.$nama.' · '.$hasil['dibuat'].' pemeriksaan · '.$hasil['dilewati'].' dilewati · '
            .$hasil['pekerja_baru'].' pekerja baru · '.count($hasil['urgent']).' URGENT');

        $indeks = collect($pekerja)->mapWithKeys(fn (M\Pekerja $w, int $i) => [$w->id => $i]);
        $hasil = [];
        foreach ($baru as $m) $hasil[$indeks[$m->pekerja_id]] = $m->refresh();

        return $hasil;
    }

    /**
     * Dua berkas lain: hasil MCU Geologi yang menunggu diterapkan (dua
     * baris ditolak beserta alasannya, satu pekerja baru), dan rekap
     * format lama yang dibatalkan karena kolom wajibnya tidak ada.
     */
    private function mhImporLain(array $pekerja): void
    {
        $h = $this->mhHari;
        $tanggal = $h->subDays(6);
        $baris = [];
        foreach ($pekerja as $i => $w) {
            if ($w->departemen !== 'Geologi & Survei' || $w->status !== 'Aktif' || ($this->mhJadwalan[$i] ?? []) === []) continue;
            $akhir = last($this->mhJadwalan[$i]);
            $j = ['tanggal' => $tanggal, 'ke' => $akhir['ke'] + 1, 'dari' => $akhir['dari'] + 1, 'klinik' => 'Klinik Rujukan Kota', 'impor' => true,
                'sebelum' => -$akhir['tanggal']->diffInDays($tanggal) / 365.25, 'tertua' => $akhir['tertua']];
            $usia = MhKlinis::usia($w->tanggal_lahir, $tanggal);
            $r = $this->mhBarisCsv($w, $this->mhIsian($i, $j, $w), $tanggal->toDateString(), $usia, $j['klinik']);
            if ($w->nama === 'Maya Sari Lubis') {
                $r['fpg_mgdl'] = self::mhAngka((float) $r['fpg_mgdl'] / 18.016, 1);
                $r['fpg_unit'] = 'mmol/L';
            }
            // Satuan tanpa aturan konversi: ditolak, tidak pernah dianggap mg/dL diam-diam.
            if ($w->nama === 'Kevin Tanoto') {
                $r['triglycerides_mgdl'] = self::mhAngka((float) $r['triglycerides_mgdl'] / 100, 2);
                $r['tg_unit'] = 'g/L';
            }
            $baris[] = $r;
        }
        if ($baris !== []) {
            $contoh = $baris[0];
            $baris[] = array_merge($contoh, ['employee_code' => 'MH-1507', 'display_name' => 'Bima Prasetya', 'job_role' => 'Surveyor', 'age_years' => '26',
                'sex_for_model' => 'M', 'bp_sys_mmhg' => '118', 'bp_dia_mmhg' => '74', 'weight_kg' => '64.2', 'waist_cm' => '76.0', 'smoking_status' => 'NEVER']);
            $baris[] = array_merge($contoh, ['employee_code' => 'MH-1508', 'display_name' => 'Reza Mahendra', 'job_role' => 'Sampler', 'age_years' => '29',
                'exam_date' => $h->addDay()->toDateString()]);
            $kolom = array_values(array_unique(array_merge(...array_map('array_keys', $baris))));
            $baris = array_map(fn ($r) => array_merge(array_fill_keys($kolom, ''), $r), $baris);
            $nama = 'mcu-berkala-geologi-'.$tanggal->format('Y-m').'.csv';
            $pada = $this->mhPada($h->subDays(2), 15, 10);
            $b = MhImpor::pratinjau($nama, self::mhCsv($baris), $this->c->id, $this->mhOrang['paramedis']?->id, MhRahma::KEBIJAKAN_TIDAK_DIHITUNG);
            M\Impor::withoutGlobalScopes()->whereKey($b->id)->update(['created_at' => $pada, 'updated_at' => $pada]);
            $this->mhCatat('paramedis', $pada, 'impor', 'impor', $b->id, 'Pratinjau '.$nama.' · '.$b->baris.' baris · '.$b->diterima.' diterima · '.$b->ditolak.' ditolak');
        }

        // Rekap format lama: kepala kolom berbahasa Indonesia, pemisah titik koma.
        $lama = [];
        foreach (array_values(array_filter($pekerja, fn (M\Pekerja $w) => $w->departemen === 'Pemeliharaan')) as $k => $w) {
            $lama[] = ['nrp' => $w->kode, 'nama' => $w->nama, 'tanggal_mcu' => $h->subDays(52 + $k)->format('d/m/Y'),
                'tekanan_darah' => (118 + 3 * $k).'/'.(76 + $k), 'gula_puasa' => (string) (88 + 2 * $k), 'kesimpulan' => 'Fit'];
        }
        $nama = 'rekap-mcu-pemeliharaan-format-lama.csv';
        $unggah = $this->mhPada($h->subDays(41), 8, 55);
        $batal = $this->mhPada($h->subDays(41), 9, 3);
        $b = MhImpor::pratinjau($nama, self::mhCsv($lama, ';'), $this->c->id, $this->mhOrang['paramedis']?->id, MhRahma::KEBIJAKAN_TIDAK_DIHITUNG);
        $b->forceFill(['status' => M\Impor::DIBATALKAN, 'data' => null])->save();
        M\Impor::withoutGlobalScopes()->whereKey($b->id)->update(['created_at' => $unggah, 'updated_at' => $batal]);
        $this->mhCatat('paramedis', $unggah, 'impor', 'impor', $b->id, 'Pratinjau '.$nama.' · '.$b->baris.' baris · '.$b->diterima.' diterima · '.$b->ditolak.' ditolak');
        $this->mhCatat('paramedis', $batal, 'impor', 'impor', $b->id, 'Batalkan pratinjau '.$nama);
    }

    /* ═══════════ antrean tindak lanjut ═══════════ */

    /**
     * Tugas yang lahir dari skor diselesaikan seperti di lapangan: yang
     * sudah melewati SLA-nya hampir semuanya selesai — sebagian kecil
     * terlambat — dan yang masih di dalam SLA terbuka, dijadwalkan, atau
     * sudah selesai. Tugas MCU terakhir pekerja yang ber-opsi `tugas`
     * nasibnya ditetapkan, supaya antrean selalu memperlihatkan URGENT
     * yang baru masuk, prioritas tinggi yang lewat SLA, dan yang
     * dijadwalkan — berapa pun hasil acak pekerja lainnya.
     *
     * @param array<int, list<M\Pemeriksaan>> $periksa
     */
    private function mhTugas(array $periksa): void
    {
        $kini = $this->mhKini->utc();
        $tetap = [];
        foreach (self::PEKERJA_MOHIS as $i => $b) {
            if (isset($b[7]['tugas']) && !empty($periksa[$i])) $tetap[last($periksa[$i])->id] = $b[7]['tugas'];
        }
        $this->mhSemai('tugas');
        $catatan = [
            MhPrioritas::URGENT => 'Pekerja dihubungi hari yang sama; konsultasi dokter dan rujukan spesialis sudah dijadwalkan.',
            MhPrioritas::TINGGI => 'Konsultasi dokter perusahaan selesai; edukasi dan rencana kontrol satu bulan.',
            MhPrioritas::TINJAU => 'Ditinjau dokter; edukasi gaya hidup, dipantau pada MCU berikutnya.',
        ];
        $tugas = M\TindakLanjut::withoutGlobalScopes()->where('company_id', $this->c->id)->orderBy('created_at')->orderBy('id')->get();
        foreach ($tugas as $t) {
            if (!$t->berjalan()) continue;
            $lahir = CarbonImmutable::instance($t->created_at)->utc();
            $tenggat = CarbonImmutable::instance($t->tenggat)->utc();
            $umur = $kini->getTimestamp() - $lahir->getTimestamp();
            $sla = max(3600, $tenggat->getTimestamp() - $lahir->getTimestamp());
            $acak = $this->mhAcak();

            $status = match (true) {
                isset($tetap[$t->pemeriksaan_id]) => match ($tetap[$t->pemeriksaan_id]) {
                    'dijadwalkan' => M\TindakLanjut::DIJADWALKAN,
                    'selesai' => M\TindakLanjut::SELESAI,
                    default => M\TindakLanjut::TERBUKA,   // terbuka, atau lewat: terbuka melewati SLA
                },
                $umur > $sla => $t->prioritas === MhPrioritas::TINJAU && $umur > 60 * 86400 && $acak < 0.05 ? M\TindakLanjut::BATAL : M\TindakLanjut::SELESAI,
                $t->prioritas === MhPrioritas::URGENT => M\TindakLanjut::TERBUKA,
                $t->prioritas === MhPrioritas::TINGGI => $acak < 0.45 ? M\TindakLanjut::SELESAI : ($acak < 0.75 ? M\TindakLanjut::DIJADWALKAN : M\TindakLanjut::TERBUKA),
                default => $acak < 0.3 ? M\TindakLanjut::SELESAI : ($acak < 0.65 ? M\TindakLanjut::DIJADWALKAN : M\TindakLanjut::TERBUKA),
            };
            if ($status === M\TindakLanjut::TERBUKA) continue;

            $selesai = null;
            if ($status !== M\TindakLanjut::DIJADWALKAN) {
                // 85 % dalam SLA; sisanya terlambat sampai 1,7 kali SLA — selama saat itu sudah lewat.
                $faktor = $this->mhAcak() < 0.85 ? 0.15 + 0.7 * $this->mhAcak() : 1.1 + 0.6 * $this->mhAcak();
                $selesai = $lahir->addSeconds((int) ($sla * $faktor));
                if ($selesai->greaterThan($kini->subHour())) $selesai = $lahir->addSeconds((int) (min($sla, $umur) * (0.15 + 0.6 * $this->mhAcak())));
                if ($selesai->greaterThan($kini->subHour())) {
                    if ($t->prioritas === MhPrioritas::URGENT) continue;
                    $selesai = null;
                    $status = M\TindakLanjut::DIJADWALKAN;
                }
            }
            $pada = $selesai ?? $lahir->addSeconds((int) max(600, min($sla * 0.3, $umur - 3600)));
            if ($pada->greaterThan($kini)) continue;
            $t->forceFill([
                'status' => $status,
                'selesai_pada' => $selesai,
                'selesai_oleh' => $selesai ? $this->mhOrang['dokter']?->id : null,
                'catatan' => match ($status) {
                    M\TindakLanjut::BATAL => 'Temuan sama dengan MCU sebelumnya yang sudah ditinjau; tidak perlu review ulang.',
                    M\TindakLanjut::DIJADWALKAN => 'Konsultasi dijadwalkan di klinik site.',
                    default => $catatan[$t->prioritas] ?? 'Ditinjau dokter.',
                },
                'updated_at' => $pada,
            ])->save();
            $w = M\Pekerja::withoutGlobalScopes()->find($t->pekerja_id);
            $this->mhCatat('dokter', $pada->subMinutes(18), 'lihat_rekam', 'pekerja', $w?->id,
                'Rekam '.($w?->kode ?? '-').' · pemeriksaan #'.$t->pemeriksaan_id, 'tindak_lanjut');
            $this->mhCatat('dokter', $pada, 'tindak_lanjut', 'tindak_lanjut', $t->id,
                'Tugas #'.$t->id.' ('.(MhPrioritas::LABEL[$t->prioritas] ?? $t->prioritas).') · '.($w?->kode ?? '-').' → '.M\TindakLanjut::STATUS[$status], 'tindak_lanjut');
        }
    }

    /* ═══════════ kelayakan kerja ═══════════ */

    /** Keputusan per MCU (bukan purna kerja), ditandatangani 1–4 hari sesudah hasilnya masuk. */
    private function mhKelayakan(array $pekerja, array $periksa): void
    {
        $kini = $this->mhKini->utc();
        foreach (self::PEKERJA_MOHIS as $i => $b) {
            $o = $b[7];
            $kasus = $o['kasus'] ?? null;
            $w = $pekerja[$i];
            $daftar = $periksa[$i] ?? [];
            $tunda = false;
            foreach ($daftar as $ke => $m) {
                $akhir = $ke === count($daftar) - 1;
                if ($m->jenis === 'Purna Kerja') continue;
                if ($akhir && in_array($o['jadwal'] ?? null, ['menunggu', 'baru'], true)) continue;

                $this->mhSemai('ttd:'.$i.':'.$ke);
                $masuk = CarbonImmutable::instance($m->created_at)->utc();
                $jeda = ($o['akhir'] ?? null) === 'lunak' && $akhir ? 2 : 1 + (int) floor($this->mhAcak() * 4);
                $pada = $this->mhPada(self::mhTanggal($masuk->setTimezone(Waktu::zona())->toDateString())->addDays($jeda), 9, 30 + (int) floor($this->mhAcak() * 300));
                if ($pada->greaterThanOrEqualTo($kini->subMinutes(5)) || $pada->lessThanOrEqualTo($masuk)) continue;

                [$status, $batas, $catatan] = $akhir ? $this->mhPutusan($kasus)
                    : ($kasus === 'kacamata' ? [M\Keputusan::TERBATAS, 'Wajib memakai kacamata koreksi saat mengoperasikan unit.', null] : [M\Keputusan::FIT, null, null]);
                $berlaku = match ($status) {
                    M\Keputusan::SEMENTARA => $pada->setTimezone(Waktu::zona())->addDays($kasus === 'hernia' ? 42 : 30)->toDateString(),
                    M\Keputusan::UNFIT => null,
                    default => self::mhTanggal($m->tanggal->toDateString())->addMonthsNoOverflow(12)->toDateString(),
                };
                $kerja = function () use ($w, $m, $status, $batas, $berlaku, $catatan, $pada, $akhir, $kasus) {
                    $k = $this->mhTandaTangan($w, $m, $status, $batas, $berlaku, $catatan, $pada);
                    if ($akhir) $this->mhAmandemen($w, $m, $k, $kasus);
                };
                // Sekali tertunda, keputusan berikutnya pekerja yang sama ikut tertunda supaya urutan versinya terjaga.
                $tunda = $tunda || $this->mhSesudahKunci($m->tanggal->toDateString(), $pada);
                $this->mhKerjakan($m->tanggal->toDateString(), $pada, $kerja, $tunda);
            }
        }
    }

    /** @return array{0: string, 1: ?string, 2: ?string} status, pembatasan, catatan klinis */
    private function mhPutusan(?string $kasus): array
    {
        return match ($kasus) {
            'osa' => [M\Keputusan::TERBATAS, 'Tidak dijadwalkan shift malam dan tidak mengoperasikan unit lebih dari 10 jam per hari sampai hasil polisomnografi keluar.',
                'STOP-BANG 6, ESS 13. Dirujuk polisomnografi.'],
            'hipertensi' => [M\Keputusan::SEMENTARA, null, 'TD 186/114 tanpa keluhan; terapi dimulai, kontrol dua minggu.'],
            'sts' => [M\Keputusan::TERBATAS, 'Wajib pelindung telinga ganda (earplug + earmuff) di area ≥ 95 dBA; paling lama 4 jam per shift di area crusher.',
                'STS OSHA telinga kanan; dievaluasi sebagai kasus PAK.'],
            'obstruksi' => [M\Keputusan::TERBATAS, 'Wajib respirator P100 yang sudah lulus uji kecocokan; tidak ditempatkan di area debu tanpa pengendalian teknis.',
                'Obstruksi sedang. Program berhenti merokok, rujuk spesialis paru.'],
            'silika' => [M\Keputusan::TERBATAS, 'Wajib respirator P100 di area crusher dan conveyor sampai hasil CT toraks keluar.', 'Pola restriksi ringan; suspek pneumokoniosis.'],
            'dm' => [M\Keputusan::TERBATAS, 'Tidak dijadwalkan shift malam; cek gula darah sebelum shift dan selalu membawa asupan glukosa di kabin.',
                'DM tipe 2, HbA1c 8,9 %. Optimalisasi terapi.'],
            'kacamata' => [M\Keputusan::TERBATAS, 'Wajib memakai kacamata koreksi saat mengoperasikan unit.', null],
            'hernia' => [M\Keputusan::SEMENTARA, null, 'Pasca herniorafi inguinal; pemulihan enam minggu tanpa angkat beban.'],
            'unfit' => [M\Keputusan::UNFIT, null, 'Bangkitan epilepsi berulang dalam tiga bulan terakhir; tidak memenuhi syarat jabatan safety-critical. Usulan penempatan non-operasional.'],
            'fev1' => [M\Keputusan::FIT, null, 'FEV1 turun lebih dari 15 % dari baseline. Berhenti merokok; spirometri ulang enam bulan.'],
            'niosh' => [M\Keputusan::FIT, null, 'Pergeseran ambang 4 kHz telinga kiri; audiometri ulang 30 hari.'],
            'ginjal' => [M\Keputusan::FIT, null, 'eGFR turun ke G3a dengan uACR A2; rujuk penyakit dalam, kontrol tiga bulan.'],
            'hati' => [M\Keputusan::FIT, null, 'FIB-4 di atas 2,67; USG hati dan rujuk penyakit dalam.'],
            default => [M\Keputusan::FIT, null, null],
        };
    }

    private function mhTandaTangan(M\Pekerja $w, M\Pemeriksaan $m, string $status, ?string $batas, ?string $berlaku, ?string $catatan, CarbonImmutable $pada): M\Keputusan
    {
        M\Keputusan::withoutGlobalScopes()->where('pekerja_id', $w->id)->where('aktif', true)->update(['aktif' => false, 'updated_at' => $pada]);
        $k = new M\Keputusan([
            'company_id' => $this->c->id, 'user_id' => $this->mhOrang['dokter']?->id, 'pekerja_id' => $w->id, 'pemeriksaan_id' => $m->id,
            'versi' => 1, 'status' => $status, 'pembatasan' => $batas, 'berlaku_sampai' => $berlaku, 'catatan_klinis' => $catatan,
            'penanda_tangan' => $this->mhNama('dokter'), 'ditandatangani_pada' => $pada, 'aktif' => true,
        ]);
        $k->created_at = $pada;
        $k->updated_at = $pada;
        $k->save();
        MhSinkron::kelayakan($k);
        M\Keputusan::withoutGlobalScopes()->whereKey($k->id)->update(['updated_at' => $pada]);
        $this->mhCatat('dokter', $pada->subMinutes(12), 'lihat_rekam', 'pekerja', $w->id, 'Rekam '.$w->kode.' · pemeriksaan #'.$m->id, 'kelayakan');
        $this->mhCatat('dokter', $pada, 'kelayakan', 'keputusan', $k->id,
            $w->kode.' · '.M\Keputusan::STATUS[$status].($berlaku ? ' · berlaku s.d. '.$berlaku : '').' · v1', 'kelayakan');

        return $k;
    }

    /** Amandemen yang memang terjadi pada kasus tertentu — versi lama tetap tersimpan. */
    private function mhAmandemen(M\Pekerja $w, M\Pemeriksaan $m, M\Keputusan $lama, ?string $kasus): void
    {
        $tgl = self::mhTanggal($m->tanggal->toDateString());
        $rencana = match ($kasus) {
            'osa' => [$this->mhPada($this->mhHari->subDays(10), 10, 25), M\Keputusan::FIT, null, $lama->berlaku_sampai?->toDateString(),
                'Polisomnografi: OSA sedang, terkontrol dengan CPAP; kepatuhan empat minggu baik. Pembatasan dicabut.'],
            'hipertensi' => [$this->mhPada($tgl->addDays(34), 11, 5), M\Keputusan::TERBATAS,
                'Tidak bekerja di ketinggian lebih dari 1,8 m dan lembur paling lama 2 jam per hari sampai TD terkontrol; kontrol bulanan ke klinik site.',
                $tgl->addDays(34 + 90)->toDateString(), 'TD 142/88 dengan terapi pada kontrol kedua; layak kembali bekerja dengan pembatasan.'],
            'jantung' => [$this->mhPada($this->mhHari->subDays(4), 13, 40), M\Keputusan::TERBATAS,
                'Tidak bekerja di ketinggian dan tidak mengangkat beban lebih dari 20 kg sampai evaluasi kardiologi selesai.',
                $lama->berlaku_sampai?->toDateString(), 'Hasil uji latih jantung rujukan positif iskemia; pembatasan sementara sambil menunggu kardiologi.'],
            default => null,
        };
        if ($rencana === null) return;
        [$pada, $status, $batas, $berlaku, $alasan] = $rencana;
        if ($pada->lessThanOrEqualTo(CarbonImmutable::instance($lama->ditandatangani_pada)) || $pada->greaterThanOrEqualTo($this->mhKini->utc())) return;

        $this->mhKerjakan($m->tanggal->toDateString(), $pada, function () use ($w, $m, $lama, $pada, $status, $batas, $berlaku, $alasan) {
            M\Keputusan::withoutGlobalScopes()->whereKey($lama->id)->update(['aktif' => false, 'updated_at' => $pada]);
            $k = new M\Keputusan([
                'company_id' => $this->c->id, 'user_id' => $this->mhOrang['dokter']?->id, 'pekerja_id' => $w->id, 'pemeriksaan_id' => $m->id,
                'versi' => $lama->versi + 1, 'status' => $status, 'pembatasan' => $batas, 'berlaku_sampai' => $berlaku, 'catatan_klinis' => null,
                'menggantikan_id' => $lama->id, 'alasan_amandemen' => $alasan,
                'penanda_tangan' => $this->mhNama('dokter'), 'ditandatangani_pada' => $pada, 'aktif' => true,
            ]);
            $k->created_at = $pada;
            $k->updated_at = $pada;
            $k->save();
            MhSinkron::kelayakan($k);
            M\Keputusan::withoutGlobalScopes()->whereKey($k->id)->update(['updated_at' => $pada]);
            $this->mhCatat('dokter', $pada, 'amandemen', 'keputusan', $k->id,
                $w->kode.' · v'.$lama->versi.' → v'.$k->versi.' · '.M\Keputusan::STATUS[$status], 'kelayakan');
        });
    }

    /* ═══════════ PAK tujuh langkah ═══════════ */

    private function mhKasusPak(array $pekerja, array $periksa, array $ukur): void
    {
        $siapa = fn (string $kasus) => array_key_first(array_filter(self::PEKERJA_MOHIS, fn ($b) => ($b[7]['kasus'] ?? null) === $kasus));
        $ukurDari = function (string $seg, array $agen, CarbonImmutable $sebelum) use ($ukur): array {
            return collect($ukur)
                ->filter(fn (M\Pajanan $u) => $u->seg === $seg && in_array($u->agen, $agen, true) && $u->tanggal->toDateString() <= $sebelum->toDateString())
                ->sortByDesc(fn (M\Pajanan $u) => $u->tanggal->toDateString().sprintf('%08d', $u->id))
                ->groupBy('agen')->flatMap(fn ($g) => $g->take(2))->values()
                ->map(fn (M\Pajanan $u) => ['id' => $u->id, 'tanggal' => $u->tanggal->toDateString(), 'seg' => $u->seg, 'departemen' => $u->departemen,
                    'lokasi' => $u->lokasi, 'agen' => $u->agen, 'nilai' => (float) $u->nilai, 'satuan' => $u->satuan, 'nab' => (float) $u->nab, 'rasio' => (float) $u->rasio])
                ->all();
        };
        $mcuAkhir = fn (int $i) => self::mhTanggal(last($periksa[$i])->tanggal->toDateString());
        $h = $this->mhHari;

        $kasus = [];
        $i = $siapa('sts');
        $buka = $mcuAkhir($i)->addDays(7);
        $kasus[] = [$i, $buka, 'Gangguan pendengaran akibat bising (NIHL) bilateral, dominan telinga kanan.', 'H83.3', M\Pak::KELOMPOK[0],
            ['ukur' => $ukurDari('Crusher & Conveyor', ['Bising'], $buka), 'uraian' => 'Bekerja di area primary crusher ±15 tahun, 8 jam per shift.'],
            [3 => 'Pola audiogram khas NIHL: penurunan ambang dominan 3–6 kHz bilateral dengan notch 4 kHz, sejalan dengan riwayat kerja di area crusher.',
                4 => 'Dosis bising harian 5–10 kali NAB (93–96 dBA, 8 jam) pada SEG Crusher & Conveyor; pemakaian pelindung telinga tidak konsisten sebelum program konservasi pendengaran berjalan.',
                5 => 'Tidak ada riwayat otitis kronis, trauma kepala, atau obat ototoksik. Usia 49 tahun — komponen presbikusis kecil.',
                6 => 'Tidak ada hobi menembak atau bermusik keras; tidak bekerja sampingan di bengkel atau tempat las.'],
            'cukup', [M\Pak::PAK, 'Ketujuh langkah terpenuhi: diagnosis klinis NIHL, pajanan bising terukur jauh di atas NAB, hubungan dan besarnya pajanan cukup, faktor individu dan pajanan di luar pekerjaan tidak dominan.', $buka->addDays(21)]];

        $i = $siapa('silika');
        $buka = $mcuAkhir($i)->addDays(6);
        $kasus[] = [$i, $buka, 'Suspek pneumokoniosis (silikosis) — pola restriksi ringan, foto toraks ILO 1/0.', 'J62.8', M\Pak::KELOMPOK[1],
            ['ukur' => $ukurDari('Crusher & Conveyor', ['Silika kristalin', 'Debu respirabel'], $buka), 'uraian' => 'Supervisor plant 19 tahun, banyak di area transfer point conveyor.'],
            [3 => 'Foto toraks ILO 1/0 dengan opasitas kecil di lapangan atas; spirometri restriksi ringan. Menunggu CT toraks resolusi tinggi.'],
            null, null];

        $i = $siapa('punggung');
        $buka = $h->subDays(95);
        $kasus[] = [$i, $buka, 'Nyeri punggung bawah mekanik kronis.', 'M54.5', M\Pak::KELOMPOK[1],
            ['ukur' => [], 'uraian' => 'Postur membungkuk saat penggantian komponen undercarriage ±2 jam per hari; beban di atas 20 kg diangkat dengan hoist.'],
            [3 => 'Nyeri mekanik tanpa defisit neurologis; MRI menunjukkan protrusi diskus L4–L5 ringan.',
                4 => 'Beban angkat manual di bawah batas yang dianjurkan; durasi postur janggal pendek dan diselingi istirahat.',
                5 => 'IMT normal, tidak merokok. Riwayat cedera punggung dua kali saat balap motor trail.',
                6 => 'Aktif balap motor trail setiap akhir pekan sejak empat tahun lalu — pajanan di luar pekerjaan yang dominan.'],
            'tidak', [M\Pak::BUKAN, 'Besarnya pajanan kerja tidak cukup dan pajanan di luar pekerjaan dominan; ditangani sebagai penyakit umum dengan program ergonomi kerja.', $buka->addDays(25)]];

        $i = $siapa('dermatitis');
        $buka = $h->subDays(30);
        $kasus[] = [$i, $buka, 'Dermatitis kontak pada kedua tangan, suspek iritan pelarut dan oli.', 'L24.2', M\Pak::KELOMPOK[1],
            ['ukur' => $ukurDari('Mekanik Workshop', ['Kimia'], $buka), 'uraian' => 'Mencuci komponen dengan pelarut tanpa sarung tangan nitril ±1 jam per hari.'],
            [3 => 'Lesi eritematosa-skuamosa di punggung tangan dan sela jari, membaik saat cuti.'],
            null, [M\Pak::RUJUK, 'Perlu uji tempel (patch test) untuk membedakan dermatitis kontak iritan dan alergi sebelum penetapan.', $buka->addDays(18)]];

        $i = $siapa('niosh');
        $kasus[] = [$i, $h->subDays(3), 'Suspek NIHL dini — pergeseran ambang 4 kHz telinga kiri (peringatan NIOSH).', 'H83.3', M\Pak::KELOMPOK[0], null, [], null, null];

        // Nomor kasus mengikuti urutan dibukanya.
        usort($kasus, fn ($a, $b) => $a[1]->getTimestamp() <=> $b[1]->getTimestamp());
        $nomor = [];
        foreach ($kasus as [$i, $buka, $diagnosis, $icd, $kelompok, $pajanan, $langkah, $cukup, $tetap]) {
            $tahun = $buka->format('Y');
            $nomor[$tahun] = ($nomor[$tahun] ?? 0) + 1;
            $this->mhPak($pekerja[$i], sprintf('PAK-%s-%03d', $tahun, $nomor[$tahun]), $buka, $diagnosis, $icd, $kelompok, $pajanan, $langkah, $cukup, $tetap);
        }
    }

    /**
     * @param ?array{0: string, 1: string, 2: CarbonImmutable} $tetap keputusan, dasar, tanggal penetapan (zona tambang)
     */
    private function mhPak(M\Pekerja $w, string $nomor, CarbonImmutable $buka, string $diagnosis, string $icd, string $kelompok, ?array $pajanan, array $langkah, ?string $cukup, ?array $tetap): void
    {
        $kini = $this->mhKini->utc();
        $dibuka = $this->mhPada($buka, 10, 15);
        if ($dibuka->greaterThanOrEqualTo($kini)) return;
        $p = new M\Pak([
            'company_id' => $this->c->id, 'user_id' => $this->mhOrang['dokter']?->id, 'pekerja_id' => $w->id,
            'nomor' => $nomor, 'tanggal' => $buka->toDateString(), 'diagnosis' => $diagnosis, 'icd10' => $icd, 'kelompok' => $kelompok, 'status' => 'draf',
            'pajanan' => $pajanan, 'langkah' => $langkah === [] ? null : $langkah, 'pajanan_cukup' => $cukup,
        ]);
        $p->langkah_selesai = $p->hitungLangkah();
        $diisi = $langkah !== [] || $pajanan !== null;
        $ubah = $diisi ? $this->mhPada($buka->addDays(max(1, min(9, $tetap ? (int) ($buka->diffInDays($tetap[2]) / 2) : 2))), 14, 30) : $dibuka;
        if ($ubah->greaterThan($kini)) $ubah = $kini;
        $p->created_at = $dibuka;
        $p->updated_at = $ubah;
        $p->save();

        $this->mhCatat('dokter', $dibuka, 'pak', 'pak', $p->id, $p->nomor.' · '.$w->kode.' · kasus dibuka', 'pak');
        if ($ubah->greaterThan($dibuka)) {
            $this->mhCatat('dokter', $ubah->subMinutes(25), 'lihat_rekam', 'pak', $p->id, $p->nomor.' · '.$w->kode, 'pak');
            $this->mhCatat('dokter', $ubah, 'pak', 'pak', $p->id, $p->nomor.' · langkah '.min(6, $p->hitungLangkah()).'/6 terisi', 'pak');
        }
        if ($tetap === null) return;

        [$keputusan, $dasar, $tgl] = $tetap;
        $pada = $this->mhPada($tgl, 11, 20);
        if ($pada->lessThanOrEqualTo($ubah) || $pada->greaterThanOrEqualTo($kini)) return;
        $this->mhKerjakan($p->tanggal->toDateString(), $pada, function () use ($p, $w, $keputusan, $dasar, $pada) {
            $l = $p->langkah ?? [];
            $l[7] = $dasar;
            $final = $keputusan !== M\Pak::RUJUK;
            $p->fill(['langkah' => $l, 'keputusan' => $keputusan, 'status' => $final ? 'ditetapkan' : 'dirujuk',
                'ditetapkan_oleh' => $this->mhOrang['dokter']?->id, 'penetap' => $this->mhNama('dokter'), 'ditetapkan_pada' => $pada]);
            $p->langkah_selesai = $p->hitungLangkah();
            $p->updated_at = $pada;
            $p->save();
            MhSinkron::pak($p);
            M\Pak::withoutGlobalScopes()->whereKey($p->id)->update(['updated_at' => $pada]);
            $this->mhCatat('dokter', $pada, 'tetapkan_pak', 'pak', $p->id, $p->nomor.' · '.$w->kode.' · '.M\Pak::KEPUTUSAN[$keputusan], 'pak');
        });
    }

    /* ═══════════ aktivitas lain di jejak audit ═══════════ */

    /** Rekam yang dibuka untuk review, ekspor register, dan akses yang ditolak. */
    private function mhAktivitas(array $pekerja, array $periksa): void
    {
        $h = $this->mhHari;
        $jumlah = count($pekerja);
        for ($d = 58, $n = 0; $d >= 1; $d -= 3, $n++) {
            $i = ($n * 17) % $jumlah;
            if (empty($periksa[$i])) continue;
            $w = $pekerja[$i];
            $this->mhCatat($n % 3 === 0 ? 'paramedis' : 'dokter', $this->mhPada($h->subDays($d), 10 + $n % 6, ($n * 11) % 50), 'lihat_rekam', 'pekerja', $w->id,
                'Rekam '.$w->kode.' · pemeriksaan #'.last($periksa[$i])->id, 'review_klinis');
        }
        $this->mhCatat('pengelola', $this->mhPada($h->subDays(40), 16, 5), 'ekspor', 'pekerja', null, 'Ekspor CSV Data Pekerja');
        $this->mhCatat('hse', $this->mhPada($h->subDays(12), 15, 35), 'ekspor', 'pajanan', null, 'Ekspor CSV Pengukuran Pajanan');
        $this->mhCatat('hse', $this->mhPada($h->subDays(2), 8, 20), 'ekspor', 'pajanan', null, 'Ekspor CSV Pengukuran Pajanan');

        if ($this->mhOrang['tolak'] !== null) {
            $this->mhCatat('tolak', $this->mhPada($h->subDays(19), 13, 2), 'akses_ditolak', null, null, 'Butuh hak klinis · GET /mohis/pekerja/'.$pekerja[1]->id);
            $this->mhCatat('tolak', $this->mhPada($h->subDays(19), 13, 4), 'akses_ditolak', null, null, 'Butuh hak klinis · GET /mohis/antrean');
            $this->mhCatat('tolak', $this->mhPada($h->subDays(6), 9, 47), 'akses_ditolak', null, null, 'Butuh hak klinis · GET /mohis/kohort');
        }
    }
}
