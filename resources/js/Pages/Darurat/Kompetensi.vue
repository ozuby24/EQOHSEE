<script setup lang="ts">
/**
 * Kompetensi ERT: matriks anggota × kompetensi, pelatihan beserta
 * hasilnya, dan kesiapan fisik (MCU, fit test, golongan darah).
 *
 * Anggota dihitung siap penuh hanya bila semua kompetensi wajib regunya
 * berlaku, MCU-nya fit dan belum lewat, dan, bila regunya memakai SCBA,
 * fit test-nya lulus. Alasan yang kurang disebut satu per satu supaya
 * koordinator tahu apa yang diurus.
 *
 * Peserta pelatihan yang dinyatakan lulus langsung mendapat catatan
 * kompetensi; tidak ada sertifikat yang diketik dua kali.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Sel { status: 'berlaku' | 'segera' | 'lewat' | 'kosong'; wajib: boolean; sampai: string | null }
interface Sertifikat {
  id: number; kompetensi: string; label: string; nama_lain: string | null; nomor: string | null; lembaga: string | null;
  terbit: string | null; berlaku_sampai: string | null; sampaiLabel: string | null; berlaku: boolean; dariPelatihan: boolean;
  urlUbah: string; urlHapus: string;
}
interface Fisik {
  mcu_tanggal: string | null; mcu_hasil: string | null; mcu_berlaku_sampai: string | null; fit_test_tanggal: string | null;
  fit_test_hasil: string | null; fit_test_berlaku_sampai: string | null; golongan_darah: string | null;
}
interface Anggota {
  id: number; nama: string; jabatan: string | null; regu: string | null; peran: string | null; mitra: string | null;
  golongan_darah: string | null; status: 'siap' | 'segera' | 'belum'; kurang: string[]; segera: string[];
  sel: Record<string, Sel>; fisik: Fisik; labelMcu: string | null; mcuSampai: string | null; sertifikat: Sertifikat[];
  urlKompetensi: string; urlFisik: string;
}
interface Peserta { id: number; nama: string | null; hadir: boolean; lulus: boolean | null; nilai: number | null }
interface Pelatihan {
  id: number; kode: string; judul: string; tanggal: string; kompetensi: string | null; jam: number | null; penyelenggara: string | null;
  lokasi: string | null; masa_berlaku_bulan: number | null; peserta: Peserta[]; urlHasil: string; urlHapus: string;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  ringkas: { total: number; siap: number; segera: number; belum: number; lewat: number };
  kolom: Array<{ kunci: string; label: string }>;
  anggota: Anggota[];
  pelatihan: Pelatihan[];
  opsi: { kompetensi: Opsi[]; mcu: Opsi[]; fitTest: Opsi[]; anggota: Opsi[] };
  tautan: { pelatihan: string; tim: string; dasbor: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();

const saring = ref<'semua' | 'siap' | 'segera' | 'belum'>('semua');
const tampil = computed(() => (saring.value === 'semua' ? props.anggota : props.anggota.filter((a) => a.status === saring.value)));
const dipilihId = ref<number | null>(null);
const dipilih = computed(() => props.anggota.find((a) => a.id === dipilihId.value) ?? null);

function pilih(a: Anggota) {
  dipilihId.value = dipilihId.value === a.id ? null : a.id;
  sertBuka.value = false;
  Object.assign(fisik, {
    golongan_darah: a.fisik.golongan_darah ?? '', mcu_tanggal: a.fisik.mcu_tanggal ?? '', mcu_hasil: a.fisik.mcu_hasil ?? '',
    mcu_berlaku_sampai: a.fisik.mcu_berlaku_sampai ?? '', fit_test_tanggal: a.fisik.fit_test_tanggal ?? '',
    fit_test_hasil: a.fisik.fit_test_hasil ?? '', fit_test_berlaku_sampai: a.fisik.fit_test_berlaku_sampai ?? '',
  });
  fisik.clearErrors();
}

/* ── sertifikat ── */
const kosongSert = () => ({ kompetensi: 'first_aid', nama_lain: '', nomor: '', lembaga: '', terbit: '', berlaku_sampai: '' });
const sert = useForm(kosongSert());
const sertSunting = ref<Sertifikat | null>(null);
const sertBuka = ref(false);
function sertBaru() {
  sertSunting.value = null;
  Object.assign(sert, kosongSert());
  sert.clearErrors();
  sertBuka.value = true;
}
function sertUbah(s: Sertifikat) {
  sertSunting.value = s;
  Object.assign(sert, {
    kompetensi: s.kompetensi, nama_lain: s.nama_lain ?? '', nomor: s.nomor ?? '', lembaga: s.lembaga ?? '',
    terbit: s.terbit ?? '', berlaku_sampai: s.berlaku_sampai ?? '',
  });
  sert.clearErrors();
  sertBuka.value = true;
}
function sertSimpan() {
  if (!dipilih.value) return;
  const kirim = sert.transform((d) => ({ ...d, terbit: d.terbit || null, berlaku_sampai: d.berlaku_sampai || null }));
  const selesai = { preserveScroll: true, onSuccess: () => { sertBuka.value = false; } };
  if (sertSunting.value) kirim.put(sertSunting.value.urlUbah, selesai);
  else kirim.post(dipilih.value.urlKompetensi, selesai);
}
async function sertHapus(s: Sertifikat) {
  if (!(await tanya({ judul: 'Hapus sertifikat?', pesan: `${s.label} akan dihapus dari catatan anggota ini.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(s.urlHapus, { preserveScroll: true });
}

/* ── kesiapan fisik ── */
const fisik = useForm({
  golongan_darah: '', mcu_tanggal: '', mcu_hasil: '', mcu_berlaku_sampai: '', fit_test_tanggal: '', fit_test_hasil: '', fit_test_berlaku_sampai: '',
});
function fisikSimpan() {
  if (!dipilih.value) return;
  fisik.transform((d) => Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v === '' ? null : v])))
    .put(dipilih.value.urlFisik, { preserveScroll: true });
}

/* ── pelatihan ── */
const kosongLatih = () => ({
  judul: '', kompetensi: '', tanggal: '', jam: '' as number | '', penyelenggara: '', lokasi: '', masa_berlaku_bulan: '' as number | '',
  catatan: '', peserta: [] as number[],
});
const latih = useForm(kosongLatih());
const latihBuka = ref(false);
function latihBaru() {
  Object.assign(latih, kosongLatih());
  latih.clearErrors();
  latihBuka.value = true;
}
function latihSimpan() {
  latih.transform((d) => ({
    ...d, kompetensi: d.kompetensi || null, jam: d.jam === '' ? null : d.jam,
    masa_berlaku_bulan: d.masa_berlaku_bulan === '' ? null : d.masa_berlaku_bulan,
  })).post(props.tautan.pelatihan, { preserveScroll: true, onSuccess: () => { latihBuka.value = false; } });
}
async function latihHapus(p: Pelatihan) {
  if (!(await tanya({ judul: 'Hapus pelatihan?', pesan: `${p.kode} · ${p.judul} akan dihapus. Sertifikat yang sudah terbit tetap tercatat.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(p.urlHapus, { preserveScroll: true });
}

const hasilUntuk = ref<number | null>(null);
const hasil = ref<Array<{ id: number; nama: string | null; hadir: boolean; lulus: string; nilai: number | '' }>>([]);
function hasilBuka(p: Pelatihan) {
  hasilUntuk.value = hasilUntuk.value === p.id ? null : p.id;
  hasil.value = p.peserta.map((x) => ({ id: x.id, nama: x.nama, hadir: x.hadir, lulus: x.lulus === null ? '' : x.lulus ? '1' : '0', nilai: x.nilai ?? '' }));
}
function hasilSimpan(p: Pelatihan) {
  router.post(p.urlHasil, {
    peserta: hasil.value.map((x) => ({ id: x.id, hadir: x.hadir, lulus: x.lulus === '' ? null : x.lulus === '1', nilai: x.nilai === '' ? null : x.nilai })),
  }, { preserveScroll: true, onSuccess: () => { hasilUntuk.value = null; } });
}

const NADA_SEL: Record<Sel['status'], string> = {
  berlaku: 'bg-emerald-500', segera: 'bg-amber-400', lewat: 'bg-red-500', kosong: 'bg-stone-200',
};
const NADA_STATUS: Record<Anggota['status'], { teks: string; kelas: string }> = {
  siap: { teks: 'Siap penuh', kelas: 'bg-emerald-50 text-emerald-700' },
  segera: { teks: 'Segera habis', kelas: 'bg-amber-50 text-amber-700' },
  belum: { teks: 'Belum siap', kelas: 'bg-red-50 text-red-600' },
};
const ketSel = (s: Sel) => (s.status === 'kosong' ? (s.wajib ? 'Wajib, belum ada' : 'Tidak ada')
  : `${s.status === 'lewat' ? 'Lewat' : s.status === 'segera' ? 'Segera habis' : 'Berlaku'}${s.sampai ? ' sampai ' + s.sampai : ''}${s.wajib ? ' (wajib)' : ''}`);

const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] transition';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
const tombolKecil = 'rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50';
const tombolHapus = 'rounded-lg border border-red-200 px-3 py-1.5 text-[11.5px] font-bold text-red-600 hover:bg-red-50';
const tombolUtama = 'lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold hover:brightness-105 transition disabled:opacity-60';
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100';
</script>

<template>
  <Head :title="judul" />
  <Dialog v-bind="dialog" @batal="tutupDialog" @lanjut="lanjut" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <Link :href="tautan.dasbor" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke dasbor</Link>
      <div class="flex flex-wrap gap-2">
        <Link :href="tautan.tim" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50">Atur kompetensi wajib per regu</Link>
        <button type="button" :class="tombolUtama" @click="latihBaru">+ Pelatihan</button>
      </div>
    </div>

    <div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
      <button v-for="k in ([
        { kunci: 'siap', label: 'Siap penuh', nilai: ringkas.siap, warna: 'text-emerald-600' },
        { kunci: 'segera', label: 'Siap, ada yang segera habis', nilai: ringkas.segera, warna: 'text-amber-600' },
        { kunci: 'belum', label: 'Belum siap', nilai: ringkas.belum, warna: 'text-red-600' },
        { kunci: 'semua', label: 'Sertifikat lewat (semua anggota)', nilai: ringkas.lewat, warna: ringkas.lewat ? 'text-red-600' : 'text-emerald-600' },
      ] as const)" :key="k.kunci" type="button" :class="[kartu, saring === k.kunci ? 'ring-2 ring-cam-lime' : '']" class="p-4 text-left"
              @click="saring = saring === k.kunci ? 'semua' : k.kunci">
        <div class="stat stat-sm leading-none" :class="k.warna">{{ k.nilai }}<span v-if="k.kunci !== 'semua'" class="text-[13px] text-stone-400">/{{ ringkas.total }}</span></div>
        <div class="text-[11px] text-stone-400 mt-1.5 leading-snug">{{ k.label }}</div>
      </button>
    </div>

    <form v-if="latihBuka" :class="kartu" class="p-5 space-y-3" @submit.prevent="latihSimpan">
      <div class="text-[13.5px] font-bold text-cam-ink">Pelatihan baru</div>
      <div class="grid gap-3 md:grid-cols-4">
        <label class="md:col-span-2"><span :class="label">Judul pelatihan</span>
          <input v-model="latih.judul" :class="isian" required maxlength="200" placeholder="Pelatihan rope rescue dasar">
        </label>
        <label><span :class="label">Memberi kompetensi</span>
          <select v-model="latih.kompetensi" :class="isian">
            <option value="">Tidak memberi sertifikat</option>
            <option v-for="o in opsi.kompetensi" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Tanggal</span>
          <input v-model="latih.tanggal" type="date" :class="isian" required>
        </label>
        <label><span :class="label">Durasi (jam)</span>
          <input v-model="latih.jam" type="number" step="0.5" min="0" max="999" :class="isian">
        </label>
        <label><span :class="label">Masa berlaku sertifikat (bulan)</span>
          <input v-model="latih.masa_berlaku_bulan" type="number" min="1" max="240" :class="isian" placeholder="Kosong = tanpa batas">
        </label>
        <label><span :class="label">Penyelenggara</span>
          <input v-model="latih.penyelenggara" :class="isian" maxlength="160">
        </label>
        <label><span :class="label">Lokasi</span>
          <input v-model="latih.lokasi" :class="isian" maxlength="160">
        </label>
      </div>
      <fieldset class="rounded-xl bg-stone-50 p-3">
        <legend class="text-[11px] font-bold text-stone-500 px-1">Peserta ({{ latih.peserta.length }})</legend>
        <div class="grid gap-1 sm:grid-cols-2 lg:grid-cols-3 max-h-56 overflow-y-auto">
          <label v-for="o in opsi.anggota" :key="o.nilai" class="flex items-center gap-2 text-[12px] text-stone-600 py-1">
            <input v-model="latih.peserta" type="checkbox" :value="Number(o.nilai)" class="rounded border-stone-300"> {{ o.label }}
          </label>
        </div>
      </fieldset>
      <div class="flex flex-wrap gap-2">
        <button type="submit" :disabled="latih.processing" :class="tombolUtama">Simpan pelatihan</button>
        <button type="button" :class="tombolKecil" @click="latihBuka = false">Batal</button>
      </div>
    </form>

    <section :class="kartu" class="p-5 space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-[13.5px] font-bold text-cam-ink">Matriks kompetensi</h2>
        <div class="flex flex-wrap items-center gap-3 text-[11px] text-stone-500">
          <span class="flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full bg-emerald-500" /> Berlaku</span>
          <span class="flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full bg-amber-400" /> Habis ≤ 30 hari</span>
          <span class="flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full bg-red-500" /> Lewat</span>
          <span class="flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full ring-2 ring-red-400 bg-white" /> Wajib, belum ada</span>
        </div>
      </div>
      <div v-if="anggota.length" class="overflow-x-auto">
        <table class="w-full text-[12px]" :style="{ minWidth: (260 + kolom.length * 56) + 'px' }">
          <thead>
            <tr class="text-stone-400 align-bottom">
              <th class="py-2 pr-3 text-left font-bold">Anggota</th>
              <th class="py-2 pr-3 text-left font-bold">Status</th>
              <th v-for="k in kolom" :key="k.kunci" class="py-2 px-1 font-bold w-14">
                <span class="block text-[10px] leading-tight [writing-mode:vertical-rl] rotate-180 mx-auto max-h-36">{{ k.label }}</span>
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-100">
            <tr v-for="a in tampil" :key="a.id" class="cursor-pointer hover:bg-stone-50" :class="dipilihId === a.id ? 'bg-lime-50/60' : ''" @click="pilih(a)">
              <td class="py-2 pr-3">
                <button type="button" class="text-left font-bold text-cam-ink hover:underline" @click.stop="pilih(a)">{{ a.nama }}</button>
                <div class="text-[10.5px] text-stone-400">{{ a.regu || 'Tanpa regu' }}<template v-if="a.mitra"> · {{ a.mitra }}</template></div>
              </td>
              <td class="py-2 pr-3"><span :class="[chip, NADA_STATUS[a.status].kelas]">{{ NADA_STATUS[a.status].teks }}</span></td>
              <td v-for="k in kolom" :key="k.kunci" class="py-2 px-1 text-center">
                <span class="inline-block h-3.5 w-3.5 rounded-full" :title="ketSel(a.sel[k.kunci])"
                      :class="a.sel[k.kunci].status === 'kosong' && a.sel[k.kunci].wajib ? 'ring-2 ring-red-400 bg-white' : NADA_SEL[a.sel[k.kunci].status]"
                      :aria-label="`${k.label}: ${ketSel(a.sel[k.kunci])}`" role="img" />
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="text-[12px] text-stone-400">Belum ada anggota ERT. Tambahkan anggota di halaman Tim Tanggap Darurat.</p>
    </section>

    <section v-if="dipilih" :class="kartu" class="p-5 space-y-4">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-[14px] font-bold text-cam-ink">{{ dipilih.nama }}</h2>
            <span :class="[chip, NADA_STATUS[dipilih.status].kelas]">{{ NADA_STATUS[dipilih.status].teks }}</span>
            <span v-if="dipilih.golongan_darah" :class="chip" class="bg-red-50 text-red-700">Gol. darah {{ dipilih.golongan_darah }}</span>
          </div>
          <div class="text-[11.5px] text-stone-400">{{ dipilih.jabatan || 'Jabatan belum diisi' }} · {{ dipilih.regu || 'Tanpa regu' }}<template v-if="dipilih.peran"> ({{ dipilih.peran }})</template></div>
        </div>
        <button type="button" :class="tombolKecil" @click="dipilihId = null">Tutup</button>
      </div>

      <div v-if="dipilih.kurang.length || dipilih.segera.length" class="grid gap-2 md:grid-cols-2">
        <div v-if="dipilih.kurang.length" class="rounded-xl bg-red-50 border border-red-200 p-3">
          <div class="text-[11.5px] font-bold text-red-700 mb-1">Yang kurang</div>
          <ul class="text-[11.5px] text-red-800 list-disc pl-4"><li v-for="(k, i) in dipilih.kurang" :key="i">{{ k }}</li></ul>
        </div>
        <div v-if="dipilih.segera.length" class="rounded-xl bg-amber-50 border border-amber-200 p-3">
          <div class="text-[11.5px] font-bold text-amber-800 mb-1">Segera habis</div>
          <ul class="text-[11.5px] text-amber-900 list-disc pl-4"><li v-for="(k, i) in dipilih.segera" :key="i">{{ k }}</li></ul>
        </div>
      </div>

      <div class="grid gap-5 lg:grid-cols-2">
        <div class="space-y-3">
          <div class="flex items-center justify-between gap-2">
            <h3 class="text-[12.5px] font-bold text-cam-ink">Sertifikat dan kompetensi</h3>
            <button type="button" :class="tombolKecil" @click="sertBaru">+ Sertifikat</button>
          </div>
          <form v-if="sertBuka" class="rounded-xl bg-stone-50 p-3 space-y-3" @submit.prevent="sertSimpan">
            <div class="grid gap-3 sm:grid-cols-2">
              <label class="sm:col-span-2"><span :class="label">Kompetensi</span>
                <select v-model="sert.kompetensi" :class="isian">
                  <option v-for="o in opsi.kompetensi" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
                </select>
              </label>
              <label v-if="sert.kompetensi === 'lainnya'" class="sm:col-span-2"><span :class="label">Nama kompetensi</span>
                <input v-model="sert.nama_lain" :class="isian" maxlength="160">
                <span v-if="sert.errors.nama_lain" class="block text-[11px] text-red-600 mt-1">{{ sert.errors.nama_lain }}</span>
              </label>
              <label><span :class="label">Nomor sertifikat</span>
                <input v-model="sert.nomor" :class="isian" maxlength="80">
              </label>
              <label><span :class="label">Lembaga penerbit</span>
                <input v-model="sert.lembaga" :class="isian" maxlength="160">
              </label>
              <label><span :class="label">Terbit</span>
                <input v-model="sert.terbit" type="date" :class="isian">
              </label>
              <label><span :class="label">Berlaku sampai</span>
                <input v-model="sert.berlaku_sampai" type="date" :class="isian">
                <span v-if="sert.errors.berlaku_sampai" class="block text-[11px] text-red-600 mt-1">{{ sert.errors.berlaku_sampai }}</span>
              </label>
            </div>
            <div class="flex gap-2">
              <button type="submit" :disabled="sert.processing" :class="tombolUtama">Simpan</button>
              <button type="button" :class="tombolKecil" @click="sertBuka = false">Batal</button>
            </div>
          </form>
          <ul v-if="dipilih.sertifikat.length" class="divide-y divide-stone-100">
            <li v-for="s in dipilih.sertifikat" :key="s.id" class="py-2 flex items-start justify-between gap-2">
              <div class="min-w-0">
                <div class="text-[12.5px] font-bold text-cam-ink">{{ s.label }}</div>
                <div class="text-[11px]" :class="s.berlaku ? 'text-stone-400' : 'text-red-600'">
                  {{ s.nomor || 'Tanpa nomor' }}<template v-if="s.lembaga"> · {{ s.lembaga }}</template> ·
                  {{ s.sampaiLabel ? (s.berlaku ? 'berlaku sampai ' : 'lewat sejak ') + s.sampaiLabel : 'tanpa batas waktu' }}
                  <template v-if="s.dariPelatihan"> · dari pelatihan</template>
                </div>
              </div>
              <div class="flex gap-1.5 shrink-0">
                <button type="button" :class="tombolKecil" @click="sertUbah(s)">Ubah</button>
                <button type="button" :class="tombolHapus" @click="sertHapus(s)">Hapus</button>
              </div>
            </li>
          </ul>
          <p v-else class="text-[12px] text-stone-400">Belum ada sertifikat tercatat.</p>
        </div>

        <form class="space-y-3" @submit.prevent="fisikSimpan">
          <h3 class="text-[12.5px] font-bold text-cam-ink">Kesiapan fisik</h3>
          <div class="grid gap-3 sm:grid-cols-2">
            <label><span :class="label">Golongan darah</span>
              <select v-model="fisik.golongan_darah" :class="isian">
                <option value="">Belum diisi</option>
                <option v-for="g in ['A', 'B', 'AB', 'O', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']" :key="g" :value="g">{{ g }}</option>
              </select>
            </label>
            <label><span :class="label">Hasil MCU</span>
              <select v-model="fisik.mcu_hasil" :class="isian">
                <option value="">Belum tercatat</option>
                <option v-for="o in opsi.mcu" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
              </select>
            </label>
            <label><span :class="label">Tanggal MCU</span>
              <input v-model="fisik.mcu_tanggal" type="date" :class="isian">
            </label>
            <label><span :class="label">MCU berlaku sampai</span>
              <input v-model="fisik.mcu_berlaku_sampai" type="date" :class="isian">
            </label>
            <label><span :class="label">Hasil fit test masker / SCBA</span>
              <select v-model="fisik.fit_test_hasil" :class="isian">
                <option value="">Belum tercatat</option>
                <option v-for="o in opsi.fitTest" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
              </select>
            </label>
            <label><span :class="label">Tanggal fit test</span>
              <input v-model="fisik.fit_test_tanggal" type="date" :class="isian">
            </label>
            <label><span :class="label">Fit test berlaku sampai</span>
              <input v-model="fisik.fit_test_berlaku_sampai" type="date" :class="isian">
            </label>
          </div>
          <button type="submit" :disabled="fisik.processing" :class="tombolUtama">Simpan kesiapan fisik</button>
        </form>
      </div>
    </section>

    <section :class="kartu" class="p-5 space-y-3">
      <h2 class="text-[13.5px] font-bold text-cam-ink">Riwayat pelatihan</h2>
      <ul v-if="pelatihan.length" class="divide-y divide-stone-100">
        <li v-for="p in pelatihan" :key="p.id" class="py-3 space-y-2">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
              <div class="flex flex-wrap items-center gap-2">
                <span class="text-[11px] font-bold text-stone-400">{{ p.kode }}</span>
                <span v-if="p.kompetensi" :class="chip" class="bg-lime-50 text-lime-800">{{ p.kompetensi }}</span>
              </div>
              <div class="text-[13px] font-bold text-cam-ink">{{ p.judul }}</div>
              <div class="text-[11px] text-stone-400">
                {{ p.tanggal }}<template v-if="p.jam"> · {{ p.jam }} jam</template><template v-if="p.penyelenggara"> · {{ p.penyelenggara }}</template>
                <template v-if="p.lokasi"> · {{ p.lokasi }}</template> · {{ p.peserta.length }} peserta,
                {{ p.peserta.filter((x) => x.lulus === true).length }} lulus
              </div>
            </div>
            <div class="flex gap-2 shrink-0">
              <button type="button" :class="tombolKecil" @click="hasilBuka(p)">{{ hasilUntuk === p.id ? 'Tutup hasil' : 'Isi hasil' }}</button>
              <button type="button" :class="tombolHapus" @click="latihHapus(p)">Hapus</button>
            </div>
          </div>
          <div v-if="hasilUntuk === p.id" class="rounded-xl bg-stone-50 p-3 space-y-2">
            <div v-for="x in hasil" :key="x.id" class="grid gap-2 grid-cols-[1fr_auto] sm:grid-cols-[1fr_auto_auto_auto] items-center">
              <span class="text-[12.5px] font-bold text-cam-ink">{{ x.nama }}</span>
              <label class="flex items-center gap-1.5 text-[12px] text-stone-600">
                <input v-model="x.hadir" type="checkbox" class="rounded border-stone-300"> Hadir
              </label>
              <select v-model="x.lulus" :disabled="!x.hadir" class="ring-focus rounded-lg border border-stone-200 px-2 py-1.5 text-[12px]" :aria-label="`Hasil ${x.nama}`">
                <option value="">Belum dinilai</option>
                <option value="1">Lulus</option>
                <option value="0">Tidak lulus</option>
              </select>
              <input v-model="x.nilai" type="number" min="0" max="100" class="ring-focus w-20 rounded-lg border border-stone-200 px-2 py-1.5 text-[12px]" :aria-label="`Nilai ${x.nama}`" placeholder="Nilai">
            </div>
            <p v-if="!hasil.length" class="text-[12px] text-stone-400">Pelatihan ini belum punya peserta.</p>
            <button v-else type="button" :class="tombolUtama" @click="hasilSimpan(p)">Simpan hasil</button>
          </div>
        </li>
      </ul>
      <p v-else class="text-[12px] text-stone-400">Belum ada pelatihan tercatat.</p>
    </section>
  </div>
</template>
