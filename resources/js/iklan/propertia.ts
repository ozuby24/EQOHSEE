/**
 * Templat iklan PROPERTIA — kartu LinkedIn dari data proyek.
 *
 * Setiap angka di kartu berasal dari data: unit tersisa dari status
 * kavling, angsuran dari simulasi KPR (DP 10%, 20 tahun, bunga bank
 * termurah yang aktif), progres dari tahapan pembangunan, site plan dari
 * poligon KMZ. Yang diketik tangan hanya judul pengganti dan kontak.
 *
 * Foto berjenis render/ilustrasi memunculkan catatan "Gambar ilustrasi"
 * di kartu — kebiasaan iklan properti yang menjaga materi promosi tetap
 * jujur terhadap rumah yang akan diserahkan.
 */
import {
  bungkus, butiran, font, gambarSatelit, gradienLinear, HURUF, jalurGeo, kotakBulat, muatGambar, pasUkuran, pil, proyeksi, pusatGeo,
  rgba, rupiahPendek, sampul, sudutDeret, zoomTersedia, type Ctx, type Geo,
} from './kanvas';

export type Palet = { kunci: string; nama: string; gelap: string; aksen: string; kertas: string; tinta: string };
export const PALET: Palet[] = [
  { kunci: 'samudra', nama: 'Navy & Mint', gelap: '#0A1F3C', aksen: '#3DDC97', kertas: '#F4F1EA', tinta: '#0A1F3C' },
  { kunci: 'hutan', nama: 'Hijau Hutan', gelap: '#0E2F25', aksen: '#D4F26A', kertas: '#F1EFE4', tinta: '#0E2F25' },
  { kunci: 'terakota', nama: 'Terakota', gelap: '#3A1D14', aksen: '#F4A259', kertas: '#F7EFE6', tinta: '#3A1D14' },
  { kunci: 'grafit', nama: 'Grafit & Kuning', gelap: '#16181D', aksen: '#FFD166', kertas: '#F2F2EF', tinta: '#16181D' },
];

export type KunciTemplat = 'unit' | 'progres' | 'siteplan' | 'momen';
export const TEMPLAT: { kunci: KunciTemplat; nama: string; ket: string }[] = [
  { kunci: 'unit', nama: 'Unit Tersedia', ket: 'Satu tipe rumah: foto, spesifikasi, harga, angsuran, sisa unit' },
  { kunci: 'progres', nama: 'Progres Pembangunan', ket: 'Laporan bulanan: rata-rata progres, unit dibangun, siap huni' },
  { kunci: 'siteplan', nama: 'Site Plan', ket: 'Kavling berwarna status di atas denah atau citra satelit' },
  { kunci: 'momen', nama: 'Momen Kegiatan', ket: 'Kolase foto kegiatan: serah terima, open house, akad' },
];

export type Tipe = { nama: string; luas_tanah: number | null; luas_bangunan: number | null; kamar_tidur: number | null; kamar_mandi: number | null;
  lantai: number | null; harga: number; unit: number; tersedia: number; angsuran: number; kode: string[] };
export type FotoIklan = { id: number; url: string | null; judul: string; kategori: string; jenis: string; tanggal: string | null;
  lebar: number | null; tinggi: number | null; kavling: string | null; keterangan: string | null };
export type FiturPeta = { nama: string; kategori: string; kavling: string | null; status: string | null; luas: number | null; geometri: Geo };
export type InfoProyek = { nama: string; kota: string | null; alamat: string | null; status: string | null; kavling: number; tersedia: number; terjual: number;
  booking: number; siapHuni: number; dibangun: number; progresRata: number; selesaiBangun: number; tahap: Record<string, number> };
export type Ubin = { satelit: string; atribusi: string; zoomMaks: number } | null;

export type DataIklan = {
  templat: KunciTemplat; palet: Palet; info: InfoProyek; bunga: number; tipe: Tipe | null; foto: FotoIklan | null; fotoMomen: FotoIklan[];
  judul: string; kontak: string; bulan: string; peta: FiturPeta[]; warnaStatus: Record<string, string>; warnaKategori: Record<string, string>;
  latarPeta: 'denah' | 'satelit'; ubin: Ubin;
};

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
export const bulanIni = () => { const d = new Date(); return `${BULAN[d.getMonth()]} ${d.getFullYear()}`; };
export const tanggalPanjang = (s: string | null) => (s ? `${Number(s.slice(8, 10))} ${BULAN[Number(s.slice(5, 7)) - 1]} ${s.slice(0, 4)}` : '');
const angka = (v: number, d = 0) => v.toLocaleString('id-ID', { maximumFractionDigits: d, minimumFractionDigits: 0 });
export function rupiahKata(v: number): string {
  if (v >= 1e9) return `Rp ${angka(v / 1e9, 2)} miliar`;
  if (v >= 1e6) return `Rp ${angka(v / 1e6, v >= 1e8 ? 0 : 1)} juta`;
  return `Rp ${angka(v)}`;
}
const ilustrasi = (f: FotoIklan | null | undefined) => !!f && f.jenis !== 'Foto Lapangan';
const lokasi = (i: InfoProyek) => [i.nama, i.kota].filter(Boolean).join(' · ');
const luasKawasan = (d: DataIklan) => d.peta.filter(f => f.kategori === 'Batas Kawasan').reduce((a, f) => a + (f.luas ?? 0), 0);

/* ═══════════ tata letak ═══════════ */

type Kotak = { x: number; y: number; w: number; h: number };
type Tata = { lanskap: boolean; kotak: boolean; k: number; pad: number; W: number; H: number };
const tata = (W: number, H: number): Tata => {
  const lanskap = W / H > 1.4;
  const kotak = !lanskap && H / W < 1.1;
  return { lanskap, kotak, k: lanskap ? 0.64 : kotak ? 0.88 : 1, pad: lanskap ? 44 : kotak ? 56 : 64, W, H };
};

function alis(ctx: Ctx, teks: string, x: number, y: number, warna: string, ukuran: number, kanan = false) {
  font(ctx, ukuran, 800, HURUF.isi, { jarak: ukuran * 0.14 });
  ctx.fillStyle = warna;
  ctx.textAlign = kanan ? 'right' : 'left';
  ctx.fillText(teks.toUpperCase(), x, y);
  ctx.textAlign = 'left';
}

/** Tombol ajakan di dasar kartu. */
function ajakan(ctx: Ctx, teks: string, b: Kotak, p: Palet, ukuran: number) {
  kotakBulat(ctx, b.x, b.y, b.w, b.h, b.h / 2);
  ctx.fillStyle = p.aksen;
  ctx.fill();
  font(ctx, ukuran, 800, HURUF.isi);
  ctx.fillStyle = p.gelap;
  ctx.textBaseline = 'middle';
  const baris = bungkus(ctx, teks, b.w - b.h * 1.6, 1)[0] ?? '';
  ctx.fillText(baris, b.x + b.h * 0.55, b.y + b.h / 2 + 1);
  // panah
  const ax = b.x + b.w - b.h * 0.62, ay = b.y + b.h / 2;
  ctx.strokeStyle = p.gelap; ctx.lineWidth = Math.max(3, ukuran * 0.14); ctx.lineCap = 'round'; ctx.lineJoin = 'round';
  ctx.beginPath(); ctx.moveTo(ax - ukuran * 0.55, ay); ctx.lineTo(ax + ukuran * 0.35, ay);
  ctx.moveTo(ax, ay - ukuran * 0.36); ctx.lineTo(ax + ukuran * 0.38, ay); ctx.lineTo(ax, ay + ukuran * 0.36); ctx.stroke();
  ctx.textBaseline = 'alphabetic';
}

