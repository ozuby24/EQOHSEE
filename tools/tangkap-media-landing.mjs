/**
 * Tangkapan layar aplikasi untuk halaman depan — public/media/terbaru dan
 * public/media/aplikasi (lihat public/media/README.md).
 *
 * ── DIJALANKAN ULANG SETIAP TAMPILAN BERUBAH ──
 *
 * Gambar di halaman depan adalah tangkapan layar ASLI. Begitu logo, warna,
 * atau tata letak berubah, gambar lama memajang aplikasi yang sudah tidak
 * ada — seperti logo segi enam oranye yang masih tampil di sana sesudah
 * identitas baru terpasang (Update 35). Yang disimpan di repositori ini
 * PEMBUATNYA, supaya gambarnya dapat diterbitkan ulang dalam satu perintah.
 *
 * Cara pakai (basis data contoh yang LENGKAP — data contoh + data induk):
 *   php artisan migrate && php artisan demo:pasang
 *   php artisan energi:pasang && php artisan lca:pasang   # faktor emisi bawaan
 *   php artisan serve --port=8128
 *   node tools/tangkap-media-landing.mjs
 *
 * Ubahsuai lewat lingkungan: ALAMAT (bawaan http://127.0.0.1:8128),
 * SUREL / SANDI (bawaan akun penjajal demo:pasang), PERUSAHAAN (id
 * perusahaan contoh yang dipilih, bawaan 1), BULAN (rentang data energi,
 * bawaan bulan lalu), HANYA=terbaru-energi,aplikasi-rdas-a.
 *
 * Laptop: layar 1440×900 @2x → 1280×800. Ponsel: 390×844 @2x → 600×1298,
 * digulir sampai judul kartu berangkanya tepat di bawah bilah atas. WebP
 * mutu 80, disandikan peramban sendiri (canvas) — tanpa pustaka tambahan.
 */
import { chromium, devices } from '/opt/node22/lib/node_modules/playwright/index.mjs';
import { writeFileSync } from 'node:fs';

const ALAMAT = process.env.ALAMAT || 'http://127.0.0.1:8128';
const SUREL = process.env.SUREL || 'demo@contoh.test';
const SANDI = process.env.SANDI || 'rahasia123';
const PERUSAHAAN = process.env.PERUSAHAAN || '1';
const HANYA = (process.env.HANYA || '').split(',').filter(Boolean);

/* Data contoh energi berhenti di hari kemarin; rentang bawaan dasbornya
   bulan berjalan, yang di awal bulan masih kosong. */
const kini = new Date();
const awal = new Date(kini.getFullYear(), kini.getMonth() - 1, 1);
const akhir = new Date(kini.getFullYear(), kini.getMonth(), 0);
const tgl = (d) => d.toISOString().slice(0, 10);
const BULAN = process.env.BULAN || `dari=${tgl(awal)}&sampai=${tgl(akhir)}`;
const TAHUN = `dari=${kini.getFullYear()}-01-01&sampai=${tgl(akhir)}`;

const LAPTOP = [
  ['terbaru/angkat', '/pengangkatan'], ['terbaru/energi', `/energi?${BULAN}`], ['terbaru/karbon', `/karbon?${TAHUN}`],
  ['terbaru/lca', '/lca'], ['terbaru/meranti', '/meranti'], ['terbaru/perancah', '/perancah'],
  ['terbaru/rdas', '/rehab-das'], ['aplikasi/lapangan-laptop', '/hazard'],
];
const PONSEL = [
  ['aplikasi/angkat-a', '/pengangkatan', 'Pengangkatan & kelayakan pesawat angkat'],
  ['aplikasi/angkat-b', '/perancah', 'Status perancah di lapangan'],
  ['aplikasi/energi-a', `/energi?${BULAN}`, 'Kinerja energi operasi'],
  ['aplikasi/energi-b', `/karbon?${TAHUN}`, 'Jejak karbon operasi'],
  ['aplikasi/meranti-a', '/meranti/aktual-pencapaian', 'Capaian keseluruhan'],
  ['aplikasi/meranti-b', '/meranti', 'Monitoring reklamasi & pembibitan'],
  ['aplikasi/rdas-a', '/rehab-das', 'Pemenuhan kewajiban Rehabilitasi DAS'],
  ['aplikasi/rdas-b', '/rehab-das/kewajiban', 'PPKH-01'],
  ['aplikasi/lapangan-a', '/lapangan', null],
  ['aplikasi/lapangan-b', '/lapangan/p2h', null],
];
const dipilih = (nama) => HANYA.length === 0 || HANYA.includes(nama.replace('/', '-'));

