/**
 * Garis kontur topografi EQOHSEE: medan ketinggian tambang terbuka yang
 * sama di halaman masuk, di kop kwitansi, dan di kop surat penawaran.
 *
 * Satu sumber supaya identitas visual tidak bercabang: motif di layar masuk
 * dan di dokumen cetak adalah gambar yang sama, bukan dua tiruan yang mirip.
 *
 * Koordinatnya untuk kanvas 1000 x 1000. Pemakainya memilih bagian yang
 * tampil lewat `viewBox`, sehingga satu medan yang sama dapat menjadi
 * latar lebar di kop atau bidang tegak di panel foto.
 *
 * `indeks` menandai garis kelipatan kelima, yang digambar lebih tebal
 * seperti garis indeks pada peta topografi.
 */
export interface GarisKontur {
  d: string;
  indeks: boolean;
}

export const KONTUR: GarisKontur[] = [
  { indeks: false, d: 'M0 778Q25 760 42 755Q58 750 75 751Q92 752 108 759Q124 767 139 779Q153 792 165 808Q176 825 185 846Q193 867 195 883Q197 900 195 912Q193 925 187 938Q180 950 171 958Q161 967 147 973Q133 979 117 982Q100 985 83 984Q67 984 48 979Q29 975 15 968L0 961' },
  { indeks: false, d: 'M0 719Q50 700 75 702Q100 703 124 714Q148 725 170 745Q192 765 214 799Q236 833 248 867Q260 900 261 917Q263 933 262 946Q260 958 250 979L239 1000' },
  { indeks: false, d: 'M0 676Q58 659 83 661Q108 663 133 674Q158 686 182 705Q205 725 232 759Q258 792 281 834Q303 875 312 908Q321 942 319 971L316 1000' },
  { indeks: false, d: 'M0 638Q50 624 79 625Q108 627 137 638Q166 650 191 670Q217 690 252 732Q288 775 317 821Q345 867 358 900Q370 933 372 967L373 1000' },
  { indeks: false, d: 'M0 570Q67 559 96 562Q125 565 154 576Q183 588 212 609Q242 631 296 690Q349 750 387 800Q424 850 440 888Q456 925 461 962L465 1000' },
  { indeks: false, d: 'M0 538Q75 529 108 534Q142 538 171 551Q200 563 229 585Q258 607 332 687Q406 767 434 804Q463 842 479 879Q496 917 500 938Q504 958 506 979L507 1000' },
  { indeks: false, d: 'M0 507Q75 500 112 505Q150 510 183 524Q217 538 246 561Q275 583 359 671Q444 758 471 792Q498 825 509 846Q521 867 528 888Q536 908 540 929Q544 950 546 975L547 1000' },
  { indeks: false, d: 'M0 476Q83 472 121 478Q158 483 192 496Q225 509 254 530Q283 551 384 651Q485 750 510 779Q535 808 547 829Q559 850 566 871Q574 892 580 917Q585 942 587 971L589 1000' },
  { indeks: false, d: 'M0 413Q117 419 157 426Q198 433 228 445Q258 457 288 478Q317 498 379 557Q442 617 508 669Q575 722 596 744Q617 767 630 788Q643 808 653 833Q664 858 671 888Q678 917 683 958L689 1000' },
  { indeks: false, d: 'M0 380Q183 399 208 405Q233 411 254 420Q275 428 304 448Q333 468 400 529Q467 591 546 645Q625 700 650 725Q674 750 692 779Q709 808 720 838Q731 867 749 933L766 1000' },
  { indeks: false, d: 'M0 345Q58 356 142 366Q225 375 250 382Q275 389 295 399Q314 408 336 425Q358 441 400 481Q442 521 467 541Q492 561 571 606Q650 652 678 672Q706 692 731 717Q756 742 794 791Q833 840 850 852Q867 865 879 868Q892 871 904 870Q917 869 958 852L1000 835' },
  { indeks: false, d: 'M0 306Q67 325 154 334Q242 342 275 351Q308 359 338 377Q367 394 417 442Q467 490 492 509Q517 528 546 544Q575 560 646 593Q716 625 779 662Q842 700 858 707Q875 714 896 718Q917 723 958 719L1000 715' },
  { indeks: false, d: 'M0 76Q17 36 29 18L42 0' },
  { indeks: false, d: 'M0 180Q15 208 27 221Q40 233 54 242Q69 250 89 256Q108 261 150 263Q192 264 258 255Q325 245 346 249Q367 253 388 270Q408 286 458 347Q508 408 528 425Q548 442 568 454Q589 467 623 482Q658 496 767 534Q875 571 908 578Q942 585 971 586L1000 587' },
  { indeks: false, d: 'M129 0Q92 24 77 41Q63 58 56 75Q48 92 46 112Q44 133 48 150Q53 167 64 181Q75 195 92 204Q108 213 129 216Q150 219 171 217Q192 215 213 207Q233 200 252 188Q270 175 282 158Q293 142 297 125Q300 108 296 88Q291 67 279 47Q267 27 250 13L233 0' },
  { indeks: false, d: 'M481 0Q448 108 446 129Q444 150 445 167Q446 183 452 208Q459 233 469 258Q479 283 493 308Q508 333 524 354Q541 375 573 400Q606 425 649 444Q692 463 792 495Q892 526 921 532Q950 537 975 538L1000 539' },
  { indeks: false, d: 'M533 0Q509 108 509 150Q508 192 512 212Q516 233 524 254Q531 275 540 293Q550 311 562 327Q575 344 605 368Q635 392 680 412Q725 432 808 457Q892 483 921 488Q950 493 975 495L1000 496' },
  { indeks: false, d: 'M572 0Q553 100 553 142Q553 183 563 221Q573 258 592 288Q610 317 639 339Q667 362 712 383Q758 403 829 424Q900 445 950 450L1000 456' },
  { indeks: false, d: 'M641 0Q626 75 626 112Q626 150 635 183Q644 217 660 242Q677 267 703 288Q729 308 769 326Q808 344 862 358Q917 372 958 375L1000 378' },
  { indeks: false, d: 'M675 0Q661 67 661 100Q660 133 668 162Q676 192 692 217Q709 242 733 261Q758 281 796 298Q833 314 879 325Q925 336 962 337L1000 338' },
  { indeks: false, d: 'M711 0Q696 67 697 96Q697 125 705 150Q713 175 727 196Q742 217 767 236Q792 254 825 268Q858 282 896 289Q933 297 967 296L1000 296' },
  { indeks: false, d: 'M752 0Q736 58 737 83Q737 108 744 129Q750 150 765 171Q780 192 802 208Q825 223 854 234Q883 245 912 249Q942 253 971 249L1000 246' },
  { indeks: true, d: 'M0 603Q58 590 88 593Q117 595 146 606Q175 618 202 638Q228 658 269 704Q310 750 347 804Q385 858 400 896Q415 933 419 967L422 1000' },
  { indeks: true, d: 'M0 445Q100 445 138 451Q175 457 208 471Q242 484 271 505Q300 525 358 582Q417 639 475 691Q533 742 554 767Q576 792 588 812Q600 833 609 858Q619 883 624 912Q630 942 632 971L635 1000' },
  { indeks: true, d: 'M0 258Q42 282 67 289Q92 296 121 299Q150 302 217 304Q283 305 308 310Q333 316 346 322Q358 328 373 339Q388 350 447 408Q506 467 540 489Q575 510 725 571Q875 631 904 637Q933 643 967 643L1000 643' },
  { indeks: true, d: 'M608 0Q590 92 590 129Q590 167 599 200Q608 233 626 262Q645 292 672 314Q700 336 742 355Q783 373 846 391Q908 408 954 413L1000 417' },
  { indeks: true, d: 'M807 0Q789 42 787 62Q785 83 791 104Q797 125 810 142Q822 158 842 171Q862 183 885 190Q908 196 933 195Q958 195 979 187L1000 178' },
];

