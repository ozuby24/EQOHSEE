/**
 * Susunan tanda tangan dan stempel di dokumen cetak EQOHSEE: surat penawaran
 * dan faktur.
 *
 * ── SATU SUMBER ANGKA ──
 *
 * TandaTangan.vue menggambar blok ini, sedangkan halaman yang memakainya
 * memperkirakan tinggi bloknya untuk pembagi halaman (halamanCetak.ts).
 * Angka yang ditulis di dua tempat suatu hari berbeda, dan isi lembar
 * terpotong tanpa galat. Maka tingginya dihitung di sini.
 *
 * ── DUA KEADAAN ──
 *
 * `otomatis`: stempel berlogo EQOHSEE dan tanda tangan Eqohsee dibubuhkan di
 * atas garis tanpa tangan manusia. Bukan otomatis: hanya ruang kosong untuk
 * tanda tangan basah, seperti sebelum ada stempel.
 */

/** Tinggi satu baris teks di lembar cetak (mm); sama dengan line-height `.cx-lembar`. */
export const BARIS_TTD = 5.4;

/** Ruang di atas garis untuk tanda tangan basah, tanpa stempel (mm). */
export const RUANG_BASAH = 15;

/**
 * Ruang di atas garis untuk stempel dan tanda tangan otomatis (mm), bila baris
 * nama penjual di atasnya tetap dicetak. Garis tengah stempel sama dengan ruang
 * yang dipakai (lihat `ruangPenandatangan`).
 */
export const RUANG_OTOMATIS = 28;

/** Lebar garis tanda tangan (mm). */
export const LEBAR_TTD = 70;

/** Garis tanda tangan (0,3) dan jarak teks di bawahnya (1,2), dalam mm. */
export const GARIS_TTD = 0.3 + 1.2;

export interface Penandatangan {
  nama: string | null;
  jabatan: string | null;
  /** Bubuhkan stempel dan tanda tangan Eqohsee, bukan ruang kosong. */
  otomatis: boolean;
}

/**
 * "EQOHSEE" di atas tanda tangan bernama "Eqohsee" hanya mengulang. Halaman
 * yang mencetak nama organisasi di atas tanda tangan melewatinya bila nama
 * penandatangan sama dengan organisasinya.
 */
export function mengulangOrganisasi(nama: string | null, organisasi: string): boolean {
  const rapi = (s: string) => s.trim().toLocaleLowerCase('id');

  return !!nama && rapi(nama) === rapi(organisasi);
}

/**
 * Tinggi ruang di atas garis penandatangan (mm).
 *
 * Bila baris organisasi dilewati, tingginya (satu baris) ditambahkan ke ruang
 * ini, supaya garis kolom di sebelahnya yang masih memakai baris itu tetap
 * sejajar dan stempel mendapat tempat yang lebih lega.
 */
export function ruangPenandatangan(otomatis: boolean, barisOrganisasi: boolean): number {
  if (!otomatis) return RUANG_BASAH;

  return RUANG_OTOMATIS + (barisOrganisasi ? 0 : BARIS_TTD);
}

export interface SusunanPenutup {
  /** Cetak nama penjual di atas tanda tangan penjual. */
  barisPenjual: boolean;
  /** Ruang di atas garis kolom penjual (mm). */
  ruangKiri: number;
  /** Ruang di atas garis kolom pembeli (mm). */
  ruangKanan: number;
}

/**
 * Dua kolom penutup surat penawaran: penjual di kiri, persetujuan pembeli di
 * kanan. Kolom pembeli selalu mencetak baris nama organisasinya, jadi ruang di
 * kedua kolom dipilih supaya garis tanda tangannya jatuh setinggi yang sama:
 *
 *   kiri   BARIS + (baris penjual ? BARIS : 0) + ruangKiri
 *   kanan  BARIS + BARIS + ruangKanan
 */
export function susunanPenutup(t: Penandatangan, organisasi: string): SusunanPenutup {
  const barisPenjual = !(t.otomatis && mengulangOrganisasi(t.nama, organisasi));

  return {
    barisPenjual,
    ruangKiri: ruangPenandatangan(t.otomatis, barisPenjual),
    ruangKanan: t.otomatis ? RUANG_OTOMATIS : RUANG_BASAH,
  };
}
