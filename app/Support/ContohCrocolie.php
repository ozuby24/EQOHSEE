<?php

namespace App\Support;

use App\Models\Crocolie as C;
use App\Support\Crocolie\Hitung as HitungCrocolie;

/**
 * Data contoh Crocolie Garage — Toko Thrift.
 *
 * Barang, drop, dan batch sumbernya diambil dari data demo aplikasi
 * Crocolie: 37 barang ber-grade, tiga drop (dua sudah rilis, satu
 * terjadwal), dan tiga batch sumber yang asal-usulnya tercatat. Pesanan
 * mengisi setiap kolom antrean — menunggu bayar, dibayar, dikemas,
 * dikirim, diterima — ditambah yang selesai, batal, dan refund; komplain
 * mengisi ketiga keadaan: ditinjau, disetujui voucher, disetujui refund.
 *
 * Setiap barang yang ada di pesanan berjalan menyebut pesanannya, persis
 * seperti yang dihasilkan alur pesanan, sehingga stok satu-satunya tetap
 * utuh: tidak ada SKU yang terjual dua kali. Sell-through drop 72 jam,
 * stok mengendap, dan merek terlaris semuanya punya isi. Angkanya tetap
 * untuk satu perusahaan.
 */
trait ContohCrocolie
{
    private const KELAS_CROCOLIE = [
        C\Produk::class, C\Drop::class, C\Sumber::class, C\Kategori::class,
        C\Pesanan::class, C\Komplain::class, C\Voucher::class, C\Pelanggan::class, C\Foto::class, C\Iklan::class,
    ];

    /**
     * Ilustrasi tampak depan tiap barang demo, urutannya sama dengan
     * BARANG_CROCOLIE — gambar vektor dari aplikasi Crocolie, dirasterkan
     * ke public/contoh/crocolie/. Barang sungguhan memakai foto unggahan.
     */
    private const ILUSTRASI_CROCOLIE = [
        'cardigan-pita-mauve', 'blus-renda-puff', 'jaket-denim-klasik', 'rok-plisket-midi', 'slip-dress-satin-mauve', 'rompi-argyle-sage',
        'tas-bahu-pita', 'jeans-wide-leg', 'kemeja-flanel-merah', 'kaos-band-hitam', 'sweater-kabel-krem', 'hoodie-champion-abu',
        'blazer-kotak-cokelat', 'dress-midi-floral', 'kulot-linen-krem', 'topi-bucket-corduroy', 'syal-gingham-pink', 'jaket-carhartt-detroit',
        'kemeja-garis-biru', 'baby-tee-pink', 'cardigan-crop-sage', 'rok-mini-kotak', 'windbreaker-navy', 'blus-gingham-pita',
        'sweater-garis-navy', 'cardigan-renda-putih', 'slip-dress-champagne', 'blus-puff-pink', 'rok-satin-mauve', 'tas-mini-mauve',
        'dress-polkadot', 'rompi-rajut-pita', 'kaos-ringer-ribbon', 'kemeja-linen-putih', 'celana-bahan-hitam', 'kemeja-flanel-kotak-hijau',
        'rok-denim-a-line',
    ];

