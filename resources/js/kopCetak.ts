/**
 * Geometri kop dokumen cetak EQOHSEE (kwitansi, faktur, surat penawaran).
 *
 * ── SATU SUMBER TINGGI ──
 *
 * Kop dipasang sebagai tinggi pasti (mm), dan pembagi halaman
 * (halamanCetak.ts) menghitung sisa kertas dari angka yang sama. Kalau
 * komponen kop dan halaman yang memakainya masing-masing menulis tingginya,
 * salah satunya suatu hari berubah sendirian dan isi lembar terpotong.
 * Maka tinggi itu dihitung di sini, dari isi kop: dua dokumen, satu angka.
 *
 * Kontak yang kosong tidak digambar. Kop tanpa alamat lebih rendah dari kop
 * beralamat; selisihnya sudah ikut dihitung.
 */
import { jumlahBaris, atas } from './halamanCetak';
import { telepon } from './penawaran';

export interface KontakKop {
  situs?: string | null;
  email?: string | null;
  whatsapp?: string | null;
  alamat?: string | null;
}

export interface ButirKop {
  label: string;
  nilai: string;
}

/* ── ukuran (mm); sama dengan CSS di KopEqohsee.vue ── */

export const KOP = {
  /** Jarak dari tepi atas pita ke logo. */
  atas: 7,
  /** Baris atas: logo dan sebutan di kiri, jenis dokumen dan nomor di kanan. */
  barisAtas: 18.6,
  /** Dari baris atas ke garis tipis pemisah, dan dari garis ke kontak. */
  sebelumGaris: 3.4,
  sesudahGaris: 3,
  /** Satu butir kontak: label kecil di atas, nilai di bawahnya. */
  butir: 7.8,
  /** Jarak dari tepi bawah kontak ke tepi bawah pita. */
  bawah: 5,
  /** Baris alamat: jarak dari butir kontak, lalu tinggi tiap barisnya. */
  jarakAlamat: 1.8,
  barisAlamat: 4.4,
} as const;

/** Kop ringkas untuk halaman lanjutan: logo kecil, nomor, dan satu garis halus di atas kertas putih. */
export const TINGGI_KOP_RINGKAS = 14;

/** Sebutan di bawah logo, dari contoh surat yang diberikan pemilik. */
export const SEBUTAN_EQOHSEE = 'Platform terpadu keselamatan pertambangan';

/** Lebar baris alamat pada 8,5 pt di lebar isi 170 mm, dalam karakter, sesudah label "Kantor". */
const CPL_ALAMAT = 84;

/** Alamat dijadikan satu baris: kop punya tinggi pasti, baris baru di tengah alamat tidak punya tempat. */
export function alamatKop(k: KontakKop | null | undefined): string {
  return (k?.alamat ?? '').replace(/\s*\r?\n\s*/g, ', ').trim();
}

/** Kontak yang tercetak, berurutan. Yang kosong tidak ada. */
export function butirKop(k: KontakKop | null | undefined): ButirKop[] {
  const hasil: ButirKop[] = [];

  if (k?.situs) hasil.push({ label: 'Situs', nilai: k.situs });
  if (k?.email) hasil.push({ label: 'Surel', nilai: k.email });
  if (k?.whatsapp) hasil.push({ label: 'WhatsApp', nilai: telepon(k.whatsapp) });

  return hasil;
}

/** Tinggi pita kop halaman pertama, dalam mm. */
export function tinggiKopPenuh(k: KontakKop | null | undefined): number {
  const alamat = alamatKop(k);
  const butir = butirKop(k).length > 0;

  const kontak = butir ? KOP.sebelumGaris + 0.26 + KOP.sesudahGaris + KOP.butir : 0;
  const lokasi = alamat ? KOP.jarakAlamat + KOP.barisAlamat * Math.max(1, jumlahBaris(alamat, CPL_ALAMAT)) : 0;

  /* Tanpa butir kontak, alamat tetap diberi garis pemisahnya sendiri. */
  const garis = !butir && alamat ? KOP.sebelumGaris + 0.26 + KOP.sesudahGaris : 0;

  return atas(KOP.atas + KOP.barisAtas + kontak + garis + lokasi + KOP.bawah);
}

/** Baris kecil di kaki halaman bila pemilik tidak menulis catatan kaki sendiri. */
export function kakiKontak(k: KontakKop | null | undefined): string {
  return [k?.email, k?.whatsapp ? telepon(k.whatsapp) : null, k?.situs].filter(Boolean).join('   ·   ');
}
