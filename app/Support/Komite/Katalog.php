<?php

namespace App\Support\Komite;

/**
 * Daftar baku modul Komite KP & P5M (Update 63).
 *
 * Topik P5M bawaan ditulis di sini, bukan di basis data: dua topik per
 * bulan, topik umum operasi tambang terbuka. Perusahaan menambah topiknya
 * sendiri di Pustaka Topik; topik bawaan tidak dapat diubah atau dihapus
 * dari aplikasi.
 */
final class Katalog
{
    public const MODUL = 'komite';

    public const PERAN = [
        'ketua'      => 'Ketua',
        'sekretaris' => 'Sekretaris',
        'anggota'    => 'Anggota',
    ];

    public const UNSUR = [
        'manajemen' => 'Wakil manajemen',
        'pekerja'   => 'Wakil pekerja',
    ];

    public const JENIS_RAPAT = [
        'rutin'  => 'Rapat rutin',
        'khusus' => 'Rapat khusus',
    ];

    public const SHIFT = [
        'siang' => 'Siang',
        'malam' => 'Malam',
        'non'   => 'Non-shift',
    ];

    public const JENIS_MASUKAN = [
        'bahaya'     => 'Bahaya',
        'usulan'     => 'Usulan',
        'pertanyaan' => 'Pertanyaan',
    ];

    /** Agenda tetap rapat rutin. Butir pertama selalu tinjauan keputusan rapat sebelumnya. */
    public const AGENDA_BAWAAN = [
        'Tinjauan keputusan rapat sebelumnya',
        'Kinerja K3 bulan berjalan (kecelakaan, hazard report, inspeksi)',
        'Hasil P5M dan masukan pekerja',
        'Rencana kegiatan K3 bulan depan',
        'Lain-lain',
    ];

    /** @var array<int, list<string>> bulan => dua topik */
    public const TOPIK_BAWAAN = [
        1  => ['Kesiapan kerja setelah libur panjang', 'Jalan tambang licin musim hujan'],
        2  => ['Jarak aman unit di jalan angkut', 'Bahaya genangan dan tepi sump'],
        3  => ['Pemeriksaan unit sebelum operasi (P2H)', 'Kelelahan dan kantuk saat shift malam'],
        4  => ['Bekerja di dekat tepi jenjang', 'Isolasi energi dan LOTO'],
        5  => ['Komunikasi radio di area tambang', 'APD yang benar dan layak pakai'],
        6  => ['Pengangkatan dengan crane dan rigging', 'Debu dan perlindungan pernapasan'],
        7  => ['Pengisian bahan bakar yang aman', 'Pencegahan kebakaran di workshop'],
        8  => ['Bekerja di ketinggian', 'Penanganan ban alat berat'],
        9  => ['Area blind spot unit besar', 'Peledakan dan area aman'],
        10 => ['Kesiapsiagaan tanggap darurat', 'Kebersihan dan kerapian area kerja (5R)'],
        11 => ['Petir dan cuaca ekstrem', 'Longsor dan tanda retakan lereng'],
        12 => ['Pelaporan bahaya dan nearmiss', 'Kesehatan dan hidrasi pekerja'],
    ];

    /** @return list<array{nilai:string,label:string}> */
    public static function opsi(array $daftar): array
    {
        return array_map(fn ($k, $v) => ['nilai' => (string) $k, 'label' => (string) $v], array_keys($daftar), array_values($daftar));
    }

    /** @return list<string> */
    public static function topikBulan(int $bulan): array
    {
        return self::TOPIK_BAWAAN[$bulan] ?? [];
    }
}
