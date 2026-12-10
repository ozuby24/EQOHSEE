/**
 * Bantuan layar penawaran harga: format, tanggal, dan pratinjau hitung.
 *
 * ── PRATINJAU BUKAN SUMBER ANGKA ──
 *
 * Formulir menghitung jumlahnya sendiri supaya penjual melihat hasilnya
 * sebelum menyimpan. Yang tersimpan dan tercetak tetap hasil
 * Penawaran::hitungUlang() di server; angka dari layar tidak pernah
 * dikirim. Karena itu aturan di sini harus sama dengan aturan di server,
 * termasuk pembulatannya (basis poin, dibulatkan ke rupiah terdekat).
 * Uji PenawaranPratinjauTest menjalankan berkas ini lewat node dan
 * membandingkannya dengan server.
 *
 * Perkalian harga bertingkat dan harga server TIDAK ditulis ulang di sini:
 * dipakai dari hargaBertingkat.ts, satu-satunya salinan sisi layar.
 */
import { blokPemeliharaan, hargaServer, subtotalBertingkat, subtotalServer } from './hargaBertingkat';

/* ─────────────────────────── format ─────────────────────────── */

/** Rp dan angkanya tidak boleh terpisah di ujung baris, maka spasi tak-putus. */
export function rupiah(n: number | null | undefined): string {
  return 'Rp ' + Math.round(Number(n || 0)).toLocaleString('id-ID');
}

function bagian(iso: string): [number, number, number] {
  const [t, b, h] = iso.slice(0, 10).split('-').map(Number);

  return [t, b, h];
}

