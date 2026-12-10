<script setup lang="ts">
/**
 * Satu lembar A4 dokumen cetak: kop (slot `kop`), isi, dan kaki berisi seni
 * kontur serta "Halaman n dari N".
 *
 * Slot `latar` menaruh gambar di belakang seluruh isi lembar (mis. kontur
 * besar di bawah sampul). Lembar yang membawa seni sendiri mematikan seni
 * kaki dengan `seniKaki=false`, supaya garis yang sama tidak tergambar dua
 * kali di tepi bawah dan menjadi dua kali lebih pekat.
 *
 * Lembar memotong isi yang melebihi kertas (overflow: hidden), karena tidak
 * ada yang lebih baik yang dapat dilakukan di dalam kotak sebesar kertas.
 * Supaya pemotongan itu tidak pernah terjadi diam-diam, lembar memeriksa
 * dirinya setelah huruf termuat dan melapor lewat `meluap`; halaman cetak
 * menampilkannya di layar (tidak tercetak) sebelum ada kertas yang terbuang.
 */
import { onMounted, ref } from 'vue';
import KonturCetak from './KonturCetak.vue';
import '../../../css/cetak.css';

const props = withDefaults(defineProps<{
  nomor: number;
  jumlah: number;
  /** Teks kiri di kaki, mis. nama dokumen dan nomornya. */
  kiri?: string | null;
  /** Seni kontur tipis di tepi bawah; matikan bila `latar` sudah menggambarnya. */
  seniKaki?: boolean;
}>(), {
  kiri: null,
  seniKaki: true,
});

const emit = defineEmits<{ meluap: [nomor: number] }>();

const isi = ref<HTMLElement | null>(null);

onMounted(async () => {
  /* Tinggi teks berubah begitu huruf mereknya termuat; periksa sesudahnya. */
  await document.fonts?.ready;

  requestAnimationFrame(() => {
    const el = isi.value;
    if (el && el.scrollHeight - el.clientHeight > 1) emit('meluap', props.nomor);
  });
});
</script>

<template>
  <section class="cx-lembar" :aria-label="`Halaman ${nomor} dari ${jumlah}`">
    <slot name="latar" />
    <slot name="kop" />

    <div ref="isi" class="cx-isi">
      <slot />
    </div>

    <footer class="cx-kaki">
      <KonturCetak v-if="seniKaki" class="cx-kaki-seni" view-box="0 548 1000 82" warna="#0F4C45" :kekuatan="0.3" memudar="atas" />
      <p class="cx-kaki-baris">
        <span>{{ kiri }}</span>
        <span v-if="jumlah > 1" class="cp-angka">Halaman {{ nomor }} dari {{ jumlah }}</span>
      </p>
    </footer>
  </section>
</template>
