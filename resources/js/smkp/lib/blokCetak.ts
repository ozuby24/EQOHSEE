/**
 * Blok penyusun berkas cetak panjang (Berita Acara Tahap I, Laporan Audit).
 * Isi disusun sebagai urutan blok (judul, paragraf, daftar, tabel, gambar,
 * tanda tangan) yang diukur di peramban lalu dibagi ke lembar A4 — tabel panjang
 * berlanjut ke lembar berikutnya dengan kepala tabel diulang.
 */

/** Potongan teks; isian pengguna selalu teks polos, gaya hanya untuk teks baku. */
export type Ruas = string | { t: string; b?: boolean; i?: boolean; s?: boolean };
export type Isi = Ruas[];

/** `rata` = isi sel rata kiri-kanan (uraian panjang). */
export interface Kolom { judul?: Isi; lebar: string; tengah?: boolean; rata?: boolean }

export type BlokCetak =
  | { k: 'judul'; tingkat: 0 | 1 | 2 | 3; nomor?: string; isi: Isi }
  /** `label`: baris judul kecil ("Elemen I", "Kategori Mayor") tanpa inden baris pertama (Laporan KaIT 2025). */
  | { k: 'teks'; isi: Isi; inden?: 0 | 1 | 2; lekat?: boolean; label?: boolean }
  /** `awalan` menomori butir sebagai "3.1.", "3.2.", … (gaya '1.'). */
  | { k: 'daftar'; gaya: '1)' | '1.' | '•'; butir: Array<{ isi: Isi; anak?: Isi[] }>; inden?: 0 | 1 | 2; lekat?: boolean; awalan?: string }
  | { k: 'rincian'; baris: Array<[string, Isi]>; tanpaTitik?: boolean }
  /** Baris bersel tunggal dicetak sebagai judul kelompok selebar tabel. */
  | { k: 'tabel'; kolom: Kolom[]; baris: Isi[][]; kepala: boolean }
  /**
   * Tempat tanda tangan; isinya diberikan halaman lewat slot, dibedakan `id`.
   * `tata` untuk Word: 'daftar' (No · Fungsi · Nama · Tanda Tangan, bawaan)
   * atau 'blok' (sebutan pihak, lalu (Nama) · (Tanda Tangan) · (Tanggal)),
   * atau 'baris' (Laporan KaIT 2025, tanpa garis: "1. Lead Auditor : Nama
   * Tanda Tangan : …"; `nomor` = nomor urut di depan);
   * `garis` = sebutan pihak bergaris bawah.
   */
  | { k: 'ttd'; id?: string; tata?: 'daftar' | 'blok' | 'baris'; garis?: boolean; nomor?: boolean }
  /**
   * Gambar laporan (bisnis proses, struktur organisasi, struktur KKP):
   * selebar isi dengan perbandingan sisi asli, tinggi paling besar 175 mm.
   * `lebar`/`tinggi` = ukuran asli (px) agar tingginya diketahui sebelum
   * gambarnya termuat.
   */
  | { k: 'gambar'; src: string; lebar: number; tinggi: number; alt: string };

/** Istilah asing pada teks baku formulir resmi yang dicetak miring. */
const ASING = /(Absence Severity Rate|Morbidity Frequency Rate|Frequency Rate|Severity Rate|absence severity rate|morbidity frequency rate|frequency rate|severity rate|Mandays|Near Miss|Property Damage|Trend|Risk of Present|Risk of Future|Key Leading Indicator|Physical Availability|Mechanical Availability|Sampling|critical point|lesson learned)/;

/** Teks baku → ruas dengan istilah asing dimiringkan. */
export function miring(teks: string, tebal = false): Isi {
    return teks.split(ASING).filter((x) => x !== '').map((x) => (ASING.test(x) ? { t: x, i: true, b: tebal } : tebal ? { t: x, b: true } : x));
}

export const B = (t: string): Ruas => ({ t, b: true });

/** Panjang teks isi (jumlah huruf seluruh ruas) — sama dengan panjang teks yang dirender. */
export const panjangIsi = (isi: Isi): number => isi.reduce((n, r) => n + (typeof r === 'string' ? r : r.t).length, 0);

/**
 * Potongan isi pada huruf [mulai, akhir) dengan gaya tiap ruas tetap — untuk
 * paragraf, butir, atau sel yang terbelah antarlembar. Spasi (dan pindah
 * baris) di tepi potongan dibuang: lanjutan mulai di awal baris.
 */
function potongMentah(isi: Isi, mulai: number, akhir: number): Isi {
    const out: Isi = [];
    let pos = 0;
    for (const r of isi) {
        const t = typeof r === 'string' ? r : r.t;
        const a = Math.max(mulai, pos), b = Math.min(akhir, pos + t.length);
        if (b > a) {
            const s = t.slice(a - pos, b - pos);
            out.push(typeof r === 'string' ? s : { ...r, t: s });
        }
        pos += t.length;
    }
    return out;
}

export function irisIsi(isi: Isi, mulai = 0, akhir = Infinity): Isi {
    const out = potongMentah(isi, mulai, akhir);
    const pos = panjangIsi(isi);
    const teks = (r: Ruas) => (typeof r === 'string' ? r : r.t);
    const ganti = (r: Ruas, t: string): Ruas => (typeof r === 'string' ? t : { ...r, t });
    if (mulai > 0) {
        while (out.length && !teks(out[0]).replace(/^\s+/, '')) out.shift();
        if (out.length) out[0] = ganti(out[0], teks(out[0]).replace(/^\s+/, ''));
    }
    if (akhir < pos) {
        while (out.length && !teks(out[out.length - 1]).replace(/\s+$/, '')) out.pop();
        if (out.length) out[out.length - 1] = ganti(out[out.length - 1], teks(out[out.length - 1]).replace(/\s+$/, ''));
    }
    return out;
}

/**
 * Isi dibelah di deretan pindah baris terakhirnya: [sebelum, sesudah]; null
 * bila tanpa pindah baris. Pindah baris lain dalam deretan itu tetap di awal
 * bagian sesudahnya (baris kosong tidak hilang). Dipakai baris terakhir
 * potongan yang diratakan: `text-align-last` juga meratakan setiap baris
 * sebelum pindah baris, maka hanya bagian sesudahnya yang diberi.
 */
export function belahAkhir(isi: Isi): [Isi, Isi] | null {
    const t = isi.map((r) => (typeof r === 'string' ? r : r.t)).join('');
    let k = t.lastIndexOf('\n');
    if (k < 0) return null;
    while (k > 0 && /\s/.test(t[k - 1])) {
        const j = t.lastIndexOf('\n', k - 1);
        if (j < 0 || t.slice(j + 1, k).trim()) break;
        k = j;
    }
    return [potongMentah(isi, 0, k), potongMentah(isi, k + 1, t.length)];
}
