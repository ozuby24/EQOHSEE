<script setup lang="ts">
/**
 * Sakelar ya/tidak dengan teks yang menjelaskan akibatnya.
 *
 * Tombol dengan role="switch", bukan kotak centang: aturan gelap aplikasi
 * mewarnai semua <input> secara global, dan itu merusak isi kotak centang
 * bawaan peramban. Keadaannya dibaca pembaca layar lewat aria-checked, dan
 * tampil sebagai kata ("Ya"/"Tidak"), bukan hanya warna.
 */
defineProps<{
  id: string;
  judul: string;
  keterangan?: string | null;
  peringatan?: string | null;
  modelValue: boolean;
}>();

defineEmits<{ 'update:modelValue': [boolean] }>();
</script>

<template>
  <div class="flex items-start justify-between gap-4">
    <div class="min-w-0">
      <p :id="id" class="text-[12.5px] font-semibold text-cam-ink">{{ judul }}</p>
      <p v-if="keterangan" class="text-[12px] text-stone-500 mt-0.5">{{ keterangan }}</p>
      <p v-if="peringatan" class="text-[12px] font-semibold text-amber-700 mt-1">{{ peringatan }}</p>
    </div>
    <button type="button" role="switch" :aria-labelledby="id" :aria-checked="modelValue"
            class="harga-sakelar shrink-0"
            :class="modelValue ? 'harga-sakelar-hidup' : 'harga-sakelar-mati'"
            @click="$emit('update:modelValue', !modelValue)">
      {{ modelValue ? 'Ya' : 'Tidak' }}
    </button>
  </div>
</template>
