<?php

namespace App\Support\Mohis;

use App\Models\Mohis as M;
use App\Support\Aplikasi\Katalog as Induk;

/**
 * Katalog MOHIS — Mining Occupational Health Intelligence System.
 *
 * Yang ada di katalog hanya dua register sederhana: pekerja dan hasil
 * ukur pajanan. Rekam klinis — pemeriksaan, observasi mentah dan baku,
 * skor terversi, keputusan kelayakan, PAK tujuh langkah — punya
 * halamannya sendiri dengan aturan akses yang jauh lebih ketat daripada
 * daftar generik.
 *
 * Peran dibuat mengikuti prinsip minimum necessary: HR hanya melihat
 * status kelayakan dan pembatasan non-medis; manajemen hanya angka
 * agregat yang tersupresi; rekam individu hanya tenaga kesehatan.
 */
final class Katalog extends Induk
{
    public const APLIKASI = 'mohis';
    public const NAMA = 'MOHIS';

    public const GRUP = ['Surveilans', 'Data Master'];

    public const JENIS_KELAMIN = ['Laki-laki', 'Perempuan'];
    public const YA_TIDAK = ['Ya', 'Tidak'];
    public const STATUS_PEKERJA = ['Aktif', 'Nonaktif', 'Purna Kerja'];
    public const AGEN = ['Bising', 'Debu respirabel', 'Silika kristalin', 'Getaran seluruh tubuh', 'Getaran lengan-tangan', 'Iklim kerja (ISBB)', 'Kimia', 'Ergonomi'];
    public const SATUAN_AGEN = ['dBA', 'mg/m³', 'm/s²', '°C', 'ppm', 'skor'];

    /** Satuan yang sah per agen — hasil ukur bising dalam mg/m³ pasti salah ketik. */
    public const SATUAN_PER_AGEN = [
        'Bising' => ['dBA'], 'Debu respirabel' => ['mg/m³'], 'Silika kristalin' => ['mg/m³'],
        'Getaran seluruh tubuh' => ['m/s²'], 'Getaran lengan-tangan' => ['m/s²'], 'Iklim kerja (ISBB)' => ['°C'],
        'Kimia' => ['ppm', 'mg/m³'], 'Ergonomi' => ['skor'],
    ];

    /*
     * Hak:
     *  tambah/ubah/hapus  register pekerja & pajanan
     *  master             peran, log aktivitas, setelan non-klinis
     *  agregat            dasbor agregat tersupresi
     *  klinis             rekam klinis individu (observasi, skor, antrean, PAK)
     *  periksa            input & impor pemeriksaan, koreksi observasi
     *  tinjau             tanda tangan kelayakan, tutup review, tetapkan PAK, setelan klinis
     *  kelayakan          status kelayakan & pembatasan non-medis
     *  pajanan            surveilans pajanan
     *  atur               membuka halaman Pengaturan & Jejak Audit
     */
    public const HAK = ['tambah', 'ubah', 'hapus', 'master', 'agregat', 'klinis', 'periksa', 'tinjau', 'kelayakan', 'pajanan', 'atur'];

    public const HAK_PERAN = [
        'dokter'    => ['tambah', 'ubah', 'hapus', 'agregat', 'klinis', 'periksa', 'tinjau', 'kelayakan', 'pajanan', 'atur'],
        'paramedis' => ['tambah', 'ubah', 'agregat', 'klinis', 'periksa', 'kelayakan'],
        'hse'       => ['tambah', 'ubah', 'hapus', 'agregat', 'pajanan', 'kelayakan'],
        'hr'        => ['kelayakan'],
        'eksekutif' => ['agregat'],
        'pengelola' => ['tambah', 'ubah', 'hapus', 'master', 'agregat', 'atur'],
    ];

    /** Rekam kesehatan tidak terbuka untuk peran bawaan. */
    public const HAK_BAWAAN = [];

    public const LABEL_HAK = [
        'tambah' => 'Tambah data register',
        'ubah' => 'Ubah data register',
        'hapus' => 'Hapus data register',
        'master' => 'Peran, log & setelan non-klinis',
        'agregat' => 'Dasbor agregat (tersupresi)',
        'klinis' => 'Rekam klinis individu',
        'periksa' => 'Input/impor pemeriksaan & koreksi',
        'tinjau' => 'Tanda tangan kelayakan & PAK, setelan klinis',
        'kelayakan' => 'Status kelayakan & pembatasan non-medis',
        'pajanan' => 'Surveilans & pengukuran pajanan',
        'atur' => 'Buka Pengaturan & Jejak Audit',
    ];

    public const HALAMAN = [
        'Surveilans' => [
            ['kunci' => '_surveilans', 'judul' => 'Surveilans Pajanan', 'slug' => 'surveilans', 'ikon' => 'waves'],
        ],
    ];

    public const LENCANA = [
        'Aktif' => 'hijau', 'Nonaktif' => 'abu', 'Purna Kerja' => 'abu',
        'Ya' => 'mawar', 'Tidak' => 'abu',
        'Bising' => 'ungu', 'Debu respirabel' => 'emas', 'Silika kristalin' => 'merah', 'Getaran seluruh tubuh' => 'biru',
        'Getaran lengan-tangan' => 'biru', 'Iklim kerja (ISBB)' => 'mawar', 'Kimia' => 'toska', 'Ergonomi' => 'abu',
    ];