function catatanKaki(ctx: Ctx, teks: string, x: number, y: number, lebar: number, warna: string, ukuran: number) {
  if (!teks) return;
  font(ctx, ukuran, 500, HURUF.isi);
  ctx.fillStyle = warna;
  bungkus(ctx, teks, lebar, 2).forEach((b, i) => ctx.fillText(b, x, y + i * ukuran * 1.35));
}

/** Latar tanpa foto: warna gelap, butiran, dan kisi tipis seperti gambar kerja. */
function latarPolos(ctx: Ctx, b: Kotak, p: Palet) {
  ctx.fillStyle = gradienLinear(ctx, b.x, b.y, b.x + b.w, b.y + b.h, [[0, p.gelap], [1, rgba(p.gelap, 0.92)]]);
  ctx.fillRect(b.x, b.y, b.w, b.h);
  ctx.strokeStyle = rgba(p.aksen, 0.07);
  ctx.lineWidth = 1;
  for (let x = b.x; x < b.x + b.w; x += 54) { ctx.beginPath(); ctx.moveTo(x, b.y); ctx.lineTo(x, b.y + b.h); ctx.stroke(); }
  for (let y = b.y; y < b.y + b.h; y += 54) { ctx.beginPath(); ctx.moveTo(b.x, y); ctx.lineTo(b.x + b.w, y); ctx.stroke(); }
  butiran(ctx, b.x, b.y, b.w, b.h, 'rgba(255,255,255,0.05)', Math.round(b.w * b.h / 500));
}

async function foto(url: string | null | undefined) {
  return url ? muatGambar(url) : null;
}

/* ═══════════ 1. Unit Tersedia ═══════════ */

async function gambarUnit(ctx: Ctx, W: number, H: number, d: DataIklan) {
  const t = tata(W, H);
  const p = d.palet;
  const tipe = d.tipe;
  const img = await foto(d.foto?.url);
  const fb: Kotak = t.lanskap ? { x: 0, y: 0, w: Math.round(W * 0.5), h: H } : { x: 0, y: 0, w: W, h: Math.round(H * (t.kotak ? 0.46 : 0.53)) };
  const pb: Kotak = t.lanskap ? { x: fb.w, y: 0, w: W - fb.w, h: H } : { x: 0, y: fb.h, w: W, h: H - fb.h };

  // foto
  if (img) sampul(ctx, img, fb.x, fb.y, fb.w, fb.h, 0.5, 0.58);
  else latarPolos(ctx, fb, p);
  ctx.fillStyle = gradienLinear(ctx, 0, fb.y, 0, fb.y + fb.h * 0.42, [[0, 'rgba(0,0,0,0.5)'], [1, 'rgba(0,0,0,0)']]);
  ctx.fillRect(fb.x, fb.y, fb.w, fb.h * 0.42);

  // panel
  ctx.fillStyle = p.gelap;
  ctx.fillRect(pb.x, pb.y, pb.w, pb.h);
  butiran(ctx, pb.x, pb.y, pb.w, pb.h, 'rgba(255,255,255,0.04)', Math.round(pb.w * pb.h / 650));
  ctx.fillStyle = p.aksen;
  if (t.lanskap) ctx.fillRect(pb.x, 0, 8, H); else ctx.fillRect(0, pb.y, W, 8);

  const k = t.k, pad = t.pad;
  const wLokasi = pil(ctx, lokasi(d.info).toUpperCase() || 'PROPERTI', fb.x + pad * 0.75, fb.y + pad * 0.75, { latar: rgba(p.gelap, 0.72), warna: '#fff', ukuran: Math.round(21 * k + 2), berat: 800, jarak: 2.4 * k });
  if (tipe && tipe.tersedia > 0) {
    const teksSisa = tipe.tersedia <= 10 ? `TINGGAL ${tipe.tersedia} UNIT` : `${tipe.tersedia} UNIT TERSEDIA`;
    const uSisa = Math.round(24 * k + 2);
    font(ctx, uSisa, 900, HURUF.isi, { jarak: 1.5 * k });
    const wSisa = ctx.measureText(teksSisa).width + uSisa * 1.7;
    // Tidak muat di samping label lokasi (format lanskap): pindah ke pojok kiri bawah foto.
    const muatAtas = fb.x + pad * 0.75 + wLokasi + 16 + wSisa <= fb.x + fb.w - pad * 0.75;
    pil(ctx, teksSisa, muatAtas ? fb.x + fb.w - pad * 0.75 : fb.x + pad * 0.75, muatAtas ? fb.y + pad * 0.75 : fb.y + fb.h - pad * 0.75 - uSisa * 2.05,
      { latar: p.aksen, warna: p.gelap, ukuran: uSisa, berat: 900, jarak: 1.5 * k, kanan: muatAtas });
  }

  const x = pb.x + pad, lebar = pb.w - pad * 2;
  if (!tipe) {
    font(ctx, 48 * k, 800, HURUF.judul);
    ctx.fillStyle = '#fff';
    ctx.fillText('Pilih tipe rumah', x, pb.y + pad + 40 * k);
    return;
  }

  /* Disusun dari bawah ke atas: catatan kaki, ajakan, harga, lalu judul
     mengisi sisa ruang — judul yang mengecil lebih baik daripada catatan
     simulasi KPR yang terpotong. */
  const catatan = [tipe.angsuran > 0 ? `*Simulasi KPR DP 10%, tenor 20 tahun, bunga ${angka(d.bunga, 2)}%; dapat berbeda per bank.` : '',
    ilustrasi(d.foto) ? 'Gambar ilustrasi.' : ''].filter(Boolean).join(' ');
  const uKaki = Math.round(16 * k + 2);
  font(ctx, uKaki, 500, HURUF.isi);
  const barisKaki = catatan ? bungkus(ctx, catatan, lebar, 2) : [];
  const yKakiAkhir = pb.y + pb.h - pad * 0.62;
  const yKakiAwal = yKakiAkhir - Math.max(0, barisKaki.length - 1) * uKaki * 1.35;
  const tAjak = Math.round(74 * k + 6);
  const yAjak = (barisKaki.length ? yKakiAwal - uKaki - 16 * k : yKakiAkhir) - tAjak;
  const uHarga = Math.round(78 * k);
  const yHarga = yAjak - 30 * k;
  const yLabel = yHarga - uHarga * 0.86 - 18 * k;
  const yGaris = yLabel - 36 * k;

  let y = pb.y + pad * (t.lanskap ? 1.05 : 0.95);
  alis(ctx, 'Siap dipilih', x, y, p.aksen, Math.round(21 * k + 2));
  y += 16 * k;
  const uSpek = Math.round(22 * k + 2), tSpek = uSpek * 2;
  const judul = d.judul.trim() || tipe.nama;
  const ruang = yGaris - 28 * k - y;
  let uJ = Math.round(118 * k), bJ: string[] = [];
  for (; uJ >= Math.round(52 * k); uJ -= 2) {
    font(ctx, uJ, 800, HURUF.judul, { padat: true });
    bJ = bungkus(ctx, judul, lebar, 2);
    if (bungkus(ctx, judul, lebar, 99).length <= 2 && uJ * 0.9 + (bJ.length - 1) * uJ * 0.98 + uJ * 0.26 + 16 * k + tSpek <= ruang) break;
  }
  ctx.fillStyle = '#fff';
  bJ.forEach((b, i) => ctx.fillText(b, x, y + uJ * 0.9 + i * uJ * 0.98));
  y += uJ * 0.9 + (bJ.length - 1) * uJ * 0.98 + uJ * 0.26 + 16 * k;

  // spesifikasi
  const spek = [tipe.luas_tanah ? `LT ${tipe.luas_tanah} m²` : null, tipe.luas_bangunan ? `LB ${tipe.luas_bangunan} m²` : null,
    tipe.kamar_tidur ? `${tipe.kamar_tidur} KT` : null, tipe.kamar_mandi ? `${tipe.kamar_mandi} KM` : null, tipe.lantai && tipe.lantai > 1 ? `${tipe.lantai} lantai` : null].filter(Boolean) as string[];
  let sx = x;
  for (const s of spek) {
    font(ctx, uSpek, 700, HURUF.isi);
    const w = ctx.measureText(s).width + uSpek * 1.7;
    if (sx + w > x + lebar) break;
    pil(ctx, s, sx, y, { latar: 'transparent', garis: 'rgba(255,255,255,0.38)', warna: '#fff', ukuran: uSpek, berat: 700, tinggi: tSpek });
    sx += w + 10 * k;
  }

  // kavling yang masih tersedia untuk tipe ini, bila ruangnya ada
  const yKode = y + tSpek + 54 * k;
  if (tipe.kode.length && yKode + 26 * k < yGaris - 22 * k) {
    alis(ctx, 'Kavling tersedia', x, yKode, 'rgba(255,255,255,0.55)', Math.round(16 * k + 2));
    font(ctx, Math.round(24 * k + 2), 700, HURUF.isi);
    ctx.fillStyle = '#fff';
    const lebih = tipe.tersedia - tipe.kode.length;
    ctx.fillText(bungkus(ctx, tipe.kode.join('  ·  ') + (lebih > 0 ? `  +${lebih}` : ''), lebar, 1)[0] ?? '', x, yKode + 36 * k);
  }

  // harga & angsuran
  ctx.strokeStyle = 'rgba(255,255,255,0.16)'; ctx.lineWidth = 2;
  ctx.beginPath(); ctx.moveTo(x, yGaris); ctx.lineTo(x + lebar, yGaris); ctx.stroke();
  const kolomKanan = x + lebar * 0.54;
  alis(ctx, 'Harga mulai', x, yLabel, 'rgba(255,255,255,0.62)', Math.round(18 * k + 2));
  if (tipe.angsuran > 0) alis(ctx, 'Angsuran ±*', kolomKanan, yLabel, 'rgba(255,255,255,0.62)', Math.round(18 * k + 2));
  font(ctx, uHarga, 800, HURUF.judul, { padat: true });
  ctx.fillStyle = p.aksen;
  ctx.fillText(rupiahPendek(tipe.harga), x, yHarga);
  if (tipe.angsuran > 0) {
    font(ctx, Math.round(54 * k), 800, HURUF.judul, { padat: true });
    ctx.fillStyle = '#fff';
    const a = rupiahPendek(tipe.angsuran);
    ctx.fillText(a, kolomKanan, yHarga);
    const wa = ctx.measureText(a).width;
    font(ctx, Math.round(25 * k), 600, HURUF.isi);
    ctx.fillStyle = 'rgba(255,255,255,0.75)';
    ctx.fillText('/bulan', kolomKanan + wa + 8, yHarga);
  }

  ajakan(ctx, d.kontak.trim() ? `Jadwalkan survei · ${d.kontak.trim()}` : 'Kirim pesan untuk jadwal survei lokasi', { x, y: yAjak, w: lebar, h: tAjak }, p, Math.round(26 * k + 3));
  font(ctx, uKaki, 500, HURUF.isi);
  ctx.fillStyle = 'rgba(255,255,255,0.5)';
  barisKaki.forEach((b, i) => ctx.fillText(b, x, yKakiAwal + i * uKaki * 1.35));
}

