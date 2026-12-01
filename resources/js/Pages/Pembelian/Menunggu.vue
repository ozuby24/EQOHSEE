<script setup lang="ts">
/**
 * Kembali dari gateway pembayaran. Status hanya berubah oleh webhook
 * bertanda tangan sah — halaman ini membacanya ulang tiap 3 detik.
 */
import { Head, router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';
import PublicLayout from '../../Layouts/PublicLayout.vue';
import { propHalaman } from '../../halaman';
import { rupiah } from '../../anggota';

defineOptions({ layout: PublicLayout });

const props = propHalaman<{
  nomor: string; total: number; status: string; statusLabel: string; membership: boolean;
  tautan: { bayar: string; langganan: string; aplikasi?: string };
}>();

let pewaktu: ReturnType<typeof setInterval> | null = null;
let ulang = 0;

onMounted(() => {
  pewaktu = setInterval(() => {
    if (props.status === 'lunas' || ++ulang > 100) {
      if (pewaktu) clearInterval(pewaktu);
      return;
    }
    router.reload({ only: ['status', 'statusLabel'] });
  }, 3000);
});

onBeforeUnmount(() => { if (pewaktu) clearInterval(pewaktu); });
</script>

<template>
  <Head :title="`Pembayaran ${props.nomor ?? ''}`" />

  <div class="max-w-[560px] mx-auto py-10 px-4">
    <section class="rounded-2xl bg-white border border-stone-100 shadow-card p-6 text-center">
      <template v-if="props.status === 'lunas'">
        <div class="mx-auto w-14 h-14 rounded-full bg-emerald-50 grid place-items-center text-emerald-600">
          <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" /></svg>
        </div>
        <h1 class="text-[20px] font-extrabold text-cam-ink mt-4">Pembayaran diterima</h1>
        <p class="text-[13px] text-stone-600 mt-2">
          Tagihan <span class="num font-semibold">{{ props.nomor }}</span> lunas
          ({{ rupiah(props.total) }}).<template v-if="props.membership"> Langganan workspace Anda sudah aktif.</template>
        </p>
        <div v-if="props.membership" class="mt-5 flex flex-wrap justify-center gap-2">
          <a :href="props.tautan.aplikasi ?? '/dashboard'"
             class="rounded-xl bg-cam-lime px-5 py-2.5 text-[13px] font-bold text-white hover:bg-cam-lime-dark">Masuk ke aplikasi</a>
          <a :href="props.tautan.langganan"
             class="rounded-xl border border-stone-200 px-5 py-2.5 text-[13px] font-bold text-cam-ink hover:bg-stone-50">Lihat langganan</a>
        </div>
      </template>

      <template v-else>
        <div class="mx-auto w-14 h-14 rounded-full border-4 border-cam-lime/25 border-t-cam-lime animate-spin" aria-hidden="true" />
        <h1 class="text-[20px] font-extrabold text-cam-ink mt-4">Menunggu konfirmasi pembayaran</h1>
        <p class="text-[13px] text-stone-600 mt-2" role="status">
          Tagihan <span class="num font-semibold">{{ props.nomor }}</span> — {{ props.statusLabel.toLowerCase() }}.
          Halaman ini memperbarui sendiri begitu gateway mengonfirmasi.
        </p>
        <a :href="props.tautan.bayar" class="inline-block mt-5 text-[12.5px] font-semibold text-cam-orange hover:underline">Kembali ke halaman tagihan</a>
      </template>
    </section>
  </div>
</template>
