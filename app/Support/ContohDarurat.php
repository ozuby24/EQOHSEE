<?php

namespace App\Support;

use App\Models\Darurat\{Anggota, Cek, Kontak, Latihan, Sarana, Skenario, Temuan, Tim};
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
        ];
        foreach ($regu as $i => [$nama, $peran, $shift, $anggota]) {
            $tim = $this->baru(Tim::class, ['nama' => $nama, 'peran' => $peran, 'shift' => $shift, 'urutan' => $i,
                'tugas' => $peran === 'ketua' ? 'Memimpin penanganan keadaan darurat dan memutuskan evakuasi.' : null]);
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

        return $n;
    }
}
