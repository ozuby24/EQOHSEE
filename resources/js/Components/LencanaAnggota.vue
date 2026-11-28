<script setup lang="ts">
/**
 * Lencana membership (FSD §12) — emblem melingkar di pojok kanan bawah
 * avatar. Uji coba digambar bergaris putus; tenggang/terbatas redup.
 * Tidak dipakai di templat cetak.
 */
import { computed, useId } from 'vue';

const props = withDefaults(defineProps<{
  lencana: string | null | undefined;
  status?: string | null;
  sisaHari?: number | null;
  ukuran?: number;
}>(), { status: null, sisaHari: null, ukuran: 16 });

const WARNA: Record<string, [string, string]> = {
  perunggu: ['#B0723A', '#8A5527'],
  perak: ['#C9CED6', '#9AA3AE'],
  emas: ['#E8C15A', '#B98B1E'],
  berlian: ['#5AB8F0', '#2266C4'],
  vvip: ['#7B3FC4', '#D9A93A'],
};

const NAMA: Record<string, string> = {
  perunggu: 'Bronze', perak: 'Silver', emas: 'Gold', berlian: 'Diamond', vvip: 'VVIP',
};

const id = useId();
const warna = computed(() => WARNA[props.lencana ?? ''] ?? WARNA.perunggu);
const ujiCoba = computed(() => props.status === 'uji_coba');
const redup = computed(() => props.status === 'tenggang' || props.status === 'terbatas');

const label = computed(() => {
  const nama = NAMA[props.lencana ?? ''] ?? 'Bronze';
  if (ujiCoba.value) return `Uji coba ${nama}${props.sisaHari != null ? ` — sisa ${props.sisaHari} hari` : ''}`;
  if (props.status === 'tenggang') return `${nama} — masa tenggang, segera perpanjang`;
  if (props.status === 'terbatas') return `${nama} — masa terbatas (hanya baca)`;

  return `Anggota ${nama}`;
});
</script>

<template>
  <span v-if="lencana" class="lencana-anggota" role="img" :aria-label="label" :title="label"
        :style="{ width: `${ukuran}px`, height: `${ukuran}px`, opacity: redup ? 0.55 : 1 }">
    <svg viewBox="0 0 24 24" width="100%" height="100%" aria-hidden="true">
      <defs>
        <linearGradient :id="`lg-${id}`" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" :stop-color="warna[0]" />
          <stop offset="1" :stop-color="warna[1]" />
        </linearGradient>
      </defs>
      <circle cx="12" cy="12" r="11" :fill="`url(#lg-${id})`" stroke="#fff" stroke-width="1.6"
              :stroke-dasharray="ujiCoba ? '3 2.2' : undefined" />
      <!-- Bronze: tepi bergerigi halus -->
      <circle v-if="lencana === 'perunggu'" cx="12" cy="12" r="8.4" fill="none" stroke="#fff"
              stroke-opacity=".55" stroke-width="1" stroke-dasharray="1.4 1.2" />
      <!-- Diamond: faset berlian -->
      <path v-else-if="lencana === 'berlian'" d="M7.5 10.2 9.6 7.4h4.8l2.1 2.8L12 16.8Z M7.5 10.2h9 M10.4 10.2 12 16.8l1.6-6.6"
            fill="none" stroke="#fff" stroke-width="1.15" stroke-linejoin="round" />
      <!-- VVIP: mahkota -->
      <path v-else-if="lencana === 'vvip'" d="M6.8 15.6 6 9l3.4 2.6L12 7.4l2.6 4.2L18 9l-.8 6.6Z"
            fill="#fff" fill-opacity=".92" />
      <!-- Silver & Gold: bintang -->
      <path v-else d="m12 6.6 1.6 3.4 3.7.4-2.8 2.5.8 3.7L12 14.8l-3.3 1.8.8-3.7-2.8-2.5 3.7-.4Z"
            fill="#fff" fill-opacity=".92" />
    </svg>
  </span>
</template>

<style scoped>
.lencana-anggota {
  display: inline-block;
  flex: none;
  line-height: 0;
  border-radius: 9999px;
  filter: drop-shadow(0 1px 1.5px rgba(7, 36, 32, 0.35));
}
</style>
