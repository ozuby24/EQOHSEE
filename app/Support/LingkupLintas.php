<?php

namespace App\Support;

/**
 * Data apa saja yang menembus batas perusahaan, dan ke arah mana.
 *
 * Ditulis di SATU berkas dengan sengaja. Ini batas keamanan: yang
 * meninjaunya harus dapat melihat seluruh permukaannya sekaligus,
 * bukan memburu penanda yang tersebar di tiga puluh model. Daftar yang
 * tersebar adalah daftar yang bertambah tanpa ada yang memutuskan.
 *
 * TIGA ARAH, DAN HANYA DUA YANG DIBUKA
 *
 *   ke atas   IUJP → IUP    perusahaan jasa membaca acuan induknya
 *   ke bawah  IUP  → IUJP   pemegang izin membaca kinerja kontraktornya
 *   menyamping IUJP ↔ IUJP  TIDAK PERNAH
 *
 * Yang menyamping ditutup rapat, dan itu keputusan yang disengaja: dua
 * kontraktor di bawah satu IUP adalah dua perusahaan yang bersaing
 * memperebutkan pekerjaan yang sama. Membuka laporan bahaya dan daftar
 * kompetensi salah satunya kepada yang lain bukan kelonggaran
 * administratif, melainkan menyerahkan data komersial pesaingnya.
 *
 * Karena scope-nya bekerja dengan menyebut company_id, "tidak
 * menyamping" bukan sesuatu yang perlu dikodekan terpisah: pelebaran
 * hanya menyebut induk SENDIRI dan anak SENDIRI, jadi saudara tidak
 * pernah masuk daftar. Uji serangannya tetap ada — yang tidak diuji
 * bukan yang aman, hanya yang belum ketahuan.
 *
 * YANG TIDAK ADA DI SINI TETAP TERTUTUP. Biaya, gudang, kepegawaian,
 * energi, dan seluruh sisanya tetap milik perusahaan masing-masing.
 * Menambah tabel ke daftar ini adalah keputusan yang harus diambil
 * sadar, bukan akibat sampingan dari menambah modul.
 */
final class LingkupLintas
{
    /**
     * Baris ANAK terlihat oleh INDUKNYA.
     *
     * Kinerja keselamatan kontraktor. Pemegang IUP bertanggung jawab
     * atas keselamatan seluruh pekerjaan di wilayah izinnya — termasuk
     * yang dikerjakan mitra IUJP — dan pertanggungjawaban itu tidak
     * dapat dijalankan tanpa melihat angkanya.
     *
     * @var list<string> nama tabel
     */
    public const KE_INDUK = [
        'hazard_reports',   // laporan bahaya lapangan
        'inspections',      // inspeksi rutin

        /* Miners. Pemegang IUP bertanggung jawab atas keselamatan
           pekerjaan yang dikerjakan mitranya, dan tanggung jawab itu
           dijalankan justru lewat berkas-berkas ini: ia harus dapat
           melihat siapa yang dibawa mitranya masuk ke areanya, MCU dan
           induksi mana yang mendasarinya, kartu apa yang mereka pegang,
           dan unit apa yang boleh mereka kemudikan.
           Tanpa itu, Inspektur Tambang bertanya kepada pemegang IUP
           tentang orang-orang yang tidak dapat dilihatnya sendiri. */
        'mnr_pekerja',
        'mnr_mcu',
        'mnr_induksi',
        'mnr_permit',
        'mnr_permit_perpanjangan',
        'mnr_simper',
        'mnr_kompetensi',
    ];

    /**
     * Baris INDUK terlihat oleh ANAK-ANAKNYA.
     *
     * Acuan kerja yang memang harus dipatuhi mitra: prosedur dan
     * dokumen terkendali milik pemegang izin. Kontraktor yang tidak
     * dapat membaca prosedur yang wajib diikutinya akan bekerja dari
     * salinan cetak yang usang — dan itu persis keadaan yang hendak
     * dihilangkan sistem dokumen terkendali.
     *
     * Pelatihan tidak perlu disebut di sini: kursus LMS memang tidak
     * bermilik perusahaan (company_id NULL) sehingga sudah terlihat
     * semua orang.
     *
     * @var list<string> nama tabel
     */
    public const KE_ANAK = [
        'procedures',
        'documents',
    ];

    /**
     * Dibaca KE INDUK hanya oleh mesin agregat OHSEC Statistik.
     *
     * Pemegang IUP melaporkan FR, SR, dan indikator kesehatan SELURUH
     * wilayah izinnya kepada KaIT — termasuk pekerjaan mitra IUJP yang
     * punya akun sendiri. Angka gabungan itu tidak dapat dihitung tanpa
     * membaca jam kerja, insiden, korban, absensi sakit, dan CAPA mitranya.
     *
     * Bedanya dengan KE_INDUK: tabel di sini TIDAK dilebarkan lewat
     * global scope. Modul Investigasi dan halaman daftar tetap tertutup
     * per perusahaan — wawancara, bukti, dan kronologi mitra tidak ikut
     * terbaca. Yang menembus hanya kueri agregat App\Support\Statistik\
     * Lingkup, yang menolak tabel di luar daftar ini, dan hanya satu
     * tingkat ke bawah (anak sendiri, tidak pernah saudara).
     *
     * @var list<string> nama tabel
     */
    public const STATISTIK = [
        'stat_manpower', 'stat_kejadian', 'stat_korban', 'stat_absen_sakit', 'stat_spell', 'stat_pak', 'stat_kaptk',
        'stat_mcu', 'stat_kompetensi', 'stat_program', 'stat_perusahaan',
        'inv_insiden', 'inv_insiden_orang', 'inv_investigasi', 'inv_temuan', 'inv_tindakan',
        'inv_analisis', 'inv_scat_pilihan', 'inv_akar_masalah',
    ];

    /** Tabel ini boleh dibaca mesin agregat OHSEC Statistik dari anak perusahaan. */
    public static function statistik(string $tabel): bool
    {
        return in_array($tabel, self::STATISTIK, true);
    }

    /** Baris tabel ini terlihat oleh induk perusahaan pemiliknya. */
    public static function keInduk(string $tabel): bool
    {
        return in_array($tabel, self::KE_INDUK, true);
    }

    /** Baris tabel ini terlihat oleh anak-anak perusahaan pemiliknya. */
    public static function keAnak(string $tabel): bool
    {
        return in_array($tabel, self::KE_ANAK, true);
    }
}
