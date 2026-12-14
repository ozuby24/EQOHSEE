<script setup lang="ts">
/**
 * Pustaka topik P5M. Topik bawaan EQOHSEE tampil per bulan dan tidak
 * dapat diubah; perusahaan menambah topiknya sendiri, dengan tautan ke
 * SOP atau JSEA yang sudah terbit di Studio Dokumen.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Baris {
  id: number; judul: string; isi: string | null; bulan: number | null; aktif: boolean;
  studio_dokumen_id: number | null; prosedur: string | null; urlUbah: string; urlHapus: string;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  topik: Baris[];
  bawaan: Array<{ bulan: number; judul: string }>;
  opsi: { prosedur: Opsi[] };
  tautan: { simpan: string; dasbor: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();

const namaBulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const bulanOpsi = namaBulan.slice(1).map((n, i) => ({ nilai: i + 1, label: n }));

const kosong = () => ({ judul: '', isi: '', bulan: '' as number | '', studio_dokumen_id: '' as number | '', aktif: true });
const form = useForm(kosong());
const sunting = ref<Baris | null>(null);
const buka = ref(false);

function baru() {
  sunting.value = null;
  Object.assign(form, kosong());
  form.clearErrors();
  buka.value = true;
}
function ubah(t: Baris) {
  sunting.value = t;
  Object.assign(form, { judul: t.judul, isi: t.isi ?? '', bulan: t.bulan ?? '', studio_dokumen_id: t.studio_dokumen_id ?? '', aktif: t.aktif });
  form.clearErrors();
  buka.value = true;
}
function simpan() {
  const kirim = form.transform((d) => ({ ...d, bulan: d.bulan || null, studio_dokumen_id: d.studio_dokumen_id || null }));
  const selesai = { preserveScroll: true, onSuccess: () => { buka.value = false; } };
  if (sunting.value) kirim.put(sunting.value.urlUbah, selesai);
  else kirim.post(props.tautan.simpan, selesai);
}
async function hapus(t: Baris) {
  if (!(await tanya({ judul: 'Hapus topik?', pesan: `"${t.judul}" akan dihapus dari pustaka.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(t.urlHapus, { preserveScroll: true });
}

const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] transition';
const tombolKecil = 'rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50';
</script>

<template>
  <Head :title="judul" />
  <Dialog v-bind="dialog" @batal="tutupDialog" @lanjut="lanjut" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <Link :href="tautan.dasbor" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke dasbor</Link>
      <button type="button" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold hover:brightness-105 transition" @click="baru">+ Topik</button>
    </div>

    <form v-if="buka" class="bg-white rounded-2xl shadow-card border border-stone-100 p-5 space-y-3" @submit.prevent="simpan">
      <div class="grid gap-3 md:grid-cols-3">
        <label class="md:col-span-2"><span :class="label">Judul topik</span>
          <input v-model="form.judul" :class="isian" required maxlength="160">
        </label>
        <label><span :class="label">Bulan</span>
          <select v-model="form.bulan" :class="isian">
            <option value="">Sepanjang tahun</option>
            <option v-for="b in bulanOpsi" :key="b.nilai" :value="b.nilai">{{ b.label }}</option>
          </select>
        </label>
        <label class="md:col-span-3"><span :class="label">Poin yang disampaikan</span>
          <textarea v-model="form.isi" rows="3" :class="isian" maxlength="3000" />
        </label>
        <label class="md:col-span-2"><span :class="label">Prosedur terkait (Studio Dokumen)</span>
          <select v-model="form.studio_dokumen_id" :class="isian">
            <option value="">Tidak ditautkan</option>
            <option v-for="o in opsi.prosedur" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
          </select>
        </label>
        <label class="flex items-center gap-2 text-[12.5px] text-stone-600">
          <input v-model="form.aktif" type="checkbox" class="rounded border-stone-300"> Aktif
        </label>
      </div>
      <div class="flex flex-wrap gap-2">
        <button type="submit" :disabled="form.processing" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold disabled:opacity-60">Simpan</button>
        <button type="button" :class="tombolKecil" @click="buka = false">Batal</button>
      </div>
    </form>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h2 class="text-[13.5px] font-bold text-cam-ink mb-3">Topik perusahaan</h2>
      <ul v-if="topik.length" class="divide-y divide-stone-100">
        <li v-for="t in topik" :key="t.id" class="py-2.5 flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0 flex-1">
            <div class="text-[12.5px] font-bold" :class="t.aktif ? 'text-cam-ink' : 'text-stone-400'">{{ t.judul }}</div>
            <div class="text-[11px] text-stone-400">
              {{ t.bulan ? namaBulan[t.bulan] : 'Sepanjang tahun' }}<template v-if="t.prosedur"> · {{ t.prosedur }}</template><template v-if="!t.aktif"> · tidak aktif</template>
            </div>
          </div>
          <div class="flex gap-2 shrink-0">
            <button type="button" :class="tombolKecil" @click="ubah(t)">Ubah</button>
            <button type="button" class="rounded-lg border border-red-200 px-3 py-1.5 text-[11.5px] font-bold text-red-600 hover:bg-red-50" @click="hapus(t)">Hapus</button>
          </div>
        </li>
      </ul>
      <p v-else class="text-[12px] text-stone-400">Belum ada topik milik perusahaan.</p>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h2 class="text-[13.5px] font-bold text-cam-ink mb-3">Topik bawaan EQOHSEE</h2>
      <ul class="grid gap-1.5 sm:grid-cols-2 text-[12px]">
        <li v-for="b in bawaan" :key="b.bulan + b.judul" class="text-stone-600"><span class="font-bold text-stone-400">{{ namaBulan[b.bulan] }}</span> · {{ b.judul }}</li>
      </ul>
    </section>
  </div>
</template>
