<script setup lang="ts">
/**
 * Struktur komando ERT: dari ERMC (KTT) sampai fungsi tim, digambar per
 * lapis supaya terbaca di ponsel tanpa garis bagan yang terpotong. Tiap
 * kartu menyebut atasannya, nomor yang dapat langsung ditekan, dan tugas
 * jabatannya.
 *
 * Di bawahnya kontraktor mitra yang ikut siaga beserta perjanjian
 * bantuannya. Perjanjian yang lewat ditandai, karena mitra yang
 * perjanjiannya habis belum tentu boleh dikerahkan.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Posisi {
  id: number; induk_id: number | null; lapis: string; labelLapis: string; jabatan: string; singkatan: string | null;
  fungsi: string | null; labelFungsi: string | null; nama: string | null; telepon: string | null; mitra_id: number | null;
  mitra: string | null; pekerja_id: number | null; tugas: string[]; urutan: number; urlUbah: string; urlHapus: string;
}
interface Mitra {
  id: number; nama: string; singkatan: string | null; pic: string | null; jabatan_pic: string | null; telepon: string | null;
  jumlah_personel: number | null; sumber_daya: string | null; nomor_perjanjian: string | null; berlaku_sampai: string | null;
  berlakuLabel: string | null; perjanjianLewat: boolean; aktif: boolean; urutan: number; anggotaTerdaftar: number;
  urlUbah: string; urlHapus: string;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  posisi: Posisi[];
  mitra: Mitra[];
  opsi: { lapis: Opsi[]; fungsi: Opsi[]; mitra: Opsi[]; pekerja: Array<Opsi & { telepon: string | null }> };
  tautan: { posisi: string; baku: string; mitra: string; dasbor: string; tim: string; cetak: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();

const perId = computed(() => new Map(props.posisi.map((p) => [p.id, p])));
const lapisan = computed(() => props.opsi.lapis
  .map((l) => ({ ...l, posisi: props.posisi.filter((p) => p.lapis === l.nilai) }))
  .filter((l) => l.posisi.length));
const terisi = computed(() => props.posisi.filter((p) => p.nama).length);

const terbuka = ref<Set<number>>(new Set());
function alihTugas(id: number) {
  terbuka.value = terbuka.value.has(id)
    ? new Set([...terbuka.value].filter((x) => x !== id))
    : new Set([...terbuka.value, id]);
}

/* ── jabatan ── */
const kosongPosisi = () => ({
  induk_id: '' as string | number, lapis: 'fungsi', jabatan: '', singkatan: '', fungsi: '', nama: '', telepon: '',
  mitra_id: '' as string | number, pekerja_id: '' as string | number, tugasTeks: '', urutan: 0 as number,
});
const posisiForm = useForm(kosongPosisi());
const posisiSunting = ref<Posisi | null>(null);
const posisiBuka = ref(false);

