<?php

namespace App\Support;

use App\Models\Investigasi\{Insiden as InvInsiden, Lokasi as InvLokasi};
use App\Models\Statistik as S;
use App\Support\Investigasi\{NomorInvestigasi, Triase as InvTriase};
use App\Support\Statistik\{Mesin, MesinSpell};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Data contoh OHSEC Statistik.
 *
 * Seluruh nama perusahaan mitra dan pekerja di sini rekaan — "PT
 * Kontraktor Contoh Satu" dan seterusnya — supaya tidak pernah terbaca
 * sebagai data perusahaan sungguhan.
 *
 * Jam kerja harian mengisi dua bulan penuh ke belakang sampai kemarin:
 * yang lama sudah disetujui KTT dan menjadi pembagi FR/SR; kemarin masih
 * di rantai persetujuan (diajukan, diverifikasi) dan satu mitra belum
 * melapor sama sekali — persis keadaan yang membuat Command Center SLA
 * menyala. Satu mitra sesekali terlambat dan bolong melapor, sehingga
 * rapor IUJP-nya tidak hijau.
 *
 * Kecelakaan tambang tidak dicatat ulang di sini: insiden contoh modul
 * Investigasi diberi lapisan statistiknya, ditambah satu kecelakaan berat
 * tanggal 22 bulan lalu yang korbannya baru kembali bertugas tanggal 12 —
 * hari hilangnya terbelah dua bulan (carry-over). Kesehatan: absensi
 * bersambung yang menyatu otomatis menjadi satu spell, dua absensi
 * terpisah yang ditautkan dokter, PAK ditetapkan dan dugaan, KAPTK yang
 * sudah dan belum dilaporkan. Periode dua bulan lalu dikunci keras dan
 * disahkan, bulan lalu dikunci lunak, dengan satu berita acara revisi
 * menunggu keputusan KTT.
 */
trait ContohStatistik
{
    private const KELAS_STATISTIK = [
        S\BukaKunci::class, S\Laporan::class, S\Periode::class, S\Peringatan::class, S\Jejak::class,
        S\Korban::class, S\Kejadian::class, S\AbsenSakit::class, S\Spell::class, S\Pak::class, S\Kaptk::class,
        S\Manpower::class, S\Setelan::class, S\Program::class, S\Target::class, S\Mcu::class, S\Kompetensi::class,
        S\Area::class, S\Perusahaan::class,
    ];

    /** Mitra rekaan: [nama, kode, PJO]. */
    private const MITRA_STATISTIK = [
        ['PT Kontraktor Contoh Satu', 'KCS', 'Hadi Wijaya'],
        ['PT Angkut Contoh Dua', 'ACD', 'Wahyu Saputra'],
        ['CV Bengkel Contoh Tiga', 'BCT', 'Yoga Pratama'],
    ];

    /** Pekerja rekaan: [nama, NRP, indeks mitra (-1 = IUP), jabatan, golongan]. */
    private const PEKERJA_STATISTIK = [
        ['Budi Santoso', 'CTH-0101', -1, 'Operator HD', 'Operator'],
        ['Fajar Nugroho', 'CTH-0102', -1, 'Staf Administrasi K3', 'Staf'],
        ['Zainal Arifin', 'CTH-0103', -1, 'Pengawas Produksi', 'Pengawas'],
        ['Hadi Wijaya', 'CTH-1101', 0, 'Pengawas Operasional', 'Pengawas'],
        ['Eko Prasetyo', 'CTH-1102', 0, 'Operator Excavator', 'Operator'],
        ['Joko Susilo', 'CTH-1103', 0, 'Operator Bulldozer', 'Operator'],
        ['Muhammad Rizki', 'CTH-1104', 0, 'Operator Grader', 'Operator'],
        ['Nanda Pratama', 'CTH-1105', 0, 'Operator Excavator', 'Operator'],
        ['Wahyu Saputra', 'CTH-2101', 1, 'Pengawas Hauling', 'Pengawas'],
        ['Dedi Kurniawan', 'CTH-2102', 1, 'Operator Dump Truck', 'Operator'],
        ['Irfan Hidayat', 'CTH-2103', 1, 'Operator Dump Truck', 'Operator'],
        ['Kurnia Rahman', 'CTH-2104', 1, 'Operator Dump Truck', 'Operator'],
        ['Oki Firmansyah', 'CTH-2105', 1, 'Operator Water Truck', 'Operator'],
        ['Yoga Pratama', 'CTH-3101', 2, 'Kepala Bengkel', 'Pengawas'],
        ['Agus Setiawan', 'CTH-3102', 2, 'Mekanik Ban', 'Mekanik'],
        ['Gilang Saputra', 'CTH-3103', 2, 'Mekanik Alat Berat', 'Mekanik'],
        ['Lukman Hakim', 'CTH-3104', 2, 'Welder', 'Mekanik'],
        ['Putra Ramadhan', 'CTH-3105', 2, 'Mekanik Listrik', 'Mekanik'],
    ];

