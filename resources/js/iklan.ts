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

/**
 * Dokumen ini DOKUMEN BERIKLAN (Update 34)? Skripnya sudah ada, atau server
 * menandai CSP-nya longgar untuk iklan (<meta name="eq-iklan">) walau
 * skripnya belum tercetak — mis. dokumen dibuka di layar Terkunci. Dokumen
 * tanpa penanda memakai CSP ketat: memasang skripnya hanya akan ditolak
 * peramban. Server sendiri yang menukar dokumen itu dengan dokumen beriklan
 * (versi Inertia, HandleInertiaRequests::version).
 */
export function dokumenBeriklan(): boolean {
  return skripAdsenseAda()
    || (typeof document !== 'undefined' && !!document.querySelector('meta[name="eq-iklan"][content="adsense"]'));
}

/**
 * Pasang skrip AdSense sekali, tepat seperti yang dicetak server (async,
 * crossorigin, nonce CSP dokumen). Antrean `adsbygoogle` boleh diisi
 * sebelum skripnya selesai dimuat — AdSense memprosesnya begitu tiba.
 */
export function muatSkripAdsense(client: string, npa = false): void {
  if (typeof document === 'undefined' || skripAdsenseAda() || !dokumenBeriklan()) return;

  const w = window as unknown as { adsbygoogle?: unknown[] & { requestNonPersonalizedAds?: number } };
  w.adsbygoogle = w.adsbygoogle || ([] as unknown[]);
  if (npa) w.adsbygoogle.requestNonPersonalizedAds = 1;

  const s = document.createElement('script');
  s.async = true;
  s.crossOrigin = 'anonymous';
  s.src = 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' + encodeURIComponent(client);
  /* Nonce dibaca lewat properti, bukan atribut: peramban menyembunyikan
     nilai atribut nonce dari getAttribute (sama seperti pramuat Vite). */
  const meta = document.querySelector('meta[property="csp-nonce"]') as (HTMLElement & { nonce?: string }) | null;
  const nonce = meta?.nonce || meta?.getAttribute('nonce') || '';
  if (nonce) s.nonce = nonce;
  document.head.appendChild(s);
}

/** Hasil satu unit: terisi iklan, kosong (Google tidak mengisi), atau diblokir (skrip tidak pernah memproses unitnya). */
export type StatusUnitAdsense = 'terisi' | 'kosong' | 'diblokir';

/**
 * Laporkan hasil satu unit ke Monetization Center (Update 34) — satu kali
 * per unit yang terpasang. Tanpanya "iklan tidak muncul" tidak dapat
 * dibedakan: belum disetujui AdSense, tidak terisi, atau diblokir peramban.
 * sendBeacon membawa token CSRF dokumen sebagai isian formulir.
 */
export function laporUnitAdsense(jenis: JenisUnitAdsense, status: StatusUnitAdsense): void {
  if (typeof navigator === 'undefined' || typeof navigator.sendBeacon !== 'function') return;
  const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
  if (!token) return;

  const data = new FormData();
  data.append('_token', token);
  data.append('jenis', jenis);
  data.append('status', status);
  try {
    navigator.sendBeacon('/iklan/adsense/status', data);
  } catch {
    /* Diagnosis tidak boleh mengganggu halaman. */
  }
}
