<script setup lang="ts">
/*
  Kelayakan kerja — register keputusan bertanda tangan dokter.

  Status fit/unfit tidak pernah lahir dari skor. Ia hanya lahir dari
  keputusan yang ditandatangani dokter (hak "tinjau"), dan setiap
  perubahan sesudahnya adalah AMANDEMEN: versi lama tetap tersimpan,
  alasannya wajib ditulis, dan keduanya masuk jejak audit.

  HR dan atasan (hak "kelayakan") melihat status, pembatasan, dan masa
  berlakunya saja. Catatan klinis hanya dikirim server kepada tenaga
  kesehatan — halaman ini tidak menyembunyikannya, ia memang tidak
  menerimanya.
*/
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import Dialog from '../../Components/Dialog.vue';
import BatangSegmen from '../../Components/Mohis/BatangSegmen.vue';
import { useDialog } from '../../dialog';
import { AKSEN, KEADAAN } from '../../Grafik/warna';
import { n, tgl } from '../../energi';
import { alamat, bulanPendek, fokusPanel, hariIni, PITA_KELAYAKAN, PITA_PRIORITAS, PITA_RAHMA, tglJam, URUT_KELAYAKAN, WARNA_KELAYAKAN } from './bantu';
import './mohis.css';

type Keputusan = {
  id: number; versi: number; status: string; status_label: string; pembatasan: string | null; berlaku_sampai: string | null;
  sisa_hari: number | null; masa: 'berlaku' | 'segera' | 'kedaluwarsa' | null; penanda_tangan: string | null; ditandatangani_pada: string | null;
  sinkron: string | null; sinkron_pesan: string | null;
  catatan_klinis?: string | null; alasan_amandemen?: string | null; pemeriksaan?: { id: number; tanggal: string; jenis: string } | null;
};
type Orang = { id: number; kode: string; nama: string; departemen: string | null; jabatan: string | null; site?: string | null; kritis: boolean };
type Baris = { pekerja: Orang; keputusan: Keputusan | null };
type Menunggu = { pemeriksaan_id: number; tanggal: string; jenis: string; prioritas: string | null; prioritas_label: string | null; rahma: string | null; pekerja: Orang };

const props = propHalaman();
const u = (jalur: string) => alamat(jalur, props.perusahaan);
const baris = computed<Baris[]>(() => props.baris ?? []);
const menunggu = computed<Menunggu[]>(() => props.menunggu ?? []);
const labelStatus = computed<Record<string, string>>(() => props.labelStatus ?? {});
const klinis = computed(() => !!props.klinis);
const bolehTtd = computed(() => !!props.hak?.tinjau);
const interval = computed<number>(() => props.interval ?? 12);
const { dialog, tanya, batal, lanjut } = useDialog();

const KET_STATUS: Record<string, string> = {
  fit: 'Layak bekerja di jabatannya tanpa pembatasan.',
  fit_with_restrictions: 'Layak bekerja dengan pembatasan tertulis.',
  temporarily_unfit: 'Belum layak; dinilai ulang setelah perbaikan.',
  unfit: 'Tidak layak untuk jabatan ini.',
};
const LABEL_BELUM = 'Belum ada keputusan';
const WARNA_BELUM = '#A8A29E';

/* ── ringkasan & grafik ── */
const hitung = computed(() => {
  const h: Record<string, number> = { semua: baris.value.length, belum: 0, kedaluwarsa: 0, segera: 0, tertahan: 0 };
  for (const s of URUT_KELAYAKAN) h[s] = 0;
  for (const b of baris.value) {
    const k = b.keputusan;
    if (!k) { h.belum++; continue; }
    h[k.status] = (h[k.status] ?? 0) + 1;
    if (k.masa === 'kedaluwarsa') h.kedaluwarsa++;
    if (k.masa === 'segera') h.segera++;
    if (k.sinkron === 'tertahan') h.tertahan++;
  }

  return h;
});
const berkeputusan = computed(() => hitung.value.semua - hitung.value.belum);
const rasio = computed(() => (berkeputusan.value ? ((hitung.value.fit + hitung.value.fit_with_restrictions) / berkeputusan.value) * 100 : null));
const segmen = computed(() => [
  ...URUT_KELAYAKAN.map(s => ({ kunci: s as string, label: labelStatus.value[s] ?? s, n: hitung.value[s] ?? 0, warna: WARNA_KELAYAKAN[s], ket: KET_STATUS[s] })),
  { kunci: 'belum', label: LABEL_BELUM, n: hitung.value.belum, warna: WARNA_BELUM, ket: 'Pekerja aktif tanpa keputusan kelayakan yang berlaku' },
]);

