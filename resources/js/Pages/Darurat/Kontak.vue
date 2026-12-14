<script setup lang="ts">
/**
 * Kontak darurat: rumah sakit rujukan, pemadam, polisi, BPBD, inspektur
 * tambang, dan lainnya, beserta waktu tempuh. Nomor darurat utama
 * perusahaan dibaca dari pengaturan perusahaan, bukan diketik ulang.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Baris {
  id: number; nama: string; jenis: string; labelJenis: string; instansi: string | null; telepon: string;
  waktu_tempuh_menit: number | null; catatan: string | null; urutan: number; urlUbah: string; urlHapus: string;
  rujukan: string | null; labelRujukan: string | null;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  utama: string | null;
  kontak: Baris[];
  opsi: { jenis: Opsi[]; rujukan: Opsi[] };
  tautan: { simpan: string; dasbor: string; zona: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();

const kosong = () => ({ nama: '', jenis: 'rumah_sakit', instansi: '', telepon: '', waktu_tempuh_menit: '' as number | '', rujukan: '', catatan: '', urutan: 0 as number });
const faskes = (j: string) => j === 'rumah_sakit' || j === 'klinik';
const form = useForm(kosong());
const sunting = ref<Baris | null>(null);
const buka = ref(false);

function baru() {
  sunting.value = null;
  Object.assign(form, kosong());
  form.clearErrors();
  buka.value = true;
}
function ubah(k: Baris) {
  sunting.value = k;
  Object.assign(form, {
    nama: k.nama, jenis: k.jenis, instansi: k.instansi ?? '', telepon: k.telepon,
    waktu_tempuh_menit: k.waktu_tempuh_menit ?? '', rujukan: k.rujukan ?? '', catatan: k.catatan ?? '', urutan: k.urutan,
  });
  form.clearErrors();
  buka.value = true;
}
function simpan() {
  const kirim = form.transform((d) => ({
    ...d, waktu_tempuh_menit: d.waktu_tempuh_menit === '' ? null : d.waktu_tempuh_menit,
    rujukan: faskes(d.jenis) && d.rujukan ? d.rujukan : null,
  }));
  const selesai = { preserveScroll: true, onSuccess: () => { buka.value = false; } };
  if (sunting.value) kirim.put(sunting.value.urlUbah, selesai);
  else kirim.post(props.tautan.simpan, selesai);
}
async function hapus(k: Baris) {
  if (!(await tanya({ judul: 'Hapus kontak?', pesan: `${k.nama} akan dihapus dari daftar kontak darurat.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(k.urlHapus, { preserveScroll: true });
}

const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] transition';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
const tombolKecil = 'rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50';
</script>

<template>
  <Head :title="judul" />
  <Dialog v-bind="dialog" @batal="tutupDialog" @lanjut="lanjut" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <Link :href="tautan.dasbor" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke dasbor</Link>
      <div class="flex flex-wrap gap-2">
        <Link :href="tautan.zona" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50">Matriks waktu tempuh</Link>
        <button type="button" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold hover:brightness-105 transition" @click="baru">+ Kontak</button>
      </div>
    </div>

    <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-4 text-[12.5px] text-stone-600">
      Saluran darurat utama perusahaan:
      <span class="font-bold text-cam-ink">{{ utama || 'belum diisi di pengaturan perusahaan' }}</span>
    </div>

    <form v-if="buka" class="bg-white rounded-2xl shadow-card border border-stone-100 p-5 space-y-3" @submit.prevent="simpan">
      <div class="grid gap-3 md:grid-cols-3">
        <label><span :class="label">Nama</span>
          <input v-model="form.nama" :class="isian" required maxlength="160" placeholder="IGD RSUD …">
        </label>
        <label><span :class="label">Jenis</span>
          <select v-model="form.jenis" :class="isian">
            <option v-for="o in opsi.jenis" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Telepon</span>
          <input v-model="form.telepon" :class="isian" required maxlength="40">
        </label>
        <label><span :class="label">Instansi</span>
          <input v-model="form.instansi" :class="isian" maxlength="160">
        </label>
        <label><span :class="label">Waktu tempuh (menit)</span>
          <input v-model="form.waktu_tempuh_menit" type="number" min="0" max="1440" :class="isian">
        </label>
        <label v-if="faskes(form.jenis)"><span :class="label">Rujukan untuk</span>
          <select v-model="form.rujukan" :class="isian">
            <option value="">Belum ditetapkan</option>
            <option v-for="o in opsi.rujukan" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Urutan</span>
          <input v-model.number="form.urutan" type="number" min="0" max="999" :class="isian">
        </label>
        <label class="md:col-span-3"><span :class="label">Catatan</span>
          <input v-model="form.catatan" :class="isian" maxlength="300">
        </label>
      </div>
      <div class="flex flex-wrap gap-2">
        <button type="submit" :disabled="form.processing" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold disabled:opacity-60">Simpan</button>
        <button type="button" :class="tombolKecil" @click="buka = false">Batal</button>
      </div>
    </form>

    <div class="space-y-2.5">
      <div v-for="k in kontak" :key="k.id" class="bg-white rounded-2xl shadow-card border border-stone-100 p-4 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <span :class="chip" class="bg-stone-100 text-stone-500">{{ k.labelJenis }}</span>
            <span v-if="k.labelRujukan" :class="chip" class="bg-red-50 text-red-700">{{ k.labelRujukan }}</span>
            <span v-if="k.waktu_tempuh_menit !== null" class="text-[11px] text-stone-400">{{ k.waktu_tempuh_menit }} menit</span>
          </div>
          <div class="text-[13px] font-bold text-cam-ink mt-1">{{ k.nama }}</div>
          <div class="text-[12px] text-stone-500">
            <a :href="'tel:' + k.telepon" class="font-bold text-cam-lime-deep hover:underline">{{ k.telepon }}</a>
            <template v-if="k.instansi"> · {{ k.instansi }}</template>
            <template v-if="k.catatan"> · {{ k.catatan }}</template>
          </div>
        </div>
        <div class="flex gap-2 shrink-0">
          <button type="button" :class="tombolKecil" @click="ubah(k)">Ubah</button>
          <button type="button" class="rounded-lg border border-red-200 px-3 py-1.5 text-[11.5px] font-bold text-red-600 hover:bg-red-50" @click="hapus(k)">Hapus</button>
        </div>
      </div>
      <div v-if="!kontak.length" class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center text-[13px] text-stone-400">
        Belum ada kontak darurat.
      </div>
    </div>
  </div>
</template>
