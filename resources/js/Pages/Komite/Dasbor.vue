<script setup lang="ts">
/**
 * Komite KP & P5M — dasbor partisipasi.
 *
 * Empat angka: rapat terlaksana dari yang sudah jatuh tempo, P5M bulan
 * ini, masukan pekerja bulan ini, dan tindak lanjut yang terlambat.
 * Di bawahnya kepatuhan P5M per regu, rapat berikutnya, dan keputusan
 * yang masih terbuka.
 */
import { Head, Link } from '@inertiajs/vue3';

interface Ringkas {
  rapat: { terlaksana: number; jatuhTempo: number; program: number; tahun: number };
  p5m: { jumlah: number; hadir: number };
  masukan: number;
  tindakLanjut: { terbuka: number; terlambat: number };
  anggota: number;
}
interface Regu { id: number; nama: string; hariKerja: number; hariP5m: number; persen: number | null }
interface Rapat { id: number; kode: string; jenis: string; rencana: string; labelStatus: string; terlambat: boolean; url: string }
interface Tl { id: number; judul: string; pj: string | null; kategori: string | null; target: string | null; terlambat: boolean }
interface Bahaya { id: number; uraian: string; regu: string | null; tanggal: string | null; url: string | null }

const props = defineProps<{
  judul: string;
  subjudul: string;
  ringkas: Ringkas;
  regu: Regu[];
  rapat: Rapat[];
  tindakLanjut: Tl[];
  bahaya: Bahaya[];
  tautan: { anggota: string; rapat: string; p5m: string; p5mBaru: string; topik: string; cetak: string };
}>();

const kpi = [
  { label: `Rapat ${props.ringkas.rapat.tahun} terlaksana dari yang jatuh tempo`, nilai: `${props.ringkas.rapat.terlaksana}/${props.ringkas.rapat.jatuhTempo}` },
  { label: 'P5M bulan ini', nilai: String(props.ringkas.p5m.jumlah) },
  { label: 'Masukan pekerja bulan ini', nilai: String(props.ringkas.masukan) },
  { label: 'Tindak lanjut terlambat', nilai: `${props.ringkas.tindakLanjut.terlambat}/${props.ringkas.tindakLanjut.terbuka}` },
];

const menu = [
  { label: 'Catat P5M', ket: 'Isi sebelum shift', href: props.tautan.p5mBaru },
  { label: 'Program Rapat', ket: 'Jadwal dan notulen', href: props.tautan.rapat },
  { label: 'Susunan Komite', ket: `${props.ringkas.anggota} anggota aktif`, href: props.tautan.anggota },
  { label: 'Riwayat P5M', ket: 'Rekap per regu', href: props.tautan.p5m },
  { label: 'Pustaka Topik', ket: 'Bahan P5M', href: props.tautan.topik },
];

const warna = (p: number | null) => (p === null ? '#9AA3AE' : p >= 90 ? '#16A34A' : p >= 70 ? '#D97706' : '#DC2626');
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
</script>

