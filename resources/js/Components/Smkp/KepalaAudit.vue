<script setup lang="ts">
/*
 * Kepala halaman audit SMKP (porting Aurorasys). Kop kerangka EQOHSEE
 * ditolak untuk rute smkp.* dengan `kop: false` (HandleInertiaRequests),
 * karena kepala inilah yang membawa judul, jejak, dan tombol aksinya.
 */
import { Link } from '@inertiajs/vue3';
import Ikon from './Ikon.vue';
import Kilat from './Kilat.vue';
import LogoPerusahaan from './LogoPerusahaan.vue';
import type { RingkasAudit } from '../../smkp/types';

defineProps<{ audit: RingkasAudit; aktif: string; bisaSunting?: boolean; jumlahTemuan?: number | null }>();

const tab = [
  { kunci: 'ringkasan', label: 'Ringkasan', url: (id: number) => `/smkp/${id}` },
  { kunci: 'tahap1', label: 'Tahap I', url: (id: number) => `/smkp/${id}/tahap-1` },
  { kunci: 'rencana', label: 'Rencana Audit', url: (id: number) => `/smkp/${id}/rencana` },
  { kunci: 'rapat', label: 'Rapat & Hadir', url: (id: number) => `/smkp/${id}/rapat` },
  { kunci: 'nilai', label: 'Penilaian', url: (id: number) => `/smkp/${id}/elemen/I` },
  { kunci: 'bukti', label: 'Bukti Audit', url: (id: number) => `/smkp/${id}/bukti` },
  { kunci: 'temuan', label: 'Temuan & CAR', url: (id: number) => `/smkp/${id}/temuan` },
  { kunci: 'kesesuaian', label: 'Kesesuaian & OFI', url: (id: number) => `/smkp/${id}/kesesuaian-ofi` },
  { kunci: 'formulir', label: 'Formulir', url: (id: number) => `/smkp/${id}/formulir` },
  { kunci: 'laporan', label: 'Laporan', url: (id: number) => `/smkp/${id}/laporan/isian` },
  { kunci: 'evaluasi', label: 'Evaluasi', url: (id: number) => `/smkp/${id}/evaluasi` },
];

/* Tampilan "lembar audit" (port DBEST #28, #29): kepala berpita gradasi
   biru dengan identitas audit sebagai sel berlabel dan jalur tahapan di
   tepi bawah; tab bergaya map berkas. Warna lain hanya untuk makna. */
const JALUR = [
  { no: 1, label: 'Tahap I' },
  { no: 2, label: 'Tahap II' },
  { no: 3, label: 'Pelaporan' },
];
</script>

<template>
  <div class="mb-5">
    <nav class="flex flex-wrap items-center gap-1 text-[12px] text-slate-400 mb-3" aria-label="Jejak">
      <Link href="/smkp" class="hover:text-brand-600">Audit SMKP</Link>
      <Ikon nama="chevron-right" class="w-3.5 h-3.5" />
      <span class="text-slate-500">{{ audit.judul }}</span>
    </nav>

    <header class="sk-kepala">
      <div class="flex flex-wrap items-start justify-between gap-4 px-4 pt-4 sm:px-6 sm:pt-5">
        <div class="flex items-start gap-4 min-w-0">
          <LogoPerusahaan :logo="audit.perusahaan.logo" :nama="audit.perusahaan.nama" ukuran="w-12 h-12 hidden sm:grid" />
          <div class="min-w-0">
            <p class="sk-kepala-label">Audit Internal SMKP Minerba</p>
            <div class="mt-0.5 flex flex-wrap items-center gap-2.5">
              <h1 class="text-[20px] sm:text-[22px] font-bold tracking-tight leading-tight [text-wrap:balance]">{{ audit.judul }}</h1>
              <span class="sk-kepala-status">{{ audit.labelStatus }}</span>
            </div>
          </div>
        </div>
        <div class="flex flex-wrap gap-2">
          <slot name="aksi" />
          <Link v-if="bisaSunting" :href="`/smkp/${audit.id}/ubah`" class="btn-garis btn-kecil py-2"><Ikon nama="pensil" class="w-4 h-4" /> Ubah</Link>
          <Link :href="`/smkp/${audit.id}/laporan`" class="btn-garis btn-kecil py-2"><Ikon nama="cetak" class="w-4 h-4" /> Laporan</Link>
        </div>
      </div>

      <dl class="sk-kepala-sel mt-4 grid grid-cols-2 lg:grid-cols-4 px-4 sm:px-6">
        <div><dt>Perusahaan</dt><dd>{{ audit.perusahaan.nama }}</dd></div>
        <div><dt>Periode</dt><dd>{{ audit.periode }}</dd></div>
        <div><dt>Lead Auditor</dt><dd>{{ audit.ketua || 'Belum ditetapkan' }}</dd></div>
        <div><dt>Tahap</dt><dd>{{ audit.labelTahap }}</dd></div>
      </dl>

      <ol class="sk-kepala-jalur flex flex-wrap items-center gap-1.5 px-4 py-3 sm:px-6" aria-label="Jalur tahapan audit">
        <li v-for="(j, i) in JALUR" :key="j.no" class="flex items-center gap-1.5">
          <span :class="j.no === audit.tahap ? 'sk-jalur-aktif' : j.no < audit.tahap ? 'sk-jalur-lewat' : 'sk-jalur-nanti'"
                :aria-current="j.no === audit.tahap ? 'step' : undefined">
            <Ikon v-if="j.no < audit.tahap" nama="centang" class="w-3 h-3" />{{ j.label }}
          </span>
          <span v-if="i < JALUR.length - 1" class="sk-jalur-sela" aria-hidden="true" />
        </li>
      </ol>
    </header>

    <div class="sk-tab mt-3 gulir-x scrollbar-tipis">
      <div class="flex gap-1 min-w-max">
        <Link v-for="t in tab" :key="t.kunci" :href="t.url(audit.id)" preserve-scroll
              class="sk-tab-item" :class="t.kunci === aktif ? 'sk-tab-aktif' : ''"
              :aria-current="t.kunci === aktif ? 'page' : undefined">
          {{ t.label }}<span v-if="t.kunci === 'temuan' && jumlahTemuan" class="ml-1 opacity-70">({{ jumlahTemuan }})</span>
        </Link>
      </div>
    </div>
    <Kilat />
  </div>
</template>
