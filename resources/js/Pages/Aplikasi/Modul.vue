<script setup lang="ts">
/*
  Daftar modul aplikasi berkatalog — satu halaman untuk seluruh modul
  PROPERTIA dan Crocolie.

  Kolom, tipe, pilihan, dan kolom wajibnya dibaca dari katalog server
  (App\Support\Aplikasi\Katalog). Cari, saring, urutkan kolom, halaman
  25 baris, total kolom angka, tambah/ubah lewat panel, hapus dengan
  konfirmasi, ekspor CSV, dan cetak — sama dengan daftar MERANTI.
*/
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import Dialog from '../../Components/Dialog.vue';
import Lencana from '../../Components/Aplikasi/Lencana.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import { useDialog } from '../../dialog';
import { n } from '../../energi';

type Kolom = {
  k: string; l: string; t: 'teks' | 'panjang' | 'angka' | 'tanggal' | 'waktu' | 'pilih' | 'tautan' | 'hitung'; wajib: boolean; opsi: string[] | null;
  des: number | null; rapat?: boolean; satuan: string | null; lencana: boolean; petunjuk: string | null; saran: string | null; daftar: boolean;
  panjang: number | null; min: number | null; maks: number | null; besar: boolean; bawaan: string | number | null; tipe: string | null;
};
type Baris = Record<string, any> & { id: number };

const props = propHalaman();
const app = computed(() => props.aplikasi);
const m = computed(() => props.modul);
const izin = computed(() => props.izin ?? {});
const kolom = computed<Kolom[]>(() => m.value.kolom);
const kolomDaftar = computed(() => kolom.value.filter(k => k.daftar));
/** Modul yang bertambah lewat halaman lain (unggah foto, unggah KMZ): tombol Tambah menjadi tautan ke sana. */
const tambahDi = computed<string | null>(() => (m.value.tambahDi ? `/${app.value.kunci}/${m.value.tambahDi.slug}${kueriPerusahaan.value}` : null));
const kolomIsian = computed(() => kolom.value.filter(k => k.t !== 'hitung'));
const semua = computed<Baris[]>(() => props.baris ?? []);
const { dialog, tanya, batal, lanjut } = useDialog();
const tipe = (k: Kolom) => (k.t === 'hitung' ? (k.tipe ?? (k.des !== null ? 'angka' : 'teks')) : k.t);

/* ── cari, saring, urut, halaman ── */
const cari = ref('');
// Kuncinya diisi sejak awal: kotak pilihan yang v-model-nya undefined tidak memilih opsi "Semua".
const saring = reactive<Record<string, string>>(Object.fromEntries((props.modul?.filter ?? []).map((k: string) => [k, ''])));
const urut = ref<{ k: string; arah: 1 | -1 } | null>(null);
const hlm = ref(1);
const PER = 25;

const opsiSaring = computed(() => (m.value.filter ?? []).map((k: string) => {
  const kol = kolom.value.find(c => c.k === k);
  const ada = new Set(semua.value.map(b => b[k]).filter(v => v !== null && v !== '').map(String));
  // Pilihan mengikuti urutan katalog (urutan tahap), bukan abjad.
  const nilai = kol?.opsi ? [...kol.opsi.filter(o => ada.has(o)), ...[...ada].filter(v => !kol.opsi!.includes(v))] : [...ada].sort((a, b) => a.localeCompare(b, 'id', { numeric: true }));
  return { k, label: kol?.l ?? k, nilai };
}));

const tersaring = computed(() => {
  const q = cari.value.trim().toLowerCase();
  let r = semua.value.filter(b => Object.entries(saring).every(([k, v]) => !v || String(b[k] ?? '') === v));
  if (q) r = r.filter(b => kolomDaftar.value.some(k => String(b[k.k] ?? '').toLowerCase().includes(q)));
  if (urut.value) {
    const { k, arah } = urut.value;
    const kol = kolom.value.find(c => c.k === k);
    r = [...r].sort((a, b) => {
      const x = a[k], y = b[k];
      if (x === null || x === '' || x === undefined) return 1;
      if (y === null || y === '' || y === undefined) return -1;
      if (kol?.opsi) return (kol.opsi.indexOf(x) - kol.opsi.indexOf(y)) * arah;
      return (kol && tipe(kol) === 'angka' ? (Number(x) - Number(y)) : String(x).localeCompare(String(y), 'id', { numeric: true })) * arah;
    });
  }
  return r;
});
const jumlahHlm = computed(() => Math.max(1, Math.ceil(tersaring.value.length / PER)));
const barisHlm = computed(() => tersaring.value.slice((hlm.value - 1) * PER, hlm.value * PER));
watch([cari, () => ({ ...saring })], () => { hlm.value = 1; });

