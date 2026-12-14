<script setup lang="ts">
/**
 * Bank soal ERT per bab.
 *
 * Soal diimpor perusahaan dari XLSX atau CSV; aplikasi tidak membawa
 * soal bawaan. Tiap soal dapat dimatikan dari ujian, atau ditandai
 * publik supaya ikut tampil sebagai kuis di papan siaga.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Bab { id: number; kode: string; nama: string; jumlah: number; aktif: number; publik: number; urlHapus: string }
interface Soal {
  id: number; bab_id: number; nomor: number | null; pertanyaan: string; pertanyaan_en: string | null;
  opsi: Record<string, string>; jawaban: string; penjelasan: string | null; aktif: boolean; publik: boolean; urlUbah: string; urlHapus: string;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  f: { bab: number | null; cari: string };
  bab: Bab[];
  soal: Soal[];
  total: number;
  kolom: string[];
  tautan: { bank: string; impor: string; soal: string; ujian: string; dasbor: string; contoh: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();
const pilihan = ['a', 'b', 'c', 'd'];
const babKini = computed(() => props.bab.find((b) => b.id === props.f.bab) ?? null);

const saring = reactive({ cari: props.f.cari });
function keBab(id: number) {
  router.get(props.tautan.bank, { bab: id, cari: saring.cari || undefined }, { preserveScroll: true, preserveState: true, replace: true });
}
function cari() {
  router.get(props.tautan.bank, { bab: props.f.bab ?? undefined, cari: saring.cari || undefined }, { preserveScroll: true, preserveState: true, replace: true });
}

/* ── impor ── */
const imporForm = useForm({ berkas: null as File | null });
function pilihBerkas(e: Event) {
  imporForm.berkas = (e.target as HTMLInputElement).files?.[0] ?? null;
}
function impor() {
  imporForm.post(props.tautan.impor, { forceFormData: true, preserveScroll: true, onSuccess: () => imporForm.reset() });
}

