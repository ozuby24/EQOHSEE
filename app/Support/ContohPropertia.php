<?php

namespace App\Support;

use App\Models\Propertia as P;
use App\Support\Propertia\{Hitung as HitungPropertia, Katalog as KatalogPropertia};

/**
 * Data contoh PROPERTIA — Developer Perumahan.
 *
 * Satu kawasan, Green Hills Residence, dengan empat tipe rumah dan 42
 * kavling di empat blok, mengikuti data demo aplikasi PROPERTIA. Setiap
 * status kavling punya transaksi yang menjelaskannya, persis seperti
 * yang dihasilkan alurnya: kavling Terjual punya penjualan akad, kavling
 * SP3K punya KPR yang SP3K-nya terbit, kavling Booking punya booking
 * aktif — sehingga site plan, pipeline, dan dasbor bercerita hal yang
 * sama.
 *
 * Yang sengaja dimuat supaya layar peringatan ikut tampil: satu booking
 * hampir habis dan satu yang sudah lewat, cicilan DP yang lewat jatuh
 * tempo, tenggat legal minggu ini, kasbon yang menunggu, dua unit yang
 * melebihi anggaran, satu unit terlambat, dan material yang dipakai di
 * atas standar. Semua angka tetap untuk satu perusahaan: memuat ulang
 * tidak mengubah apa pun.
 */
trait ContohPropertia
{
    private const KELAS_PROPERTIA = [
        P\Proyek::class, P\TipeRumah::class, P\Kavling::class, P\Lead::class, P\Customer::class, P\Booking::class,
        P\Penjualan::class, P\Kpr::class, P\Legal::class, P\Berkas::class, P\Notaris::class, P\Bank::class,
        P\Pembayaran::class, P\Biaya::class, P\Progres::class, P\Material::class, P\MaterialMasuk::class,
        P\MaterialPakai::class, P\Supplier::class, P\Tukang::class, P\Kasbon::class, P\Campaign::class, P\TemplateWa::class,
        P\Peta::class, P\Foto::class, P\Iklan::class,
    ];

    private function propertia(): int
    {
        $awal = $this->hitungMilikPropertia();
        $this->propertiaIsi();

        return $this->hitungMilikPropertia() - $awal;
    }

    private function hitungMilikPropertia(): int
    {
        return array_sum(array_map(fn ($k) => $k::withoutGlobalScopes()->where('company_id', $this->c->id)->count(), self::KELAS_PROPERTIA));
    }

    private function propertiaBuat(string $kelas, array $data): \Illuminate\Database\Eloquent\Model
    {
        return $kelas::withoutGlobalScopes()->create($data + ['company_id' => $this->c->id, 'user_id' => $this->pengaju?->id]);
    }

