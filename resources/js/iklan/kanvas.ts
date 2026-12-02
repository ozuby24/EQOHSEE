/**
 * Perkakas kanvas Studio Iklan — dipakai templat PROPERTIA dan Crocolie.
 *
 * Kartu iklan digambar dengan Canvas 2D, bukan dirakit dari SVG lalu
 * dirasterkan: SVG yang dijadikan gambar tidak boleh memuat huruf atau
 * foto dari luar dirinya, sedangkan kanvas memakai huruf yang sudah
 * dimuat halaman (Archivo, Inter, Playfair) dan foto dari asal yang sama.
 * Satu penggambar untuk pratinjau dan unduhan PNG — yang terlihat di
 * layar persis yang terunduh.
 */

export type KunciFormat = 'potret' | 'kotak' | 'lanskap';
export type Format = { kunci: KunciFormat; label: string; w: number; h: number; ket: string };

/** Ukuran gambar feed LinkedIn yang dianjurkan. */
export const FORMAT: Format[] = [
  { kunci: 'potret', label: 'Potret 4:5', w: 1080, h: 1350, ket: 'Paling luas di feed ponsel' },
  { kunci: 'kotak', label: 'Persegi 1:1', w: 1080, h: 1080, ket: 'Aman di semua tampilan' },
  { kunci: 'lanskap', label: 'Lanskap 1,91:1', w: 1200, h: 627, ket: 'Ukuran gambar tautan dan desktop' },
];
export const formatDari = (k: string): Format => FORMAT.find(f => f.kunci === k) ?? FORMAT[0];

export const HURUF = {
  judul: 'Archivo, "Archivo Tajam", "Inter Tajam", system-ui, sans-serif',
  isi: '"Inter Tajam", Inter, system-ui, sans-serif',
  serif: '"Playfair Display", Georgia, "Times New Roman", serif',
};

let hurufSiap: Promise<void> | null = null;
/** Muat huruf yang dipakai kartu sebelum menggambar; tanpa ini judul jatuh ke huruf cadangan. */
export function siapkanHuruf(): Promise<void> {
  if (!hurufSiap) {
    const daftar = ['800 64px Archivo', '700 40px Archivo', '600 40px Archivo', '400 30px "Inter Tajam"', '600 30px "Inter Tajam"', '700 30px "Inter Tajam"',
      '800 30px "Inter Tajam"', '400 30px Inter', '700 30px Inter', '700 60px "Playfair Display"', '800 60px "Playfair Display"', '900 60px "Playfair Display"'];
    hurufSiap = Promise.all(daftar.map(h => document.fonts?.load(h).catch(() => []) ?? Promise.resolve([]))).then(() => undefined);
  }
  return hurufSiap;
}

const cache = new Map<string, Promise<HTMLImageElement | null>>();
/** Muat gambar sekali per alamat. crossOrigin supaya ubin satelit tidak menodai kanvas. */
export function muatGambar(url: string, batasMs = 12000): Promise<HTMLImageElement | null> {
  if (!cache.has(url)) {
    cache.set(url, new Promise((selesai) => {
      const img = new Image();
      img.crossOrigin = 'anonymous';
      img.decoding = 'async';
      const t = setTimeout(() => selesai(null), batasMs);
      img.onload = () => { clearTimeout(t); selesai(img); };
      img.onerror = () => { clearTimeout(t); cache.delete(url); selesai(null); };
      img.src = url;
    }));
  }
  return cache.get(url)!;
}

export type Ctx = CanvasRenderingContext2D;

export function font(ctx: Ctx, ukuran: number, berat = 400, keluarga = HURUF.isi, opsi: { miring?: boolean; padat?: boolean; jarak?: number } = {}) {
  ctx.font = `${opsi.miring ? 'italic ' : ''}${berat} ${ukuran}px ${keluarga}`;
  const c = ctx as Ctx & { fontStretch?: string; letterSpacing?: string };
  if ('fontStretch' in c) c.fontStretch = opsi.padat ? 'semi-condensed' : 'normal';
  if ('letterSpacing' in c) c.letterSpacing = `${opsi.jarak ?? 0}px`;
}

