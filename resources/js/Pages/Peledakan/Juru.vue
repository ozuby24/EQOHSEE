<script setup lang="ts">
/**
 * Juru ledak pemegang Kartu Izin Meledakkan (KIM), Update 70. Begitu
 * satu juru ledak aktif terdaftar, rencana peledakan hanya disetujui
 * bila juru ledaknya ditunjuk dan KIM-nya berlaku pada tanggal
 * peledakan, dan bahan peledak hanya diserahkan kepada juru ledak yang
 * KIM-nya berlaku.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Juru {
  id: number; nama: string; nomorKim: string; kelas: string; labelKelas: string; perusahaan: string | null;
  diterbitkanOleh: string | null; berlakuSampai: string | null; aktif: boolean; berlaku: boolean; segeraHabis: boolean; catatan: string | null;
}
const props = defineProps<{
  juru: Juru[];
  modeKetat: boolean;
  bolehKelola: boolean;
  opsi: { kelas: Record<string, string>; segeraHari: number };
  tautan: Record<string, string>;
}>();

const { dialog, tanya, batal, lanjut } = useDialog();
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));

const sunting = ref<number | null>(null);
const form = useForm({ nama: '', nomor_kim: '', kelas: 'kelas-1', perusahaan: '', diterbitkan_oleh: '', berlaku_sampai: '', catatan: '' });
function simpan() {
  const opsi = { preserveScroll: true, onSuccess: () => { form.reset(); sunting.value = null; } };
  if (sunting.value) form.put(untuk(props.tautan.ubah, sunting.value), opsi);
  else form.post(props.tautan.simpan, opsi);
}
function ubah(j: Juru) {
  sunting.value = j.id;
  Object.assign(form, { nama: j.nama, nomor_kim: j.nomorKim, kelas: j.kelas, perusahaan: j.perusahaan ?? '', diterbitkan_oleh: j.diterbitkanOleh ?? '', berlaku_sampai: j.berlakuSampai ?? '', catatan: j.catatan ?? '' });
}
function alih(j: Juru) { router.put(untuk(props.tautan.ubah, j.id), { aktif: !j.aktif }, { preserveScroll: true }); }
async function hapus(j: Juru) {
  if (!await tanya({ judul: `Hapus ${j.nama}?`, pesan: 'Juru ledak yang sudah tercatat pada rencana atau buku gudang hanya dapat dinonaktifkan.', labelAksi: 'Hapus', nada: 'bahaya' })) return;
  router.delete(untuk(props.tautan.hapus, j.id), { preserveScroll: true });
}
function keadaan(j: Juru) {
  if (!j.aktif) return ['Nonaktif', 'bg-stone-100 text-stone-500'];
  if (!j.berlaku) return ['KIM habis', 'bg-red-100 text-red-700'];
  if (j.segeraHabis) return ['Segera habis', 'bg-amber-100 text-amber-700'];
  return ['Berlaku', 'bg-emerald-100 text-emerald-700'];
}
</script>

<template>
  <Head title="Juru Ledak (KIM)" />

  <div class="space-y-5">
    <section>
      <p class="text-[10px] font-bold uppercase tracking-[.16em] text-cam-orange">Drill & Blast · Wewenang</p>
      <h1 class="text-[20px] font-extrabold text-cam-ink">Juru ledak (KIM)</h1>
      <p class="text-[12px] text-stone-500">Siapa yang boleh meledakkan dan menerima bahan peledak, dengan Kartu Izin Meledakkan yang masih berlaku.</p>
      <nav class="mt-2 flex flex-wrap gap-4 text-[12px] font-bold">
        <Link :href="tautan.dashboard" class="text-cam-orange-dark hover:underline">← Dasbor peledakan</Link>
        <Link :href="tautan.rencana" class="text-cam-orange-dark hover:underline">Rencana</Link>
        <Link :href="tautan.gudang" class="text-cam-orange-dark hover:underline">Gudang bahan peledak</Link>
      </nav>
    </section>

    <section class="rounded-2xl px-4 py-3 border" :class="modeKetat ? 'bg-emerald-50 border-emerald-100' : 'bg-amber-50 border-amber-100'">
      <p class="text-[12px] text-stone-700">
        <b>{{ modeKetat ? 'Mode ketat berlaku.' : 'Mode ketat belum berlaku.' }}</b>
        <template v-if="modeKetat"> Rencana peledakan hanya disetujui bila juru ledaknya ditunjuk dan KIM-nya berlaku pada tanggal peledakan. Bahan peledak hanya dikeluarkan kepada juru ledak dengan KIM berlaku.</template>
        <template v-else> Selama belum ada juru ledak aktif terdaftar, rencana disetujui tanpa pemeriksaan KIM.</template>
      </p>
    </section>

    <section v-if="bolehKelola" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">{{ sunting ? 'Ubah juru ledak' : 'Daftarkan juru ledak' }}</h2>
      <form class="mt-3 grid gap-3 md:grid-cols-4" @submit.prevent="simpan">
        <label class="text-[11px] font-bold text-stone-500">Nama
          <input v-model="form.nama" type="text" required class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <label class="text-[11px] font-bold text-stone-500">Nomor KIM
          <input v-model="form.nomor_kim" type="text" required class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <label class="text-[11px] font-bold text-stone-500">Kelas
          <select v-model="form.kelas" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]">
            <option v-for="(l, k) in opsi.kelas" :key="k" :value="k">{{ l }}</option>
          </select></label>
        <label class="text-[11px] font-bold text-stone-500">Berlaku sampai
          <input v-model="form.berlaku_sampai" type="date" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <label class="text-[11px] font-bold text-stone-500">Perusahaan
          <input v-model="form.perusahaan" type="text" placeholder="Pemegang IUP atau kontraktor" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <label class="text-[11px] font-bold text-stone-500">Diterbitkan oleh
          <input v-model="form.diterbitkan_oleh" type="text" placeholder="mis. Kepala Inspektur Tambang" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <label class="text-[11px] font-bold text-stone-500 md:col-span-2">Catatan
          <input v-model="form.catatan" type="text" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <div class="md:col-span-4 flex gap-3">
          <button class="eq-btn-utama" :disabled="form.processing">{{ sunting ? 'Simpan perubahan' : 'Daftarkan' }}</button>
          <button v-if="sunting" type="button" class="text-[12px] text-stone-500" @click="sunting = null; form.reset()">Batal</button>
        </div>
      </form>
      <p v-for="(e, k) in form.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
    </section>

    <section :class="kartu" class="overflow-x-auto">
      <table class="w-full text-[12px]">
        <thead class="text-left text-[10.5px] uppercase tracking-wide text-stone-400">
          <tr><th class="py-2 pr-3">Nama</th><th class="pr-3">KIM</th><th class="pr-3">Kelas</th><th class="pr-3">Perusahaan</th><th class="pr-3">Berlaku sampai</th><th class="pr-3">Keadaan</th><th v-if="bolehKelola"></th></tr>
        </thead>
        <tbody>
          <tr v-for="j in juru" :key="j.id" class="border-t border-stone-100">
            <td class="py-2 pr-3 font-bold">{{ j.nama }}</td>
            <td class="pr-3">{{ j.nomorKim }}</td>
            <td class="pr-3">{{ j.labelKelas }}</td>
            <td class="pr-3">{{ j.perusahaan || '—' }}</td>
            <td class="pr-3">{{ j.berlakuSampai || 'tanpa batas' }}</td>
            <td class="pr-3"><span class="rounded-full px-2 py-0.5 text-[10px] font-bold" :class="keadaan(j)[1]">{{ keadaan(j)[0] }}</span></td>
            <td v-if="bolehKelola" class="whitespace-nowrap text-right">
              <button type="button" class="px-1 py-1 font-bold text-cam-orange-dark" @click="ubah(j)">Ubah</button>
              <button type="button" class="px-1 py-1 font-bold text-cam-orange-dark" @click="alih(j)">{{ j.aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button>
              <button type="button" class="px-1 py-1 text-stone-400" @click="hapus(j)">Hapus</button>
            </td>
          </tr>
          <tr v-if="!juru.length"><td colspan="7" class="py-4 text-stone-400">Belum ada juru ledak terdaftar.</td></tr>
        </tbody>
      </table>
    </section>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
