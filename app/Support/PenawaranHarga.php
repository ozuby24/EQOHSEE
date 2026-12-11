<?php

namespace App\Support;

use App\Models\Pembelian\{Penawaran, PenawaranItem, Produk};
use Illuminate\Validation\ValidationException;

/**
 * Menyusun baris surat penawaran dari masukan penjual.
 *
 * ── HARGA KATALOG DIBACA PELADEN, PENJUAL BOLEH MENIMPANYA ──
 *
 * Tagihan publik tidak pernah menerima harga dari layar (lihat
 * App\Support\Pembelian). Penawaran berbeda: yang menyusunnya admin
 * penjual sendiri, dan tawar-menawar adalah isi pekerjaannya. Jadi harga
 * satu baris boleh ditimpa, tetapi hanya bila penjual SENGAJA
 * mengisinya. Baris tanpa harga memakai Produk::subtotal(), satu-satunya
 * tempat aturan harga bertingkat dan server yang dapat diatur ditulis di
 * peladen. Harga yang ditulis ulang di sini akan tertinggal saat aturan
 * itu berubah, dan surat penawaran menjanjikan angka yang tidak akan
 * pernah muncul di tagihan.
 *
 * ── PEMELIHARAAN DITAMBAHKAN PELADEN ──
 *
 * Seperti di tagihan: Rp 2.000.000 per kelipatan tiga modul per tahun,
 * dihitung dari modul dalam surat yang sama. Penjual dapat mematikannya
 * untuk satu surat, tetapi tidak dapat memilih banyaknya kelipatan.
 */
final class PenawaranHarga
{
    /** Jenis produk yang dapat dipilih. Pemeliharaan tidak: ia ditambahkan sendiri. */
    public const DAPAT_DIPILIH = [
        Produk::WEBSITE, Produk::APLIKASI, Produk::LAYANAN, Produk::PAKET_ANGGOTA, Produk::TAMBAHAN,
    ];

    /**
     * Ganti seluruh baris penawaran dengan hasil susunan dari $butir, lalu
     * hitung ulang angkanya.
     *
     * @param list<array<string,mixed>> $butir
     *   produk_id (null untuk baris ketikan), nama, keterangan, jumlah,
     *   harga (null = harga katalog), cpu, ram, masa_bulan
     * @return int banyaknya baris masukan yang dilewati karena produknya
     *   sudah tidak dijual; dikembalikan supaya penjual diberi tahu, bukan
     *   mendapati barisnya hilang
     * @throws ValidationException bila tidak satu baris pun dapat dipakai
     */
    /**
     * Subtotal menjadi diskon, DPP, PPN, dan total. SATU rumus untuk surat
     * penawaran dan tagihan: surat yang disetujui lalu ditagih harus
     * menghasilkan total yang sama sampai rupiah terakhir, dan dua salinan
     * rumus pembulatan cepat atau lambat berselisih satu rupiah.
     *
     * Seluruhnya bilangan bulat; persen dalam basis poin, dibulatkan ke
     * rupiah terdekat (setengah ke atas). Diskon tidak pernah melampaui
     * subtotal: total negatif adalah dokumen yang menawarkan uang kepada
     * pembacanya.
     *
     * @return array{subtotal:int,diskon:int,dpp:int,ppn:int,total:int}
     */
    public static function angka(int $subtotal, ?string $diskonJenis, int $diskonBp, int $diskonNominal, int $ppnBp): array
    {
        $diskon = $diskonJenis === Penawaran::DISKON_NOMINAL
            ? max(0, $diskonNominal)
            : intdiv($subtotal * max(0, $diskonBp) + 5000, 10000);

        $diskon = min($subtotal, $diskon);

        $dpp = $subtotal - $diskon;
        $ppn = intdiv($dpp * max(0, $ppnBp) + 5000, 10000);

        return ['subtotal' => $subtotal, 'diskon' => $diskon, 'dpp' => $dpp, 'ppn' => $ppn, 'total' => $dpp + $ppn];
    }

