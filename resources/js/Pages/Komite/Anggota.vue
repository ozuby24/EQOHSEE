<script setup lang="ts">
/**
 * Susunan Komite Keselamatan Pertambangan.
 *
 * Akun pengguna dipautkan bila anggota itu akan mengesahkan notulen:
 * hanya ketua komite yang aktif dan punya akun yang dapat mengesahkan.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Baris {
  id: number; nama: string; peran: string; labelPeran: string; unsur: string; labelUnsur: string; jabatan: string | null;
  user_id: number | null; pekerja_id: number | null; nomor_sk: string | null; mulai: string | null; selesai: string | null;
  masa: string; aktif: boolean; urlUbah: string; urlHapus: string;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  anggota: Baris[];
  opsi: { peran: Opsi[]; unsur: Opsi[]; pengguna: Opsi[]; pekerja: Opsi[] };
  tautan: { simpan: string; dasbor: string; cetak: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();

const hariIni = new Date().toISOString().slice(0, 10);
const kosong = () => ({
  user_id: '' as string | number, pekerja_id: '' as string | number, nama: '', peran: 'anggota', unsur: 'pekerja',
  jabatan: '', mulai: hariIni, selesai: '', nomor_sk: '',
});
const form = useForm(kosong());
const sunting = ref<Baris | null>(null);
const buka = ref(false);

function baru() {
  sunting.value = null;
  Object.assign(form, kosong());
  form.clearErrors();
  buka.value = true;
}
function ubah(a: Baris) {
  sunting.value = a;
  Object.assign(form, {
    user_id: a.user_id ?? '', pekerja_id: a.pekerja_id ?? '', nama: a.nama, peran: a.peran, unsur: a.unsur,
    jabatan: a.jabatan ?? '', mulai: a.mulai ?? hariIni, selesai: a.selesai ?? '', nomor_sk: a.nomor_sk ?? '',
  });
  form.clearErrors();
  buka.value = true;
}
function simpan() {
  const kirim = form.transform((d) => ({ ...d, user_id: d.user_id || null, pekerja_id: d.pekerja_id || null, selesai: d.selesai || null }));
  const selesai = { preserveScroll: true, onSuccess: () => { buka.value = false; } };
  if (sunting.value) kirim.put(sunting.value.urlUbah, selesai);
  else kirim.post(props.tautan.simpan, selesai);
}
async function hapus(a: Baris) {
  if (!(await tanya({ judul: 'Keluarkan dari komite?', pesan: `${a.nama} akan dihapus dari susunan komite. Untuk masa jabatan yang berakhir, isi tanggal selesai saja supaya riwayatnya tetap ada.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(a.urlHapus, { preserveScroll: true });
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
        <a :href="tautan.cetak" target="_blank" rel="noopener" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50">Cetak susunan &amp; program</a>
        <button type="button" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold hover:brightness-105 transition" @click="baru">+ Anggota</button>
      </div>
    </div>

    <form v-if="buka" class="bg-white rounded-2xl shadow-card border border-stone-100 p-5 space-y-3" @submit.prevent="simpan">
      <div class="text-[13.5px] font-bold text-cam-ink">{{ sunting ? 'Ubah ' + sunting.nama : 'Anggota baru' }}</div>
      <div class="grid gap-3 md:grid-cols-3">
        <label><span :class="label">Akun pengguna</span>
          <select v-model="form.user_id" :class="isian">
            <option value="">Tanpa akun</option>
            <option v-for="o in opsi.pengguna" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Data pekerja</span>
          <select v-model="form.pekerja_id" :class="isian">
            <option value="">Tidak dipautkan</option>
            <option v-for="o in opsi.pekerja" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Nama</span>
          <input v-model="form.nama" :class="isian" maxlength="150" placeholder="Kosongkan bila memilih akun atau pekerja">
          <span v-if="form.errors.nama" class="block text-[11px] text-red-600 mt-1">{{ form.errors.nama }}</span>
        </label>
        <label><span :class="label">Peran</span>
          <select v-model="form.peran" :class="isian">
            <option v-for="o in opsi.peran" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Unsur</span>
          <select v-model="form.unsur" :class="isian">
            <option v-for="o in opsi.unsur" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Jabatan</span>
          <input v-model="form.jabatan" :class="isian" maxlength="120">
        </label>
        <label><span :class="label">Mulai</span>
          <input v-model="form.mulai" type="date" :class="isian" required>
        </label>
        <label><span :class="label">Selesai</span>
          <input v-model="form.selesai" type="date" :class="isian">
          <span v-if="form.errors.selesai" class="block text-[11px] text-red-600 mt-1">{{ form.errors.selesai }}</span>
        </label>
        <label><span :class="label">Nomor SK</span>
          <input v-model="form.nomor_sk" :class="isian" maxlength="80">
        </label>
      </div>
      <div class="flex flex-wrap gap-2">
        <button type="submit" :disabled="form.processing" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold disabled:opacity-60">Simpan</button>
        <button type="button" :class="tombolKecil" @click="buka = false">Batal</button>
      </div>
    </form>

    <div class="space-y-2.5">
      <div v-for="a in anggota" :key="a.id" class="bg-white rounded-2xl shadow-card border border-stone-100 p-4 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <span :class="chip" class="bg-cam-ink text-white">{{ a.labelPeran }}</span>
            <span :class="chip" class="bg-stone-100 text-stone-500">{{ a.labelUnsur }}</span>
            <span v-if="!a.aktif" :class="chip" class="bg-stone-200 text-stone-500">Tidak aktif</span>
          </div>
          <div class="text-[13px] font-bold text-cam-ink mt-1">{{ a.nama }}</div>
          <div class="text-[11px] text-stone-400">
            {{ a.jabatan || 'Jabatan belum diisi' }} · {{ a.masa }}<template v-if="a.nomor_sk"> · SK {{ a.nomor_sk }}</template>
            <template v-if="!a.user_id && a.peran === 'ketua'"> · belum punya akun, tidak dapat mengesahkan notulen</template>
          </div>
        </div>
        <div class="flex gap-2 shrink-0">
          <button type="button" :class="tombolKecil" @click="ubah(a)">Ubah</button>
          <button type="button" class="rounded-lg border border-red-200 px-3 py-1.5 text-[11.5px] font-bold text-red-600 hover:bg-red-50" @click="hapus(a)">Hapus</button>
        </div>
      </div>
      <div v-if="!anggota.length" class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center text-[13px] text-stone-400">
        Belum ada susunan komite. Mulai dari ketua dan sekretaris.
      </div>
    </div>
  </div>
</template>