    protected static function susun(): array
    {
        return [
            'pajanan' => [
                'judul' => 'Pengukuran Pajanan', 'grup' => 'Surveilans', 'slug' => 'pajanan', 'kelas' => M\Pajanan::class,
                'tambah' => 'Catat pengukuran', 'ikon' => 'activity',
                'ket' => 'Hasil ukur pajanan per kelompok pajanan serupa (SEG). NAB diisi sesuai Permenaker 5/2018; rasio terhadap NAB dihitung otomatis dan menjadi dasar pendaftaran surveilans pendengaran, debu, dan kelelahan.',
                'urut' => [['tanggal', 'desc'], ['seg', 'asc']], 'filter' => ['agen', 'seg'],
                'kolom' => [
                    ['k' => 'tanggal', 'l' => 'Tanggal Ukur', 't' => 'tanggal', 'wajib' => true],
                    ['k' => 'seg', 'l' => 'SEG', 't' => 'teks', 'wajib' => true, 'saran' => 'seg', 'panjang' => 60, 'petunjuk' => 'Kelompok pajanan serupa, mis. "Operator HD Pit".'],
                    ['k' => 'departemen', 'l' => 'Departemen', 't' => 'teks', 'saran' => 'departemen', 'panjang' => 100],
                    ['k' => 'lokasi', 'l' => 'Lokasi', 't' => 'teks', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'agen', 'l' => 'Agen', 't' => 'pilih', 'wajib' => true, 'opsi' => self::AGEN, 'lencana' => true],
                    // Tiga desimal seperti kolomnya (decimal 12,3): silika 0,021 mg/m³
                    // tidak boleh tertolak langkah isian 0,01. `rapat` menampilkan
                    // desimal seperlunya — 87,6 dBA tidak menjadi 87,600.
                    ['k' => 'nilai', 'l' => 'Hasil Ukur', 't' => 'angka', 'des' => 3, 'rapat' => true, 'wajib' => true, 'maks' => 100000],
                    ['k' => 'satuan', 'l' => 'Satuan', 't' => 'pilih', 'wajib' => true, 'opsi' => self::SATUAN_AGEN],
                    ['k' => 'nab', 'l' => 'NAB', 't' => 'angka', 'des' => 3, 'rapat' => true, 'wajib' => true, 'min' => 0.001, 'maks' => 100000, 'petunjuk' => 'Nilai ambang batas yang berlaku untuk agen dan durasi kerja ini.'],
                    ['k' => 'rasio', 'l' => 'Rasio / Dosis NAB', 't' => 'hitung', 'des' => 2,
                        'petunjuk' => 'Hasil ukur ÷ NAB. Bising memakai dosis nilai tukar 3 dB: 2^((L − NAB) ÷ 3) — 88 dBA terhadap NAB 85 dBA berarti dosis 2,0.'],
                    ['k' => 'metode', 'l' => 'Metode', 't' => 'teks', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'panjang', 'panjang' => 2000, 'daftar' => false],
                ],
            ],
            'pekerja' => [
                'judul' => 'Data Pekerja', 'grup' => 'Data Master', 'slug' => 'pekerja', 'kelas' => M\Pekerja::class,
                'tambah' => 'Tambah pekerja', 'ikon' => 'users',
                'ket' => 'Identitas kerja pekerja yang dipantau MOHIS — departemen, jabatan, SEG, dan status safety-critical. Rekam klinis tidak disimpan di sini.',
                'urut' => [['departemen', 'asc'], ['nama', 'asc']], 'filter' => ['departemen', 'status', 'kritis'],
                'kolom' => [
                    ['k' => 'kode', 'l' => 'NRP / Kode', 't' => 'teks', 'wajib' => true, 'besar' => true, 'unik' => true, 'panjang' => 40],
                    ['k' => 'nama', 'l' => 'Nama', 't' => 'teks', 'wajib' => true, 'panjang' => 150],
                    ['k' => 'jenis_kelamin', 'l' => 'Jenis Kelamin', 't' => 'pilih', 'wajib' => true, 'opsi' => self::JENIS_KELAMIN],
                    ['k' => 'tanggal_lahir', 'l' => 'Tanggal Lahir', 't' => 'tanggal', 'daftar' => false],
                    ['k' => 'perusahaan', 'l' => 'Perusahaan', 't' => 'teks', 'saran' => 'perusahaan', 'panjang' => 150, 'daftar' => false],
                    ['k' => 'site', 'l' => 'Site', 't' => 'teks', 'saran' => 'site', 'panjang' => 100],
                    ['k' => 'departemen', 'l' => 'Departemen', 't' => 'teks', 'wajib' => true, 'saran' => 'departemen', 'panjang' => 100],
                    ['k' => 'jabatan', 'l' => 'Jabatan', 't' => 'teks', 'saran' => 'jabatan', 'panjang' => 120],
                    ['k' => 'seg', 'l' => 'SEG', 't' => 'teks', 'saran' => 'seg', 'panjang' => 60],
                    ['k' => 'kritis', 'l' => 'Safety-Critical', 't' => 'pilih', 'opsi' => self::YA_TIDAK, 'bawaan' => 'Tidak', 'lencana' => true,
                        'petunjuk' => 'Operator alat berat, pengemudi, crane, shift malam — memengaruhi prioritas STOP-BANG & ESS.'],
                    ['k' => 'mulai_kerja', 'l' => 'Mulai Kerja', 't' => 'tanggal', 'daftar' => false],
                    ['k' => 'status', 'l' => 'Status', 't' => 'pilih', 'wajib' => true, 'opsi' => self::STATUS_PEKERJA, 'bawaan' => 'Aktif', 'lencana' => true],
                    ['k' => 'keterangan', 'l' => 'Keterangan', 't' => 'panjang', 'panjang' => 2000, 'daftar' => false],
                ],
            ],
        ];
    }
}
