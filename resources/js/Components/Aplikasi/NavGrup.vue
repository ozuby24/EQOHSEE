<script setup lang="ts">
/*
  Tab modul sekelompok di dalam aplikasi berkatalog — Penjualan, Legal,
  Konstruksi, dst. Halaman khusus (site plan, pipeline, antrean) ikut
  disisipkan pemanggilnya lewat `tambahan`.
*/
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import Ikon from '../Energi/Ikon.vue';

type Tab = { kunci: string; judul: string; slug: string; ikon: string };
const props = withDefaults(defineProps<{
  aplikasi: string; nav: Record<string, Tab[]>; grup: string; aktif: string; tambahan?: Tab[];
}>(), { tambahan: () => [] });

const tab = computed(() => [...(props.nav?.[props.grup] ?? []), ...props.tambahan]);
</script>

<template>
  <nav v-if="tab.length > 1" class="ap-tab" :aria-label="`Modul ${grup}`">
    <Link v-for="t in tab" :key="t.kunci" :href="`/${aplikasi}/${t.slug}`" :class="{ aktif: t.kunci === aktif }"><Ikon :nama="t.ikon" :ukuran="14" />{{ t.judul }}</Link>
  </nav>
  <span v-else />
</template>

<style scoped>
.ap-tab { display: flex; flex-wrap: wrap; gap: 6px; }
.ap-tab a { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 999px; border: 1px solid #E7E5E4; background: #fff; font-size: 12px; font-weight: 700; color: #44403C; }
.ap-tab a.aktif { border-color: #1E4E8C; background: #EEF4FC; color: #12305A; }
:root[data-tema="gelap"] .ap-tab a { background: #20272B; border-color: #2E373C; color: #D5DDE1; }
:root[data-tema="gelap"] .ap-tab a.aktif { background: #132238; border-color: #4F8EF7; color: #BFD5FA; }
</style>