/** Jadwal berakhirnya keputusan: yang sudah lewat, enam bulan ke depan, lalu sisanya. */
const jadwal = computed(() => {
  const kini = hariIni().slice(0, 7);
  const [y, m] = kini.split('-').map(Number);
  const bulan = Array.from({ length: 6 }, (_, i) => {
    const d = new Date(Date.UTC(y, m - 1 + i, 1));

    return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`;
  });
  const isi = new Map<string, number>([['lewat', 0], ...bulan.map(b => [b, 0] as [string, number]), ['nanti', 0]]);
  for (const b of baris.value) {
    const t = b.keputusan?.berlaku_sampai;
    if (!t) continue;
    const kunci = b.keputusan!.masa === 'kedaluwarsa' ? 'lewat' : (isi.has(t.slice(0, 7)) ? t.slice(0, 7) : (t.slice(0, 7) < kini ? 'lewat' : 'nanti'));
    isi.set(kunci, (isi.get(kunci) ?? 0) + 1);
  }
  const maks = Math.max(1, ...isi.values());

  return [...isi.entries()].map(([k, v]) => ({
    k, v, lebar: (v / maks) * 100,
    label: k === 'lewat' ? 'Sudah lewat' : k === 'nanti' ? `Sesudah ${bulanPendek(bulan[5])}` : bulanPendek(k),
    warna: k === 'lewat' ? KEADAAN.gawat : AKSEN,
  }));
});
const adaJadwal = computed(() => jadwal.value.some(j => j.v > 0));

/* ── penyaring register ── */
const q0 = typeof window === 'undefined' ? new URLSearchParams() : new URLSearchParams(window.location.search);
const tab = ref<'register' | 'menunggu'>(q0.get('tab') === 'menunggu' && klinis.value ? 'menunggu' : 'register');
const cari = ref(q0.get('cari') ?? '');
const departemen = ref('');
const ubin = ref('');
const bulanBerakhir = ref('');
const hanyaTertahan = ref(false);
const daftarDept = computed(() => [...new Set(baris.value.map(b => b.pekerja.departemen).filter(Boolean) as string[])].sort((a, b) => a.localeCompare(b, 'id')));

const UBIN = computed(() => [
  { k: '', l: 'Pekerja aktif', ket: `${n(berkeputusan.value, 0)} berkeputusan` },
  ...URUT_KELAYAKAN.map(s => ({ k: s as string, l: labelStatus.value[s] ?? s, ket: KET_STATUS[s] })),
  { k: 'belum', l: LABEL_BELUM, ket: 'Perlu keputusan dokter' },
  { k: 'kedaluwarsa', l: 'Masa berlaku lewat', ket: 'Perlu diperbarui' },
  { k: 'segera', l: 'Segera berakhir', ket: 'Dalam masa pengingat' },
]);
/* Warna ubin saring cepat (gaya `mh-u-*` di mohis.css), searah warna status. */
const WARNA_UBIN: Record<string, string> = {
  '': 'toska', fit: 'hijau', fit_with_restrictions: 'amber', temporarily_unfit: 'oranye', unfit: 'merah',
  belum: 'ungu', kedaluwarsa: 'mawar', segera: 'langit',
};
function pilihUbin(k: string) {
  ubin.value = ubin.value === k && k !== '' ? '' : k;
  tab.value = 'register';
}
function pilihJadwal(k: string) {
  bulanBerakhir.value = bulanBerakhir.value === k ? '' : k;
  tab.value = 'register';
}

function cocokUbin(b: Baris): boolean {
  const k = b.keputusan;
  switch (ubin.value) {
    case '': return true;
    case 'belum': return !k;
    case 'kedaluwarsa': return k?.masa === 'kedaluwarsa';
    case 'segera': return k?.masa === 'segera';
    default: return k?.status === ubin.value;
  }
}
function cocokJadwal(b: Baris): boolean {
  if (!bulanBerakhir.value) return true;
  const k = b.keputusan;
  const t = k?.berlaku_sampai;
  if (!k || !t) return false;
  const j = jadwal.value.find(x => x.k === bulanBerakhir.value);
  if (!j) return true;
  if (j.k === 'lewat') return k.masa === 'kedaluwarsa';
  if (j.k === 'nanti') return k.masa !== 'kedaluwarsa' && !jadwal.value.some(x => x.k === t.slice(0, 7));

  return k.masa !== 'kedaluwarsa' && t.slice(0, 7) === j.k;
}

type Kolom = 'nama' | 'status' | 'berlaku' | 'ttd';
const urut = ref<Kolom>('nama');
const turun = ref(false);
function urutkan(k: Kolom) {
  if (urut.value === k) turun.value = !turun.value;
  else { urut.value = k; turun.value = false; }
}
const ariaUrut = (k: Kolom) => (urut.value === k ? (turun.value ? 'descending' : 'ascending') : 'none');
function nilaiUrut(b: Baris): string | number {
  const k = b.keputusan;
  switch (urut.value) {
    case 'nama': return b.pekerja.nama.toLowerCase();
    case 'status': return k ? URUT_KELAYAKAN.indexOf(k.status as any) : 99;
    case 'berlaku': return k?.berlaku_sampai ?? '9999-99-99';
    case 'ttd': return k?.ditandatangani_pada ?? '';
  }
}

const tersaring = computed(() => {
  const c = cari.value.trim().toLowerCase();
  const d = baris.value.filter(b => (!c || `${b.pekerja.kode} ${b.pekerja.nama} ${b.pekerja.jabatan ?? ''}`.toLowerCase().includes(c))
    && (!departemen.value || b.pekerja.departemen === departemen.value)
    && (!hanyaTertahan.value || b.keputusan?.sinkron === 'tertahan')
    && cocokUbin(b) && cocokJadwal(b));
  const arah = turun.value ? -1 : 1;

  return d.sort((a, b) => {
    const x = nilaiUrut(a);
    const y = nilaiUrut(b);
    const r = typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y), 'id');

    return r !== 0 ? r * arah : a.pekerja.nama.localeCompare(b.pekerja.nama, 'id');
  });
});
const LANGKAH = 60;
const batas = ref(LANGKAH);
const tampil = computed(() => tersaring.value.slice(0, batas.value));
watch([cari, departemen, ubin, bulanBerakhir, hanyaTertahan, urut, turun], () => { batas.value = LANGKAH; });
const adaSaring = computed(() => !!(cari.value.trim() || departemen.value || ubin.value || bulanBerakhir.value || hanyaTertahan.value));
function bersihkan() {
  cari.value = ''; departemen.value = ''; ubin.value = ''; bulanBerakhir.value = ''; hanyaTertahan.value = false;
}

const terbuka = ref<number | null>(null);
const profil = (id: number, periksa?: number | null) => u(`/mohis/pekerja/${id}?tujuan=kelayakan${periksa ? `&periksa=${periksa}` : ''}`);

function teksMasa(k: Keputusan): string {
  if (k.sisa_hari === null) return '';
  if (k.sisa_hari < 0) return `lewat ${n(-k.sisa_hari, 0)} hari`;
  if (k.sisa_hari === 0) return 'berakhir hari ini';

  return `${n(k.sisa_hari, 0)} hari lagi`;
}
const PITA_MASA: Record<string, string> = { kedaluwarsa: 'mh-merah', segera: 'mh-emas', berlaku: 'mh-abu' };
const SINKRON: Record<string, { l: string; p: string }> = {
  terkirim: { l: 'Terkirim', p: 'mh-hijau' }, tertahan: { l: 'Tertahan', p: 'mh-emas' }, nonaktif: { l: 'Tidak dikirim', p: 'mh-abu' },
};

/* ── kirim ulang ke OHSEC Statistik ── */
const sibuk = ref(false);
function kirimUlang(k: Keputusan) {
  router.post(u(`/mohis/kelayakan/${k.id}/sinkron`), {}, {
    preserveScroll: true, preserveState: true,
    onStart: () => { sibuk.value = true; },
    onFinish: () => { sibuk.value = false; },
  });
}

/* ── panel tanda tangan & amandemen ── */
type Panel = { jenis: 'ttd'; orang: Orang; periksa: { id: number; tanggal: string; jenis: string } | null }
  | { jenis: 'amandemen'; orang: Orang; k: Keputusan };
const panel = ref<Panel | null>(null);
const f = reactive({ status: 'fit', pembatasan: '', berlaku_sampai: '', catatan_klinis: '', alasan: '' });
const galat = ref<Record<string, string>>({});

function bukaTtd(orang: Orang, periksa: { id: number; tanggal: string; jenis: string } | null) {
  galat.value = {};
  Object.assign(f, { status: 'fit', pembatasan: '', berlaku_sampai: '', catatan_klinis: '', alasan: '' });
  panel.value = { jenis: 'ttd', orang, periksa };
}
function bukaTtdBaris(b: Baris) {
  const m = menunggu.value.find(x => x.pekerja.id === b.pekerja.id);
  bukaTtd(b.pekerja, m ? { id: m.pemeriksaan_id, tanggal: m.tanggal, jenis: m.jenis } : null);
}
function bukaAmandemen(b: Baris) {
  if (!b.keputusan) return;
  const k = b.keputusan;
  galat.value = {};
  Object.assign(f, { status: k.status, pembatasan: k.pembatasan ?? '', berlaku_sampai: k.berlaku_sampai ?? '', catatan_klinis: k.catatan_klinis ?? '', alasan: '' });
  panel.value = { jenis: 'amandemen', orang: b.pekerja, k };
}
function tutupPanel() {
  if (!sibuk.value) panel.value = null;
}
const formPanel = ref<HTMLFormElement | null>(null);
fokusPanel(panel, formPanel, 'input:checked, input, textarea, button');

/** Tanggal dasar masa berlaku: tanggal pemeriksaan, atau hari ini bila tanpa pemeriksaan. */
const dasar = computed(() => {
  const p = panel.value;
  const t = p ? (p.jenis === 'ttd' ? p.periksa?.tanggal : p.k.pemeriksaan?.tanggal) : null;

  return t ?? hariIni();
});
function tambahBulan(ymd: string, b: number): string {
  const [y, m, d] = ymd.split('-').map(Number);
  const akhir = new Date(Date.UTC(y, m - 1 + b + 1, 0)).getUTCDate();
  const t = new Date(Date.UTC(y, m - 1 + b, Math.min(d, akhir)));

  return t.toISOString().slice(0, 10);
}
const layak = computed(() => f.status === 'fit' || f.status === 'fit_with_restrictions');
const berlakuOtomatis = computed(() => (layak.value ? tambahBulan(dasar.value, interval.value) : null));
const berlakuSalah = computed(() => !!f.berlaku_sampai && f.berlaku_sampai < dasar.value);
const bolehKirimPanel = computed(() => !sibuk.value && !!f.status
  && (f.status !== 'fit_with_restrictions' || f.pembatasan.trim().length > 0)
  && !berlakuSalah.value
  && (panel.value?.jenis !== 'amandemen' || f.alasan.trim().length >= 5));
const galatUmum = computed(() => Object.entries(galat.value).filter(([k]) => !['status', 'pembatasan', 'berlaku_sampai', 'catatan_klinis', 'alasan'].includes(k)));

async function kirimPanel() {
  const p = panel.value;
  if (!p || !bolehKirimPanel.value) return;
  const label = labelStatus.value[f.status] ?? f.status;
  const ok = await tanya({
    judul: p.jenis === 'ttd' ? 'Tanda tangani keputusan kelayakan' : `Tanda tangani amandemen v${p.k.versi + 1}`,
    pesan: `${p.orang.nama} (${p.orang.kode}) — ${label}. Nama Anda tercatat sebagai penanda tangan dan keputusan ini masuk jejak audit.`
      + (p.jenis === 'amandemen' ? ` Versi ${p.k.versi} tetap tersimpan sebagai riwayat.` : ' Perubahan sesudahnya hanya lewat amandemen.'),
    labelAksi: 'Tanda tangani',
  });
  if (!ok) return;
  const isi = {
    status: f.status,
    pembatasan: f.status === 'fit_with_restrictions' ? f.pembatasan.trim() : (f.pembatasan.trim() || null),
    berlaku_sampai: f.berlaku_sampai || null,
    catatan_klinis: f.catatan_klinis.trim() || null,
  };
  const opsi = {
    preserveScroll: true, preserveState: true,
    onStart: () => { sibuk.value = true; },
    onFinish: () => { sibuk.value = false; },
    onError: (e: Record<string, string>) => { galat.value = e; },
    onSuccess: () => { galat.value = {}; panel.value = null; },
  };
  if (p.jenis === 'ttd') {
    router.post(u('/mohis/kelayakan'), { ...isi, pekerja_id: p.orang.id, pemeriksaan_id: p.periksa?.id ?? null }, opsi);
  } else {
    router.post(u(`/mohis/kelayakan/${p.k.id}/amandemen`), { ...isi, alasan: f.alasan.trim() }, opsi);
  }
}
</script>

<template>
  <Head title="MOHIS — Kelayakan Kerja" />
  <div class="mh-hal space-y-4">
    <section class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <p class="mh-kepala-panel">MOHIS · Kelayakan &amp; PAK</p>
        <h1 class="text-[20px] font-black text-cam-ink leading-tight">Kelayakan Kerja</h1>
        <p class="text-[12px] text-stone-500">Status fit/unfit hanya lahir dari keputusan bertanda tangan dokter. Skor risiko tidak pernah mengubahnya.</p>
      </div>
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" kosong="Semua perusahaan" />
    </section>

    <section class="mh-angka" aria-label="Saring cepat">
      <button v-for="b in UBIN" :key="b.k" type="button" :class="[`mh-u-${WARNA_UBIN[b.k] ?? 'toska'}`, { aktif: ubin === b.k }]" :aria-pressed="ubin === b.k" @click="pilihUbin(b.k)">
        <span class="inline-flex items-center gap-1.5">
          <i v-if="WARNA_KELAYAKAN[b.k]" class="kl-titik" :style="{ background: WARNA_KELAYAKAN[b.k] }" />{{ b.l }}
        </span>
        <b class="num" :class="{ 'text-red-700': (b.k === 'kedaluwarsa' || b.k === 'belum') && hitung[b.k] > 0 }">{{ n(hitung[b.k || 'semua'], 0) }}</b>
        <small>{{ b.ket }}</small>
      </button>
    </section>

    <section class="grid gap-4 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
      <Kartu judul="Sebaran status kelayakan" ket="Pekerja aktif menurut keputusan yang berlaku. Klik ruas untuk menyaring register." ikon="badge-check" warna="toska">
        <div class="flex flex-wrap items-end gap-x-6 gap-y-2 mb-3">
          <div>
            <p class="text-[11px] font-bold text-stone-500">Rasio kelayakan kerja</p>
            <p class="text-[28px] font-black text-cam-ink num leading-none">{{ rasio === null ? '—' : n(rasio, 1) + '%' }}</p>
          </div>
          <p class="mh-petunjuk max-w-[340px]">Fit + Fit dengan pembatasan ÷ pekerja yang sudah berkeputusan ({{ n(berkeputusan, 0) }} orang).</p>
        </div>
        <BatangSegmen :segmen="segmen" :ambang="0" @pilih="pilihUbin" />
      </Kartu>

      <Kartu judul="Jadwal berakhirnya keputusan" ket="Rencanakan MCU ulang sebelum masa berlaku habis. Klik baris untuk menyaring." ikon="calendar-clock" warna="amber">
        <p v-if="!adaJadwal" class="mh-kosong">Belum ada keputusan dengan masa berlaku.</p>
        <ul v-else class="kl-jadwal" aria-label="Jumlah keputusan yang berakhir per bulan">
          <li v-for="j in jadwal" :key="j.k">
            <button type="button" :class="{ aktif: bulanBerakhir === j.k }" :aria-pressed="bulanBerakhir === j.k" :disabled="!j.v && bulanBerakhir !== j.k"
                    :aria-label="`${j.label}: ${j.v} keputusan`" @click="pilihJadwal(j.k)">
              <span class="kl-bulan" :class="{ 'kl-lewat': j.k === 'lewat' && j.v > 0 }">{{ j.label }}</span>
              <span class="kl-rel"><i :style="{ width: j.v ? Math.max(j.lebar, 3) + '%' : '0', background: j.warna }" /></span>
              <b class="num">{{ n(j.v, 0) }}</b>
            </button>
          </li>
        </ul>
        <p class="mh-petunjuk mt-2">Masa berlaku Fit otomatis {{ interval }} bulan dari tanggal pemeriksaan bila dokter tidak menentukannya.</p>
      </Kartu>
    </section>

    <div v-if="hitung.tertahan" class="mh-catatan peringatan flex flex-wrap items-center justify-between gap-2" role="status">
      <span><b class="num">{{ n(hitung.tertahan, 0) }}</b> keputusan tertahan dan belum masuk OHSEC Statistik karena periodenya dikunci.</span>
      <button type="button" class="eq-btn-mini" :aria-pressed="hanyaTertahan" @click="hanyaTertahan = !hanyaTertahan; tab = 'register'">
        {{ hanyaTertahan ? 'Tampilkan semua' : 'Lihat yang tertahan' }}
      </button>
    </div>

    <section class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
      <div class="flex flex-wrap items-center justify-between gap-3 px-4 pt-4">
        <div class="mh-tab" role="tablist" aria-label="Tampilan kelayakan">
          <button type="button" role="tab" :aria-selected="tab === 'register'" :class="{ aktif: tab === 'register' }" @click="tab = 'register'">
            Register keputusan<span class="jml">{{ n(tersaring.length, 0) }}</span>
          </button>
          <button v-if="klinis" type="button" role="tab" :aria-selected="tab === 'menunggu'" :class="{ aktif: tab === 'menunggu' }" @click="tab = 'menunggu'">
            Menunggu tanda tangan<span class="jml">{{ n(menunggu.length, 0) }}</span>
          </button>
        </div>
        <div v-if="tab === 'register'" class="flex flex-wrap items-center gap-2">
          <input v-model="cari" type="search" class="mh-isian kecil w-[220px]" placeholder="Cari nama, NRP, jabatan" aria-label="Cari pekerja">
          <select v-model="departemen" class="mh-isian kecil w-auto" aria-label="Departemen">
            <option value="">Semua departemen</option>
            <option v-for="d in daftarDept" :key="d" :value="d">{{ d }}</option>
          </select>
          <button v-if="adaSaring" type="button" class="eq-btn-mini" @click="bersihkan">Hapus saringan</button>
        </div>
      </div>

      <!-- register -->
      <div v-if="tab === 'register'" class="mt-3">
        <div class="overflow-x-auto">
          <table class="mh-tabel kl-tabel">
            <thead>
              <tr>
                <th scope="col" :aria-sort="ariaUrut('nama')"><button type="button" @click="urutkan('nama')">Pekerja</button></th>
                <th scope="col" :aria-sort="ariaUrut('status')"><button type="button" @click="urutkan('status')">Status</button></th>
                <th scope="col">Pembatasan</th>
                <th scope="col" :aria-sort="ariaUrut('berlaku')"><button type="button" @click="urutkan('berlaku')">Berlaku sampai</button></th>
                <th scope="col" :aria-sort="ariaUrut('ttd')"><button type="button" @click="urutkan('ttd')">Ditandatangani</button></th>
                <th scope="col">OHSEC Statistik</th>
                <th scope="col"><span class="sr-only">Tindakan</span></th>
              </tr>
            </thead>
            <tbody>
              <template v-for="b in tampil" :key="b.pekerja.id">
                <tr>
                  <td class="min-w-[160px]">
                    <Link v-if="klinis" :href="profil(b.pekerja.id, b.keputusan?.pemeriksaan?.id)" class="mh-sasaran font-extrabold text-cam-ink hover:underline">{{ b.pekerja.nama }}</Link>
                    <span v-else class="font-extrabold text-cam-ink">{{ b.pekerja.nama }}</span>
                    <span class="block text-[11px] text-stone-500">
                      <span class="mh-kode">{{ b.pekerja.kode }}</span> · {{ b.pekerja.departemen ?? '—' }}<template v-if="b.pekerja.jabatan"> · {{ b.pekerja.jabatan }}</template>
                    </span>
                    <span v-if="b.pekerja.kritis" class="mh-pita polos mh-ungu mt-1">safety-critical</span>
                  </td>
                  <td class="whitespace-nowrap">
                    <template v-if="b.keputusan">
                      <span class="mh-pita" :class="PITA_KELAYAKAN[b.keputusan.status]">{{ b.keputusan.status_label }}</span>
                      <span class="block text-[10.5px] text-stone-500 mt-0.5">versi {{ b.keputusan.versi }}</span>
                    </template>
                    <span v-else class="mh-pita polos mh-abu">{{ LABEL_BELUM }}</span>
                  </td>
                  <td class="max-w-[240px] text-[12px]">{{ b.keputusan?.pembatasan ?? '—' }}</td>
                  <td>
                    <template v-if="b.keputusan?.berlaku_sampai">
                      <span class="num block">{{ tgl(b.keputusan.berlaku_sampai) }}</span>
                      <span v-if="b.keputusan.masa" class="mh-pita polos block mt-0.5" :class="PITA_MASA[b.keputusan.masa]">{{ teksMasa(b.keputusan) }}</span>
                    </template>
                    <span v-else class="text-stone-500">—</span>
                  </td>
                  <td class="text-[12px]">
                    <template v-if="b.keputusan">
                      {{ b.keputusan.penanda_tangan ?? '—' }}
                      <span class="block whitespace-nowrap text-[10.5px] text-stone-500">{{ tglJam(b.keputusan.ditandatangani_pada) }}</span>
                    </template>
                    <span v-else class="text-stone-500">—</span>
                  </td>
                  <td>
                    <template v-if="b.keputusan?.sinkron">
                      <span class="mh-pita polos" :class="SINKRON[b.keputusan.sinkron]?.p ?? 'mh-abu'" :title="b.keputusan.sinkron_pesan ?? undefined">
                        {{ SINKRON[b.keputusan.sinkron]?.l ?? b.keputusan.sinkron }}
                      </span>
                      <div v-if="props.bolehKirim && b.keputusan.sinkron !== 'terkirim'" class="mt-1">
                        <button type="button" class="eq-btn-mini whitespace-nowrap" :disabled="sibuk" @click="kirimUlang(b.keputusan)">Kirim ulang</button>
                      </div>
                    </template>
                    <span v-else class="text-stone-500">—</span>
                  </td>
                  <td class="whitespace-nowrap text-right">
                    <div class="inline-flex flex-wrap justify-end gap-1.5">
                      <button v-if="b.keputusan && (b.keputusan.sinkron_pesan || klinis)" type="button" class="eq-btn-mini" :aria-expanded="terbuka === b.pekerja.id"
                              @click="terbuka = terbuka === b.pekerja.id ? null : b.pekerja.id">Rincian</button>
                      <template v-if="bolehTtd">
                        <button v-if="b.keputusan" type="button" class="eq-btn-mini" @click="bukaAmandemen(b)">Amandemen</button>
                        <button v-else type="button" class="eq-btn-mini kl-ttd" @click="bukaTtdBaris(b)">Tanda tangani</button>
                      </template>
                    </div>
                  </td>
                </tr>
                <tr v-if="terbuka === b.pekerja.id && b.keputusan" class="kl-rinci">
                  <td colspan="7">
                    <dl class="kl-dl">
                      <template v-if="klinis">
                        <div><dt>Dasar pemeriksaan</dt><dd>
                          <template v-if="b.keputusan.pemeriksaan">{{ tgl(b.keputusan.pemeriksaan.tanggal) }} · {{ b.keputusan.pemeriksaan.jenis }}</template>
                          <template v-else>Tanpa pemeriksaan terkait</template>
                        </dd></div>
                        <div><dt>Catatan klinis</dt><dd>{{ b.keputusan.catatan_klinis || '—' }}</dd></div>
                        <div v-if="b.keputusan.alasan_amandemen"><dt>Alasan amandemen v{{ b.keputusan.versi }}</dt><dd>{{ b.keputusan.alasan_amandemen }}</dd></div>
                      </template>
                      <div v-if="b.keputusan.sinkron_pesan"><dt>OHSEC Statistik</dt><dd>{{ b.keputusan.sinkron_pesan }}</dd></div>
                    </dl>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
        <p v-if="!tersaring.length" class="mh-kosong m-4">{{ baris.length ? 'Tidak ada pekerja yang cocok dengan saringan ini.' : 'Belum ada pekerja aktif.' }}</p>
        <div v-if="tersaring.length > tampil.length" class="flex items-center justify-center gap-3 p-4">
          <span class="text-[12px] text-stone-500">Menampilkan {{ n(tampil.length, 0) }} dari {{ n(tersaring.length, 0) }}</span>
          <button type="button" class="eq-btn-lain" @click="batas += LANGKAH">Tampilkan {{ Math.min(LANGKAH, tersaring.length - tampil.length) }} lagi</button>
        </div>
      </div>

      <!-- menunggu tanda tangan -->
      <div v-else class="p-4 pt-3">
        <p class="mh-petunjuk mb-3">Pemeriksaan terakhir tiap pekerja yang belum punya keputusan bertanda tangan — prioritas tertinggi lebih dulu, lalu yang paling lama menunggu.</p>
        <p v-if="!menunggu.length" class="mh-kosong">Tidak ada pemeriksaan yang menunggu tanda tangan.</p>
        <ul v-else class="kl-tunggu">
          <li v-for="m in menunggu" :key="m.pemeriksaan_id">
            <div class="min-w-0">
              <p class="font-extrabold text-cam-ink truncate">{{ m.pekerja.nama }}</p>
              <p class="text-[11px] text-stone-500">
                <span class="mh-kode">{{ m.pekerja.kode }}</span> · {{ m.pekerja.departemen ?? '—' }}<template v-if="m.pekerja.jabatan"> · {{ m.pekerja.jabatan }}</template>
              </p>
              <p class="mt-1 flex flex-wrap items-center gap-1.5">
                <span v-if="m.pekerja.kritis" class="mh-pita polos mh-ungu">safety-critical</span>
                <span v-if="m.prioritas" class="mh-pita polos" :class="PITA_PRIORITAS[m.prioritas]">{{ m.prioritas_label }}</span>
                <span v-if="m.rahma" class="mh-pita polos" :class="PITA_RAHMA[m.rahma]">RAHMA {{ m.rahma }}</span>
              </p>
            </div>
            <div class="text-[12px] text-stone-600 whitespace-nowrap">
              <span class="num font-bold">{{ tgl(m.tanggal) }}</span>
              <span class="block text-[11px] text-stone-500">{{ m.jenis }}</span>
            </div>
            <div class="flex flex-wrap justify-end gap-1.5">
              <Link :href="profil(m.pekerja.id, m.pemeriksaan_id)" class="eq-btn-mini inline-flex items-center gap-1"><Ikon nama="eye" :ukuran="13" />Buka rekam</Link>
              <button v-if="bolehTtd" type="button" class="eq-btn-mini kl-ttd" @click="bukaTtd(m.pekerja, { id: m.pemeriksaan_id, tanggal: m.tanggal, jenis: m.jenis })">Tanda tangani</button>
            </div>
          </li>
        </ul>
        <p v-if="menunggu.length >= 300" class="mh-petunjuk mt-3">Menampilkan 300 teratas.</p>
      </div>
    </section>

    <!-- panel tanda tangan / amandemen -->
    <div v-if="panel" class="mh-latar" @click.self="tutupPanel" @keydown.esc="tutupPanel">
      <form ref="formPanel" class="mh-panel" role="dialog" aria-modal="true" :aria-label="panel.jenis === 'ttd' ? 'Tanda tangani keputusan kelayakan' : 'Amandemen keputusan kelayakan'" novalidate @submit.prevent="kirimPanel">
        <div class="flex items-start justify-between gap-3 mb-4">
          <div class="min-w-0">
            <p class="mh-kepala-panel">{{ panel.jenis === 'ttd' ? 'Keputusan kelayakan' : `Amandemen · versi ${panel.k.versi} → ${panel.k.versi + 1}` }}</p>
            <h2 class="text-[17px] font-black text-cam-ink truncate">{{ panel.orang.nama }}</h2>
            <p class="text-[11.5px] text-stone-500"><span class="mh-kode">{{ panel.orang.kode }}</span> · {{ panel.orang.departemen ?? '—' }}<template v-if="panel.orang.jabatan"> · {{ panel.orang.jabatan }}</template></p>
          </div>
          <button type="button" class="mh-x" aria-label="Tutup" @click="tutupPanel">×</button>
        </div>

        <p v-if="panel.jenis === 'ttd'" class="mh-catatan mb-4">
          <template v-if="panel.periksa">Dasar: pemeriksaan <b>{{ tgl(panel.periksa.tanggal) }}</b> · {{ panel.periksa.jenis }}.</template>
          <template v-else>Tanpa pemeriksaan terkait — masa berlaku dihitung dari hari ini.</template>
          Keputusan aktif sebelumnya, bila ada, otomatis digantikan.
        </p>
        <p v-else class="mh-catatan mb-4">
          Versi {{ panel.k.versi }}: <b>{{ panel.k.status_label }}</b><template v-if="panel.k.berlaku_sampai">, berlaku sampai {{ tgl(panel.k.berlaku_sampai) }}</template>.
          Versi ini tidak dihapus — amandemen menjadi versi baru bersama alasannya.
        </p>

        <div v-if="galatUmum.length" class="mh-catatan bahaya mb-4" role="alert">
          <p v-for="[k, v] in galatUmum" :key="k">{{ v }}</p>
        </div>

        <fieldset class="space-y-2">
          <legend class="mh-label mb-1">Status kelayakan</legend>
          <label v-for="s in URUT_KELAYAKAN" :key="s" class="kl-pilih" :class="{ aktif: f.status === s }">
            <input v-model="f.status" type="radio" name="status" :value="s" class="sr-only">
            <i class="kl-titik" :style="{ background: WARNA_KELAYAKAN[s] }" />
            <span class="min-w-0">
              <b>{{ labelStatus[s] ?? s }}</b>
              <small>{{ KET_STATUS[s] }}</small>
            </span>
            <Ikon v-if="f.status === s" nama="check" :ukuran="16" class="ml-auto kl-centang" />
          </label>
          <span v-if="galat.status" class="mh-galat">{{ galat.status }}</span>
        </fieldset>

        <div class="space-y-3 mt-4">
          <label class="mh-label">Pembatasan kerja{{ f.status === 'fit_with_restrictions' ? '' : ' (opsional)' }}
            <textarea v-model="f.pembatasan" rows="2" maxlength="300" class="mh-isian" :class="{ salah: galat.pembatasan || (f.status === 'fit_with_restrictions' && !f.pembatasan.trim()) }"
                      placeholder="Mis. tidak bekerja di ketinggian; tidak mengoperasikan unit pada shift malam" />
            <span v-if="galat.pembatasan" class="mh-galat">{{ galat.pembatasan }}</span>
            <span v-else-if="f.status === 'fit_with_restrictions' && !f.pembatasan.trim()" class="mh-petunjuk text-amber-700">Wajib diisi untuk Fit dengan pembatasan.</span>
          </label>

          <label class="mh-label">Berlaku sampai
            <input v-model="f.berlaku_sampai" type="date" class="mh-isian" :class="{ salah: galat.berlaku_sampai || berlakuSalah }" :min="dasar">
            <span v-if="galat.berlaku_sampai" class="mh-galat">{{ galat.berlaku_sampai }}</span>
            <span v-else-if="berlakuSalah" class="mh-galat">Tidak boleh sebelum {{ tgl(dasar) }}.</span>
            <span v-else-if="!f.berlaku_sampai && berlakuOtomatis" class="mh-petunjuk">Kosongkan untuk otomatis {{ tgl(berlakuOtomatis) }} ({{ interval }} bulan dari {{ tgl(dasar) }}).</span>
            <span v-else-if="!f.berlaku_sampai" class="mh-petunjuk">Untuk status tidak layak, isi tanggal penilaian ulang bila sudah direncanakan.</span>
          </label>

          <label v-if="klinis" class="mh-label">Catatan klinis (opsional)
            <textarea v-model="f.catatan_klinis" rows="3" maxlength="2000" class="mh-isian" :class="{ salah: galat.catatan_klinis }" />
            <span class="mh-petunjuk">Disimpan terenkripsi dan hanya terlihat oleh tenaga kesehatan — HR hanya melihat status dan pembatasan.</span>
            <span v-if="galat.catatan_klinis" class="mh-galat">{{ galat.catatan_klinis }}</span>
          </label>

          <label v-if="panel.jenis === 'amandemen'" class="mh-label">Alasan amandemen
            <textarea v-model="f.alasan" rows="2" minlength="5" maxlength="300" class="mh-isian" :class="{ salah: galat.alasan }" required
                      placeholder="Mis. hasil konsultasi spesialis jantung sudah keluar" />
            <span class="mh-petunjuk">{{ f.alasan.trim().length }}/300 · minimal 5 karakter</span>
            <span v-if="galat.alasan" class="mh-galat">{{ galat.alasan }}</span>
          </label>
        </div>

        <div class="flex flex-wrap justify-end gap-2 mt-5">
          <button type="button" class="eq-btn-lain" :disabled="sibuk" @click="tutupPanel">Batal</button>
          <button type="submit" class="eq-btn-utama" :disabled="!bolehKirimPanel">{{ sibuk ? 'Menyimpan…' : 'Tanda tangani' }}</button>
        </div>
      </form>
    </div>

    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>

<style scoped>
.kl-titik { width: 9px; height: 9px; border-radius: 99px; display: inline-block; flex: none; }
.kl-jadwal { display: grid; gap: 4px; }
.kl-jadwal button { width: 100%; display: grid; grid-template-columns: 112px minmax(0, 1fr) 40px; align-items: center; gap: 10px; padding: 4px 8px; border-radius: 9px; min-height: 30px; text-align: left; }
.kl-jadwal button:hover:not(:disabled), .kl-jadwal button:focus-visible { background: #F3FAF9; outline: none; }
.kl-jadwal button.aktif { background: #E3F3F1; box-shadow: inset 0 0 0 1px #0C6670; }
.kl-jadwal button:disabled { cursor: default; }
.kl-bulan { font-size: 12px; font-weight: 700; color: #44403C; }
.kl-bulan.kl-lewat { color: #B42318; }
.kl-rel { height: 12px; border-radius: 99px; background: #F1F0EE; overflow: hidden; display: block; }
.kl-rel i { display: block; height: 100%; border-radius: 99px; }
.kl-jadwal b { font-size: 12.5px; font-weight: 800; color: #10262E; text-align: right; }
.kl-tabel td { vertical-align: top; }
.kl-rinci td { background: #FAFAF9; }
.kl-dl { display: grid; gap: 8px 20px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); font-size: 12px; }
.kl-dl dt { font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; color: #78716C; }
.kl-dl dd { color: #292524; margin-top: 2px; white-space: pre-line; }
.kl-ttd { background: #0C6670; color: #fff; border-color: #0C6670; }
.kl-ttd:hover { background: #0A5560; color: #fff; }
.kl-tunggu { display: grid; gap: 8px; }
.kl-tunggu li { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; gap: 14px; padding: 10px 12px; border: 1px solid #ECEBE9; border-radius: 13px; }
.kl-pilih { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border: 1px solid #E7E5E4; border-radius: 12px; cursor: pointer; min-height: 48px; }
.kl-pilih:hover { border-color: #0C6670; }
.kl-pilih.aktif { border-color: #0C6670; box-shadow: inset 0 0 0 1px #0C6670; background: #F3FAF9; }
.kl-pilih:focus-within { outline: 2px solid #0C6670; outline-offset: 2px; }
.kl-pilih b { display: block; font-size: 13px; font-weight: 800; color: #10262E; }
.kl-pilih small { display: block; font-size: 11px; color: #78716C; }
.kl-centang { color: #0C6670; }
@media (max-width: 640px) {
  .kl-tunggu li { grid-template-columns: minmax(0, 1fr); gap: 8px; }
  .kl-jadwal button { grid-template-columns: 96px minmax(0, 1fr) 36px; }
}

:root[data-tema="gelap"] .kl-jadwal button:hover:not(:disabled), :root[data-tema="gelap"] .kl-jadwal button:focus-visible { background: #1A2A2E; }
:root[data-tema="gelap"] .kl-jadwal button.aktif { background: #10282B; box-shadow: inset 0 0 0 1px #5FC4B4; }
:root[data-tema="gelap"] .kl-bulan { color: #C8D3D7; }
:root[data-tema="gelap"] .kl-bulan.kl-lewat { color: #FCA5A5; }
:root[data-tema="gelap"] .kl-rel { background: #1F2B30; }
:root[data-tema="gelap"] .kl-jadwal b { color: #E8EDEF; }
:root[data-tema="gelap"] .kl-rinci td { background: #172327; }
:root[data-tema="gelap"] .kl-dl dt { color: #93A3AA; }
:root[data-tema="gelap"] .kl-dl dd { color: #D5DDE1; }
:root[data-tema="gelap"] .kl-ttd { background: #0F7C80; border-color: #0F7C80; color: #fff; }
:root[data-tema="gelap"] .kl-ttd:hover { background: #12898D; color: #fff; }
:root[data-tema="gelap"] .kl-tunggu li { border-color: #26363C; }
:root[data-tema="gelap"] .kl-pilih { border-color: #2E3F45; }
:root[data-tema="gelap"] .kl-pilih.aktif { background: #10282B; border-color: #5FC4B4; box-shadow: inset 0 0 0 1px #5FC4B4; }
:root[data-tema="gelap"] .kl-pilih b { color: #E8EDEF; }
:root[data-tema="gelap"] .kl-pilih small { color: #93A3AA; }
:root[data-tema="gelap"] .kl-centang { color: #8DE0D2; }
</style>
