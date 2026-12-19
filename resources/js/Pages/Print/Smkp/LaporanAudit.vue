<script setup lang="ts">
/**
 * Laporan Audit Internal Penerapan SMKP Minerba — sistematika laporan yang
 * dikirim ke KaIT 2025 (port DBEST), berpijak pada Lampiran II Kepdirjen
 * Minerba 185.K/37.04/DJB/2019: halaman judul bertumpuk di tengah, 1 latar
 * belakang, 2 gambaran umum (2.3 untuk perusahaan jasa atau bila diisi),
 * 3 lingkup, 4 pelaksanaan & tim auditor, 5 ringkasan & penilaian,
 * 6 lampiran, penutup bertanda tangan tim auditor lalu PJO (perusahaan jasa)
 * dan KTT. Seluruh isi Arial 12 pt spasi 1,5 (kelas .smkp-lap di app.css).
 * Isi dibagi ke lembar A4 berkop dari tinggi yang diukur (lib/susunLembar,
 * mode 'pecah': paragraf, butir, dan baris tabel dibelah per baris teks
 * antarlembar). Gambar laporan (struktur organisasi, KKP, …) disisipkan
 * di letak pilihannya, bernomor urut sepanjang laporan.
 * Blok yang sama dapat diunduh sebagai dokumen Word untuk disunting
 * (lib/wordCetak; `?unduh=word` langsung mengunduhnya).
 */
