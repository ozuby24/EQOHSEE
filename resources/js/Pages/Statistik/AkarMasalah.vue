<script setup lang="ts">
/*
  Akar masalah & CAPA.

  Dibaca dari modul Investigasi: pilihan SCAT (penyebab langsung,
  penyebab dasar, kurangnya kendali) dan faktor ICAM pada analisisnya,
  serta tindakan perbaikan beserta tenggat dan hierarki kendalinya.
  Halaman ini menyusunnya menjadi Pareto — penyebab mana yang paling
  sering berulang — dan mengukur seberapa banyak CAPA yang selesai
  tepat waktu. CAPA kritis yang terlambat lebih dari tujuh hari
  menjadikan rapor IUJP pemiliknya merah.
*/
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Batang from '../../Grafik/Batang.vue';
import Donat from '../../Grafik/Donat.vue';
import { n, tgl } from '../../energi';
import './statistik.css';

const props = propHalaman();
const app = computed(() => props.aplikasi);
const cakupan = computed(() => props.cakupan ?? {});
const capa = computed<any[]>(() => props.capa ?? []);

function gantiBulan(e: Event) {
  const v = (e.target as HTMLInputElement).value;
  if (!/^\d{4}-\d{2}$/.test(v)) return;
  const q = Object.fromEntries(new URLSearchParams(window.location.search));
  router.get(window.location.pathname, { ...q, bulan: v }, { preserveScroll: true });
}

const metode = ref<string>('');
const daftarMetode = computed(() => Object.keys(props.metode ?? {}));
const pareto = computed<any[]>(() => (props.pareto ?? []).filter((p: any) => !metode.value || p.metode === metode.value));
const totalPareto = computed(() => pareto.value.reduce((a: number, p: any) => a + p.insiden, 0));
const kumulatif = computed(() => {
  let jalan = 0;
  return pareto.value.map((p: any) => { jalan += p.insiden; return totalPareto.value ? Math.round((jalan / totalPareto.value) * 1000) / 10 : 0; });
});
const barisPareto = computed(() => pareto.value.slice(0, 12).map((p: any, i: number) => ({
  label: `${p.kode ? p.kode + ' · ' : ''}${p.label}`, nilai: p.insiden, keadaan: (kumulatif.value[i] <= 80 ? 'serius' : 'netral') as 'serius' | 'netral',
})));
const hierarki = computed(() => Object.entries(props.hierarki ?? {}).map(([label, nilai]) => ({ label, nilai: Number(nilai) })));

const saring = ref<'terbuka' | 'terlambat' | 'kritis' | 'semua'>('terbuka');
const capaTampil = computed(() => capa.value.filter(d => saring.value === 'semua' ? true
  : saring.value === 'terbuka' ? !d.selesai
  : saring.value === 'terlambat' ? !d.selesai && d.lewat > 0
  : d.kritis && !d.selesai && d.lewat > 7));
const hitung = computed(() => ({
  terbuka: capa.value.filter(d => !d.selesai).length,
  terlambat: capa.value.filter(d => !d.selesai && d.lewat > 0).length,
  kritis: capa.value.filter(d => d.kritis && !d.selesai && d.lewat > 7).length,
  tepat: (() => { const dinilai = capa.value.filter(d => d.selesai || d.terlambat); return dinilai.length ? Math.round(dinilai.filter(d => d.selesai && !d.terlambat).length / dinilai.length * 1000) / 10 : null; })(),
  efektif: capa.value.filter(d => d.efektif === true).length,
  tidakEfektif: capa.value.filter(d => d.efektif === false).length,
}));
const persen = (a: number, b: number) => (b ? Math.round((a / b) * 100) : 0);
</script>

