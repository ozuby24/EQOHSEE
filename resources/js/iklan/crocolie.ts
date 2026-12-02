/**
 * Templat iklan Crocolie Garage — kartu LinkedIn dari katalog toko.
 *
 * Toko thrift menjual barang yang hanya ada satu. Kartunya menonjolkan
 * tiga hal yang ditanyakan pembeli preloved sebelum checkout: kondisi
 * (grade dan catatan cacat), ukuran, dan harga — semuanya dari data
 * barang, bukan diketik ulang. Huruf Playfair memberi rasa label toko
 * vintage; harga tetap memakai Archivo supaya angkanya tegas.
 */
import { bening, bungkus, butiran, font, gradienLinear, HURUF, kotakBulat, muat, muatGambar, pasUkuran, pil, rgba, rupiah, sampul, type Ctx } from './kanvas';

export type Palet = { kunci: string; nama: string; gelap: string; aksen: string; kertas: string; tinta: string; sorot: string };
export const PALET: Palet[] = [
  { kunci: 'mauve', nama: 'Mauve Garage', gelap: '#3A1E2B', aksen: '#F2B8CB', kertas: '#F8EEF1', tinta: '#3A1E2B', sorot: '#9D4E6E' },
  { kunci: 'krem', nama: 'Krem Vintage', gelap: '#2F2A24', aksen: '#E3BC72', kertas: '#F5EFE4', tinta: '#2F2A24', sorot: '#8C6A3F' },
  { kunci: 'sage', nama: 'Sage', gelap: '#22302A', aksen: '#C9E2BE', kertas: '#EEF2EA', tinta: '#22302A', sorot: '#5E7D66' },
  { kunci: 'denim', nama: 'Denim', gelap: '#16243B', aksen: '#F2C14E', kertas: '#EEF1F6', tinta: '#16243B', sorot: '#3E5C8A' },
];

export type KunciTemplat = 'pilihan' | 'drop' | 'koleksi';
export const TEMPLAT: { kunci: KunciTemplat; nama: string; ket: string }[] = [
  { kunci: 'pilihan', nama: 'Barang Pilihan', ket: 'Satu barang: foto besar, grade, ukuran, harga' },
  { kunci: 'drop', nama: 'Drop Baru', ket: 'Pengumuman drop: jam rilis dan kolase barangnya' },
  { kunci: 'koleksi', nama: 'Koleksi', ket: 'Grid 4–6 barang beserta harga dan ukurannya' },
];

export type Produk = { id: number; sku: string; nama: string; merek: string | null; kategori: string | null; subtipe: string | null; era: string | null;
  ukuran_label: string | null; ukuran_cm: string | null; grade: string | null; catatan_cacat: string | null; harga: number; harga_asli: number | null;
  warna: string | null; bahan: string | null; status: string; drop: string | null; foto: string | null; jumlahFoto: number };
export type Drop = { nama: string; nomor: number | null; tagline: string | null; rilis: string | null; akanDatang: boolean; barang: number };
export type Voucher = { kode: string; keterangan: string | null; jenis: string; nilai: number; maks_diskon: number | null; min_belanja: number | null; berakhir: string | null };

export type DataIklan = {
  templat: KunciTemplat; palet: Palet; toko: string; produk: Produk | null; koleksi: Produk[]; drop: Drop | null; voucher: Voucher | null;
  judul: string; kontak: string; grade: Record<string, string>;
};