    /** Barang demo Crocolie: [nama, jenis, merek, era, ukuran label, grade, harga]. */
    private const BARANG_CROCOLIE = [
        ['Cardigan Rajut Pita Mauve', 'Cardigan', 'Tanpa merek', 'Y2K', 'M', 'A', 145000],
        ['Blus Renda Puff Gading', 'Blus', 'Tanpa merek', '80-an', 'S', 'A+', 119000],
        ['Jaket Denim Klasik 90-an', 'Jaket', "Levi's", '90-an', 'L', 'B', 210000],
        ['Rok Plisket Midi Pink', 'Rok', 'Tanpa merek', 'Y2K', 'S', 'A', 99000],
        ['Slip Dress Satin Mauve', 'Dress', 'Mango', 'Y2K', 'M', 'A+', 189000],
        ['Rompi Rajut Argyle Sage', 'Rompi', 'Giordano', '90-an', 'M', 'A', 125000],
        ['Tas Bahu Pita Krem', 'Tas', 'Tanpa merek', 'Y2K', 'All size', 'A', 89000],
        ['Jeans Highwaist Wide Leg', 'Jeans', 'Lee', '90-an', '29', 'B', 175000],
        ['Kemeja Flanel Kotak Merah', 'Kemeja', 'Uniqlo', '2010-an', 'L', 'A', 135000],
        ['Kaos Grafis Vintage Hitam', 'Kaos', 'Tanpa merek', '90-an', 'XL', 'B', 159000],
        ['Sweater Rajut Kabel Krem', 'Sweater', 'Esprit', '90-an', 'M', 'A', 165000],
        ['Hoodie Champion Abu', 'Hoodie', 'Champion', '2010-an', 'L', 'A', 199000],
        ['Blazer Kotak Cokelat 80-an', 'Blazer', 'Tanpa merek', '80-an', 'M', 'A', 229000],
        ['Dress Midi Floral Lengan Puff', 'Dress', 'Cotton Ink', '2010-an', 'M', 'A+', 179000],
        ['Celana Kulot Linen Krem', 'Celana', 'Uniqlo', 'Modern', 'L', 'A', 115000],
        ['Topi Corduroy Sage', 'Topi', 'Tanpa merek', 'Y2K', 'All size', 'A', 69000],
        ['Syal Rajut Gingham Pink', 'Syal', 'Tanpa merek', '90-an', 'All size', 'B', 59000],
        ['Jaket Carhartt Detroit 90-an', 'Jaket', 'Carhartt', '90-an', 'L', 'B', 389000],
        ['Kemeja Oxford Garis Biru', 'Kemeja', 'Ralph Lauren', '90-an', 'XL', 'A', 185000],
        ['Baby Tee Pink Y2K', 'Kaos', 'Tanpa merek', 'Y2K', 'S', 'A+', 79000],
        ['Cardigan Crop Hijau Sage', 'Cardigan', 'H&M', '2010-an', 'S', 'B', 95000],
        ['Rok Mini Kotak Y2K', 'Rok', 'Tanpa merek', 'Y2K', 'S', 'A', 89000],
        ['Jaket Windbreaker Navy', 'Jaket', 'The North Face', '90-an', 'M', 'C', 249000],
        ['Blus Gingham Pita', 'Blus', 'Zara', '2010-an', 'M', 'A', 109000],
        ['Sweater Garis Navy', 'Sweater', 'Gap', '2010-an', 'L', 'A', 139000],
        ['Cardigan Renda Pita Putih', 'Cardigan', 'Tanpa merek', 'Y2K', 'S', 'A+', 159000],
        ['Slip Dress Satin Champagne', 'Dress', 'Tanpa merek', '90-an', 'S', 'A', 199000],
        ['Blus Puff Pita Pink', 'Blus', 'Tanpa merek', 'Y2K', 'M', 'A+', 129000],
        ['Rok Plisket Satin Mauve', 'Rok', 'Tanpa merek', 'Y2K', 'M', 'A', 119000],
        ['Tas Mini Pita Mauve', 'Tas', 'Tanpa merek', '2010-an', 'All size', 'A', 99000],
        ['Dress Midi Polkadot', 'Dress', 'Tanpa merek', '80-an', 'M', 'A', 189000],
        ['Rompi Rajut Pita Blush', 'Rompi', 'Tanpa merek', 'Y2K', 'S', 'A+', 115000],
        ['Kaos Ringer Ribbon', 'Kaos', 'Tanpa merek', 'Y2K', 'M', 'A', 89000],
        ['Kemeja Linen Putih', 'Kemeja', 'Tanpa merek', 'Modern', 'M', 'A', 129000],
        ['Celana Bahan Hitam Straight', 'Celana', 'Executive', '2010-an', '30', 'A', 99000],
        ['Kemeja Flanel Kotak Hijau', 'Kemeja', 'Eddie Bauer', '90-an', 'L', 'A', 159000],
        ['Rok Denim A-Line Pendek', 'Rok', 'Tanpa merek', 'Y2K', 'S', 'B', 79000],
    ];

    private function crocolie(): int
    {
        $awal = $this->hitungMilikCrocolie();
        $this->crocolieIsi();

        return $this->hitungMilikCrocolie() - $awal;
    }