export function kotakBulat(ctx: Ctx, x: number, y: number, w: number, h: number, r: number | [number, number, number, number]) {
  const [a, b, c, d] = typeof r === 'number' ? [r, r, r, r] : r;
  ctx.beginPath();
  ctx.moveTo(x + a, y);
  ctx.lineTo(x + w - b, y); ctx.quadraticCurveTo(x + w, y, x + w, y + b);
  ctx.lineTo(x + w, y + h - c); ctx.quadraticCurveTo(x + w, y + h, x + w - c, y + h);
  ctx.lineTo(x + d, y + h); ctx.quadraticCurveTo(x, y + h, x, y + h - d);
  ctx.lineTo(x, y + a); ctx.quadraticCurveTo(x, y, x + a, y);
  ctx.closePath();
}

/** Gambar mengisi kotak seperti object-fit: cover; fokus 0–1 menggeser potongan. */
export function sampul(ctx: Ctx, img: CanvasImageSource & { width: number; height: number }, x: number, y: number, w: number, h: number, fx = 0.5, fy = 0.5) {
  const s = Math.max(w / img.width, h / img.height);
  const sw = w / s, sh = h / s;
  ctx.drawImage(img, (img.width - sw) * fx, (img.height - sh) * fy, sw, sh, x, y, w, h);
}

/** Gambar utuh di dalam kotak seperti object-fit: contain. @return kotak yang terpakai */
export function muat(ctx: Ctx, img: CanvasImageSource & { width: number; height: number }, x: number, y: number, w: number, h: number) {
  const s = Math.min(w / img.width, h / img.height);
  const gw = img.width * s, gh = img.height * s;
  const gx = x + (w - gw) / 2, gy = y + (h - gh) / 2;
  ctx.drawImage(img, gx, gy, gw, gh);
  return { x: gx, y: gy, w: gw, h: gh };
}

/** Sudut-sudut gambar transparan? Ilustrasi produk berlatar bening digambar utuh, foto biasa dipotong. */
export function bening(img: CanvasImageSource & { width: number; height: number }): boolean {
  try {
    const c = document.createElement('canvas');
    c.width = 24; c.height = 24;
    const x = c.getContext('2d');
    if (!x) return false;
    x.drawImage(img, 0, 0, 24, 24);
    const d = x.getImageData(0, 0, 24, 24).data;
    return [0, 23 * 4, 23 * 24 * 4, (23 * 24 + 23) * 4].every(i => d[i + 3] < 16);
  } catch {
    return false;
  }
}

/** Pecah teks menjadi baris selebar lebarMaks; baris terakhir dipotong dengan elipsis. */
export function bungkus(ctx: Ctx, teks: string, lebarMaks: number, maksBaris = 99): string[] {
  const kata = teks.replace(/\s+/g, ' ').trim().split(' ');
  const baris: string[] = [];
  let kini = '';
  for (const k of kata) {
    const coba = kini ? `${kini} ${k}` : k;
    if (ctx.measureText(coba).width <= lebarMaks || !kini) kini = coba;
    else { baris.push(kini); kini = k; }
  }
  if (kini) baris.push(kini);
  if (baris.length > maksBaris) {
    const sisa = baris.slice(0, maksBaris);
    let akhir = sisa[maksBaris - 1];
    while (akhir.length > 1 && ctx.measureText(akhir + '…').width > lebarMaks) akhir = akhir.slice(0, -1);
    sisa[maksBaris - 1] = akhir.replace(/[\s,.;:]+$/, '') + '…';
    return sisa;
  }
  return baris;
}

/** Tulis paragraf terbungkus; @return y sesudah baris terakhir. */
export function paragraf(ctx: Ctx, teks: string, x: number, y: number, lebarMaks: number, tinggiBaris: number, maksBaris = 99): number {
  const baris = bungkus(ctx, teks, lebarMaks, maksBaris);
  baris.forEach((b, i) => ctx.fillText(b, x, y + i * tinggiBaris));
  return y + baris.length * tinggiBaris;
}

/** Kecilkan ukuran huruf sampai teks muat dalam lebar dan jumlah baris. */
export function pasUkuran(ctx: Ctx, teks: string, lebarMaks: number, maksBaris: number, ukuran: number, terkecil: number, set: (u: number) => void): number {
  for (let u = ukuran; u >= terkecil; u -= 2) {
    set(u);
    if (bungkus(ctx, teks, lebarMaks, 99).length <= maksBaris) return u;
  }
  set(terkecil);
  return terkecil;
}

