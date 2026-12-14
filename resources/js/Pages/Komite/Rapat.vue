<script setup lang="ts">
/**
 * Program rapat komite setahun. "Buat program" menjadwalkan rapat rutin
 * bulanan untuk bulan yang belum punya rapat rutin; rapat khusus
 * dijadwalkan satu per satu.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Baris {
  id: number; kode: string; jenis: string; rencana: string; tempat: string | null; status: string; labelStatus: string;
  terlambat: boolean; url: string; bolehBatal: boolean; urlBatal: string;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  tahun: number;
  rapat: Baris[];
  opsi: { jenis: Opsi[] };
  tautan: { simpan: string; program: string; daftar: string; dasbor: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();

const program = useForm({ tahun: props.tahun, tanggal: 10, tempat: '' });
const satu = useForm({ jenis: 'khusus', rencana_tanggal: '', tempat: '' });

function buatProgram() {
  program.post(props.tautan.program, { preserveScroll: true });
}
function jadwalkan() {
  satu.post(props.tautan.simpan, { preserveScroll: true, onSuccess: () => satu.reset() });
}
async function batalkan(r: Baris) {
  if (!(await tanya({ judul: 'Batalkan rapat?', pesan: `${r.kode} pada ${r.rencana} akan ditandai batal.`, labelAksi: 'Batalkan', nada: 'bahaya' }))) return;
  router.post(r.urlBatal, {}, { preserveScroll: true });
}
function pindahTahun(t: number) {
  router.get(props.tautan.daftar, { tahun: t }, { preserveState: true, replace: true });
}

const warnaStatus: Record<string, string> = {
  dijadwalkan: '#9AA3AE', berlangsung: '#D97706', menunggu_pengesahan: '#7C3AED', disahkan: '#16A34A', batal: '#6B7280',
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

    <div class="grid gap-5 lg:grid-cols-2">
      <form class="bg-white rounded-2xl shadow-card border border-stone-100 p-5 space-y-3" @submit.prevent="buatProgram">
        <div class="text-[13.5px] font-bold text-cam-ink">Buat program rapat rutin {{ tahun }}</div>
        <p class="text-[11.5px] text-stone-400">Satu rapat per bulan. Bulan yang sudah punya rapat rutin dilewati.</p>
        <div class="grid gap-3 grid-cols-2">
          <label><span :class="label">Tanggal tiap bulan</span>
            <input v-model.number="program.tanggal" type="number" min="1" max="28" :class="isian" required>
          </label>
          <label><span :class="label">Tempat</span>
            <input v-model="program.tempat" :class="isian" maxlength="160" placeholder="Ruang rapat site">
          </label>
        </div>
        <button type="submit" :disabled="program.processing" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold disabled:opacity-60">Buat program</button>
      </form>

      <form class="bg-white rounded-2xl shadow-card border border-stone-100 p-5 space-y-3" @submit.prevent="jadwalkan">
        <div class="text-[13.5px] font-bold text-cam-ink">Jadwalkan satu rapat</div>
        <div class="grid gap-3 grid-cols-2">
          <label><span :class="label">Jenis</span>
            <select v-model="satu.jenis" :class="isian">
              <option v-for="o in opsi.jenis" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
            </select>
          </label>
          <label><span :class="label">Tanggal</span>
            <input v-model="satu.rencana_tanggal" type="date" :class="isian" required>
          </label>
          <label class="col-span-2"><span :class="label">Tempat</span>
            <input v-model="satu.tempat" :class="isian" maxlength="160">
          </label>
        </div>
        <button type="submit" :disabled="satu.processing" :class="tombolKecil">Jadwalkan</button>
      </form>
    </div>

    <div class="space-y-2.5">
      <div v-for="r in rapat" :key="r.id" class="bg-white rounded-2xl shadow-card border border-stone-100 p-4 flex flex-wrap items-start justify-between gap-3">
        <Link :href="r.url" class="min-w-0 flex-1 hover:underline">
          <div class="flex flex-wrap items-center gap-2">
            <span class="num text-[11.5px] font-bold text-stone-500">{{ r.kode }}</span>
            <span :class="chip" class="text-white" :style="{ background: warnaStatus[r.status] ?? '#9AA3AE' }">{{ r.labelStatus }}</span>
            <span :class="chip" class="bg-stone-100 text-stone-500">{{ r.jenis }}</span>
          </div>
          <div class="text-[13px] font-bold text-cam-ink mt-1">{{ r.rencana }}<template v-if="r.tempat"> · {{ r.tempat }}</template></div>
          <div v-if="r.terlambat" class="text-[11px] text-red-600 font-bold">Sudah lewat tanggal, notulen belum diisi</div>
        </Link>
        <button v-if="r.bolehBatal" type="button" :class="tombolKecil" @click="batalkan(r)">Batalkan</button>
      </div>
      <div v-if="!rapat.length" class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center text-[13px] text-stone-400">
        Belum ada rapat di program {{ tahun }}.
      </div>
    </div>
  </div>
</template>
