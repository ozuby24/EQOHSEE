<script setup lang="ts">
/** Register sarana tanggap darurat beserta status efektifnya pada tanggal cetak. */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

const props = defineProps<{
  dok?: Record<string, any> | null;
  sarana: Array<{ kode: string; jenis: string; nama: string; lokasi: string | null; cek: string | null; kedaluwarsa: string | null; status: string; siap: boolean; alasan: string | null }>;
  dicetak: string;
  kembali?: string;
}>();
</script>

<template>
  <Head title="Register Sarana Tanggap Darurat" />
  <PrintShell title="Register Sarana Tanggap Darurat" :kembali="props.kembali" :mendatar="true">
    <section class="lembar bg-white p-5 print:p-0 text-[11px]">
      <KopCetak :dok="props.dok" />
      <p class="mb-2">Status per {{ props.dicetak }}.</p>
      <table class="eq-reg-tabel">
        <thead>
          <tr><th class="w-8">No</th><th>Kode</th><th>Jenis</th><th>Nama</th><th>Lokasi</th><th>Cek terakhir</th><th>Kedaluwarsa</th><th>Status</th><th>Keterangan</th></tr>
        </thead>
        <tbody>
          <tr v-for="(s, i) in props.sarana" :key="s.kode">
            <td>{{ i + 1 }}</td><td>{{ s.kode }}</td><td>{{ s.jenis }}</td><td>{{ s.nama }}</td><td>{{ s.lokasi || '—' }}</td>
            <td>{{ s.cek || 'Belum pernah' }}</td><td>{{ s.kedaluwarsa || '—' }}</td>
            <td :class="s.siap ? '' : 'font-bold'">{{ s.status }}</td><td>{{ s.alasan || '—' }}</td>
          </tr>
          <tr v-if="!props.sarana.length"><td colspan="9">Belum ada sarana tercatat.</td></tr>
        </tbody>
      </table>
    </section>
  </PrintShell>
</template>