/* ═══════════ 2. Progres Pembangunan ═══════════ */

async function gambarProgres(ctx: Ctx, W: number, H: number, d: DataIklan) {
  const t = tata(W, H), p = d.palet, k = t.k, pad = t.pad, i = d.info;
  const img = await foto(d.foto?.url);
  if (img) {
    sampul(ctx, img, 0, 0, W, H, 0.5, 0.5);
    ctx.fillStyle = gradienLinear(ctx, 0, 0, 0, H, [[0, rgba(p.gelap, 0.6)], [0.3, rgba(p.gelap, 0.3)], [0.55, rgba(p.gelap, 0.86)], [1, rgba(p.gelap, 0.97)]]);
    ctx.fillRect(0, 0, W, H);
  } else {
    latarPolos(ctx, { x: 0, y: 0, w: W, h: H }, p);
    // Siluet site plan di pojok kanan atas — tidak menimpa angka besarnya.
    const bidang = d.peta.filter(f => f.geometri.type === 'Polygon' && f.kategori !== 'Batas Kawasan');
    if (bidang.length && !t.lanskap) {
      const kotak = t.lanskap ? { x: W * 0.55, y: H * 0.1, w: W * 0.42, h: H * 0.5 } : { x: W * 0.42, y: H * (t.kotak ? 0.1 : 0.12), w: W * 0.54, h: H * (t.kotak ? 0.34 : 0.32) };
      const sudut = sudutDeret(bidang.filter(f => f.kategori === 'Kavling').map(f => (f.geometri as { coordinates: number[][][] }).coordinates[0]));
      const pr = proyeksi(bidang.flatMap(f => (f.geometri as { coordinates: number[][][] }).coordinates[0]), kotak, sudut, 0.02);
      if (pr) for (const f of bidang) {
        jalurGeo(ctx, f.geometri, pr);
        if (f.kategori === 'Kavling' && f.status && ['Siap Huni', 'Terjual', 'SP3K'].includes(f.status)) { ctx.fillStyle = rgba(p.aksen, 0.16); ctx.fill(); }
        ctx.strokeStyle = rgba(p.aksen, f.kategori === 'Kavling' ? 0.42 : 0.16); ctx.lineWidth = 1.4; ctx.stroke();
      }
    }
  }

  const x = pad, lebar = W - pad * 2;
  alis(ctx, `Update proyek · ${d.bulan}`, x, pad + 20 * k, p.aksen, Math.round(22 * k + 2));
  font(ctx, Math.round(46 * k + 4), 800, HURUF.judul, { padat: true });
  ctx.fillStyle = '#fff';
  const lebarNama = t.lanskap ? W * 0.5 : W * 0.4;
  const bNama = bungkus(ctx, i.nama || 'Proyek', lebarNama, 3);
  bNama.forEach((b, j) => ctx.fillText(b, x, pad + 20 * k + (58 + j * 50) * k + 6));
  if (i.kota) {
    font(ctx, Math.round(25 * k + 2), 500, HURUF.isi);
    ctx.fillStyle = 'rgba(255,255,255,0.75)';
    ctx.fillText(i.kota, x, pad + 20 * k + (58 + bNama.length * 50) * k + 14);
  }

  const persen = Math.max(0, Math.min(100, i.progresRata));
  const statistik = [
    { n: i.dibangun, l: 'rumah sedang dibangun' },
    { n: Math.max(i.siapHuni, i.selesaiBangun), l: 'siap huni' },
    { n: i.terjual + i.booking, l: 'keluarga sudah memilih' },
  ];

  const kolomKiri = t.lanskap ? lebar * 0.5 : lebar;
  const uBesar = t.lanskap ? 180 : t.kotak ? 220 : 270;
  const yAngka = t.lanskap ? H * 0.66 : H * (t.kotak ? 0.6 : 0.6);
  font(ctx, uBesar, 800, HURUF.judul, { padat: true });
  ctx.fillStyle = '#fff';
  ctx.fillText(String(persen), x - uBesar * 0.04, yAngka);
  const wp = ctx.measureText(String(persen)).width;
  font(ctx, Math.round(uBesar * 0.42), 800, HURUF.judul, { padat: true });
  ctx.fillStyle = p.aksen;
  ctx.fillText('%', x + wp + 6, yAngka);
  font(ctx, Math.round(27 * k + 3), 600, HURUF.isi);
  ctx.fillStyle = 'rgba(255,255,255,0.86)';
  const yLabel = yAngka + 46 * k;
  ctx.fillText(d.judul.trim() || 'rata-rata progres rumah yang sudah terjual', x, yLabel);
  const yBar = yLabel + 32 * k;
  kotakBulat(ctx, x, yBar, kolomKiri, 16 * k + 4, 12);
  ctx.fillStyle = 'rgba(255,255,255,0.18)'; ctx.fill();
  kotakBulat(ctx, x, yBar, Math.max(20, kolomKiri * persen / 100), 16 * k + 4, 12);
  ctx.fillStyle = p.aksen; ctx.fill();

  // tiga angka
  const yKaki = H - pad * 0.85;
  if (t.lanskap) {
    const xs = x + lebar * 0.58, ws = lebar * 0.42;
    statistik.forEach((s, j) => {
      const sy = H * 0.3 + j * 112;
      font(ctx, 64, 800, HURUF.judul, { padat: true });
      ctx.fillStyle = j === 1 ? p.aksen : '#fff';
      ctx.fillText(String(s.n), xs, sy);
      font(ctx, 20, 600, HURUF.isi);
      ctx.fillStyle = 'rgba(255,255,255,0.78)';
      ctx.fillText(bungkus(ctx, s.l, ws, 1)[0] ?? '', xs, sy + 30);
    });
  } else {
    const yStat = yBar + 96 * k;
    const wStat = lebar / 3;
    statistik.forEach((s, j) => {
      const sx = x + j * wStat;
      font(ctx, Math.round(78 * k + 4), 800, HURUF.judul, { padat: true });
      ctx.fillStyle = j === 1 ? p.aksen : '#fff';
      ctx.fillText(String(s.n), sx, yStat + 60 * k);
      font(ctx, Math.round(22 * k + 2), 600, HURUF.isi);
      ctx.fillStyle = 'rgba(255,255,255,0.78)';
      bungkus(ctx, s.l, wStat - 18, 2).forEach((b, m) => ctx.fillText(b, sx, yStat + 96 * k + m * 28 * k));
    });
    // tahap pembangunan terbanyak, sebagai pil
    const tahap = Object.entries(i.tahap).sort((a, b) => b[1] - a[1]).slice(0, 5);
    const yTahap = yStat + 170 * k;
    if (tahap.length && yTahap + 18 * k + (21 * k + 2) * 2.05 + 22 * k < yKaki - 26 * k) {
      alis(ctx, 'Sedang dikerjakan', x, yTahap, 'rgba(255,255,255,0.6)', Math.round(17 * k + 2));
      let px = x;
      const uP = Math.round(21 * k + 2);
      for (const [nama, jumlah] of tahap) {
        const teks = `${nama} · ${jumlah}`;
        font(ctx, uP, 700, HURUF.isi);
        const w = ctx.measureText(teks).width + uP * 1.7;
        if (px + w > x + lebar) break;
        pil(ctx, teks, px, yTahap + 18 * k, { latar: 'rgba(255,255,255,0.08)', garis: rgba(p.aksen, 0.45), warna: '#fff', ukuran: uP, berat: 700 });
        px += w + 10 * k;
      }
    }
  }

  ctx.strokeStyle = 'rgba(255,255,255,0.18)'; ctx.lineWidth = 2;
  ctx.beginPath(); ctx.moveTo(x, yKaki - 26 * k); ctx.lineTo(x + lebar, yKaki - 26 * k); ctx.stroke();
  font(ctx, Math.round(19 * k + 2), 600, HURUF.isi);
  ctx.fillStyle = 'rgba(255,255,255,0.72)';
  ctx.fillText(bungkus(ctx, [i.alamat || i.kota, d.kontak.trim()].filter(Boolean).join(' · ') || lokasi(i), lebar, 1)[0] ?? '', x, yKaki + 6 * k);
  if (ilustrasi(d.foto)) alis(ctx, 'Gambar ilustrasi', x + lebar, pad + 20 * k, 'rgba(255,255,255,0.6)', Math.round(15 * k + 2), true);
}

