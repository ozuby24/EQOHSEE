<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import Ikon from '../Ikon.vue';
import type { BerkasBukti } from '../../../smkp/types';

/*
 * Pratinjau bukti tanpa mengunduh (port DBEST): gambar, PDF (ditayangkan
 * inline oleh peramban), atau tautan Google Drive (sematan /preview).
 * Berkas lain tetap diunduh. Ditutup dengan Esc, tombol tutup, atau klik
 * di luar bingkai.
 */
const props = defineProps<{ berkas: BerkasBukti | null }>();
const emit = defineEmits<{ tutup: [] }>();

const p = computed(() => props.berkas?.pratinjau ?? null);
const tombolTutup = ref<HTMLButtonElement | null>(null);

function tekan(e: KeyboardEvent) {
  if (e.key === 'Escape') emit('tutup');
}
watch(() => props.berkas, (b) => {
  if (b) {
    window.addEventListener('keydown', tekan);
    nextTick(() => tombolTutup.value?.focus());
  } else {
    window.removeEventListener('keydown', tekan);
  }
});
onBeforeUnmount(() => window.removeEventListener('keydown', tekan));
</script>

<template>
  <Teleport to="body">
    <div v-if="berkas && p" class="fixed inset-0 z-[80] flex flex-col bg-navy-950/80 backdrop-blur-sm p-2 sm:p-6" role="dialog" aria-modal="true"
         :aria-label="`Pratinjau ${berkas.nama}`" @click.self="emit('tutup')">
      <div class="mx-auto flex w-full max-w-5xl flex-1 min-h-0 flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-3 py-2 sm:px-4">
          <p class="min-w-0 flex-1 truncate text-[13px] font-semibold text-navy-900" :title="berkas.nama">{{ berkas.nama }}</p>
          <template v-if="berkas.drive">
            <a :href="berkas.url" target="_blank" rel="noopener noreferrer" class="btn-garis btn-kecil"><Ikon nama="luar" class="w-3.5 h-3.5" /> Buka di Drive</a>
          </template>
          <template v-else>
            <a :href="p.url" target="_blank" rel="noopener" class="btn-garis btn-kecil"><Ikon nama="luar" class="w-3.5 h-3.5" /> Tab baru</a>
            <a :href="berkas.url" class="btn-garis btn-kecil"><Ikon nama="unduh" class="w-3.5 h-3.5" /> Unduh</a>
          </template>
          <button ref="tombolTutup" type="button" class="grid place-items-center w-8 h-8 rounded-lg text-slate-500 hover:bg-slate-100 hover:text-navy-900" aria-label="Tutup pratinjau" @click="emit('tutup')">
            <Ikon nama="tutup" class="w-4 h-4" />
          </button>
        </div>
        <div class="flex-1 min-h-0 bg-slate-100">
          <div v-if="p.jenis === 'gambar'" class="grid h-full place-items-center overflow-auto p-3">
            <img :src="p.url" :alt="berkas.nama" class="max-h-full max-w-full rounded-lg object-contain shadow">
          </div>
          <iframe v-else :src="p.url" :title="`Pratinjau ${berkas.nama}`" class="h-full w-full border-0 bg-white"
                  referrerpolicy="no-referrer" :allow="p.jenis === 'drive' ? 'autoplay' : undefined" />
        </div>
      </div>
    </div>
  </Teleport>
</template>
