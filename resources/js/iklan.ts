/**
 * Unit Google AdSense di halaman Vue (PASANG Update 29, diperluas Update 32).
 *
 * Server yang memutuskan siapa dan di mana iklan boleh tampil
 * (App\Support\Iklan\Jaringan, prop bersama `iklanJaringan`). Modul ini
 * hanya menyimpan yang dibagi komponen-komponen unitnya.
 */
import { reactive } from 'vue';

/** Jenis unit — kunci Jaringan::UNIT. */
export type JenisUnitAdsense = 'tampilan' | 'multipleks' | 'infeed' | 'artikel';

/* Cermin Jaringan::KOMPONEN_TANPA_IKLAN — layar yang dirender di alamat
   modul tetapi bukan isi modul (Terkunci) tetap bersih. */
export const KOMPONEN_TANPA_IKLAN = ['Print/', 'Auth/', 'Hak/', 'Harga/', 'Pembelian/', 'Langganan/', 'Workspace/', 'Admin/', 'Error'];

/**
 * Unit yang dipasang halaman sendiri. Halaman yang menutup isinya dengan
 * unit multipleks mendaftar di sini, dan banner display di bawah tata
 * letak mengalah: dua unit bertumpuk di akhir halaman hanya menambah
 * kepadatan iklan — hal yang dinilai AdSense — bukan pendapatan.
 */
export const iklanHalaman = reactive({ penutup: 0 });

/**
 * Skrip AdSense dimuat dokumen ini? Dokumen untuk akun tanpa iklan memakai
 * CSP ketat, dan memaksakan skripnya dari halaman hanya akan ditolak
 * peramban. Diperiksa sinkron supaya halaman dapat mendaftarkan unit
 * penutupnya sebelum banner tata letak sempat meminta iklan.
 */
export function skripAdsenseAda(): boolean {
  return typeof document !== 'undefined'
    && !!document.querySelector('script[src*="pagead2.googlesyndication.com/pagead/js/adsbygoogle.js"]');
}
