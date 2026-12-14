<?php

namespace App\Support;

use App\Models\Investigasi\{Insiden, Tindakan as TindakanInvestigasi};
use App\Models\Pembelian\Pesanan as PesananBeli;
use App\Models\Enrollment;
use App\Models\User as PenggunaSitus;
use App\Models\{Pjp, PjpLaporan as LaporanPjp};
use App\Models\Hr\Absensi as HrAbsensi;
use App\Models\Hr\Roster as HrRoster;
use App\Models\Miners\{Alur as MnrAlur, Pekerja as MnrPekerja, Permit as MnrPermit};
use App\Models\Mohis\{Keputusan as MohisKeputusan, Pekerja as MohisPekerja};
use App\Support\Miners\Keadaan;
use App\Models\{
    AngkutMuatan, BiayaRealisasi, Document, EnvAudit, GeoBacaan, GudangBarang,
    HazardReport, Inspection, IzinKerja, KoObject, LedakRencana,
    LingkunganPantau, MineOperationalRecord, MinerbaConservationRecord,
    Procedure, SmkpAudit, SmkpFinding,
    TpkkpAssessment, WaterLog, WorkOrder, EnergyFuelLog
};
use Illuminate\Support\Carbon;

/**
 * Keadaan tiap modul, untuk dasbor.
 *
 * SATU ANGKA PER MODUL, DAN ANGKA ITU SELALU "BERAPA YANG PERLU
 * DIKERJAKAN". Bukan berapa banyak datanya. Dasbor yang menampilkan
 * "1.482 catatan angkutan" memberitahu bahwa modulnya dipakai, dan
 * tidak memberitahu apa pun yang dapat ditindaklanjuti; yang membuka
 * dasbor pagi hari menanyakan sesuatu yang lain — apa yang harus saya
 * urus hari ini.
 *
 * NOL ADALAH JAWABAN YANG BAIK, dan karena itu ditampilkan hijau, bukan
 * disembunyikan. Modul yang menghilang saat semuanya beres membuat
 * orang tidak dapat membedakan "tidak ada masalah" dari "tidak ada
 * datanya" — dan kedua keadaan itu menuntut tindakan yang berbeda.
 *
 * TIAP ANGKA PUNYA ATURAN YANG TERTULIS. Aturannya sengaja sederhana
 * dan dapat diperiksa dari satu baris kueri; ambang yang rumit di
 * dasbor adalah ambang yang tidak dipercaya orang, sebab tidak ada yang
 * dapat memeriksanya tanpa membaca kode.
 */
final class Dasbor
{
    /** Ambang "sudah dekat" untuk berkas berjangka, sama dengan kartu. */
    private const DEKAT_HARI = 30;

    /**
     * Keadaan seluruh modul yang boleh dilihat pengguna ini.
     *
     * Disaring lewat Menu::kunciTerlihat() — modul yang tidak ada di
     * bilah sampingnya tidak muncul di dasbornya. Ubin yang mengarah ke
     * halaman yang menolak membukanya lebih buruk daripada ubin yang
     * tidak ada. (Di Cloud pilar Pembelian dilebur ke Dashboard, tetapi
     * ubin uang masuknya tetap milik admin — Update 34.)
     *
     * @return list<array<string,mixed>>
     */
    public static function modul($pengguna): array
    {
        $boleh = Menu::kunciTerlihat($pengguna);

        $menu = Menu::all();

        return array_values(array_map(
            /* Ikonnya diambil dari bilah samping modul itu sendiri,
               bukan dari daftar ikon tersendiri. Ubin yang memakai ikon
               berbeda dari ikon sampingnya memaksa orang mempelajari dua
               lambang untuk satu modul — dan daftar ikon kedua adalah
               tempat pertama yang tertinggal saat modulnya berubah. */
            fn (array $m) => $m + [
                'ikon'      => $menu[$m['modul']]['icon'] ?? null,
                'ikonPadat' => IkonPadat::untuk($m['modul']),
            ],
            array_values(array_filter(
                [...self::semua(), ...self::beralur()],
                fn (array $m) => in_array($m['modul'], $boleh, true),
            )),
        ));
    }