function aturUrut(k: string) {
  urut.value = urut.value?.k === k ? (urut.value.arah === 1 ? { k, arah: -1 } : null) : { k, arah: 1 };
}
function bersihkan() { cari.value = ''; Object.keys(saring).forEach(k => { saring[k] = ''; }); }

const total = computed(() => Object.fromEntries((m.value.jumlah ?? []).map((k: string) => [k, tersaring.value.reduce((a, b) => a + (Number(b[k]) || 0), 0)])));

/* ── tampilan sel ── */
function angka(k: Kolom, v: unknown): string {
  if (v === null || v === undefined || v === '') return '—';
  if (k.satuan === 'Rp') return 'Rp ' + n(v, 0);
  // `rapat`: kolom yang barisnya berlainan satuan (hasil ukur dBA, mg/m³,
  // m/s²) — desimal sampai `des`, tanpa nol di belakang: 87,6 · 0,021 · 85.
  const teks = k.rapat ? Number(v).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: k.des ?? 2 }) : n(v, k.des ?? 2);
  return teks + (k.satuan ? (k.satuan === '%' ? '%' : ' ' + k.satuan) : '');
}
function tanggal(v: unknown, jam = false): string {
  if (!v) return '—';
  const s = String(v);
  const d = new Date(s.length > 10 ? s.replace(' ', 'T') : s + 'T00:00:00');
  if (Number.isNaN(d.getTime())) return s;
  const t = d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
  return jam ? `${t} ${s.slice(11, 16)}` : t;
}

/* ── formulir ── */
const panel = ref(false);
const edit = ref<number | null>(null);
const isian = reactive<Record<string, any>>({});
const galat = ref<Record<string, string>>({});
const sibuk = ref(false);

function kosong(): Record<string, any> {
  const d: Record<string, any> = {};
  const kini = new Date();
  const hari = `${kini.getFullYear()}-${String(kini.getMonth() + 1).padStart(2, '0')}-${String(kini.getDate()).padStart(2, '0')}`;
  for (const k of kolomIsian.value) d[k.k] = k.bawaan ?? '';
  const tgl = kolomIsian.value.find(k => k.k === 'tanggal');
  if (d.tanggal === '' && tgl?.t === 'tanggal') d.tanggal = hari;
  if (d.tanggal === '' && tgl?.t === 'waktu') d.tanggal = `${hari}T${String(kini.getHours()).padStart(2, '0')}:${String(kini.getMinutes()).padStart(2, '0')}`;
  return d;
}
function buka(b?: Baris) {
  edit.value = b ? b.id : null;
  Object.keys(isian).forEach(k => delete isian[k]);
  Object.assign(isian, b ? Object.fromEntries(kolomIsian.value.map(k => [k.k, k.t === 'waktu' && b[k.k] ? String(b[k.k]).replace(' ', 'T') : (b[k.k] ?? '')])) : kosong());
  galat.value = {};
  panel.value = true;
}
function tutup() { panel.value = false; edit.value = null; }

const dasar = computed(() => `/${app.value.kunci}/data/${m.value.kunci}`);
function simpan() {
  sibuk.value = true;
  const url = edit.value ? `${dasar.value}/${edit.value}` : dasar.value;
  const data = Object.fromEntries(Object.entries(isian).map(([k, v]) => [k, v === '' ? null : v]));
  const opsi = {
    preserveScroll: true,
    onSuccess: () => tutup(),
    onError: (e: Record<string, string>) => { galat.value = e; },
    onFinish: () => { sibuk.value = false; },
  };
  if (edit.value) router.put(url, data, opsi); else router.post(url, data, opsi);
}

async function hapus(b: Baris) {
  const nama = String(b[kolom.value[0].k] ?? '#' + b.id);
  const ya = await tanya({ judul: `Hapus ${nama}?`, pesan: `Baris ini dihapus dari ${m.value.judul} dan tercatat di Log Aktivitas.`, labelAksi: 'Hapus', nada: 'bahaya' });
  if (ya) router.delete(`${dasar.value}/${b.id}`, { preserveScroll: true });
}