<template>
  <Head title="Akar Masalah & CAPA · OHSEC Statistik" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Keselamatan" aktif="_akar" :tambahan="props.halaman?.Keselamatan ?? []" />
      <div class="flex flex-wrap items-end gap-3">
        <label class="st-label">Sampai bulan<input type="month" class="st-isian kecil" :value="props.bulan" @change="gantiBulan"></label>
        <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
      </div>
    </section>

    <section class="st-angka">
      <div><span>Insiden tahun berjalan</span><b class="num">{{ n(cakupan.insiden, 0) }}</b><small>{{ n(cakupan.kt, 0) }} kecelakaan tambang</small></div>
      <div><span>Diselidiki</span><b class="num">{{ n(cakupan.diselidiki, 0) }}</b><small>{{ persen(cakupan.diselidiki, cakupan.insiden) }}% insiden punya berkas investigasi</small></div>
      <div><span>Dianalisis SCAT/ICAM</span><b class="num">{{ n(cakupan.dianalisis, 0) }}</b><small>{{ persen(cakupan.dianalisis, cakupan.diselidiki) }}% investigasi sudah beranalisis</small></div>
      <div><span>CAPA tepat waktu</span><b class="num">{{ hitung.tepat === null ? '—' : n(hitung.tepat, 1) + '%' }}</b><small>{{ hitung.terlambat }} terlambat · {{ hitung.kritis }} kritis &gt; 7 hari</small></div>
      <div><span>Efektivitas</span><b class="num">{{ hitung.efektif }} / {{ hitung.efektif + hitung.tidakEfektif }}</b><small>CAPA yang diverifikasi efektif</small></div>
    </section>

    <section class="grid gap-4 xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
      <KartuGrafik judul="Pareto penyebab" :catatan="`${pareto.length} penyebab berbeda — yang berwarna menyusun 80% pertama`" :angka="`${n(totalPareto, 0)} temuan`">
        <template v-if="daftarMetode.length > 1">
          <div class="st-tab mb-3" role="tablist" aria-label="Metode analisis">
            <button type="button" :class="{ aktif: !metode }" @click="metode = ''">Semua</button>
            <button v-for="m in daftarMetode" :key="m" type="button" :class="{ aktif: metode === m }" @click="metode = m">{{ m.toUpperCase() }}</button>
          </div>
        </template>
        <Batang v-if="barisPareto.length" :baris="barisPareto" satuan="insiden" apa-adanya />
        <p v-else class="st-kosong">Belum ada analisis SCAT/ICAM pada investigasi tahun ini.</p>
      </KartuGrafik>
      <KartuGrafik judul="Hierarki kendali CAPA" catatan="Eliminasi dan substitusi lebih kuat daripada APD — sebaran tindakan seluruh investigasi">
        <Donat v-if="hierarki.length" :bagian="hierarki" />
        <p v-else class="st-kosong">Belum ada CAPA.</p>
      </KartuGrafik>
    </section>

    <Kartu judul="Penyebab dan kumulatifnya" ket="Urutan Pareto lengkap — kode taksonomi SCAT/ICAM dari modul Investigasi" ikon="git-compare-arrows" warna="ungu" rapat>
      <div class="overflow-x-auto max-h-[460px]">
        <table class="st-tabel">
          <thead><tr><th>#</th><th>Metode · Kategori</th><th>Penyebab</th><th class="text-right">Insiden</th><th class="text-right">Kumulatif</th></tr></thead>
          <tbody>
            <tr v-for="(p, i) in pareto" :key="p.metode + p.kode">
              <td class="num text-stone-400">{{ i + 1 }}</td>
              <td class="whitespace-nowrap"><span class="st-pita st-abu">{{ String(p.metode).toUpperCase() }}</span> <span class="text-[11px] text-stone-500">{{ p.kategori }}</span></td>
              <td><b class="num">{{ p.kode }}</b> {{ p.label }}</td>
              <td class="text-right num font-bold">{{ p.insiden }}</td>
              <td class="text-right num" :class="{ 'font-bold text-orange-700': kumulatif[i] <= 80 }">{{ n(kumulatif[i], 1) }}%</td>
            </tr>
            <tr v-if="!pareto.length"><td colspan="5" class="st-kosong">Belum ada penyebab tercatat.</td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>

    <Kartu judul="CAPA" :ket="`${capa.length} tindakan perbaikan dari investigasi`" ikon="list-checks" warna="merah" rapat>
      <template #aksi>
        <div class="st-tab" role="tablist" aria-label="Saring CAPA">
          <button type="button" :class="{ aktif: saring === 'terbuka' }" @click="saring = 'terbuka'">Terbuka {{ hitung.terbuka }}</button>
          <button type="button" :class="{ aktif: saring === 'terlambat' }" @click="saring = 'terlambat'">Terlambat {{ hitung.terlambat }}</button>
          <button type="button" :class="{ aktif: saring === 'kritis' }" @click="saring = 'kritis'">Kritis {{ hitung.kritis }}</button>
          <button type="button" :class="{ aktif: saring === 'semua' }" @click="saring = 'semua'">Semua</button>
        </div>
      </template>
      <div class="overflow-x-auto">
        <table class="st-tabel">
          <thead><tr><th>Tindakan</th><th>PIC · Perusahaan</th><th>Hierarki</th><th>Tenggat</th><th>Status</th><th /></tr></thead>
          <tbody>
            <tr v-for="d in capaTampil" :key="d.id">
              <td class="min-w-[260px]"><p class="font-bold text-cam-ink">{{ d.no }}<span v-if="d.kritis" class="st-pita st-merah ml-2">Kritis</span></p><p class="text-[11.5px] text-stone-600">{{ d.uraian }}</p><p class="text-[10.5px] text-stone-400">{{ d.insiden }}</p></td>
              <td>{{ d.pic || '—' }}<p class="text-[11px] text-stone-500">{{ (d.perusahaan ?? []).join(', ') }}</p></td>
              <td>{{ d.hierarki || '—' }}</td>
              <td class="whitespace-nowrap">{{ d.tenggat ? tgl(d.tenggat) : '—' }}<p v-if="!d.selesai && d.lewat > 0" class="text-[10.5px] font-bold text-red-700">lewat {{ d.lewat }} hari</p></td>
              <td>
                <span class="st-pita" :class="d.selesai ? (d.terlambat ? 'st-emas' : 'st-hijau') : (d.lewat > 0 ? 'st-merah' : 'st-biru')">{{ d.status }}</span>
                <p v-if="d.efektif !== null" class="text-[10.5px] mt-1" :class="d.efektif ? 'text-green-700' : 'text-red-700'">{{ d.efektif ? 'Efektif' : 'Tidak efektif' }}</p>
              </td>
              <td class="text-right"><Link v-if="d.investigasi_id" :href="`/investigasi/berkas/${d.investigasi_id}`" class="eq-btn-mini">Berkas</Link></td>
            </tr>
            <tr v-if="!capaTampil.length"><td colspan="6" class="st-kosong">Tidak ada CAPA pada saringan ini.</td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>

    <Kartu judul="Investigasi tahun berjalan" ket="Berkas investigasi dan jumlah analisisnya" ikon="clipboard-check" warna="biru" rapat>
      <div class="overflow-x-auto">
        <table class="st-tabel">
          <thead><tr><th>Berkas</th><th>Insiden</th><th>Level</th><th>Tahap · Status</th><th class="text-right">Analisis</th></tr></thead>
          <tbody>
            <tr v-for="v in props.investigasi ?? []" :key="v.id">
              <td><Link :href="`/investigasi/berkas/${v.id}`" class="font-bold text-cam-ink hover:underline">{{ v.no_investigasi }}</Link></td>
              <td>{{ v.no_insiden }}<p class="text-[11px] text-stone-500">{{ v.judul }}</p></td>
              <td>{{ v.level_investigasi || '—' }}</td>
              <td>{{ v.tahap || '—' }} · {{ v.status || '—' }}</td>
              <td class="text-right num"><span class="st-pita" :class="v.analisis ? 'st-hijau' : 'st-emas'">{{ v.analisis }}</span></td>
            </tr>
            <tr v-if="!(props.investigasi ?? []).length"><td colspan="5" class="st-kosong">Belum ada berkas investigasi tahun ini.</td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>
  </div>
</template>