    private function hitungMilikCrocolie(): int
    {
        return array_sum(array_map(fn ($k) => $k::withoutGlobalScopes()->where('company_id', $this->c->id)->count(), self::KELAS_CROCOLIE));
    }

    private function crocolieBuat(string $kelas, array $data): \Illuminate\Database\Eloquent\Model
    {
        return $kelas::withoutGlobalScopes()->create($data + ['company_id' => $this->c->id, 'user_id' => $this->pengaju?->id]);
    }

    private function crocolieIsi(): void
    {
        $kini = $this->kini->copy()->second(0);
        $buat = fn (string $kelas, array $data) => $this->crocolieBuat($kelas, $data);
        $jam = fn (float $hariLalu, ?int $pukul = null, int $menit = 0) => $pukul === null
            ? $kini->copy()->subMinutes((int) round($hariLalu * 1440))
            : $kini->copy()->subDays((int) $hariLalu)->setTime($pukul, $menit);

        /* ---------- data master ---------- */
        $kategori = ['Atasan' => 'Kaos, kemeja, dan blus', 'Rajut' => 'Sweater, cardigan, dan rompi rajut', 'Outer' => 'Jaket, hoodie, dan blazer',
            'Dress' => 'Dress dan slip dress', 'Bawahan' => 'Celana, jeans, dan rok', 'Aksesori' => 'Tas, syal, dan topi'];
        $urut = 0;
        foreach ($kategori as $nama => $ket) $buat(C\Kategori::class, ['nama' => $nama, 'keterangan' => $ket, 'urutan' => ++$urut]);
        $katJenis = ['Kaos' => 'Atasan', 'Kemeja' => 'Atasan', 'Blus' => 'Atasan', 'Sweater' => 'Rajut', 'Cardigan' => 'Rajut', 'Rompi' => 'Rajut',
            'Jaket' => 'Outer', 'Hoodie' => 'Outer', 'Blazer' => 'Outer', 'Dress' => 'Dress', 'Celana' => 'Bawahan', 'Jeans' => 'Bawahan', 'Rok' => 'Bawahan',
            'Tas' => 'Aksesori', 'Syal' => 'Aksesori', 'Topi' => 'Aksesori'];
        $ukuran = ['Atasan' => 'lebar dada 50 · panjang badan 64 · lebar bahu 42 · panjang lengan 58', 'Rajut' => 'lebar dada 54 · panjang badan 60 · lebar bahu 44 · panjang lengan 56',
            'Outer' => 'lebar dada 60 · panjang badan 70 · lebar bahu 50 · panjang lengan 62', 'Dress' => 'lebar dada 46 · lingkar pinggang 72 · panjang total 112',
            'Bawahan' => 'lingkar pinggang 72 · lingkar pinggul 98 · panjang total 98', 'Aksesori' => 'panjang 32 · lebar 24'];

        $sumber = [['SRC-2609-01', 'Garage sale keluarga, Coblong, Bandung', 24, 'Beli', 14, 1_150_000, 'Nota pembelian tulisan tangan No. GS-0912.'],
            ['SRC-2609-02', 'Titip jual — pemilik pribadi, Surabaya', 18, 'Titip', 8, 0, 'Formulir titip jual bertanda tangan, KTP pemilik diverifikasi.'],
            ['SRC-2609-03', 'Lemari koleksi pribadi, Kebayoran, Jakarta', 12, 'Beli', 21, 1_890_000, 'Bukti transfer pembelian borongan 21 potong.']];
        foreach ($sumber as [$kode, $asal, $lalu, $jenis, $n, $biaya, $bukti]) {
            $buat(C\Sumber::class, ['kode' => $kode, 'asal' => $asal, 'tanggal' => $kini->copy()->subDays(30 + $lalu)->toDateString(), 'jenis' => $jenis,
                'jumlah_barang' => $n, 'biaya' => $biaya, 'catatan' => $bukti]);
        }

        $drop = [
            6 => ['Denim Diaries', 'Denim, kanvas, dan katun tebal yang makin enak dipakai.', $jam(20, 19)],
            7 => ['Coquette Vintage', 'Renda, satin, dan rajut berpita. Semuanya hanya ada satu.', $jam(5, 19)],
            8 => ['Sweater Weather', 'Rajut tebal dan outer hangat untuk musim hujan.', $kini->copy()->addDays(3)->setTime(19, 0)],
        ];
        foreach ($drop as $nomor => [$nama, $tagline, $rilis]) {
            $buat(C\Drop::class, ['nama' => $nama, 'nomor' => $nomor, 'tagline' => $tagline, 'rilis' => $rilis, 'tayang' => 'Ya',
                'keterangan' => 'Dirilis serentak pukul 19.00 WIB.']);
        }
        $dropBarang = [3 => 6, 8 => 6, 10 => 6, 18 => 6, 26 => 7, 27 => 7, 28 => 7, 29 => 7, 30 => 7, 31 => 7, 32 => 7, 33 => 7, 11 => 8, 21 => 8, 25 => 8];

        /* ---------- pelanggan ---------- */
        $pelanggan = [['Nadia Kirana', 'Bandung'], ['Raka Mahendra', 'Jakarta Selatan'], ['Sinta Maharani', 'Surabaya'], ['Laila Azzahra', 'Yogyakarta'],
            ['Bima Satria', 'Semarang'], ['Kirana Putri', 'Malang'], ['Galang Ramadhan', 'Medan'], ['Tasya Amelia', 'Bekasi']];
        foreach ($pelanggan as $i => [$nama, $kota]) {
            $buat(C\Pelanggan::class, ['nama' => $nama, 'email' => 'pembeli'.($i + 1).'@contoh.test', 'telepon' => '0812'.(21_400_000 + $i * 3_517_211), 'kota' => $kota,
                'ukuran_saya' => $i % 3 === 0 ? 'lebar dada 50 · panjang badan 58 · lebar bahu 42 · panjang lengan 55' : null,
                'setuju_wa' => $i % 2 ? 'Tidak' : 'Ya', 'status' => $i === 7 ? 'Diblokir' : 'Aktif',
                'catatan' => $i === 7 ? 'Tiga kali checkout tanpa membayar; diblokir sementara.' : null]);
        }

        $buat(C\Voucher::class, ['kode' => 'SELAMATDATANG', 'keterangan' => 'Potongan pembelian pertama', 'jenis' => 'Nominal', 'nilai' => 25000, 'min_belanja' => 100000,
            'kuota' => 100, 'batas_pelanggan' => 1, 'mulai' => $kini->copy()->subDays(90)->toDateString(), 'berakhir' => $kini->copy()->addDays(90)->toDateString(), 'status' => 'Aktif']);
        $buat(C\Voucher::class, ['kode' => 'DROP07', 'keterangan' => 'Rilis Coquette Vintage', 'jenis' => 'Persen', 'nilai' => 10, 'maks_diskon' => 30000, 'min_belanja' => 150000,
            'kuota' => 20, 'batas_pelanggan' => 1, 'mulai' => $kini->copy()->subDays(6)->toDateString(), 'berakhir' => $kini->copy()->addDays(2)->toDateString(), 'status' => 'Aktif']);
        $buat(C\Voucher::class, ['kode' => 'PAYDAY25', 'keterangan' => 'Promo gajian bulan lalu', 'jenis' => 'Nominal', 'nilai' => 50000, 'min_belanja' => 300000,
            'kuota' => 50, 'batas_pelanggan' => 1, 'mulai' => $kini->copy()->subDays(40)->toDateString(), 'berakhir' => $kini->copy()->subDays(5)->toDateString(), 'status' => 'Nonaktif']);

        /* ---------- pesanan ----------
           [kode, waktu pesan, pelanggan, barang (urutan 1..37), status, kurir, voucher, jam dikirim & diterima sesudah pesan] */
        $pesanan = [
            ['CRG-2611-001', $jam(30, 10, 12), 0, [1], 'Selesai', 'JNE', 'SELAMATDATANG', [1.0, 3.0]],
            ['CRG-2611-002', $jam(20, 19, 5), 1, [3, 8], 'Selesai', 'SiCepat', null, [0.8, 2.5]],
            ['CRG-2611-003', $jam(14, 13, 40), 2, [18], 'Selesai', 'JNE', null, [1.0, 3.0]],
            ['CRG-2611-004', $jam(25, 9, 20), 4, [17], 'Refund', 'J&T', null, [1.0, 3.0]],
            ['CRG-2611-005', $jam(12, 16, 0), 6, [36], 'Selesai', 'AnterAja', null, [1.0, 2.5]],
            ['CRG-2611-006', $jam(9, 20, 15), 5, [22], 'Dibatalkan', null, null, null],
            ['CRG-2612-007', $jam(6, 11, 30), 6, [15], 'Diterima', 'JNE', null, [1.0, 0.0]],
            ['CRG-2612-008', $jam(5, 19, 3), 3, [26, 28], 'Selesai', 'SiCepat', 'DROP07', [0.7, 2.0]],
            ['CRG-2612-009', $jam(5, 19, 10), 4, [27], 'Dikirim', 'J&T', null, [2.0, null]],
            ['CRG-2612-010', $jam(4, 10, 0), 5, [30], 'Selesai', 'GoSend', null, [0.1, 0.6]],
            ['CRG-2612-011', $jam(2, 14, 25), 1, [12, 19], 'Dibayar', 'JNE', null, null],
            ['CRG-2612-012', $jam(1, 9, 45), 2, [13], 'Dikemas', 'SiCepat', null, null],
            ['CRG-2612-013', $jam(1, 15, 5), 0, [7], 'Dikirim', 'J&T', null, [0.8, null]],
            ['CRG-2612-014', $jam(0.12), 3, [5], 'Menunggu Bayar', 'JNE', null, null],
        ];
        $ongkir = ['JNE' => 18000, 'SiCepat' => 16000, 'J&T' => 17000, 'AnterAja' => 15000, 'GoSend' => 22000];
        $milik = [];
        $waktuBayar = [];
        foreach ($pesanan as [$kode, $waktu, $p, $barang, $status, $kurir, $voucher, $kirim]) {
            foreach ($barang as $b) {
                $milik[$b] = [$kode, $status];
                $waktuBayar[$b] = $waktu->copy()->addMinutes(5);
            }
        }

        /* ---------- barang ----------
           Barang yang pesanannya berjalan menyebut pesanannya; barang dari
           pesanan batal kembali Tersedia; barang retur sesudah dikirim
           masuk Arsip untuk diperiksa ulang. */
        $mengendap = [2 => 40, 6 => 35, 20 => 45];
        $draf = [24, 34];
        $sku = [];
        foreach (self::BARANG_CROCOLIE as $i => [$nama, $jenis, $merek, $era, $label, $grade, $harga]) {
            $n = $i + 1;
            $sku[$n] = sprintf('CRG-%04d', $n);
            $kat = $katJenis[$jenis];
            $nomorDrop = $dropBarang[$n] ?? null;
            [$kodePesanan, $statusPesanan] = $milik[$n] ?? [null, null];
            $berjalan = $kodePesanan && !in_array($statusPesanan, ['Dibatalkan', 'Refund'], true);

            $status = match (true) {
                in_array($n, $draf, true) => 'Draf',
                $statusPesanan === 'Refund' => 'Arsip',
                $berjalan && $statusPesanan === 'Menunggu Bayar' => 'Dipesan',
                $berjalan => 'Terjual',
                default => 'Tersedia',
            };
            $terbit = $nomorDrop ? $drop[$nomorDrop][2]->copy() : $kini->copy()->subDays($mengendap[$n] ?? (8 + $n % 20))->setTime(10, 0);
            if (isset($waktuBayar[$n]) && $terbit->gt($waktuBayar[$n])) $terbit = $waktuBayar[$n]->copy()->subDays(3);

            $buat(C\Produk::class, [
                'sku' => $sku[$n], 'nama' => $nama, 'kategori' => $kat, 'subtipe' => $jenis, 'merek' => $merek, 'era' => $era, 'ukuran_label' => $label,
                'ukuran_cm' => $status === 'Draf' ? null : $ukuran[$kat], 'fit' => ['Regular', 'Oversize', 'Slim'][$n % 3],
                'warna' => ['Mauve', 'Krem', 'Biru', 'Pink', 'Hijau', 'Hitam', 'Navy', 'Cokelat', 'Putih', 'Merah'][$n % 10], 'bahan' => ['Katun', 'Rajut akrilik', 'Denim', 'Satin', 'Linen'][$n % 5],
                'grade' => $grade, 'catatan_cacat' => $grade === 'C' ? 'Noda kecil di lengan kiri dan satu kancing pengganti; sudah difoto di samping penggaris.' : ($grade === 'B' ? 'Pudar ringan di jahitan bahu.' : null),
                'harga' => $harga, 'harga_asli' => $n % 7 === 0 ? $harga + 30000 : null, 'berat_g' => in_array($kat, ['Outer', 'Bawahan'], true) ? 650 : 300,
                'foto_depan' => $status === 'Draf' ? null : "https://contoh.example/crocolie/{$sku[$n]}/depan.webp",
                'foto_cacat' => in_array($grade, ['B', 'C'], true) && $status !== 'Draf' ? "https://contoh.example/crocolie/{$sku[$n]}/cacat.webp" : null,
                'drop' => $nomorDrop ? $drop[$nomorDrop][0] : null, 'batch' => $sumber[$n % 3][0],
                'status' => $status, 'pesanan' => $berjalan ? $kodePesanan : null,
                'terbit' => $status === 'Draf' ? null : $terbit, 'terjual' => $status === 'Terjual' ? $waktuBayar[$n] : null,
            ]);
        }

        foreach ($pesanan as [$kode, $waktu, $p, $barang, $status, $kurir, $voucher, $kirim]) {
            $subtotal = array_sum(array_map(fn ($b) => self::BARANG_CROCOLIE[$b - 1][6], $barang));
            $diskon = match ($voucher) {
                'SELAMATDATANG' => HitungCrocolie::diskonVoucher('Nominal', 25000, null, $subtotal),
                'DROP07' => HitungCrocolie::diskonVoucher('Persen', 10, 30000, $subtotal),
                default => 0,
            };
            $ongkos = $kurir ? $ongkir[$kurir] : 18000;
            $lunas = !in_array($status, ['Menunggu Bayar', 'Dibatalkan'], true);
            // Waktu yang jatuh sesudah sekarang (pesanan semalam, dikirim pagi ini) ditarik ke sejam lalu.
            $lalu = fn ($t) => $t->gt($kini) ? $kini->copy()->subHour() : $t;
            $dikirim = $kirim && $kirim[0] !== null ? $lalu($waktu->copy()->addMinutes((int) round($kirim[0] * 1440))) : null;
            $diterima = $kirim && $kirim[1] !== null ? match ($status) {
                // Diterima 20 jam lalu: komplainnya masih di dalam jendela 2×24 jam.
                'Diterima' => $kini->copy()->subHours(20),
                default => $lalu($waktu->copy()->addMinutes((int) round($kirim[1] * 1440))),
            } : null;
            $buat(C\Pesanan::class, [
                'kode' => $kode, 'tanggal' => $waktu, 'pelanggan' => $pelanggan[$p][0], 'barang' => implode(', ', array_map(fn ($b) => $sku[$b], $barang)),
                'subtotal' => $subtotal, 'ongkir' => $ongkos, 'asuransi' => 0, 'voucher' => $voucher, 'diskon' => $diskon,
                'total' => HitungCrocolie::total($subtotal, $ongkos, 0, $diskon), 'metode_bayar' => ['QRIS', 'Virtual Account', 'E-Wallet'][crc32($kode) % 3],
                'kurir' => $kurir, 'layanan' => $kurir === 'GoSend' ? 'Same Day' : ($kurir ? 'REG' : null),
                'resi' => $dikirim ? strtoupper(substr(preg_replace('/\W/', '', (string) $kurir), 0, 3)).str_pad((string) (crc32($kode) % 10_000_000_000), 10, '0', STR_PAD_LEFT) : null,
                'status' => $status, 'alamat' => 'Jl. Contoh Raya No. '.(10 + $p * 3).', '.$pelanggan[$p][1],
                'catatan' => $status === 'Dibatalkan' ? 'Tidak dibayar sampai batas waktu.' : null,
                'dibayar' => $lunas ? $waktu->copy()->addMinutes(5) : null, 'dikirim' => $dikirim, 'diterima' => $diterima,
            ]);
        }

        /* ---------- komplain: ditinjau, disetujui voucher, disetujui refund ---------- */
        $buat(C\Komplain::class, ['kode' => 'KMP-001', 'tanggal' => $kini->copy()->subHours(6), 'pesanan' => 'CRG-2612-007', 'alasan' => 'Cacat tidak tercatat',
            'uraian' => 'Ada noda kecil di bagian belakang kulot yang tidak terlihat di foto.', 'video' => 'https://contoh.example/crocolie/unboxing/KMP-001.mp4', 'status' => 'Ditinjau']);
        $buat(C\Komplain::class, ['kode' => 'KMP-002', 'tanggal' => $jam(4, 10, 0)->addMinutes((int) round(0.6 * 1440) + 600), 'pesanan' => 'CRG-2612-010', 'alasan' => 'Selisih ukuran',
            'uraian' => 'Panjang tali tas 4 cm lebih pendek dari keterangan.', 'video' => 'https://contoh.example/crocolie/unboxing/KMP-002.mp4', 'status' => 'Disetujui',
            'penyelesaian' => 'Voucher', 'nominal' => 20000, 'keputusan' => 'Selisih terbukti di video; diberi voucher Rp20.000.']);
        $buat(C\Komplain::class, ['kode' => 'KMP-003', 'tanggal' => $jam(25, 9, 20)->addDays(3)->addHours(5), 'pesanan' => 'CRG-2611-004', 'alasan' => 'Barang salah',
            'uraian' => 'Yang diterima syal motif berbeda dari foto.', 'video' => 'https://contoh.example/crocolie/unboxing/KMP-003.mp4', 'status' => 'Disetujui',
            'penyelesaian' => 'Refund', 'nominal' => 59000 + 17000, 'keputusan' => 'Salah ambil di rak kemas; refund penuh termasuk ongkir.']);

        /* ---------- foto produk & konten iklan (Update 37) ---------- */
        foreach (self::ILUSTRASI_CROCOLIE as $i => $berkas) {
            $buat(C\Foto::class, ['produk' => $sku[$i + 1], 'jenis' => 'Depan', 'urutan' => 1, 'keterangan' => 'Ilustrasi tampak depan.',
                'foto' => \App\Support\Aplikasi\Foto::contoh('crocolie', $berkas.'.webp'), 'lebar' => 800, 'tinggi' => 1000]);
        }

        $ctr = fn (?int $tayang, ?int $klik) => \App\Http\Controllers\Propertia\PropertiaController::ctr($tayang, $klik);
        foreach ([
            [-14, 'Jaket Carhartt Detroit 90-an, satu-satunya', 'Barang Pilihan', null, 'Selesai', 1730, 61, 1,
                "Jaket Carhartt Detroit dari era 90-an masuk rak kami minggu ini. Ukuran L, grade B: pudar ringan di jahitan bahu, sudah kami foto dari dekat.\n\nHarga Rp 389.000, dan stoknya cuma satu.\n\n#Thrift #Preloved #Carhartt"],
            [-2, 'Coquette Vintage: renda, satin, rajut berpita', 'Drop Baru', 'Coquette Vintage', 'Tayang', 2210, 96, 5,
                "Drop Coquette Vintage sudah rilis. Renda, satin, dan rajut berpita, semuanya hanya ada satu.\n\nSetiap barang kami cek grade-nya dan ukur dalam cm, jadi Anda tahu kondisinya sebelum checkout.\n\n#CrocolieGarage #Thrift #SlowFashion"],
            [3, 'Drop #8 Sweater Weather', 'Drop Baru', 'Sweater Weather', 'Terjadwal', null, null, null, null],
        ] as [$hari, $judul, $templat, $namaDrop, $status, $tayang, $klik, $pesanan, $caption]) {
            $buat(C\Iklan::class, ['tanggal' => $kini->copy()->addDays($hari)->toDateString(), 'judul' => $judul, 'saluran' => 'LinkedIn', 'templat' => $templat,
                'drop' => $namaDrop, 'caption' => $caption, 'status' => $status, 'tayangan' => $tayang, 'klik' => $klik, 'pesanan' => $pesanan, 'ctr' => $ctr($tayang, $klik)]);
        }
    }
}
