<script setup lang="ts">
/**
 * Penerbit izin berwenang. Selama daftar ini kosong, penerbitan
 * mengikuti hak peninjau biasa. Begitu satu penerbit aktif terdaftar,
 * hanya yang terdaftar, masih berlaku, dan mencakup jenis izinnya yang
 * dapat menerbitkan.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Penerbit {
  id: number; userId: number; nama: string | null; jenis: string[]; dasar: string | null; berlakuSampai: string | null;
  berlakuLabel: string | null; aktif: boolean; berlaku: boolean; segeraHabis: boolean; catatan: string | null;
}

const props = defineProps<{
  penerbit: Penerbit[];
  modeKetat: boolean;
  saya: Penerbit | null;
  bolehKelola: boolean;
  opsi: { jenis: string[]; pengguna: Array<{ nilai: string; label: string }> };
  tautan: { simpan: string; hapus: string; daftar: string };
}>();

const { dialog, tanya, batal, lanjut } = useDialog();
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const label = (v: string) => String(v || '').replaceAll('-', ' ').replace(/\b\w/g, (c) => c.toUpperCase());

const form = useForm<{ user_id: string; jenis: string[]; dasar: string; berlaku_sampai: string; aktif: boolean; catatan: string }>({
  user_id: '', jenis: [], dasar: '', berlaku_sampai: '', aktif: true, catatan: '',
});
function simpan() { form.post(props.tautan.simpan, { preserveScroll: true, onSuccess: () => form.reset() }); }
function sunting(p: Penerbit) {
  Object.assign(form, { user_id: String(p.userId), jenis: [...p.jenis], dasar: p.dasar ?? '', berlaku_sampai: p.berlakuSampai ?? '', aktif: p.aktif, catatan: p.catatan ?? '' });
  document.getElementById('form-penerbit')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
async function hapus(p: Penerbit) {
  if (!await tanya({ judul: `Hapus ${p.nama} dari daftar penerbit?`, nada: 'bahaya', labelAksi: 'Hapus' })) return;
  router.delete(props.tautan.hapus.replace('__ID__', String(p.id)), { preserveScroll: true });
}
</script>

<template>
  <Head title="Penerbit Izin Berwenang" />

  <div class="space-y-5">
    <section>
      <p class="text-[10px] font-bold uppercase tracking-[.16em] text-cam-orange">Izin Kerja · Wewenang</p>
      <h1 class="text-[20px] font-extrabold text-cam-ink">Penerbit izin berwenang</h1>
      <p class="text-[12px] text-stone-500">Siapa yang boleh menerbitkan izin, untuk jenis apa, dan sampai kapan.</p>
    </section>

    <section class="rounded-2xl px-4 py-3 border" :class="modeKetat ? 'bg-emerald-50 border-emerald-100' : 'bg-amber-50 border-amber-100'">
      <p class="text-[12px] text-stone-700">
        <b>{{ modeKetat ? 'Mode ketat berlaku.' : 'Mode ketat belum berlaku.' }}</b>
        <template v-if="modeKetat"> Hanya penerbit di bawah ini yang masih berlaku dan mencakup jenis izinnya yang dapat menerbitkan.</template>
        <template v-else> Selama belum ada penerbit aktif terdaftar, setiap pengguna berhak peninjau dapat menerbitkan izin (kecuali pengajunya sendiri).</template>
      </p>
      <p v-if="saya" class="mt-1 text-[11.5px] text-stone-600">
        Wewenang Anda: {{ saya.jenis.length ? saya.jenis.map(label).join(', ') : 'semua jenis' }}
        <template v-if="saya.berlakuLabel"> · sampai {{ saya.berlakuLabel }}</template>
        <b v-if="!saya.berlaku" class="text-red-600"> · tidak berlaku</b>
      </p>
    </section>

    <section v-if="bolehKelola" id="form-penerbit" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Tetapkan penerbit</h2>
      <form class="mt-3 grid gap-3 md:grid-cols-4" @submit.prevent="simpan">
        <label class="md:col-span-2 text-[11px] font-bold text-stone-500">Pengguna
          <select v-model="form.user_id" required class="mt-1 w-full rounded-lg border-stone-200 text-[12px]">
            <option value="" disabled>Pilih pengguna</option>
            <option v-for="u in opsi.pengguna" :key="u.nilai" :value="u.nilai">{{ u.label }}</option>
          </select></label>
        <label class="text-[11px] font-bold text-stone-500">Dasar wewenang
          <input v-model="form.dasar" type="text" placeholder="SK / sertifikat" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <label class="text-[11px] font-bold text-stone-500">Berlaku sampai
          <input v-model="form.berlaku_sampai" type="date" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <fieldset class="md:col-span-4">
          <legend class="text-[11px] font-bold text-stone-500">Jenis izin (kosongkan untuk semua jenis)</legend>
          <div class="mt-1 flex flex-wrap gap-2">
            <label v-for="j in opsi.jenis" :key="j" class="flex items-center gap-1.5 rounded-full border border-stone-200 px-3 py-1.5 text-[11.5px]">
              <input v-model="form.jenis" type="checkbox" :value="j" class="rounded border-stone-300"> {{ label(j) }}
            </label>
          </div>
        </fieldset>
        <label class="md:col-span-2 text-[11px] font-bold text-stone-500">Catatan
          <input v-model="form.catatan" type="text" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <label class="flex items-center gap-2 text-[12px] font-bold text-stone-600 self-end pb-2">
          <input v-model="form.aktif" type="checkbox" class="rounded border-stone-300"> Aktif</label>
        <button class="eq-btn-utama self-end" :disabled="form.processing">Simpan</button>
      </form>
      <p v-for="(e, k) in form.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
    </section>

    <section :class="kartu" class="!p-0 overflow-x-auto">
      <table class="w-full text-[11.5px]">
        <thead class="bg-stone-50 text-left text-stone-400 uppercase text-[10px] tracking-wide">
          <tr><th class="px-5 py-2.5">Nama</th><th class="px-5 py-2.5">Jenis izin</th><th class="px-5 py-2.5">Dasar</th>
            <th class="px-5 py-2.5">Berlaku sampai</th><th class="px-5 py-2.5">Keadaan</th><th class="px-5 py-2.5"></th></tr>
        </thead>
        <tbody>
          <tr v-for="p in penerbit" :key="p.id" class="border-b border-stone-50">
            <td class="px-5 py-3 font-semibold">{{ p.nama || '—' }}</td>
            <td class="px-5 py-3">{{ p.jenis.length ? p.jenis.map(label).join(', ') : 'Semua jenis' }}</td>
            <td class="px-5 py-3 text-stone-500">{{ p.dasar || '—' }}</td>
            <td class="px-5 py-3">{{ p.berlakuLabel || 'Tanpa batas' }}</td>
            <td class="px-5 py-3">
              <span class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                    :class="!p.berlaku ? 'bg-red-100 text-red-700' : p.segeraHabis ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700'">
                {{ !p.aktif ? 'Nonaktif' : !p.berlaku ? 'Habis' : p.segeraHabis ? 'Segera habis' : 'Berlaku' }}</span>
            </td>
            <td class="px-5 py-3 text-right whitespace-nowrap">
              <template v-if="bolehKelola">
                <button type="button" class="font-bold text-cam-orange-dark py-1" @click="sunting(p)">Ubah</button>
                <button type="button" class="ml-3 text-stone-400 py-1" @click="hapus(p)">Hapus</button>
              </template>
            </td>
          </tr>
          <tr v-if="!penerbit.length"><td colspan="6" class="px-5 py-8 text-center text-stone-400">Belum ada penerbit terdaftar.</td></tr>
        </tbody>
      </table>
    </section>

    <Link :href="tautan.daftar" class="inline-block text-[12px] font-bold text-cam-orange-dark hover:underline">← Daftar izin</Link>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
