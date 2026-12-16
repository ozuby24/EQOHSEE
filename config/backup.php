<?php

/*
 * Modul Backup Data (PASANG Update 73).
 *
 * Hampir semua yang boleh diubah administrator (jadwal, tujuan, retensi,
 * sandi arsip, penerima pemberitahuan) disimpan di basis data lewat layar
 * Administrasi > Sistem & Keamanan > Backup Data. Berkas ini hanya memuat
 * hal yang menyangkut server itu sendiri dan tidak pantas diubah dari
 * peramban: di mana arsip ditulis, berapa lama satu jalan boleh berjalan,
 * dan klien OAuth Google Drive.
 */
return [

    // Folder kerja arsip. Diawali "backup-" supaya tercakup aturan
    // /storage/backup-* di .gitignore dan tidak pernah di bawah akar web.
    'folder' => env('BACKUP_FOLDER', storage_path('backup-data')),

    // Bagian dari storage yang ikut dicadangkan, relatif terhadap storage/app.
    'sumber_berkas' => [
        'private' => storage_path('app/private'),
        'public'  => storage_path('app/public'),
    ],

    // Batas waktu satu jalan, detik. Lewat dari ini proses dihentikan.
    'batas_detik' => (int) env('BACKUP_BATAS_DETIK', 7200),

    // Rasio ruang kosong minimum terhadap perkiraan ukuran arsip.
    'rasio_ruang' => 1.5,

    // Ukuran potongan unggah bertahap (Google Drive mensyaratkan kelipatan 256 KiB).
    'potongan_byte' => 8 * 1024 * 1024,

    // rclone, pengirim ke tujuan Server lain (SFTP). Kosongkan untuk mencarinya di PATH.
    'rclone' => env('BACKUP_RCLONE', 'rclone'),

    // Program dump basis data. Kosongkan untuk mencarinya di PATH.
    'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),
    'mysql'     => env('BACKUP_MYSQL', 'mysql'),
    'pg_dump'   => env('BACKUP_PG_DUMP', 'pg_dump'),
    'pg_restore'=> env('BACKUP_PG_RESTORE', 'pg_restore'),

    /*
     * Klien OAuth Google Drive. Sengaja TERPISAH dari GOOGLE_CLIENT_ID
     * untuk login: izin Drive tidak boleh ikut diminta setiap kali orang
     * masuk dengan Google. Boleh di proyek Google Cloud yang sama.
     *
     * Layar persetujuan OAuth WAJIB berstatus "In production". Pada status
     * "Testing", Google menerbitkan refresh token yang kedaluwarsa dalam
     * 7 hari dan backup ke Drive berhenti sendiri sesudah seminggu.
     */
    'google' => [
        'client_id'     => env('GOOGLE_DRIVE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
        'scope'         => 'https://www.googleapis.com/auth/drive.file',
    ],
];