const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
/** "2026-12-05 19:00" → { hari: "Jumat, 5 Desember", jam: "19.00 WIB" } */
export function waktuRilis(s: string | null): { hari: string; jam: string } | null {
  if (!s) return null;
  const d = new Date(s.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return null;
  return { hari: `${HARI[d.getDay()]}, ${d.getDate()} ${BULAN[d.getMonth()]}`, jam: `${String(d.getHours()).padStart(2, '0')}.${String(d.getMinutes()).padStart(2, '0')} WIB` };
}
const rpTitik = (v: number) => rupiah(v).replace(/\s/, ' ');
const kodeVoucher = (v: Voucher) => (v.jenis === 'Persen' ? `diskon ${v.nilai}%` : `potongan ${rupiah(v.nilai)}`) + (v.min_belanja ? ` min. belanja ${rupiah(v.min_belanja)}` : '');

type Tata = { lanskap: boolean; kotak: boolean; k: number; pad: number };
const tata = (W: number, H: number): Tata => {
  const lanskap = W / H > 1.4;
  const kotak = !lanskap && H / W < 1.1;
  return { lanskap, kotak, k: lanskap ? 0.64 : kotak ? 0.88 : 1, pad: lanskap ? 44 : kotak ? 56 : 64 };
};

function alis(ctx: Ctx, teks: string, x: number, y: number, warna: string, ukuran: number, kanan = false) {
  font(ctx, ukuran, 800, HURUF.isi, { jarak: ukuran * 0.16 });
  ctx.fillStyle = warna;
  ctx.textAlign = kanan ? 'right' : 'left';
  ctx.fillText(teks.toUpperCase(), x, y);
  ctx.textAlign = 'left';
}

/** Gambar barang: ilustrasi/potongan berlatar bening digambar utuh berbayang; foto biasa dipotong mengisi bingkai. */
function gambarBarang(ctx: Ctx, img: HTMLImageElement, x: number, y: number, w: number, h: number, r: number, p: Palet, lingkar = true) {
  if (bening(img)) {
    if (lingkar) {
      const rr = Math.min(w, h) * 0.46;
      ctx.beginPath(); ctx.arc(x + w / 2, y + h * 0.52, rr, 0, Math.PI * 2);
      ctx.fillStyle = rgba(p.sorot, 0.1); ctx.fill();
    }
    ctx.save();
    ctx.shadowColor = rgba(p.gelap, 0.22); ctx.shadowBlur = 30; ctx.shadowOffsetY = 14;
    muat(ctx, img, x + w * 0.04, y + h * 0.03, w * 0.92, h * 0.94);
    ctx.restore();
  } else {
    ctx.save();
    kotakBulat(ctx, x, y, w, h, r);
    ctx.clip();
    sampul(ctx, img, x, y, w, h, 0.5, 0.45);
    ctx.restore();
  }
}

/** Stiker bulat bergaya label harga toko barang bekas. */
function stiker(ctx: Ctx, cx: number, cy: number, r: number, atas: string, bawah: string, p: Palet) {
  ctx.save();
  ctx.translate(cx, cy);
  ctx.rotate(-0.22);
  ctx.beginPath(); ctx.arc(0, 0, r, 0, Math.PI * 2);
  ctx.fillStyle = p.gelap; ctx.fill();
  ctx.beginPath(); ctx.arc(0, 0, r * 0.86, 0, Math.PI * 2);
  ctx.setLineDash([4, 5]); ctx.strokeStyle = rgba(p.aksen, 0.8); ctx.lineWidth = 2; ctx.stroke(); ctx.setLineDash([]);
  ctx.textAlign = 'center';
  font(ctx, r * 0.24, 800, HURUF.isi, { jarak: r * 0.03 });
  ctx.fillStyle = p.aksen;
  ctx.fillText(atas.toUpperCase(), 0, -r * 0.12);
  font(ctx, r * 0.46, 800, HURUF.judul, { padat: true });
  ctx.fillStyle = '#fff';
  ctx.fillText(bawah, 0, r * 0.4);
  ctx.restore();
  ctx.textAlign = 'left';
}

function ajakan(ctx: Ctx, teks: string, x: number, y: number, w: number, h: number, latar: string, warna: string, ukuran: number) {
  kotakBulat(ctx, x, y, w, h, h / 2);
  ctx.fillStyle = latar; ctx.fill();
  font(ctx, ukuran, 800, HURUF.isi);
  ctx.fillStyle = warna;
  ctx.textBaseline = 'middle';
  ctx.textAlign = 'center';
  ctx.fillText(bungkus(ctx, teks, w - h, 1)[0] ?? '', x + w / 2, y + h / 2 + 1);
  ctx.textAlign = 'left';
  ctx.textBaseline = 'alphabetic';
}

function merekToko(ctx: Ctx, toko: string, x: number, y: number, warna: string, ukuran: number) {
  font(ctx, ukuran, 800, HURUF.serif);
  ctx.fillStyle = warna;
  ctx.fillText(toko, x, y);
}

/* ═══════════ 1. Barang Pilihan ═══════════ */

async function gambarPilihan(ctx: Ctx, W: number, H: number, d: DataIklan) {
  const t = tata(W, H), p = d.palet, k = t.k, pad = t.pad, b = d.produk;
  ctx.fillStyle = p.kertas; ctx.fillRect(0, 0, W, H);
  butiran(ctx, 0, 0, W, H, rgba(p.tinta, 0.06), Math.round(W * H / 380));
  merekToko(ctx, d.toko, pad, pad + 26 * k, p.tinta, Math.round(34 * k + 4));
  alis(ctx, 'Barang pilihan', W - pad, pad + 20 * k, rgba(p.tinta, 0.7), Math.round(18 * k + 2), true);
  if (!b) { font(ctx, 40 * k, 700, HURUF.isi); ctx.fillStyle = p.tinta; ctx.fillText('Pilih barang', pad, H / 2); return; }

  const img = b.foto ? await muatGambar(b.foto) : null;
  const area = t.lanskap ? { x: pad * 0.5, y: pad * 0.5, w: W * 0.48, h: H - pad } : { x: pad, y: pad + 70 * k, w: W - pad * 2, h: H * (t.kotak ? 0.5 : 0.53) };
  if (img) gambarBarang(ctx, img, area.x, area.y, area.w, area.h, 28 * k, p);
  stiker(ctx, area.x + area.w - 86 * k, area.y + 92 * k, 74 * k + 8, 'hanya', '1 pcs', p);

  const tx = t.lanskap ? W * 0.52 + pad * 0.4 : pad;
  const lebar = t.lanskap ? W - tx - pad : W - pad * 2;
  let y = t.lanskap ? pad + 96 : area.y + area.h + 60 * k;
  const judul = d.judul.trim() || b.nama;
  const uJ = pasUkuran(ctx, judul, lebar, 2, Math.round((t.lanskap ? 50 : 66) * (t.lanskap ? 1 : k)), Math.round(36 * k), u => font(ctx, u, 800, HURUF.serif));
  const bJ = bungkus(ctx, judul, lebar, 2);
  ctx.fillStyle = p.tinta;
  bJ.forEach((s, j) => ctx.fillText(s, tx, y + j * uJ * 1.08));
  y += (bJ.length - 1) * uJ * 1.08 + 46 * k;
  font(ctx, Math.round(25 * k + 3), 600, HURUF.isi);
  ctx.fillStyle = rgba(p.tinta, 0.75);
  ctx.fillText([b.merek && b.merek !== 'Tanpa merek' ? b.merek : null, b.ukuran_label ? `Ukuran ${b.ukuran_label}` : null, b.era].filter(Boolean).join(' · '), tx, y);
  y += 30 * k;
  if (b.grade) {
    const w = pil(ctx, `Grade ${b.grade} · ${d.grade[b.grade] ?? ''}`.replace(/ · $/, ''), tx, y, { latar: p.gelap, warna: p.aksen, ukuran: Math.round(20 * k + 3), berat: 800 });
    if (b.catatan_cacat) {
      font(ctx, Math.round(19 * k + 3), 500, HURUF.isi);
      ctx.fillStyle = rgba(p.tinta, 0.7);
      ctx.textBaseline = 'middle';
      ctx.fillText(bungkus(ctx, b.catatan_cacat, lebar - w - 16, 1)[0] ?? '', tx + w + 14, y + (20 * k + 3) * 1.02);
      ctx.textBaseline = 'alphabetic';
    }
    y += (20 * k + 3) * 2.05 + 26 * k;
  }

  // harga
  const yHarga = t.lanskap ? H - pad - 150 : H - pad * 0.7 - (t.kotak ? 150 : 176) * k;
  font(ctx, Math.round((t.lanskap ? 70 : 92) * (t.lanskap ? 1 : k)), 800, HURUF.judul, { padat: true });
  ctx.fillStyle = p.tinta;
  const harga = rpTitik(b.harga);
  ctx.fillText(harga, tx, Math.max(y + 60 * k, yHarga));
  const wh = ctx.measureText(harga).width;
  if (b.harga_asli && b.harga_asli > b.harga) {
    font(ctx, Math.round(30 * k + 4), 600, HURUF.isi);
    ctx.fillStyle = rgba(p.tinta, 0.45);
    const asli = rpTitik(b.harga_asli);
    const xa = tx + wh + 18, ya = Math.max(y + 60 * k, yHarga) - 8;
    ctx.fillText(asli, xa, ya);
    ctx.fillRect(xa, ya - 10 * k, ctx.measureText(asli).width, 2.5);
  }
  font(ctx, Math.round(17 * k + 2), 700, HURUF.isi, { jarak: 1.5 });
  ctx.fillStyle = rgba(p.tinta, 0.55);
  ctx.textAlign = 'right';
  ctx.fillText(b.sku, tx + lebar, Math.max(y + 60 * k, yHarga) - 4);
  ctx.textAlign = 'left';

  const hA = Math.round(68 * k + 8);
  ajakan(ctx, d.kontak.trim() ? `Checkout sebelum keduluan · ${d.kontak.trim()}` : (lebar < 560 ? 'Checkout sebelum keduluan' : 'Satu barang, satu pembeli. Checkout sebelum keduluan.'),
    tx, (t.lanskap ? H - pad - hA : H - pad * 0.7 - hA), lebar, hA, p.gelap, '#fff', Math.round(22 * k + 3));
}

type Sel = { x: number; y: number; w: number; h: number };
/**
 * Susunan kolase menurut banyaknya barang: satu di tengah, dua berdampingan,
 * tiga sebagai satu besar dan dua bertumpuk, empat sampai enam berkisi.
 * Ubin tidak dibiarkan memanjang tanpa batas — sisa ruang dibagi rata.
 */
function tataKolase(n: number, grid: Sel, g: number): Sel[] {
  if (n <= 0) return [];
  if (n === 1) {
    const w = Math.min(grid.w, grid.h * 0.8), h = Math.min(grid.h, w * 1.25);
    return [{ x: grid.x + (grid.w - w) / 2, y: grid.y + (grid.h - h) / 2, w, h }];
  }
  if (n === 2) {
    const w = (grid.w - g) / 2, h = Math.min(grid.h, w * 1.35), y = grid.y + (grid.h - h) / 2;
    return [{ x: grid.x, y, w, h }, { x: grid.x + w + g, y, w, h }];
  }
  if (n === 3) {
    const w = (grid.w - g) / 2, h2 = (grid.h - g) / 2;
    return [{ x: grid.x, y: grid.y, w, h: grid.h }, { x: grid.x + w + g, y: grid.y, w, h: h2 }, { x: grid.x + w + g, y: grid.y + h2 + g, w, h: h2 }];
  }
  const kol = n === 4 ? 2 : 3, baris = Math.ceil(n / kol);
  const w = (grid.w - g * (kol - 1)) / kol, h = Math.min((grid.h - g * (baris - 1)) / baris, w * 1.3);
  const y0 = grid.y + (grid.h - (h * baris + g * (baris - 1))) / 2;
  return Array.from({ length: n }, (_, j) => ({ x: grid.x + (j % kol) * (w + g), y: y0 + Math.floor(j / kol) * (h + g), w, h }));
}

/* ═══════════ 2. Drop Baru ═══════════ */

async function gambarDrop(ctx: Ctx, W: number, H: number, d: DataIklan) {
  const t = tata(W, H), p = d.palet, k = t.k, pad = t.pad, dr = d.drop;
  ctx.fillStyle = gradienLinear(ctx, 0, 0, W, H, [[0, p.gelap], [1, rgba(p.gelap, 0.94)]]);
  ctx.fillRect(0, 0, W, H);
  butiran(ctx, 0, 0, W, H, 'rgba(255,255,255,0.05)', Math.round(W * H / 380));

  const barang = d.koleksi.filter(b => b.foto).slice(0, t.lanskap ? 4 : 6);
  const imgs = await Promise.all(barang.map(b => muatGambar(b.foto!)));
  const w = waktuRilis(dr?.rilis ?? null);

  merekToko(ctx, d.toko, pad, pad + 26 * k, '#fff', Math.round(32 * k + 4));
  alis(ctx, dr?.nomor ? `Drop #${dr.nomor}` : 'Drop baru', W - pad, pad + 20 * k, p.aksen, Math.round(20 * k + 3), true);

  const tx = pad, lebarTeks = t.lanskap ? W * 0.42 : W - pad * 2;
  let y = pad + 150 * k;
  const nama = d.judul.trim() || dr?.nama || 'Drop baru';
  const uN = pasUkuran(ctx, nama, lebarTeks, 2, Math.round((t.lanskap ? 70 : 104) * (t.lanskap ? 1 : k)), Math.round(44 * k), u => font(ctx, u, 900, HURUF.serif));
  const bN = bungkus(ctx, nama, lebarTeks, 2);
  ctx.fillStyle = '#fff';
  bN.forEach((s, j) => ctx.fillText(s, tx, y + j * uN * 1.04));
  y += (bN.length - 1) * uN * 1.04 + 50 * k;
  if (dr?.tagline) {
    font(ctx, Math.round(26 * k + 3), 500, HURUF.isi);
    ctx.fillStyle = 'rgba(255,255,255,0.78)';
    bungkus(ctx, dr.tagline, lebarTeks, 2).forEach((s, j) => ctx.fillText(s, tx, y + j * 36 * k));
    y += 36 * k * Math.min(2, bungkus(ctx, dr.tagline, lebarTeks, 2).length) + 10 * k;
  }

  // kolase barang
  // Batas bawah kolase = puncak blok rilis (dihitung sama persis dengan penggambarnya di bawah).
  const hA0 = Math.round(66 * k + 8), uVoucher0 = Math.round(19 * k + 3), uJam0 = Math.round(72 * k);
  const yDasar0 = (d.voucher ? H - pad * 0.7 - hA0 - 22 * k - uVoucher0 * 2.05 : H - pad * 0.7 - hA0) - 30 * k;
  const puncakRilis = w ? yDasar0 - uJam0 * 0.86 - 12 * k - (24 * k + 3) : yDasar0;
  const grid = t.lanskap ? { x: W * 0.48, y: pad * 0.6, w: W * 0.52 - pad * 0.6, h: H - pad * 1.2 } : { x: pad, y: y + 18 * k, w: W - pad * 2, h: puncakRilis - 44 * k - (y + 18 * k) };
  const g = 14 * k + 4;
  tataKolase(barang.length, grid, g).forEach((sel, j) => {
    const b = barang[j];
    kotakBulat(ctx, sel.x, sel.y, sel.w, sel.h, 22 * k);
    ctx.fillStyle = p.kertas; ctx.fill();
    const img = imgs[j];
    if (img) gambarBarang(ctx, img, sel.x + 8, sel.y + 8, sel.w - 16, sel.h - 16 - 34 * k, 18 * k, p, false);
    font(ctx, Math.round(17 * k + 3), 800, HURUF.judul, { padat: true });
    ctx.fillStyle = p.tinta;
    ctx.textAlign = 'center';
    ctx.fillText(rpTitik(b.harga), sel.x + sel.w / 2, sel.y + sel.h - 16 * k);
    ctx.textAlign = 'left';
  });

  // waktu rilis & ajakan
  const yBawah = H - pad * 0.7;
  const hA = Math.round(66 * k + 8);
  const xB = t.lanskap ? pad : pad;
  const lebarB = t.lanskap ? W * 0.42 : W - pad * 2;
  /* Blok rilis disusun dari bawah: tombol, pita voucher, jumlah barang,
     jam, lalu hari — supaya tidak saling menimpa di format lanskap. */
  const uVoucher = Math.round(19 * k + 3);
  const yVoucher = yBawah - hA - 22 * k - uVoucher * 2.05;
  if (d.voucher) {
    pil(ctx, `Kode ${d.voucher.kode} · ${kodeVoucher(d.voucher)}`, xB, yVoucher, { latar: 'transparent', garis: rgba(p.aksen, 0.8), warna: p.aksen, ukuran: uVoucher, berat: 800 });
  }
  if (w) {
    const uJam = Math.round((t.lanskap ? 54 : 72) * (t.lanskap ? 1 : k));
    const uKecil = Math.round(21 * k + 3);
    const yDasar = (d.voucher ? yVoucher : yBawah - hA) - 30 * k;
    const sebaris = !t.lanskap;
    const yJam = sebaris ? yDasar : yDasar - uKecil * 1.6;
    font(ctx, uJam, 800, HURUF.judul, { padat: true });
    ctx.fillStyle = '#fff';
    ctx.fillText(w.jam, xB, yJam);
    font(ctx, Math.round(24 * k + 3), 700, HURUF.isi);
    ctx.fillStyle = p.aksen;
    ctx.fillText(dr?.akanDatang ? `Rilis ${w.hari}` : `Rilis sejak ${w.hari}`, xB, yJam - uJam * 0.86 - 12 * k);
    if (dr?.barang) {
      font(ctx, uKecil, 600, HURUF.isi);
      ctx.fillStyle = 'rgba(255,255,255,0.75)';
      const teks = `${dr.barang} barang · semuanya hanya ada satu`;
      if (sebaris) { ctx.textAlign = 'right'; ctx.fillText(teks, xB + lebarB, yJam); ctx.textAlign = 'left'; }
      else ctx.fillText(teks, xB, yDasar);
    }
  }
  ajakan(ctx, d.kontak.trim() ? `Pasang pengingat · ${d.kontak.trim()}` : 'Pasang pengingat dan siapkan ukuran Anda dalam cm', xB, yBawah - hA, lebarB, hA, p.aksen, p.gelap, Math.round(22 * k + 3));
}

/* ═══════════ 3. Koleksi ═══════════ */

async function gambarKoleksi(ctx: Ctx, W: number, H: number, d: DataIklan) {
  const t = tata(W, H), p = d.palet, k = t.k, pad = t.pad;
  ctx.fillStyle = p.kertas; ctx.fillRect(0, 0, W, H);
  butiran(ctx, 0, 0, W, H, rgba(p.tinta, 0.06), Math.round(W * H / 380));
  const jumlah = t.lanskap ? 4 : t.kotak ? 4 : 6;
  const barang = d.koleksi.filter(b => b.foto).slice(0, jumlah);
  const imgs = await Promise.all(barang.map(b => muatGambar(b.foto!)));

  merekToko(ctx, d.toko, pad, pad + 26 * k, p.tinta, Math.round(32 * k + 4));
  const termurah = barang.length ? Math.min(...barang.map(b => b.harga)) : 0;
  alis(ctx, termurah ? `Mulai ${rpTitik(termurah)}` : 'Koleksi', W - pad, pad + 20 * k, rgba(p.tinta, 0.7), Math.round(18 * k + 2), true);
  const judul = d.judul.trim() || autoJudulKoleksi(barang);
  const lebar = W - pad * 2;
  const uJ = pasUkuran(ctx, judul, lebar, 2, Math.round((t.lanskap ? 52 : 76) * (t.lanskap ? 1 : k)), Math.round(34 * k), u => font(ctx, u, 800, HURUF.serif));
  const bJ = bungkus(ctx, judul, lebar, t.lanskap ? 1 : 2);
  ctx.fillStyle = p.tinta;
  let y = pad + 92 * k + uJ * 0.6;
  bJ.forEach((s, j) => ctx.fillText(s, pad, y + j * uJ * 1.06));
  y += (bJ.length - 1) * uJ * 1.06 + 34 * k;

  const kol = t.lanskap ? 4 : 2;
  const baris = Math.max(1, Math.ceil(barang.length / kol));
  const hA = Math.round(64 * k + 8);
  const grid = { x: pad, y, w: lebar, h: H - y - pad * 0.7 - hA - 28 * k };
  const g = 16 * k + 4;
  const sel = { w: (grid.w - g * (kol - 1)) / kol, h: (grid.h - g * (baris - 1)) / baris };
  barang.forEach((b, j) => {
    const cx = grid.x + (j % kol) * (sel.w + g), cy = grid.y + Math.floor(j / kol) * (sel.h + g);
    kotakBulat(ctx, cx, cy, sel.w, sel.h, 22 * k);
    ctx.fillStyle = '#fff'; ctx.fill();
    const teksH = 66 * k + 10;
    const img = imgs[j];
    if (img) gambarBarang(ctx, img, cx + 10, cy + 10, sel.w - 20, sel.h - 20 - teksH, 16 * k, p, false);
    font(ctx, Math.round(18 * k + 3), 700, HURUF.isi);
    ctx.fillStyle = p.tinta;
    ctx.fillText(bungkus(ctx, b.nama, sel.w - 28, 1)[0] ?? '', cx + 14, cy + sel.h - teksH + 22 * k);
    font(ctx, Math.round(22 * k + 3), 800, HURUF.judul, { padat: true });
    ctx.fillText(rpTitik(b.harga), cx + 14, cy + sel.h - 18 * k);
    if (b.ukuran_label) {
      pil(ctx, b.ukuran_label, cx + sel.w - 12, cy + sel.h - 18 * k - (16 * k + 3) * 1.45, { latar: p.gelap, warna: '#fff', ukuran: Math.round(14 * k + 3), berat: 800, kanan: true });
    }
  });
  ajakan(ctx, d.kontak.trim() ? `Semua hanya 1 pcs · ${d.kontak.trim()}` : 'Semua hanya 1 pcs. Pilih sebelum keduluan.', pad, H - pad * 0.7 - hA, lebar, hA, p.gelap, '#fff', Math.round(22 * k + 3));
}

function autoJudulKoleksi(b: Produk[]): string {
  const kat = [...new Set(b.map(x => x.kategori).filter(Boolean))];
  return kat.length === 1 ? `${kat[0]} pilihan minggu ini` : 'Pilihan minggu ini dari rak kami';
}

export async function gambarIklan(ctx: Ctx, W: number, H: number, d: DataIklan): Promise<string | null> {
  ctx.clearRect(0, 0, W, H);
  if (d.templat === 'pilihan') await gambarPilihan(ctx, W, H, d);
  else if (d.templat === 'drop') await gambarDrop(ctx, W, H, d);
  else await gambarKoleksi(ctx, W, H, d);
  return null;
}

/* ═══════════ caption ═══════════ */

export type Nada = 'profesional' | 'hangat' | 'singkat';
export const NADA: { kunci: Nada; nama: string }[] = [
  { kunci: 'profesional', nama: 'Profesional' }, { kunci: 'hangat', nama: 'Hangat' }, { kunci: 'singkat', nama: 'Singkat' },
];
const tagar = (...t: (string | null | undefined)[]) => [...new Set(t.filter(Boolean).map(s => '#' + String(s).replace(/[^A-Za-z0-9]+/g, '')))].filter(s => s.length > 2).join(' ');
const camel = (s: string) => s.split(/\s+/).map(w => w.charAt(0).toUpperCase() + w.slice(1)).join('');

export function caption(d: DataIklan, nada: Nada): string {
  const toko = d.toko || 'toko kami';
  const ajak = d.kontak.trim() ? `Pesan lewat ${d.kontak.trim()}.` : 'Pesan lewat tautan di profil kami.';
  const tgToko = camel(toko);

  if (d.templat === 'pilihan') {
    const b = d.produk;
    if (!b) return '';
    const merek = b.merek && b.merek !== 'Tanpa merek' ? b.merek : null;
    const kondisi = b.grade ? `grade ${b.grade}${d.grade[b.grade] ? ` (${d.grade[b.grade].toLowerCase()})` : ''}` : null;
    const ukuran = [b.ukuran_label ? `ukuran ${b.ukuran_label}` : null, b.ukuran_cm ? `${b.ukuran_cm} cm` : null].filter(Boolean).join(', ');
    const tg = tagar('Thrift', 'Preloved', merek ? camel(merek) : (b.era ? `Vintage${b.era.replace(/\D/g, '')}` : tgToko));
    if (nada === 'singkat') {
      return [`${b.nama}${merek ? ` · ${merek}` : ''}`, [ukuran, kondisi].filter(Boolean).join(' · '), `${rupiah(b.harga)}, hanya 1 pcs.`, ajak, '', tg].join('\n');
    }
    if (nada === 'hangat') {
      return [
        `${b.nama} ini hanya ada satu, dan kami suka sekali detailnya.`,
        '',
        `${[merek, b.era ? `era ${b.era}` : null].filter(Boolean).join(', ') || 'Barang preloved pilihan'}, ${ukuran || 'ukuran tertera di foto label'}. Kondisinya ${kondisi ?? 'sudah kami periksa'}${b.catatan_cacat ? `: ${b.catatan_cacat.replace(/\.$/, '').toLowerCase()}` : ''}.`,
        '',
        `Harganya ${rupiah(b.harga)}. Kalau cocok, jangan tunggu lama: satu barang, satu pembeli.`,
        '', ajak, '', tg,
      ].join('\n');
    }
    return [
      `${b.nama}${merek ? ` dari ${merek}` : ''} baru masuk rak ${toko}.${b.ukuran_label ? ` Ukuran ${b.ukuran_label}` : ''}${kondisi ? `, ${kondisi}` : ''}.`,
      '',
      b.catatan_cacat ? `Catatan kondisi: ${b.catatan_cacat.charAt(0).toLowerCase()}${b.catatan_cacat.slice(1).replace(/\.$/, '')}. Kami memotretnya dari dekat supaya Anda menilai sendiri.` : 'Kondisinya bersih: jahitan, kancing, dan noda sudah kami periksa satu per satu.',
      `Harga ${rupiah(b.harga)}${b.harga_asli && b.harga_asli > b.harga ? ` (sebelumnya ${rupiah(b.harga_asli)})` : ''}, stok hanya satu.`,
      '',
      `Setiap barang di ${toko} kami ukur dalam cm dan beri grade sebelum tayang. ${ajak}`,
      '', tg,
    ].join('\n');
  }

  if (d.templat === 'drop') {
    const dr = d.drop;
    const w = waktuRilis(dr?.rilis ?? null);
    const nama = d.judul.trim() || dr?.nama || 'Drop baru';
    const jam = w ? `${w.hari} pukul ${w.jam}` : 'segera';
    const n = dr?.barang ?? d.koleksi.length;
    const voucher = d.voucher ? `Pakai kode ${d.voucher.kode} untuk ${kodeVoucher(d.voucher)}.` : '';
    const tg = tagar(tgToko, 'Thrift', 'SlowFashion');
    const nomor = dr?.nomor ? `Drop #${dr.nomor} ` : 'Drop ';
    if (nada === 'singkat') return [`${nomor}${nama}: ${dr?.akanDatang ? `rilis ${jam}` : 'sudah rilis'}.`, `${n} barang, semuanya hanya ada satu.`, voucher, '', tg].filter((b, j, a) => !(b === '' && a[j - 1] === '')).join('\n');
    if (nada === 'hangat') {
      return [
        dr?.akanDatang ? `Catat jamnya: ${nomor}${nama} rilis ${jam}.` : `${nomor}${nama} sudah rilis, dan beberapa barang favorit kami masih ada.`,
        '',
        `${dr?.tagline ? `${dr.tagline} ` : ''}Ada ${n} barang, masing-masing hanya satu. Kami sudah memotret label, tekstur, dan cacatnya supaya Anda tidak menebak-nebak.`,
        '', voucher, `Siapkan ukuran Anda dalam cm, lalu ${ajak.charAt(0).toLowerCase()}${ajak.slice(1)}`, '', tg,
      ].filter((b, j, a) => !(b === '' && a[j - 1] === '')).join('\n');
    }
    return [
      dr?.akanDatang ? `${nomor}${nama} rilis ${jam}.` : `${nomor}${nama} sudah rilis.`,
      '',
      `${dr?.tagline ? `${dr.tagline} ` : ''}Isinya ${n} barang preloved terkurasi, semuanya hanya ada satu. Barang drop dapat dipesan tepat di jam rilisnya.`,
      '', voucher, ajak, '', tg,
    ].filter((b, j, a) => !(b === '' && a[j - 1] === '')).join('\n');
  }

  // koleksi
  const barang = d.koleksi.slice(0, 6);
  const judul = d.judul.trim() || autoJudulKoleksi(barang);
  const termurah = barang.length ? Math.min(...barang.map(b => b.harga)) : 0;
  const daftar = barang.map((b, j) => `${j + 1}. ${b.nama}${b.ukuran_label ? ` · ${b.ukuran_label}` : ''} · ${rupiah(b.harga)}`);
  const tg = tagar('Preloved', 'Thrift', tgToko);
  if (nada === 'singkat') return [`${judul}${termurah ? `, mulai ${rupiah(termurah)}` : ''}.`, ...daftar, '', ajak, '', tg].join('\n');
  if (nada === 'hangat') {
    return [`${barang.length} barang dari rak kami yang paling sering ditanyakan minggu ini.`, '', ...daftar, '', `Semua sudah dicuci, diukur, dan diberi grade. Satu barang untuk satu pembeli, jadi pilih yang paling Anda suka dulu. ${ajak}`, '', tg].join('\n');
  }
  return [`${judul}${termurah ? `: ${barang.length} barang preloved, mulai ${rupiah(termurah)}` : ''}.`, '', ...daftar, '', `Setiap barang hanya ada satu, sudah dicuci, diukur dalam cm, dan diberi grade kondisi. ${ajak}`, '', tg].join('\n');
}

export function judulDraf(d: DataIklan): string {
  if (d.judul.trim()) return d.judul.trim();
  if (d.templat === 'pilihan' && d.produk) return `${d.produk.nama}, satu-satunya`;
  if (d.templat === 'drop') return d.drop ? `Drop${d.drop.nomor ? ` #${d.drop.nomor}` : ''} ${d.drop.nama}` : 'Drop baru';
  return autoJudulKoleksi(d.koleksi);
}
