<script setup lang="ts">
/**
 * Gerbang pembayaran SIMULASI (PASANG Update 35) — pengganti halaman QRIS
 * hosted Midtrans/Xendit untuk menguji alur otomatis tanpa uang.
 *
 * QRIS dinamis bernominal tepat; status diperiksa ulang tiap 3 detik dan
 * berubah HANYA oleh notifikasi bertanda tangan (ProsesBayar) — sama
 * dengan gateway sungguhan. Begitu lunas, tombolnya membuka aplikasi:
 * akses langganan sudah aktif saat itu juga.
 */
import { Head, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import QRCode from 'qrcode';
import PublicLayout from '../../Layouts/PublicLayout.vue';
import { propHalaman } from '../../halaman';
import { rupiah } from '../../anggota';

defineOptions({ layout: PublicLayout });

const props = propHalaman<{
  nomor: string; total: number; ref: string; status: string; statusLabel: string;
  kedaluwarsa: string | null; membership: boolean;
  qris: { payload: string; merchant: string | null; contoh: boolean };
  simulator: string | null;
  tautan: { tagihan: string; aplikasi: string; langganan: string };
}>();

const lunas = computed(() => props.status === 'lunas');
const kanvas = ref<HTMLCanvasElement | null>(null);
const sibuk = ref<string | null>(null);
const hitungMundur = ref(5);

let pewaktu: ReturnType<typeof setInterval> | null = null;
let ulang = 0;
let pindah: ReturnType<typeof setInterval> | null = null;

function mulaiPindah() {
  if (pindah || !props.membership) return;
  pindah = setInterval(() => {
    if (--hitungMundur.value <= 0) {
      if (pindah) clearInterval(pindah);
      window.location.href = props.tautan.aplikasi;
    }
  }, 1000);
}

onMounted(async () => {
  if (kanvas.value) {
    await QRCode.toCanvas(kanvas.value, props.qris.payload, { errorCorrectionLevel: 'M', margin: 1, width: 232 });
  }
  if (lunas.value) { mulaiPindah(); return; }
  pewaktu = setInterval(() => {
    if (lunas.value || ++ulang > 200) {
      if (pewaktu) clearInterval(pewaktu);
      if (lunas.value) mulaiPindah();
      return;
    }
    router.reload({ only: ['status', 'statusLabel'] });
  }, 3000);
});

onBeforeUnmount(() => {
  if (pewaktu) clearInterval(pewaktu);
  if (pindah) clearInterval(pindah);
});

function simulasikan(status: 'lunas' | 'gagal' | 'kedaluwarsa') {
  if (!props.simulator) return;
  sibuk.value = status;
  router.post(props.simulator, { status }, {
    preserveScroll: true,
    onFinish: () => { sibuk.value = null; },
    onSuccess: () => { if (status === 'lunas') mulaiPindah(); },
  });
}
</script>

<template>
  <Head :title="`Bayar ${props.nomor ?? ''} — simulasi`" />

  <div class="max-w-[760px] mx-auto py-8 px-4 space-y-4">
    <p class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-2.5 text-[12px] font-semibold text-amber-900">
      MODE UJI — gerbang pembayaran simulasi. Tidak ada uang yang berpindah; alur pelunasannya sama dengan Midtrans/Xendit.
    </p>

    <div class="grid gap-4" :class="props.simulator ? 'md:grid-cols-[1.15fr_1fr]' : ''">
      <!-- ══ Halaman QRIS gateway ══ -->
      <section class="rounded-2xl bg-white border border-stone-100 shadow-card p-6 text-center">
        <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-stone-500">QRIS · {{ props.nomor }}</p>
        <p class="mt-1 num text-[26px] font-extrabold text-cam-ink">{{ rupiah(props.total) }}</p>

        <template v-if="!lunas">
          <canvas ref="kanvas" class="mx-auto mt-4 rounded-xl border border-stone-200" width="232" height="232"
                  role="img" :aria-label="`Kode QRIS bernominal ${rupiah(props.total)}`"></canvas>
          <p class="text-[11.5px] text-stone-500 mt-2">
            {{ props.qris.contoh ? 'QRIS contoh (kode merchant belum diatur) — memuat ref & nominal tagihan.' : `QRIS dinamis ${props.qris.merchant ?? ''} — nominal terkunci.` }}
          </p>
          <div class="mt-4 inline-flex items-center gap-2 rounded-full bg-sky-50 border border-sky-200 px-3 py-1 text-[12px] font-semibold text-sky-800" role="status">
            <span class="w-2 h-2 rounded-full bg-sky-500 animate-pulse" aria-hidden="true"></span>
            {{ props.statusLabel }} — halaman ini memperbarui sendiri
          </div>
          <p class="text-[11px] text-stone-400 mt-3 num">Ref gateway {{ props.ref }}</p>
        </template>

        <template v-else>
          <div class="mx-auto mt-5 w-16 h-16 rounded-full bg-emerald-50 grid place-items-center text-emerald-600">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" /></svg>
          </div>
          <h1 class="text-[20px] font-extrabold text-cam-ink mt-4">Pembayaran diterima otomatis</h1>
          <p class="text-[13px] text-stone-600 mt-2">
            Tagihan <span class="num font-semibold">{{ props.nomor }}</span> lunas lewat notifikasi QRIS.
            <template v-if="props.membership"> Langganan aktif — membuka aplikasi dalam {{ hitungMundur }} detik.</template>
          </p>
          <div class="mt-5 flex flex-wrap justify-center gap-2">
            <a :href="props.tautan.aplikasi" class="rounded-xl bg-cam-lime px-5 py-2.5 text-[13px] font-bold text-white hover:bg-cam-lime-dark">Masuk ke aplikasi</a>
            <a :href="props.tautan.langganan" class="rounded-xl border border-stone-200 px-5 py-2.5 text-[13px] font-bold text-cam-ink hover:bg-stone-50">Lihat langganan</a>
          </div>
        </template>
      </section>

      <!-- ══ Simulator (admin & penguji) ══ -->
      <section v-if="props.simulator && !lunas" class="rounded-2xl bg-cam-black text-white p-5">
        <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-cam-lime-light">Simulator gateway</p>
        <h2 class="text-[16px] font-extrabold mt-1">Kirim notifikasi QRIS</h2>
        <p class="text-[12px] text-white/70 mt-1.5 leading-relaxed">
          Meniru notifikasi yang dikirim Midtrans/Xendit ke EQOHSEE sesudah pelanggan memindai QRIS — bertanda tangan,
          nominal dicocokkan, lalu tagihan lunas dan langganan aktif seketika.
        </p>
        <div class="mt-4 space-y-2">
          <button type="button" class="w-full rounded-xl bg-cam-lime px-4 py-2.5 text-[13px] font-bold text-white hover:bg-cam-lime-dark disabled:opacity-50"
                  :disabled="!!sibuk" @click="simulasikan('lunas')">
            {{ sibuk === 'lunas' ? 'Mengirim…' : 'QRIS dibayar — lunas' }}
          </button>
          <div class="grid grid-cols-2 gap-2">
            <button type="button" class="rounded-xl border border-white/25 px-3 py-2 text-[12px] font-bold hover:bg-white/10 disabled:opacity-50"
                    :disabled="!!sibuk" @click="simulasikan('gagal')">Gagal</button>
            <button type="button" class="rounded-xl border border-white/25 px-3 py-2 text-[12px] font-bold hover:bg-white/10 disabled:opacity-50"
                    :disabled="!!sibuk" @click="simulasikan('kedaluwarsa')">Kedaluwarsa</button>
          </div>
        </div>
        <p class="text-[11px] text-white/55 mt-3">Pembayaran simulasi tidak dihitung sebagai pendapatan.</p>
      </section>
    </div>

    <p class="text-center">
      <a :href="props.tautan.tagihan" class="text-[12.5px] font-semibold text-cam-lime-deep hover:underline">← Kembali ke halaman tagihan</a>
    </p>
  </div>
</template>
