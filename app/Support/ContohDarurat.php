<?php

namespace App\Support;

use App\Models\Darurat\{Aktivasi, Anggota, Bab, Papan, Sesi, Soal, Ujian, Cek, Jarak, Korban, LogEcc, Pengerahan, Kompetensi, Kontak, Latihan, Mitra, Pelatihan, Peserta, Posisi, Roster, Sarana, Skenario, Temuan, Tim, Zona};
use App\Models\TindakLanjut;
use App\Support\Darurat\Katalog;

/**
 * Data contoh Tanggap Darurat (Update 62).
 *
 * Disusun supaya setiap keadaan yang perlu diperiksa tampilannya muncul:
 * sarana yang siap, yang lewat jadwal cek, yang kedaluwarsa, dan yang
 * belum pernah dicek; anggota tim dengan sertifikat berlaku, segera
 * habis, dan kosong; satu latihan disahkan dalam target, satu latihan
 * yang melebihi target menunggu pengesahan beserta temuan otomatisnya,
 * dan satu rencana yang belum disetujui. Skenario tanah longsor sengaja
 * belum pernah dilatih supaya peringatan di dasbor menyala.
 *
 * Update 64 menambah organisasi ERT: dua kontraktor mitra (satu dengan
 * perjanjian lewat), struktur komando bawaan berisi nama rekaan dengan
 * satu jabatan dibiarkan kosong, empat zona koridor jalan angkut dengan
 * jarak ke dua faskes, roster dua minggu, peralatan rescue (satu gas
 * detector yang kalibrasinya lewat), dan kompetensi anggota yang sengaja
 * beragam: siap penuh, segera habis, dan belum siap.
 *
 * Update 65 menambah satu aktivasi nyata yang sudah ditutup (unit
 * terguling di jalan angkut, dua korban P2 dan P4, ambulans dan regu
 * rescue dikerahkan, satu korban dirujuk ke rumah sakit) dan satu
 * simulasi yang masih berjalan, supaya layar ECC dan dasbor punya isi.
 *
 * Semua nama, nomor, dan perusahaan di sini rekaan.
 */