    public static function susun(Penawaran $p, array $butir): int
    {
        $p->items()->delete();

        $urutan = 0;
        $dilewati = 0;
        $website = 0;
        $aplikasi = 0;

        foreach ($butir as $b) {
            $baris = self::baris($b);

            if ($baris === null) {
                $dilewati++;
                continue;
            }

            PenawaranItem::create($baris + ['penawaran_id' => $p->id, 'urutan' => ++$urutan]);

            if ($baris['jenis'] === Produk::WEBSITE)  $website  += $baris['jumlah'];
            if ($baris['jenis'] === Produk::APLIKASI) $aplikasi += $baris['jumlah'];
        }

        /* Surat tanpa satu baris pun adalah surat bernomor yang menawarkan
           apa-apa. Dilempar di sini, di dalam transaksi pemanggilnya, supaya
           nomor yang sudah diambil ikut dibatalkan. */
        if ($urutan === 0) {
            throw ValidationException::withMessages([
                'butir' => 'Tidak ada baris yang dapat dipakai. Pilih produk yang masih dijual, '
                    .'atau isi nama dan harga untuk baris sendiri.',
            ]);
        }

        if ($p->sertakan_pemeliharaan) self::tambahPemeliharaan($p, $website, $aplikasi, $urutan);

        $p->hitungUlang();

        return $dilewati;
    }

    /**
     * Baris tersimpan kembali menjadi masukan: untuk mengisi formulir ubah
     * dan untuk menggandakan surat. Baris pemeliharaan otomatis tidak ikut;
     * susun() menambahkannya lagi dari modul yang ada.
     *
     * Harga katalog TIDAK dibawa. Baris yang tidak ditimpa penjual mengikuti
     * daftar harga hari ini saat disusun ulang; hanya harga yang memang
     * ditimpa yang ikut. Begitu pula nama dan keterangan: dibawa hanya bila
     * berbeda dari yang ada di katalog.
     *
     * @return array<string,mixed>|null
     */
    public static function masukan(PenawaranItem $i): ?array
    {
        if ($i->otomatis) return null;

        /* Baris ketikan, atau baris katalog yang produknya sudah dihapus:
           keduanya hidup dari nama dan harga yang tersimpan. */
        if ($i->jenis === PenawaranItem::KHUSUS || $i->produk_id === null) {
            return [
                'produk_id' => null, 'nama' => $i->nama, 'keterangan' => $i->keterangan,
                'jumlah' => $i->jumlah, 'harga' => $i->harga, 'cpu' => null, 'ram' => null,
                'masa_bulan' => $i->masa_bulan,
            ];
        }

        $produk = $i->produk;
        $atur   = $produk?->dapatDiatur() ?? false;
        $nama   = $produk ? ($atur ? $produk->namaDenganSpesifikasi((int) $i->cpu, (int) $i->ram) : $produk->nama) : null;

        return [
            'produk_id'  => $i->produk_id,
            'nama'       => $i->nama !== $nama ? $i->nama : null,
            'keterangan' => $i->keterangan !== ($produk?->keterangan ?: null) ? $i->keterangan : null,
            'jumlah'     => $i->jumlah,
            'harga'      => $i->harga_disesuaikan ? $i->harga : null,
            'cpu'        => $i->cpu, 'ram' => $i->ram, 'masa_bulan' => null,
        ];
    }