/** Pil berisi teks. @return lebarnya */
export function pil(ctx: Ctx, teks: string, x: number, y: number, o: { latar: string; warna: string; ukuran: number; berat?: number; tinggi?: number; px?: number; garis?: string; keluarga?: string; jarak?: number; kanan?: boolean }): number {
  font(ctx, o.ukuran, o.berat ?? 700, o.keluarga ?? HURUF.isi, { jarak: o.jarak ?? 0 });
  const px = o.px ?? o.ukuran * 0.85;
  const t = o.tinggi ?? o.ukuran * 2.05;
  const w = ctx.measureText(teks).width + px * 2;
  const x0 = o.kanan ? x - w : x;
  kotakBulat(ctx, x0, y, w, t, t / 2);
  if (o.latar !== 'transparent') { ctx.fillStyle = o.latar; ctx.fill(); }
  if (o.garis) { ctx.strokeStyle = o.garis; ctx.lineWidth = 2; ctx.stroke(); }
  ctx.fillStyle = o.warna;
  ctx.textBaseline = 'middle';
  ctx.textAlign = 'left';
  ctx.fillText(teks, x0 + px, y + t / 2 + 1);
  ctx.textBaseline = 'alphabetic';
  return w;
}

export function gradienLinear(ctx: Ctx, x0: number, y0: number, x1: number, y1: number, henti: [number, string][]) {
  const g = ctx.createLinearGradient(x0, y0, x1, y1);
  for (const [t, c] of henti) g.addColorStop(t, c);
  return g;
}

/** "#0A1F3C" + kepekatan → "rgba(10,31,60,a)". */
export function rgba(hex: string, a: number): string {
  const h = hex.replace('#', '');
  const v = h.length === 3 ? h.split('').map(c => c + c).join('') : h;
  const n = parseInt(v, 16);
  return `rgba(${(n >> 16) & 255},${(n >> 8) & 255},${n & 255},${a})`;
}

/** Bintik halus untuk latar polos — kesan kertas cetak, bukan gradien digital. */
export function butiran(ctx: Ctx, x: number, y: number, w: number, h: number, warna: string, jumlah = 1400, benih = 7) {
  let s = benih;
  const acak = () => { s = (s * 16807) % 2147483647; return s / 2147483647; };
  ctx.fillStyle = warna;
  for (let i = 0; i < jumlah; i++) ctx.fillRect(x + acak() * w, y + acak() * h, 1.4, 1.4);
}

export function rupiahPendek(v: number): string {
  if (v >= 1e9) return `Rp ${(v / 1e9).toLocaleString('id-ID', { maximumFractionDigits: 2 })} M`;
  if (v >= 1e6) return `Rp ${(v / 1e6).toLocaleString('id-ID', { maximumFractionDigits: v >= 1e8 ? 0 : 1 })} jt`;
  return `Rp ${Math.round(v).toLocaleString('id-ID')}`;
}
export const rupiah = (v: number) => `Rp ${Math.round(v).toLocaleString('id-ID')}`;

/* ═══════════ peta: proyeksi, ubin satelit, poligon ═══════════ */

export type Geo = { type: 'Polygon'; coordinates: number[][][] } | { type: 'LineString'; coordinates: number[][] } | { type: 'Point'; coordinates: number[] };
const Z0 = 22;
const DUNIA = 256 * 2 ** Z0;
/** [bujur, lintang] → piksel dunia Web Mercator pada zoom 22 (sama dengan ubin XYZ). */
export function mercator(p: number[]): [number, number] {
  const s = Math.sin(Math.max(-85, Math.min(85, p[1])) * Math.PI / 180);
  return [(p[0] + 180) / 360 * DUNIA, (0.5 - Math.log((1 + s) / (1 - s)) / (4 * Math.PI)) * DUNIA];
}

const cacheZoom = new Map<string, Promise<number>>();
/**
 * Zoom terdalam yang benar-benar punya citra di titik ini.
 *
 * Di banyak wilayah Esri belum punya citra zoom 19; ubin yang diminta
 * dijawab gambar abu "Map data not yet available" — dan gambar itulah
 * yang tampil saat peta diperbesar. Dengan ?blankTile=false Esri
 * menjawab 404, jadi zoom terdalamnya dapat dicari dengan satu-dua
 * permintaan. Penyedia lain dianggap lengkap sampai zoomMaks.
 */
