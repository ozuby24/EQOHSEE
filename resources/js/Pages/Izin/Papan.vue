<script setup lang="ts">
/**
 * Kelola papan izin aktif (Update 69): tiap papan punya alamat dan QR
 * sendiri untuk layar ruang kendali atau pos, dapat disaring per lokasi.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { reactive, watchEffect } from 'vue';
import QRCode from 'qrcode';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Papan { id: number; nama: string; lokasi: string | null; aktif: boolean; url: string }
const props = defineProps<{
  papan: Papan[];
  bolehKelola: boolean;
  tautan: { simpan: string; ubah: string; hapus: string; daftar: string };
}>();

const { dialog, tanya, batal, lanjut } = useDialog();
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));

const qr = reactive<Record<number, string>>({});
watchEffect(async () => {
  for (const p of props.papan) {
    if (!qr[p.id]) qr[p.id] = await QRCode.toDataURL(p.url, { margin: 1, width: 320 });
  }
});

const form = useForm({ nama: '', lokasi: '' });
function simpan() { form.post(props.tautan.simpan, { preserveScroll: true, onSuccess: () => form.reset() }); }
function alih(p: Papan) { router.put(untuk(props.tautan.ubah, p.id), { aktif: !p.aktif }, { preserveScroll: true }); }
async function hapus(p: Papan) {
  if (!await tanya({ judul: `Hapus papan ${p.nama}?`, pesan: 'Alamat dan QR papan ini akan mati.', labelAksi: 'Hapus', nada: 'bahaya' })) return;
  router.delete(untuk(props.tautan.hapus, p.id), { preserveScroll: true });
}
</script>

<template>
  <Head title="Papan Izin Aktif" />

  <div class="space-y-5">
    <section>
      <p class="text-[10px] font-bold uppercase tracking-[.16em] text-cam-orange">Izin Kerja · Papan</p>
      <h1 class="text-[20px] font-extrabold text-cam-ink">Papan izin aktif</h1>
      <p class="text-[12px] text-stone-500">Layar ruang kendali atau pos yang menampilkan izin yang sedang berjalan, dihentikan, dan lewat waktu. Dibuka tanpa masuk lewat alamat acak; tidak menampilkan nama pekerja.</p>
    </section>

    <section v-if="bolehKelola" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Buat papan</h2>
      <form class="mt-3 grid gap-3 sm:grid-cols-[1fr_1fr_auto]" @submit.prevent="simpan">
        <input v-model="form.nama" type="text" required placeholder="Nama papan, mis. Ruang kendali tambang" aria-label="Nama papan" class="rounded-lg border-stone-200 text-[12px]">
        <input v-model="form.lokasi" type="text" placeholder="Saring lokasi (kosongkan untuk semua)" aria-label="Saring lokasi" class="rounded-lg border-stone-200 text-[12px]">
        <button class="eq-btn-utama" :disabled="form.processing">Buat</button>
      </form>
      <p v-for="(e, k) in form.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
    </section>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
      <article v-for="p in papan" :key="p.id" :class="kartu" class="flex flex-col">
        <div class="flex items-start justify-between gap-2">
          <div>
            <h3 class="text-[14px] font-bold text-cam-ink">{{ p.nama }}</h3>
            <p class="text-[11.5px] text-stone-500">{{ p.lokasi ? `Lokasi memuat "${p.lokasi}"` : 'Semua lokasi' }}</p>
          </div>
          <span class="rounded-full px-2 py-0.5 text-[10px] font-bold" :class="p.aktif ? 'bg-emerald-100 text-emerald-700' : 'bg-stone-100 text-stone-500'">{{ p.aktif ? 'Aktif' : 'Nonaktif' }}</span>
        </div>
        <img v-if="qr[p.id] && p.aktif" :src="qr[p.id]" :alt="`QR papan ${p.nama}`" class="mx-auto mt-3 h-40 w-40">
        <a :href="p.url" target="_blank" rel="noopener" class="mt-2 break-all text-[11.5px] font-bold text-cam-orange-dark hover:underline">{{ p.url }}</a>
        <div v-if="bolehKelola" class="mt-auto pt-3 flex gap-4 text-[12px]">
          <button type="button" class="font-bold text-cam-orange-dark py-1" @click="alih(p)">{{ p.aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button>
          <button type="button" class="text-stone-400 py-1" @click="hapus(p)">Hapus</button>
        </div>
      </article>
      <p v-if="!papan.length" class="text-[12px] text-stone-400">Belum ada papan.</p>
    </div>

    <Link :href="tautan.daftar" class="inline-block text-[12px] font-bold text-cam-orange-dark hover:underline">← Daftar izin</Link>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