const kueriPerusahaan = computed(() => (props.perusahaan ? `?perusahaan=${props.perusahaan}` : ''));
const galatUmum = computed(() => Object.entries(galat.value).filter(([k]) => !kolomIsian.value.some(c => c.k === k)).map(([, v]) => v));
function cetak() { window.print(); }
const lebar = (k: Kolom) => k.t === 'panjang' || k.t === 'tautan' || k.k.startsWith('nama') || ['keterangan', 'catatan', 'alamat', 'uraian', 'barang', 'isi', 'keperluan'].includes(k.k);
</script>

<template>
  <Head :title="`${m.judul} · ${app.nama}`" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3 ap-tanpa-cetak">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" :grup="m.grup" :aktif="m.kunci" :tambahan="props.halaman?.[m.grup] ?? []" />
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <Kartu :judul="`${m.grup} · ${m.judul}`" :ket="`${tersaring.length} dari ${semua.length} baris${m.master ? ' · data master, dikelola peran pengelola' : ''}`" :ikon="m.ikon" warna="biru" rapat>
      <template #aksi>
        <div class="flex flex-wrap items-center gap-2 ap-tanpa-cetak">
          <a :href="`${dasar}/csv${kueriPerusahaan}`" class="eq-btn-lain inline-flex items-center gap-2"><Ikon nama="file-spreadsheet" :ukuran="15" />CSV</a>
          <button type="button" class="eq-btn-lain inline-flex items-center gap-2" @click="cetak"><Ikon nama="printer" :ukuran="15" />Cetak</button>
          <Link v-if="izin.tambah && tambahDi" :href="tambahDi" class="eq-btn-utama">+ {{ m.tambah }}</Link>
          <button v-else-if="izin.tambah" type="button" class="eq-btn-utama" @click="buka()">+ {{ m.tambah }}</button>
        </div>
      </template>

      <p class="px-5 pb-2 text-[12px] text-stone-500">{{ m.ket }}</p>

      <div class="px-5 pb-3 flex flex-wrap items-end gap-2 ap-tanpa-cetak">
        <label class="ap-label grow basis-[220px]">Cari
          <input v-model="cari" type="search" class="ap-isian" :placeholder="`Cari di ${m.judul.toLowerCase()}…`">
        </label>
        <label v-for="s in opsiSaring" :key="s.k" class="ap-label min-w-[140px]">{{ s.label }}
          <select v-model="saring[s.k]" class="ap-isian">
            <option value="">Semua</option>
            <option v-for="v in s.nilai" :key="v" :value="v">{{ v }}</option>
          </select>
        </label>
        <button v-if="cari || Object.values(saring).some(Boolean)" type="button" class="eq-btn-mini" @click="bersihkan">Hapus saringan</button>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-[12.5px] ap-tabel">
          <thead>
            <tr>
              <th class="w-10">#</th>
              <th v-for="k in kolomDaftar" :key="k.k" :class="{ 'text-right': tipe(k) === 'angka' }">
                <button type="button" class="ap-urut" @click="aturUrut(k.k)">{{ k.l }}<span v-if="k.satuan && k.satuan !== 'Rp'" class="font-normal"> ({{ k.satuan }})</span>
                  <span class="ap-panah">{{ urut?.k === k.k ? (urut.arah === 1 ? '▲' : '▼') : '' }}</span></button>
              </th>
              <th v-if="izin.ubah || izin.hapus" class="ap-tanpa-cetak" />
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-100">
            <tr v-for="(b, i) in barisHlm" :key="b.id">
              <td class="text-stone-400 num" :title="b._oleh ? 'Dicatat ' + b._oleh + ' · ' + b._dibuat : ''">{{ (hlm - 1) * PER + i + 1 }}</td>
              <td v-for="k in kolomDaftar" :key="k.k" :class="{ 'text-right num': tipe(k) === 'angka' }">
                <Lencana v-if="k.lencana" :nilai="b[k.k]" :nada="app.lencana" />
                <a v-else-if="k.t === 'tautan' && b[k.k]" :href="b[k.k]" target="_blank" rel="noopener noreferrer" class="ap-tautan">Buka ↗</a>
                <template v-else-if="tipe(k) === 'tanggal'">{{ tanggal(b[k.k]) }}</template>
                <template v-else-if="tipe(k) === 'waktu'">{{ tanggal(b[k.k], true) }}</template>
                <template v-else-if="tipe(k) === 'angka'">{{ angka(k, b[k.k]) }}</template>
                <span v-else-if="k.t === 'panjang'" class="ap-panjang">{{ b[k.k] === null || b[k.k] === '' ? '—' : b[k.k] }}</span>
                <template v-else>{{ b[k.k] === null || b[k.k] === '' ? '—' : b[k.k] }}</template>
              </td>
              <td v-if="izin.ubah || izin.hapus" class="text-right whitespace-nowrap ap-tanpa-cetak">
                <button v-if="izin.ubah" type="button" class="eq-btn-mini" @click="buka(b)">Ubah</button>
                <button v-if="izin.hapus" type="button" class="eq-btn-mini ap-hapus" @click="hapus(b)">Hapus</button>
              </td>
            </tr>
            <tr v-if="!barisHlm.length">
              <td :colspan="kolomDaftar.length + 2" class="px-5 py-8 text-center text-stone-400">
                {{ semua.length ? 'Tidak ada baris yang cocok dengan saringan.' : `Belum ada data ${m.judul}.` }}
                <Link v-if="!semua.length && izin.tambah && tambahDi" :href="tambahDi" class="eq-btn-mini ml-2">{{ m.tambah }}</Link>
                <button v-else-if="!semua.length && izin.tambah" type="button" class="eq-btn-mini ml-2" @click="buka()">{{ m.tambah }}</button>
              </td>
            </tr>
          </tbody>
          <tfoot v-if="tersaring.length && (m.jumlah ?? []).length">
            <tr>
              <td class="font-bold">Σ</td>
              <td v-for="k in kolomDaftar" :key="k.k" :class="{ 'text-right num font-bold': k.k in total }">{{ k.k in total ? angka(k, total[k.k]) : '' }}</td>
              <td v-if="izin.ubah || izin.hapus" class="ap-tanpa-cetak" />
            </tr>
          </tfoot>
        </table>
      </div>

      <div v-if="jumlahHlm > 1" class="px-5 py-3 flex flex-wrap items-center justify-between gap-2 text-[12px] text-stone-500 ap-tanpa-cetak">
        <span>Halaman {{ hlm }} dari {{ jumlahHlm }} · {{ tersaring.length }} baris</span>
        <div class="flex gap-1">
          <button type="button" class="eq-btn-mini" :disabled="hlm <= 1" @click="hlm--">‹ Sebelumnya</button>
          <button type="button" class="eq-btn-mini" :disabled="hlm >= jumlahHlm" @click="hlm++">Berikutnya ›</button>
        </div>
      </div>
    </Kartu>

    <!-- Panel tambah / ubah — dipindah ke <body>: kerangka halaman memakai transform,
         dan lapisan `fixed` di dalamnya hanya menutupi kolom konten, bukan layar. -->
    <Teleport to="body">
    <div v-if="panel" class="ap-latar" @click.self="tutup">
      <form class="ap-panel" role="dialog" aria-modal="true" :aria-label="edit ? `Ubah ${m.judul}` : m.tambah" @submit.prevent="simpan">
        <header class="flex items-start justify-between gap-3">
          <div>
            <p class="text-[11px] font-bold uppercase tracking-wide text-sky-800">{{ app.nama }} · {{ m.grup }}</p>
            <p class="text-[17px] font-black text-cam-ink">{{ edit ? `Ubah ${m.judul}` : m.tambah }}</p>
          </div>
          <button type="button" class="ap-x" aria-label="Tutup" @click="tutup">×</button>
        </header>

        <p v-for="g in galatUmum" :key="g" class="ap-galat mt-3">{{ g }}</p>

        <div class="grid gap-3 sm:grid-cols-2 mt-4">
          <label v-for="k in kolomIsian" :key="k.k" class="ap-label" :class="{ 'sm:col-span-2': lebar(k) }">
            <span>{{ k.l }}<span v-if="k.satuan" class="font-normal"> ({{ k.satuan }})</span><b v-if="k.wajib" class="text-red-600"> *</b></span>
            <select v-if="k.t === 'pilih'" v-model="isian[k.k]" class="ap-isian" :required="k.wajib">
              <option value="">— pilih —</option>
              <option v-for="o in k.opsi ?? []" :key="o" :value="o">{{ o }}</option>
              <option v-if="isian[k.k] && !(k.opsi ?? []).includes(isian[k.k])" :value="isian[k.k]">{{ isian[k.k] }}</option>
            </select>
            <textarea v-else-if="k.t === 'panjang'" v-model="isian[k.k]" class="ap-isian" rows="4" :maxlength="k.panjang ?? 5000" :required="k.wajib" />
            <input v-else-if="k.t === 'angka'" v-model="isian[k.k]" type="number" :step="k.des ? 1 / 10 ** k.des : 1" :min="k.min ?? 0" :max="k.maks ?? undefined" class="ap-isian num" :required="k.wajib">
            <input v-else-if="k.t === 'tanggal'" v-model="isian[k.k]" type="date" class="ap-isian" :required="k.wajib">
            <input v-else-if="k.t === 'waktu'" v-model="isian[k.k]" type="datetime-local" class="ap-isian" :required="k.wajib">
            <input v-else-if="k.t === 'tautan'" v-model="isian[k.k]" type="url" class="ap-isian" placeholder="https://…">
            <input v-else v-model="isian[k.k]" type="text" class="ap-isian" :class="{ uppercase: k.besar }" :maxlength="k.panjang ?? 190" :required="k.wajib" :list="k.saran ? `saran-${k.saran}` : undefined">
            <span v-if="k.petunjuk" class="ap-petunjuk">{{ k.petunjuk }}</span>
            <span v-if="galat[k.k]" class="ap-galat">{{ galat[k.k] }}</span>
          </label>
        </div>

        <datalist v-for="(daftar, s) in props.saran ?? {}" :id="`saran-${s}`" :key="s">
          <option v-for="v in daftar" :key="v" :value="v" />
        </datalist>

        <footer class="mt-5 flex flex-wrap justify-end gap-2">
          <button type="button" class="eq-btn-lain" @click="tutup">Batal</button>
          <button type="submit" class="eq-btn-utama" :disabled="sibuk">{{ sibuk ? 'Menyimpan…' : 'Simpan' }}</button>
        </footer>
      </form>
    </div>
    </Teleport>

    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>

