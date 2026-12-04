<script setup lang="ts">
/*
  Rapor kinerja IUJP — satu skor bulanan per mitra.

  Skor = Σ bobot × komponen (0–100): jam kerja diajukan tepat waktu,
  CAPA selesai tepat waktu, MCU & kompetensi yang masih sah, dan
  realisasi program KP. Hijau ≥ 90, kuning 75–89,9, merah di bawahnya —
  atau merah apa pun skornya bila ada CAPA kritis yang lewat tenggat
  lebih dari tujuh hari. Urut dari skor terendah: yang perlu dibina
  lebih dulu terlihat lebih dulu.
*/
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Batang from '../../Grafik/Batang.vue';
import { n } from '../../energi';
import { namaBulan } from './bantu';
import './statistik.css';

const props = propHalaman();
const app = computed(() => props.aplikasi);
const rapor = computed<any[]>(() => props.rapor ?? []);
const bobot = computed<Record<string, number>>(() => props.bobot ?? {});

const KOMPONEN: { kunci: string; label: string }[] = [
  { kunci: 'manpower', label: 'Jam kerja tepat waktu' }, { kunci: 'capa', label: 'CAPA tepat waktu' },
  { kunci: 'mcu', label: 'MCU & kompetensi sah' }, { kunci: 'program', label: 'Program KP' },
];
const WARNA: Record<string, { label: string; kelas: string; keadaan: 'baik' | 'ingat' | 'gawat' }> = {
  hijau: { label: 'Hijau', kelas: 'st-hijau', keadaan: 'baik' }, kuning: { label: 'Kuning', kelas: 'st-emas', keadaan: 'ingat' },
  merah: { label: 'Merah', kelas: 'st-merah', keadaan: 'gawat' },
};

function gantiBulan(e: Event) {
  const v = (e.target as HTMLInputElement).value;
  if (!/^\d{4}-\d{2}$/.test(v)) return;
  const q = Object.fromEntries(new URLSearchParams(window.location.search));
  router.get(window.location.pathname, { ...q, bulan: v }, { preserveScroll: true });
}

const hitung = computed(() => ({
  hijau: rapor.value.filter(r => r.warna === 'hijau').length,
  kuning: rapor.value.filter(r => r.warna === 'kuning').length,
  merah: rapor.value.filter(r => r.warna === 'merah').length,
  rata: rapor.value.length ? rapor.value.reduce((s, r) => s + r.skor, 0) / rapor.value.length : null,
}));
const baris = computed(() => rapor.value.map(r => ({ label: r.nama, nilai: r.skor, keadaan: WARNA[r.warna]?.keadaan ?? 'netral' })));
const rincian = (r: any, k: string) => {
  const d = r.rincian ?? {};
  if (k === 'manpower') return `${d.hari_tepat}/${d.hari_wajib} hari`;
  if (k === 'capa') return d.capa_dinilai ? `${d.capa_tepat}/${d.capa_dinilai} tepat · ${d.capa_terbuka} terbuka` : `${d.capa_terbuka} terbuka · belum jatuh tempo`;
  if (k === 'mcu') return `MCU ${d.mcu_sah}/${d.mcu} · lisensi ${d.kompetensi_sah}/${d.kompetensi}`;
  return d.program_rencana ? `${d.program_realisasi}/${d.program_rencana} kegiatan` : 'tanpa rencana';
};
const nadaBatang = (v: number) => (v >= 90 ? '#16A34A' : v >= 75 ? '#D97706' : '#D92D20');
const cetak = () => window.print();
</script>