/* ═══════════ 3. Site Plan ═══════════ */

async function gambarSitePlan(ctx: Ctx, W: number, H: number, d: DataIklan): Promise<string | null> {
  const t = tata(W, H), p = d.palet, k = t.k, pad = t.pad, i = d.info;
  const satelit = d.latarPeta === 'satelit' && !!d.ubin;
  const gelap = satelit;
  ctx.fillStyle = gelap ? p.gelap : p.kertas;
  ctx.fillRect(0, 0, W, H);
  if (!gelap) butiran(ctx, 0, 0, W, H, rgba(p.tinta, 0.05), Math.round(W * H / 420));

  const warnaTeks = gelap ? '#fff' : p.tinta;
  const warnaRedup = gelap ? 'rgba(255,255,255,0.72)' : rgba(p.tinta, 0.68);

  // kepala
  const x = t.lanskap ? W * 0.64 + pad * 0.6 : pad;
  const kepalaW = t.lanskap ? W - x - pad * 0.7 : W - pad * 2;
  let y = pad + 18 * k;
  alis(ctx, `Site plan · ${i.nama || 'Proyek'}`, x, y, gelap ? p.aksen : rgba(p.tinta, 0.75), 21 * k + 2);
  const judul = d.judul.trim() || (i.tersedia > 0 ? `${i.tersedia} kavling masih bisa dipilih` : `${i.kavling} kavling di satu kawasan`);
  const uJ = pasUkuran(ctx, judul, kepalaW, t.lanskap ? 4 : 2, Math.round((t.lanskap ? 64 : 92) * (t.lanskap ? 1 : k)), Math.round(40 * k + 8), u => font(ctx, u, 800, HURUF.judul, { padat: true }));
  ctx.fillStyle = warnaTeks;
  const bJ = bungkus(ctx, judul, kepalaW, t.lanskap ? 4 : 2);
  bJ.forEach((b, j) => ctx.fillText(b, x, y + 18 * k + uJ * 0.9 + j * uJ * 0.98));
  y += 18 * k + uJ * 0.9 + (bJ.length - 1) * uJ * 0.98 + uJ * 0.22 + 38 * k;
  const ha = luasKawasan(d);
  font(ctx, Math.round(27 * k + 2), 600, HURUF.isi);
  ctx.fillStyle = warnaRedup;
  const sub = `dari ${i.kavling} kavling${ha ? ` di kawasan ${angka(ha / 10000, 1)} ha` : ''}${i.kota ? `, ${i.kota}` : ''}`;
  const bSub = bungkus(ctx, sub, kepalaW, 3);
  bSub.forEach((b, j) => ctx.fillText(b, x, y + j * 36 * k));
  y += bSub.length * 36 * k;

  /* Bagian bawah dihitung lebih dulu — catatan kaki, ajakan, legenda —
     lalu peta mengisi sisa ruang. Legenda yang terlipat dua baris tidak
     lagi menabrak tombol ajakan. */
  const fitur = d.peta.filter(f => f.geometri);
  const kav = fitur.filter(f => f.kategori === 'Kavling' && f.geometri.type === 'Polygon');
  const hitung: Record<string, number> = {};
  for (const f of kav) if (f.status) hitung[f.status] = (hitung[f.status] ?? 0) + 1;
  const urutStatus = Object.keys(d.warnaStatus).filter(st => hitung[st]);
  const xBawah = t.lanskap ? x : pad, lebarBawah = t.lanskap ? kepalaW : W - pad * 2;
  const uL = Math.round(21 * k + 2), jarakL = 12 * k + 4;
  const legenda: { teks: string; status: string; x: number; baris: number }[] = [];
  {
    let lx = 0, baris = 0;
    font(ctx, uL, 700, HURUF.isi);
    for (const st of urutStatus) {
      const teks = `${st} ${hitung[st]}`;
      const w = ctx.measureText(teks).width + uL * 1.35;
      if (lx > 0 && lx + w > lebarBawah) { lx = 0; baris++; }
      legenda.push({ teks, status: st, x: lx, baris });
      lx += w + jarakL * 2;
    }
  }
  const barisLegenda = legenda.length ? Math.max(...legenda.map(l => l.baris)) + 1 : 0;
  const tinggiBarisL = uL * 1.75;
  const uK = Math.round(15 * k + 2);
  const kaki = [satelit && d.ubin ? d.ubin.atribusi : '', 'Denah ilustratif; ukuran mengikuti gambar surveyor.'].filter(Boolean).join(' · ');
  font(ctx, uK, 500, HURUF.isi);
  const barisKaki = bungkus(ctx, kaki, lebarBawah, 2);
  const yKakiAkhir = H - pad * 0.55;
  const yKakiAwal = yKakiAkhir - (barisKaki.length - 1) * uK * 1.35;
  const tAjak = Math.round(68 * k + 8);
  const yAjak = yKakiAwal - uK - 14 * k - tAjak;
  const yLegenda = t.lanskap ? y + 26 * k : yAjak - 22 * k - barisLegenda * tinggiBarisL;

  // kotak peta
  const petaK: Kotak = t.lanskap
    ? { x: pad * 0.6, y: pad * 0.6, w: W * 0.64 - pad * 0.6, h: H - pad * 1.2 }
    : { x: pad * 0.62, y: y + 10 * k, w: W - pad * 1.24, h: yLegenda - 20 * k - (y + 10 * k) };
  ctx.save();
  kotakBulat(ctx, petaK.x, petaK.y, petaK.w, petaK.h, 30 * k);
  ctx.clip();
  ctx.fillStyle = satelit ? '#1E2B22' : '#E3E9DC';
  ctx.fillRect(petaK.x, petaK.y, petaK.w, petaK.h);

  const muatIni = fitur.filter(f => f.kategori !== 'Batas Kawasan' && f.geometri.type !== 'Point');
  const titik = (muatIni.length ? muatIni : fitur).flatMap(f => f.geometri.type === 'Polygon' ? f.geometri.coordinates[0] : f.geometri.type === 'LineString' ? f.geometri.coordinates : [f.geometri.coordinates]);
  const sudut = sudutDeret(kav.map(f => (f.geometri as { coordinates: number[][][] }).coordinates[0]));
  const pr = proyeksi(titik, petaK, sudut, 0.07);
  let peringatan: string | null = null;

  if (pr) {
    if (satelit && d.ubin) {
      const c = titik.length ? [titik.reduce((a, q) => a + q[0], 0) / titik.length, titik.reduce((a, q) => a + q[1], 0) / titik.length] : [0, 0];
      const zMaks = await zoomTersedia(d.ubin.satelit, c[0], c[1], d.ubin.zoomMaks);
      const ok = await gambarSatelit(ctx, pr, d.ubin.satelit, zMaks);
      if (!ok) peringatan = 'Citra satelit tidak termuat — kartu memakai denah.';
      ctx.fillStyle = 'rgba(6,20,14,0.18)';
      ctx.fillRect(petaK.x, petaK.y, petaK.w, petaK.h);
    }
    const urut = ['Batas Kawasan', 'Jalan', 'Taman', 'Fasum', 'Lainnya', 'Kavling', 'Gerbang'];
    const warnaF = (f: FiturPeta) => f.kategori === 'Kavling' ? (d.warnaStatus[f.status ?? ''] ?? '#94A3B8') : (d.warnaKategori[f.kategori] ?? '#E879F9');
    for (const f of [...fitur].sort((a, b) => urut.indexOf(a.kategori) - urut.indexOf(b.kategori))) {
      const g = f.geometri;
      if (g.type === 'Point') {
        const [px, py] = pr.ke(g.coordinates);
        ctx.beginPath(); ctx.arc(px, py, 9 * k + 2, 0, Math.PI * 2);
        ctx.fillStyle = '#FACC15'; ctx.fill(); ctx.lineWidth = 3; ctx.strokeStyle = satelit ? '#0F172A' : '#fff'; ctx.stroke();
        continue;
      }
      jalurGeo(ctx, g, pr);
      if (f.kategori === 'Batas Kawasan') {
        ctx.setLineDash([14, 10]); ctx.lineWidth = 3; ctx.strokeStyle = satelit ? 'rgba(255,255,255,0.9)' : rgba(p.tinta, 0.55); ctx.stroke(); ctx.setLineDash([]);
        continue;
      }
      if (f.kategori === 'Jalan') { ctx.fillStyle = satelit ? 'rgba(241,245,249,0.55)' : '#FFFFFF'; ctx.fill(); continue; }
      ctx.fillStyle = satelit ? rgba(warnaF(f), f.kategori === 'Kavling' ? 0.78 : 0.6) : warnaF(f);
      if (!satelit && f.kategori !== 'Kavling') ctx.fillStyle = f.kategori === 'Taman' ? '#A8D99A' : f.kategori === 'Fasum' ? '#A9CFF2' : '#E9D5FF';
      ctx.fill();
      ctx.lineWidth = f.kategori === 'Kavling' ? 2.2 : 1.5;
      ctx.strokeStyle = satelit ? 'rgba(255,255,255,0.92)' : '#FFFFFF';
      ctx.stroke();
    }
    // kode kavling & nama fasum
    for (const f of fitur) {
      if (f.geometri.type !== 'Polygon' || !['Kavling', 'Taman', 'Fasum'].includes(f.kategori)) continue;
      const c = pusatGeo(f.geometri, pr);
      if (!c) continue;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      if (f.kategori === 'Kavling') {
        const u = Math.min(17, c.sisi * 0.4);
        if (u < 9) { ctx.textAlign = 'left'; ctx.textBaseline = 'alphabetic'; continue; }
        font(ctx, u, 800, HURUF.isi);
        const kode = (f.kavling || f.nama).replace(/^([A-Z]+)-0(\d)$/, '$1-$2');
        const lebarKode = ctx.measureText(kode).width;
        const tegak = lebarKode > c.w - 6 && lebarKode <= c.h - 6;
        if (tegak || lebarKode <= c.w - 6) {
          ctx.fillStyle = '#fff';
          ctx.save(); ctx.translate(c.x, c.y);
          if (tegak) ctx.rotate(-Math.PI / 2);
          ctx.fillText(kode, 0, 1);
          ctx.restore();
        }
      } else if (c.sisi > 60) {
        // Nama fasum mengecil sampai muat di bidangnya; terlalu sempit, tidak ditulis.
        let u = Math.min(22, c.sisi * 0.18);
        font(ctx, u, 700, HURUF.isi);
        while (u > 11 && ctx.measureText(f.nama).width > c.w - 14) { u -= 1; font(ctx, u, 700, HURUF.isi); }
        if (ctx.measureText(f.nama).width <= c.w - 14) {
          ctx.fillStyle = satelit ? '#fff' : rgba(p.tinta, 0.78);
          ctx.fillText(f.nama, c.x, c.y);
        }
      }
      ctx.textAlign = 'left';
      ctx.textBaseline = 'alphabetic';
    }
    // arah utara
    const ux = petaK.x + petaK.w - 54 * k, uy = petaK.y + 60 * k, r = 26 * k + 4;
    ctx.beginPath(); ctx.arc(ux, uy, r, 0, Math.PI * 2);
    ctx.fillStyle = satelit ? 'rgba(10,20,30,0.6)' : 'rgba(255,255,255,0.92)'; ctx.fill();
    const s = -pr.sudut; // arah utara (0,-1) diputar
    const nx = Math.sin(s), ny = -Math.cos(s);
    ctx.beginPath(); ctx.moveTo(ux + nx * r * 0.7, uy + ny * r * 0.7); ctx.lineTo(ux - ny * r * 0.32, uy + nx * r * 0.32); ctx.lineTo(ux + ny * r * 0.32, uy - nx * r * 0.32); ctx.closePath();
    ctx.fillStyle = '#E11D48'; ctx.fill();
    font(ctx, Math.round(15 * k + 3), 900, HURUF.isi);
    ctx.fillStyle = satelit ? '#fff' : p.tinta; ctx.textAlign = 'center';
    ctx.fillText('U', ux - nx * r * 0.45, uy - ny * r * 0.45 + 6);
    ctx.textAlign = 'left';
    // skala
    const lat = titik.length ? titik.reduce((a, q) => a + q[1], 0) / titik.length : 0;
    const meterPerPx = 156543.03392 * Math.cos(lat * Math.PI / 180) / 2 ** 22 / pr.skala;
    const pilihan = [10, 20, 25, 50, 100, 200, 500];
    const m = pilihan.find(v => v / meterPerPx >= 110) ?? 500;
    const lb = m / meterPerPx;
    const bx = petaK.x + 28 * k, by = petaK.y + petaK.h - 34 * k;
    kotakBulat(ctx, bx - 12, by - 30 * k, lb + 24, 44 * k, 10);
    ctx.fillStyle = satelit ? 'rgba(10,20,30,0.6)' : 'rgba(255,255,255,0.9)'; ctx.fill();
    ctx.fillStyle = satelit ? '#fff' : p.tinta;
    ctx.fillRect(bx, by, lb, 4);
    ctx.fillRect(bx, by - 8, 3, 12); ctx.fillRect(bx + lb - 3, by - 8, 3, 12);
    font(ctx, Math.round(15 * k + 3), 800, HURUF.isi);
    ctx.fillText(`${m} m`, bx, by - 12 * k);
  } else {
    font(ctx, 30 * k, 700, HURUF.isi);
    ctx.fillStyle = rgba(p.tinta, 0.6);
    ctx.fillText('Unggah KMZ batas kavling di Peta Satelit', petaK.x + 40, petaK.y + petaK.h / 2);
  }
  ctx.restore();

  // legenda & kaki
  font(ctx, uL, 700, HURUF.isi);
  for (const l of legenda) {
    const lx = xBawah + l.x, ly = yLegenda + l.baris * tinggiBarisL;
    kotakBulat(ctx, lx, ly, uL * 0.95, uL * 0.95, 5);
    ctx.fillStyle = d.warnaStatus[l.status]; ctx.fill();
    ctx.fillStyle = warnaTeks;
    ctx.textBaseline = 'middle';
    ctx.fillText(l.teks, lx + uL * 1.35, ly + uL * 0.5);
    ctx.textBaseline = 'alphabetic';
  }
  const teksAjak = d.kontak.trim() ? `Pilih kavling saat survei · ${d.kontak.trim()}` : (lebarBawah < 520 ? 'Pilih kavling di lokasi' : 'Pilih kavling Anda langsung di lokasi');
  ajakan(ctx, teksAjak, { x: xBawah, y: yAjak, w: lebarBawah, h: tAjak }, p, Math.round(24 * k + 3));
  font(ctx, uK, 500, HURUF.isi);
  ctx.fillStyle = gelap ? 'rgba(255,255,255,0.5)' : rgba(p.tinta, 0.5);
  const kakiAkhir = peringatan ? bungkus(ctx, 'Denah ilustratif; ukuran mengikuti gambar surveyor.', lebarBawah, 2) : barisKaki;
  kakiAkhir.forEach((b, j) => ctx.fillText(b, xBawah, yKakiAwal + j * uK * 1.35));
  return peringatan;
}