    private function statistik(): int
    {
        $awal = $this->hitungMilikStatistik();
        $investigasi = $this->statistikIsi();

        return $this->hitungMilikStatistik() - $awal + $investigasi;
    }

    private function hitungMilikStatistik(): int
    {
        return array_sum(array_map(fn ($k) => $k::withoutGlobalScopes()->where('company_id', $this->c->id)->count(), self::KELAS_STATISTIK));
    }

    /** Buat satu baris milik perusahaan contoh; $pengguna = tabelnya punya kolom user_id. */
    private function statBuat(string $kelas, array $data, bool $pengguna = true): \Illuminate\Database\Eloquent\Model
    {
        $isi = $data + ['company_id' => $this->c->id];
        if ($pengguna) $isi += ['user_id' => $this->pengaju?->id];

        return $kelas::withoutGlobalScopes()->create($isi);
    }

    /** @return int baris modul Investigasi yang ikut dibuat (insiden & orangnya) */
    private function statistikIsi(): int
    {
        $sekarang = Waktu::kini()->second(0);
        $hari = $sekarang->copy()->startOfDay();
        $tgl = fn (int $mundur) => $hari->copy()->subDays($mundur)->toDateString();
        $utc = fn (Carbon $lokal) => $lokal->copy()->utc();
        $taklebih = fn (Carbon $w) => $w->greaterThan($sekarang) ? $sekarang->copy() : $w;
        $iup = $this->c->name;
        $mitra = array_column(self::MITRA_STATISTIK, 0);
        $milik = fn (int $i) => $i < 0 ? $iup : $mitra[$i];
        $setuju = $this->peninjau !== null;
        $dokter = $this->peninjau;

        /* ---------- data master ---------- */
        $this->statBuat(S\Setelan::class, ['durasi_shift' => S\Setelan::DURASI, 'batas_jam_shift' => 14, 'batas_jam_minggu' => 60, 'jam_tenggat' => '09:00'], false);

        $this->statBuat(S\Perusahaan::class, ['nama' => $iup, 'kode' => 'IUP', 'jenis' => 'IUP', 'no_izin' => 'IUP-OP/CONTOH/2020/001',
            'berlaku_sampai' => $hari->copy()->addYears(6)->toDateString(), 'pjo' => null, 'status' => 'Aktif',
            'keterangan' => 'Pemegang izin usaha produksi (contoh).']);
        foreach (self::MITRA_STATISTIK as $i => [$nama, $kode, $pjo]) {
            $this->statBuat(S\Perusahaan::class, ['nama' => $nama, 'kode' => $kode, 'jenis' => 'IUJP', 'induk' => $iup,
                'no_izin' => 'IUJP/CONTOH/'.(101 + $i), 'berlaku_sampai' => $i === 1 ? $tgl(-25) : $hari->copy()->addYears(2 - ($i % 2))->toDateString(),
                'pjo' => $pjo, 'no_pengesahan' => 'PJO/CONTOH/'.(201 + $i), 'telepon' => '0541-70'.(1100 + $i * 37), 'status' => 'Aktif',
                'keterangan' => $i === 1 ? 'Perpanjangan IUJP sedang diproses — berakhir kurang dari 30 hari lagi.' : null]);
        }

        foreach ([['PIT-S', 'Pit Selatan', 'Pit', -2.0912, 115.4471], ['HR-KM4', 'Jalan Hauling KM 4', 'Hauling', -2.0838, 115.4612],
            ['DSP-T', 'Disposal Timur', 'Disposal', -2.0795, 115.4730], ['WS-01', 'Workshop Utama', 'Workshop', -2.0701, 115.4655],
            ['OFC-01', 'Kantor & Camp', 'Office', -2.0664, 115.4589]] as [$kode, $nama, $kat, $lat, $lng]) {
            $this->statBuat(S\Area::class, ['kode' => $kode, 'nama' => $nama, 'site' => 'Site Contoh', 'kategori' => $kat,
                'lat' => $lat, 'lng' => $lng, 'pic' => $kat === 'Workshop' ? 'Yoga Pratama' : 'Zainal Arifin', 'status' => 'Aktif']);
        }

        $tahun = (int) $hari->format('Y');
        $this->statBuat(S\Target::class, ['tahun' => $tahun, 'perusahaan' => null, 'fr_maks' => 1.5, 'sr_maks' => 60, 'jam_kerja' => 820_000,
            'kecelakaan_maks' => 2, 'anggaran_kp' => 1_850_000_000, 'realisasi_kp' => 1_423_500_000,
            'keterangan' => 'Target K3 dalam RKAB tahun berjalan (contoh).']);
        $this->statBuat(S\Target::class, ['tahun' => $tahun, 'perusahaan' => $mitra[0], 'fr_maks' => 1.2, 'sr_maks' => 40, 'jam_kerja' => 380_000,
            'kecelakaan_maks' => 1, 'anggaran_kp' => 420_000_000, 'realisasi_kp' => 318_000_000, 'keterangan' => 'Target turunan kontraktor pit.']);

        /* ---------- jam kerja harian ---------- */
        $durasi = S\Setelan::DURASI;
        $rombongan = [
            [-1, 'Kantor & Camp', 'Staf', 'Non-shift', 24], [-1, 'Pit Selatan', 'Pengawas', 'Siang', 6],
            [0, 'Pit Selatan', 'Operator', 'Siang', 42], [0, 'Pit Selatan', 'Operator', 'Malam', 38],
            [1, 'Jalan Hauling KM 4', 'Operator', 'Siang', 30], [1, 'Jalan Hauling KM 4', 'Operator', 'Malam', 27],
            [2, 'Workshop Utama', 'Mekanik', 'Siang', 14],
        ];
        $mulai = $hari->copy()->subMonthsNoOverflow(2)->startOfMonth();
        $kemarin = $hari->copy()->subDay();
        $bulanLalu = $hari->copy()->subMonthNoOverflow()->format('Y-m');
        $baris = [];
        $kini = Carbon::now('UTC')->format('Y-m-d H:i:s');

        for ($d = $mulai->copy(), $i = 0; $d->lessThanOrEqualTo($kemarin); $d->addDay(), $i++) {
            // Bentuk yang sama dengan tulisan Eloquent untuk kolom bercast tanggal — dua bentuk
            // untuk satu hari membuat COUNT(DISTINCT tanggal) menghitungnya dua kali.
            $tanggal = $d->format('Y-m-d 00:00:00');
            $diKemarin = $d->isSameDay($kemarin);

            foreach ($rombongan as $j => [$m, $area, $kat, $shift, $dasar]) {
                if ($shift === 'Non-shift' && $d->isSunday()) continue;
                // Bengkel Contoh Tiga bolong melapor tiga hari bulan lalu dan belum melapor kemarin.
                if ($m === 2 && ($diKemarin || ($d->format('Y-m') === $bulanLalu && in_array((int) $d->format('j'), [6, 13, 20], true)))) continue;

                $hadir = max(1, $dasar + (($i * 7 + $j * 5) % 7) - 3);
                $lembur = ($i + $j) % 6 === 0 ? round($hadir / 4) * 2.0 : 0.0;
                $izin = ($i * 3 + $j) % 11 === 0 ? 4.0 : 0.0;
                $reguler = $hadir * $durasi[$shift];
                $terlambat = $m === 2 && $i % 9 === 4;
                $ajukan = $d->copy()->addDay()->setTime($terlambat ? 14 : 7, $terlambat ? 10 : 30);

                $status = !$setuju ? S\Manpower::DIAJUKAN
                    : ($diKemarin ? ($m === 1 ? S\Manpower::DIVERIFIKASI : S\Manpower::DIAJUKAN) : S\Manpower::DISETUJUI);
                $verif = in_array($status, [S\Manpower::DIVERIFIKASI, S\Manpower::DISETUJUI], true);

                $baris[] = [
                    'company_id' => $this->c->id, 'user_id' => $this->pengaju?->id, 'tanggal' => $tanggal,
                    'perusahaan' => $milik($m), 'area' => $area, 'kategori' => $kat, 'shift' => $shift,
                    'hadir' => $hadir, 'durasi_shift' => $durasi[$shift], 'jam_reguler' => $reguler, 'jam_lembur' => $lembur,
                    'jam_izin' => $izin, 'jam_total' => $reguler + $lembur - $izin, 'alasan_darurat' => null,
                    'status' => $status, 'diajukan_pada' => $utc($taklebih($ajukan)), 'diajukan_oleh' => $this->pengaju?->id,
                    'diverifikasi_pada' => $verif ? $utc($taklebih($ajukan->copy()->setTime(10, 0))) : null,
                    'diverifikasi_oleh' => $verif ? $this->peninjau?->id : null,
                    'disetujui_pada' => $status === S\Manpower::DISETUJUI ? $utc($taklebih($ajukan->copy()->setTime(13, 0))) : null,
                    'disetujui_oleh' => $status === S\Manpower::DISETUJUI ? $this->peninjau?->id : null,
                    'catatan' => null, 'created_at' => $kini, 'updated_at' => $kini,
                ];
            }
        }

        // Satu baris darurat: pengawas pit bertahan melewati pagar kelelahan, dengan alasannya.
        $darurat = Carbon::parse($bulanLalu.'-15', $hari->getTimezone());
        $baris[] = [
            'company_id' => $this->c->id, 'user_id' => $this->pengaju?->id, 'tanggal' => $darurat->format('Y-m-d 00:00:00'),
            'perusahaan' => $mitra[0], 'area' => 'Pit Selatan', 'kategori' => 'Pengawas', 'shift' => 'Malam',
            'hadir' => 4, 'durasi_shift' => 12, 'jam_reguler' => 48, 'jam_lembur' => 16, 'jam_izin' => 0, 'jam_total' => 64,
            'alasan_darurat' => 'Penanganan longsoran kecil di ramp Pit Selatan — pengawas bertahan sampai area dinyatakan aman.',
            'status' => $setuju ? S\Manpower::DISETUJUI : S\Manpower::DIAJUKAN,
            'diajukan_pada' => $utc($darurat->copy()->addDay()->setTime(8, 0)), 'diajukan_oleh' => $this->pengaju?->id,
            'diverifikasi_pada' => $setuju ? $utc($darurat->copy()->addDay()->setTime(10, 0)) : null, 'diverifikasi_oleh' => $this->peninjau?->id,
            'disetujui_pada' => $setuju ? $utc($darurat->copy()->addDay()->setTime(13, 0)) : null, 'disetujui_oleh' => $this->peninjau?->id,
            'catatan' => 'Lembur darurat disetujui KTT.', 'created_at' => $kini, 'updated_at' => $kini,
        ];
        foreach (array_chunk($baris, 200) as $potong) {
            S\Manpower::withoutGlobalScopes()->insert(array_map(fn ($b) => array_map(fn ($v) => $v instanceof Carbon ? $v->format('Y-m-d H:i:s') : $v, $b), $potong));
        }

        /* ---------- program leading per mitra per bulan ---------- */
        foreach ([2, 1, 0] as $mundur) {
            $periode = $hari->copy()->subMonthsNoOverflow($mundur)->startOfMonth()->toDateString();
            foreach ([-1, 0, 1, 2] as $m) {
                foreach ([['Safety Talk', 20], ['Inspeksi Terencana', 8], ['Observasi PTO', 6]] as $k => [$jenis, $rencana]) {
                    $realisasi = $mundur === 0 ? intdiv($rencana * (int) $hari->format('j'), (int) $hari->format('t'))
                        : max(0, $rencana - ($m === 2 ? 3 + $k : ($m + $k + $mundur) % 3));
                    $this->statBuat(S\Program::class, ['periode' => $periode, 'perusahaan' => $milik($m), 'jenis' => $jenis, 'rencana' => $rencana,
                        'realisasi' => $realisasi, 'capaian' => (int) round($realisasi / $rencana * 100),
                        'keterangan' => $m === 2 && $k === 0 && $mundur === 1 ? 'Dua sesi batal karena bengkel lembur perbaikan unit.' : null]);
                }
            }
        }

        /* ---------- rekam MCU & kompetensi ---------- */
        foreach (self::PEKERJA_STATISTIK as $p => [$nama, $nrp, $m, $jabatan, $gol]) {
            $periksa = $hari->copy()->subDays(40 + $p * 17);
            $hasil = match ($nama) { 'Hadi Wijaya' => 'Unfit Sementara', 'Joko Susilo' => 'Fit dengan Catatan', default => 'Fit' };
            $berlaku = match ($nama) { 'Nanda Pratama' => $tgl(-20), 'Oki Firmansyah' => $tgl(10), default => $periksa->copy()->addYear()->subDay()->toDateString() };
            $this->statBuat(S\Mcu::class, ['pekerja' => $nama, 'nrp' => $nrp, 'perusahaan' => $milik($m), 'jabatan' => $jabatan, 'golongan' => $gol,
                'jenis' => 'Berkala', 'tanggal' => $periksa->toDateString(), 'hasil' => $hasil, 'berlaku_sampai' => $berlaku, 'klinik' => 'Klinik Mitra Contoh',
                'pembatasan' => match ($hasil) { 'Unfit Sementara' => 'Tidak bekerja di ketinggian dan shift malam sampai tekanan darah terkendali.',
                    'Fit dengan Catatan' => 'Wajib APT ganda (earplug + earmuff) di area bising.', default => null }]);

            $jenis = $gol === 'Pengawas' ? 'Pengawas Operasional' : ($gol === 'Operator' ? 'KIMPER/SIMPER' : ($gol === 'Mekanik' ? 'Lainnya' : null));
            if ($jenis === null) continue;
            $terbit = $hari->copy()->subDays(200 + $p * 23);
            $sampai = match ($nama) { 'Irfan Hidayat' => $tgl(-12), 'Kurnia Rahman' => $tgl(5), default => $terbit->copy()->addYears(2)->toDateString() };
            $this->statBuat(S\Kompetensi::class, ['pekerja' => $nama, 'nrp' => $nrp, 'perusahaan' => $milik($m), 'jenis' => $jenis,
                'nomor' => 'KMP/CONTOH/'.substr($nrp, 4), 'terbit' => $terbit->toDateString(), 'berlaku_sampai' => $sampai,
                'penerbit' => $jenis === 'Pengawas Operasional' ? 'Lembaga Sertifikasi Contoh' : 'KTT '.$iup, 'keterangan' => $jabatan]);
        }

        /* ---------- kecelakaan: lapisan statistik insiden Investigasi ---------- */
        $investigasi = 0;
        $insiden = InvInsiden::withoutGlobalScopes()->where('company_id', $this->c->id)->with('orang')->orderBy('id')->get();
        foreach ($insiden as $ins) {
            $this->statBuat(S\Kejadian::class, ['insiden_id' => $ins->id, 'kategori' => 'ringan', 'area' => 'Jalan Hauling KM 4',
                'lat' => -2.0838, 'lng' => 115.4612, 'hipo' => true, 'biaya_langsung' => 18_500_000, 'biaya_tidak_langsung' => 42_750_000,
                'diverifikasi_pada' => $setuju ? $utc(Carbon::parse($ins->tanggal_kejadian->format('Y-m-d').' 09:00', $hari->getTimezone())->addDays(2)) : null,
                'diverifikasi_oleh' => $this->peninjau?->id,
                'catatan' => 'Potensi keparahan tinggi: unit bermuatan penuh di tikungan menurun.']);
            foreach ($ins->orang->where('peran', 'korban') as $o) {
                $k = Carbon::parse($ins->tanggal_kejadian);
                $this->statBuat(S\Korban::class, ['insiden_id' => $ins->id, 'orang_id' => $o->id,
                    'mulai_hilang' => $k->copy()->addDay()->toDateString(), 'kembali_bertugas' => $k->copy()->addDays(1 + (int) ($o->hari_hilang ?? 2))->toDateString()]);
            }
        }

        /* Kecelakaan berat tanggal 22 bulan lalu — hari hilangnya terbelah dua bulan. */
        $kejadian = Carbon::parse($bulanLalu.'-22 10:40:00', $hari->getTimezone());
        $kembali = $hari->copy()->startOfMonth()->addDays(11);
        $baru = InvInsiden::withoutGlobalScopes()->create([
            'company_id' => $this->c->id,
            'no_insiden' => NomorInvestigasi::terbitkan(NomorInvestigasi::INSIDEN, (int) $kejadian->format('Y')),
            'judul' => 'Mekanik terjepit velg saat mengganti ban dump truck di Workshop Utama',
            'tanggal_kejadian' => $kejadian->toDateString(), 'waktu_kejadian' => $kejadian->format('H:i:s'),
            'dilaporkan_pada' => $utc($kejadian->copy()->addHour()),
            'lokasi_id' => InvLokasi::withoutGlobalScopes()->where('company_id', $this->c->id)->value('id'),
            'lokasi_rinci' => 'Bay ban Workshop Utama', 'aktivitas' => 'Penggantian ban belakang dump truck',
            'jenis_insiden_id' => DB::table('inv_jenis_insiden')->where('kode', 'cedera')->value('id'),
            'klasifikasi_cedera_id' => DB::table('inv_klasifikasi_cedera')->where('kode', 'berat')->value('id'),
            'pelapor_id' => $this->pengaju?->id,
            'kronologi' => 'Saat melepas velg belakang, tuas pengungkit tergelincir dan velg bergeser menjepit lengan bawah kanan mekanik. '
                .'Rekan kerja menghentikan pekerjaan, korban dievakuasi ke klinik site lalu dirujuk ke rumah sakit.',
            'tindakan_segera' => 'Pekerjaan bay ban dihentikan; alat bantu tire handler diperiksa sebelum dipakai kembali.',
        ]);
        $korban = $baru->orang()->create(['nama' => 'Agus Setiawan', 'jabatan' => 'Mekanik Ban', 'perusahaan' => $mitra[2], 'peran' => 'korban',
            'bagian_tubuh' => 'Lengan bawah kanan', 'rincian_cedera' => 'Patah tulang lengan bawah kanan, dipasang gips.',
            'hari_hilang' => (int) $kejadian->copy()->addDay()->startOfDay()->diffInDays($kembali)]);
        $baru->orang()->create(['nama' => 'Gilang Saputra', 'jabatan' => 'Mekanik Alat Berat', 'perusahaan' => $mitra[2], 'peran' => 'saksi']);
        $investigasi += 3;
        InvTriase::terapkan($baru, [
            'kemungkinan' => 2, 'keparahan' => 4, 'keparahan_potensial' => 4,
            'klasifikasi_regulasi_id' => DB::table('inv_klasifikasi_regulasi')->where('kode', 'kecelakaan_tambang')->value('id'),
            'k1_benar_terjadi' => 1, 'k2_mencederai_pekerja' => 1, 'k3_akibat_kegiatan' => 1, 'k4_jam_kerja' => 1, 'k5_wilayah_usaha' => 1,
        ]);
        // Kolom Investigasi: jam dinding tambang apa adanya, seperti tenggat_lapor dari Triase.
        $baru->update(['dilaporkan_kait_pada' => $kejadian->copy()->addHours(20)->format('Y-m-d H:i:s')]);

        $this->statBuat(S\Kejadian::class, ['insiden_id' => $baru->id, 'kategori' => 'berat', 'perusahaan' => $mitra[2], 'area' => 'Workshop Utama',
            'lat' => -2.0701, 'lng' => 115.4655, 'hipo' => false, 'biaya_langsung' => 27_300_000, 'biaya_tidak_langsung' => 15_600_000,
            'diverifikasi_pada' => $setuju ? $utc($kejadian->copy()->addDays(2)->setTime(9, 0)) : null, 'diverifikasi_oleh' => $this->peninjau?->id]);
        $this->statBuat(S\Korban::class, ['insiden_id' => $baru->id, 'orang_id' => $korban->id,
            'mulai_hilang' => $kejadian->copy()->addDay()->toDateString(),
            'kembali_bertugas' => $kembali->lessThanOrEqualTo($hari) ? $kembali->toDateString() : null,
            'patah_tulang_kritis' => true, 'catatan' => 'Patah tulang lengan bawah — kondisi berat menurut Kepmen 1827/2018.']);

        /* ---------- absensi sakit → spell ---------- */
        $absen = [
            // [nama, mundur mulai, mundur selesai, asal, ICD, diagnosis]
            ['Eko Prasetyo', 40, 39, 'penyakit', 'A00-B99', 'Diare akut'],
            ['Eko Prasetyo', 38, 37, 'penyakit', 'A00-B99', 'Diare akut — perpanjangan istirahat'],
            ['Dedi Kurniawan', 35, 34, 'penyakit', 'J00-J99', 'ISPA'],
            ['Dedi Kurniawan', 24, 22, 'penyakit', 'J00-J99', 'ISPA kambuh'],
            ['Fajar Nugroho', 15, 13, 'penyakit', 'M00-M99', 'Nyeri punggung bawah'],
            ['Gilang Saputra', 8, 8, 'penyakit', 'K00-K93', 'Gastritis'],
            ['Hadi Wijaya', 5, 3, 'penyakit', 'I00-I99', 'Hipertensi tidak terkontrol'],
            ['Irfan Hidayat', 2, 1, 'penyakit', 'J00-J99', 'Faringitis'],
        ];
        $nrp = array_column(self::PEKERJA_STATISTIK, 1, 0);
        $mitraPekerja = array_column(self::PEKERJA_STATISTIK, 2, 0);
        $tersimpan = [];
        foreach ($absen as $n => [$nama, $dari, $sampai, $asal, $icd, $diagnosis]) {
            $a = $this->statBuat(S\AbsenSakit::class, ['pekerja' => $nama, 'nrp' => $nrp[$nama], 'perusahaan' => $milik($mitraPekerja[$nama]),
                'mulai' => $tgl($dari), 'selesai' => $tgl($sampai), 'hari' => MesinSpell::hari($tgl($dari), $tgl($sampai)), 'asal' => $asal,
                'golongan_icd' => $icd, 'diagnosis' => $diagnosis, 'no_surat' => 'SKS/CONTOH/'.str_pad((string) ($n + 1), 3, '0', STR_PAD_LEFT),
                'dokter' => 'dr. Dokter Perusahaan']);
            MesinSpell::pasang($a->refresh());
            $tersimpan[] = $a;
        }
        // Absensi korban kecelakaan: tercatat, tetapi tidak masuk spell penyakit.
        $a = $this->statBuat(S\AbsenSakit::class, ['pekerja' => 'Agus Setiawan', 'nrp' => $nrp['Agus Setiawan'], 'perusahaan' => $mitra[2],
            'mulai' => $kejadian->copy()->addDay()->toDateString(), 'selesai' => ($kembali->lessThanOrEqualTo($hari) ? $kembali->copy()->subDay() : $hari)->toDateString(),
            'hari' => MesinSpell::hari($kejadian->copy()->addDay()->toDateString(), ($kembali->lessThanOrEqualTo($hari) ? $kembali->copy()->subDay() : $hari)->toDateString()),
            'asal' => S\AbsenSakit::KECELAKAAN, 'golongan_icd' => 'S00-T98', 'diagnosis' => 'Fraktur antebrachii dekstra', 'no_surat' => 'SKS/CONTOH/009',
            'dokter' => 'dr. Dokter Rumah Sakit Rujukan']);
        MesinSpell::pasang($a->refresh());

        // Dokter menautkan ISPA kambuh ke episode pertamanya.
        if ($dokter) {
            $kambuh = $tersimpan[3]->refresh();
            $induk = S\Spell::withoutGlobalScopes()->whereKey($tersimpan[2]->refresh()->spell_id)->first();
            if ($induk && $kambuh->spell_id !== $induk->id) {
                MesinSpell::gabung($kambuh, $induk, 'Kekambuhan ISPA yang sama — episode pertama belum tuntas saat pekerja kembali bekerja.', $dokter);
            }
        }

        /* ---------- PAK & KAPTK ---------- */
        $this->statBuat(S\Pak::class, ['pekerja' => 'Joko Susilo', 'nrp' => $nrp['Joko Susilo'], 'perusahaan' => $mitra[0], 'tanggal' => $tgl(28),
            'golongan_icd' => 'H60-H95', 'diagnosis' => 'Gangguan pendengaran akibat bising (NIHL) bilateral', 'paparan' => 'Bising kabin bulldozer > 85 dB(A)',
            'dokter' => 'dr. Dokter Perusahaan', 'status' => 'ditetapkan', 'dilaporkan_pada' => $utc($hari->copy()->subDays(27)->setTime(10, 0))]);
        $this->statBuat(S\Pak::class, ['pekerja' => 'Kurnia Rahman', 'nrp' => $nrp['Kurnia Rahman'], 'perusahaan' => $mitra[1], 'tanggal' => $tgl(6),
            'golongan_icd' => 'J00-J99', 'diagnosis' => 'Dugaan pneumokoniosis — menunggu foto toraks standar ILO', 'paparan' => 'Debu jalan hauling',
            'dokter' => 'dr. Dokter Perusahaan', 'status' => 'dugaan', 'dilaporkan_pada' => null]);

        $pingsan = $hari->copy()->subDays(18)->setTime(10, 15);
        $this->statBuat(S\Kaptk::class, ['waktu' => $utc($pingsan), 'pekerja' => 'Lukman Hakim', 'nrp' => $nrp['Lukman Hakim'], 'perusahaan' => $mitra[2],
            'area' => 'Workshop Utama', 'uraian' => 'Pingsan saat mengelas di area bersuhu 36 °C; pulih setelah rehidrasi.',
            'tindakan' => 'Observasi klinik site 4 jam', 'dilaporkan_pada' => $utc($pingsan->copy()->addHours(3))]);
        $nyeri = $sekarang->copy()->subHours(5);
        $this->statBuat(S\Kaptk::class, ['waktu' => $utc($nyeri), 'pekerja' => 'Muhammad Rizki', 'nrp' => $nrp['Muhammad Rizki'], 'perusahaan' => $mitra[0],
            'area' => 'Pit Selatan', 'uraian' => 'Nyeri dada saat shift; dirujuk ke rumah sakit rujukan.', 'tindakan' => 'Evakuasi medis ke rumah sakit rujukan',
            'dilaporkan_pada' => null]);

        /* ---------- periode, pengesahan, berita acara revisi ---------- */
        $duaLalu = $hari->copy()->subMonthsNoOverflow(2)->format('Y-m');
        $kunciKeras = $taklebih($hari->copy()->subMonthNoOverflow()->startOfMonth()->addDays(3)->setTime(10, 0));
        $keras = $this->statBuat(S\Periode::class, ['bulan' => $duaLalu, 'kunci' => S\Periode::KERAS, 'dikunci_pada' => $utc($kunciKeras),
            'dikunci_oleh' => $this->peninjau?->id, 'potret' => Mesin::untuk($this->c->id)->bulan($duaLalu, true)], false);
        $this->statBuat(S\Periode::class, ['bulan' => $bulanLalu, 'kunci' => S\Periode::LUNAK,
            'dikunci_pada' => $utc($taklebih($hari->copy()->startOfMonth()->setTime(8, 0))), 'dikunci_oleh' => $this->peninjau?->id], false);
        $this->statBuat(S\Laporan::class, ['jenis' => S\Laporan::BULANAN, 'periode' => $duaLalu, 'disahkan_pada' => $utc($kunciKeras),
            'disahkan_oleh' => $this->peninjau?->id, 'no_bukti' => 'MNR/CTH/'.str_replace('-', '', $duaLalu).'/0412',
            'dikirim_pada' => $utc($taklebih($kunciKeras->copy()->setTime(15, 0))), 'catatan' => 'Disahkan KTT (contoh).'], false);
        $triwulan = intdiv((int) $hari->format('n') - 1, 3);
        if ($triwulan > 0) {
            $akhirTw = Carbon::create($tahun, $triwulan * 3, 1, 0, 0, 0, $hari->getTimezone())->endOfMonth()->startOfDay();
            $this->statBuat(S\Laporan::class, ['jenis' => S\Laporan::TRIWULAN, 'periode' => $tahun.'-Q'.$triwulan,
                'disahkan_pada' => $utc($taklebih($akhirTw->copy()->addDays(10)->setTime(10, 0))), 'disahkan_oleh' => $this->peninjau?->id,
                'no_bukti' => 'MNR/CTH/'.$tahun.'Q'.$triwulan.'/0077', 'dikirim_pada' => $utc($taklebih($akhirTw->copy()->addDays(10)->setTime(14, 0)))], false);
        }
        $this->statBuat(S\BukaKunci::class, ['periode_id' => $keras->id, 'status' => 'menunggu', 'diminta_oleh' => $this->pengaju?->id,
            'alasan' => 'Jam lembur kontraktor hauling tanggal 14 tercatat ganda pada laporan harian; perlu koreksi sebelum rekap tahunan.'], false);

        foreach ([[$keras->id, 'periode', 'kunci', ['kunci' => S\Periode::KERAS, 'bulan' => $duaLalu], 'Disahkan KTT', $kunciKeras]] as [$id, $objek, $aksi, $sesudah, $alasan, $pada]) {
            S\Jejak::withoutGlobalScopes()->create(['company_id' => $this->c->id, 'user_id' => $this->peninjau?->id, 'nama_pengguna' => $this->peninjau?->name,
                'objek' => $objek, 'objek_id' => $id, 'aksi' => $aksi, 'sebelum' => ['kunci' => S\Periode::LUNAK], 'sesudah' => $sesudah,
                'alasan' => $alasan, 'created_at' => $utc($pada)]);
        }

        return $investigasi;
    }
}
