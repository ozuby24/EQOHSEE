<script setup lang="ts">
/**
 * Penawaran lanjut personal sesudah uji coba (PASANG Update 33).
 *
 * Tampil hanya bila server mengirimnya (Konversi::penawaran): pemilik
 * workspace yang uji cobanya berakhir tanpa pembayaran, selama kuponnya
 * masih berlaku. Tombolnya membuka checkout dengan kode yang sudah
 * terpasang — satu langkah lebih sedikit menuju pembayaran.
 */
import { tanggal, type PenawaranLanjut } from '../anggota';

defineProps<{ penawaran: PenawaranLanjut; gelap?: boolean }>();
</script>

<template>
  <section class="rounded-2xl border px-5 py-4 flex flex-wrap items-center gap-x-6 gap-y-3"
           :class="gelap ? 'bg-white/10 border-white/15 text-white' : 'bg-amber-50 border-amber-200 text-amber-950'"
           aria-label="Penawaran untuk workspace Anda">
    <div class="min-w-0 flex-1">
      <p class="text-[10.5px] font-bold uppercase tracking-[0.18em]" :class="gelap ? 'text-cam-lime-light' : 'text-amber-700'">
        Khusus workspace Anda · {{ penawaran.sisaHari }} hari lagi
      </p>
      <p class="mt-1 text-[14px] font-bold leading-snug">
        Lanjutkan berlangganan hemat {{ penawaran.label }} untuk pembayaran pertama
      </p>
      <p class="mt-0.5 text-[12px]" :class="gelap ? 'text-white/70' : 'text-amber-900/80'">
        Kode <code class="font-mono font-bold">{{ penawaran.kode }}</code> terpasang otomatis di checkout ·
        berlaku sampai {{ tanggal(penawaran.berakhir) }} · paket apa pun, bulanan atau tahunan.
      </p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a :href="penawaran.tautan" class="rounded-xl bg-cam-lime-deep px-4 py-2.5 text-[12px] font-bold text-white hover:brightness-95 transition">
        Lanjutkan {{ penawaran.paket }}
      </a>
      <a :href="penawaran.tautanGold" class="rounded-xl border px-4 py-2.5 text-[12px] font-bold transition"
         :class="gelap ? 'border-white/30 text-white hover:bg-white/10' : 'border-amber-300 text-amber-900 hover:bg-amber-100'">
        Naik ke Gold
      </a>
    </div>
  </section>
</template>