export function zoomTersedia(templat: string, bujur: number, lintang: number, zoomMaks: number): Promise<number> {
  if (!/arcgis(online)?\.com/i.test(templat)) return Promise.resolve(zoomMaks);
  const kunci = `${templat}|${bujur.toFixed(3)}|${lintang.toFixed(3)}|${zoomMaks}`;
  if (!cacheZoom.has(kunci)) {
    cacheZoom.set(kunci, (async () => {
      const terendah = Math.max(10, zoomMaks - 5);
      for (let z = zoomMaks; z > terendah; z--) {
        const [px, py] = mercator([bujur, lintang]);
        const t = 256 * 2 ** (Z0 - z);
        const url = templat.replace('{z}', String(z)).replace('{x}', String(Math.floor(px / t))).replace('{y}', String(Math.floor(py / t)));
        try {
          const r = await fetch(`${url}${url.includes('?') ? '&' : '?'}blankTile=false`, { mode: 'cors', credentials: 'omit' });
          if (r.ok) return z;
        } catch { /* tidak terjangkau atau 404 tanpa CORS: coba zoom di bawahnya */ }
      }
      return terendah;
    })());
  }
  return cacheZoom.get(kunci)!;
}

export type Proyeksi = { ke: (p: number[]) => [number, number]; skala: number; sudut: number; c: [number, number]; kotak: { x: number; y: number; w: number; h: number } };

/**
 * Proyeksi yang memuat seluruh titik ke kotak kanvas, diputar sudut (radian)
 * supaya deret kavling mendatar. Jarak dalam meter per piksel kanvas
 * tersedia lewat `skala` (piksel dunia z22 → piksel kanvas).
 */
export function proyeksi(titik: number[][], kotak: { x: number; y: number; w: number; h: number }, sudut: number, tepi = 0.08): Proyeksi | null {
  if (!titik.length) return null;
  const m = titik.map(mercator);
  const c: [number, number] = [m.reduce((a, p) => a + p[0], 0) / m.length, m.reduce((a, p) => a + p[1], 0) / m.length];
  const cos = Math.cos(-sudut), sin = Math.sin(-sudut);
  const putar = (p: [number, number]): [number, number] => { const dx = p[0] - c[0], dy = p[1] - c[1]; return [dx * cos - dy * sin, dx * sin + dy * cos]; };
  let x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
  for (const p of m.map(putar)) { x0 = Math.min(x0, p[0]); x1 = Math.max(x1, p[0]); y0 = Math.min(y0, p[1]); y1 = Math.max(y1, p[1]); }
  const lebar = Math.max(x1 - x0, 1), tinggi = Math.max(y1 - y0, 1);
  const skala = Math.min(kotak.w / lebar, kotak.h / tinggi) * (1 - tepi * 2);
  const ox = kotak.x + kotak.w / 2 - ((x0 + x1) / 2) * skala;
  const oy = kotak.y + kotak.h / 2 - ((y0 + y1) / 2) * skala;
  return { ke: (p) => { const r = putar(mercator(p)); return [ox + r[0] * skala, oy + r[1] * skala]; }, skala, sudut, c: [c[0] + ((x0 + x1) / 2) * Math.cos(sudut) - ((y0 + y1) / 2) * Math.sin(sudut), c[1] + ((x0 + x1) / 2) * Math.sin(sudut) + ((y0 + y1) / 2) * Math.cos(sudut)], kotak };
}

/** Sudut deret kavling (sisi berbobot panjangnya, modulo 90°, ketelitian 0,1°) — diputar sebaliknya, deret menjadi mendatar. */
export function sudutDeret(poligon: number[][][]): number {
  const hitung = new Map<number, number>();
  for (const cincin of poligon.slice(0, 60)) {
    for (let i = 0; i < cincin.length - 1; i++) {
      const a = mercator(cincin[i]), b = mercator(cincin[i + 1]);
      const pjg = Math.hypot(b[0] - a[0], b[1] - a[1]);
      if (pjg <= 0) continue;
      let s = Math.atan2(b[1] - a[1], b[0] - a[0]);
      s = ((s % (Math.PI / 2)) + Math.PI / 2) % (Math.PI / 2);
      if (s > Math.PI / 4) s -= Math.PI / 2;
      const kunci = Math.round(s * 1800 / Math.PI);
      hitung.set(kunci, (hitung.get(kunci) ?? 0) + pjg);
    }
  }
  let terbaik = 0, bobot = -1;
  hitung.forEach((v, k) => { if (v > bobot) { bobot = v; terbaik = k; } });
  return terbaik * Math.PI / 1800;
}

