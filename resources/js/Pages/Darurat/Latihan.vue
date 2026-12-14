<script setup lang="ts">
/**
 * Program latihan tahunan. Rencana yang disusun satu orang disetujui
 * orang lain; tombol Setujui tidak muncul bagi penyusunnya sendiri, dan
 * server menolaknya juga bila dicoba.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Baris {
  id: number; kode: string; jenis: string; skenario: string; rencana: string | null; status: string; labelStatus: string;
  durasi: string; url: string; bolehSetujui: boolean; bolehBatal: boolean; urlSetujui: string; urlBatal: string;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  tahun: number;
  latihan: Baris[];
  belumDilatih: string[];
  opsi: { skenario: Opsi[]; jenis: Opsi[] };
  tautan: { simpan: string; daftar: string; dasbor: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();

const form = useForm({ skenario_id: '' as string | number, jenis: 'parsial', rencana_tanggal: '', lokasi: '' });

function simpan() {
  form.post(props.tautan.simpan, { preserveScroll: true, onSuccess: () => form.reset() });
}

function setujui(l: Baris) {
  router.post(l.urlSetujui, {}, { preserveScroll: true });
}

async function batalkan(l: Baris) {
  if (!(await tanya({ judul: 'Batalkan latihan?', pesan: `${l.kode} akan ditandai batal dan tidak dihitung dalam program.`, labelAksi: 'Batalkan', nada: 'bahaya' }))) return;
  router.post(l.urlBatal, {}, { preserveScroll: true });
}

function pindahTahun(t: number) {
  router.get(props.tautan.daftar, { tahun: t }, { preserveState: true, replace: true });
}

const warnaStatus: Record<string, string> = {
  rencana: '#9AA3AE', disetujui: '#2563EB', dilaksanakan: '#D97706', diajukan: '#7C3AED', disahkan: '#16A34A', batal: '#6B7280',
};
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
      <div class="flex items-center gap-2">
        <button type="button" :class="tombolKecil" @click="pindahTahun(tahun - 1)">{{ tahun - 1 }}</button>
        <span class="text-[13px] font-bold text-cam-ink px-2">Program {{ tahun }}</span>
        <button type="button" :class="tombolKecil" @click="pindahTahun(tahun + 1)">{{ tahun + 1 }}</button>
      </div>
    </div>

    <form class="bg-white rounded-2xl shadow-card border border-stone-100 p-5 space-y-3" @submit.prevent="simpan">
      <div class="text-[13.5px] font-bold text-cam-ink">Rencanakan latihan</div>
      <div class="grid gap-3 md:grid-cols-4">
        <label class="md:col-span-2"><span :class="label">Skenario</span>
          <select v-model="form.skenario_id" :class="isian" required>
            <option value="" disabled>Pilih skenario</option>
            <option v-for="o in opsi.skenario" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Jenis latihan</span>
          <select v-model="form.jenis" :class="isian">
            <option v-for="o in opsi.jenis" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Tanggal rencana</span>
          <input v-model="form.rencana_tanggal" type="date" :class="isian" required>
        </label>
        <label class="md:col-span-4"><span :class="label">Lokasi (kosongkan untuk lokasi skenario)</span>
          <input v-model="form.lokasi" :class="isian" maxlength="160">
        </label>
      </div>
      <p v-if="!opsi.skenario.length" class="text-[12px] text-amber-700">Buat skenario aktif lebih dahulu.</p>
      <button type="submit" :disabled="form.processing || !opsi.skenario.length" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold disabled:opacity-60">Masukkan ke program</button>
    </form>

    <div v-if="belumDilatih.length" class="rounded-2xl bg-amber-50 border border-amber-200 p-4 text-[12px] text-amber-900">
      <span class="font-bold">Skenario tingkat 2 ke atas yang belum dilatih:</span> {{ belumDilatih.join(', ') }}
    </div>

    <div class="space-y-2.5">
      <div v-for="l in latihan" :key="l.id" class="bg-white rounded-2xl shadow-card border border-stone-100 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <Link :href="l.url" class="min-w-0 flex-1 hover:underline">
            <div class="flex flex-wrap items-center gap-2">
              <span class="num text-[11.5px] font-bold text-stone-500">{{ l.kode }}</span>
              <span :class="chip" class="text-white" :style="{ background: warnaStatus[l.status] ?? '#9AA3AE' }">{{ l.labelStatus }}</span>
              <span :class="chip" class="bg-stone-100 text-stone-500">{{ l.jenis }}</span>
            </div>
            <div class="text-[13px] font-bold text-cam-ink mt-1">{{ l.rencana }} · {{ l.skenario }}</div>
            <div v-if="l.durasi !== '—'" class="text-[11px] text-stone-400 mt-0.5">Alarm sampai titik kumpul {{ l.durasi }}</div>
          </Link>
          <div class="flex flex-wrap gap-2 shrink-0">
            <button v-if="l.bolehSetujui" type="button" class="lime-gradient rounded-lg text-white px-3 py-1.5 text-[11.5px] font-bold" @click="setujui(l)">Setujui rencana</button>
            <button v-if="l.bolehBatal" type="button" :class="tombolKecil" @click="batalkan(l)">Batalkan</button>
          </div>
        </div>
      </div>
      <div v-if="!latihan.length" class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center text-[13px] text-stone-400">
        Belum ada latihan di program {{ tahun }}.
      </div>
    </div>
  </div>
</template>