<style scoped>
.ap-label { display: flex; flex-direction: column; gap: 4px; font-size: 11.5px; font-weight: 700; color: #57534E; }
.ap-isian { border-radius: 10px; border: 1px solid #E7E5E4; font-size: 12.5px; padding: 7px 10px; background: #fff; color: #1C1917; width: 100%; }
.ap-isian:focus { outline: 2px solid #4F8EF7; outline-offset: 0; border-color: #4F8EF7; }
.ap-petunjuk { font-size: 10.5px; font-weight: 500; color: #78716C; }
.ap-galat { font-size: 11px; font-weight: 700; color: #B91C1C; }
.ap-tabel thead th { text-align: left; font-size: 11px; font-weight: 700; color: #78716C; padding: 8px 10px; background: #FAFAF9; white-space: nowrap; }
.ap-tabel thead th.text-right { text-align: right; }
.ap-tabel td { padding: 8px 10px; vertical-align: top; }
.ap-tabel th:first-child, .ap-tabel td:first-child { padding-left: 20px; }
.ap-tabel tbody tr:hover { background: #F6F9FD; }
.ap-tabel tfoot td { padding: 9px 10px; background: #F2F6FC; border-top: 2px solid #C9DAF3; }
.ap-urut { font: inherit; color: inherit; display: inline-flex; align-items: center; gap: 4px; }
.ap-panah { font-size: 9px; color: #1E4E8C; min-width: 8px; }
.ap-panjang { display: block; max-width: 320px; white-space: pre-line; }
.ap-tautan { color: #1E4E8C; font-weight: 700; text-decoration: underline; }
.ap-hapus { color: #B91C1C; }
.ap-latar { position: fixed; inset: 0; z-index: 80; background: rgba(10, 22, 40, .45); display: flex; justify-content: flex-end; }
.ap-panel { width: min(580px, 100%); height: 100%; overflow-y: auto; background: #fff; padding: 22px 22px 28px; box-shadow: -12px 0 32px -12px rgba(0, 0, 0, .35); }
.ap-x { width: 34px; height: 34px; border-radius: 10px; font-size: 22px; line-height: 1; color: #57534E; background: #F5F5F4; }
@media print {
  .ap-tanpa-cetak { display: none !important; }
}
:root[data-tema="gelap"] .ap-label { color: #B4BEC3; }
:root[data-tema="gelap"] .ap-isian { background: #1B2124; border-color: #2E373C; color: #E8EDEF; }
:root[data-tema="gelap"] .ap-tabel thead th { background: #20272B; color: #93A1A8; }
:root[data-tema="gelap"] .ap-tabel tbody tr:hover { background: #20272B; }
:root[data-tema="gelap"] .ap-tabel tfoot td { background: #132238; border-top-color: #1E3A5F; }
:root[data-tema="gelap"] .ap-panel { background: #1B2124; }
:root[data-tema="gelap"] .ap-x { background: #2A3034; color: #D5DDE1; }
:root[data-tema="gelap"] .ap-galat { color: #F5A9A9; }
:root[data-tema="gelap"] .ap-tautan { color: #BFD5FA; }
</style>