    /**
     * Satu baris masukan menjadi atribut baris yang tersimpan, atau null
     * bila tidak dapat dipakai (produk hilang, atau pemeliharaan yang
     * memang tidak boleh dipilih).
     *
     * @param array<string,mixed> $b
     * @return array<string,mixed>|null
     */
    public static function baris(array $b): ?array
    {
        $jumlah = max(1, min(999, (int) ($b['jumlah'] ?? 1)));
        $harga  = array_key_exists('harga', $b) && $b['harga'] !== null && $b['harga'] !== '' ? (int) $b['harga'] : null;
        $nama   = isset($b['nama']) ? trim((string) $b['nama']) : '';
        $ket    = isset($b['keterangan']) ? trim((string) $b['keterangan']) : '';

        /* Hanya produk yang masih dijual: sama dengan Pembelian::buat, yang
           melewati butir yang dinonaktifkan di antara dua layar. */
        $produk = filled($b['produk_id'] ?? null) ? Produk::aktif()->find((int) $b['produk_id']) : null;

        /* Baris ketikan penjual: wajib bernama dan berharga. */
        if (! $produk) {
            if (filled($b['produk_id'] ?? null)) return null;      // menunjuk produk yang sudah tidak ada
            if ($nama === '' || $harga === null) return null;

            return [
                'produk_id' => null, 'jenis' => PenawaranItem::KHUSUS,
                'nama' => $nama, 'keterangan' => $ket !== '' ? $ket : null,
                'harga' => $harga, 'harga_tambahan' => null, 'cpu' => null, 'ram' => null,
                'masa_bulan' => max(0, min(600, (int) ($b['masa_bulan'] ?? 0))),
                'jumlah' => $jumlah, 'subtotal' => $harga * $jumlah,
                'harga_disesuaikan' => false, 'otomatis' => false,
            ];
        }

        if (! in_array($produk->jenis, self::DAPAT_DIPILIH, true)) return null;

        $atur = $produk->dapatDiatur();
        $cpu  = $atur ? (int) ($b['cpu'] ?? Produk::CPU_DASAR) : null;
        $ram  = $atur ? (int) ($b['ram'] ?? Produk::RAM_DASAR) : null;

        $disesuaikan = $harga !== null;

        if ($disesuaikan) {
            $satuan = $harga;
            $subtotal = $harga * $jumlah;
            $tambahan = null;
        } else {
            $satuan = $atur ? $produk->hargaSatuan($cpu, $ram) : (int) $produk->harga;
            $subtotal = $atur ? $produk->subtotal($jumlah, $cpu, $ram) : $produk->subtotal($jumlah);
            $tambahan = $produk->harga_tambahan;
        }

        return [
            'produk_id' => $produk->id, 'jenis' => $produk->jenis,
            'nama' => $nama !== '' ? $nama : ($atur ? $produk->namaDenganSpesifikasi($cpu, $ram) : $produk->nama),
            'keterangan' => $ket !== '' ? $ket : ($produk->keterangan ?: null),
            'harga' => $satuan, 'harga_tambahan' => $tambahan, 'cpu' => $cpu, 'ram' => $ram,
            'masa_bulan' => (int) $produk->masa_bulan,
            'jumlah' => $jumlah, 'subtotal' => $subtotal,
            'harga_disesuaikan' => $disesuaikan, 'otomatis' => false,
        ];
    }

    private static function tambahPemeliharaan(Penawaran $p, int $website, int $aplikasi, int $urutan): void
    {
        $pelihara = Produk::aktif()->where('jenis', Produk::PEMELIHARAAN)->orderBy('urutan')->first();
        if (! $pelihara) return;

        /* Aturan yang sama dengan Pembelian::modulPesanan: paket website
           membawa seluruh modulnya, aplikasi satuan satu modul per butir. */
        $modul = $website > 0 ? $website * Pembelian::modulPaket() : $aplikasi;
        $blok  = $pelihara->blokPemeliharaan($modul);
        if ($blok < 1) return;

        PenawaranItem::create([
            'penawaran_id' => $p->id, 'produk_id' => $pelihara->id, 'urutan' => $urutan + 1,
            'jenis' => Produk::PEMELIHARAAN,
            'nama' => $pelihara->nama.' ('.$modul.' modul)',
            'keterangan' => $pelihara->keterangan ?: null,
            'harga' => (int) $pelihara->harga, 'harga_tambahan' => null, 'cpu' => null, 'ram' => null,
            'masa_bulan' => (int) $pelihara->masa_bulan,
            'jumlah' => $blok, 'subtotal' => $pelihara->subtotal($blok),
            'harga_disesuaikan' => false, 'otomatis' => true,
        ]);
    }
}
