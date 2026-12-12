<?php

/*
 * Akun demo lewat tautan pendaftaran (PASANG Update 52).
 *
 * Admin membuat tautan acak di Admin → Akun Demo. Tautan berlaku sekian
 * jam dan sekali pakai; akun yang dibuat lewat tautan itu membuka semua
 * modul di perusahaan sandbox-nya sendiri selama sekian hari, lalu tidak
 * dapat masuk lagi. Sandbox-nya dibuang sekian hari sesudah berakhir
 * (`demo:rapikan`, tiap jam), data prospeknya tetap tersimpan.
 */
return [
    'tautan_jam'   => max(1, (int) env('DEMO_TAUTAN_JAM', 24)),
    'lama_hari'    => max(1, (int) env('DEMO_LAMA_HARI', 3)),
    'simpan_hari'  => max(0, (int) env('DEMO_SIMPAN_HARI', 14)),

    /* Muat data contoh ke sandbox supaya modulnya tidak kosong saat
       pertama dibuka. Dijalankan sesudah tanggapan terkirim. */
    'isi_contoh'   => (bool) env('DEMO_ISI_CONTOH', true),

    /* Batas yang tetap berlaku walau semua modul terbuka (mode Cloud):
       kredit asisten AI per bulan dan kursi pengguna (1 = tanpa undangan
       tim, supaya akun demo tidak dapat dipakai mengirim surel ke alamat
       sembarang). */
    'ai_kredit'    => (int) env('DEMO_AI_KREDIT', 20),
];
