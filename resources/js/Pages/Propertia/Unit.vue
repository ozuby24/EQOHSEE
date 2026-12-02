<script setup lang="ts">
/*
  Progres & biaya per unit PROPERTIA.

  Satu baris per kavling yang sudah bergerak (dibooking, terjual, atau
  mulai dibangun): tahap dan persen berbobot, realisasi biaya terhadap
  anggaran bangun, dan material yang dipakai melebihi standar — tiga
  hal yang ditanyakan project manager tiap pekan.
*/
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import Lencana from '../../Components/Aplikasi/Lencana.vue';
import { n, rp, tgl } from '../../energi';

const props = propHalaman();
const app = computed(() => props.aplikasi);
const saring = ref<'semua' | 'terlambat' | 'lebih' | 'boros'>('semua');
const cari = ref('');

const unit = computed(() => (props.unit ?? []).filter((u: any) =>
  (saring.value === 'semua' || (saring.value === 'terlambat' && u.terlambat) || (saring.value === 'lebih' && u.anggaran > 0 && u.selisih < 0) || (saring.value === 'boros' && u.boros.length))
  && (!cari.value || `${u.kode} ${u.customer ?? ''} ${u.tipe ?? ''}`.toLowerCase().includes(cari.value.toLowerCase()))));
const jumlah = computed(() => ({
  terlambat: (props.unit ?? []).filter((u: any) => u.terlambat).length,
  lebih: (props.unit ?? []).filter((u: any) => u.anggaran > 0 && u.selisih < 0).length,
  boros: (props.unit ?? []).filter((u: any) => u.boros.length).length,
}));
const tahap = computed(() => Object.entries(props.tahap ?? {}) as [string, number][]);
const buka = ref<string | null>(null);
</script>

<template>
  <Head title="Progres & Biaya per Unit · PROPERTIA" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Konstruksi" aktif="_unit" :tambahan="props.halaman?.Konstruksi ?? []" />
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <Kartu :judul="props.judul" :ket="props.subjudul" ikon="hard-hat" warna="biru" rapat>
      <template #aksi>
        <div class="flex flex-wrap items-center gap-2">
          <input v-model="cari" type="search" class="un-i" placeholder="Cari kavling, customer, tipe" aria-label="Cari unit">
        </div>
      </template>
      <div class="px-5 pb-3 flex flex-wrap gap-2" role="group" aria-label="Saring unit">
        <button type="button" class="un-chip" :class="{ aktif: saring === 'semua' }" @click="saring = 'semua'">Semua <b>{{ (props.unit ?? []).length }}</b></button>
        <button type="button" class="un-chip" :class="{ aktif: saring === 'terlambat' }" @click="saring = 'terlambat'">Terlambat <b>{{ jumlah.terlambat }}</b></button>
        <button type="button" class="un-chip" :class="{ aktif: saring === 'lebih' }" @click="saring = 'lebih'">Melebihi anggaran <b>{{ jumlah.lebih }}</b></button>
        <button type="button" class="un-chip" :class="{ aktif: saring === 'boros' }" @click="saring = 'boros'">Material boros <b>{{ jumlah.boros }}</b></button>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-[12.5px] un-tabel">
          <thead>
            <tr><th>Kavling</th><th>Status</th><th>Tahap</th><th class="min-w-[160px]">Progres</th><th class="text-right">Anggaran</th><th class="text-right">Realisasi</th><th class="text-right">Selisih</th><th>Material</th></tr>
          </thead>
          <tbody class="divide-y divide-stone-100">
            <template v-for="u in unit" :key="u.id">
              <tr>
                <td><p class="font-bold text-cam-ink">{{ u.kode }}</p><p class="text-[11px] text-stone-500">{{ [u.tipe, u.customer].filter(Boolean).join(' · ') || u.proyek }}</p></td>
                <td><Lencana :nilai="u.status" :nada="app.lencana" /></td>
                <td>{{ u.tahap }}<p v-if="u.target" class="text-[11px]" :class="u.terlambat ? 'text-red-700 font-bold' : 'text-stone-500'">target {{ tgl(u.target) }}</p></td>
                <td><div class="un-bar"><em :style="{ width: u.progres + '%' }" :class="{ siap: u.progres >= 100 }" /></div><span class="text-[11px] num font-bold">{{ u.progres }}%</span></td>
                <td class="text-right num">{{ u.anggaran ? rp(u.anggaran) : '—' }}</td>
                <td class="text-right num">{{ u.realisasi ? rp(u.realisasi) : 'Rp 0' }}</td>
                <td class="text-right num font-bold" :class="u.anggaran && u.selisih < 0 ? 'text-red-700' : 'text-emerald-700'">{{ u.anggaran ? rp(u.selisih) : '—' }}</td>
                <td>
                  <button v-if="u.boros.length" type="button" class="un-boros" :aria-expanded="buka === u.kode" @click="buka = buka === u.kode ? null : u.kode">{{ u.boros.length }} boros</button>
                  <span v-else class="text-stone-400">wajar</span>
                </td>
              </tr>
              <tr v-if="buka === u.kode" class="un-rinci">
                <td colspan="8">
                  <ul class="flex flex-wrap gap-2">
                    <li v-for="b in u.boros" :key="b.material" class="un-pil">{{ b.material }}: {{ n(b.dipakai, 2) }} {{ b.satuan }} dari standar {{ n(b.standar, 2) }} (<b>+{{ n(b.lebih, 1) }}%</b>)</li>
                  </ul>
                </td>
              </tr>
            </template>
            <tr v-if="!unit.length"><td colspan="8" class="px-5 py-8 text-center text-stone-400">Tidak ada unit pada saringan ini.</td></tr>
          </tbody>
        </table>
      </div>
      <p class="px-5 py-3 text-[11px] text-stone-500">Bobot tahap: <span v-for="([t, b], i) in tahap" :key="t">{{ t }} {{ b }}%{{ i < tahap.length - 1 ? ' · ' : '' }}</span></p>
    </Kartu>
  </div>
