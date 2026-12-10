<script setup lang="ts">
/**
 * Satu isian formulir: label yang terlihat, kendali, bantuan, dan galat.
 *
 * Label selalu tampil dan terhubung ke kendalinya lewat `for`/`id`, supaya
 * pembaca layar menyebut nama kolomnya dan sasaran ketuknya meluas ke label.
 * Bantuan dan galat dihubungkan lewat aria-describedby; kendalinya menerima
 * `desk` dan `salah` dari slot dan memasangnya sendiri.
 */
import { computed } from 'vue';

const props = defineProps<{
  id: string;
  label: string;
  wajib?: boolean;
  galat?: string | null;
  bantuan?: string | null;
}>();

const idBantuan = computed(() => `${props.id}-bantuan`);
const idGalat = computed(() => `${props.id}-galat`);

const desk = computed(() => {
  const d = [props.bantuan ? idBantuan.value : null, props.galat ? idGalat.value : null].filter(Boolean);

  return d.length ? d.join(' ') : undefined;
});
</script>

<template>
  <div class="min-w-0">
    <label :for="id" class="block text-[11.5px] font-semibold text-stone-600 mb-1">
      {{ label }}<span v-if="wajib" class="text-red-500" aria-hidden="true"> *</span>
    </label>
    <slot :id="id" :desk="desk" :salah="!!galat" />
    <p v-if="bantuan" :id="idBantuan" class="mt-1 text-[11.5px] leading-snug text-stone-500">{{ bantuan }}</p>
    <p v-if="galat" :id="idGalat" class="mt-1 text-[11.5px] font-semibold text-red-600" role="alert">{{ galat }}</p>
  </div>
</template>
