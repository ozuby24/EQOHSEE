<?php

/*
 * Membership & monetisasi EQOHSEE (docs/monetisasi/FSD-Monetisasi-Membership.md).
 *
 * ── MODE ──
 *
 * dedicated (BAWAAN) — server pelanggan dedicated, dan seluruh pemasangan
 *   sebelum fitur ini ada. Semua modul terbuka persis seperti dulu: tidak
 *   ada paket, tidak ada iklan, tidak ada halaman harga Cloud. Deploy kode
 *   baru ke server lama tidak boleh mengunci satu modul pun.
 *
 *   FSD §1.3 semula membatasi modul menurut beli_lisensi "bila ada satu
 *   pun lisensi tercatat". Itu DIUBAH: server penjual (eqohsee.id) sendiri
 *   menyimpan lisensi hasil penjualan ke pelanggan dedicated, dan aturan
 *   itu akan mengunci seluruh perusahaannya — termasuk perusahaan demo —
 *   begitu kode ini terpasang. Pembatasan menurut lisensi kini hanya
 *   berlaku bila dinyalakan dengan sengaja (dedicated_lisensi).
 *
 * cloud — peladen bersama (SaaS). Hak dari langganan workspace; Bronze
 *   bagi yang tidak berlangganan; iklan pembuka modul untuk Bronze.
 */
return [
    'mode' => env('ANGGOTA_MODE', 'dedicated') === 'cloud' ? 'cloud' : 'dedicated',

    /* Mode dedicated: batasi modul menurut beli_lisensi perusahaan pengguna.
       Mati bawaannya — lihat catatan di atas. */
    'dedicated_lisensi' => (bool) env('ANGGOTA_DEDICATED_LISENSI', false),

    'uji_coba_hari'      => (int) env('ANGGOTA_UJI_COBA_HARI', 14),
    'tenggang_hari'      => (int) env('ANGGOTA_TENGGANG_HARI', 7),
    'terbatas_hari'      => (int) env('ANGGOTA_TERBATAS_HARI', 30),
    'tagih_sebelum_hari' => (int) env('ANGGOTA_TAGIH_SEBELUM_HARI', 14),

    /* Modul audit pilihan tidak dapat diganti sebelum sekian hari — mencegah
       berganti modul tiap minggu untuk memakai semuanya dengan satu kuota. */
    'kunci_modul_hari' => (int) env('ANGGOTA_KUNCI_MODUL_HARI', 30),

    /* Belum PKP: tanpa PPN [A-07]. Persennya disalin ke tagihan seperti harga. */
    'ppn_aktif'  => (bool) env('ANGGOTA_PPN_AKTIF', false),
    'ppn_persen' => (float) env('ANGGOTA_PPN_PERSEN', 11),

    /* manual (QRIS/transfer + verifikasi admin — perilaku hari ini) | midtrans */
    'gerbang' => in_array(env('ANGGOTA_GERBANG', 'manual'), ['manual', 'midtrans'], true)
        ? env('ANGGOTA_GERBANG', 'manual') : 'manual',

    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'produksi'   => (bool) env('MIDTRANS_PRODUKSI', false),
    ],

    /* Alamat penjualan untuk VVIP / pertanyaan paket di halaman harga.
       Kosong = alamat surel halaman hukum (HUKUM_SUREL). */
    'kontak' => env('ANGGOTA_KONTAK'),

    'iklan' => [
        /* Iklan layar penuh setiap Bronze masuk ke modul yang berbeda (K-16). */
        'pembuka_modul' => (bool) env('IKLAN_PEMBUKA_MODUL', true),
        'lewati_detik'  => max(0, (int) env('IKLAN_PEMBUKA_LEWATI_DETIK', 5)),
        'jeda_menit'    => max(0, (int) env('IKLAN_PEMBUKA_JEDA_MENIT', 0)),
        'kecuali_modul' => array_values(array_filter(array_map('trim',
            explode(',', (string) env('IKLAN_PEMBUKA_KECUALI_MODUL', 'pembelian,admin'))))),
        /* Kunci HMAC token beacon; kosong = turunan APP_KEY. */
        'hmac_kunci' => env('IKLAN_HMAC_KUNCI'),
    ],
];
