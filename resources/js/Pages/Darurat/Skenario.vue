<script setup lang="ts">
/**
 * Skenario keadaan darurat: potensi darurat per lokasi, tingkatnya,
 * tindakan awal, titik kumpul, target waktu evakuasi, dan prosedur dari
 * Studio Dokumen. Target evakuasi yang diisi di sini dipakai laporan
 * latihan untuk menandai evakuasi yang melebihi target.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Baris {
  id: number; kode: string; nama: string; jenis: string; labelJenis: string; tingkat: number;
  lokasi: string | null; pemicu: string | null; dampak: string | null; tindakan_awal: string | null;
  titik_kumpul_id: number | null; titikKumpul: string | null; target_evakuasi_menit: number | null;
  frekuensi_latihan_bulan: number | null; studio_dokumen_id: number | null; prosedur: string | null;
  aktif: boolean; latihanTerlaksana: number; urlUbah: string; urlHapus: string;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  skenario: Baris[];
  opsi: { jenis: Opsi[]; tingkat: Opsi[]; titikKumpul: Opsi[]; prosedur: Opsi[] };
  tautan: { simpan: string; dasbor: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();

const kosong = () => ({
  nama: '', jenis: 'kebakaran', tingkat: 1 as number, lokasi: '', pemicu: '', dampak: '', tindakan_awal: '',
  titik_kumpul_id: '' as string | number, target_evakuasi_menit: '' as string | number,
  frekuensi_latihan_bulan: 12 as string | number, studio_dokumen_id: '' as string | number, aktif: true,
});

const form = useForm(kosong());
const sunting = ref<Baris | null>(null);
const buka = ref(false);

function baru() {
  sunting.value = null;
  form.defaults(kosong());
  form.reset();
  form.clearErrors();
  buka.value = true;
}

function ubah(s: Baris) {
  sunting.value = s;
  form.nama = s.nama; form.jenis = s.jenis; form.tingkat = s.tingkat; form.lokasi = s.lokasi ?? '';
  form.pemicu = s.pemicu ?? ''; form.dampak = s.dampak ?? ''; form.tindakan_awal = s.tindakan_awal ?? '';
  form.titik_kumpul_id = s.titik_kumpul_id ?? ''; form.target_evakuasi_menit = s.target_evakuasi_menit ?? '';
  form.frekuensi_latihan_bulan = s.frekuensi_latihan_bulan ?? ''; form.studio_dokumen_id = s.studio_dokumen_id ?? '';
  form.aktif = s.aktif;
  form.clearErrors();
  buka.value = true;
}

function simpan() {
  const kirim = form.transform((d) => ({
    ...d,
    titik_kumpul_id: d.titik_kumpul_id || null,
    studio_dokumen_id: d.studio_dokumen_id || null,
    target_evakuasi_menit: d.target_evakuasi_menit || null,
    frekuensi_latihan_bulan: d.frekuensi_latihan_bulan || null,
  }));
  const selesai = { preserveScroll: true, onSuccess: () => { buka.value = false; } };
  if (sunting.value) kirim.put(sunting.value.urlUbah, selesai);
  else kirim.post(props.tautan.simpan, selesai);
}

async function hapus(s: Baris) {
  if (!(await tanya({ judul: 'Hapus skenario?', pesan: `${s.kode} · ${s.nama} akan dihapus.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(s.urlHapus, { preserveScroll: true });
}

const warnaTingkat: Record<number, string> = { 1: '#16A34A', 2: '#D97706', 3: '#DC2626' };
const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] transition';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
</script>

<template>
  <Head :title="judul" />
  <Dialog v-bind="dialog" @batal="tutupDialog" @lanjut="lanjut" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <Link :href="tautan.dasbor" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke dasbor</Link>
      <button type="button" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold hover:brightness-105 transition" @click="baru">
        + Skenario
      </button>
    </div>

    <form v-if="buka" class="bg-white rounded-2xl shadow-card border border-stone-100 p-5 space-y-3" @submit.prevent="simpan">
      <div class="text-[13.5px] font-bold text-cam-ink">{{ sunting ? 'Ubah ' + sunting.kode : 'Skenario baru' }}</div>
      <div class="grid gap-3 md:grid-cols-3">
        <label class="md:col-span-2"><span :class="label">Nama skenario</span>
          <input v-model="form.nama" :class="isian" required maxlength="160" placeholder="Kebakaran di workshop">
          <span v-if="form.errors.nama" class="block text-[11px] text-red-600 mt-1">{{ form.errors.nama }}</span>
        </label>
        <label><span :class="label">Jenis</span>
          <select v-model="form.jenis" :class="isian">
            <option v-for="o in opsi.jenis" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Tingkat</span>
          <select v-model.number="form.tingkat" :class="isian">
            <option v-for="o in opsi.tingkat" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Lokasi</span>
          <input v-model="form.lokasi" :class="isian" maxlength="160">
        </label>
        <label><span :class="label">Titik kumpul</span>
          <select v-model="form.titik_kumpul_id" :class="isian">
            <option value="">Belum ditentukan</option>
            <option v-for="o in opsi.titikKumpul" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Target evakuasi (menit)</span>
          <input v-model="form.target_evakuasi_menit" type="number" min="1" max="600" :class="isian">
        </label>
        <label><span :class="label">Latihan setiap (bulan)</span>
          <input v-model="form.frekuensi_latihan_bulan" type="number" min="1" max="60" :class="isian">
        </label>
        <label><span :class="label">Prosedur (Studio Dokumen)</span>
          <select v-model="form.studio_dokumen_id" :class="isian">
            <option value="">Belum ditautkan</option>
            <option v-for="o in opsi.prosedur" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
          </select>
        </label>
        <label class="md:col-span-3"><span :class="label">Pemicu</span>
          <textarea v-model="form.pemicu" rows="2" :class="isian" maxlength="2000" />
        </label>
        <label class="md:col-span-3"><span :class="label">Dampak</span>
          <textarea v-model="form.dampak" rows="2" :class="isian" maxlength="2000" />
        </label>
        <label class="md:col-span-3"><span :class="label">Tindakan awal</span>
          <textarea v-model="form.tindakan_awal" rows="3" :class="isian" maxlength="3000" />
        </label>
        <label class="flex items-center gap-2 text-[12.5px] text-stone-600">
          <input v-model="form.aktif" type="checkbox" class="rounded border-stone-300"> Aktif
        </label>
      </div>
      <div class="flex flex-wrap gap-2">
        <button type="submit" :disabled="form.processing" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold disabled:opacity-60">Simpan</button>
        <button type="button" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50" @click="buka = false">Batal</button>
      </div>
    </form>

    <div class="space-y-2.5">
      <div v-for="s in skenario" :key="s.id" class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="num text-[11.5px] font-bold text-stone-500">{{ s.kode }}</span>
              <span :class="chip" class="text-white" :style="{ background: warnaTingkat[s.tingkat] ?? '#9AA3AE' }">Tingkat {{ s.tingkat }}</span>
              <span :class="chip" class="bg-stone-100 text-stone-500">{{ s.labelJenis }}</span>
              <span v-if="!s.aktif" :class="chip" class="bg-stone-200 text-stone-500">Nonaktif</span>
            </div>
            <div class="text-[13.5px] font-bold text-cam-ink mt-1.5">{{ s.nama }}</div>
            <div class="text-[11px] text-stone-400 mt-0.5">
              {{ s.lokasi || 'Lokasi belum diisi' }}
              <template v-if="s.titikKumpul"> · titik kumpul {{ s.titikKumpul }}</template>
              <template v-if="s.target_evakuasi_menit"> · target {{ s.target_evakuasi_menit }} menit</template>
              · {{ s.latihanTerlaksana }} latihan terlaksana
            </div>
            <div v-if="s.prosedur" class="text-[11px] text-cam-lime-deep mt-0.5">Prosedur: {{ s.prosedur }}</div>
            <p v-if="s.tindakan_awal" class="text-[12px] text-stone-600 mt-2 whitespace-pre-line">{{ s.tindakan_awal }}</p>
          </div>
          <div class="flex gap-2 shrink-0">
            <button type="button" class="rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50" @click="ubah(s)">Ubah</button>
            <button type="button" class="rounded-lg border border-red-200 px-3 py-1.5 text-[11.5px] font-bold text-red-600 hover:bg-red-50" @click="hapus(s)">Hapus</button>
          </div>
        </div>
      </div>
      <div v-if="!skenario.length" class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center text-[13px] text-stone-400">
        Belum ada skenario. Mulai dari potensi darurat terbesar di lokasi kerja.
      </div>
    </div>
  </div>
</template>