trait ContohDarurat
{
    private function darurat(): int
    {
        $n = 0;
        $u1 = $this->pengaju?->id ?? $this->peninjau?->id;
        $u2 = $this->peninjau?->id ?? $u1;
        $kini = now();

        /* ── sarana ── */
        $sarana = [];
        $daftar = [
            ['titik_kumpul', 'TK-001', 'Titik Kumpul Utama Kantor Site', 'Halaman kantor site', 90, $kini->copy()->subDays(20), null, Sarana::SIAP],
            ['titik_kumpul', 'TK-002', 'Titik Kumpul Workshop Pit 2', 'Depan workshop Pit 2', 90, $kini->copy()->subDays(40), null, Sarana::SIAP],
            ['apar', 'APAR-001', 'APAR Powder 6 kg', 'Workshop Pit 2, pilar 3', 30, $kini->copy()->subDays(12), $kini->copy()->addMonths(8), Sarana::SIAP],
            ['apar', 'APAR-002', 'APAR CO2 5 kg', 'Ruang genset', 30, $kini->copy()->subDays(45), $kini->copy()->addMonths(4), Sarana::SIAP],
            ['apar', 'APAR-003', 'APAR Powder 9 kg', 'Fuel station', 30, $kini->copy()->subDays(5), $kini->copy()->subDays(3), Sarana::SIAP],
            ['hydrant', 'HYD-001', 'Hydrant pilar fuel station', 'Fuel station', 30, $kini->copy()->subDays(8), null, Sarana::PERLU_PERBAIKAN],
            ['p3k', 'P3K-001', 'Kotak P3K kantor site', 'Kantor site lantai 1', 30, $kini->copy()->subDays(10), null, Sarana::SIAP],
            ['ambulans', 'AMB-001', 'Ambulans site', 'Klinik site', 7, null, null, Sarana::SIAP],
            ['scba', 'SCBA-001', 'SCBA 6,8 L set 1', 'Pos FAR KM 22', 30, $kini->copy()->subDays(9), null, Sarana::SIAP],
            ['gas_detector', 'GD-001', 'Gas detector 4 gas', 'Pos FAR KM 40', 7, $kini->copy()->subDays(2), null, Sarana::SIAP],
            ['aed', 'AED-001', 'AED kantor site', 'Lobi kantor site', 30, $kini->copy()->subDays(6), $kini->copy()->addMonths(10), Sarana::SIAP],
            ['fire_truck', 'FT-001', 'Fire truck 5.000 L', 'Pos FAR KM 22', 7, $kini->copy()->subDays(3), null, Sarana::SIAP],
            ['rope_rescue', 'RRK-001', 'Rope rescue kit tim A', 'Gudang ERT', 30, $kini->copy()->subDays(14), null, Sarana::SIAP],
        ];
        foreach ($daftar as [$jenis, $kode, $nama, $lokasi, $hari, $cek, $kedaluwarsa, $status]) {
            $sarana[$kode] = $this->baru(Sarana::class, [
                'kode' => $kode, 'jenis' => $jenis, 'nama' => $nama, 'lokasi' => $lokasi,
                'jadwal_cek_hari' => $hari, 'cek_terakhir' => $cek?->toDateString(),
                'kedaluwarsa' => $kedaluwarsa?->toDateString(), 'status' => $status,
                'token_qr' => \Illuminate\Support\Str::random(32),
            ]);
            $n++;

            if ($cek) {
                $butir = Katalog::butir($jenis);
                $hasil = array_map(fn ($b) => ['butir' => $b, 'sesuai' => true, 'catatan' => null], $butir);
                if ($status === Sarana::PERLU_PERBAIKAN && $hasil) {
                    $hasil[0]['sesuai'] = false;
                    $hasil[0]['catatan'] = 'Kopling selang bocor saat diuji.';
                }
                $this->baru(Cek::class, [
                    'sarana_id' => $sarana[$kode]->id, 'user_id' => $u1, 'tanggal' => $cek->toDateString(),
                    'hasil' => $hasil, 'status' => $status,
                ]);
                $n++;
            }
        }

        /* Kalibrasi: gas detector sengaja lewat supaya terbaca tidak siap
           walau cek fungsinya lulus kemarin lusa. */
        $sarana['GD-001']->update(['kalibrasi_sampai' => $kini->copy()->subDays(4)->toDateString()]);
        $sarana['SCBA-001']->update(['kalibrasi_sampai' => $kini->copy()->addMonths(5)->toDateString()]);

        /* ── skenario ── */
        $kebakaran = $this->baru(Skenario::class, [
            'user_id' => $u1, 'kode' => 'SKN-001', 'nama' => 'Kebakaran di workshop Pit 2', 'jenis' => 'kebakaran', 'tingkat' => 2,
            'lokasi' => 'Workshop Pit 2', 'pemicu' => 'Percikan las mengenai ceceran oli di lantai bay 3.',
            'dampak' => 'Cedera bakar, kerusakan unit dan bangunan workshop.',
            'tindakan_awal' => "Bunyikan alarm dan hentikan pekerjaan panas.\nPadamkan dengan APAR bila api masih kecil.\nEvakuasi ke Titik Kumpul Workshop Pit 2.",
            'titik_kumpul_id' => $sarana['TK-002']->id, 'target_evakuasi_menit' => 5, 'frekuensi_latihan_bulan' => 12, 'aktif' => true,
        ]);
        $tumpahan = $this->baru(Skenario::class, [
            'user_id' => $u1, 'kode' => 'SKN-002', 'nama' => 'Tumpahan solar di fuel station', 'jenis' => 'tumpahan_b3', 'tingkat' => 1,
            'lokasi' => 'Fuel station', 'tindakan_awal' => 'Hentikan pengisian, pasang spill kit, laporkan ke pengawas lingkungan.',
            'titik_kumpul_id' => $sarana['TK-001']->id, 'target_evakuasi_menit' => 4, 'frekuensi_latihan_bulan' => 12, 'aktif' => true,
        ]);
        $this->baru(Skenario::class, [
            'user_id' => $u1, 'kode' => 'SKN-003', 'nama' => 'Longsor dinding pit', 'jenis' => 'longsor', 'tingkat' => 3,
            'lokasi' => 'Pit 2 sisi timur', 'pemicu' => 'Hujan deras berkepanjangan dan retakan di crest.',
            'tindakan_awal' => 'Tarik semua unit dan orang dari zona bahaya, pasang barikade, hubungi geoteknik.',
            'titik_kumpul_id' => $sarana['TK-001']->id, 'target_evakuasi_menit' => 10, 'frekuensi_latihan_bulan' => 6, 'aktif' => true,
        ]);
        $n += 3;

        /* ── tim ── */
        $regu = [
            ['Komando Tanggap Darurat', 'ketua', null, [
                ['Dept Head HSE', 'Kepala Teknik Tambang (wakil)', true, 'Ahli K3 Pertambangan', 24],
            ]],
            ['Regu Pemadam Shift A', 'pemadam', 'A', [
                ['Regu A Satu', 'Mekanik', true, 'Damkar kelas D', 18],
                ['Regu A Dua', 'Operator', false, 'Damkar kelas D', 0.5],
                ['Regu A Tiga', 'Helper', false, null, null],
            ]],
            ['Regu P3K', 'p3k', null, [
                ['Paramedis Klinik', 'Paramedis', true, 'P3K tempat kerja', 12],
            ]],
            ['Regu Rescue Shift A', 'rescue', 'A', [
                ['Rescue A Satu', 'Operator', true, 'Penyelamat tambang', 20],
                ['Rescue A Dua', 'Mekanik', false, 'Penyelamat tambang', 20],
            ]],
        ];
        foreach ($regu as $i => [$nama, $peran, $shift, $anggota]) {
            $tim = $this->baru(Tim::class, ['nama' => $nama, 'peran' => $peran, 'shift' => $shift, 'urutan' => $i,
                'tugas' => $peran === 'ketua' ? 'Memimpin penanganan keadaan darurat dan memutuskan evakuasi.' : null,
                'kompetensi_wajib' => Katalog::USULAN_KOMPETENSI[$peran] ?? []]);
            $n++;
            foreach ($anggota as [$an, $jab, $pimpin, $sert, $bulan]) {
                $this->baru(Anggota::class, [
                    'tim_id' => $tim->id, 'nama' => $an, 'jabatan' => $jab, 'pimpinan_regu' => $pimpin, 'sertifikat' => $sert,
                    'berlaku_sampai' => $bulan === null ? null : $kini->copy()->addDays((int) round($bulan * 30))->toDateString(),
                ]);
                $n++;
            }
        }

        /* ── latihan ── */
        $tahun = $kini->year;
        $selesai = $kini->copy()->subDays(40)->setTime(9, 0);
        $l1 = $this->baru(Latihan::class, [
            'user_id' => $u1, 'skenario_id' => $tumpahan->id, 'kode' => "LAT/{$tahun}/001", 'jenis' => 'parsial',
            'rencana_tanggal' => $selesai->toDateString(), 'status' => Latihan::DISAHKAN, 'tanggal_pelaksanaan' => $selesai->toDateString(),
            'lokasi' => 'Fuel station', 'jumlah_peserta' => 14, 'jumlah_hadir' => 14,
            'alarm_pada' => $selesai, 'kumpul_pada' => $selesai->copy()->addSeconds(205), 'hitung_selesai_pada' => $selesai->copy()->addSeconds(290),
            'pengamat' => 'Pengawas Lingkungan', 'ringkasan' => 'Evakuasi selesai dalam target. Spill kit terpasang dalam 3 menit.', 'nilai' => 86,
            'disetujui_oleh' => $u2, 'disetujui_pada' => $selesai->copy()->subDays(14),
            'diajukan_oleh' => $u1, 'diajukan_pada' => $selesai->copy()->addDay(),
            'disahkan_oleh' => $u2, 'disahkan_pada' => $selesai->copy()->addDays(2),
        ]);

        $baru = $kini->copy()->subDays(3)->setTime(14, 0);
        $l2 = $this->baru(Latihan::class, [
            'user_id' => $u1, 'skenario_id' => $kebakaran->id, 'kode' => "LAT/{$tahun}/002", 'jenis' => 'penuh',
            'rencana_tanggal' => $baru->toDateString(), 'status' => Latihan::DIAJUKAN, 'tanggal_pelaksanaan' => $baru->toDateString(),
            'lokasi' => 'Workshop Pit 2', 'jumlah_peserta' => 32, 'jumlah_hadir' => 31,
            'alarm_pada' => $baru, 'kumpul_pada' => $baru->copy()->addSeconds(412), 'hitung_selesai_pada' => $baru->copy()->addSeconds(540),
            'pengamat' => 'Supervisor HSE', 'ringkasan' => 'Satu orang terlambat tiba karena tidak mendengar alarm di bay 3.', 'nilai' => 72,
            'disetujui_oleh' => $u2, 'disetujui_pada' => $baru->copy()->subDays(10),
            'diajukan_oleh' => $u1, 'diajukan_pada' => $baru->copy()->addDay(),
        ]);

        $this->baru(Latihan::class, [
            'user_id' => $u1, 'skenario_id' => $kebakaran->id, 'kode' => "LAT/{$tahun}/003", 'jenis' => 'tabletop',
            'rencana_tanggal' => $kini->copy()->addDays(21)->toDateString(), 'status' => Latihan::RENCANA, 'lokasi' => 'Ruang rapat site',
        ]);
        $n += 3;

        /* ── temuan + tindak lanjut ── */
        foreach ([
            ['Waktu evakuasi melebihi target (6:52, target 5 menit).', 'tinggi', true],
            ['Alarm tidak terdengar di bay 3 saat kompresor menyala.', 'sedang', false],
        ] as [$uraian, $tingkat, $otomatis]) {
            $tl = $this->baru(TindakLanjut::class, [
                'user_id' => $u1, 'sumber_type' => Latihan::class, 'sumber_id' => $l2->id, 'modul' => 'darurat',
                'judul' => 'Temuan latihan '.$l2->kode.': '.$uraian, 'kategori' => 'Tanggap darurat',
                'prioritas' => $tingkat === 'tinggi' ? 'tinggi' : 'sedang', 'status' => 'rencana',
                'target_selesai' => $kini->copy()->addDays(14)->toDateString(), 'uraian' => $uraian,
            ]);
            $this->baru(Temuan::class, ['latihan_id' => $l2->id, 'uraian' => $uraian, 'tingkat' => $tingkat, 'otomatis' => $otomatis, 'tindak_lanjut_id' => $tl->id]);
            $n += 2;
        }
        $this->baru(Temuan::class, ['latihan_id' => $l1->id, 'uraian' => 'Rambu jalur evakuasi fuel station pudar.', 'tingkat' => 'rendah', 'otomatis' => false]);
        $n++;

        $n += $this->daruratOrganisasi($kini, $u1, $sarana);

        /* ── kontak ── */
        foreach ([
            ['IGD RSUD Kabupaten', 'rumah_sakit', 'RSUD', '(0541) 000000', 45, 0],
            ['Pos Pemadam Kebakaran Kecamatan', 'pemadam', 'Damkar', '113', 30, 1],
            ['Polsek setempat', 'polisi', 'Kepolisian', '110', 25, 2],
            ['BPBD Kabupaten', 'bpbd', 'BPBD', '(0541) 000001', 60, 3],
        ] as [$nama, $jenis, $instansi, $tel, $menit, $urut]) {
            $this->baru(Kontak::class, ['nama' => $nama, 'jenis' => $jenis, 'instansi' => $instansi, 'telepon' => $tel, 'waktu_tempuh_menit' => $menit, 'urutan' => $urut]);
            $n++;
        }

        $n += $this->daruratJarak();
        $n += $this->daruratAktivasi($kini, $u1, $sarana);
        $n += $this->daruratUjian($kini, $u1);

        return $n;
    }

