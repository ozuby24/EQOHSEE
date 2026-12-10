<?php

namespace App\Support;

use App\Models\Pengaturan;

/**
 * Pengaturan surat penawaran: apa yang tertulis di setiap surat kecuali
 * penjual menggantinya untuk satu surat saja.
 *
 * ── MENGAPA DISIMPAN SEBAGAI PENGATURAN, BUKAN DITULIS DI KODE ──
 *
 * Kalimat pembuka, syarat, dan nama penandatangan adalah keputusan
 * dagang pemiliknya. Ditulis di komponen cetak, mengubah satu kalimat
 * berarti menerbitkan kode program baru. Di sini ia sebaris di
 * `app_settings`, berawalan `penawaran.`, dan dapat diubah dari layar
 * Pengaturan surat tanpa menyentuh server.
 *
 * ── NILAI BAWAAN HANYA MEMUAT FAKTA YANG DIKETAHUI SISTEM ──
 *
 * Syarat bawaan tidak menjanjikan garansi, waktu pengerjaan, atau hak
 * lisensi yang tidak tercatat di mana pun dalam aplikasi ini. Surat
 * bernomor resmi yang memuat janji karangan lebih berbahaya daripada
 * surat yang pendek: isinya dapat ditagih oleh yang menerimanya.
 *
 * Yang dijanjikan bawaan ini hanya yang memang dilakukan peladen:
 * tagihan terbit sesudah persetujuan, berlaku sekian jam, dibayar lewat
 * tautan, dan lisensi terbit setelah pembayaran terverifikasi.
 *
 * ── KATA GANTI ──
 *
 * `{nama}`, `{perusahaan}`, `{nomor}`, `{tanggal}`, `{berlaku}`,
 * `{total}`, `{jam}` diganti saat surat disusun. Yang tidak dikenal
 * dibiarkan apa adanya, sehingga salah ketik terlihat di surat dan bukan
 * hilang diam-diam.
 */
final class PengaturanPenawaran
{
    public const PREFIKS = 'penawaran.';

    /** Kata ganti yang dikenali, untuk ditampilkan di layar pengaturan. */
    public const KATA_GANTI = [
        '{nama}'       => 'Nama penerima surat',
        '{perusahaan}' => 'Nama perusahaan penerima (nama penerima bila perusahaan kosong)',
        '{nomor}'      => 'Nomor surat',
        '{tanggal}'    => 'Tanggal surat',
        '{berlaku}'    => 'Tanggal berakhirnya penawaran',
        '{total}'      => 'Total penawaran dalam Rupiah',
        '{modul}'      => 'Jumlah modul pada penawaran',
        '{jam}'        => 'Lama tagihan berlaku, dalam jam',
    ];

    /** @return array<string,string> */
    public static function bawaan(): array
    {
        $ppn = config('anggota.ppn_aktif') ? (string) config('anggota.ppn_persen', 11) : '0';

        return [
            'awalan_nomor'          => 'EQO/PNW',
            'masa_berlaku_hari'     => '30',
            'kota'                  => 'Sidoarjo',
            'alamat'                => '',
            /* Pemilik tanda tangan dan stempel yang dibubuhkan sistem (`ttd_otomatis`). */
            'penandatangan_nama'    => 'Eqohsee',
            'penandatangan_jabatan' => 'Developer',
            'perihal'               => 'Penawaran Harga Platform EQOHSEE',
            'pembuka'               => 'Terima kasih atas ketertarikan {perusahaan} pada platform EQOHSEE. '
                .'Bersama surat ini kami sampaikan penawaran harga untuk modul dan layanan yang Bapak/Ibu pilih. '
                .'Rincian harga, cakupan, dan ketentuannya kami lampirkan pada halaman berikutnya.',
            'penutup'               => 'Kami berharap penawaran ini sesuai dengan kebutuhan {perusahaan}. '
                .'Bila ada yang perlu disesuaikan, mulai dari pilihan modul sampai skema pembayaran, '
                .'silakan hubungi kami melalui kontak pada surat ini. '
                .'Atas perhatian dan kepercayaan Bapak/Ibu, kami ucapkan terima kasih.',
            /* Kosong berarti otomatis: "{modul} modul EQOHSEE untuk {perusahaan}",
               atau "Penawaran platform EQOHSEE untuk {perusahaan}" bila tidak ada modul. */
            'judul_sampul'          => '',
            /* Janji dagang adalah keputusan pemiliknya: bawaannya kosong, bukan
               janji yang tidak tercatat di mana pun dalam aplikasi ini. */
            'jaminan_judul'         => 'Jaminan',
            'jaminan'               => '',
            'ruang_lingkup'         => '',
            'tidak_termasuk'        => '',
            /* Identitas produk, bukan janji dagang. Kosong berarti bagian "Tentang" tidak dicetak. */
            'tentang'               => 'EQOHSEE adalah platform web terpadu untuk keselamatan, kesehatan kerja, dan lingkungan di pertambangan. '
                .'Perusahaan memilih modul yang dibutuhkan dan menjalankannya di satu platform.',
            /* Alur yang memang dijalankan sistem: tagihan terbit sesudah persetujuan, dibayar lewat
               tautan, lisensi terbit setelah pembayaran terverifikasi. Kosong berarti tidak dicetak. */
            'langkah'               => "Persetujuan | Bapak/Ibu menyetujui penawaran ini secara tertulis.\n"
                ."Tagihan | Kami menerbitkan tagihan setelah penawaran disetujui.\n"
                ."Pembayaran | Dibayar melalui tautan pembayaran EQOHSEE dengan QRIS atau transfer bank.\n"
                .'Aktivasi | Lisensi diterbitkan setelah pembayaran terverifikasi.',
            'syarat'                => "Mata uang | Seluruh harga dalam Rupiah.\n"
                .'Masa berlaku | Penawaran berlaku sampai {berlaku}. Setelah tanggal itu harga dapat berubah.',
            'pembayaran'            => 'Pembayaran dilakukan melalui tautan tagihan yang kami kirim setelah penawaran disetujui. '
                .'Tagihan berlaku {jam} jam sejak diterbitkan.',
            'tampilkan_rekening'    => '1',
            'lembar_persetujuan'    => '1',
            'sertakan_pemeliharaan' => '1',
            /* Stempel EQOHSEE dan tanda tangan Eqohsee dibubuhkan sistem pada surat penawaran dan
               faktur. Dimatikan bila penandatangannya orang lain: yang tercetak ruang kosong. */
            'ttd_otomatis'          => '1',
            'ppn_persen'            => $ppn,
            'catatan_kaki'          => '',
        ];
    }