    /**
     * Ubin per modul.
     *
     * `nilai` selalu jumlah yang perlu dikerjakan, `total` jumlah
     * seluruhnya sebagai pembanding, dan `nada` menentukan warnanya:
     * gawat bila menuntut hari ini, ingat bila menuntut minggu ini,
     * baik bila tidak ada.
     *
     * @return list<array<string,mixed>>
     */
    private static function semua(): array
    {
        $kini = Carbon::now();

        return [
            /* ═══ investigasi ═══
             *
             * Dua ubin, dan keduanya menyebut KELALAIAN, bukan jumlah.
             * "24 insiden tercatat" tidak menuntut apa pun dari
             * pembacanya; insiden yang belum ditriase dan tindakan
             * perbaikan yang lewat tenggat menuntut. */
            [
                'modul' => 'investigasi', 'nama' => 'Insiden Belum Ditriase',
                'ket'   => 'Levelnya belum dinilai siapa pun',
                'nilai' => Insiden::whereNull('level_investigasi')->count(),
                'total' => Insiden::count(),
                'rute'  => 'investigasi.insiden', 'nada' => 'serius',
            ],
            [
                'modul' => 'investigasi', 'nama' => 'Tindakan Perbaikan Telat',
                'ket'   => 'Lewat tenggat, investigasinya tertahan',
                'nilai' => TindakanInvestigasi::whereIn('status', ['terbuka', 'berjalan'])
                    ->whereNotNull('tenggat')->whereDate('tenggat', '<', $kini)->count(),
                'total' => TindakanInvestigasi::count(),
                'rute'  => 'investigasi.dasbor', 'nada' => 'gawat',
            ],

            /* ═══ perusahaan jasa ═══
             *
             * Dua ubin, dan keduanya menuntut tindakan orang yang
             * berbeda: yang pertama menuntut mitranya mengirim, yang
             * kedua menuntut pemegang IUP membuka dan menilai apa yang
             * sudah dikirim. Digabung menjadi satu "kepatuhan
             * pelaporan", tidak satu pun dari keduanya terpanggil.
             *
             * Keduanya dihitung dengan kueri, bukan dengan memuat tiap
             * mitra lalu menjumlahkan skornya di PHP. Skor achievement
             * memerlukan tiga relasi per mitra, dan menaruhnya di ubin
             * dasbor berarti membayarnya pada tiap kali dasbor dibuka —
             * pada halaman yang justru harus terbuka cepat. */
            [
                'modul' => 'pjp', 'nama' => 'Laporan Bulanan Menunggak',
                'ket'   => 'Lewat tanggal '.LaporanPjp::BATAS_TANGGAL_LAPORAN.', belum diterima',
                'nilai' => Pjp::belumLaporanBulananBulanIni()->count(),
                'total' => Pjp::where('status', '!=', 'tidak_aktif')->count(),
                'rute'  => 'pjp.pelaporan', 'nada' => 'gawat',
            ],
            [
                'modul' => 'pjp', 'nama' => 'Dokumen Belum Dinilai',
                'ket'   => 'Sudah diunggah, kesesuaian isinya belum diperiksa',
                'nilai' => LaporanPjp::whereNull('kesesuaian_isi')->count(),
                'total' => LaporanPjp::count(),
                'rute'  => 'pjp.pelaporan', 'nada' => 'serius',
            ],

            /* ═══ uang masuk ═══
               Dua ubin, dan keduanya menuntut tindakan orang yang
               berbeda: yang pertama menunggu penjual memeriksa bukti,
               yang kedua menunggu pembeli membayar. Digabung menjadi
               satu angka "tagihan berjalan", tidak satu pun dari kedua
               tindakan itu terpanggil. */
            [
                'modul' => 'pembelian', 'nama' => 'Bukti Menunggu Diperiksa',
                'ket'   => 'Pembeli sudah mengirim bukti, belum diverifikasi',
                'nilai' => PesananBeli::where('status', PesananBeli::MENUNGGU_VERIFIKASI)->count(),
                'total' => PesananBeli::count(),
                'rute'  => 'pembelian.daftar', 'nada' => 'serius',
            ],
            [
                'modul' => 'pembelian', 'nama' => 'Tagihan Belum Dibayar',
                'ket'   => 'Sudah dikirim, menunggu pembayaran',
                'nilai' => PesananBeli::where('status', PesananBeli::MENUNGGU_BAYAR)->count(),
                'total' => PesananBeli::count(),
                'rute'  => 'pembelian.daftar', 'nada' => 'ingat',
            ],

            /* ═══ orang ═══ */
            [
                'modul' => 'miners', 'nama' => 'Masa Berlaku Berkas',
                'ket'   => 'MCU, permit, atau SIMPER sudah lewat',
                'nilai' => self::berkasHabis(),
                'total' => MnrPekerja::count(),
                'rute'  => 'miners.kedaluwarsa', 'nada' => 'gawat',
            ],
            [
                'modul' => 'miners', 'nama' => 'Kartu Menunggu Tinjauan',
                'ket'   => 'Diajukan, belum diputus',
                'nilai' => MnrPermit::query()->whereIn('id', MnrAlur::query()
                    ->where('dokumen', 'permit')->where('keadaan', 'menunggu')
                    ->select('dokumen_id'))->count(),
                'total' => MnrPermit::count(),
                'rute'  => 'miners.riwayat.mine-permit', 'nada' => 'ingat',
            ],

            /* MOHIS: hanya angka yang boleh dilihat SEMUA peran MOHIS,
               termasuk HR — status kelayakan, bukan diagnosis atau
               skor. Rutenya dasbor MOHIS: peran tanpa hak agregat
               dialihkan ke pintunya sendiri, jadi tidak ada yang
               mendarat di halaman yang menolaknya. */
            [
                'modul' => 'mohis', 'nama' => 'Kelayakan Kerja Kedaluwarsa',
                'ket'   => 'Masa berlaku lewat, perlu keputusan dokter baru',
                'nilai' => MohisKeputusan::query()->where('aktif', true)
                    ->whereDate('berlaku_sampai', '<', $kini)
                    ->whereIn('pekerja_id', MohisPekerja::query()->where('status', 'Aktif')->select('id'))->count(),
                'total' => MohisKeputusan::query()->where('aktif', true)
                    ->whereIn('pekerja_id', MohisPekerja::query()->where('status', 'Aktif')->select('id'))->count(),
                'rute'  => 'mohis.index', 'nada' => 'serius',
            ],

            [
                'modul' => 'hris', 'nama' => 'Roster Terhalang Berkas',
                'ket'   => 'Hari kerja terjadwal yang berkasnya tidak berlaku',
                'nilai' => HrRoster::query()->bekerja()->whereNotNull('halangan')
                    ->where('tanggal', '>=', \App\Support\Waktu::kini()->startOfDay()->toDateString())
                    ->count(),
                'total' => HrRoster::query()->bekerja()
                    ->where('tanggal', '>=', \App\Support\Waktu::kini()->startOfDay()->toDateString())
                    ->count(),
                'rute'  => 'hris.roster.index', 'nada' => 'gawat',
            ],

            /* Yang dihitung adalah KETIDAKCOCOKAN, bukan kehadiran.
               Angka "berapa yang hadir" tidak menuntut tindakan apa
               pun; angka "berapa hari kerja terjadwal yang tidak ada
               orangnya" menuntutnya hari itu juga. */
            [
                'modul' => 'hris', 'nama' => 'Absensi Tak Cocok Roster',
                'ket'   => 'Hari kerja terjadwal yang kosong, dan hari libur yang dikerjakan',
                'nilai' => HrAbsensi::query()
                    ->whereIn('keadaan', ['absen', 'luar_roster'])
                    ->where('tanggal', '>=', \App\Support\Waktu::kini()->subDays(30)->startOfDay()->toDateString())
                    ->count(),
                'total' => HrAbsensi::query()
                    ->where('tanggal', '>=', \App\Support\Waktu::kini()->subDays(30)->startOfDay()->toDateString())
                    ->count(),
                'rute'  => 'hris.absensi.index', 'nada' => 'gawat',
            ],

            /* ═══ bahaya dan inspeksi ═══ */
            [
                'modul' => 'hazrep', 'nama' => 'Hazard Report',
                'ket'   => 'Laporan bahaya belum ditutup',
                'nilai' => HazardReport::where('status', '<>', 'Closed')->count(),
                'total' => HazardReport::count(),
                'rute'  => 'hazard.index', 'nada' => 'gawat',
            ],
            [
                'modul' => 'hazrep', 'nama' => 'Inspeksi',
                'ket'   => 'Inspeksi masih berjalan',
                'nilai' => Inspection::where('status', '<>', 'Selesai')->count(),
                'total' => Inspection::count(),
                'rute'  => 'inspeksi.index', 'nada' => 'ingat',
            ],

            /* ═══ keselamatan operasi ═══ */
            [
                'modul' => 'ko', 'nama' => 'Keselamatan Operasi',
                'ket'   => 'Objek lewat jadwal perawatan',
                'nilai' => KoObject::whereNotNull('pm_berikutnya')
                    ->whereDate('pm_berikutnya', '<', $kini)->count(),
                'total' => KoObject::count(),
                'rute'  => 'ko.index', 'nada' => 'gawat',
            ],

            /* ═══ sistem manajemen ═══ */
            [
                'modul' => 'smkp', 'nama' => 'Temuan SMKP',
                'ket'   => 'Temuan audit belum ditutup',
                'nilai' => SmkpFinding::where('status', '<>', 'Closed')->count(),
                'total' => SmkpFinding::count(),
                'rute'  => 'smkp.index', 'nada' => 'ingat',
            ],
            [
                'modul' => 'tpkkp', 'nama' => 'Safety Maturity',
                'ket'   => 'Penilaian PTPKKP tercatat',
                'nilai' => TpkkpAssessment::count(),
                'total' => TpkkpAssessment::count(),
                'rute'  => 'tpkkp.index', 'nada' => 'kabar',
            ],
            [
                'modul' => 'dokumen', 'nama' => 'ISO & Dokumen',
                'ket'   => 'Lewat masa tinjau',
                'nilai' => Document::where('status', 'berlaku')->whereNotNull('tanggal_tinjau')
                    ->whereDate('tanggal_tinjau', '<', $kini)->count(),
                'total' => Document::count(),
                'rute'  => 'dokumen.index', 'nada' => 'ingat',
            ],

            /* ═══ izin kerja ═══
               Izin yang jam selesainya sudah lewat tetapi belum ditutup.
               Bukan izin yang "masih aktif" — izin aktif memang sedang
               dipakai orang; yang berbahaya izin yang pekerjaannya sudah
               usai sementara area masih tercatat terisolasi. */
            [
                'modul' => 'izin', 'nama' => 'Izin Kerja',
                'ket'   => 'Lewat jam selesai, belum ditutup',
                'nilai' => IzinKerja::whereNull('ditutup_pada')
                    // Jam selesai disimpan sebagai jam setempat (JamSetempat).
                    ->whereNotNull('selesai')->where('selesai', '<', Waktu::kini())->count(),
                'total' => IzinKerja::count(),
                'rute'  => 'izin.index', 'nada' => 'gawat',
            ],

            /* ═══ lingkungan ═══
               Dihitung saat dibaca, terhadap ambang yang berlaku
               sekarang: baku mutu berubah, dan nilai yang tersimpan
               tidak ikut berubah bersamanya. */
            [
                'modul' => 'lingkungan', 'nama' => 'Lingkungan',
                'ket'   => 'Hasil pantau melampaui baku mutu',
                'nilai' => self::pantauMelanggar(),
                'total' => LingkunganPantau::count(),
                'rute'  => 'lingkungan.index', 'nada' => 'gawat',
            ],
            /* Audit Kinerja Lingkungan yang dibuka tetapi belum
               diselesaikan. Sejajar dengan "Kursus Belum Selesai":
               pekerjaan yang sudah dimulai dan menunggu orangnya. Tanpa
               ubin ini auditnya tidak tampak di dasbor sama sekali, dan
               modul yang tidak tampak disangka tidak ada. */
            [
                'modul' => 'lingkungan', 'nama' => 'Audit Lingkungan Belum Selesai',
                'ket'   => 'Audit Kinerja Lingkungan masih berjalan',
                'nilai' => EnvAudit::where('status', 'Berjalan')->count(),
                'total' => EnvAudit::count(),
                'rute'  => 'audit-lingkungan.index', 'nada' => 'ingat',
            ],

            /* ═══ logistik ═══ */
            [
                'modul' => 'gudang', 'nama' => 'Gudang',
                'ket'   => 'Barang habis atau menipis',
                'nilai' => self::stokTipis(),
                'total' => GudangBarang::count(),
                'rute'  => 'gudang.barang', 'nada' => 'ingat',
            ],

            /* ═══ pemeliharaan ═══ */
            [
                'modul' => 'maintenance', 'nama' => 'Pemeliharaan',
                'ket'   => 'Work order belum selesai',
                'nilai' => WorkOrder::where('status', '<>', 'selesai')->count(),
                'total' => WorkOrder::count(),
                'rute'  => 'maintenance.index', 'nada' => 'ingat',
            ],

            /* ═══ learning center ═══
             *
             * Dua modul sebelumnya tidak punya satu ubin pun di dasbor —
             * LMS dan Personalia — sehingga ringkasan situs diam sama
             * sekali tentang keduanya. Diam bukan berarti aman: kursus
             * wajib yang tidak pernah diselesaikan adalah kelalaian yang
             * sama seriusnya dengan izin kerja yang lewat jam. */
            [
                'modul' => 'lms', 'nama' => 'Kursus Belum Selesai',
                'ket'   => 'Sudah didaftarkan, belum tuntas',
                'nilai' => Enrollment::where('status', '<>', 'finished')->count(),
                'total' => Enrollment::count(),
                'rute'  => 'courses.index', 'nada' => 'ingat',
            ],

            /* ═══ personalia ═══ */
            [
                'modul' => 'personalia', 'nama' => 'Akun Belum Aktif',
                'ket'   => 'Terdaftar, belum dapat dipakai masuk',
                'nilai' => PenggunaSitus::where('active', false)->count(),
                'total' => PenggunaSitus::count(),
                'rute'  => 'personalia.index', 'nada' => 'ingat',
            ],
        ];
    }