<template>
  <Head :title="judul" />

  <div class="space-y-5">
    <div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
      <div v-for="k in kpi" :key="k.label" class="bg-white rounded-2xl shadow-card border border-stone-100 p-4">
        <div class="stat stat-sm leading-none text-cam-ink">{{ k.nilai }}</div>
        <div class="text-[11px] text-stone-400 mt-1.5 leading-snug">{{ k.label }}</div>
      </div>
    </div>

    <div class="grid gap-3 grid-cols-2 lg:grid-cols-5">
      <Link v-for="m in menu" :key="m.label" :href="m.href"
            class="block bg-white rounded-2xl shadow-card border border-stone-100 p-4 hover:border-cam-lime/40 transition">
        <div class="text-[13px] font-bold text-cam-ink">{{ m.label }}</div>
        <div class="text-[11px] text-stone-400 mt-0.5 leading-snug">{{ m.ket }}</div>
      </Link>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
      <section :class="kartu">
        <div class="flex items-center justify-between gap-3 mb-3">
          <h2 class="text-[13.5px] font-bold text-cam-ink">Kepatuhan P5M per regu bulan ini</h2>
          <Link :href="tautan.p5m" class="text-[12px] font-bold text-cam-lime-deep hover:underline">Rincian</Link>
        </div>
        <ul v-if="regu.length" class="space-y-2.5">
          <li v-for="r in regu" :key="r.id">
            <div class="flex items-center justify-between gap-3 text-[12px]">
              <span class="font-bold text-cam-ink">{{ r.nama }}</span>
              <span class="text-stone-500">{{ r.hariP5m }}/{{ r.hariKerja }} hari kerja<template v-if="r.persen !== null"> · {{ r.persen }}%</template></span>
            </div>
            <div class="h-1.5 rounded-full bg-stone-100 mt-1 overflow-hidden">
              <div class="h-full rounded-full" :style="{ width: (r.persen ?? 0) + '%', background: warna(r.persen) }" />
            </div>
          </li>
        </ul>
        <p v-else class="text-[12px] text-stone-400">Belum ada regu aktif di HRIS. P5M tetap dapat dicatat dengan nama regu manual.</p>
      </section>

      <section :class="kartu">
        <div class="flex items-center justify-between gap-3 mb-3">
          <h2 class="text-[13.5px] font-bold text-cam-ink">Rapat berikutnya</h2>
          <Link :href="tautan.rapat" class="text-[12px] font-bold text-cam-lime-deep hover:underline">Program rapat</Link>
        </div>
        <ul v-if="rapat.length" class="divide-y divide-stone-100">
          <li v-for="r in rapat" :key="r.id" class="py-2.5">
            <Link :href="r.url" class="block hover:underline">
              <div class="text-[12.5px] font-bold text-cam-ink">{{ r.rencana }} · {{ r.jenis }}</div>
              <div class="text-[11px]" :class="r.terlambat ? 'text-red-600 font-bold' : 'text-stone-400'">
                {{ r.kode }} · {{ r.labelStatus }}<template v-if="r.terlambat"> · lewat jadwal</template>
              </div>
            </Link>
          </li>
        </ul>
        <p v-else class="text-[12px] text-stone-400">Belum ada rapat terjadwal. Buat program rapat setahun di Program Rapat.</p>
      </section>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
      <section :class="kartu">
        <h2 class="text-[13.5px] font-bold text-cam-ink mb-3">Tindak lanjut terbuka ({{ ringkas.tindakLanjut.terbuka }})</h2>
        <ul v-if="tindakLanjut.length" class="divide-y divide-stone-100">
          <li v-for="t in tindakLanjut" :key="t.id" class="py-2.5 flex items-start justify-between gap-3">
            <div class="min-w-0">
              <div class="text-[12.5px] text-cam-ink">{{ t.judul }}</div>
              <div class="text-[11px] text-stone-400">{{ t.kategori }}<template v-if="t.pj"> · {{ t.pj }}</template></div>
            </div>
            <span class="shrink-0 text-[11px]" :class="t.terlambat ? 'text-red-600 font-bold' : 'text-stone-400'">{{ t.target ?? 'Tanpa target' }}</span>
          </li>
        </ul>
        <p v-else class="text-[12px] text-stone-400">Tidak ada tindak lanjut terbuka dari modul ini.</p>
      </section>

      <section :class="kartu">
        <h2 class="text-[13.5px] font-bold text-cam-ink mb-3">Bahaya terbaru dari P5M</h2>
        <ul v-if="bahaya.length" class="divide-y divide-stone-100">
          <li v-for="b in bahaya" :key="b.id" class="py-2.5">
            <component :is="b.url ? Link : 'div'" :href="b.url ?? undefined" class="block hover:underline">
              <div class="text-[12.5px] text-cam-ink">{{ b.uraian }}</div>
              <div class="text-[11px] text-stone-400">{{ b.tanggal }}<template v-if="b.regu"> · {{ b.regu }}</template></div>
            </component>
          </li>
        </ul>
        <p v-else class="text-[12px] text-stone-400">Belum ada bahaya yang disampaikan di P5M.</p>
      </section>
    </div>
  </div>
</template>