    /** Mitra, struktur komando, zona, roster, dan kompetensi (Update 64). */
    private function daruratOrganisasi(\Illuminate\Support\Carbon $kini, ?int $u1, array $sarana): int
    {
        $n = 0;

        $mitraA = $this->baru(Mitra::class, [
            'nama' => 'PT Contoh Angkut Nusantara', 'singkatan' => 'CAN', 'pic' => 'Bayu Rekaan', 'jabatan_pic' => 'PJO',
            'telepon' => '0800-0000-1101', 'jumlah_personel' => 8, 'sumber_daya' => "1 ambulans\n1 tim rescue jalan angkut",
            'nomor_perjanjian' => 'MA/CAN/2026/01', 'berlaku_sampai' => $kini->copy()->addMonths(9)->toDateString(), 'aktif' => true, 'urutan' => 0,
        ]);
        $mitraB = $this->baru(Mitra::class, [
            'nama' => 'PT Contoh Pelabuhan Mandiri', 'singkatan' => 'CPM', 'pic' => 'Sari Rekaan', 'jabatan_pic' => 'HSE Dept Head',
            'telepon' => '0800-0000-1102', 'jumlah_personel' => 5, 'sumber_daya' => 'Pompa portabel dan perahu karet',
            'nomor_perjanjian' => 'MA/CPM/2025/03', 'berlaku_sampai' => $kini->copy()->subDays(10)->toDateString(), 'aktif' => true, 'urutan' => 1,
        ]);
        $n += 2;

        /* Struktur bawaan dengan nama rekaan; Fire Warden sengaja kosong. */
        $nama = [
            'ermc' => ['Kepala Teknik Rekaan', '0800-0000-2001'], 'wermc' => ['Wakil KTT Rekaan', '0800-0000-2002'],
            'erc' => ['Koordinator Rekaan', '0800-0000-2003'], 'ecc' => ['Leader ECC Rekaan', '0800-0000-2004'],
            'rescue' => ['Rescue A Satu', '0800-0000-2005'], 'p3k' => ['Paramedis Klinik', '0800-0000-2006'],
            'pemadam' => ['Regu A Satu', '0800-0000-2007'], 'evakuasi' => ['Warden Rekaan', '0800-0000-2008'],
            'keamanan' => ['Danru Keamanan Rekaan', '0800-0000-2009'],
        ];
        $id = [];
        foreach (Katalog::STRUKTUR_BAKU as $i => [$kunci, $induk, $lapis, $jabatan, $singkatan, $fungsi, $tugas]) {
            $id[$kunci] = $this->baru(Posisi::class, [
                'induk_id' => $induk ? $id[$induk] : null, 'lapis' => $lapis, 'jabatan' => $jabatan, 'singkatan' => $singkatan,
                'fungsi' => $fungsi, 'tugas' => $tugas, 'urutan' => $i,
                'nama' => $nama[$kunci][0] ?? null, 'telepon' => $nama[$kunci][1] ?? null,
            ])->id;
            $n++;
        }
        $this->baru(Posisi::class, [
            'induk_id' => $id['erc'], 'mitra_id' => $mitraA->id, 'lapis' => 'pendukung', 'jabatan' => 'Koordinator rescue jalan angkut',
            'fungsi' => 'rescue', 'nama' => 'Bayu Rekaan', 'telepon' => '0800-0000-1101', 'urutan' => 20,
            'tugas' => ['Mengerahkan tim rescue mitra di jalan angkut atas permintaan ERC.'],
        ]);
        $n++;

        /* Zona koridor jalan angkut. */
        $zona = [];
        foreach ([
            ['Z1', 'Zona hilir / pelabuhan', 0, 14, 'Pos FAR KM 5', 'Pelabuhan dan jalan angkut KM 0 sampai 14', 'Ambulans KM 5 (mitra CAN)', 'emerald'],
            ['Z2', 'Zona tengah bawah', 15, 30, 'Pos FAR KM 22', 'Jalan angkut KM 15 sampai 30', 'Ambulans KM 5', 'amber'],
            ['Z3', 'Zona tengah atas', 31, 49, 'Pos FAR KM 40', 'Jalan angkut KM 31 sampai 49', 'Ambulans KM 5 dan KM 63', 'orange'],
            ['Z4', 'Zona hulu / tambang', 50, 63, 'Pos FAR KM 63', 'Pit, workshop, CPP, dan KM 50 sampai 63', 'Ambulans KM 63', 'red'],
        ] as $i => [$kode, $nm, $a, $b, $pos, $cakupan, $amb, $warna]) {
            $zona[$kode] = $this->baru(Zona::class, [
                'kode' => $kode, 'nama' => $nm, 'km_awal' => $a, 'km_akhir' => $b, 'pos_far' => $pos, 'cakupan' => $cakupan,
                'ambulans' => $amb, 'pic' => 'PIC zona '.$kode, 'telepon' => '0800-0000-30'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                'warna' => $warna, 'urutan' => $i,
            ]);
            $n++;
        }
        foreach (['SCBA-001' => 'Z2', 'FT-001' => 'Z2', 'GD-001' => 'Z3', 'AMB-001' => 'Z4'] as $kode => $z) {
            $sarana[$kode]->update(['zona_id' => $zona[$z]->id]);
        }

        /* Anggota: mitra, golongan darah, MCU; kompetensi beragam. */
        $anggota = Anggota::withoutGlobalScopes()->where('company_id', $this->c->id)->with('tim')->get()->keyBy('nama');
        $gol = ['A+', 'O+', 'B+', 'AB+', 'O+', 'A+', 'B+'];
        $i = 0;
        foreach ($anggota as $a) {
            $a->update([
                'golongan_darah' => $gol[$i++ % count($gol)],
                'mcu_tanggal' => $kini->copy()->subMonths(4)->toDateString(), 'mcu_hasil' => 'fit',
                'mcu_berlaku_sampai' => $kini->copy()->addMonths(8)->toDateString(),
            ]);
        }
        $anggota['Rescue A Dua']?->update(['mitra_id' => $mitraA->id, 'mcu_hasil' => 'fit_catatan', 'mcu_berlaku_sampai' => $kini->copy()->addDays(20)->toDateString()]);
        $anggota['Regu A Tiga']?->update(['mcu_hasil' => null, 'mcu_tanggal' => null, 'mcu_berlaku_sampai' => null]);
        foreach (['Rescue A Satu', 'Rescue A Dua', 'Regu A Satu'] as $nm) {
            $anggota[$nm]?->update(['fit_test_tanggal' => $kini->copy()->subMonths(2)->toDateString(), 'fit_test_hasil' => 'lulus',
                'fit_test_berlaku_sampai' => $kini->copy()->addMonths(10)->toDateString()]);
        }

        $pelatihan = $this->baru(Pelatihan::class, [
            'user_id' => $u1, 'kode' => 'PLT/'.$kini->year.'/001', 'judul' => 'Pertolongan pertama dan CPR untuk ERT', 'kompetensi' => 'first_aid',
            'tanggal' => $kini->copy()->subMonths(3)->toDateString(), 'jam' => 16, 'penyelenggara' => 'Lembaga Pelatihan Rekaan',
            'lokasi' => 'Ruang rapat site', 'masa_berlaku_bulan' => 24,
        ]);
        $n++;

        $berlaku = $kini->copy()->subMonths(3)->addMonths(24)->toDateString();
        foreach ($anggota as $a) {
            $lulus = $a->nama !== 'Regu A Tiga';
            $k = $lulus ? $this->baru(Kompetensi::class, [
                'anggota_id' => $a->id, 'pelatihan_id' => $pelatihan->id, 'kompetensi' => 'first_aid', 'nomor' => $pelatihan->kode,
                'lembaga' => 'Lembaga Pelatihan Rekaan', 'terbit' => $pelatihan->tanggal->toDateString(), 'berlaku_sampai' => $berlaku,
            ]) : null;
            $this->baru(Peserta::class, ['pelatihan_id' => $pelatihan->id, 'anggota_id' => $a->id, 'hadir' => $lulus, 'lulus' => $lulus,
                'nilai' => $lulus ? 80 + ($a->id % 15) : null, 'kompetensi_id' => $k?->id]);
            $n += $lulus ? 2 : 1;
        }

        $sert = [
            ['Dept Head HSE', 'ics', 18], ['Regu A Satu', 'fire_fighting', 14], ['Regu A Satu', 'scba', 14],
            ['Regu A Dua', 'fire_fighting', 0.7], ['Regu A Dua', 'scba', 14], ['Paramedis Klinik', 'cpr_aed', 10],
            ['Rescue A Satu', 'rescue_tambang', 20], ['Rescue A Satu', 'rope_rescue', 12], ['Rescue A Satu', 'confined_space', 12], ['Rescue A Satu', 'scba', 12],
            ['Rescue A Dua', 'rescue_tambang', 20], ['Rescue A Dua', 'rope_rescue', -1], ['Rescue A Dua', 'scba', 12],
        ];
        foreach ($sert as [$nm, $komp, $bulan]) {
            if (!isset($anggota[$nm])) continue;
            $this->baru(Kompetensi::class, [
                'anggota_id' => $anggota[$nm]->id, 'kompetensi' => $komp, 'nomor' => strtoupper($komp).'-'.str_pad((string) $anggota[$nm]->id, 4, '0', STR_PAD_LEFT),
                'lembaga' => 'Lembaga Sertifikasi Rekaan', 'terbit' => $kini->copy()->subYear()->toDateString(),
                'berlaku_sampai' => $kini->copy()->addDays((int) round($bulan * 30))->toDateString(),
            ]);
            $n++;
        }

        /* Roster: minggu ini dan minggu depan, dua shift. */
        $senin = $kini->copy()->startOfWeek();
        $jaga = [
            ['siang', 'leader', 'Rescue A Satu', null, 'Z2'], ['siang', 'paramedis', 'Paramedis Klinik', null, 'Z4'],
            ['siang', 'anggota', 'Regu A Satu', null, 'Z2'], ['siang', 'pengemudi', 'Pengemudi Ambulans Rekaan', $mitraA, 'Z1'],
            ['malam', 'leader', 'Regu A Dua', null, 'Z2'], ['malam', 'anggota', 'Rescue A Dua', $mitraA, 'Z3'],
            ['malam', 'paramedis', 'Paramedis Malam Rekaan', null, 'Z4'], ['off', 'anggota', 'Regu A Tiga', null, null],
        ];
        foreach ([0, 7] as $geser) {
            foreach ($jaga as $j => [$shift, $posisi, $nm, $mitra, $z]) {
                /* Minggu depan shift bergilir: siang menjadi malam dan sebaliknya. */
                $s = $geser === 0 ? $shift : ['siang' => 'malam', 'malam' => 'siang', 'off' => 'off'][$shift];
                $this->baru(Roster::class, [
                    'anggota_id' => $anggota[$nm]->id ?? null, 'mitra_id' => $mitra?->id ?? $anggota[$nm]->mitra_id ?? null,
                    'zona_id' => $z ? $zona[$z]->id : null, 'nama' => $nm, 'posisi' => $posisi,
                    'telepon' => '0800-0000-40'.str_pad((string) ($j + 1), 2, '0', STR_PAD_LEFT), 'shift' => $s,
                    'mulai' => $senin->copy()->addDays($geser)->toDateString(), 'selesai' => $senin->copy()->addDays($geser + 6)->toDateString(),
                ]);
                $n++;
            }
        }

        return $n;
    }