</template>

<style scoped>
.un-i { border-radius: 10px; border: 1px solid #E7E5E4; font-size: 12.5px; padding: 6px 10px; background: #fff; min-width: 220px; }
.un-chip { padding: 5px 12px; border-radius: 999px; border: 1px solid #E7E5E4; background: #fff; font-size: 12px; font-weight: 600; color: #44403C; }
.un-chip b { margin-left: 4px; }
.un-chip.aktif { border-color: #0466C8; background: #EAF3FE; color: #031D40; }
.un-tabel thead th { text-align: left; font-size: 11px; font-weight: 700; color: #78716C; padding: 8px 10px; background: #FAFAF9; white-space: nowrap; }
.un-tabel thead th.text-right { text-align: right; }
.un-tabel td { padding: 9px 10px; vertical-align: top; }
.un-tabel th:first-child, .un-tabel td:first-child { padding-left: 20px; }
.un-bar { height: 8px; border-radius: 99px; background: #EEF2F7; overflow: hidden; margin: 4px 0 2px; }
.un-bar em { display: block; height: 100%; background: #0484FC; }
.un-bar em.siap { background: #12BD76; }
.un-boros { font-size: 11px; font-weight: 800; padding: 2px 9px; border-radius: 999px; background: #FDECEC; color: #991B1B; }
.un-rinci td { background: #FFF8F8; }
.un-pil { font-size: 11.5px; padding: 3px 10px; border-radius: 999px; background: #fff; border: 1px solid #F8C9C9; color: #7F1D1D; }
:root[data-tema="gelap"] .un-i, :root[data-tema="gelap"] .un-chip { background: #20272B; border-color: #2E373C; color: #D5DDE1; }
:root[data-tema="gelap"] .un-tabel thead th { background: #20272B; color: #93A1A8; }
:root[data-tema="gelap"] .un-bar { background: #2A3034; }
:root[data-tema="gelap"] .un-rinci td { background: #2A1D1D; }
:root[data-tema="gelap"] .un-pil { background: #20272B; color: #F5A9A9; border-color: #5A2D2D; }
</style>