/* ───────────────────────── bidang berlapis (teras) ─────────────────────────
 *
 * Garis kontur saja tampak seperti sketsa. Di antara dua garis yang
 * berurutan, peta topografi memberi tahu bahwa tanahnya turun: di tambang
 * terbuka bidang itu adalah jenjang (bench). `teras()` mengisi bidang di
 * antara tiap pasang garis yang bersebelahan, selang-seling, sehingga motif
 * yang sama menjadi permukaan berlapis dan bukan hanya coretan tipis.
 *
 * Bidangnya dibentuk dari data garis yang sama (satu sumber), bukan digambar
 * terpisah: kalau garisnya diubah, jenjangnya ikut berubah.
 *
 * Garis di kanvas ini terbagi tiga rumpun menurut tepi yang disentuhnya.
 * Pasangan hanya dibentuk di dalam satu rumpun, karena dua garis dari rumpun
 * berbeda tidak mengapit bidang yang utuh:
 *   A  mulai di tepi kiri, berakhir di tepi bawah
 *   B  mulai di tepi kiri, berakhir di tepi kanan
 *   C  mulai di tepi atas (x > 400), berakhir di tepi kanan
 * Di dalam rumpun, garis diurutkan dari yang terluar ke yang terdalam.
 */

type Titik = [number, number];