    private function propertiaIsi(): void
    {
        $hari = $this->kini->copy()->startOfDay();
        $tgl = fn (int $selisih) => $hari->copy()->addDays($selisih)->toDateString();
        $buat = fn (string $kelas, array $data) => $this->propertiaBuat($kelas, $data);
        $juta = fn (float $v) => (int) round($v * 1_000_000);
        $proyek = 'Green Hills Residence';

        /* ---------- data master ---------- */
        $buat(P\Proyek::class, ['nama' => $proyek, 'kode' => 'GHR', 'kota' => 'Balikpapan', 'alamat' => 'Jl. Soekarno-Hatta Km 9, Balikpapan Utara',
            'luas_lahan' => 42_000, 'jumlah_kavling' => 42, 'status' => 'Pembangunan', 'tanggal_peluncuran' => $tgl(-430),
            'keterangan' => 'Kawasan 42 unit di empat blok dengan taman tengah dan satu gerbang.']);

        $tipe = [
            'A' => ['Type 36/72', 72, 36, 2, 1, 1, 465, 210],
            'B' => ['Type 45/90', 90, 45, 2, 1, 1, 595, 265],
            'C' => ['Type 54/105', 105, 54, 3, 2, 1, 735, 330],
            'D' => ['Type 70/120', 120, 70, 3, 2, 2, 950, 445],
        ];
        foreach ($tipe as [$nama, $lt, $lb, $kt, $km, $lantai, $harga]) {
            $buat(P\TipeRumah::class, ['nama' => $nama, 'proyek' => $proyek, 'luas_tanah' => $lt, 'luas_bangunan' => $lb, 'kamar_tidur' => $kt,
                'kamar_mandi' => $km, 'lantai' => $lantai, 'harga_dasar' => $juta($harga), 'status' => 'Aktif',
                'spesifikasi' => "Pondasi batu kali dan footplat · dinding bata ringan diplester aci · rangka atap baja ringan, genteng metal · lantai keramik 60×60 · kusen aluminium · listrik 2.200 VA"]);
        }

        $bank = [['Bank BTN', 'Dimas Ardiansyah', 7.25], ['Bank BRI', 'Novita Sari', 7.5], ['Bank Mandiri', 'Arief Rahman', 7.75], ['Bank Syariah Indonesia', 'Hafiz Ramadhan', 8.0]];
        foreach ($bank as [$nama, $pic, $bunga]) {
            $buat(P\Bank::class, ['nama' => $nama, 'pic' => $pic, 'telepon' => '0812'.str_pad((string) (crc32($nama) % 100_000_000), 8, '0', STR_PAD_LEFT), 'bunga' => $bunga, 'status' => 'Aktif']);
        }
        $notaris = ['Ratna Dewi, S.H., M.Kn.', 'Bambang Susilo, S.H.', 'Clara Wibowo, S.H., M.Kn.'];
        foreach ($notaris as $i => $nama) {
            $buat(P\Notaris::class, ['nama' => $nama, 'kantor' => 'Kantor Notaris & PPAT '.explode(',', $nama)[0], 'telepon' => '0542-87'.(1200 + $i * 37),
                'email' => 'notaris'.($i + 1).'@contoh.test', 'alamat' => 'Jl. Jenderal Sudirman No. '.(12 + $i * 9).', Balikpapan', 'status' => 'Aktif']);
        }

        $material = [
            ['Semen 50 kg', 'sak', 'Bahan Bangunan', 68_000, 160], ['Pasir Pasang', 'm³', 'Bahan Bangunan', 285_000, 18],
            ['Bata Ringan 10 cm', 'm³', 'Bahan Bangunan', 690_000, 9], ['Besi Beton 10 mm', 'batang', 'Besi', 92_000, 110],
            ['Keramik 60×60', 'dus', 'Keramik', 145_000, 42], ['Genteng Metal', 'lembar', 'Bahan Bangunan', 38_000, 120],
            ['Cat Tembok 25 kg', 'pail', 'Cat', 520_000, 4], ['Pipa PVC 3/4"', 'batang', 'Sanitair', 41_000, 14],
        ];
        foreach ($material as [$nama, $satuan, $kat, $harga, $std]) {
            $buat(P\Material::class, ['nama' => $nama, 'satuan' => $satuan, 'kategori' => $kat, 'harga_standar' => $harga, 'pemakaian_standar' => $std]);
        }
        $supplier = [['TB Sumber Rejeki', 'Bahan Bangunan', 'Pak Haris'], ['CV Baja Perkasa', 'Besi', 'Ibu Merry'], ['Graha Keramik Borneo', 'Keramik', 'Pak Yudi'], ['Toko Cat Pelangi', 'Cat', 'Ko Hendri']];
        foreach ($supplier as $i => [$nama, $kat, $kontak]) {
            $buat(P\Supplier::class, ['nama' => $nama, 'kategori' => $kat, 'kontak' => $kontak, 'telepon' => '0813'.(46_120_000 + $i * 731_517), 'alamat' => 'Balikpapan', 'status' => 'Aktif']);
        }
        $tukang = [['Pak Sarmin', 'Mandor', 'Umum', 250_000], ['Pak Joko', 'Kepala Tukang', 'Batu', 200_000], ['Mas Eko', 'Tukang', 'Batu', 160_000], ['Pak Udin', 'Tukang', 'Kayu', 165_000],
            ['Mas Rudi', 'Tukang', 'Besi', 165_000], ['Pak Darto', 'Tukang', 'Listrik', 175_000], ['Mas Andre', 'Tukang', 'Cat', 155_000], ['Ujang', 'Kenek', 'Umum', 120_000]];
        foreach ($tukang as $i => [$nama, $peran, $ahli, $upah]) {
            $buat(P\Tukang::class, ['nama' => $nama, 'telepon' => '0852'.(50_700_000 + $i * 913_331), 'peran' => $peran, 'keahlian' => $ahli, 'upah_harian' => $upah,
                'mulai_kerja' => $tgl(-400 + $i * 21), 'status' => $i === 7 ? 'Nonaktif' : 'Aktif']);
        }

        $campaign = [['Meta Ads Promo DP 0%', 'Meta Ads', 18, -120, 30, 60, 'Aktif'], ['Google Ads Rumah Balikpapan', 'Google Ads', 12, -150, 0, 40, 'Aktif'],
            ['Pameran Mall Pentacity', 'Pameran', 25, -75, -68, 30, 'Selesai'], ['Program Referral Penghuni', 'Referral', 6, -200, 60, 20, 'Aktif']];
        foreach ($campaign as [$nama, $kanal, $anggaran, $mulai, $selesai, $target, $status]) {
            $buat(P\Campaign::class, ['nama' => $nama, 'proyek' => $proyek, 'kanal' => $kanal, 'anggaran' => $juta($anggaran), 'mulai' => $tgl($mulai),
                'selesai' => $tgl($selesai), 'target_lead' => $target, 'target_booking' => (int) ceil($target / 6), 'status' => $status]);
        }
        $template = [
            ['Sambutan Lead Baru', 'Lead Baru', "Halo Kak {nama}, terima kasih sudah tertarik dengan {proyek}. Saya {marketing}, siap bantu info unit {unit}, simulasi KPR, dan jadwal survei lokasi. Kapan Kakak senggang?"],
            ['Follow Up Survei', 'Follow Up', "Halo Kak {nama}, mengingatkan lagi unit {unit} di {proyek} masih tersedia. Mau saya jadwalkan survei lokasi akhir pekan ini? — {marketing}"],
            ['Booking Diterima', 'Booking Diterima', "Kak {nama}, booking unit {unit} di {proyek} sudah kami terima. Kami kirim daftar berkas KPR sesudah ini. Terima kasih!"],
            ['Progres Pembangunan', 'Progres Pembangunan', "Kak {nama}, progres rumah Kakak di {proyek} sudah sampai tahap berikutnya. Foto terbaru bisa dilihat di portal pembeli."],
        ];
        foreach ($template as [$nama, $pemicu, $isi]) {
            $buat(P\TemplateWa::class, ['nama' => $nama, 'pemicu' => $pemicu, 'isi' => $isi, 'status' => 'Aktif']);
        }

        /* ---------- customer ---------- */
        $nama = ['Andi Pratama', 'Siti Rahmawati', 'Budi Santoso', 'Dewi Lestari', 'Rizky Maulana', 'Nurul Hidayah', 'Fajar Nugroho', 'Maya Sari',
            'Hendra Wijaya', 'Rina Kurniawati', 'Agus Setiawan', 'Lina Marlina', 'Yoga Prasetyo', 'Fitri Handayani', 'Dimas Saputra', 'Ayu Wulandari',
            'Teguh Firmansyah', 'Intan Permata', 'Bayu Aditya', 'Wulan Sari', 'Reza Kurnia', 'Putri Anggraini'];
        $kerja = ['Karyawan BUMN', 'Pegawai Swasta', 'Wiraswasta', 'ASN', 'Karyawan Tambang', 'Dokter', 'Guru', 'Pegawai Bank'];
        foreach ($nama as $i => $n) {
            $buat(P\Customer::class, ['nama' => $n, 'kode' => sprintf('CUS-%03d', $i + 1), 'nik' => '6471'.str_pad((string) (150_000_000_000 + $i * 7_919_311), 12, '0', STR_PAD_LEFT),
                'telepon' => '0811'.(54_200_000 + $i * 1_337_771), 'email' => 'customer'.($i + 1).'@contoh.test', 'pekerjaan' => $kerja[$i % count($kerja)],
                'penghasilan' => $juta(9 + ($i * 7) % 23), 'status_nikah' => $i % 4 === 3 ? 'Lajang' : 'Menikah',
                'nama_pasangan' => $i % 4 === 3 ? null : 'Pasangan '.explode(' ', $n)[0], 'penghasilan_pasangan' => $i % 4 === 3 ? null : $juta(($i * 5) % 11),
                'alamat' => 'Jl. Mulawarman No. '.(10 + $i).', Balikpapan']);
        }

        /* ---------- kavling & transaksi ----------
           [status, tahap terakhir selesai (null = belum mulai), customer, skema] */
        $keadaan = [
            'A-01' => ['Siap Huni', 'Ready', 0, 'KPR'], 'A-02' => ['Siap Huni', 'Ready', 1, 'KPR'], 'A-03' => ['Siap Huni', 'Ready', 2, 'KPR'],
            'A-04' => ['Siap Huni', 'Ready', 3, 'Cash Bertahap'], 'A-05' => ['Terjual', 'Plester', 4, 'KPR'], 'A-06' => ['Terjual', 'Atap', 5, 'KPR'],
            'A-07' => ['Terjual', 'Dinding', 6, 'KPR'], 'A-08' => ['SP3K', 'Persiapan', 7, 'KPR'], 'A-09' => ['Booking', null, 8, 'KPR'], 'A-12' => ['Hold', null, null, null],
            'B-01' => ['Terjual', 'Struktur', 9, 'KPR'], 'B-02' => ['Terjual', 'Atap', 10, 'KPR'], 'B-03' => ['Terjual', 'Keramik', 11, 'KPR'],
            'B-04' => ['SP3K', null, 12, 'KPR'], 'B-05' => ['Booking', null, 13, 'KPR'], 'B-06' => ['Booking', null, 14, 'KPR'],
            'C-01' => ['Siap Huni', 'Ready', 15, 'KPR'], 'C-02' => ['Terjual', 'Pondasi', 16, 'KPR'], 'C-03' => ['Terjual', 'Finishing', 17, 'KPR'],
            'C-04' => ['Booking', null, 18, 'KPR'], 'D-01' => ['Terjual', 'Struktur', 19, 'Cash Keras'], 'D-02' => ['SP3K', 'Pondasi', 20, 'KPR'],
            'D-08' => ['Hold', null, null, null],
        ];
        $jumlahBlok = ['A' => 12, 'B' => 12, 'C' => 10, 'D' => 8];
        $tahap = array_keys(KatalogPropertia::TAHAP_BANGUN);
        $kavling = [];
        $urutJual = 0;

        foreach ($jumlahBlok as $blok => $jumlah) {
            [$namaTipe, $lt, $lb, , , , $harga, $anggaran] = $tipe[$blok];
            for ($n = 1; $n <= $jumlah; $n++) {
                $kode = sprintf('%s-%02d', $blok, $n);
                [$status, $terakhir, $cust, $skema] = $keadaan[$kode] ?? ['Tersedia', null, null, null];
                $hook = $n === 1 || $n === $jumlah;
                $kavling[$kode] = $buat(P\Kavling::class, [
                    'kode' => $kode, 'proyek' => $proyek, 'blok' => "Blok $blok", 'nomor' => $n, 'tipe' => $namaTipe,
                    'luas_tanah' => $lt + ($hook ? 18 : 0), 'luas_bangunan' => $lb, 'harga' => $juta($harga + ($hook ? 25 : 0)),
                    'hadap' => $n % 2 ? 'Utara' : 'Selatan', 'hook' => $hook ? 'Ya' : 'Tidak', 'status' => $status,
                    'customer' => $cust === null ? null : $nama[$cust], 'anggaran_bangun' => $juta($anggaran),
                    'progres' => 0, 'tahap_bangun' => 'Persiapan',
                    'keterangan' => $status === 'Hold' ? 'Ditahan untuk fasilitas umum sampai site plan final disahkan.' : null,
                ]);
            }
        }

        $customerDari = fn (string $kode) => $nama[$keadaan[$kode][2]];
        $nomorTagihan = 0;
        $tagih = function (string $kode, string $jenis, int $jumlah, ?string $tempo, ?string $bayar, string $status) use ($buat, $customerDari, &$nomorTagihan) {
            $buat(P\Pembayaran::class, ['kode' => sprintf('PAY-%04d', ++$nomorTagihan), 'customer' => $customerDari($kode), 'kavling' => $kode, 'jenis' => $jenis,
                'jumlah' => $jumlah, 'jatuh_tempo' => $tempo, 'tanggal_bayar' => $bayar, 'metode' => $bayar ? ($jenis === 'Pencairan KPR' ? 'Pencairan Bank' : 'Transfer') : null,
                'referensi' => $bayar ? 'TRF'.str_pad((string) (crc32($kode.$jenis) % 1_000_000), 6, '0', STR_PAD_LEFT) : null, 'status' => $status]);
        };

        foreach ($keadaan as $kode => [$status, $terakhir, $cust, $skema]) {
            if ($cust === null) continue;
            $kav = $kavling[$kode];
            $urutJual++;
            $customer = $nama[$cust];
            $bankIni = $bank[$urutJual % count($bank)];

            // Umur transaksi: unit siap huni paling tua, booking paling baru.
            $umur = match ($status) { 'Siap Huni' => 330 - $urutJual * 9, 'Terjual' => 250 - $urutJual * 8, 'SP3K' => 48 - $urutJual, default => 6 + $urutJual % 5 };
            $tglBooking = $tgl(-$umur - 14);

            // Booking: aktif untuk kavling Booking; selain itu sudah dikonversi menjadi penjualan.
            $tglBk = $status === 'Booking' ? $tgl(-12 + $urutJual % 4) : $tglBooking;
            $kedaluwarsa = match ($kode) { 'A-09' => $tgl(2), 'B-06' => $tgl(-1), default => \Illuminate\Support\Carbon::parse($tglBk)->addDays(KatalogPropertia::MASA_BOOKING)->toDateString() };
            $buat(P\Booking::class, ['kode' => sprintf('BK-%03d', $urutJual), 'tanggal' => $tglBk,
                'kavling' => $kode, 'customer' => $customer, 'booking_fee' => 5_000_000, 'skema' => $skema,
                'kedaluwarsa' => $kedaluwarsa,
                'status' => $status === 'Booking' ? 'Aktif' : 'Dikonversi', 'marketing' => ['Rina Marketing', 'Yusuf Marketing', 'Dina Marketing'][$urutJual % 3]]);

            if ($status === 'Booking') {
                $tagih($kode, 'Booking Fee', 5_000_000, $tgl(3), $kode === 'C-04' ? null : $tgl(-5), match ($kode) { 'A-09' => 'Menunggu Verifikasi', 'C-04' => 'Belum Bayar', default => 'Lunas' });
                continue;
            }

            // Penjualan.
            $diskon = $urutJual % 3 === 0 ? 10_000_000 : 0;
            $tambahan = $urutJual % 4 === 0 ? 15_000_000 : 0;
            $total = HitungPropertia::totalPenjualan((float) $kav->harga, $diskon, $tambahan);
            $dp = $skema === 'Cash Keras' ? $total : (int) (round($total * 0.1 / 1_000_000) * 1_000_000);
            $tglJual = $tgl(-$umur);
            $akad = in_array($status, ['Terjual', 'Siap Huni'], true) ? $tgl(-$umur + 35) : null;
            $buat(P\Penjualan::class, ['kode' => sprintf('SL-%03d', $urutJual), 'tanggal' => $tglJual, 'kavling' => $kode, 'customer' => $customer,
                'harga' => (int) $kav->harga, 'diskon' => $diskon, 'biaya_tambahan' => $tambahan, 'total' => $total, 'uang_muka' => $dp,
                'nilai_kpr' => $skema === 'KPR' ? $total - $dp : 0, 'skema' => $skema,
                'status' => match ($status) { 'Siap Huni' => 'Serah Terima', 'Terjual' => 'Akad', default => 'Proses' },
                'tanggal_akad' => $akad, 'tanggal_serah_terima' => $status === 'Siap Huni' ? $tgl(min(-3, -$umur + 200)) : null,
                'marketing' => ['Rina Marketing', 'Yusuf Marketing', 'Dina Marketing'][$urutJual % 3]]);

            // Pembayaran: booking fee & DP; cicilan DP untuk yang masih proses.
            $tagih($kode, 'Booking Fee', 5_000_000, $tglBooking, $tglBooking, 'Lunas');
            if ($status === 'SP3K') {
                $cicil = (int) round(($dp - 5_000_000) / 3);
                $tagih($kode, 'Cicilan DP', $cicil, $tgl(-35), $tgl(-36), 'Lunas');
                $tagih($kode, 'Cicilan DP', $cicil, $tgl(-5), null, 'Belum Bayar');
                $tagih($kode, 'Cicilan DP', $cicil, $tgl(25), null, 'Belum Bayar');
            } else {
                $tagih($kode, $skema === 'Cash Keras' ? 'Pelunasan' : 'DP', $dp - 5_000_000, $tglJual, $tglJual, 'Lunas');
                if ($skema === 'KPR') $tagih($kode, 'Pencairan KPR', $total - $dp, $akad, $akad, 'Lunas');
                if ($skema === 'Cash Bertahap') $tagih($kode, 'Pelunasan', $total - $dp, $akad, $akad, 'Lunas');
            }
            if ($tambahan) $tagih($kode, 'Biaya Tambahan', $tambahan, $tgl(6), null, 'Belum Bayar');

            // KPR.
            if ($skema === 'KPR') {
                $plafon = $total - $dp;
                $buat(P\Kpr::class, ['kode' => sprintf('KPR-%03d', $urutJual), 'customer' => $customer, 'kavling' => $kode, 'bank' => $bankIni[0],
                    'plafon' => $plafon, 'disetujui' => $plafon, 'tenor' => $urutJual % 2 ? 180 : 240, 'bunga' => $bankIni[2],
                    'angsuran' => HitungPropertia::angsuran($plafon, $bankIni[2], $urutJual % 2 ? 180 : 240),
                    'status' => $status === 'SP3K' ? 'SP3K Terbit' : 'Akad', 'tanggal_ajuan' => $tgl(-$umur + 4),
                    'no_sp3k' => sprintf('SP3K/%s/%03d', strtoupper(substr(str_replace('Bank ', '', $bankIni[0]), 0, 3)), 400 + $urutJual), 'tanggal_sp3k' => $tgl(-$umur + 24)]);
            }

            // Legal: PPJB selesai; AJB selesai untuk unit siap huni, berjalan untuk yang baru akad; SHM untuk siap huni.
            $not = $notaris[$urutJual % count($notaris)];
            $buat(P\Legal::class, ['kavling' => $kode, 'customer' => $customer, 'tahap' => 'PPJB', 'notaris' => $not, 'status' => 'Selesai',
                'jadwal' => $tgl(-$umur + 7), 'tenggat' => $tgl(-$umur + 14), 'selesai' => $tgl(-$umur + 9), 'biaya' => 1_500_000, 'nomor_dokumen' => 'PPJB/GHR/'.$kode]);
            if ($status !== 'SP3K') {
                $siap = $status === 'Siap Huni';
                $buat(P\Legal::class, ['kavling' => $kode, 'customer' => $customer, 'tahap' => 'AJB', 'notaris' => $not, 'status' => $siap ? 'Selesai' : 'Proses',
                    'jadwal' => $tgl($siap ? -$umur + 40 : 4), 'tenggat' => $tgl($siap ? -$umur + 60 : 3 + $urutJual % 15), 'selesai' => $siap ? $tgl(-$umur + 42) : null,
                    'biaya' => 3_500_000, 'nomor_dokumen' => $siap ? 'AJB/'.(110 + $urutJual).'/'.$hari->year : null]);
                if ($siap) {
                    $buat(P\Legal::class, ['kavling' => $kode, 'customer' => $customer, 'tahap' => 'SHM', 'notaris' => $not, 'status' => 'Proses',
                        'jadwal' => $tgl(-20), 'tenggat' => $tgl($kode === 'A-02' ? -2 : 5 + $urutJual), 'biaya' => 4_750_000]);
                }
            }

            // Progres pembangunan: tahap sampai yang terakhir selesai, tahap berikutnya berjalan.
            if ($terakhir !== null || $status === 'SP3K') {
                $sampai = $terakhir === null ? -1 : array_search($terakhir, $tahap, true);
                $mulai = min(-20, -$umur + 50);
                $selesai = [];
                foreach ($tahap as $i => $t) {
                    if ($i > $sampai + 1) break;
                    $beres = $i <= $sampai;
                    if ($beres) $selesai[] = $t;
                    $buat(P\Progres::class, ['kavling' => $kode, 'tahap' => $t, 'status' => $beres ? 'Selesai' : 'Berjalan', 'persen' => $beres ? 100 : 40,
                        'mulai' => $tgl(min(-1, $mulai + $i * 14)), 'target' => $tgl($mulai + $i * 14 + 12), 'selesai' => $beres ? $tgl(min(-1, $mulai + $i * 14 + 11)) : null,
                        'catatan' => $beres ? null : 'Dikerjakan '.$tukang[1 + $i % 6][0].'.']);
                }
                [$tahapUnit, $persen] = HitungPropertia::progresUnit($selesai);
                $kav->forceFill(['progres' => $persen, 'tahap_bangun' => $tahapUnit, 'mulai_bangun' => $tgl($mulai),
                    // B-01 sengaja terlambat: targetnya lewat sementara bangunannya baru struktur.
                    'target_selesai' => $tgl($kode === 'B-01' ? -10 : $mulai + 200)])->save();

                // Biaya pembangunan sebanding progres; A-02 dan C-01 melebihi anggarannya.
                $faktor = in_array($kode, ['A-02', 'C-01'], true) ? 1.12 : 0.92;
                $realisasi = (float) $kav->anggaran_bangun * $persen / 100 * $faktor;
                foreach (['Material' => 0.55, 'Upah' => 0.35, 'Peralatan' => 0.10] as $kategori => $bagian) {
                    if ($realisasi <= 0) break;
                    $buat(P\Biaya::class, ['tanggal' => $tgl(min(-1, $mulai + 30)), 'proyek' => $proyek, 'kavling' => $kode, 'kategori' => $kategori,
                        'uraian' => "$kategori pembangunan $kode", 'jumlah' => (int) (round($realisasi * $bagian / 1000) * 1000), 'referensi' => 'NB-'.$kode.'-'.substr($kategori, 0, 3)]);
                }

                /* Pemakaian material sebanding progres. A-05 dan B-03 sudah memakai
                   semen dan keramik melebihi standar SATU RUMAH utuh padahal
                   bangunannya belum selesai — itu yang ditandai boros. */
                foreach ($material as [$namaMat, , , , $std]) {
                    $pakai = $std * $persen / 100 * 0.97;
                    if ($pakai <= 0) continue;
                    $boros = ($kode === 'A-05' && $namaMat === 'Semen 50 kg') || ($kode === 'B-03' && $namaMat === 'Keramik 60×60');
                    $buat(P\MaterialPakai::class, ['tanggal' => $tgl(min(-1, $mulai + 20)), 'kavling' => $kode, 'material' => $namaMat,
                        'jumlah' => round($boros ? $std * 1.18 : $pakai, 2), 'tahap' => $tahapUnit]);
                }
            }

            // Berkas KPR untuk customer yang berkasnya sedang diproses.
            if (in_array($status, ['SP3K'], true) || $kode === 'A-07') {
                foreach (KatalogPropertia::BERKAS_WAJIB as $j) {
                    $buat(P\Berkas::class, ['customer' => $customer, 'jenis' => $j, 'status' => 'Terverifikasi', 'tanggal_terima' => $tgl(-$umur + 2)]);
                }
            }
        }

        // Berkas customer booking: sebagian belum lengkap.
        foreach (['A-09' => ['Terverifikasi', 'Terverifikasi', 'Diterima', 'Diterima', 'Belum Ada'], 'B-05' => ['Terverifikasi', 'Terverifikasi', 'Terverifikasi', 'Ditolak', 'Diterima'],
                  'B-06' => ['Diterima', 'Belum Ada', 'Belum Ada', 'Belum Ada', 'Belum Ada'], 'C-04' => ['Diterima', 'Diterima', 'Diterima', 'Diterima', 'Diterima']] as $kode => $status) {
            foreach (KatalogPropertia::BERKAS_WAJIB as $i => $j) {
                $buat(P\Berkas::class, ['customer' => $customerDari($kode), 'jenis' => $j, 'status' => $status[$i], 'tanggal_terima' => $status[$i] === 'Belum Ada' ? null : $tgl(-6),
                    'catatan' => $status[$i] === 'Ditolak' ? 'Slip gaji tiga bulan terakhir belum bercap perusahaan.' : null]);
            }
        }

        // KPR customer booking: masih berjalan, satu ditolak.
        foreach (['A-09' => ['Survey', 'Bank BTN'], 'B-05' => ['Diajukan', 'Bank BRI'], 'B-06' => ['Ditolak', 'Bank Mandiri']] as $kode => [$status, $namaBank]) {
            $plafon = (int) round((float) $kavling[$kode]->harga * 0.9);
            $bunga = collect($bank)->firstWhere(0, $namaBank)[2];
            $buat(P\Kpr::class, ['kode' => 'KPR-'.str_replace('-', '', $kode), 'customer' => $customerDari($kode), 'kavling' => $kode, 'bank' => $namaBank,
                'plafon' => $plafon, 'disetujui' => null, 'tenor' => 180, 'bunga' => $bunga, 'angsuran' => HitungPropertia::angsuran($plafon, $bunga, 180),
                'status' => $status, 'tanggal_ajuan' => $tgl(-4), 'alasan_tolak' => $status === 'Ditolak' ? 'Rasio angsuran terhadap penghasilan di atas 40%.' : null]);
        }

        // Booking yang batal dan kedaluwarsa melepas kavlingnya kembali.
        $buat(P\Booking::class, ['kode' => 'BK-090', 'tanggal' => $tgl(-60), 'kavling' => 'B-07', 'customer' => $nama[21], 'booking_fee' => 5_000_000, 'skema' => 'KPR',
            'kedaluwarsa' => $tgl(-46), 'status' => 'Batal', 'marketing' => 'Yusuf Marketing', 'catatan' => 'Batal: customer pindah tugas ke luar daerah.']);
        $buat(P\Booking::class, ['kode' => 'BK-091', 'tanggal' => $tgl(-40), 'kavling' => 'C-05', 'customer' => $nama[20], 'booking_fee' => 5_000_000, 'skema' => 'KPR',
            'kedaluwarsa' => $tgl(-26), 'status' => 'Kedaluwarsa', 'marketing' => 'Dina Marketing']);

        // Biaya umum proyek (tanpa kavling).
        foreach ([['Perizinan', 'PBG dan pengesahan site plan', 85], ['Operasional', 'Keamanan dan kebersihan kawasan', 24], ['Lainnya', 'Pembuatan taman tengah', 61]] as $i => [$kat, $uraian, $jt]) {
            $buat(P\Biaya::class, ['tanggal' => $tgl(-300 + $i * 90), 'proyek' => $proyek, 'kavling' => null, 'kategori' => $kat, 'uraian' => $uraian, 'jumlah' => $juta($jt), 'referensi' => 'UM-'.($i + 1)]);
        }

        // Material masuk ke gudang proyek.
        foreach ($material as $i => [$namaMat, , , $harga, $std]) {
            foreach ([0, 1] as $gel) {
                $jumlah = $std * (6 + $gel * 4);
                $buat(P\MaterialMasuk::class, ['tanggal' => $tgl(-260 + $gel * 120 + $i * 3), 'proyek' => $proyek, 'kavling' => null, 'material' => $namaMat,
                    'supplier' => $supplier[$i % count($supplier)][0], 'jumlah' => $jumlah, 'harga_satuan' => $harga, 'total' => (int) round($jumlah * $harga),
                    'no_faktur' => sprintf('INV/%s/%02d', $hari->year, 10 + $i * 2 + $gel)]);
            }
        }

        // Kasbon berjenjang, satu menunggu persetujuan.
        $kasbon = [[1, 'A-05', 1_500_000, 'Lunas', 1_500_000], [2, 'A-06', 1_000_000, 'Dibayar', null], [3, 'B-02', 750_000, 'Disetujui', null],
            [4, 'B-03', 1_200_000, 'Diajukan', null], [5, 'C-03', 600_000, 'Diajukan', null], [6, 'C-02', 2_500_000, 'Ditolak', null]];
        foreach ($kasbon as $i => [$t, $kode, $jumlah, $status, $lunas]) {
            $buat(P\Kasbon::class, ['tanggal' => $tgl(-30 + $i * 5), 'tukang' => $tukang[$t][0], 'kavling' => $kode, 'jumlah' => $jumlah,
                'keperluan' => ['Biaya sekolah anak', 'Berobat keluarga', 'Pulang kampung', 'Sewa kontrakan', 'Perbaikan motor', 'Keperluan pribadi'][$i],
                'status' => $status, 'disetujui_oleh' => in_array($status, ['Disetujui', 'Dibayar', 'Lunas'], true) ? 'Manajer Proyek' : null, 'dilunasi' => $lunas,
                'catatan' => $status === 'Ditolak' ? 'Melebihi batas kasbon satu bulan upah.' : null]);
        }

        /* ---------- lead ----------
           Pembeli yang sudah bertransaksi berasal dari lead tahap akhir; sisanya
           tersebar di tahap awal, beberapa dengan tindak lanjut yang sudah tiba. */
        $sumber = ['Website', 'WhatsApp', 'Iklan', 'Pameran', 'Referral', 'Walk-in'];
        $kampanye = ['Meta Ads Promo DP 0%', 'Google Ads Rumah Balikpapan', 'Pameran Mall Pentacity', 'Program Referral Penghuni'];
        $calon = ['Arif Budiman', 'Sari Indah', 'Doni Kusuma', 'Mega Puspita', 'Rangga Saputra', 'Tiara Ananda', 'Galih Pratama', 'Nadia Safitri',
            'Wahyu Hidayat', 'Citra Melati', 'Ilham Akbar', 'Vina Oktavia', 'Kevin Wijaya', 'Laras Ayu', 'Rendi Firmansyah', 'Yuni Astuti', 'Fikri Ramadhan', 'Dian Paramita'];
        foreach ($nama as $i => $n) {
            if ($i >= 20) break;   // dua customer terakhir datang dari booking yang batal
            $tahapLead = $i < 15 ? 'Akad' : ($i < 18 ? 'SP3K' : 'Booking');
            $buat(P\Lead::class, ['nama' => $n, 'tanggal' => $tgl(-360 + $i * 14), 'telepon' => '0811'.(54_200_000 + $i * 1_337_771), 'sumber' => $sumber[$i % count($sumber)],
                'campaign' => $kampanye[$i % count($kampanye)], 'proyek' => $proyek, 'tipe_minat' => $tipe[['A', 'B', 'C', 'D'][$i % 4]][0], 'anggaran' => $juta(500 + ($i % 4) * 150),
                'tahap' => $tahapLead, 'marketing' => ['Rina Marketing', 'Yusuf Marketing', 'Dina Marketing'][$i % 3]]);
        }
        $tahapAwal = ['Lead Baru', 'Lead Baru', 'Dihubungi', 'Dihubungi', 'Dihubungi', 'Survey', 'Survey', 'Berminat', 'Berminat', 'Berminat', 'KPR',
            'Lead Baru', 'Dihubungi', 'Survey', 'Berminat', 'Batal', 'Batal', 'Lead Baru'];
        foreach ($calon as $i => $n) {
            $t = $tahapAwal[$i];
            $buat(P\Lead::class, ['nama' => $n, 'tanggal' => $tgl(-34 + $i * 2), 'telepon' => '0857'.(30_100_000 + $i * 2_411_013), 'sumber' => $sumber[($i + 2) % count($sumber)],
                'campaign' => $kampanye[$i % count($kampanye)], 'proyek' => $proyek, 'tipe_minat' => $tipe[['A', 'B', 'C', 'D'][$i % 4]][0], 'anggaran' => $juta(450 + ($i % 5) * 120),
                'tahap' => $t, 'marketing' => ['Rina Marketing', 'Yusuf Marketing', 'Dina Marketing'][$i % 3],
                'tindak_lanjut' => in_array($t, ['Batal', 'KPR'], true) ? null : $tgl([-2, -1, 0, 1, 3, 5][$i % 6]),
                'alasan_batal' => $t === 'Batal' ? ['Memilih proyek lain yang lebih dekat kantor', 'Anggaran belum cukup untuk uang muka'][$i % 2] : null]);
        }

        $this->propertiaIklanMedia($proyek, $tgl);
    }

