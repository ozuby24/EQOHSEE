<script setup lang="ts">
/**
 * Papan siaga: halaman publik tanpa masuk, dibuka lewat QR yang
 * ditempel di pos, kantor, atau ditayangkan di layar ruang kendali.
 * Tiap papan punya token sendiri; menghapus papan mematikan QR-nya.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import QRCode from 'qrcode';
import { computed, reactive, ref, watchEffect } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Papan {
  id: number; nama: string; zona_id: number | null; zona: string | null; tampil_siaga: boolean; tampil_kuis: boolean; aktif: boolean;
  url: string; urlPajangan: string; urlUbah: string; urlHapus: string;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  papan: Papan[];
  opsi: { zona: Opsi[] };
  soalPublik: number;
  tautan: { simpan: string; bank: string; dasbor: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();
const daftarPapan = computed(() => props.papan);

const qr = reactive<Record<number, string>>({});
watchEffect(async () => {
  for (const p of props.papan) {
    if (!qr[p.id]) qr[p.id] = await QRCode.toDataURL(p.url, { margin: 1, width: 360 });
  }
});

const kosong = () => ({ nama: '', zona_id: '', tampil_siaga: true, tampil_kuis: true, aktif: true });
const form = useForm(kosong());
const sunting = ref<Papan | null>(null);
const buka = ref(false);
function baru() {
  sunting.value = null; form.defaults(kosong()); form.reset(); form.clearErrors(); buka.value = true;
}
function ubah(p: Papan) {
  sunting.value = p;
  form.defaults({ nama: p.nama, zona_id: p.zona_id ? String(p.zona_id) : '', tampil_siaga: p.tampil_siaga, tampil_kuis: p.tampil_kuis, aktif: p.aktif });
  form.reset(); form.clearErrors(); buka.value = true;
}
function simpan() {
  const f = form.transform((d) => ({ ...d, zona_id: d.zona_id || null }));
  const o = { preserveScroll: true, onSuccess: () => { buka.value = false; } };
  if (sunting.value) f.put(sunting.value.urlUbah, o); else f.post(props.tautan.simpan, o);
}
async function hapus(p: Papan) {
  if (!(await tanya({ judul: 'Hapus papan siaga?', pesan: `QR ${p.nama} tidak akan bisa dibuka lagi. Cetak ulang QR baru bila papan dibuat lagi.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(p.urlHapus, { preserveScroll: true });
}
const tersalin = ref<number | null>(null);
async function salin(p: Papan) {
  try { await navigator.clipboard.writeText(p.url); tersalin.value = p.id; setTimeout(() => { tersalin.value = null; }, 2000); } catch { /* abaikan */ }
}

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100';
const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] transition';
const tombolUtama = 'rounded-xl bg-cam-ink px-4 py-2.5 text-[12.5px] font-bold text-white hover:opacity-90 disabled:opacity-60';
const tombolKecil = 'rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50';
const tombolHapus = 'rounded-lg border border-red-100 px-3 py-1.5 text-[11.5px] font-bold text-red-700 hover:bg-red-50';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
</script>

<template>
  <Head :title="judul" />
  <Dialog v-bind="dialog" @batal="tutupDialog" @lanjut="lanjut" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap gap-3">
        <Link :href="tautan.dasbor" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke dasbor</Link>
        <Link :href="tautan.bank" class="text-[12px] font-bold text-stone-500 hover:underline">{{ soalPublik }} soal kuis publik</Link>
      </div>
      <button type="button" :class="tombolUtama" @click="baru">+ Papan</button>
    </div>

    <p class="text-[12px] text-stone-500">
      Papan memuat saluran dan kontak darurat, Pos FAR dan PIC zona, personel siaga shift berjalan, titik kumpul, format ETHANE, triase,
      dan kuis singkat dari soal yang ditandai publik. Data korban, aktivasi, dan nilai ujian tidak pernah tampil di sini.
    </p>

    <form v-if="buka" :class="kartu" class="p-5 space-y-3" @submit.prevent="simpan">
      <div class="text-[13.5px] font-bold text-cam-ink">{{ sunting ? 'Ubah papan' : 'Papan baru' }}</div>
      <div class="grid gap-3 md:grid-cols-2">
        <label><span :class="label">Nama papan</span>
          <input v-model="form.nama" :class="isian" required placeholder="Contoh: Pos FAR KM 12">
        </label>
        <label><span :class="label">Zona</span>
          <select v-model="form.zona_id" :class="isian">
            <option value="">Semua zona</option>
            <option v-for="z in opsi.zona" :key="z.nilai" :value="z.nilai">{{ z.label }}</option>
          </select>
        </label>
      </div>
      <div class="flex flex-wrap gap-5 text-[12.5px] font-bold text-stone-600">
        <label class="flex items-center gap-2"><input v-model="form.tampil_siaga" type="checkbox"> Tampilkan personel siaga dan nomornya</label>
        <label class="flex items-center gap-2"><input v-model="form.tampil_kuis" type="checkbox"> Tampilkan kuis</label>
        <label class="flex items-center gap-2"><input v-model="form.aktif" type="checkbox"> Aktif</label>
      </div>
      <div class="flex justify-end gap-2">
        <button type="button" :class="tombolKecil" @click="buka = false">Batal</button>
        <button type="submit" :class="tombolUtama" :disabled="form.processing">Simpan</button>
      </div>
    </form>

    <div v-if="daftarPapan.length" class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <article v-for="p in daftarPapan" :key="p.id" :class="kartu" class="p-4 space-y-3">
        <div class="flex items-start justify-between gap-2">
          <div class="min-w-0">
            <div class="text-[13.5px] font-bold text-cam-ink">{{ p.nama }}</div>
            <div class="text-[11.5px] text-stone-500">{{ p.zona ?? 'Semua zona' }}</div>
          </div>
          <span :class="[chip, p.aktif ? 'bg-emerald-50 text-emerald-700' : 'bg-stone-100 text-stone-500']">{{ p.aktif ? 'Aktif' : 'Nonaktif' }}</span>
        </div>
        <div class="flex justify-center">
          <img v-if="qr[p.id]" :src="qr[p.id]" :alt="`QR papan ${p.nama}`" class="w-44 h-44 rounded-xl border border-stone-100 bg-white p-1">
        </div>
        <div class="text-[11px] text-stone-400">
          {{ p.tampil_siaga ? 'Personel siaga tampil' : 'Personel siaga disembunyikan' }} · {{ p.tampil_kuis ? 'Kuis tampil' : 'Tanpa kuis' }}
        </div>
        <div class="flex flex-wrap gap-2">
          <a :href="p.url" target="_blank" rel="noopener" :class="tombolKecil">Buka</a>
          <a :href="p.urlPajangan" target="_blank" rel="noopener" :class="tombolKecil">Mode layar</a>
          <a v-if="qr[p.id]" :href="qr[p.id]" :download="`qr-papan-${p.id}.png`" :class="tombolKecil">Unduh QR</a>
          <button type="button" :class="tombolKecil" @click="salin(p)">{{ tersalin === p.id ? 'Tersalin' : 'Salin tautan' }}</button>
          <button type="button" :class="tombolKecil" @click="ubah(p)">Ubah</button>
          <button type="button" :class="tombolHapus" @click="hapus(p)">Hapus</button>
        </div>
      </article>
    </div>
    <div v-else-if="!buka" class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center text-[13px] text-stone-400">
      Belum ada papan. Buat satu per pos atau ruang kendali, lalu cetak QR-nya.
    </div>
  </div>
</template>