/**
 * Ubin citra satelit di bawah poligon, mengikuti proyeksi yang sama.
 * @return true bila sedikitnya satu ubin tergambar
 */
export async function gambarSatelit(ctx: Ctx, pr: Proyeksi, templat: string, zoomMaks: number): Promise<boolean> {
  const { kotak, skala, sudut, c } = pr;
  const z = Math.max(1, Math.min(zoomMaks, Math.round(Z0 + Math.log2(skala) + 0.6)));
  const T = 256 * 2 ** (Z0 - z);
  // Sudut kotak kanvas → piksel dunia, untuk tahu ubin mana yang terlihat.
  const pusatK = [kotak.x + kotak.w / 2, kotak.y + kotak.h / 2];
  const balik = (q: number[]): [number, number] => {
    const dx = (q[0] - pusatK[0]) / skala, dy = (q[1] - pusatK[1]) / skala;
    return [c[0] + dx * Math.cos(sudut) - dy * Math.sin(sudut), c[1] + dx * Math.sin(sudut) + dy * Math.cos(sudut)];
  };
  const sudutK = [[kotak.x, kotak.y], [kotak.x + kotak.w, kotak.y], [kotak.x, kotak.y + kotak.h], [kotak.x + kotak.w, kotak.y + kotak.h]].map(balik);
  const tx0 = Math.floor(Math.min(...sudutK.map(p => p[0])) / T), tx1 = Math.floor(Math.max(...sudutK.map(p => p[0])) / T);
  const ty0 = Math.floor(Math.min(...sudutK.map(p => p[1])) / T), ty1 = Math.floor(Math.max(...sudutK.map(p => p[1])) / T);
  if ((tx1 - tx0 + 1) * (ty1 - ty0 + 1) > 120) return false;

  const tugas: Promise<[number, number, HTMLImageElement | null]>[] = [];
  for (let x = tx0; x <= tx1; x++) {
    for (let y = ty0; y <= ty1; y++) {
      const url = templat.replace('{z}', String(z)).replace('{x}', String(x)).replace('{y}', String(y));
      tugas.push(muatGambar(url).then(img => [x, y, img]));
    }
  }
  const ubin = await Promise.all(tugas);
  ctx.save();
  ctx.beginPath();
  ctx.rect(kotak.x, kotak.y, kotak.w, kotak.h);
  ctx.clip();
  ctx.translate(pusatK[0], pusatK[1]);
  ctx.scale(skala, skala);
  ctx.rotate(-sudut);
  ctx.translate(-c[0], -c[1]);
  let ada = 0;
  for (const [x, y, img] of ubin) {
    if (!img) continue;
    // Tumpang 0,5 piksel kanvas supaya sambungan ubin tidak tampak sebagai garis.
    const lebih = 0.6 / skala;
    ctx.drawImage(img, x * T - lebih, y * T - lebih, T + lebih * 2, T + lebih * 2);
    ada++;
  }
  ctx.restore();
  return ada > 0;
}

export function jalurGeo(ctx: Ctx, g: Geo, pr: Proyeksi) {
  ctx.beginPath();
  if (g.type === 'Polygon') {
    for (const cincin of g.coordinates) {
      cincin.forEach((p, i) => { const [x, y] = pr.ke(p); if (i) ctx.lineTo(x, y); else ctx.moveTo(x, y); });
      ctx.closePath();
    }
  } else if (g.type === 'LineString') {
    g.coordinates.forEach((p, i) => { const [x, y] = pr.ke(p); if (i) ctx.lineTo(x, y); else ctx.moveTo(x, y); });
  }
}

/** Titik tengah cincin luar dalam koordinat kanvas, lebar dan tinggi kotak pembatasnya, dan sisi terpendeknya. */
export function pusatGeo(g: Geo, pr: Proyeksi): { x: number; y: number; w: number; h: number; sisi: number } | null {
  const titik = g.type === 'Polygon' ? g.coordinates[0].slice(0, -1) : g.type === 'LineString' ? g.coordinates : [g.coordinates];
  if (!titik.length) return null;
  const k = titik.map(p => pr.ke(p));
  const xs = k.map(p => p[0]), ys = k.map(p => p[1]);
  const w = Math.max(...xs) - Math.min(...xs), h = Math.max(...ys) - Math.min(...ys);
  return { x: xs.reduce((a, v) => a + v, 0) / xs.length, y: ys.reduce((a, v) => a + v, 0) / ys.length, w, h, sisi: Math.min(w, h) };
}
