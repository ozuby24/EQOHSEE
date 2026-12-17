<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Perisai: karantina akun dan analisa asal akun (Update 88)
    |--------------------------------------------------------------------------
    |
    | lokasi — mencari negara, kota, dan penyedia jaringan alamat IP saat
    | superadmin membuka Analisa akun. Alamat IP dikirim ke ipinfo.io
    | (https); hasilnya ditembolok di perisai_lokasi_ip, jadi satu IP hanya
    | ditanyakan sekali. Tanpa token ipinfo.io membatasi sekitar seribu
    | pencarian sehari. PERISAI_LOKASI=false mematikannya; layar Analisa
    | tetap jalan tanpa kolom lokasi.
    |
    */

    'lokasi'       => (bool) env('PERISAI_LOKASI', true),
    'ipinfo_token' => env('PERISAI_IPINFO_TOKEN'),
    'jeda_detik'   => (int) env('PERISAI_JEDA', 4),
    'simpan_hari'  => (int) env('PERISAI_SIMPAN_LOKASI_HARI', 30),
    'maks_cari'    => (int) env('PERISAI_MAKS_CARI', 15),
];