<template>
  <Head title="Rapor IUJP · OHSEC Statistik" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3 st-tanpa-cetak">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Compliance" aktif="_rapor" :tambahan="props.halaman?.Compliance ?? []" />
      <div class="flex flex-wrap items-end gap-3">
        <label class="st-label">Bulan<input type="month" class="st-isian kecil" :value="props.bulan" @change="gantiBulan"></label>
        <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
        <button type="button" class="eq-btn-lain inline-flex items-center gap-2" @click="cetak"><Ikon nama="printer" :ukuran="15" />Cetak</button>
      </div>
    </section>

    <section class="st-angka">
      <div><span>Mitra dinilai</span><b class="num">{{ rapor.length }}</b><small>{{ namaBulan(props.bulan) }}</small></div>
      <div><span>Hijau</span><b class="num text-green-700">{{ hitung.hijau }}</b><small>skor ≥ 90</small></div>
      <div><span>Kuning</span><b class="num text-amber-600">{{ hitung.kuning }}</b><small>skor 75 – 89,9</small></div>
      <div><span>Merah</span><b class="num text-red-700">{{ hitung.merah }}</b><small>&lt; 75 atau CAPA kritis lewat &gt; {{ props.capaKritisHari }} hari</small></div>
      <div><span>Rata-rata skor</span><b class="num">{{ hitung.rata === null ? '—' : n(hitung.rata, 1) }}</b><small>seluruh mitra</small></div>
    </section>

    <p class="st-catatan">
      Skor = <template v-for="(k, i) in KOMPONEN" :key="k.kunci">{{ i ? ' + ' : '' }}<b>{{ n((bobot[k.kunci] ?? 0) * 100, 0) }}%</b> {{ k.label.toLowerCase() }}</template>.
      Daftar mitra diambil dari register Perusahaan IUP & IUJP serta nama perusahaan pada jam kerja dan statistik bulan ini.
    </p>

    <KartuGrafik v-if="baris.length" judul="Skor per mitra" catatan="Urut dari terendah — yang perlu pembinaan di atas" :tinggi="Math.max(160, baris.length * 30)">
      <Batang :baris="baris" satuan="poin" apa-adanya />
    </KartuGrafik>

    <Kartu judul="Rapor" :ket="`${rapor.length} mitra · ${namaBulan(props.bulan)}`" ikon="badge-check" warna="hijau" rapat>
      <div class="overflow-x-auto">
        <table class="st-tabel">
          <thead>
            <tr><th>Mitra</th><th class="text-right">Skor</th><th v-for="k in KOMPONEN" :key="k.kunci">{{ k.label }} <span class="text-stone-400">({{ n((bobot[k.kunci] ?? 0) * 100, 0) }}%)</span></th><th class="text-right">Jam kerja</th><th class="text-right">Kasus</th><th class="text-right">FR · SR</th></tr>
          </thead>
          <tbody>
            <tr v-for="r in rapor" :key="r.nama">
              <td class="min-w-[170px]">
                <p class="font-bold text-cam-ink">{{ r.nama }}</p>
                <p class="text-[11px] text-stone-500">{{ r.jenis }}<template v-if="r.pekerja"> · {{ n(r.pekerja, 0) }} pekerja</template></p>
                <span v-if="r.capa_kritis" class="st-pita st-merah mt-1">{{ r.capa_kritis }} CAPA kritis &gt; {{ props.capaKritisHari }} hari</span>
              </td>
              <td class="text-right"><span class="st-pita text-[13px]" :class="WARNA[r.warna]?.kelas ?? 'st-abu'">{{ n(r.skor, 1) }}</span></td>
              <td v-for="k in KOMPONEN" :key="k.kunci" class="min-w-[140px]">
                <div class="flex items-center gap-2">
                  <span class="rp-bar"><i :style="{ width: Math.min(100, r.komponen[k.kunci] ?? 0) + '%', background: nadaBatang(r.komponen[k.kunci] ?? 0) }" /></span>
                  <b class="num text-[12px]">{{ n(r.komponen[k.kunci], 0) }}</b>
                </div>
                <p class="text-[10.5px] text-stone-400 mt-0.5">{{ rincian(r, k.kunci) }}</p>
              </td>
              <td class="text-right num">{{ n(r.jam, 0) }}</td>
              <td class="text-right num">{{ r.kasus }}</td>
              <td class="text-right num whitespace-nowrap">{{ n(r.fr, 2) }} · {{ n(r.sr, 2) }}</td>
            </tr>
            <tr v-if="!rapor.length"><td colspan="9" class="st-kosong">Belum ada mitra IUJP. Daftarkan di Data Master → Perusahaan IUP & IUJP, atau mulai isi jam kerja harian.</td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>
  </div>
</template>

<style scoped>
.rp-bar { position: relative; flex: 1; height: 7px; border-radius: 999px; background: #F1F0EE; overflow: hidden; min-width: 60px; }
.rp-bar > i { position: absolute; inset: 0 auto 0 0; border-radius: 999px; }
:root[data-tema="gelap"] .rp-bar { background: #2A3034; }
</style>
