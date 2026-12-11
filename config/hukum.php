<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Alamat surel pada halaman hukum
    |--------------------------------------------------------------------------
    |
    | Dipakai halaman kebijakan privasi sebagai alamat yang dituju permintaan
    | penghapusan data dan laporan dugaan kebocoran.
    |
    | Google Play menolak kebijakan privasi yang tidak memuat cara menghubungi
    | penerbitnya, dan alamat yang ditulis di sini akan dibaca orang luar —
    | jadi ia harus alamat yang memang dibaca seseorang, bukan alamat
    | no-reply.
    |
    | Disetel lewat HUKUM_SUREL pada .env supaya dapat berbeda antara server
    | uji dan server sungguhan tanpa menyunting berkas apa pun.
    |
    */

    'surel' => env('HUKUM_SUREL', 'privasi@eqohsee.id'),

    /*
    |--------------------------------------------------------------------------
    | Penyelenggara dan alamat (opsional)
    |--------------------------------------------------------------------------
    |
    | Nama badan atau perorangan penyelenggara situs, dan alamat suratnya.
    | Dicetak di halaman Tentang dan Hubungi kami BILA diisi, dan tidak
    | dicetak sama sekali bila kosong: nama yang dikarang lebih merugikan
    | daripada tidak ada nama.
    |
    | Pembaca dan peninjau situs lebih percaya pada penerbit yang dapat
    | disebut namanya. Isi keduanya di .env server begitu datanya pasti:
    |
    |   HUKUM_PENYELENGGARA="Nama badan atau pemilik"
    |   HUKUM_ALAMAT="Jalan, kota, provinsi"
    |
    */

    'penyelenggara' => trim((string) env('HUKUM_PENYELENGGARA', '')),
    'alamat'        => trim((string) env('HUKUM_ALAMAT', '')),

];