    /**
     * Iklan & media (Update 37): site plan satelit, galeri, dan konten iklan.
     *
     * Poligonnya site plan contoh di App\Support\Propertia\Peta::contoh() —
     * lahan yang sedang dimatangkan di Balikpapan Utara, bukan lokasi
     * proyek sungguhan. Fotonya render arsitektur dari materi PROPERTIA,
     * karena itu berjenis "Render / Ilustrasi": setiap iklan yang memakainya
     * otomatis bercatatan "gambar ilustrasi". Foto lapangan menunggu
     * unggahan pemakainya sendiri.
     */
    private function propertiaIklanMedia(string $proyek, \Closure $tgl): void
    {
        $buat = fn (string $kelas, array $data) => $this->propertiaBuat($kelas, $data);

        foreach (\App\Support\Propertia\Peta::contoh() as $f) {
            $buat(P\Peta::class, ['nama' => $f['nama'], 'kategori' => $f['kategori'], 'kavling' => $f['kavling'], 'proyek' => $proyek,
                'luas' => \App\Support\Propertia\Peta::luasM2($f['geometri']), 'sumber' => 'site-plan-green-hills.kmz', 'keterangan' => $f['keterangan'],
                'geojson' => json_encode($f['geometri'])]);
        }

        $foto = [
            ['kawasan-hero', 'Kawasan Green Hills Residence', 'Lingkungan', -64],
            ['gerbang-utama', 'Gerbang utama dan pos satpam 24 jam', 'Fasilitas', -64],
            ['jalan-malam', 'Boulevard dengan lampu jalan', 'Lingkungan', -64],
            ['tipe36-fasad-besar', 'Rumah contoh Type 36/72', 'Unit Contoh', -50],
            ['tipe36-fasad', 'Fasad Type 36/72', 'Unit Contoh', -50],
            ['tipe45-fasad', 'Fasad Type 45/90', 'Unit Contoh', -50],
            ['tipe60-fasad', 'Fasad Type 54/105', 'Unit Contoh', -50],
            ['tipe90-fasad', 'Fasad Type 70/120', 'Unit Contoh', -50],
            ['fasad-rumah', 'Carport dan taman depan Type 54/105', 'Unit Contoh', -50],
            ['interior-ruang-tamu', 'Ruang keluarga rumah contoh', 'Unit Contoh', -42],
            ['interior-kamar-utama', 'Kamar utama rumah contoh', 'Unit Contoh', -42],
        ];
        foreach ($foto as [$berkas, $judul, $kategori, $hari]) {
            $jalur = \App\Support\Aplikasi\Foto::contoh('propertia', $berkas.'.jpg');
            $ukuran = @getimagesize(public_path($jalur)) ?: [null, null];
            $buat(P\Foto::class, ['tanggal' => $tgl($hari), 'judul' => $judul, 'kategori' => $kategori, 'jenis' => 'Render / Ilustrasi', 'proyek' => $proyek,
                'publikasi' => 'Boleh', 'foto' => $jalur, 'lebar' => $ukuran[0], 'tinggi' => $ukuran[1],
                'keterangan' => 'Render arsitektur dari materi pemasaran — bukan foto lapangan.']);
        }

        $ctr = fn (?int $tayang, ?int $klik) => \App\Http\Controllers\Propertia\PropertiaController::ctr($tayang, $klik);
        foreach ([
            [-36, 'Update proyek November: 10 unit sedang dibangun', 'Progres Pembangunan', 'Selesai', 2650, 54, 2, 0,
                "Update dari lokasi Green Hills Residence, Balikpapan Utara.\n\n10 unit sedang dibangun dan 5 unit sudah siap huni. Dua rumah masuk tahap pemasangan rangka atap minggu ini.\n\nTerima kasih untuk 21 keluarga yang sudah memilih tinggal di sini.\n\n#GreenHillsResidence #RumahBalikpapan #ProgresPembangunan"],
            [-20, 'Site plan Green Hills: 19 kavling tersisa', 'Site Plan', 'Tayang', 4820, 131, 6, 0,
                "Dari 42 kavling di Green Hills Residence, 19 masih bisa Anda pilih.\n\nWarna hijau di site plan ini menunjukkan kavling yang tersedia hari ini. Hook di ujung blok punya tanah 18 m² lebih luas.\n\nJadwalkan survei lokasi lewat pesan, tim kami antar keliling kawasan.\n\n#GreenHillsResidence #SitePlan #PropertiBalikpapan"],
            [-9, 'Type 45/90 siap dipilih, angsuran mulai Rp 4 jutaan', 'Unit Tersedia', 'Tayang', 3170, 88, 4, 750000,
                "Type 45/90 di Green Hills Residence: dua kamar tidur, tanah 90 m², carport untuk satu mobil.\n\nHarga mulai Rp 595 juta. Dengan DP 10% dan tenor 20 tahun, simulasi angsurannya sekitar Rp 4,2 juta per bulan.\n\nTinggal 6 unit untuk tipe ini.\n\n#RumahBaru #KPR #GreenHillsResidence"],
            [3, 'Open house akhir pekan', 'Momen Kegiatan', 'Draft', null, null, null, null, null],
        ] as [$hari, $judul, $templat, $status, $tayang, $klik, $lead, $biaya, $caption]) {
            $buat(P\Iklan::class, ['tanggal' => $tgl($hari), 'judul' => $judul, 'saluran' => 'LinkedIn', 'templat' => $templat, 'proyek' => $proyek,
                'campaign' => $templat === 'Unit Tersedia' ? 'Meta Ads Promo DP 0%' : null, 'caption' => $caption, 'status' => $status,
                'tayangan' => $tayang, 'klik' => $klik, 'lead' => $lead, 'biaya' => $biaya, 'ctr' => $ctr($tayang, $klik)]);
        }
    }
}