/* ── soal ── */
const kosong = () => ({
  bab_id: (props.f.bab ?? '') as number | '', nomor: '' as number | '', pertanyaan: '', pertanyaan_en: '',
  opsi: { a: '', b: '', c: '', d: '' } as Record<string, string>, jawaban: 'a', penjelasan: '', aktif: true, publik: false,
});
const form = useForm(kosong());
const sunting = ref<Soal | null>(null);
const buka = ref(false);
function baru() {
  sunting.value = null; form.defaults(kosong()); form.reset(); form.clearErrors(); buka.value = true;
}
function ubah(s: Soal) {
  sunting.value = s;
  form.defaults({
    bab_id: s.bab_id, nomor: s.nomor ?? '', pertanyaan: s.pertanyaan, pertanyaan_en: s.pertanyaan_en ?? '',
    opsi: { ...s.opsi }, jawaban: s.jawaban, penjelasan: s.penjelasan ?? '', aktif: s.aktif, publik: s.publik,
  });
  form.reset(); form.clearErrors(); buka.value = true;
}
function simpan() {
  const f = form.transform((d) => ({ ...d, nomor: d.nomor === '' ? null : d.nomor }));
  const opsi = { preserveScroll: true, onSuccess: () => { buka.value = false; } };
  if (sunting.value) f.put(sunting.value.urlUbah, opsi); else f.post(props.tautan.soal, opsi);
}
function tandai(s: Soal, hanya: 'aktif' | 'publik') {
  router.put(s.urlUbah, { hanya, nilai: !s[hanya] }, { preserveScroll: true });
}
async function hapus(s: Soal) {
  if (!(await tanya({ judul: 'Hapus soal?', pesan: `Soal nomor ${s.nomor ?? s.id} dihapus dari bank soal.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(s.urlHapus, { preserveScroll: true });
}
async function hapusBab(b: Bab) {
  if (!(await tanya({ judul: `Hapus bab ${b.kode}?`, pesan: `${b.jumlah} soal di bab ${b.nama} ikut terhapus.`, labelAksi: 'Hapus bab', nada: 'bahaya', tegasNama: b.kode }))) return;
  router.delete(b.urlHapus);
}

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100';
const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] transition';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
const tombolUtama = 'rounded-xl bg-cam-ink px-4 py-2.5 text-[12.5px] font-bold text-white hover:opacity-90 disabled:opacity-60';
const tombolKecil = 'rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50';
const tombolHapus = 'rounded-lg border border-red-100 px-3 py-1.5 text-[11.5px] font-bold text-red-700 hover:bg-red-50';
</script>

<template>
  <Head :title="judul" />
  <Dialog v-bind="dialog" @batal="tutupDialog" @lanjut="lanjut" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap gap-3">
        <Link :href="tautan.dasbor" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke dasbor</Link>
        <Link :href="tautan.ujian" class="text-[12px] font-bold text-stone-500 hover:underline">Ujian ERT</Link>
      </div>
      <button v-if="bab.length" type="button" :class="tombolUtama" @click="baru">+ Soal</button>
    </div>

    <form :class="kartu" class="p-5 space-y-3" @submit.prevent="impor">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h3 class="text-[13.5px] font-bold text-cam-ink">Impor soal dari XLSX atau CSV</h3>
        <span class="text-[12px] text-stone-400">{{ total }} soal di bank</span>
      </div>
      <p class="text-[12px] text-stone-500">
        Baris pertama berisi judul kolom: <code class="text-[11.5px]">{{ kolom.join(', ') }}</code>. Kolom jawaban berisi a, b, c, atau d.
        Soal dengan bab dan nomor yang sama diperbarui, jadi berkas yang diperbaiki dapat diimpor ulang.
        <a :href="tautan.contoh" class="font-bold text-cam-lime-deep hover:underline">Unduh contoh</a>
      </p>
      <div class="flex flex-wrap items-end gap-3">
        <label class="min-w-[260px] flex-1"><span :class="label">Berkas</span>
          <input type="file" accept=".xlsx,.xls,.csv" :class="isian" @change="pilihBerkas">
          <span v-if="imporForm.errors.berkas" class="block text-[11px] text-red-600 mt-1">{{ imporForm.errors.berkas }}</span>
        </label>
        <button type="submit" :class="tombolUtama" :disabled="!imporForm.berkas || imporForm.processing">Impor</button>
      </div>
    </form>

    <div v-if="bab.length" class="grid gap-5 lg:grid-cols-[280px_1fr]">
      <aside :class="kartu" class="p-3 self-start">
        <ul class="space-y-1">
          <li v-for="b in bab" :key="b.id">
            <button type="button" :class="['w-full text-left rounded-xl px-3 py-2 hover:bg-stone-50', b.id === f.bab ? 'bg-stone-100' : '']" @click="keBab(b.id)">
              <div class="text-[12px] font-bold text-cam-ink"><span class="text-stone-400">{{ b.kode }}</span> {{ b.nama }}</div>
              <div class="text-[11px] text-stone-400">{{ b.jumlah }} soal · {{ b.aktif }} aktif · {{ b.publik }} publik</div>
            </button>
          </li>
        </ul>
      </aside>

      <section class="space-y-3">
        <div :class="kartu" class="p-4 flex flex-wrap items-end gap-3">
          <label class="min-w-[240px] flex-1"><span :class="label">Cari di {{ babKini?.kode ?? 'bab ini' }}</span>
            <input v-model="saring.cari" :class="isian" placeholder="Kata dalam pertanyaan" @keydown.enter.prevent="cari">
          </label>
          <button type="button" :class="tombolKecil" @click="cari">Cari</button>
          <button v-if="babKini" type="button" :class="tombolHapus" class="ml-auto" @click="hapusBab(babKini)">Hapus bab</button>
        </div>

        <form v-if="buka" :class="kartu" class="p-5 space-y-3" @submit.prevent="simpan">
          <div class="text-[13.5px] font-bold text-cam-ink">{{ sunting ? 'Ubah soal' : 'Soal baru' }}</div>
          <div class="grid gap-3 md:grid-cols-4">
            <label class="md:col-span-3"><span :class="label">Bab</span>
              <select v-model="form.bab_id" :class="isian" required>
                <option v-for="b in bab" :key="b.id" :value="b.id">{{ b.kode }} · {{ b.nama }}</option>
              </select>
            </label>
            <label><span :class="label">Nomor</span>
              <input v-model="form.nomor" type="number" min="1" :class="isian">
            </label>
          </div>
          <label class="block"><span :class="label">Pertanyaan</span>
            <textarea v-model="form.pertanyaan" :class="isian" rows="2" required></textarea>
          </label>
          <label class="block"><span :class="label">Pertanyaan dalam bahasa Inggris</span>
            <textarea v-model="form.pertanyaan_en" :class="isian" rows="2"></textarea>
          </label>
          <div class="grid gap-3 md:grid-cols-2">
            <label v-for="p in pilihan" :key="p"><span :class="label">Pilihan {{ p.toUpperCase() }}</span>
              <input v-model="form.opsi[p]" :class="isian" required>
            </label>
          </div>
          <div class="grid gap-3 md:grid-cols-3">
            <label><span :class="label">Jawaban benar</span>
              <select v-model="form.jawaban" :class="isian">
                <option v-for="p in pilihan" :key="p" :value="p">{{ p.toUpperCase() }}</option>
              </select>
            </label>
            <label class="flex items-center gap-2 text-[12.5px] font-bold text-stone-600 pt-5"><input v-model="form.aktif" type="checkbox"> Aktif untuk ujian</label>
            <label class="flex items-center gap-2 text-[12.5px] font-bold text-stone-600 pt-5"><input v-model="form.publik" type="checkbox"> Tampil di kuis papan siaga</label>
          </div>
          <label class="block"><span :class="label">Penjelasan</span>
            <textarea v-model="form.penjelasan" :class="isian" rows="2"></textarea>
          </label>
          <div class="flex justify-end gap-2">
            <button type="button" :class="tombolKecil" @click="buka = false">Batal</button>
            <button type="submit" :class="tombolUtama" :disabled="form.processing">Simpan</button>
          </div>
        </form>

        <article v-for="s in soal" :key="s.id" :class="kartu" class="p-4 space-y-2">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
              <div class="text-[13px] font-bold text-cam-ink"><span class="text-stone-400">{{ s.nomor ?? '—' }}.</span> {{ s.pertanyaan }}</div>
              <div v-if="s.pertanyaan_en" class="text-[12px] italic text-stone-500">{{ s.pertanyaan_en }}</div>
            </div>
            <div class="flex flex-wrap gap-1.5">
              <button type="button" :class="[chip, s.aktif ? 'bg-emerald-50 text-emerald-700' : 'bg-stone-100 text-stone-500']" @click="tandai(s, 'aktif')">{{ s.aktif ? 'Aktif' : 'Nonaktif' }}</button>
              <button type="button" :class="[chip, s.publik ? 'bg-sky-50 text-sky-700' : 'bg-stone-100 text-stone-500']" @click="tandai(s, 'publik')">{{ s.publik ? 'Publik' : 'Internal' }}</button>
            </div>
          </div>
          <ol class="grid gap-1 md:grid-cols-2 text-[12px]">
            <li v-for="p in pilihan" :key="p" :class="['rounded-lg px-2.5 py-1.5', p === s.jawaban ? 'bg-emerald-50 text-emerald-700 font-bold' : 'text-stone-600']">
              {{ p.toUpperCase() }}. {{ s.opsi[p] }}
            </li>
          </ol>
          <p v-if="s.penjelasan" class="text-[11.5px] text-stone-500">{{ s.penjelasan }}</p>
          <div class="flex gap-2">
            <button type="button" :class="tombolKecil" @click="ubah(s)">Ubah</button>
            <button type="button" :class="tombolHapus" @click="hapus(s)">Hapus</button>
          </div>
        </article>
        <p v-if="!soal.length" class="text-[12.5px] text-stone-400">Tidak ada soal pada saringan ini.</p>
      </section>
    </div>
    <div v-else class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center text-[13px] text-stone-400">
      Bank soal masih kosong. Impor berkas soal perusahaan untuk mulai.
    </div>
  </div>
</template>