/* ═══════════ 4. Momen Kegiatan ═══════════ */

async function gambarMomen(ctx: Ctx, W: number, H: number, d: DataIklan) {
  const t = tata(W, H), p = d.palet, k = t.k, pad = t.pad;
  const daftar = d.fotoMomen.length ? d.fotoMomen : (d.foto ? [d.foto] : []);
  const gambar = (await Promise.all(daftar.slice(0, 3).map(f => foto(f.url)))).filter(Boolean) as HTMLImageElement[];
  const utama = daftar[0] ?? null;
  const judul = d.judul.trim() || utama?.judul || 'Kegiatan di lokasi proyek';
  const alisTeks = [utama?.kategori, tanggalPanjang(utama?.tanggal ?? null)].filter(Boolean).join(' · ');

  ctx.fillStyle = p.kertas;
  ctx.fillRect(0, 0, W, H);
  butiran(ctx, 0, 0, W, H, rgba(p.tinta, 0.05), Math.round(W * H / 420));

  if (gambar.length <= 1) {
    // satu foto: penuh, teks di atas gradien
    if (gambar[0]) sampul(ctx, gambar[0], 0, 0, W, H, 0.5, 0.45); else latarPolos(ctx, { x: 0, y: 0, w: W, h: H }, p);
    ctx.fillStyle = gradienLinear(ctx, 0, H * 0.38, 0, H, [[0, rgba(p.gelap, 0)], [0.55, rgba(p.gelap, 0.78)], [1, rgba(p.gelap, 0.96)]]);
    ctx.fillRect(0, H * 0.38, W, H * 0.62);
    const lebar = (t.lanskap ? W * 0.7 : W) - pad * 2;
    let y = H - pad * 1.05 - 40 * k;
    font(ctx, Math.round(22 * k + 2), 600, HURUF.isi);
    ctx.fillStyle = 'rgba(255,255,255,0.8)';
    ctx.fillText(lokasi(d.info), pad, y);
    const uJ = pasUkuran(ctx, judul, lebar, 3, Math.round(86 * k), Math.round(44 * k), u => font(ctx, u, 800, HURUF.judul, { padat: true }));
    const bJ = bungkus(ctx, judul, lebar, 3);
    y -= 34 * k + (bJ.length - 1) * uJ * 0.98;
    ctx.fillStyle = '#fff';
    bJ.forEach((b, j) => ctx.fillText(b, pad, y + j * uJ * 0.98));
    alis(ctx, alisTeks || 'Kegiatan', pad, y - uJ * 0.95, p.aksen, Math.round(20 * k + 2));
    if (ilustrasi(utama)) alis(ctx, 'Gambar ilustrasi', W - pad, pad + 10, 'rgba(255,255,255,0.75)', 15 * k + 2, true);
    return;
  }

  // kolase — tinggi mengikuti blok teks yang dihitung dari dasar kartu
  const g = 16 * k + 4;
  let kolase: Kotak = { x: pad * 0.6, y: pad * 0.6, w: W * 0.6, h: H - pad * 1.2 };
  if (!t.lanskap) {
    const lebarT = W - pad * 2;
    const uJt = pasUkuran(ctx, judul, lebarT, 2, Math.round(76 * k), Math.round(36 * k), u => font(ctx, u, 800, HURUF.judul, { padat: true }));
    const nJ = bungkus(ctx, judul, lebarT, 2).length;
    const yAtasTeks = H - pad * 0.62 - 64 * k - 50 * k - (nJ - 1) * uJt * 0.98 - uJt * 0.95 - 26 * k;
    kolase = { x: pad * 0.6, y: pad * 0.6, w: W - pad * 1.2, h: yAtasTeks - 44 * k - pad * 0.6 };
  }
  const r = 24 * k;
  const kotakFoto: Kotak[] = gambar.length === 2
    ? (t.lanskap
      ? [{ x: kolase.x, y: kolase.y, w: kolase.w, h: kolase.h * 0.6 - g / 2 }, { x: kolase.x, y: kolase.y + kolase.h * 0.6 + g / 2, w: kolase.w, h: kolase.h * 0.4 - g / 2 }]
      : [{ x: kolase.x, y: kolase.y, w: kolase.w, h: kolase.h * 0.62 - g / 2 }, { x: kolase.x, y: kolase.y + kolase.h * 0.62 + g / 2, w: kolase.w, h: kolase.h * 0.38 - g / 2 }])
    : [{ x: kolase.x, y: kolase.y, w: kolase.w, h: kolase.h * 0.62 - g / 2 },
      { x: kolase.x, y: kolase.y + kolase.h * 0.62 + g / 2, w: kolase.w / 2 - g / 2, h: kolase.h * 0.38 - g / 2 },
      { x: kolase.x + kolase.w / 2 + g / 2, y: kolase.y + kolase.h * 0.62 + g / 2, w: kolase.w / 2 - g / 2, h: kolase.h * 0.38 - g / 2 }];
  gambar.forEach((img, j) => {
    const b = kotakFoto[j];
    ctx.save(); kotakBulat(ctx, b.x, b.y, b.w, b.h, r); ctx.clip();
    sampul(ctx, img, b.x, b.y, b.w, b.h, 0.5, 0.45);
    ctx.restore();
  });

  const tx = t.lanskap ? kolase.x + kolase.w + pad * 0.7 : pad;
  const lebar = t.lanskap ? W - tx - pad * 0.8 : W - pad * 2;
  const uJ = pasUkuran(ctx, judul, lebar, t.lanskap ? 5 : 2, Math.round((t.lanskap ? 52 : 76) * (t.lanskap ? 1 : k)), Math.round(36 * k), u => font(ctx, u, 800, HURUF.judul, { padat: true }));
  const bJ = bungkus(ctx, judul, lebar, t.lanskap ? 5 : 2);
  // potret/kotak: berlabuh di dasar; lanskap: dari atas kolom kanan
  const ySub = t.lanskap ? pad + 30 + 14 * k + uJ * 0.9 + (bJ.length - 1) * uJ * 0.98 + 42 * k : H - pad * 0.62 - 64 * k;
  const yJudulAkhir = t.lanskap ? ySub - 42 * k : ySub - 50 * k;
  const yJudulAwal = yJudulAkhir - (bJ.length - 1) * uJ * 0.98;
  alis(ctx, alisTeks || 'Kegiatan', tx, yJudulAwal - uJ * 0.95, rgba(p.tinta, 0.7), Math.round(20 * k + 2));
  font(ctx, uJ, 800, HURUF.judul, { padat: true });
  ctx.fillStyle = p.tinta;
  bJ.forEach((b, j) => ctx.fillText(b, tx, yJudulAwal + j * uJ * 0.98));
  font(ctx, Math.round(25 * k + 2), 600, HURUF.isi);
  ctx.fillStyle = rgba(p.tinta, 0.7);
  ctx.fillText(bungkus(ctx, lokasi(d.info), lebar, 1)[0] ?? '', tx, ySub);
  // garis aksen
  ctx.fillStyle = p.gelap;
  ctx.fillRect(tx, H - pad * 0.62 - 6, 72 * k, 8);
  font(ctx, Math.round(19 * k + 2), 700, HURUF.isi);
  ctx.fillStyle = rgba(p.tinta, 0.75);
  if (d.kontak.trim()) ctx.fillText(d.kontak.trim(), tx + 90 * k, H - pad * 0.62 + 2);
  if (daftar.some(ilustrasi)) alis(ctx, 'Gambar ilustrasi', W - pad * 0.8, H - pad * 0.62 + 2, rgba(p.tinta, 0.55), 14 * k + 2, true);
}