function posisiBaru(induk?: Posisi) {
  posisiSunting.value = null;
  Object.assign(posisiForm, kosongPosisi(), { induk_id: induk?.id ?? '', urutan: props.posisi.length });
  posisiForm.clearErrors();
  posisiBuka.value = true;
}
function posisiUbah(p: Posisi) {
  posisiSunting.value = p;
  Object.assign(posisiForm, {
    induk_id: p.induk_id ?? '', lapis: p.lapis, jabatan: p.jabatan, singkatan: p.singkatan ?? '', fungsi: p.fungsi ?? '',
    nama: p.nama ?? '', telepon: p.telepon ?? '', mitra_id: p.mitra_id ?? '', pekerja_id: p.pekerja_id ?? '',
    tugasTeks: p.tugas.join('\n'), urutan: p.urutan,
  });
  posisiForm.clearErrors();
  posisiBuka.value = true;
}
function posisiSimpan() {
  const kirim = posisiForm.transform((d) => ({
    induk_id: d.induk_id || null, lapis: d.lapis, jabatan: d.jabatan, singkatan: d.singkatan || null, fungsi: d.fungsi || null,
    nama: d.nama || null, telepon: d.telepon || null, mitra_id: d.mitra_id || null, pekerja_id: d.pekerja_id || null,
    tugas: d.tugasTeks.split('\n').map((t) => t.trim()).filter(Boolean), urutan: d.urutan,
  }));
  const selesai = { preserveScroll: true, onSuccess: () => { posisiBuka.value = false; } };
  if (posisiSunting.value) kirim.put(posisiSunting.value.urlUbah, selesai);
  else kirim.post(props.tautan.posisi, selesai);
}
async function posisiHapus(p: Posisi) {
  if (!(await tanya({ judul: 'Hapus jabatan?', pesan: `${p.jabatan} akan dihapus. Bawahannya dipindah ke atasan jabatan ini.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(p.urlHapus, { preserveScroll: true });
}
function pasangBaku() {
  router.post(props.tautan.baku, {}, { preserveScroll: true });
}
function pilihPekerja() {
  const p = props.opsi.pekerja.find((x) => Number(x.nilai) === Number(posisiForm.pekerja_id));
  if (p) { posisiForm.nama = p.label; posisiForm.telepon = p.telepon ?? posisiForm.telepon; }
}
const opsiInduk = computed(() => props.posisi.filter((p) => p.id !== posisiSunting.value?.id));

/* ── mitra ── */
const kosongMitra = () => ({
  nama: '', singkatan: '', pic: '', jabatan_pic: '', telepon: '', jumlah_personel: '' as number | '', sumber_daya: '',
  nomor_perjanjian: '', berlaku_sampai: '', aktif: true, urutan: 0 as number,
});
const mitraForm = useForm(kosongMitra());
const mitraSunting = ref<Mitra | null>(null);
const mitraBuka = ref(false);

function mitraBaru() {
  mitraSunting.value = null;
  Object.assign(mitraForm, kosongMitra(), { urutan: props.mitra.length });
  mitraForm.clearErrors();
  mitraBuka.value = true;
}
function mitraUbah(m: Mitra) {
  mitraSunting.value = m;
  Object.assign(mitraForm, {
    nama: m.nama, singkatan: m.singkatan ?? '', pic: m.pic ?? '', jabatan_pic: m.jabatan_pic ?? '', telepon: m.telepon ?? '',
    jumlah_personel: m.jumlah_personel ?? '', sumber_daya: m.sumber_daya ?? '', nomor_perjanjian: m.nomor_perjanjian ?? '',
    berlaku_sampai: m.berlaku_sampai ?? '', aktif: m.aktif, urutan: m.urutan,
  });
  mitraForm.clearErrors();
  mitraBuka.value = true;
}
function mitraSimpan() {
  const kirim = mitraForm.transform((d) => ({
    ...d, jumlah_personel: d.jumlah_personel === '' ? null : d.jumlah_personel, berlaku_sampai: d.berlaku_sampai || null,
  }));
  const selesai = { preserveScroll: true, onSuccess: () => { mitraBuka.value = false; } };
  if (mitraSunting.value) kirim.put(mitraSunting.value.urlUbah, selesai);
  else kirim.post(props.tautan.mitra, selesai);
}
async function mitraHapus(m: Mitra) {
  if (!(await tanya({ judul: 'Hapus mitra?', pesan: `${m.nama} akan dihapus dari daftar mitra siaga.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(m.urlHapus, { preserveScroll: true });
}

const nadaLapis: Record<string, string> = {
  komando: 'border-t-red-500', koordinasi: 'border-t-orange-500', pelaksana: 'border-t-amber-500',
  fungsi: 'border-t-sky-500', pendukung: 'border-t-stone-400',
};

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
        <Link :href="tautan.tim" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50">Regu dan anggota</Link>
        <a :href="tautan.cetak" target="_blank" rel="noopener" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50">Cetak susunan ERT</a>
        <button type="button" :class="tombolUtama" @click="posisiBaru()">+ Jabatan</button>
      </div>
    </div>

    <div v-if="!posisi.length" :class="kartu" class="p-6 text-center space-y-3">
      <p class="text-[13px] text-stone-500">Struktur komando belum disusun. Pasang kerangka bawaan (ERMC, wakil, ERC, ECC dan ERT Leader, lima fungsi tim, keamanan) lalu isi nama dan nomornya.</p>
      <button type="button" :class="tombolUtama" @click="pasangBaku">Pasang kerangka bawaan</button>
    </div>

    <div v-else class="grid gap-3 grid-cols-2 lg:grid-cols-4">
      <div :class="kartu" class="p-4">
        <div class="stat stat-sm leading-none text-cam-ink">{{ posisi.length }}</div>
        <div class="text-[11px] text-stone-400 mt-1.5">Jabatan dalam struktur</div>
      </div>
      <div :class="kartu" class="p-4">
        <div class="stat stat-sm leading-none" :class="terisi === posisi.length ? 'text-emerald-600' : 'text-amber-600'">{{ terisi }}/{{ posisi.length }}</div>
        <div class="text-[11px] text-stone-400 mt-1.5">Jabatan sudah ada orangnya</div>
      </div>
      <div :class="kartu" class="p-4">
        <div class="stat stat-sm leading-none text-cam-ink">{{ mitra.filter((m) => m.aktif).length }}</div>
        <div class="text-[11px] text-stone-400 mt-1.5">Kontraktor mitra aktif</div>
      </div>
      <div :class="kartu" class="p-4">
        <div class="stat stat-sm leading-none" :class="mitra.some((m) => m.perjanjianLewat) ? 'text-red-600' : 'text-emerald-600'">{{ mitra.filter((m) => m.perjanjianLewat).length }}</div>
        <div class="text-[11px] text-stone-400 mt-1.5">Perjanjian bantuan lewat</div>
      </div>
    </div>

    <form v-if="posisiBuka" :class="kartu" class="p-5 space-y-3" @submit.prevent="posisiSimpan">
      <div class="text-[13.5px] font-bold text-cam-ink">{{ posisiSunting ? 'Ubah jabatan' : 'Jabatan baru' }}</div>
      <div class="grid gap-3 md:grid-cols-3">
        <label class="md:col-span-2"><span :class="label">Jabatan</span>
          <input v-model="posisiForm.jabatan" :class="isian" required maxlength="160" placeholder="Emergency Response Coordinator">
        </label>
        <label><span :class="label">Singkatan</span>
          <input v-model="posisiForm.singkatan" :class="isian" maxlength="20" placeholder="ERC">
        </label>
        <label><span :class="label">Lapis</span>
          <select v-model="posisiForm.lapis" :class="isian">
            <option v-for="o in opsi.lapis" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Atasan langsung</span>
          <select v-model="posisiForm.induk_id" :class="isian">
            <option value="">Puncak struktur</option>
            <option v-for="p in opsiInduk" :key="p.id" :value="p.id">{{ p.singkatan ? p.singkatan + ' · ' : '' }}{{ p.jabatan }}</option>
          </select>
          <span v-if="posisiForm.errors.induk_id" class="block text-[11px] text-red-600 mt-1">{{ posisiForm.errors.induk_id }}</span>
        </label>
        <label><span :class="label">Memimpin fungsi</span>
          <select v-model="posisiForm.fungsi" :class="isian">
            <option value="">Tidak memimpin regu</option>
            <option v-for="o in opsi.fungsi" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Dari data pekerja</span>
          <select v-model="posisiForm.pekerja_id" :class="isian" @change="pilihPekerja">
            <option value="">Isi nama manual</option>
            <option v-for="p in opsi.pekerja" :key="p.nilai" :value="Number(p.nilai)">{{ p.label }}</option>
          </select>
        </label>
        <label><span :class="label">Nama pemegang jabatan</span>
          <input v-model="posisiForm.nama" :class="isian" maxlength="150">
        </label>
        <label><span :class="label">Telepon</span>
          <input v-model="posisiForm.telepon" :class="isian" maxlength="30" inputmode="tel">
        </label>
        <label><span :class="label">Dari kontraktor mitra</span>
          <select v-model="posisiForm.mitra_id" :class="isian">
            <option value="">Perusahaan sendiri</option>
            <option v-for="o in opsi.mitra" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Urutan</span>
          <input v-model.number="posisiForm.urutan" type="number" min="0" max="999" :class="isian">
        </label>
        <label class="md:col-span-3"><span :class="label">Tugas dan tanggung jawab (satu baris satu tugas)</span>
          <textarea v-model="posisiForm.tugasTeks" rows="4" :class="isian" />
        </label>
      </div>
      <div class="flex flex-wrap gap-2">
        <button type="submit" :disabled="posisiForm.processing" :class="tombolUtama">Simpan</button>
        <button type="button" :class="tombolKecil" @click="posisiBuka = false">Batal</button>
      </div>
    </form>

    <section v-for="l in lapisan" :key="l.nilai" class="space-y-2">
      <h2 class="text-[11px] font-bold uppercase tracking-wide text-stone-400">{{ l.label }}</h2>
      <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <article v-for="p in l.posisi" :key="p.id" :class="[kartu, nadaLapis[p.lapis] ?? 'border-t-stone-300']" class="border-t-4 p-4 flex flex-col gap-2">
          <div class="flex flex-wrap items-center gap-1.5">
            <span v-if="p.singkatan" :class="chip" class="bg-cam-ink text-white">{{ p.singkatan }}</span>
            <span v-if="p.labelFungsi" :class="chip" class="bg-stone-100 text-stone-500">{{ p.labelFungsi }}</span>
            <span v-if="p.mitra" :class="chip" class="bg-sky-50 text-sky-700">{{ p.mitra }}</span>
          </div>
          <div class="text-[13px] font-bold text-cam-ink leading-snug">{{ p.jabatan }}</div>
          <div class="text-[12.5px]">
            <span v-if="p.nama" class="font-bold text-stone-700">{{ p.nama }}</span>
            <span v-else class="text-amber-600 font-bold">Belum diisi</span>
            <template v-if="p.telepon"> · <a :href="'tel:' + p.telepon" class="font-bold text-cam-lime-deep hover:underline">{{ p.telepon }}</a></template>
          </div>
          <div v-if="p.induk_id && perId.get(p.induk_id)" class="text-[11px] text-stone-400">
            Melapor ke {{ perId.get(p.induk_id)?.singkatan || perId.get(p.induk_id)?.jabatan }}
          </div>
          <div v-if="p.tugas.length">
            <button type="button" class="text-[11.5px] font-bold text-cam-lime-deep hover:underline py-1" @click="alihTugas(p.id)">
              {{ terbuka.has(p.id) ? 'Sembunyikan tugas' : `Lihat ${p.tugas.length} tugas` }}
            </button>
            <ol v-if="terbuka.has(p.id)" class="mt-1 list-decimal pl-4 space-y-1 text-[11.5px] text-stone-600">
              <li v-for="(t, i) in p.tugas" :key="i">{{ t }}</li>
            </ol>
          </div>
          <div class="mt-auto flex flex-wrap gap-2 pt-1">
            <button type="button" :class="tombolKecil" @click="posisiBaru(p)">+ Bawahan</button>
            <button type="button" :class="tombolKecil" @click="posisiUbah(p)">Ubah</button>
            <button type="button" :class="tombolHapus" @click="posisiHapus(p)">Hapus</button>
          </div>
        </article>
      </div>
    </section>

    <section :class="kartu" class="p-5 space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="text-[13.5px] font-bold text-cam-ink">Kontraktor mitra siaga</h2>
          <p class="text-[11.5px] text-stone-400">Perusahaan mitra yang ikut menjaga area dan dapat dikerahkan saat darurat.</p>
        </div>
        <button type="button" :class="tombolKecil" @click="mitraBaru">+ Mitra</button>
      </div>

      <form v-if="mitraBuka" class="rounded-xl bg-stone-50 p-4 space-y-3" @submit.prevent="mitraSimpan">
        <div class="grid gap-3 md:grid-cols-3">
          <label class="md:col-span-2"><span :class="label">Nama perusahaan</span>
            <input v-model="mitraForm.nama" :class="isian" required maxlength="160">
          </label>
          <label><span :class="label">Singkatan</span>
            <input v-model="mitraForm.singkatan" :class="isian" maxlength="20">
          </label>
          <label><span :class="label">PIC</span>
            <input v-model="mitraForm.pic" :class="isian" maxlength="150">
          </label>
          <label><span :class="label">Jabatan PIC</span>
            <input v-model="mitraForm.jabatan_pic" :class="isian" maxlength="120" placeholder="PJO, HSE Dept Head">
          </label>
          <label><span :class="label">Telepon</span>
            <input v-model="mitraForm.telepon" :class="isian" maxlength="30" inputmode="tel">
          </label>
          <label><span :class="label">Jumlah personel ERT</span>
            <input v-model="mitraForm.jumlah_personel" type="number" min="0" max="9999" :class="isian">
          </label>
          <label><span :class="label">Nomor perjanjian bantuan</span>
            <input v-model="mitraForm.nomor_perjanjian" :class="isian" maxlength="80">
          </label>
          <label><span :class="label">Perjanjian berlaku sampai</span>
            <input v-model="mitraForm.berlaku_sampai" type="date" :class="isian">
          </label>
          <label class="md:col-span-3"><span :class="label">Sumber daya yang dapat dikerahkan</span>
            <textarea v-model="mitraForm.sumber_daya" rows="2" :class="isian" maxlength="2000" placeholder="Ambulans, fire truck, alat berat, tim rescue" />
          </label>
          <label class="flex items-center gap-2 text-[12.5px] text-stone-600">
            <input v-model="mitraForm.aktif" type="checkbox" class="rounded border-stone-300"> Aktif siaga
          </label>
        </div>
        <div class="flex flex-wrap gap-2">
          <button type="submit" :disabled="mitraForm.processing" :class="tombolUtama">Simpan mitra</button>
          <button type="button" :class="tombolKecil" @click="mitraBuka = false">Batal</button>
        </div>
      </form>

      <div v-if="mitra.length" class="grid gap-3 md:grid-cols-2">
        <div v-for="m in mitra" :key="m.id" class="rounded-xl border border-stone-100 p-4 space-y-1.5" :class="m.aktif ? '' : 'opacity-60'">
          <div class="flex flex-wrap items-center gap-1.5">
            <span v-if="m.singkatan" :class="chip" class="bg-cam-ink text-white">{{ m.singkatan }}</span>
            <span v-if="!m.aktif" :class="chip" class="bg-stone-100 text-stone-500">Nonaktif</span>
            <span v-if="m.perjanjianLewat" :class="chip" class="bg-red-50 text-red-600">Perjanjian lewat</span>
          </div>
          <div class="text-[13px] font-bold text-cam-ink">{{ m.nama }}</div>
          <div class="text-[12px] text-stone-500">
            {{ m.pic || 'PIC belum diisi' }}<template v-if="m.jabatan_pic"> · {{ m.jabatan_pic }}</template>
            <template v-if="m.telepon"> · <a :href="'tel:' + m.telepon" class="font-bold text-cam-lime-deep hover:underline">{{ m.telepon }}</a></template>
          </div>
          <div class="text-[11.5px] text-stone-400">
            {{ m.jumlah_personel ?? 0 }} personel · {{ m.anggotaTerdaftar }} terdaftar di regu
            <template v-if="m.nomor_perjanjian"> · {{ m.nomor_perjanjian }}</template>
            <template v-if="m.berlakuLabel"> sampai {{ m.berlakuLabel }}</template>
          </div>
          <p v-if="m.sumber_daya" class="text-[11.5px] text-stone-600 whitespace-pre-line">{{ m.sumber_daya }}</p>
          <div class="flex gap-2 pt-1">
            <button type="button" :class="tombolKecil" @click="mitraUbah(m)">Ubah</button>
            <button type="button" :class="tombolHapus" @click="mitraHapus(m)">Hapus</button>
          </div>
        </div>
      </div>
      <p v-else class="text-[12px] text-stone-400">Belum ada kontraktor mitra.</p>
    </section>
  </div>
</template>