    /**
     * Modul yang catatannya menempuh alur tinjauan yang sama.
     *
     * Kesembilan modul ini tidak punya "temuan" atau "jatuh tempo"
     * sendiri; yang menuntut tindakan di sana selalu bentuk yang sama —
     * catatan yang sudah diajukan dan menunggu diputus, dan draf yang
     * belum diajukan sama sekali. Menyatukannya bukan penyeragaman demi
     * kerapian: itu memang satu pekerjaan yang sama, dikerjakan orang
     * yang sama, dari satu tempat.
     *
     * Menampilkan jumlah CATATAN sebagai gantinya — "1.482 penimbangan"
     * — memberitahu bahwa modulnya dipakai dan tidak memberitahu apa pun
     * yang dapat ditindaklanjuti.
     *
     * Nilai keempat menyatakan apakah catatannya menempuh alur tinjauan.
     * Ditulis di sini, bukan ditanyakan ke skema saat dasbor dibuka:
     * pertanyaan itu satu kueri per modul untuk sesuatu yang tidak
     * pernah berubah di antara dua penyebaran.
     *
     * @return array<string,array{0:class-string,1:string,2:string,3:bool}>
     */
    private const BERALUR = [
        'operasi'    => [MineOperationalRecord::class,     'Operasi Tambang',    'operasi.index',     true],
        'peledakan'  => [LedakRencana::class,              'Peledakan',          'peledakan.index',   true],
        'air'        => [WaterLog::class,                  'Penirisan Tambang',  'air.index',         true],
        'konservasi' => [MinerbaConservationRecord::class, 'Konservasi Minerba', 'konservasi.index',  true],
        'geoteknik'  => [GeoBacaan::class,                 'Geoteknik',          'geoteknik.index',   true],
        'biaya'      => [BiayaRealisasi::class,            'Biaya Operasi',      'biaya.index',       true],

        /* Ketiganya tercatat langsung tanpa persetujuan. Yang dapat
           dikatakan tentangnya hanyalah seberapa baru datanya — dan itu
           dikatakan apa adanya, bukan disamarkan sebagai angka yang
           seolah menuntut tindakan. */
        'angkutan'   => [AngkutMuatan::class,              'Angkutan',           'angkutan.muatan',   false],
        'energi'     => [EnergyFuelLog::class,             'Energi',             'energi.index',      false],
        'karbon'     => [\App\Models\Energi\Scope3::class, 'Karbon',            'karbon.index',      false],
        'lca'        => [\App\Models\Lca\Studi::class,     'LCA',               'lca.index',         false],
        'perancah'   => [\App\Models\Perancah\Inspeksi::class, 'Scaffolding',    'perancah.index',    false],
        'angkat'     => [\App\Models\Angkat\Rencana::class, 'Lifting & Rigging', 'angkat.index',     false],
        'rdas'       => [\App\Models\Rdas\Pantau::class,   'Rehabilitasi DAS',  'rdas.index',       false],
        'meranti'    => [\App\Models\Meranti\Progres::class, 'MERANTI',         'meranti.index',    false],
        'propertia'  => [\App\Models\Propertia\Penjualan::class, 'PROPERTIA',   'propertia.index',  false],
        'crocolie'   => [\App\Models\Crocolie\Pesanan::class, 'Crocolie Garage', 'crocolie.index',  false],
        /* Jam kerja harian: yang diajukan menunggu verifikasi HSE dan
           persetujuan KTT — belum masuk pembagi FR/SR sampai disetujui. */
        'statistik'  => [\App\Models\Statistik\Manpower::class, 'OHSEC Statistik', 'statistik.manpower', true],
        'meh'        => [Procedure::class,                 'Mining Engineering', 'meh.index',         false],
        /* Studio Dokumen: draf yang diajukan menunggu paraf pemeriksa. */
        'studio'     => [\App\Models\Studio\Dokumen::class, 'Studio Dokumen', 'studio.index',      true],
        /* Tanggap Darurat: laporan latihan yang diajukan menunggu pengesahan. */
        'darurat'    => [\App\Models\Darurat\Latihan::class, 'Tanggap Darurat', 'darurat.index',   true],
        'komite'     => [\App\Models\Komite\P5m::class,   'Komite KP & P5M', 'komite.index',     false],
    ];