    /** Klinik rujukan dan jarak tiap zona ke faskes (Update 64). */
    private function daruratJarak(): int
    {
        $rs = Kontak::withoutGlobalScopes()->where('company_id', $this->c->id)->where('jenis', 'rumah_sakit')->first();
        $rs?->update(['rujukan' => 'berat']);
        $klinik = $this->baru(Kontak::class, ['nama' => 'Klinik Pratama Rekaan', 'jenis' => 'klinik', 'instansi' => 'Klinik swasta',
            'telepon' => '0800-0000-5001', 'waktu_tempuh_menit' => 15, 'rujukan' => 'ringan', 'urutan' => 4]);
        $n = 1;

        $zona = Zona::withoutGlobalScopes()->where('company_id', $this->c->id)->orderBy('km_awal')->get()->values();
        $jarakRs = [42, 25, 43, 66];
        $jarakKlinik = [12, 34, 52, 75];
        foreach ($zona as $i => $z) {
            if ($rs) { $this->baru(Jarak::class, ['zona_id' => $z->id, 'kontak_id' => $rs->id, 'jarak_km' => $jarakRs[$i] ?? 50]); $n++; }
            $this->baru(Jarak::class, ['zona_id' => $z->id, 'kontak_id' => $klinik->id, 'jarak_km' => $jarakKlinik[$i] ?? 50]);
            $n++;
        }

        return $n;
    }
    /** Aktivasi darurat contoh (Update 65): satu nyata ditutup, satu simulasi berjalan. */
    private function daruratAktivasi(\Illuminate\Support\Carbon $kini, ?int $u1, array $sarana): int
    {
        $cid = $this->c->id;
        $zona = Zona::withoutGlobalScopes()->where('company_id', $cid)->where('kode', 'Z2')->first();
        $rs = Kontak::withoutGlobalScopes()->where('company_id', $cid)->where('jenis', 'rumah_sakit')->first();
        $regu = Tim::withoutGlobalScopes()->where('company_id', $cid)->where('peran', 'rescue')->first();
        $n = 0;

        $lapor = $kini->copy()->subDays(18)->setTime(14, 12);
        $a = $this->baru(Aktivasi::class, [
            'nomor' => 'ERA/'.$lapor->year.'/001', 'simulasi' => false, 'judul' => 'Dump truck terguling di tikungan jalan angkut',
            'jenis' => 'kecelakaan_unit', 'tingkat' => 2, 'status' => Aktivasi::DITUTUP,
            'lokasi' => 'Jalan angkut, tikungan dekat patok rekaan 27', 'km' => 27.5, 'zona_id' => $zona?->id,
            'kejadian' => 'Dump truck terguling ke sisi kiri, operator terjepit di kabin', 'bahaya' => 'Tumpahan solar dari tangki, unit belum stabil',
            'akses' => 'Masuk dari arah KM 22, jalur kanan aman', 'jumlah_korban' => 2, 'kebutuhan' => 'Ambulans, alat hidrolik, spinal board, APAR',
            'pelapor' => 'Pengawas Rekaan Satu', 'kanal' => 'radio', 'komandan' => 'Leader ERT Rekaan',
            'waktu_lapor' => $lapor, 'waktu_dispatch' => $lapor->copy()->addMinutes(2), 'waktu_tiba' => $lapor->copy()->addMinutes(11),
            'waktu_terkendali' => $lapor->copy()->addMinutes(48), 'waktu_ditutup' => $lapor->copy()->addMinutes(150),
            'ringkasan' => 'Operator dievakuasi dengan alat hidrolik dan spinal board, dirujuk ke rumah sakit. Pengemudi unit pengawal luka ringan, ditangani di Pos FAR. Tumpahan solar diserap spill kit.',
            'pelajaran' => 'Alat hidrolik tiba 8 menit setelah regu karena disimpan di pos lain. Usulkan satu set di Pos FAR KM 22.',
            'user_id' => $u1,
        ]);
        $n++;

        foreach ([
            [$regu ? 'regu' : 'luar', $regu?->id, null, $regu?->nama ?? 'Regu rescue', 2, 11, 140],
            ['sarana', null, $sarana['AMB-001']->id ?? null, 'AMB-001 · Ambulans site', 2, 13, 120],
            ['sarana', null, $sarana['FT-001']->id ?? null, 'FT-001 · Fire truck 5.000 L', 4, 15, 95],
        ] as [$jenis, $tim, $sid, $nama, $kirim, $tiba, $kembali]) {
            $this->baru(Pengerahan::class, [
                'aktivasi_id' => $a->id, 'jenis' => $jenis, 'tim_id' => $tim, 'sarana_id' => $sid, 'nama' => $nama,
                'dikirim' => $lapor->copy()->addMinutes($kirim), 'tiba' => $lapor->copy()->addMinutes($tiba), 'kembali' => $lapor->copy()->addMinutes($kembali),
            ]);
            $n++;
        }

        $this->baru(Korban::class, [
            'aktivasi_id' => $a->id, 'nama' => 'Operator Rekaan Dua', 'perusahaan' => 'Kontraktor Rekaan', 'jabatan' => 'Operator dump truck',
            'triase' => 'P2', 'kesadaran' => 'V', 'kondisi' => [8, 13, 22], 'keluhan' => 'Nyeri punggung, kaki kiri terjepit',
            'tindakan' => 'Imobilisasi spinal board, oksigen, pembebasan dengan alat hidrolik', 'status' => 'di_faskes', 'kontak_id' => $rs?->id,
            'ditemukan' => $lapor->copy()->addMinutes(11), 'ditangani' => $lapor->copy()->addMinutes(12),
            'berangkat' => $lapor->copy()->addMinutes(41), 'tiba_faskes' => $lapor->copy()->addMinutes(78),
        ]);
        $this->baru(Korban::class, [
            'aktivasi_id' => $a->id, 'nama' => 'Pengemudi Rekaan Tiga', 'perusahaan' => 'Kontraktor Rekaan', 'jabatan' => 'Pengemudi LV',
            'triase' => 'P4', 'kesadaran' => 'A', 'kondisi' => [], 'keluhan' => 'Lecet di lengan kanan',
            'tindakan' => 'Pembersihan dan pembalutan luka', 'status' => 'pulang', 'kontak_id' => null,
            'ditemukan' => $lapor->copy()->addMinutes(11), 'ditangani' => $lapor->copy()->addMinutes(20),
        ]);
        $n += 2;

        foreach ([
            [0, 'status', 'Aktivasi dibuka. Tingkat 2 · mengerahkan tim site. Laporan dari Pengawas Rekaan Satu lewat Radio.', true],
            [2, 'pengerahan', 'Dikerahkan: regu rescue dan ambulans site.', true],
            [4, 'pengerahan', 'Dikerahkan: FT-001 untuk antisipasi tumpahan solar.', true],
            [11, 'pengerahan', 'Regu rescue tiba di lokasi.', true],
            [12, 'korban', 'Operator Rekaan Dua mulai ditangani, triase P2.', true],
            [19, 'tindakan', 'Alat hidrolik diminta dari pos lain.', false],
            [36, 'tindakan', 'Korban terbebas dari kabin, dipasang spinal board.', false],
            [41, 'korban', 'Operator Rekaan Dua: status dalam perjalanan ke faskes, rujukan ke '.($rs?->nama ?? 'rumah sakit').'.', true],
            [48, 'status', 'Keadaan darurat dinyatakan terkendali.', true],
            [78, 'korban', 'Operator Rekaan Dua tiba di faskes.', true],
            [150, 'status', 'Aktivasi ditutup.', true],
        ] as [$menit, $jenis, $isi, $oto]) {
            $this->baru(LogEcc::class, [
                'aktivasi_id' => $a->id, 'waktu' => $lapor->copy()->addMinutes($menit), 'jenis' => $jenis, 'isi' => $isi,
                'oleh' => 'Petugas ECC Rekaan', 'otomatis' => $oto, 'user_id' => $u1,
            ]);
            $n++;
        }

        /* Simulasi berjalan: menyalakan panel "keadaan darurat berjalan". */
        $mulai = $kini->copy()->subMinutes(25);
        $sim = $this->baru(Aktivasi::class, [
            'nomor' => 'SIM/'.$mulai->year.'/001', 'simulasi' => true, 'judul' => 'Simulasi kebakaran fuel station',
            'jenis' => 'kebakaran', 'tingkat' => 2, 'status' => Aktivasi::AKTIF, 'lokasi' => 'Fuel station', 'km' => 3.0,
            'zona_id' => Zona::withoutGlobalScopes()->where('company_id', $cid)->where('kode', 'Z1')->value('id'),
            'kejadian' => 'Api di nozzle dispenser 2', 'bahaya' => 'Uap BBM, tangki timbun di dekatnya', 'akses' => 'Gerbang utara',
            'jumlah_korban' => 1, 'kebutuhan' => 'Fire truck, APAR, AED', 'pelapor' => 'Operator fuel rekaan', 'kanal' => 'telepon',
            'waktu_lapor' => $mulai, 'waktu_dispatch' => $mulai->copy()->addMinutes(1), 'user_id' => $u1,
        ]);
        $this->baru(Korban::class, [
            'aktivasi_id' => $sim->id, 'nama' => 'Peran korban simulasi', 'triase' => 'P1', 'kesadaran' => 'U', 'kondisi' => [1],
            'status' => 'di_tkp', 'ditemukan' => $mulai->copy()->addMinutes(6),
        ]);
        $this->baru(LogEcc::class, [
            'aktivasi_id' => $sim->id, 'waktu' => $mulai, 'jenis' => 'status', 'isi' => 'Aktivasi simulasi dibuka.', 'otomatis' => true, 'user_id' => $u1,
        ]);
        $n += 3;

        return $n;
    }

