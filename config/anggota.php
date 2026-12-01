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

    /* Uji coba workspace baru (PASANG Update 35): Silver 7 hari — satu audit
       (1 IUJP), isi Tahap I dan cetak Berita Acara Tahap I; selebihnya
       terbuka sesudah membayar (App\Support\Anggota\BatasUjiCoba). */
    'uji_coba_paket'     => strtoupper((string) env('ANGGOTA_UJI_COBA_PAKET', 'SILVER')),
    'uji_coba_hari'      => (int) env('ANGGOTA_UJI_COBA_HARI', 7),

    /* Gerbang pembayaran SIMULASI (Update 35): uji alur QRIS otomatis →
       lunas → akses tanpa uang. Hanya admin dan akun penguji (surel di
       Monetisasi → Pengaturan, cadangannya ANGGOTA_PENGUJI_BAYAR).

       MATI di produksi kecuali dinyalakan tegas lewat ANGGOTA_SIMULASI_BAYAR.
       Ia tidak pernah menjadi gerbang pelanggan (Gerbang::untuk tidak
       memulangkannya) dan pelunasannya sudah terkunci Simulasi::boleh pada
       admin/penguji — jadi ini bukan menambal lubang, melainkan bawaan yang
       gagal-aman untuk alat yang menyentuh uang: di server sungguhan ia harus
       dinyalakan dengan sengaja, bukan diam-diam menyala karena lupa dimatikan.
       Di lokal dan staging tetap otomatis nyala supaya uji alur tidak repot. */
    'simulasi_bayar'     => (bool) env(
        'ANGGOTA_SIMULASI_BAYAR',
        env('APP_ENV', 'production') !== 'production',
    ),
    'penguji_bayar'      => (string) env('ANGGOTA_PENGUJI_BAYAR', ''),
    'tenggang_hari'      => (int) env('ANGGOTA_TENGGANG_HARI', 7),
    'terbatas_hari'      => (int) env('ANGGOTA_TERBATAS_HARI', 30),
    'tagih_sebelum_hari' => (int) env('ANGGOTA_TAGIH_SEBELUM_HARI', 14),

    /* Penawaran lanjut (PASANG Update 33): uji coba yang berakhir tanpa
       pembayaran menerbitkan kupon personal — diskon sekian persen untuk
       pembayaran pertama, berlaku sekian hari. Hanya untuk yang TIDAK
       membayar; yang membayar sebelum uji coba habis membayar penuh.
       0 pada salah satunya = mati. */
    'lanjut_persen' => (int) env('ANGGOTA_LANJUT_PERSEN', 25),
    'lanjut_hari'   => (int) env('ANGGOTA_LANJUT_HARI', 7),

    /* Modul audit pilihan tidak dapat diganti sebelum sekian hari — mencegah
       berganti modul tiap minggu untuk memakai semuanya dengan satu kuota. */
    'kunci_modul_hari' => (int) env('ANGGOTA_KUNCI_MODUL_HARI', 30),

    /* Belum PKP: tanpa PPN [A-07]. Persennya disalin ke tagihan seperti harga. */
    'ppn_aktif'  => (bool) env('ANGGOTA_PPN_AKTIF', false),
    'ppn_persen' => (float) env('ANGGOTA_PPN_PERSEN', 11),

    /* manual (QRIS/transfer + verifikasi admin — perilaku hari ini) | midtrans | xendit.
       Dapat juga dipilih admin di Monetization Center → Pembayaran (menang atas .env). */
    'gerbang' => in_array(env('ANGGOTA_GERBANG', 'manual'), ['manual', 'midtrans', 'xendit'], true)
        ? env('ANGGOTA_GERBANG', 'manual') : 'manual',

    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'produksi'   => (bool) env('MIDTRANS_PRODUKSI', false),
    ],

    'xendit' => [
        'secret_key'     => env('XENDIT_SECRET_KEY'),
        'callback_token' => env('XENDIT_CALLBACK_TOKEN'),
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

        /* Google AdSense (PASANG Update 29) — App\Support\Iklan\Jaringan.
           Admin dapat mengganti semuanya di Monetisasi → Pengaturan; isian
           di sana menang atas .env.

           `domain`: skrip hanya dimuat pada host ini (beserta subdomainnya).
           Kode penerbitnya milik eqohsee.id, dan AdSense hanya melayani situs
           yang terdaftar di akunnya — server dedicated pelanggan, yang
           memakai kode yang sama, tidak memuat skrip pihak ketiga apa pun
           untuk iklan yang memang tidak akan pernah tayang di sana. */
        'adsense' => [
            'aktif'  => (bool) env('ADSENSE_AKTIF', true),
            'client' => env('ADSENSE_CLIENT', 'ca-pub-6858235159169781'),
            /* Unit iklan (angka data-ad-slot) — PASANG Update 32. Kosong =
               bawaan unit yang dibuat di akun AdSense eqohsee.id
               (Jaringan::UNIT_BAWAAN); admin dapat menggantinya dan
               mematikan tiap jenis di Monetisasi → Pengaturan.
                 slot             display responsif — banner bawah halaman modul
                 slot_multipleks  multipleks (autorelaxed) — penutup bacaan & dasbor
                 slot_infeed      in-feed (fluid) — di sela daftar pengumuman & kursus
                 infeed_layout    data-ad-layout-key unit in-feed
                 slot_artikel     in-article (fluid) — di tengah isi pengumuman */
            'slot'            => env('ADSENSE_SLOT'),
            'slot_multipleks' => env('ADSENSE_SLOT_MULTIPLEKS'),
            'slot_infeed'     => env('ADSENSE_SLOT_INFEED'),
            'infeed_layout'   => env('ADSENSE_INFEED_LAYOUT'),
            'slot_artikel'    => env('ADSENSE_SLOT_ARTIKEL'),
            'domain' => env('ADSENSE_DOMAIN', 'eqohsee.id'),
            /* Halaman depan untuk pengunjung yang belum masuk. */
            'publik' => (bool) env('ADSENSE_PUBLIK', true),
            /* Hanya iklan non-personalisasi (tanpa kuki iklan berbasis minat). */
            'npa'    => (bool) env('ADSENSE_NPA', false),
        ],

        /* Monetag Direct Link — item bersponsor berlabel yang dibuka atas
           klik pengguna sendiri (bukan pop-under: itu dilarang AdSense
           pada halaman yang sama). Kosong = mati. */
        'monetag' => [
            'aktif'  => (bool) env('MONETAG_AKTIF', true),
            'tautan' => env('MONETAG_TAUTAN'),
        ],
    ],
];