    /** @return list<array<string,mixed>> */
    private static function beralur(): array
    {
        $keluar = [];

        foreach (self::BERALUR as $modul => [$kelas, $nama, $rute, $beralur]) {
            $jumlah = $kelas::count();

            $keluar[] = [
                'modul' => $modul, 'nama' => $nama,
                'ket'   => $beralur ? 'Menunggu tinjauan' : 'Catatan tersimpan',
                'nilai' => $beralur ? $kelas::where('status', Alur::DIAJUKAN)->count() : $jumlah,
                'total' => $jumlah,
                'rute'  => $rute,
                'nada'  => $beralur ? 'ingat' : 'kabar',
            ];
        }

        return $keluar;
    }

    /**
     * Hasil pantau lingkungan yang melampaui baku mutu.
     *
     * Ambangnya dibaca dari parameternya, bukan dari kolom tersimpan:
     * baku mutu berubah, dan pelanggaran yang dihitung saat menyimpan
     * akan tetap menyebut angka lama selamanya.
     */
    private static function pantauMelanggar(): int
    {
        return LingkunganPantau::with('parameter')->get()
            ->filter(fn (LingkunganPantau $p) => $p->melanggar())
            ->count();
    }

    /**
     * Berapa berkas kelayakan yang masa berlakunya SUDAH lewat.
     *
     * Memakai tanggal efektif — permit yang MCU-nya habis ikut terhitung
     * meski tanggal cetaknya masih panjang. Itu memang angka yang
     * dipakai di gerbang.
     */
    private static function berkasHabis(): int
    {
        /* Dihitung dari keempat berkasnya sekaligus, dan yang dibaca
           adalah tanggal EFEKTIF: kartu yang MCU-nya sudah lewat ikut
           terhitung meski tanggal cetaknya masih panjang. Itu memang
           angka yang berlaku di gerbang, dan bukan angka yang dapat
           dibaca dari satu kolom mana pun. */
        return MnrPekerja::query()
            ->with(Keadaan::relasi())
            ->get()
            ->filter(function (MnrPekerja $p) {
                foreach ([
                    Keadaan::mcu($p->mcu->first()),
                    Keadaan::induksi($p->induksi->first()),
                    Keadaan::permit($p->permit->first()),
                    Keadaan::simper($p->simper->first()),
                ] as $k) {
                    if ($k === Keadaan::HABIS) return true;
                }

                return false;
            })
            ->count();
    }