import { computed, onMounted, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import CetakLayout from '../../../Components/Smkp/CetakLayout.vue';
import Lembar from '../../../Components/Smkp/Lembar.vue';
import BlokCetak from '../../../Components/Smkp/BlokCetak.vue';
import FormTtd from '../../../Components/Smkp/FormTtd.vue';
import Ikon from '../../../Components/Smkp/Ikon.vue';
import { angka, tanggalPanjang } from '../../../smkp/lib/format';
import { potongTeks } from '../../../smkp/lib/halaman';
import { useSusunLembar } from '../../../smkp/lib/susunLembar';
import { B, miring, type BlokCetak as Blok, type Isi, type Kolom } from '../../../smkp/lib/blokCetak';
import type { KopDok, PihakTtd, RingkasAudit, TtdForm } from '../../../smkp/types';
import BlankLayout from '../../../Layouts/BlankLayout.vue';

/* Lembar cetak di luar kerangka aplikasi (konvensi EQOHSEE: Pages/Print + BlankLayout). */
defineOptions({ layout: BlankLayout });

interface Isian {
  singkatan: string; direktur: string; pimpinan_ohse: string; jumlah_pekerja: string;
  status_perusahaan: string; sk_izin: string; wiup: string; legalitas: string; kegiatan: string; penerapan: string;
  satuan_produksi: string; produksi: Array<{ periode: string; jumlah: string }>; pekerja: Array<{ jabatan: string; jumlah: string }>;
  peralatan: Array<{ jenis: string; tipe: string; produktivitas: string; jumlah: string }>;
  area: string[]; distribusi: string; tempat: string; tanggal: string;
}
interface Sub { kode: string; nama: string; teks: string | null; rinci: Array<{ kode: string; nama: string; teks: string }> }
interface Pihak { peran: string; kunci: PihakTtd | null; nama: string }
interface GambarLaporan { src: string; lebar: number; tinggi: number; judul: string; pengantar: string }

const props = defineProps<{
  audit: RingkasAudit;
  isian: Isian;
  /** Sebutan singkat auditi ("PT ABC") — isian laporan atau inisial nama. */
  singkat: string;
  /** Perusahaan jasa: pemberi kerja (induk pemegang IUP); kosong bila tidak tercatat. */
  pemberiKerja: string;
  /** PJO (perusahaan jasa) atau KTT — dari pengesahan Rencana Audit. */
  pimpinan: string;
  jumlahPekerjaTeks: string;
  /** Ruang lingkup Rencana Audit: kelompok area ("Area … :") dan lokasinya. */
  lingkup: Array<{ judul: string; butir: string[] }>;
  periode: string;
  alamatSite: string;
  jumlahPekerja: string;
  pengantar: string;
  distribusi: string[];
  penerapan: Array<{ kode: string; nama: string; sub: Sub[] }>;
  praktik: Array<{ elemen: string; namaElemen: string; kriteria: string; sub: string; subsub: string; uraian: string }>;
  rekap: { skor: number; maks: number; nilai: number; dinilai: number; tingkat: { label: string } };
  elemen: Array<{ kode: string; nama: string; maks: number; nilai: number; skor: number }>;
  temuan: Array<{ nomor: string; kode: string; jenis: string; label: string; uraian: string }>;
  kategori: Record<string, string>;
  hitung: Record<string, number>;
  tim: Array<{ fungsi: string; nama: string; registrasi: string; tandaTangan: boolean; kunci: PihakTtd | null }>;
  /** "Diketahui Oleh": perusahaan jasa PJO lalu KTT pemegang IUP; pemegang IUP KTT (atau PTL). */
  pihakDiketahui: Array<{ peran: string; kunci: PihakTtd; nama: string }>;
  /** Gambar laporan per letak (domisili, kegiatan, lingkup, pelaksanaan), urut unggahan. */
  gambar: Record<string, GambarLaporan[]> | [];
  jasa: boolean;
  ttd: TtdForm;
  dok: KopDok;
  kembali: string;
}>();

const KOSONG = '……';
const pt = computed(() => props.audit.perusahaan.nama);
const isi_ = (v: string | null | undefined) => (v && v.trim() !== '' ? v : KOSONG);

/* ---------- penyusun isi ---------- */
const teks = (isi: Isi, inden: 0 | 1 | 2 = 2, lekat = false, label = false): Blok => ({ k: 'teks', isi, inden, lekat, ...(label ? { label: true } : {}) });
const judul = (tingkat: 1 | 2 | 3, nomor: string | undefined, isi: string): Blok => ({ k: 'judul', tingkat, nomor, isi: miring(isi) });
const kol = (lebar: string, judulKol?: string, opsi: { tengah?: boolean; rata?: boolean } = {}): Kolom => ({ lebar, judul: judulKol === undefined ? undefined : miring(judulKol), ...opsi });
const tabel = (kolom: Kolom[], baris: Isi[][], kepala = true): Blok => ({ k: 'tabel', kolom, baris, kepala });
const daftar = (gaya: '1.' | '•', butir: string[], inden: 0 | 1 | 2, awalan?: string): Blok => ({ k: 'daftar', gaya, inden, awalan, butir: butir.map((t) => ({ isi: [t] })) });
/** Persen ringkas di kalimat tingkat pencapaian: dua desimal tanpa nol di belakang koma. */
const persenRingkas = (n: number) => angka(n, 2).replace(/,?0+$/, '');

/** "1 Januari – 31 Desember 2025" → ["1 Januari 2025", "31 Desember 2025"]; null bila bukan rentang. */
function rentang(t: string): [string, string] | null {
  const m = t.match(/^(.+?)\s*(?:–|—|-|s\.\s?d\.?|s\/d|sampai dengan)\s*(.+)$/i);
  if (!m) return null;
  let a = m[1].trim();
  const b = m[2].trim();
  const th = b.match(/\b(\d{4})$/);
  if (th && !/\b\d{4}$/.test(a)) a = `${a} ${th[1]}`;
  return [a, b];
}
/** Periode penilaian gaya Laporan KaIT 2025: "sejak periode 01 Januari 2025 sampai dengan 30 November 2025". */
const periodeKalimat = (t: string) => {
  const r = rentang(t.trim());
  return r ? `sejak periode ${r[0]} sampai dengan ${r[1]}` : `pada periode ${isi_(t.trim())}`;
};
/** "sejak Tanggal 01 Desember 2025 sampai dengan 06 Desember 2025". */
const tanggalKalimat = computed(() => {
  const { mulai, selesai } = props.audit;
  return mulai ? `sejak Tanggal ${mulai} sampai dengan ${selesai || mulai}` : `pada Tanggal ${KOSONG}`;
});
/** Pelaksanaan di halaman judul: "01 Desember – 06 Desember 2025" (tahun sekali bila sama). */
const pelaksanaanSampul = computed(() => {
  const { mulai, selesai } = props.audit;
  if (!mulai || !selesai || selesai === mulai) return mulai ?? '';
  const a = mulai.split(' ');
  const b = selesai.split(' ');
  return a.length === 3 && b.length === 3 && a[2] === b[2] ? `${a[0]} ${a[1]} – ${selesai}` : `${mulai} – ${selesai}`;
});

/**
 * Kalimat pembuka 5.1.2 dari jumlah temuan, mis. tanpa kritikal: "Hasil audit
 * SMKP Minerba terhadap perusahaan tidak ditemukan adanya temuan kritikal,
 * akan tetapi terdapat beberapa temuan mayor dan minor antara lain :".
 */
function kalimatTemuan(): string {
  const ada: string[] = [];
  const tidak: string[] = [];
  for (const k of Object.keys(props.kategori)) {
    if (props.hitung[k]) ada.push(k);
    else if (k !== 'minor') tidak.push(k);
  }
  const dan = (a: string[]) => (a.length > 1 ? `${a.slice(0, -1).join(', ')} dan ${a[a.length - 1]}` : a[0] ?? '');
  const awal = 'Hasil audit SMKP Minerba terhadap perusahaan ';
  if (!ada.length) return `${awal}tidak ditemukan adanya temuan ketidaksesuaian.`;
  if (!tidak.length) return `${awal}ditemukan beberapa temuan ${dan(ada)} antara lain :`;
  return `${awal}tidak ditemukan adanya temuan ${dan(tidak)}, akan tetapi terdapat beberapa temuan ${dan(ada)} antara lain :`;
}

/**
 * Tim auditor gaya laporan KaIT 2025: "Lead Auditor : Nama (No. Reg.)",
 * "Auditor : 1. Nama (No. Reg.)" … — fungsi yang sama dikelompokkan.
 */
function barisTim(tim: Array<{ fungsi: string; nama: string; registrasi: string }>): Array<[string, Isi]> {
  const kelompok = new Map<string, string[]>();
  for (const t of tim) {
    const f = t.fungsi.trim() || 'Auditor';
    const n = (t.nama.trim() || KOSONG) + (t.registrasi.trim() ? ` (${t.registrasi.trim()})` : '');
    kelompok.set(f, [...(kelompok.get(f) ?? []), n]);
  }
  return [...kelompok].map(([f, nama]) => [f, [nama.length === 1 ? nama[0] : nama.map((n, i) => `${i + 1}. ${n}`).join('\n')]]);
}

const blok = computed<Blok[]>(() => {
  const x = props.isian;
  const p = pt.value;
  // Sebutan singkat ("PT ABC"), dipakai laporan KaIT 2025 sejak bab 1.
  const s = props.singkat || p;
  const jasa = props.jasa;
  const totalPekerja = x.pekerja.reduce((n, r) => n + (Number(r.jumlah.replace(/\D/g, '')) || 0), 0);
  const isi: Blok[] = [];
  // Gambar laporan di letaknya: pengantar, label "Gambar n. Judul", lalu gambarnya (nomor urut sepanjang laporan).
  let nomorGambar = 0;
  const sisipGambar = (letak: string) => {
    const daftarGambar = (props.gambar as Record<string, GambarLaporan[]>)[letak] ?? [];
    for (const g of daftarGambar) {
      const label = `Gambar ${++nomorGambar}.${g.judul ? ` ${g.judul}` : ''}`;
      if (g.pengantar) isi.push(teks([g.pengantar], 2, true));
      isi.push(teks([label], 2, true, true), { k: 'gambar', src: g.src, lebar: g.lebar, tinggi: g.tinggi, alt: label });
    }
  };

  /* ===== 1 ===== */
  isi.push(
    judul(1, '1.', 'Latar Belakang'),
    teks(['Audit SMKP Minerba ini merupakan bagian dari penerapan Elemen SMKP Minerba sesuai dengan ketentuan dalam Peraturan Menteri Energi dan Sumber Daya Mineral Nomor 26 Tahun 2018 dan Keputusan Menteri Energi dan Sumber Daya Mineral Nomor 1827.K/30/MEM/2018 Lampiran IV serta Keputusan Dirjen Mineral dan Batubara Nomor 185.K/37.04/DJB/2019 tentang Petunjuk Teknis Pelaksanaan Keselamatan Pertambangan dan Pelaksanaan, Penilaian, dan Pelaporan SMKP Minerba.']),
    teks([`Audit SMKP Minerba ini bertujuan untuk mendapatkan gambaran tingkat penerapan SMKP Minerba di ${p}${s !== p ? ` (“${s}”)` : ''} ${periodeKalimat(props.periode)}.`]),
  );

  /* ===== 2 ===== */
  isi.push(
    judul(1, '2.', 'Gambaran Umum Perusahaan'),
    teks([`Adapun gambaran umum ${p} adalah sebagai berikut :`], 2, true),
    judul(2, '2.1.', 'Domisili dan Legalitas'),
    { k: 'rincian', baris: [
      ['Nama Perusahaan', [p]],
      ...(x.status_perusahaan ? [['Status Perusahaan', [x.status_perusahaan]] as [string, Isi]] : []),
      ['Alamat Perusahaan', [`Kantor Pusat\n${isi_(props.audit.perusahaan.alamat)}\nKantor Site\n${isi_(props.alamatSite)}`]],
      ['Jenis Perizinan', [isi_(props.audit.perusahaan.izin)]],
      ...(x.sk_izin ? [['Nomor SK Perizinan', [x.sk_izin]] as [string, Isi]] : []),
      ...(x.wiup ? [['WIUP', [x.wiup]] as [string, Isi]] : []),
      ['Jenis Komoditas', [isi_(props.audit.perusahaan.komoditas)]],
      ['Direktur', [isi_(x.direktur)]],
      [jasa ? 'PJO' : 'KTT', [isi_(props.pimpinan)]],
      ['Pimpinan OHSE', [isi_(x.pimpinan_ohse)]],
      ['Jumlah Pekerja', [isi_(props.jumlahPekerjaTeks)]],
    ] },
  );
  if (x.legalitas) isi.push(...x.legalitas.split(/\n{2,}/).map((t) => teks([t.trim()])));
  sisipGambar('domisili');

  isi.push(judul(2, '2.2.', jasa ? 'Kegiatan Perusahaan' : 'Kegiatan Operasional Tambang'));
  if (x.kegiatan) isi.push(...x.kegiatan.split(/\n{2,}/).map((t) => teks([t.trim()])));
  // Baris produksi/pekerja tanpa jumlah tidak dicetak; tanpa satu pun jumlah, tabel & pengantarnya dilewati.
  const produksi = x.produksi.filter((r) => r.jumlah.trim() !== '');
  const pekerja = x.pekerja.filter((r) => r.jumlah.trim() !== '');
  if (produksi.length) {
    isi.push(
      teks([`Jumlah produksi ${p} pada periode audit adalah sebagai berikut:`], 2, true),
      tabel([kol('10%', 'No', { tengah: true }), kol('45%', 'Periode'), kol('45%', `Jumlah Produksi${x.satuan_produksi ? ` (${x.satuan_produksi})` : ''}`, { tengah: true })],
        produksi.map((r, i) => [[String(i + 1)], [r.periode], [r.jumlah]])),
    );
  }
  if (pekerja.length) {
    isi.push(
      teks([`Adapun secara struktur organisasi lapangan, ${p} dipimpin oleh seorang ${jasa ? 'Penanggung Jawab Operasional' : 'Kepala Teknik Tambang'}, dengan jumlah pekerja tambang sebanyak ${totalPekerja} orang dengan rincian sebagai berikut:`], 2, true),
      tabel([kol('60%', 'Jabatan'), kol('40%', 'Jumlah', { tengah: true })],
        [...pekerja.map((r) => [[r.jabatan], [`${r.jumlah} Orang`]]), [[B('Total')], [B(`${totalPekerja} Orang`)]]]),
    );
  }
  sisipGambar('kegiatan');
  if (x.peralatan.length) {
    const produktivitas = x.peralatan.some((r) => r.produktivitas !== '');
    isi.push(
      teks([`Untuk menunjang produksi ${s}${jasa ? '' : ' dan mitra kerja'} menggunakan berbagai jenis peralatan dengan detail sebagai berikut :`], 2, true),
      teks(['Data Sarana, Prasarana, Instalasi dan Peralatan Pertambangan :'], 2, true, true),
      tabel(produktivitas
        ? [kol('8%', 'No.', { tengah: true }), kol('52%', 'Jenis Alat'), kol('22%', 'Produktivitas', { tengah: true }), kol('18%', 'Jumlah', { tengah: true })]
        : [kol('10%', 'No.', { tengah: true }), kol('65%', 'Jenis Alat'), kol('25%', 'Jumlah', { tengah: true })],
      x.peralatan.map((r, i) => [[String(i + 1)], [`${r.jenis} ${r.tipe}`.trim()], ...(produktivitas ? [[r.produktivitas]] : []), [r.jumlah]])),
    );
  }

  // 2.3 ada di laporan perusahaan jasa; laporan pemegang IUP tanpa 2.3 kecuali pengantarnya diisi.
  if (jasa || x.penerapan) {
    isi.push(judul(2, '2.3.', 'Penerapan SMKP'), ...(x.penerapan || props.pengantar).split(/\n+/).filter((t) => t.trim()).map((t) => teks([t.trim()])));
    if (jasa) {
      props.penerapan.forEach((e, i) => {
        isi.push(teks([`${i + 1}) Elemen ${e.kode} ${e.nama}`], 2, true, true));
        // Tiap uraian satu blok: uraiannya panjang dan harus dapat berpindah lembar.
        for (const sub of e.sub) {
          if (sub.teks) isi.push(daftar('•', [sub.teks], 2));
          for (const r of sub.rinci) isi.push(daftar('•', [r.teks], 2));
        }
      });
    }
  }

  /* ===== 3 ===== */
  isi.push(
    judul(1, '3.', 'Lingkup Audit'),
    teks([jasa
      ? `Audit SMKP Minerba ini merupakan audit untuk mendapatkan gambaran tingkat penerapan SMKP Minerba di ${s}.`
      : `Audit SMKP Minerba ini merupakan audit internal berkala dari periode sebelumnya yang melibatkan seluruh mitra kerja untuk mendapatkan gambaran tingkat penerapan SMKP Minerba di ${s}.`]),
    teks([`Audit SMKP Minerba di ${s} dilaksanakan dengan mengambil sampel berdasarkan `, { t: 'judgement', i: true },
      ` auditor dari setiap area kegiatan ${jasa ? 'yaitu :' : `yang terdiri atas ${s} dan mitra kerja yaitu :`}`], 2, true),
  );
  // Area dari isian laporan; bila kosong dari Ruang Lingkup Rencana Audit ("Area … :" lalu lokasinya).
  if (x.area.length) {
    x.area.forEach((a, i) => isi.push(judul(2, `3.${i + 1}.`, a)));
  } else if (props.lingkup.length) {
    let n = 0;
    for (const g of props.lingkup) {
      if (g.judul) isi.push(judul(2, `3.${++n}.`, g.judul + (g.butir.length ? ' :' : '')));
      if (g.butir.length) isi.push(daftar('•', g.butir, 2));
    }
  } else {
    isi.push(daftar('1.', [KOSONG, KOSONG, KOSONG], 2, '3.'));
  }
  sisipGambar('lingkup');

  /* ===== 4 ===== */
  const tim = props.tim.length ? props.tim : [{ fungsi: 'Lead Auditor', nama: '', registrasi: '' }, { fungsi: 'Auditor', nama: '', registrasi: '' }];
  const oleh = !jasa ? `Auditor Internal ${p} bersertifikasi`
    : props.pemberiKerja ? `Auditor Internal ${props.pemberiKerja} yang bersertifikasi selaku pemberi kerja ${p}` : 'Auditor Internal yang bersertifikasi';
  isi.push(
    judul(1, '4.', 'Pelaksanaan Audit & Tim Auditor'),
    teks([`Audit Internal SMKP Minerba di ${p} dilakukan oleh ${oleh} yang dilaksanakan ${tanggalKalimat.value}, dengan tim auditor terdiri atas :`], 2, true),
    { k: 'rincian', tanpaTitik: true, baris: barisTim(tim) },
  );
  sisipGambar('pelaksanaan');

  /* ===== 5 ===== */
  isi.push(
    judul(1, '5.', 'Ringkasan Laporan & Penilaian Audit'),
    judul(2, '5.1.', 'Hasil Audit'),
    teks([`Hasil Audit SMKP Minerba yang dilaksanakan terhadap ${s} adalah audit internal ${tanggalKalimat.value}, dengan memperoleh informasi berikut :`], 2, true),
    judul(3, '5.1.1.', 'Informasi Praktek Terbaik'),
  );
  if (props.praktik.length) {
    // Per elemen: "Elemen I", lalu satu tabel kecil per butir (Elemen · Sub Elemen · Sub Sub Elemen · Keterangan).
    let el = '';
    for (const r of props.praktik) {
      if (r.elemen !== el) { el = r.elemen; isi.push(teks([`Elemen ${el}`], 2, true, true)); }
      isi.push(tabel([kol('25%'), kol('75%', undefined, { rata: true })], [
        [['Elemen'], [`${el}. ${r.namaElemen.toUpperCase()}`]],
        ...(r.sub ? [[['Sub Elemen'], [r.sub]] as Isi[]] : []),
        ...(r.subsub ? [[['Sub Sub Elemen'], [r.subsub]] as Isi[]] : []),
        [['Keterangan'], [r.uraian]],
      ], false));
    }
  } else {
    isi.push(teks(['Tidak terdapat informasi praktek terbaik yang dicatat pada Formulir Kesesuaian.']));
  }
  isi.push(
    judul(3, '5.1.2.', 'Ringkasan Temuan Audit Ketidaksesuaian'),
    teks([kalimatTemuan()], 2, true),
    { k: 'rincian', baris: Object.entries(props.kategori).map(([k, l]) => [`Kategori ${l}`, [props.hitung[k] ? `${props.hitung[k]} Temuan` : '-']] as [string, Isi]) },
  );
  if (Object.values(props.hitung).some((n) => n > 0)) isi.push(teks(['Rincian Uraian :'], 2, true, true));
  for (const [k, l] of Object.entries(props.kategori)) {
    // Uraian yang sangat panjang dipecah agar tiap baris tabel muat dalam satu lembar.
    const baris = props.temuan.filter((t) => t.jenis === k)
      .flatMap((t, n) => potongTeks(t.uraian, 60, 34).map((u, j) => [[j ? '' : String(n + 1)], [u], [j ? '' : l]] as Isi[]));
    if (!baris.length) continue;
    isi.push(
      teks([B(`Kategori ${l}`)], 2, true, true),
      tabel([kol('8%', 'No', { tengah: true }), kol('72%', 'Deskripsi Ketidaksesuaian', { rata: true }), kol('20%', 'Kategori', { tengah: true })], baris),
    );
  }
  const subjek = s + (jasa ? '' : ' dan mitra kerja');
  isi.push(
    judul(2, '5.2.', 'Tingkat Pencapaian Penerapan SMKP Minerba'),
    teks([`Selanjutnya, berdasarkan Pedoman Teknis SMKP Minerba, maka tingkat Pencapaian Penerapan SMKP di ${s} adalah ${persenRingkas(props.rekap.skor)}%, dengan rincian sebagai berikut :`], 2, true),
    daftar('•', props.elemen.map((e) => `Pencapaian kepatuhan ${subjek} terhadap elemen ${e.kode} : ${e.nama} yaitu ${angka(e.skor, 1)}%`), 2),
  );

  /* ===== 6 ===== */
  const th = props.audit.tahun;
  const lampiran = ['Formulir Kriteria Audit', 'Tindak Lanjut Audit', 'Daftar Hadir Pertemuan Pembukaan', 'Daftar Hadir Pertemuan Penutupan',
    ...(jasa
      ? ['Respon Manajemen', `Berita Acara Tahap I Audit Internal SMKP Minerba ${s} ${th}`, `Rencana Audit Tahap II SMKP Minerba ${s} ${th}`]
      : ['Respon Pemegang IUP Terhadap Pelaksanaan Audit', `Berita Acara Tahap I Audit Internal SMKP ${s} Tahun ${th}`,
        `Rencana Audit Tahap II SMKP ${s} Tahun ${th}`, `Laporan Audit Internal SMKP Mitra Kerja ${s} Tahun ${th}`]),
  ];
  isi.push(judul(1, '6.', 'Lampiran – Lampiran'), daftar('1.', lampiran.map((t, i) => `Lampiran ${i + 1} – ${t}`), 2, '6.'));

  /* ===== Penutup ===== */
  isi.push(
    teks([`${x.tempat || KOSONG}, ${x.tanggal ? tanggalPanjang(x.tanggal) : KOSONG}`], 0, true),
    teks(['Dibuat oleh,'], 0, true),
    teks([`Tim Internal Auditor SMKP Minerba ${s}:`], 0, true),
    { k: 'ttd', id: 'tim', tata: 'baris', nomor: true },
    teks(['Diketahui Oleh,'], 0, true),
  );
  // Perusahaan jasa: PJO auditi lalu KTT pemegang IUP; pemegang IUP: KTT (atau PTL).
  if (props.pihakDiketahui.some((x) => x.kunci === 'pjo')) isi.push({ k: 'ttd', id: 'pjo', tata: 'baris' });
  isi.push({ k: 'ttd', id: 'ktt', tata: 'baris' });
  // Distribusi tidak ada di laporan KaIT 2025: dicetak hanya bila diisi.
  const distribusi = x.distribusi.split('\n').map((t) => t.trim()).filter(Boolean);
  if (distribusi.length) isi.push(teks([B('Distribusi Laporan')], 0, true), daftar('1.', distribusi, 0));
  return isi;
});

// Penanda tangan laporan: Lead Auditor & auditor (pemandu/pengamat/tenaga ahli tidak menandatangani).
const pihakTim = computed<Pihak[]>(() => {
  const t = props.tim.filter((a) => a.tandaTangan);
  return t.length
    ? t.map((a) => ({ peran: a.fungsi, kunci: a.kunci, nama: a.nama }))
    : [{ peran: 'Lead Auditor', kunci: 'ketua', nama: '' }, { peran: 'Auditor', kunci: null, nama: '' }];
});
const pihakPjo = computed<Pihak[]>(() => props.pihakDiketahui.filter((x) => x.kunci === 'pjo'));
const pihakKtt = computed<Pihak[]>(() => props.pihakDiketahui.filter((x) => x.kunci !== 'pjo'));
const pihakTtd = (id?: string): Pihak[] => (id === 'pjo' ? pihakPjo.value : id === 'ktt' ? pihakKtt.value : pihakTim.value);
const ttdBlok = (b: Blok) => (b.k === 'ttd' ? b : null);

const { ukurEl, lembar } = useSusunLembar(blok, { pecah: true });

const menyusunWord = ref(false);
async function unduhWord() {
  if (menyusunWord.value) return;
  menyusunWord.value = true;
  try {
    const { unduhWord: susunWord } = await import('../../../smkp/lib/wordCetak');
    const gambar = (daftarPihak: Pihak[]) => daftarPihak.map((x) => ({ peran: x.peran, nama: x.nama, gambar: x.kunci ? props.ttd.gambar[x.kunci] : null }));
    await susunWord({
      namaBerkas: `Laporan Audit SMKP ${pt.value} ${props.audit.tahun}`,
      // Tata Laporan KaIT 2025: Arial 12 pt untuk seluruh isi, spasi 1,5; kop & nomor halaman tetap.
      huruf: 24,
      polos: true,
      judul: `Laporan Audit Internal SMKP Minerba ${pt.value}`,
      dok: props.dok,
      blok: blok.value,
      sampul: {
        tumpuk: true,
        judul: [['Laporan ', { t: 'Internal Audit', i: true }], ['Penerapan Sistem Manajemen Keselamatan'], ['Pertambangan Mineral dan Batubara']],
        perusahaan: pt.value,
        bawah: props.pemberiKerja ? [[{ t: 'site' }], [props.pemberiKerja.toUpperCase()]] : [],
        rincian: [
          [['Alamat Kantor Pusat :'], props.audit.perusahaan.alamat ?? ''],
          [['Alamat Kantor ', { t: 'Site', i: true }, ' :'], props.alamatSite],
          [['Pelaksanaan Audit :'], pelaksanaanSampul.value],
        ],
      },
      ttd: { tim: gambar(pihakTim.value), pjo: gambar(pihakPjo.value), ktt: gambar(pihakKtt.value) },
    });
  } catch (e) {
    console.error(e);
    window.alert('Dokumen Word gagal disusun. Muat ulang halaman lalu coba lagi.');
  } finally {
    menyusunWord.value = false;
  }
}

// Tautan "Unduh Word" dari halaman isian laporan membuka halaman ini dengan ?unduh=word.
// Parameternya dihapus dari alamat agar memuat ulang halaman tidak mengunduh lagi.
onMounted(() => {
  const alamat = new URL(window.location.href);
  if (alamat.searchParams.get('unduh') !== 'word') return;
  alamat.searchParams.delete('unduh');
  router.replace({ url: alamat.pathname + alamat.search + alamat.hash, preserveState: true, preserveScroll: true });
  void unduhWord();
});
</script>

<template>
  <Head title="Laporan Audit SMKP" />
  <CetakLayout judul="Laporan Audit Internal SMKP" :kembali="kembali">
    <template #aksi>
      <button type="button" class="btn btn-kecil border border-white/20 bg-white/10 text-white hover:bg-white/20" :disabled="menyusunWord"
              title="Unduh sebagai dokumen Word (.docx) untuk disunting" @click="unduhWord">
        <Ikon nama="unduh" class="w-4 h-4" />
        <span>{{ menyusunWord ? 'Menyusun…' : 'Word' }}<span v-if="!menyusunWord" class="hidden sm:inline"> (.docx)</span></span>
      </button>
    </template>
    <!-- Wadah ukur: lebar & tata letak sama dengan lembar cetak, tidak terlihat. -->
    <div ref="ukurEl" class="smkp-ukur no-print" aria-hidden="true" inert>
      <Lembar class="smkp-lap" :dok="dok" :halaman="1" :dari="1">
        <div data-awal />
        <BlokCetak v-for="(b, i) in blok" :key="i" :blok="b" data-blok>
          <FormTtd v-if="ttdBlok(b)" baris :nomor="!!ttdBlok(b)?.nomor" :pihak="pihakTtd(ttdBlok(b)?.id)" :ttd="ttd" />
        </BlokCetak>
      </Lembar>
    </div>

    <!-- Halaman judul bertumpuk di tengah (Laporan KaIT 2025), tanpa kop dan tidak ikut dihitung. -->
    <Lembar polos class="smkp-lap" :dok="dok" :halaman="0" :dari="0">
      <div class="smkp-sampul">
        <h1>Laporan <i>Internal Audit</i><br>Penerapan Sistem Manajemen Keselamatan<br>Pertambangan Mineral dan Batubara</h1>
        <img v-if="dok.logo" :src="dok.logo" alt="">
        <p class="pt">{{ audit.perusahaan.nama }}</p>
        <template v-if="pemberiKerja">
          <p class="pt kecil">site</p>
          <p class="pt">{{ pemberiKerja }}</p>
        </template>
        <div class="blok"><p>Alamat Kantor Pusat :</p><p>{{ audit.perusahaan.alamat || '……' }}</p></div>
        <div class="blok"><p>Alamat Kantor <i>Site</i> :</p><p>{{ alamatSite || '……' }}</p></div>
        <div class="blok"><p>Pelaksanaan Audit :</p><p>{{ pelaksanaanSampul || '……' }}</p></div>
      </div>
    </Lembar>

    <p v-if="!lembar" class="text-center text-[12.5px] text-slate-500 py-10">Menyusun halaman…</p>
    <template v-else>
      <Lembar v-for="(isi, n) in lembar" :key="n" class="smkp-lap" :dok="dok" :halaman="n + 1" :dari="lembar.length">
        <BlokCetak v-for="c in isi" :key="`${c.i}-${c.dari ?? 0}-${c.mulai ?? 0}`" :blok="blok[c.i]" :bagian="c">
          <FormTtd v-if="ttdBlok(blok[c.i])" baris :nomor="!!ttdBlok(blok[c.i])?.nomor" :pihak="pihakTtd(ttdBlok(blok[c.i])?.id)" :ttd="ttd" />
        </BlokCetak>
      </Lembar>
    </template>
  </CetakLayout>
</template>