const b = await chromium.launch();
const galat = [];

async function masuk(opsi) {
  const ctx = await b.newContext(opsi);
  const p = await ctx.newPage();
  p.on('pageerror', (e) => galat.push(e.message));
  await p.goto(`${ALAMAT}/login`, { waitUntil: 'networkidle' });
  await p.fill('#email', SUREL);
  await p.fill('#password', SANDI);
  await p.click('.ms-tombol');
  await p.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 30000 });
  const token = await p.evaluate(() => document.querySelector('meta[name="csrf-token"]').content);
  await p.request.post(`${ALAMAT}/perusahaan-dilihat`, { form: { _token: token, perusahaan: PERUSAHAAN } });
  return p;
}

async function buka(p, url) {
  // Mode lapangan memasang service worker; jaringannya tidak pernah "sepi".
  if (url.startsWith('/lapangan')) {
    await p.goto(ALAMAT + url, { waitUntil: 'load', timeout: 60000 });
    await p.waitForTimeout(3500);
  } else {
    await p.goto(ALAMAT + url, { waitUntil: 'networkidle' });
    await p.waitForTimeout(1500);
  }
}

/** PNG → WebP berukuran tujuan, disandikan canvas peramban. */
async function simpanWebp(p, png, [w, h], tujuan) {
  const data = await p.evaluate(async ({ src, w, h }) => {
    const img = new Image();
    img.src = src;
    await img.decode();
    const c = Object.assign(document.createElement('canvas'), { width: w, height: h });
    const g = c.getContext('2d');
    g.imageSmoothingQuality = 'high';
    g.drawImage(img, 0, 0, w, h);
    return c.toDataURL('image/webp', 0.8).split(',')[1];
  }, { src: 'data:image/png;base64,' + png.toString('base64'), w, h });
  writeFileSync(`public/media/${tujuan}.webp`, Buffer.from(data, 'base64'));
  console.log(`public/media/${tujuan}.webp`);
}

const laptop = await masuk({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
for (const [tujuan, url] of LAPTOP.filter(([n]) => dipilih(n))) {
  await buka(laptop, url);
  await simpanWebp(laptop, await laptop.screenshot(), [1280, 800], tujuan);
}

const ponsel = await masuk({ ...devices['iPhone 13'], viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });
for (const [tujuan, url, judul] of PONSEL.filter(([n]) => dipilih(n))) {
  await buka(ponsel, url);
  if (judul) {
    const ada = await ponsel.evaluate((t) => {
      const el = [...document.querySelectorAll('h1,h2,h3,h4,p,span,div,dt,strong')]
        .find((e) => e.childElementCount === 0 && e.textContent.trim().startsWith(t));
      if (!el) return false;
      const kepala = [...document.querySelectorAll('header')]
        .find((h) => h.getBoundingClientRect().height > 0 && h.getBoundingClientRect().top <= 0);
      const tinggi = kepala ? Math.max(0, kepala.getBoundingClientRect().bottom) : 64;
      window.scrollBy(0, el.getBoundingClientRect().top - tinggi - 34);
      return true;
    }, judul);
    if (!ada) galat.push(`${tujuan}: judul "${judul}" tidak ditemukan`);
    await ponsel.waitForTimeout(900);
  }
  await simpanWebp(ponsel, await ponsel.screenshot(), [600, 1298], tujuan);
}

await b.close();
if (galat.length) {
  console.error(galat.join('\n'));
  process.exitCode = 1;
}
