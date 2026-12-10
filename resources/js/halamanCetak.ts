/**
 * Pembagi halaman untuk dokumen cetak berlembar tetap (kwitansi, surat
 * penawaran).
 *
 * ── MENGAPA LEMBAR TETAP, BUKAN ALIRAN BIASA ──
 *
 * Dokumen ini punya kop selebar kertas dan nomor "Halaman 2 dari 4" di kaki.
 * Keduanya mustahil dengan aliran halaman bawaan peramban: margin @page
 * menolak kop sampai ke tepi kertas, dan peramban tidak tahu jumlah halaman
 * akhirnya. Maka setiap halaman digambar sebagai lembar A4 sendiri, dan
 * isinya dibagi di sini sebelum digambar.
 *
 * ── KEBERATANNYA, DAN PENANGKALNYA ──
 *
 * Pembagian memakai PERKIRAAN tinggi (mm), bukan ukuran yang diukur dari
 * layar. Perkiraan yang meleset membuat isi lembar terpotong. Tiga lapis
 * menahannya:
 *   1. kapasitas tiap lembar dikurangi ruang aman;
 *   2. teks diperkirakan dengan pembungkusan kata sungguhan (`jumlahBaris`),
 *      bukan panjang dibagi lebar;
 *   3. lembar yang tetap meluap diketahui komponennya dan dilaporkan ke
 *      layar sebelum dicetak (lihat Lembar.vue), bukan dibiarkan terpotong
 *      diam-diam di kertas.
 *
 * Berkas ini murni (tanpa Vue, tanpa DOM) supaya dapat diuji dari Node
 * (tests/Feature/HalamanCetakTest.php).
 */

export interface Blok<T = unknown> {
  /** Tinggi perkiraan dalam mm. */
  tinggi: number;
  /** Tidak boleh terpisah dari blok sesudahnya (mis. judul bagian dan butir pertamanya). */
  tahan?: boolean;
  /** Paksa halaman baru sebelum blok ini. */
  baru?: boolean;
  data: T;
}

export interface Aturan<T = unknown> {
  /** mm yang tersedia bagi isi lembar ke-n (mulai dari 0). */
  kapasitas: (n: number) => number;
  /** mm tambahan yang ikut sebuah lembar karena isinya, mis. kepala tabel yang diulang. */
  beban?: (isi: Blok<T>[]) => number;
}

/**
 * Bagi blok ke lembar secara berurutan, tanpa mengubah urutannya.
 *
 * Blok bertanda `tahan` dirantai dengan blok sesudahnya dan diperlakukan
 * sebagai satu kesatuan. Kesatuan yang lebih tinggi dari satu lembar tetap
 * ditempatkan sendirian: tidak ada yang lebih baik yang dapat dilakukan, dan
 * komponen lembar akan melaporkan luapannya.
 *
 * Selalu mengembalikan sedikitnya satu lembar. Lembar kosong tidak pernah
 * dikembalikan, kecuali satu-satunya.
 */
export function bagiHalaman<T>(blok: Blok<T>[], aturan: Aturan<T>): Blok<T>[][] {
  const rantai: Blok<T>[][] = [];
  let sedang: Blok<T>[] = [];

  for (const b of blok) {
    sedang.push(b);
    if (!b.tahan) {
      rantai.push(sedang);
      sedang = [];
    }
  }
  /* Blok terakhir bertanda `tahan` tanpa pasangan: tetap dipakai, tidak dibuang. */
  if (sedang.length) rantai.push(sedang);

  const tinggi = (isi: Blok<T>[]) => isi.reduce((jumlah, b) => jumlah + b.tinggi, 0);
  const muat = (isi: Blok<T>[], n: number) => tinggi(isi) + (aturan.beban?.(isi) ?? 0) <= aturan.kapasitas(n) + 1e-9;

  const halaman: Blok<T>[][] = [[]];

  for (const kesatuan of rantai) {
    const n = halaman.length - 1;
    const sekarang = halaman[n];

    if (kesatuan[0].baru && sekarang.length) {
      halaman.push([...kesatuan]);
    } else if (sekarang.length === 0 || muat([...sekarang, ...kesatuan], n)) {
      sekarang.push(...kesatuan);
    } else {
      halaman.push([...kesatuan]);
    }
  }

  const terisi = halaman.filter((h) => h.length > 0);

  return terisi.length ? terisi : [[]];
}

/* ─────────────────────────── perkiraan teks ─────────────────────────── */

/**
 * Jumlah baris yang dipakai `teks` pada kolom selebar `cpl` karakter,
 * dengan pembungkusan kata sungguhan: kata tidak dipotong di tengah, kata
 * yang lebih panjang dari baris dipecah. Setiap baris kosong dihitung satu
 * baris, karena ia menggambar sebuah baris kosong.
 */
export function jumlahBaris(teks: string | null | undefined, cpl: number): number {
  if (teks === null || teks === undefined || teks === '') return 0;

  let total = 0;

  for (const baris of String(teks).split(/\r?\n/)) {
    if (baris.trim() === '') {
      total += 1;
      continue;
    }

    let lebar = 0;
    let n = 1;

    /* Spasi tak-putus (U+00A0) bukan tempat memutus baris: "Rp 12.000.000"
       harus dihitung sebagai satu kata, seperti yang digambar peramban. */
    for (const kata of baris.split(/[^\S\u00A0]+/)) {
      if (kata === '') continue;

      if (lebar === 0) lebar = kata.length;
      else if (lebar + 1 + kata.length <= cpl) lebar += 1 + kata.length;
      else {
        n += 1;
        lebar = kata.length;
      }

      while (lebar > cpl) {
        n += 1;
        lebar -= cpl;
      }
    }

    total += n;
  }

  return total;
}

/** Bulatkan ke atas pada 0,1 mm: perkiraan yang membulat ke bawah adalah perkiraan yang meluap. */
export const atas = (mm: number): number => Math.ceil(mm * 10 - 1e-9) / 10;

/**
 * Rangkai "Rp" dengan nilainya, "×" dengan angka di kedua sisinya, dan angka
 * dengan satuannya memakai spasi tak-putus, supaya "Rp" tidak tertinggal di
 * ujung satu baris dan angkanya di awal baris berikutnya, dan "1 × Rp 3.000"
 * tidak terbelah di tengah. Hanya spasi dan tab yang diganti: baris baru
 * tetap baris baru.
 *
 * Teks yang dihitung `jumlahBaris` dan teks yang digambar harus melewati
 * fungsi ini bersama-sama, karena ia mengubah di mana kata dapat diputus.
 */
export function ikatSatuan(teks: string | null | undefined): string {
  if (teks === null || teks === undefined) return '';

  return String(teks)
    .replace(/\bRp[ \t]+(?=\d)/g, 'Rp\u00A0')
    .replace(/(\d)[ \t]+(?=×)/g, '$1\u00A0')
    .replace(/×[ \t]+/g, '×\u00A0')
    .replace(/(\d)[ \t]+(?=(?:vCPU|GB|MB|TB|hari|jam|bulan|tahun|modul|butir|pengguna|sesi|orang|kali)\b)/gi, '$1\u00A0');
}