/** Gambar satu kartu. @return peringatan untuk pengguna, bila ada */
export async function gambarIklan(ctx: Ctx, W: number, H: number, d: DataIklan): Promise<string | null> {
  ctx.clearRect(0, 0, W, H);
  ctx.textBaseline = 'alphabetic';
  switch (d.templat) {
    case 'unit': await gambarUnit(ctx, W, H, d); return null;
    case 'progres': await gambarProgres(ctx, W, H, d); return null;
    case 'siteplan': return gambarSitePlan(ctx, W, H, d);
    default: await gambarMomen(ctx, W, H, d); return null;
  }
}

/* ═══════════ caption ═══════════ */

export type Nada = 'profesional' | 'hangat' | 'singkat';
export const NADA: { kunci: Nada; nama: string }[] = [
  { kunci: 'profesional', nama: 'Profesional' }, { kunci: 'hangat', nama: 'Hangat' }, { kunci: 'singkat', nama: 'Singkat' },
];

const tagar = (...t: (string | null | undefined)[]) => [...new Set(t.filter(Boolean).map(s => '#' + String(s).replace(/[^A-Za-z0-9]+/g, '')))].filter(s => s.length > 2).join(' ');
const namaTagar = (s: string | null) => (s ? s.split(/\s+/).map(w => w.charAt(0).toUpperCase() + w.slice(1)).join('') : null);