    /**
     * Bank soal, paket ujian, dan papan siaga (Update 66).
     *
     * Soal di sini ditulis sendiri sebagai contoh, bukan salinan bank
     * soal lembaga mana pun. Bank soal perusahaan diimpor lewat berkas.
     * Ambang lulus 70 hanya isian contoh perusahaan rekaan.
     */
    private function daruratUjian(\Illuminate\Support\Carbon $kini, ?int $u1): int
    {
        $n = 0;
        $bank = [
            ['P3K', 'Pertolongan pertama (contoh)', [
                ['Langkah pertama sebelum mendekati korban adalah', 'Memastikan lokasi aman bagi penolong', 'Langsung memberi napas buatan', 'Memindahkan korban ke kendaraan', 'Memberi minum korban', 'a', 'Prinsip 3A: aman diri, aman lingkungan, aman korban.'],
                ['Perdarahan hebat pada lengan paling awal dikendalikan dengan', 'Kompres air hangat', 'Tekanan langsung pada luka', 'Mengangkat kaki korban', 'Memberi obat pereda nyeri', 'b', 'Tekanan langsung adalah tindakan awal kontrol perdarahan.'],
                ['Korban tidak sadar dan bernapas normal sebaiknya diletakkan dalam posisi', 'Telentang dengan kepala ditekuk', 'Duduk bersandar', 'Posisi pemulihan miring', 'Tengkurap dengan tangan di bawah dada', 'c', 'Posisi pemulihan menjaga jalan napas tetap terbuka bila tidak ada dugaan cedera tulang belakang.'],
                ['Tanda bahwa korban membutuhkan RJP segera adalah', 'Korban mengeluh pusing', 'Korban tidak sadar dan tidak bernapas normal', 'Korban berkeringat', 'Korban muntah satu kali', 'b', null],
            ]],
            ['PKB', 'Pemadaman kebakaran (contoh)', [
                ['Kebakaran bahan bakar cair termasuk kelas', 'A', 'B', 'C', 'D', 'b', 'Kelas B mencakup cairan dan gas mudah terbakar.'],
                ['Saat memakai APAR, nozzle diarahkan ke', 'Ujung atas nyala api', 'Asap yang paling tebal', 'Pangkal api', 'Dinding di belakang api', 'c', null],
                ['Air tidak boleh dipakai pada kebakaran yang melibatkan', 'Kayu dan kertas', 'Peralatan listrik bertegangan', 'Kain', 'Sampah kering', 'b', 'Air menghantar listrik dan membahayakan penolong.'],
                ['Segitiga api terdiri dari', 'Panas, bahan bakar, oksigen', 'Asap, panas, air', 'Oksigen, nitrogen, panas', 'Bahan bakar, karbon, asap', 'a', null],
            ]],
            ['KOM', 'Komunikasi darurat (contoh)', [
                ['Huruf H dalam format laporan ETHANE berarti', 'Hospital', 'Hazards', 'Helper', 'Height', 'b', 'Bahaya yang masih aktif di lokasi.'],
                ['Informasi yang paling dahulu disampaikan saat melapor ke ECC adalah', 'Nama atasan pelapor', 'Lokasi persis kejadian', 'Merek unit yang terlibat', 'Cuaca hari itu', 'b', null],
                ['Kanal radio darurat sebaiknya dipakai untuk', 'Percakapan rutin produksi', 'Laporan dan komando keadaan darurat', 'Uji coba radio baru', 'Pengumuman istirahat', 'b', null],
                ['Setelah ECC menerima laporan, langkah berikutnya adalah', 'Menunggu laporan tertulis', 'Mengaktifkan dan mengerahkan tim respon', 'Menutup kanal radio', 'Menghubungi media', 'b', null],
            ]],
        ];
        $soalId = [];
        foreach ($bank as $u => [$kode, $nama, $daftar]) {
            $b = $this->baru(Bab::class, ['kode' => $kode, 'nama' => $nama, 'urutan' => $u + 1]);
            $n++;
            foreach ($daftar as $i => [$tanya, $a, $bb, $c, $d, $kunci, $jelas]) {
                $q = $this->baru(Soal::class, [
                    'bab_id' => $b->id, 'nomor' => $i + 1, 'pertanyaan' => $tanya, 'opsi' => ['a' => $a, 'b' => $bb, 'c' => $c, 'd' => $d],
                    'jawaban' => $kunci, 'penjelasan' => $jelas, 'aktif' => true, 'publik' => $i < 2,
                ]);
                $soalId[$q->id] = $kunci;
                $n++;
            }
        }

        $uj = $this->baru(Ujian::class, [
            'kode' => 'UJI/'.$kini->year.'/001', 'judul' => 'Uji tulis dasar ERT (contoh)', 'bab' => null, 'jumlah_soal' => 10,
            'durasi_menit' => 20, 'ambang_lulus' => 70, 'kompetensi' => null, 'masa_berlaku_bulan' => null, 'buka' => true, 'user_id' => $u1,
        ]);
        $n++;

        $ids = array_keys($soalId);
        foreach ([['Anggota Rekaan Satu', 10, 9], ['Anggota Rekaan Dua', 40, 6], ['Anggota Rekaan Tiga', 75, 8]] as [$nama, $hari, $benar]) {
            $pilih = array_slice($ids, 0, 10);
            $jawaban = [];
            foreach ($pilih as $k => $id) {
                $jawaban[(string) $id] = $k < $benar ? $soalId[$id] : ($soalId[$id] === 'a' ? 'b' : 'a');
            }
            $mulai = $kini->copy()->subDays($hari)->setTime(9, 0);
            $skor = $benar * 10;
            $this->baru(Sesi::class, [
                'ujian_id' => $uj->id, 'user_id' => $u1, 'nama' => $nama, 'soal' => $pilih, 'jawaban' => $jawaban,
                'mulai' => $mulai, 'selesai' => $mulai->copy()->addMinutes(14), 'benar' => $benar, 'skor' => $skor, 'lulus' => $skor >= 70,
            ]);
            $n++;
        }

        $this->baru(Papan::class, [
            'nama' => 'Pos FAR contoh', 'token' => \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(32)),
            'zona_id' => null, 'tampil_siaga' => true, 'tampil_kuis' => true, 'aktif' => true,
        ]);

        return $n + 1;
    }
}