interface Ruas {
  perintah: 'Q' | 'L';
  dari: Titik;
  kendali?: Titik;
  ke: Titik;
}

interface GarisUrai {
  mulai: Titik;
  akhir: Titik;
  ruas: Ruas[];
}

/** Uraikan jalur berperintah M, Q, dan L (satu-satunya yang dipakai KONTUR). */
function urai(d: string): GarisUrai | null {
  const token = d.match(/[MQL]|-?\d+(?:\.\d+)?/g);
  if (!token || token[0] !== 'M') return null;

  const angka = (i: number): number => Number(token[i]);
  const mulai: Titik = [angka(1), angka(2)];
  const ruas: Ruas[] = [];

  let sekarang: Titik = mulai;
  let perintah: 'Q' | 'L' = 'L';
  let i = 3;

  while (i < token.length) {
    if (token[i] === 'Q' || token[i] === 'L') {
      perintah = token[i] as 'Q' | 'L';
      i += 1;
    }

    if (perintah === 'Q') {
      const ke: Titik = [angka(i + 2), angka(i + 3)];
      ruas.push({ perintah, dari: sekarang, kendali: [angka(i), angka(i + 1)], ke });
      sekarang = ke;
      i += 4;
    } else {
      const ke: Titik = [angka(i), angka(i + 1)];
      ruas.push({ perintah, dari: sekarang, ke });
      sekarang = ke;
      i += 2;
    }
  }

  return ruas.length ? { mulai, akhir: sekarang, ruas } : null;
}

const t = (p: Titik): string => `${p[0]} ${p[1]}`;

const maju = (g: GarisUrai): string =>
  g.ruas.map((r) => (r.perintah === 'Q' ? `Q${t(r.kendali as Titik)} ${t(r.ke)}` : `L${t(r.ke)}`)).join('');

const mundur = (g: GarisUrai): string =>
  [...g.ruas].reverse().map((r) => (r.perintah === 'Q' ? `Q${t(r.kendali as Titik)} ${t(r.dari)}` : `L${t(r.dari)}`)).join('');

/** Bidang tertutup di antara garis a dan b: ke depan menyusuri a, lompat ke ujung b, kembali menyusuri b. */
const bidang = (a: GarisUrai, b: GarisUrai): string => `M${t(a.mulai)}${maju(a)}L${t(b.akhir)}${mundur(b)}Z`;

let cacheTeras: string[] | null = null;

/** Jalur SVG bidang jenjang, siap digambar sebagai isian rata. Dihitung sekali, saat pertama dipakai. */
export function teras(): string[] {
  if (cacheTeras) return cacheTeras;

  const garis = KONTUR.map((k) => urai(k.d)).filter((g): g is GarisUrai => g !== null);

  const rumpun = {
    a: garis.filter((g) => g.mulai[0] === 0 && g.akhir[1] === 1000).sort((p, q) => q.mulai[1] - p.mulai[1]),
    b: garis.filter((g) => g.mulai[0] === 0 && g.akhir[0] === 1000).sort((p, q) => q.mulai[1] - p.mulai[1]),
    c: garis.filter((g) => g.mulai[1] === 0 && g.akhir[0] === 1000 && g.mulai[0] > 400).sort((p, q) => p.mulai[0] - q.mulai[0]),
  };

  const hasil: string[] = [];

  for (const kelompok of [rumpun.a, rumpun.b, rumpun.c]) {
    for (let k = 0; k + 1 < kelompok.length; k += 2) hasil.push(bidang(kelompok[k], kelompok[k + 1]));
  }

  cacheTeras = hasil;

  return hasil;
}
