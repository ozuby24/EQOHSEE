<script setup lang="ts">
/**
 * Tanggap Darurat — dasbor kesiapan.
 *
 * Empat angka menjawab empat pertanyaan yang ditanyakan inspektur dan
 * auditor: berapa sarana yang benar-benar siap hari ini, berapa latihan
 * program tahun ini yang sudah terlaksana, berapa evakuasi yang selesai
 * dalam target, dan berapa anggota tim yang sertifikatnya masih berlaku.
 * Di bawahnya daftar yang perlu dikerjakan, bukan daftar semua data.
 */
import { Head, Link } from '@inertiajs/vue3';

interface Ringkas {
  sarana: { siap: number; total: number };
  latihan: { terlaksana: number; program: number; tahun: number };
  evakuasi: { dalamTarget: number; terukur: number };
  anggota: { siap: number; total: number };
  tindakLanjut: number;
}
interface SaranaMasalah { kode: string; nama: string; lokasi: string | null; status: string; labelStatus: string; alasan: string; urlCek: string }
interface Latihan { id: number; kode: string; jenis: string; skenario: string; rencana: string | null; labelStatus: string; url: string }
interface Tl { id: number; judul: string; prioritas: string; target: string | null; terlambat: boolean }

const props = defineProps<{
  judul: string;
  subjudul: string;
  ringkas: Ringkas;
  sarana: SaranaMasalah[];
  belumDilatih: Array<{ kode: string; nama: string; tingkat: number; rentang: string }>;
  latihan: Latihan[];
  tindakLanjut: Tl[];
  tautan: { skenario: string; tim: string; sarana: string; latihan: string; kontak: string; ert: string };
}>();

const persen = (a: number, b: number) => (b > 0 ? Math.round((a / b) * 100) : 0);

const kpi = [
  { label: 'Sarana siap', nilai: `${props.ringkas.sarana.siap}/${props.ringkas.sarana.total}`, p: persen(props.ringkas.sarana.siap, props.ringkas.sarana.total) },
  { label: `Latihan ${props.ringkas.latihan.tahun} terlaksana`, nilai: `${props.ringkas.latihan.terlaksana}/${props.ringkas.latihan.program}`, p: persen(props.ringkas.latihan.terlaksana, props.ringkas.latihan.program) },
  { label: 'Evakuasi dalam target', nilai: `${props.ringkas.evakuasi.dalamTarget}/${props.ringkas.evakuasi.terukur}`, p: persen(props.ringkas.evakuasi.dalamTarget, props.ringkas.evakuasi.terukur) },
  { label: 'Anggota tim bersertifikat berlaku', nilai: `${props.ringkas.anggota.siap}/${props.ringkas.anggota.total}`, p: persen(props.ringkas.anggota.siap, props.ringkas.anggota.total) },
];

const menu = [
  { label: 'Skenario', ket: 'Potensi darurat dan prosedurnya', href: props.tautan.skenario },
  { label: 'Tim Tanggap Darurat', ket: 'Regu, anggota, sertifikat', href: props.tautan.tim },
  { label: 'Sarana', ket: 'APAR, hydrant, P3K, titik kumpul', href: props.tautan.sarana },
  { label: 'Program Latihan', ket: 'Rencana dan laporan latihan', href: props.tautan.latihan },
  { label: 'Kontak Darurat', ket: 'Rumah sakit, pemadam, instansi', href: props.tautan.kontak },
];

const warna = (p: number) => (p >= 90 ? '#16A34A' : p >= 70 ? '#D97706' : '#DC2626');
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
</script>

<template>
  <Head :title="judul" />

  <div class="space-y-5">
    <div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
      <div v-for="k in kpi" :key="k.label" class="bg-white rounded-2xl shadow-card border border-stone-100 p-4">
        <div class="stat stat-sm leading-none" :style="{ color: warna(k.p) }">{{ k.nilai }}</div>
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
          <h2 class="text-[13.5px] font-bold text-cam-ink">Sarana yang tidak siap</h2>
          <Link :href="tautan.sarana" class="text-[12px] font-bold text-cam-lime-deep hover:underline">Semua sarana</Link>
        </div>
        <ul v-if="sarana.length" class="divide-y divide-stone-100">
          <li v-for="s in sarana" :key="s.kode" class="py-2.5 flex items-start justify-between gap-3">
            <div class="min-w-0">
              <div class="text-[12.5px] font-bold text-cam-ink">{{ s.kode }} · {{ s.nama }}</div>
              <div class="text-[11px] text-stone-400">{{ s.alasan }}<template v-if="s.lokasi"> · {{ s.lokasi }}</template></div>
            </div>
            <Link :href="s.urlCek" class="shrink-0 rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50">Cek</Link>
          </li>
        </ul>
        <p v-else class="text-[12px] text-stone-400">Semua sarana siap.</p>
      </section>

      <section :class="kartu">
        <div class="flex items-center justify-between gap-3 mb-3">
          <h2 class="text-[13.5px] font-bold text-cam-ink">Latihan berikutnya</h2>
          <Link :href="tautan.latihan" class="text-[12px] font-bold text-cam-lime-deep hover:underline">Program latihan</Link>
        </div>
        <ul v-if="latihan.length" class="divide-y divide-stone-100">
          <li v-for="l in latihan" :key="l.id" class="py-2.5">
            <Link :href="l.url" class="block hover:underline">
              <div class="text-[12.5px] font-bold text-cam-ink">{{ l.rencana }} · {{ l.skenario }}</div>
              <div class="text-[11px] text-stone-400">{{ l.kode }} · {{ l.jenis }} · {{ l.labelStatus }}</div>
            </Link>
          </li>
        </ul>
        <p v-else class="text-[12px] text-stone-400">Belum ada latihan yang direncanakan.</p>

        <div v-if="belumDilatih.length" class="mt-4 rounded-xl bg-amber-50 border border-amber-200 p-3">
          <div class="text-[11.5px] font-bold text-amber-800 mb-1">Skenario tingkat 2 ke atas yang belum dilatih</div>
          <ul class="text-[11.5px] text-amber-900 space-y-0.5">
            <li v-for="b in belumDilatih" :key="b.kode">{{ b.kode }} · {{ b.nama }} (belum dilatih {{ b.rentang }})</li>
          </ul>
        </div>
      </section>
    </div>

    <section :class="kartu">
      <h2 class="text-[13.5px] font-bold text-cam-ink mb-3">Tindak lanjut terbuka ({{ ringkas.tindakLanjut }})</h2>
      <ul v-if="tindakLanjut.length" class="divide-y divide-stone-100">
        <li v-for="t in tindakLanjut" :key="t.id" class="py-2.5 flex items-start justify-between gap-3">
          <div class="text-[12.5px] text-cam-ink min-w-0">{{ t.judul }}</div>
          <div class="shrink-0 flex items-center gap-2">
            <span :class="chip" class="bg-stone-100 text-stone-500">{{ t.prioritas }}</span>
            <span class="text-[11px]" :class="t.terlambat ? 'text-red-600 font-bold' : 'text-stone-400'">{{ t.target ?? 'Tanpa target' }}</span>
          </div>
        </li>
      </ul>
      <p v-else class="text-[12px] text-stone-400">Tidak ada tindak lanjut terbuka dari modul ini.</p>
    </section>
  </div>
</template>