    /**
     * Barang yang stoknya habis atau di bawah stok minimum.
     *
     * Saldonya dihitung dari mutasinya, bukan disimpan sebagai kolom —
     * karena itu mutasinya dimuat sekaligus. Tanpa `with('mutasi')`,
     * satu kueri per barang; pada gudang dengan seribu jenis barang itu
     * seribu kueri untuk sebuah angka di dasbor.
     *
     * `statusStok()` memulangkan larik berisi kode, nama, dan nada —
     * bukan sebuah string. Membandingkannya langsung dengan daftar kode
     * selalu memulangkan salah, dan angkanya nol selamanya tanpa satu
     * pun galat.
     */
    private static function stokTipis(): int
    {
        return GudangBarang::with('mutasi')->get()
            ->filter(fn (GudangBarang $b) => in_array(
                Gudang::statusStok($b)['kode'], ['habis', 'menipis'], true))
            ->count();
    }

    /**
     * Ringkasan SELURUH modul, satu baris per modul.
     *
     * Panel "hal yang menuntut tindakan" di atasnya sengaja hanya
     * menampilkan yang nilainya bukan nol — itu memang gunanya. Tetapi
     * akibatnya ringkasan situs diam sama sekali tentang modul yang
     * sedang bersih, dan yang membacanya tidak dapat membedakan
     * "modul ini aman" dari "modul ini tidak ada di sini".
     *
     * Keduanya terlihat sama: tidak ada. Dan yang kedua adalah bagaimana
     * dua modul — LMS dan Personalia — luput dari dasbor selama ini tanpa
     * ada yang menyadarinya.
     *
     * Bagian ini menyebut semuanya, termasuk yang nol. Modul yang bersih
     * berhak ditulis bersih.
     *
     * Dihitung dari ubin yang SAMA, bukan dari kueri tersendiri: dua
     * sumber angka untuk satu modul akan berselisih pada suatu hari, dan
     * yang berselisih di dasbor adalah yang paling sulit dipercaya lagi
     * sesudahnya.
     *
     * @param  list<array<string,mixed>>  $ubin  hasil Dasbor::modul()
     * @return list<array<string,mixed>>
     */
    public static function ringkasanModul(array $ubin): array
    {
        /* Urutan nada, dari yang paling menuntut. Dipakai memilih nada
           modulnya: satu ubin gawat membuat modulnya gawat, seberapa pun
           tenang ubin lainnya. */
        $urutan = ['gawat' => 4, 'serius' => 3, 'ingat' => 2, 'kabar' => 1, 'baik' => 0];

        $perModul = [];

        foreach ($ubin as $u) {
            $kunci = $u['modul'] ?? null;
            if ($kunci === null) continue;

            $perModul[$kunci] ??= [
                'modul'   => $kunci,
                'label'   => Menu::all()[$kunci]['label'] ?? $kunci,
                'ikon'    => Menu::all()[$kunci]['icon'] ?? null,
                'ikonPadat' => IkonPadat::untuk($kunci),
                'semboyan'=> Menu::all()[$kunci]['semboyan'] ?? null,
                'perlu'   => 0,
                'kabar'   => 0,
                'butir'   => [],
                'nada'    => 'baik',
                'rute'    => $u['rute'] ?? null,
            ];

            $nilai = (int) ($u['nilai'] ?? 0);
            $nada  = $u['nada'] ?? 'kabar';

            /* Ubin bernada 'kabar' TIDAK ikut dijumlahkan.
             *
               Nada itu menandai hitungan yang sekadar memberi kabar —
               "Catatan tersimpan", "Penilaian tercatat" — bukan pekerjaan
               yang tertunggak. Dijumlahkan bersama yang lain, Energy
               Performance tampil "420" tepat di sebelah HRIS "181", dan
               keduanya terbaca sebagai hal yang sama. Padahal yang satu
               berarti empat ratus dua puluh catatan yang sehat, yang lain
               seratus delapan puluh satu hari kerja yang terhalang.

               Angka kabarnya tidak dibuang, hanya dipisahkan ke barisnya
               sendiri. Yang salah bukan menampilkannya, melainkan
               menampilkannya sebagai tunggakan. */
            if ($nada === 'kabar') {
                $perModul[$kunci]['kabar'] += $nilai;
            } else {
                $perModul[$kunci]['perlu'] += $nilai;
            }

            $perModul[$kunci]['butir'][] = [
                'nama'  => $u['nama'] ?? '',
                'nilai' => $nilai,
                'total' => (int) ($u['total'] ?? 0),
                'nada'  => $u['nada'] ?? 'kabar',
                'rute'  => $u['rute'] ?? null,
            ];

            /* Nada modulnya hanya dinaikkan oleh ubin yang nilainya
               BUKAN nol. Ubin "gawat" yang angkanya nol berarti tidak ada
               yang gawat — menandai modulnya merah karena ubin itu ada
               akan mewarnai seluruh dasbor merah sepanjang waktu, dan
               warna yang selalu merah berhenti dibaca sebagai peringatan. */
            if ($nilai > 0 && ($urutan[$nada] ?? 0) > ($urutan[$perModul[$kunci]['nada']] ?? 0)) {
                $perModul[$kunci]['nada'] = $nada;
            }
        }

        /* Butirnya diurutkan menurun supaya yang terbesar terbaca lebih
           dulu, lalu dipotong dua: kartu ringkasan yang memuat enam baris
           berhenti menjadi ringkasan. */
        foreach ($perModul as &$m) {
            usort($m['butir'], function ($a, $b) {
                /* Yang menuntut tindakan selalu di depan, seberapa pun
                   kecil angkanya — satu izin kerja yang lewat jam lebih
                   perlu dibaca daripada empat ratus catatan yang sehat. */
                $ka = ($a['nada'] ?? '') === 'kabar' ? 1 : 0;
                $kb = ($b['nada'] ?? '') === 'kabar' ? 1 : 0;

                return $ka !== $kb ? $ka <=> $kb : $b['nilai'] <=> $a['nilai'];
            });

            /* Seluruhnya tetap dibawa, dengan urutan yang sama, untuk
               baris rincian yang dibuka di tabel dasbor — ringkasan dua
               butir menjawab "apa yang terbesar", rinciannya menjawab
               "apa saja", dan yang kedua tidak boleh harus ditebak. */
            $m['semuaButir'] = $m['butir'];
            $m['butir'] = array_slice($m['butir'], 0, 2);
        }
        unset($m);

        /* Yang paling menuntut di depan; di antara yang sama nadanya,
           yang angkanya lebih besar. Modul bersih turun ke bawah — bukan
           disembunyikan, hanya tidak lagi merebut perhatian pertama. */
        $hasil = array_values($perModul);

        usort($hasil, function ($a, $b) use ($urutan) {
            $n = ($urutan[$b['nada']] ?? 0) <=> ($urutan[$a['nada']] ?? 0);

            return $n !== 0 ? $n : ($b['perlu'] <=> $a['perlu']);
        });

        return $hasil;
    }

    /** Berapa hari lagi dianggap "sudah dekat". */
    public static function ambangDekat(): int
    {
        return self::DEKAT_HARI;
    }
}
