<script setup lang="ts">
/**
 * Banner Google AdSense di bawah isi setiap halaman modul (PASANG Update 29;
 * sejak Update 32 memakai UnitAdsense berjenis "tampilan").
 *
 * Dipasang sekali oleh tata letak. Setiap pindah halaman memasang unit
 * baru (kunci = alamat tanpa kueri) — tayangan baru atas tindakan
 * pengguna. Halaman yang menutup isinya dengan unit multipleks sendiri
 * (dasbor, pengumuman) membuat banner ini mengalah: dua unit bertumpuk
 * di akhir halaman hanya menambah kepadatan iklan.
 */
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import UnitAdsense from './UnitAdsense.vue';
import { iklanHalaman } from '../iklan';

const halaman = usePage();
const jalur = computed(() => halaman.url.split(/[?#]/)[0]);
</script>

<template>
  <UnitAdsense v-if="iklanHalaman.penutup === 0" :key="jalur" jenis="tampilan" />
</template>