/** Caption LinkedIn: kait di baris pertama (210 karakter pertama yang tampil), angka dari data, 3 tagar. */
export function caption(d: DataIklan, nada: Nada): string {
  const i = d.info;
  const proyek = i.nama || 'proyek kami';
  const kota = i.kota ?? '';
  const ajak = d.kontak.trim() ? `Hubungi ${d.kontak.trim()} untuk jadwal survei.` : 'Kirim pesan untuk jadwal survei lokasi.';
  const tg = tagar(namaTagar(i.nama), kota ? `Rumah${namaTagar(kota)}` : 'RumahBaru', d.templat === 'progres' ? 'ProgresPembangunan' : d.templat === 'siteplan' ? 'SitePlan' : 'Properti');

  if (d.templat === 'unit') {
    const t = d.tipe;
    if (!t) return '';
    const spek = [t.kamar_tidur ? `${t.kamar_tidur} kamar tidur` : null, t.kamar_mandi ? `${t.kamar_mandi} kamar mandi` : null].filter(Boolean).join(' dan ');
    const luas = [t.luas_tanah ? `tanah ${t.luas_tanah} m²` : null, t.luas_bangunan ? `bangunan ${t.luas_bangunan} m²` : null].filter(Boolean).join(', ');
    const angs = t.angsuran > 0 ? `${rupiahKata(t.angsuran)} per bulan` : null;
    const sisa = t.tersedia > 0 ? (t.tersedia <= 10 ? `Tinggal ${t.tersedia} unit untuk tipe ini.` : `${t.tersedia} unit masih tersedia.`) : 'Unit tipe ini sudah terjual semua; kami buka daftar tunggu.';
    if (nada === 'singkat') {
      return [`${t.nama} di ${proyek}${kota ? `, ${kota}` : ''}`, [luas, spek].filter(Boolean).join(' · '), `Mulai ${rupiahKata(t.harga)}${angs ? `, angsuran ± ${angs}` : ''}.`, sisa, '', ajak, '', tg].join('\n');
    }
    if (nada === 'hangat') {
      return [
        angs ? `${angs[0].toUpperCase()}${angs.slice(1)} untuk rumah ${spek || t.nama} di ${kota || proyek}.` : `Rumah ${spek || t.nama} di ${kota || proyek}, mulai ${rupiahKata(t.harga)}.`,
        '',
        `${t.nama} di ${proyek} berdiri di ${luas || 'kavling siap bangun'}. Harganya mulai ${rupiahKata(t.harga)}${angs ? `, dan dengan DP 10% serta tenor 20 tahun simulasi angsurannya sekitar ${angs}` : ''}.`,
        '',
        `${sisa} Kalau Anda atau teman sedang mencari rumah${kota ? ` di ${kota}` : ''}, kabari kami. Tim kami antar keliling kawasan dan unit contohnya.`,
        '', ajak, '', tg,
      ].join('\n');
    }
    return [
      `${t.nama} di ${proyek}: ${sisa.toLowerCase().replace(/\.$/, '')}.`,
      '',
      `Rumah ini punya ${spek || 'ruang yang lega'} di atas ${luas || 'kavling siap bangun'}. Harga mulai ${rupiahKata(t.harga)}.${angs ? ` Dengan DP 10% dan tenor 20 tahun, simulasi KPR-nya sekitar ${angs} (bunga ${angka(d.bunga, 2)}%, dapat berbeda per bank).` : ''}`,
      '',
      i.alamat ? `Lokasinya di ${i.alamat}.` : '',
      ajak, '', tg,
    ].filter((b, j, a) => !(b === '' && a[j - 1] === '')).join('\n');
  }

  if (d.templat === 'progres') {
    const tahap = Object.entries(i.tahap).sort((a, b) => b[1] - a[1]).slice(0, 3).map(([n, j]) => `${n} (${j} unit)`);
    const keluarga = i.terjual + i.booking;
    if (nada === 'singkat') {
      return [`Update ${d.bulan}: rata-rata progres ${i.progresRata}% di ${proyek}.`, `${i.dibangun} rumah dibangun · ${i.siapHuni} siap huni · ${keluarga} keluarga sudah memilih.`, '', tg].join('\n');
    }
    if (nada === 'hangat') {
      return [
        `${keluarga} keluarga sudah memilih ${proyek}, dan rumah mereka terus naik.`,
        '',
        `Per ${d.bulan}, ${i.dibangun} rumah sedang dibangun dan ${i.siapHuni} sudah siap huni. Rata-rata progres rumah yang terjual ${i.progresRata}%.${tahap.length ? ` Tahap terbanyak sekarang: ${tahap.join(', ')}.` : ''}`,
        '',
        'Terima kasih sudah mempercayakan rumah Anda kepada kami. Foto dan laporan berikutnya kami bagikan bulan depan.',
        '', tg,
      ].join('\n');
    }
    return [
      `Update ${d.bulan} dari ${proyek}: rata-rata progres rumah yang sudah terjual mencapai ${i.progresRata}%.`,
      '',
      `${i.dibangun} rumah sedang dibangun, ${i.siapHuni} sudah siap huni.${tahap.length ? ` Tahap dengan unit terbanyak: ${tahap.join(', ')}.` : ''}`,
      '',
      'Kami melaporkan progres setiap bulan supaya pembeli dapat mengikuti rumahnya dari pondasi sampai serah terima kunci.',
      '', tg,
    ].join('\n');
  }

  if (d.templat === 'siteplan') {
    const ha = luasKawasan(d);
    const fasum = d.peta.filter(f => ['Taman', 'Fasum'].includes(f.kategori)).map(f => f.nama.toLowerCase());
    const daftarFasum = fasum.length > 1 ? `${fasum.slice(0, -1).join(', ')}, dan ${fasum[fasum.length - 1]}` : fasum[0];
    const kalimatFasum = daftarFasum ? `Kawasan${ha ? ` ${angka(ha / 10000, 1)} ha` : ''} ini punya ${daftarFasum}.` : '';
    if (nada === 'singkat') {
      return [`${i.tersedia} dari ${i.kavling} kavling di ${proyek} masih tersedia.`, 'Kavling hijau di site plan masih bisa dipilih.', ajak, '', tg].join('\n');
    }
    if (nada === 'hangat') {
      return [
        `Kavling mana yang paling Anda suka? ${i.tersedia} pilihan masih terbuka di ${proyek}.`,
        '',
        `Site plan di atas menunjukkan posisi setiap kavling: yang hijau masih tersedia, warna lain sudah dibooking atau terjual. ${kalimatFasum}`.trim(),
        '',
        `Datang dan pilih langsung di lokasi. ${ajak}`,
        '', tg,
      ].join('\n');
    }
    return [
      `${i.tersedia} dari ${i.kavling} kavling di ${proyek} masih tersedia.`,
      '',
      `Warna di site plan ini menunjukkan status hari ini: hijau masih tersedia, warna lain sudah dibooking atau terjual. ${kalimatFasum}`.trim(),
      '',
      `Anda dapat memilih kavling langsung dari site plan saat survei. ${ajak}`,
      '', tg,
    ].join('\n');
  }

  // momen
  const f = d.fotoMomen[0] ?? d.foto;
  const judul = d.judul.trim() || f?.judul || 'Kegiatan di lokasi';
  const tgl = tanggalPanjang(f?.tanggal ?? null);
  const pembuka: Record<string, string> = {
    'Serah Terima Kunci': `Serah terima kunci${f?.kavling ? ` unit ${f.kavling}` : ''} di ${proyek}${tgl ? `, ${tgl}` : ''}. Selamat menempati rumah baru.`,
    'Progres Konstruksi': `${judul} di ${proyek}${tgl ? `, ${tgl}` : ''}.`,
    'Open House': `${judul}: terima kasih untuk keluarga yang datang ke ${proyek}${tgl ? ` pada ${tgl}` : ''}.`,
    'Akad & Legal': `Akad di ${proyek}${tgl ? `, ${tgl}` : ''}. Terima kasih atas kepercayaannya.`,
    'Survei Lokasi': `${judul}${tgl ? ` (${tgl})` : ''}: calon pembeli berkeliling ${proyek} bersama tim kami.`,
  };
  const pertama = pembuka[f?.kategori ?? ''] ?? `${judul} di ${proyek}${tgl ? `, ${tgl}` : ''}.`;
  const ket = f?.keterangan && !/render|ilustrasi/i.test(f.keterangan) ? f.keterangan : '';
  const tgM = tagar(namaTagar(i.nama), f?.kategori ? namaTagar(f.kategori.replace(/&/g, '')) : 'Kegiatan', kota ? namaTagar(kota) : 'Properti');
  if (nada === 'singkat') return [pertama, ket, '', tgM].filter((b, j, a) => !(b === '' && a[j - 1] === '')).join('\n');
  if (nada === 'hangat') {
    return [pertama, '', ket || `Momen seperti ini yang membuat kami terus membangun ${proyek} dengan teliti.`, '', `Ingin melihat kawasannya langsung? ${ajak}`, '', tgM].join('\n');
  }
  return [pertama, '', ket, ket ? '' : '', `Ikuti halaman ini untuk kabar terbaru dari ${proyek}. ${ajak}`, '', tgM].filter((b, j, a) => !(b === '' && a[j - 1] === '')).join('\n');
}

/** Judul baris Konten Iklan untuk draf yang disimpan dari studio. */
export function judulDraf(d: DataIklan): string {
  if (d.judul.trim()) return d.judul.trim();
  if (d.templat === 'unit' && d.tipe) return `${d.tipe.nama}: ${d.tipe.tersedia} unit tersedia`;
  if (d.templat === 'progres') return `Update proyek ${d.bulan}: progres ${d.info.progresRata}%`;
  if (d.templat === 'siteplan') return `Site plan: ${d.info.tersedia} kavling tersedia`;
  return (d.fotoMomen[0] ?? d.foto)?.judul ?? 'Momen kegiatan';
}