/** 2026-12-10 menjadi 10 Des 2026. Kosong menjadi teks kosong, bukan "Invalid Date". */
export function tglPendek(iso: string | null | undefined): string {
  if (!iso) return '';
  const [t, b, h] = bagian(iso);

  return new Date(Date.UTC(t, b - 1, h)).toLocaleDateString('id-ID',
    { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
}

/** 2026-12-10 menjadi 10 Desember 2026. */
export function tglPanjang(iso: string | null | undefined): string {
  if (!iso) return '';
  const [t, b, h] = bagian(iso);

  return new Date(Date.UTC(t, b - 1, h)).toLocaleDateString('id-ID',
    { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
}

/** Saat dan tanggal dari stempel waktu ISO, menurut zona tampilan aplikasi. */
export function tglJam(iso: string | null | undefined): string {
  if (!iso) return '';

  return new Date(iso).toLocaleString('id-ID', {
    day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit',
    timeZone: 'Asia/Makassar',
  }).replace(/\./g, ':') + ' WITA';
}

/** Tanggal hari ini menurut WITA, sama dengan Waktu::kini() di server. */
export function hariIni(): string {
  return new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Makassar', year: 'numeric', month: '2-digit', day: '2-digit',
  }).format(new Date());
}

/** Selisih tanggal kalender: positif bila `iso` masih di depan `dari`. */
export function selisihHari(iso: string, dari: string = hariIni()): number {
  const [t1, b1, h1] = bagian(iso);
  const [t2, b2, h2] = bagian(dari);

  return Math.round((Date.UTC(t1, b1 - 1, h1) - Date.UTC(t2, b2 - 1, h2)) / 86_400_000);
}

/** Kalimat sisa masa berlaku, atau teks kosong bila tanggalnya tidak ada. */
export function sisaBerlaku(iso: string | null | undefined): string {
  if (!iso) return '';
  const s = selisihHari(iso);

  if (s === 0) return 'berakhir hari ini';
  if (s === 1) return 'berakhir besok';

  return s > 0 ? `${s} hari lagi` : `lewat ${-s} hari`;
}

/** Nomor telepon mentah (628121440...) menjadi +62 812-1440-7991. Selain itu dikembalikan apa adanya. */
export function telepon(mentah: string | null | undefined): string {
  const d = String(mentah ?? '').replace(/\D/g, '');

  if (!/^62\d{9,12}$/.test(d)) return String(mentah ?? '');

  const sisa = d.slice(2);

  return `+62 ${sisa.slice(0, 3)}-${sisa.slice(3, 7)}-${sisa.slice(7)}`;
}

/* ─────────────────────────── status ─────────────────────────── */

export type StatusPenawaran = 'draf' | 'terkirim' | 'disetujui' | 'ditolak' | 'kedaluwarsa';

/** Tombol pindah status: kata kerjanya, bukan nama statusnya. */
export const TINDAKAN_STATUS: Record<string, string> = {
  terkirim: 'Tandai sudah dikirim',
  disetujui: 'Tandai disetujui pembeli',
  ditolak: 'Tandai ditolak pembeli',
  draf: 'Tarik kembali ke draf',
};

/* ─────────────────────────── pratinjau hitung ─────────────────────────── */

export interface AturanServer {
  cpuDasar: number; cpuMaks: number; ramDasar: number; ramMaks: number;
  hargaCpu: number; hargaRam: number;
}

export type Kelompok = 'website' | 'aplikasi' | 'layanan' | 'langganan' | 'tambahan';

export const KELOMPOK: { kunci: Kelompok; nama: string }[] = [
  { kunci: 'website', nama: 'Paket website' },
  { kunci: 'aplikasi', nama: 'Modul aplikasi' },
  { kunci: 'layanan', nama: 'Layanan' },
  { kunci: 'langganan', nama: 'Langganan anggota' },
  { kunci: 'tambahan', nama: 'Tambahan' },
];

export interface ProdukKatalog {
  id: number;
  nama: string;
  keterangan: string | null;
  harga: number;
  harga_tambahan: number | null;
  aturan: AturanServer | null;
  masa: string;
  kelompok: Kelompok;
}

export interface Pemeliharaan { nama: string; harga: number; modulPerBlok: number }

export interface Baris {
  /** Kunci sisi layar untuk daftar; tidak pernah dikirim. */
  kunci: number;
  produk_id: number | null;
  kelompok: Kelompok | null;
  /** Baris katalog: penimpa nama (kosong = nama katalog). Baris sendiri: nama wajib. */
  nama: string;
  keterangan: string;
  jumlah: number;
  /** Penimpa harga satuan. null = ikut daftar harga. */
  harga: number | null;
  cpu: number;
  ram: number;
  masa_bulan: number;
  /** Nama yang tersimpan di surat (halaman ubah), untuk baris yang produknya sudah tidak dijual. */
  label?: string;
  tersedia?: boolean;
}

function bataskanJumlah(n: number): number {
  return Math.max(1, Math.min(999, Math.floor(Number(n) || 1)));
}

/** Padanan intdiv(x * bp + 5000, 10000) di server, aman untuk angka besar. */
export function bagiBp(nilai: number, bp: number): number {
  const x = BigInt(Math.max(0, Math.trunc(nilai))) * BigInt(Math.max(0, Math.trunc(bp)));

  return Number((x + BigInt(5000)) / BigInt(10000));
}

/** Persen (boleh pecahan) menjadi basis poin, dibulatkan seperti round() di PHP. */
export function persenKeBp(persen: number | string | null | undefined): number {
  const n = Number(persen);

  return Number.isFinite(n) && n > 0 ? Math.round(n * 100) : 0;
}

/** Harga satu satuan menurut aturan yang berlaku untuk baris itu, atau null bila belum dapat dihitung. */
export function satuanBaris(b: Baris, p: ProdukKatalog | undefined): number | null {
  if (b.produk_id === null) return b.harga;
  if (!p) return null;
  if (b.harga !== null) return b.harga;
  if (p.aturan) return hargaServer(p.harga, p.aturan.hargaCpu, p.aturan.hargaRam, b.cpu, b.ram);

  return p.harga;
}

/** Subtotal satu baris. null bila baris belum lengkap atau produknya tidak dijual lagi. */
export function subtotalBaris(b: Baris, p: ProdukKatalog | undefined): number | null {
  const jumlah = bataskanJumlah(b.jumlah);

  if (b.produk_id === null) return b.harga === null ? null : b.harga * jumlah;
  if (!p) return null;
  if (b.harga !== null) return b.harga * jumlah;
  if (p.aturan) return subtotalServer(p.harga, p.aturan.hargaCpu, p.aturan.hargaRam, b.cpu, b.ram, jumlah);

  return subtotalBertingkat(p.harga, p.harga_tambahan, jumlah);
}

export interface Otomatis { nama: string; jumlah: number; harga: number; subtotal: number; modul: number }

export interface Pratinjau {
  subtotalBaris: (number | null)[];
  otomatis: Otomatis | null;
  modul: number;
  subtotal: number;
  diskon: number;
  dpp: number;
  ppn: number;
  total: number;
  /** Baris yang belum dapat dihitung (harga kosong, produk hilang). */
  belumLengkap: number;
}

export interface MasukanPratinjau {
  baris: Baris[];
  katalog: Map<number, ProdukKatalog>;
  pemeliharaan: Pemeliharaan | null;
  modulPaket: number;
  sertakanPemeliharaan: boolean;
  diskonJenis: 'persen' | 'nominal';
  diskonPersen: number | string;
  diskonNominal: number | string;
  ppnPersen: number | string;
}

export function hitungPratinjau(m: MasukanPratinjau): Pratinjau {
  let website = 0;
  let aplikasi = 0;
  let belumLengkap = 0;
  let subtotal = 0;

  const perBaris = m.baris.map((b) => {
    const p = b.produk_id === null ? undefined : m.katalog.get(b.produk_id);
    const s = subtotalBaris(b, p);

    if (s === null) { belumLengkap++; return null; }

    subtotal += s;
    if (p?.kelompok === 'website') website += bataskanJumlah(b.jumlah);
    if (p?.kelompok === 'aplikasi') aplikasi += bataskanJumlah(b.jumlah);

    return s;
  });

  /* Sama dengan PenawaranHarga::tambahPemeliharaan: paket website membawa
     seluruh modulnya, aplikasi satuan satu modul per butir. */
  const modul = website > 0 ? website * m.modulPaket : aplikasi;
  let otomatis: Otomatis | null = null;

  if (m.sertakanPemeliharaan && m.pemeliharaan) {
    const blok = blokPemeliharaan(modul, m.pemeliharaan.modulPerBlok);

    if (blok >= 1) {
      otomatis = {
        nama: `${m.pemeliharaan.nama} (${modul} modul)`, jumlah: blok,
        harga: m.pemeliharaan.harga, subtotal: m.pemeliharaan.harga * blok, modul,
      };
      subtotal += otomatis.subtotal;
    }
  }

  const mentah = m.diskonJenis === 'nominal'
    ? Math.max(0, Math.floor(Number(m.diskonNominal) || 0))
    : bagiBp(subtotal, persenKeBp(m.diskonPersen));
  const diskon = Math.min(subtotal, mentah);
  const dpp = subtotal - diskon;
  const ppn = bagiBp(dpp, persenKeBp(m.ppnPersen));

  return { subtotalBaris: perBaris, otomatis, modul, subtotal, diskon, dpp, ppn, total: dpp + ppn, belumLengkap };
}

/** Jumlah persen termin dalam basis poin. Sah hanya bila tepat 10000. */
export function jumlahTerminBp(termin: { persen: number | string }[]): number {
  return termin.reduce((j, t) => j + persenKeBp(t.persen), 0);
}

/**
 * Nominal tiap termin. Padanan Penawaran::terminRinci(): sisa pembulatan
 * jatuh pada termin TERAKHIR, supaya jumlahnya selalu tepat sama dengan total.
 */
export function rincianTermin(
  total: number,
  termin: { label: string; persen: number | string }[],
): { label: string; persen: number; nominal: number }[] {
  let terpakai = 0;

  return termin.map((t, i) => {
    const bp = persenKeBp(t.persen);
    const nominal = i === termin.length - 1 ? total - terpakai : bagiBp(total, bp);
    terpakai += nominal;

    return { label: t.label, persen: bp / 100, nominal };
  });
}
