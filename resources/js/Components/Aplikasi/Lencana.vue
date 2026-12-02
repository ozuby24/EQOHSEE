<script setup lang="ts">
/*
  Lencana nilai berstatus untuk aplikasi berkatalog (PROPERTIA, Crocolie).
  Nadanya dikirim server dari katalog aplikasinya (Katalog::LENCANA),
  jadi status yang sama berwarna sama di tabel, site plan, dan dasbor.
*/
import { computed } from 'vue';

const props = defineProps<{ nilai: unknown; nada?: Record<string, string> | null }>();
const kelas = computed(() => 'ap-' + (props.nada?.[String(props.nilai ?? '')] ?? 'abu'));
</script>

<template>
  <span v-if="nilai !== null && nilai !== undefined && nilai !== ''" class="ap-lencana" :class="kelas">{{ nilai }}</span>
  <span v-else class="text-stone-400">—</span>
</template>

<style scoped>
.ap-lencana { display: inline-flex; align-items: center; padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 800; white-space: nowrap; border: 1px solid transparent; }
.ap-hijau { background: #E8F5EC; color: #1F6B42; border-color: #C9E7D3; }
.ap-emas { background: #FBF3D9; color: #7A5D0B; border-color: #F0DE9F; }
.ap-merah { background: #FDECEC; color: #991B1B; border-color: #F8C9C9; }
.ap-biru { background: #EAF1FB; color: #1E4E8C; border-color: #C9DAF3; }
.ap-ungu { background: #F1ECFB; color: #5B2C9E; border-color: #DCCFF3; }
.ap-toska { background: #E3F4F4; color: #1D6B6B; border-color: #BFE3E3; }
.ap-mawar { background: #FBEAF0; color: #8E2F52; border-color: #F2CBD9; }
.ap-abu { background: #F1F5F9; color: #475569; border-color: #E2E8F0; }
:root[data-tema="gelap"] .ap-lencana { background-color: rgba(255, 255, 255, .06); color: #D5DDE1; border-color: rgba(255, 255, 255, .14); }
</style>
