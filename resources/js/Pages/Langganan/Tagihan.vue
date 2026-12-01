<script setup lang="ts">
/**
 * Tagihan milik akun/workspace ini (PASANG Update 34) — Dashboard →
 * Akun & langganan → Tagihan.
 *
 * Pengganti daftar tagihan penjual di /pembelian yang dulu terbuka bagi
 * semua akun Cloud. Yang tampil di sini hanya tagihan workspace sendiri
 * dan tagihan yang dipesan akun ini — server yang menyaringnya
 * (LanggananController::tagihan), bukan layar.
 */
import { Head } from '@inertiajs/vue3';
import { rupiah, tanggal, WARNA_STATUS } from '../../anggota';
import { propHalaman } from '../../halaman';

interface Baris {
  nomor: string; jenis: string; butir: string; total: number;
  status: string; statusLabel: string; tanggal: string | null;
  periode: string | null; tenggat: string | null;
  bayar: string | null; faktur: string;
}

interface Data {
  workspace: boolean;
  ringkas: { belum: { jumlah: number; nilai: number }; lunas: { jumlah: number; nilai: number } };
  tagihan: Baris[];
  tautan: { langganan: string; harga: string };
}

const props = propHalaman<Data>();
</script>

<template>
  <Head title="Tagihan" />

  <div class="space-y-5">
    <div class="grid gap-4 sm:grid-cols-2">
      <section class="rounded-2xl border px-5 py-4"
               :class="props.ringkas.belum.jumlah ? 'bg-amber-50 border-amber-200' : 'bg-white border-stone-100 shadow-card'">
        <p class="text-[10.5px] font-bold uppercase tracking-[0.16em]"
           :class="props.ringkas.belum.jumlah ? 'text-amber-700' : 'text-stone-500'">Belum dibayar</p>
        <p class="mt-1 num text-[22px] font-extrabold text-cam-ink">{{ rupiah(props.ringkas.belum.nilai) }}</p>
        <p class="text-[12px] text-stone-600">
          {{ props.ringkas.belum.jumlah ? `${props.ringkas.belum.jumlah} tagihan menunggu pembayaran` : 'Tidak ada tagihan yang menunggu' }}
        </p>
      </section>
      <section class="rounded-2xl bg-white border border-stone-100 shadow-card px-5 py-4">
        <p class="text-[10.5px] font-bold uppercase tracking-[0.16em] text-stone-500">Sudah dibayar</p>
        <p class="mt-1 num text-[22px] font-extrabold text-cam-ink">{{ rupiah(props.ringkas.lunas.nilai) }}</p>
        <p class="text-[12px] text-stone-600">{{ props.ringkas.lunas.jumlah }} tagihan lunas</p>
      </section>
    </div>

    <section class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
      <header class="px-5 py-3.5 border-b border-stone-100 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-[13.5px] font-bold text-cam-ink">
          Tagihan {{ props.workspace ? 'workspace' : 'akun' }} Anda
          <span class="ml-1 font-semibold text-stone-400">{{ props.tagihan.length }}</span>
        </h3>
        <a :href="props.tautan.langganan" class="text-[12px] font-semibold text-cam-lime-deep hover:underline">Kelola langganan →</a>
      </header>

      <div v-if="props.tagihan.length" class="overflow-x-auto">
        <table class="w-full min-w-[640px] text-[12.5px]">
          <thead class="bg-stone-50 text-[10.5px] uppercase tracking-[0.12em] text-stone-500">
            <tr>
              <th class="px-5 py-2.5 text-left font-bold">Nomor</th>
              <th class="px-3 py-2.5 text-left font-bold">Rincian</th>
              <th class="px-3 py-2.5 text-right font-bold">Total</th>
              <th class="px-3 py-2.5 text-left font-bold">Keadaan</th>
              <th class="px-5 py-2.5 text-right font-bold"><span class="sr-only">Tindakan</span></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-100">
            <tr v-for="t in props.tagihan" :key="t.nomor">
              <td class="px-5 py-2.5 align-top">
                <span class="num font-semibold text-cam-ink">{{ t.nomor }}</span>
                <span class="block text-[11px] text-stone-500">{{ tanggal(t.tanggal) }}</span>
              </td>
              <td class="px-3 py-2.5 align-top">
                <span class="font-semibold text-cam-ink">{{ t.jenis }}</span>
                <span v-if="t.butir" class="block text-[11px] text-stone-500">{{ t.butir }}</span>
                <span v-if="t.periode" class="block text-[11px] text-stone-500">Periode {{ t.periode }}</span>
              </td>
              <td class="px-3 py-2.5 align-top text-right num font-semibold text-cam-ink whitespace-nowrap">{{ rupiah(t.total) }}</td>
              <td class="px-3 py-2.5 align-top">
                <span class="rounded-full border px-2 py-0.5 text-[10.5px] font-bold whitespace-nowrap" :class="WARNA_STATUS[t.status]">{{ t.statusLabel }}</span>
                <span v-if="t.tenggat" class="block mt-1 text-[11px] text-stone-500">Bayar sebelum {{ tanggal(t.tenggat) }}</span>
              </td>
              <td class="px-5 py-2.5 align-top text-right whitespace-nowrap">
                <a v-if="t.bayar" :href="t.bayar" class="font-bold text-cam-orange hover:underline">Bayar</a>
                <a :href="t.faktur" target="_blank" rel="noopener"
                   class="ml-3 font-semibold text-stone-500 hover:text-cam-ink hover:underline">{{ t.status === 'lunas' ? 'Kwitansi' : 'Faktur' }}</a>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-else class="px-5 py-6 text-[12.5px] text-stone-500">
        Belum ada tagihan. Pilih paket di <a :href="props.tautan.harga" class="font-semibold text-cam-lime-deep hover:underline">Paket &amp; harga</a>
        — tagihannya akan tampil di sini.
      </div>
    </section>
  </div>
</template>