    /**
     * Seluruh pengaturan: yang tersimpan menimpa bawaan. Nilai kosong yang
     * SENGAJA disimpan (mis. alamat dikosongkan) tetap kosong; bawaan hanya
     * dipakai untuk kunci yang belum pernah disimpan.
     *
     * @return array<string,string>
     */
    public static function semua(): array
    {
        $tersimpan = Pengaturan::semua();
        $hasil = [];

        foreach (self::bawaan() as $kunci => $bawaan) {
            $hasil[$kunci] = array_key_exists(self::PREFIKS.$kunci, $tersimpan)
                ? (string) $tersimpan[self::PREFIKS.$kunci]
                : $bawaan;
        }

        return $hasil;
    }

    /**
     * Simpan. Kunci di luar daftar bawaan dibuang: layar pengaturan tidak
     * boleh dipakai menulis kunci `app_settings` milik modul lain.
     *
     * @param array<string,string|null> $nilai
     */
    public static function simpan(array $nilai): void
    {
        $diterima = [];

        foreach (self::bawaan() as $kunci => $_) {
            if (array_key_exists($kunci, $nilai)) {
                $diterima[self::PREFIKS.$kunci] = (string) ($nilai[$kunci] ?? '');
            }
        }

        Pengaturan::simpan($diterima);
    }

    /** Ganti kata ganti pada $teks. @param array<string,string> $nilai kata ganti tanpa kurung kurawal */
    public static function isi(string $teks, array $nilai): string
    {
        $pengganti = [];
        foreach ($nilai as $kunci => $isi) $pengganti['{'.$kunci.'}'] = $isi;

        return strtr($teks, $pengganti);
    }

    /** Pecah menjadi paragraf pada baris kosong. @return list<string> */
    public static function paragraf(string $teks): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/\R{2,}/', trim($teks)) ?: []),
            fn (string $p) => $p !== '',
        ));
    }

    /** Pecah menjadi butir, satu per baris. @return list<string> */
    public static function butir(string $teks): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/\R/', $teks) ?: []),
            fn (string $b) => $b !== '',
        ));
    }

    /**
     * Butir berformat "Istilah | isi" menjadi pasangan. Baris tanpa tanda
     * garis tegak tetap butir biasa (istilah kosong), jadi pengaturan yang
     * ditulis sebelum format ini ada tidak berubah artinya.
     *
     * @return list<array{istilah:?string, isi:string}>
     */
    public static function pasangan(string $teks): array
    {
        $hasil = [];

        foreach (self::butir($teks) as $baris) {
            if (str_contains($baris, '|')) {
                [$istilah, $isi] = array_map('trim', explode('|', $baris, 2));

                if ($istilah !== '' && $isi !== '') {
                    $hasil[] = ['istilah' => $istilah, 'isi' => $isi];
                    continue;
                }

                /* "Istilah |" atau "| isi": salah satu sisinya kosong, jadi
                   tulisannya dicetak apa adanya tanpa tanda garis tegaknya. */
                $baris = trim($istilah.' '.$isi);
            }

            $hasil[] = ['istilah' => null, 'isi' => $baris];
        }

        return $hasil;
    }

    public static function aktif(array $semua, string $kunci): bool
    {
        return ($semua[$kunci] ?? '0') === '1';
    }
}
