<script setup lang="ts">
/**
 * Rincian satu P5M. Masukan berjenis bahaya dapat diteruskan menjadi
 * Hazard Report: tautannya membuka formulir Hazard Report dengan uraian
 * terisi, dan pelapor tetap melengkapi lokasi dan risikonya sendiri.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Masukan {
  id: number; uraian: string; jenis: string; labelJenis: string;
  tindakLanjut: { status: string; target: string | null } | null; urlHazard: string | null;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  p: {
    kode: string; tanggal: string; shift: string | null; regu: string | null; lokasi: string | null; topik: string;
    catatan: string | null; hadir: number; dariRegu: number | null; pemimpin: string | null;
  };
  peserta: Array<{ nama: string; hadir: boolean }>;
  masukan: Masukan[];
  bolehHapus: boolean;
  tautan: { daftar: string; hapus: string; baru: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();

async function hapus() {
  if (!(await tanya({ judul: 'Hapus P5M ini?', pesan: `${props.p.kode} beserta daftar hadir dan masukannya akan dihapus.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(props.tautan.hapus);
}

const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
</script>

<template>
  <Head :title="judul" />
  <Dialog v-bind="dialog" @batal="tutupDialog" @lanjut="lanjut" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <Link :href="tautan.daftar" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke riwayat P5M</Link>
      <div class="flex flex-wrap gap-2">
        <button v-if="bolehHapus" type="button" class="rounded-xl border border-red-200 px-4 py-2.5 text-[12.5px] font-bold text-red-600 hover:bg-red-50" @click="hapus">Hapus</button>
        <Link :href="tautan.baru" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold">+ Catat P5M lagi</Link>
      </div>
    </div>

    <section :class="kartu">
      <div class="text-[13.5px] font-bold text-cam-ink">{{ p.topik }}</div>
      <div class="text-[12px] text-stone-500 mt-1">
        {{ p.tanggal }}<template v-if="p.shift"> · {{ p.shift }}</template><template v-if="p.lokasi"> · {{ p.lokasi }}</template>
        · dipimpin {{ p.pemimpin ?? '—' }} · {{ p.hadir }}<template v-if="p.dariRegu"> dari {{ p.dariRegu }}</template> hadir
      </div>
      <p v-if="p.catatan" class="text-[12.5px] text-stone-600 mt-2 whitespace-pre-line">{{ p.catatan }}</p>
    </section>

    <section :class="kartu">
      <h2 class="text-[13.5px] font-bold text-cam-ink mb-3">Masukan pekerja</h2>
      <ul v-if="masukan.length" class="divide-y divide-stone-100">
        <li v-for="m in masukan" :key="m.id" class="py-2.5 flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0 flex-1">
            <span :class="chip" class="bg-stone-100 text-stone-500">{{ m.labelJenis }}</span>
            <div class="text-[12.5px] text-cam-ink mt-1 whitespace-pre-line">{{ m.uraian }}</div>
            <div v-if="m.tindakLanjut" class="text-[11px] text-stone-400">Tindak lanjut {{ m.tindakLanjut.status }}<template v-if="m.tindakLanjut.target">, target {{ m.tindakLanjut.target }}</template></div>
          </div>
          <a v-if="m.urlHazard" :href="m.urlHazard" class="shrink-0 rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50">Jadikan Hazard Report</a>
        </li>
      </ul>
      <p v-else class="text-[12px] text-stone-400">Tidak ada masukan.</p>
    </section>

    <section v-if="peserta.length" :class="kartu">
      <h2 class="text-[13.5px] font-bold text-cam-ink mb-3">Peserta</h2>
      <ul class="grid gap-1 sm:grid-cols-2 text-[12.5px]">
        <li v-for="h in peserta" :key="h.nama" :class="h.hadir ? 'text-cam-ink' : 'text-stone-400 line-through'">{{ h.nama }}</li>
      </ul>
    </section>
  </div>
</template>
