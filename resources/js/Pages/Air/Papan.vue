<script setup lang="ts">
/**
 * Kelola papan status penirisan (Update 84): tiap papan punya alamat dan
 * QR sendiri untuk layar ruang kendali, pos pit, atau ponsel pengawas.
 * Papan menampilkan status setiap kolam aktif (siaga dan waspada di atas)
 * dan keadaan titik penaatan air limbah.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { reactive, watchEffect } from 'vue';
import QRCode from 'qrcode';
import AirNav from '../../Components/AirNav.vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Papan { id: number; nama: string; aktif: boolean; url: string }
const props = defineProps<{
  papan: Papan[];
  bolehKelola: boolean;
  tautan: Record<string, string | null>;
}>();

const { dialog, tanya, batal, lanjut } = useDialog();
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const url = (k: string) => props.tautan[k] ?? '';
const untuk = (k: string, id: number) => url(k).replace('__ID__', String(id));

const qr = reactive<Record<number, string>>({});
watchEffect(async () => {
  for (const p of props.papan) {
    if (!qr[p.id]) qr[p.id] = await QRCode.toDataURL(p.url, { margin: 1, width: 320 });
  }
});

const form = useForm({ nama: '' });
function simpan() { form.post(url('simpanPapan'), { preserveScroll: true, onSuccess: () => form.reset() }); }
function alih(p: Papan) { router.put(untuk('ubahPapan', p.id), { aktif: !p.aktif }, { preserveScroll: true }); }
async function hapus(p: Papan) {
  if (!await tanya({ judul: `Hapus papan ${p.nama}?`, pesan: 'Alamat dan QR papan ini akan mati.', labelAksi: 'Hapus', nada: 'bahaya' })) return;
  router.delete(untuk('hapusPapan', p.id), { preserveScroll: true });
}
</script>

<template>
  <Head title="Papan Status Penirisan" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <AirNav :tautan="props.tautan" aktif="papan" />

    <section v-if="bolehKelola" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Buat papan</h2>
      <p class="text-[11.5px] text-stone-500">
        Satu papan untuk tiap layar. Pasang QR-nya di ruang kendali atau pos pit supaya pengawas dan operator pompa dapat membuka status kolam dari ponselnya.
        Kolam berstatus SIAGA bila terisi 80% atau lebih atau tidak ada pompa siap, WASPADA bila daya tampungnya kurang dari 25 mm hujan, ada pompa rusak, atau catatan hariannya terlambat.
      </p>
      <form class="mt-3 grid gap-3 sm:grid-cols-[1fr_auto]" @submit.prevent="simpan">
        <input v-model="form.nama" type="text" required maxlength="120" placeholder="Nama papan, mis. Ruang kendali tambang" aria-label="Nama papan" class="rounded-lg border-stone-200 text-[12px]">
        <button class="eq-btn-utama" :disabled="form.processing">Buat</button>
      </form>
      <p v-for="(e, k) in form.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
    </section>
    <p v-else class="text-[12px] text-stone-500">Papan dibuat dan dikelola oleh admin, KTT, atau petugas OHSE.</p>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
      <article v-for="p in papan" :key="p.id" :class="kartu" class="flex flex-col">
        <div class="flex items-start justify-between gap-2">
          <h3 class="text-[14px] font-bold text-cam-ink">{{ p.nama }}</h3>
          <span class="rounded-full px-2 py-0.5 text-[10px] font-bold" :class="p.aktif ? 'bg-emerald-100 text-emerald-700' : 'bg-stone-100 text-stone-500'">{{ p.aktif ? 'Aktif' : 'Nonaktif' }}</span>
        </div>
        <img v-if="qr[p.id] && p.aktif" :src="qr[p.id]" :alt="`QR papan ${p.nama}`" class="mx-auto mt-3 h-40 w-40">
        <a :href="p.url" target="_blank" rel="noopener" class="mt-2 break-all text-[11.5px] font-bold text-cam-orange-dark hover:underline">{{ p.url }}</a>
        <div v-if="bolehKelola" class="mt-auto flex gap-4 pt-3 text-[12px]">
          <button type="button" class="py-1 font-bold text-cam-orange-dark" @click="alih(p)">{{ p.aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button>
          <button type="button" class="py-1 text-stone-400" @click="hapus(p)">Hapus</button>
        </div>
      </article>
      <p v-if="!papan.length" class="text-[12px] text-stone-400">Belum ada papan.</p>
    </div>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
